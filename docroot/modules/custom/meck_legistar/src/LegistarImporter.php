<?php

namespace Drupal\meck_legistar;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\node\NodeInterface;
use GuzzleHttp\ClientInterface;
use Psr\Log\LoggerInterface;

/**
 * Imports public Legistar meetings as Event nodes and keeps them in sync.
 */
class LegistarImporter {

  /**
   * Base URL of the Legistar Web API.
   */
  const API_BASE = 'https://webapi.legistar.com/v1/';

  /**
   * Maximum rows the API returns per request.
   */
  const PAGE_SIZE = 1000;

  /**
   * Key/value collection mapping Legistar EventId to the imported node.
   */
  const MAP_COLLECTION = 'meck_legistar.events';

  /**
   * Content type the meetings are imported into.
   */
  const BUNDLE = 'meck_event';

  /**
   * Text format used for the generated details.
   */
  const DETAILS_FORMAT = 'filtered_html';

  /**
   * Placeholder in the details template that is replaced by the agenda link.
   */
  const AGENDA_TOKEN = '[agenda]';

  /**
   * Moderation state given to an Event whose meeting left Legistar.
   */
  const REMOVED_STATE = 'archived';

  /**
   * DAM asset ID of the default header image (mc-facility-cmgc-from-plaza3.jpg).
   */
  const DEFAULT_IMAGE_ASSET = 'd4057a4f-6370-45e4-84a0-8687062d92d2';

  /**
   * Settings used until an administrator saves the settings form.
   */
  const DEFAULTS = [
    'enabled' => FALSE,
    'client' => 'mecklenburg',
    'body_name' => 'Board of Commissioners',
    'days_back' => 30,
    'interval_hours' => 1,
    'publish' => TRUE,
    'category' => NULL,
    'image' => NULL,
    'title' => 'Mecklenburg Board of County Commissioners Regular Meeting',
    'summary' => 'The Mecklenburg Board of County Commissioners meets on the first and third Tuesday of each month, unless otherwise communicated.',
    'duration' => 240,
    'address_line1' => '600 E. Fourth St.',
    'locality' => 'Charlotte',
    'administrative_area' => 'NC',
    'postal_code' => '28202',
    'details' => <<<'HTML'
<h2><strong>Online Streaming and Television Availability:</strong></h2>
<p>The meeting will be <a href="https://watch.mecknc.gov">streamed online</a> and broadcast on the Government Channel through Spectrum Cable in Charlotte.</p>
<h2><strong>Meeting Agendas:</strong></h2>
[agenda]
<h2><strong>Special Accommodations (ADA):</strong></h2>
<p>Anyone needing special accommodations to attend this meeting and/or if information is needed in an alternative format, please contact the <a href="mailto:clerk@MeckNC.gov">Clerk to the Board</a> at least 72 hours prior to the meeting.</p>
<h2><strong>The Clerk's office is located at:</strong></h2>
<p><a href="https://goo.gl/maps/9HH8riWd64TGRzDX7">Charlotte-Mecklenburg Government Center, 11th Floor</a><br><a href="https://goo.gl/maps/9HH8riWd64TGRzDX7">600 E. 4th St.</a><br><a href="https://goo.gl/maps/9HH8riWd64TGRzDX7">Charlotte, NC 28202</a></p>
<p><strong>Phone:</strong> <a href="tel:980-314-2914">980-314-2914</a><br><strong>Fax:</strong> <a href="tel:704-336-5887">704-336-5887</a><br><strong>Email:</strong> <a href="mailto:clerk@MeckNC.gov">clerk@MeckNC.gov</a></p>
HTML,
  ];

  public function __construct(
    protected ClientInterface $httpClient,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected ConfigFactoryInterface $configFactory,
    protected KeyValueFactoryInterface $keyValueFactory,
    protected LoggerInterface $logger,
    protected TimeInterface $time,
  ) {}

  /**
   * Runs the import.
   *
   * @param bool $force
   *   Update every meeting, even when Legistar reports no change.
   *
   * @return int[]
   *   Counts keyed by 'created', 'updated', 'unchanged', 'removed' and
   *   'skipped'.
   */
  public function import(bool $force = FALSE): array {
    $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'removed' => 0, 'skipped' => 0];
    $map = $this->keyValueFactory->get(self::MAP_COLLECTION);
    $storage = $this->entityTypeManager->getStorage('node');
    $body = (string) $this->setting('body_name');
    $seen = [];

    foreach ($this->fetchEvents() as $event) {
      $event_id = $event['EventId'] ?? NULL;
      if ($event_id) {
        $seen[$event_id] = TRUE;
      }
      if (!$event_id || !$this->buildDate($event)) {
        $counts['skipped']++;
        continue;
      }

      $modified = (string) ($event['EventLastModifiedUtc'] ?? '');
      $record = $map->get($event_id);
      if ($record && !$force && empty($record['removed']) && $record['modified'] === $modified) {
        $counts['unchanged']++;
        continue;
      }

      $accessible_agenda = $this->fetchAccessibleAgendaUrl($event);
      $values = $this->buildValues($event, (string) $accessible_agenda);
      // When the accessible agenda lookup failed, record the meeting as out of
      // date so the next run tries again.
      $modified = $accessible_agenda === NULL ? '' : $modified;

      // A meeting an editor already entered by hand is taken over rather than
      // duplicated.
      if (!$record && ($existing = $this->findExistingEvent($values['field_event_datetime']['value'], $map->getAll()))) {
        $record = ['nid' => $existing, 'modified' => ''];
      }

      if (!$record) {
        $node = $storage->create(['type' => self::BUNDLE, 'uid' => 1] + $values + $this->buildInitialValues());
        if ($node->hasField('moderation_state')) {
          $node->set('moderation_state', $this->setting('publish') ? 'published' : 'draft');
        }
        else {
          $node->setPublished((bool) $this->setting('publish'));
        }
        $node->save();
        $map->set($event_id, ['nid' => $node->id(), 'modified' => $modified, 'body' => $body]);
        $counts['created']++;
        continue;
      }

      $node = $this->loadLatestRevision($record['nid']);
      if (!$node) {
        // An editor deleted the imported event: leave it deleted.
        $counts['skipped']++;
        continue;
      }
      foreach ($values as $field => $value) {
        $node->set($field, $value);
      }
      // Fill in the header image and street address on events that have none;
      // never replace what an editor entered.
      foreach ($this->buildInitialValues() as $field => $value) {
        if (!$node->hasField($field)) {
          continue;
        }
        $empty = $field === 'field_event_address' ? !$node->get($field)->address_line1 : $node->get($field)->isEmpty();
        if ($empty) {
          $node->set($field, $value);
        }
      }
      // A meeting that left Legistar and came back is published again, but
      // only when this import was what unpublished it.
      $restore = !empty($record['unpublished']) && !$node->isPublished();
      if ($restore) {
        $this->setPublished($node, TRUE);
      }
      $this->saveRevision($node, $restore ? 'Published again: this meeting is back in Legistar.' : 'Updated from Legistar.');
      $map->set($event_id, ['nid' => $node->id(), 'modified' => $modified, 'body' => $body]);
      $counts['updated']++;
    }

    $counts['removed'] = $this->unpublishRemoved($seen);

    $this->logger->info('Legistar import finished: @created created, @updated updated, @unchanged unchanged, @removed removed, @skipped skipped.', [
      '@created' => $counts['created'],
      '@updated' => $counts['updated'],
      '@unchanged' => $counts['unchanged'],
      '@removed' => $counts['removed'],
      '@skipped' => $counts['skipped'],
    ]);
    return $counts;
  }

  /**
   * Unpublishes Events whose meeting is no longer in Legistar.
   *
   * A meeting counts as removed when it is missing from the import and
   * Legistar confirms that it was deleted or moved to another body. Meetings
   * older than the sync window are left alone: they are missing only because
   * they are no longer fetched.
   *
   * @param array $seen
   *   Legistar EventIds returned by this import, as keys.
   *
   * @return int
   *   Number of meetings newly found to be removed.
   */
  protected function unpublishRemoved(array $seen): int {
    $map = $this->keyValueFactory->get(self::MAP_COLLECTION);
    $body = (string) $this->setting('body_name');
    $window_start = $this->windowStart();
    $removed = 0;

    foreach ($map->getAll() as $event_id => $record) {
      if (isset($seen[$event_id]) || !empty($record['removed'])) {
        continue;
      }
      $node = $this->loadLatestRevision($record['nid']);
      if (!$node || $node->get('field_event_datetime')->value < $window_start->getTimestamp()) {
        continue;
      }

      $event = $this->fetchEvent($event_id);
      if ($event === NULL) {
        // Legistar could not be asked: try again on the next run.
        continue;
      }
      if ($event) {
        if (($event['EventBodyName'] ?? '') === $body) {
          // Still a meeting of this body, so only its date left the window.
          continue;
        }
        // The meeting now belongs to another body. Act on that only when the
        // Event was imported for the body in the settings, so that changing
        // the setting does not unpublish everything imported before.
        if (($record['body'] ?? NULL) !== $body) {
          continue;
        }
      }

      $unpublish = $node->isPublished();
      if ($unpublish) {
        $this->setPublished($node, FALSE);
        $this->saveRevision($node, 'Unpublished: this meeting was removed from Legistar.');
      }
      $map->set($event_id, ['removed' => TRUE, 'unpublished' => $unpublish, 'modified' => ''] + $record);
      $this->logger->warning('Legistar meeting @id was removed from Legistar; Event @nid is unpublished.', [
        '@id' => $event_id,
        '@nid' => $record['nid'],
      ]);
      $removed++;
    }
    return $removed;
  }

  /**
   * Fetches one meeting from Legistar by its EventId.
   *
   * @return array|false|null
   *   The event record, FALSE when Legistar has no such meeting, or NULL when
   *   Legistar could not be asked.
   */
  protected function fetchEvent($event_id): array|false|null {
    $client = rawurlencode((string) $this->setting('client'));
    try {
      $response = $this->httpClient->request('GET', self::API_BASE . $client . '/events/' . (int) $event_id, [
        'headers' => ['Accept' => 'application/json'],
        'timeout' => 30,
        'http_errors' => FALSE,
      ]);
    }
    catch (\Throwable $e) {
      return NULL;
    }
    if ($response->getStatusCode() === 404) {
      return FALSE;
    }
    $event = $response->getStatusCode() === 200 ? json_decode((string) $response->getBody(), TRUE) : NULL;
    return is_array($event) && isset($event['EventId']) ? $event : NULL;
  }

  /**
   * Publishes or unpublishes an Event, through moderation when it is used.
   */
  protected function setPublished(NodeInterface $node, bool $published): void {
    if ($node->hasField('moderation_state')) {
      $node->set('moderation_state', $published ? 'published' : self::REMOVED_STATE);
    }
    else {
      $node->setPublished($published);
    }
  }

  /**
   * Saves an Event as a new revision made by the import.
   */
  protected function saveRevision(NodeInterface $node, string $log): void {
    $node->setNewRevision(TRUE);
    $node->setRevisionCreationTime($this->time->getRequestTime());
    $node->setRevisionUserId(1);
    $node->setRevisionLogMessage($log);
    $node->save();
  }

  /**
   * Returns the status of a meeting that will not take place as scheduled.
   *
   * Legistar has no field for this: clerks write "Cancelled" or "Postponed"
   * in the meeting's time, location, comment or agenda status. The site never
   * says "cancelled" (the Clerk's wording, Dec. 13, 2026): such a meeting
   * "will not be held".
   *
   * @return string
   *   'Will not be held', 'Postponed', or an empty string for a meeting that
   *   is on.
   */
  public function cancellation(array $event): string {
    $text = implode(' ', array_map(fn($key) => (string) ($event[$key] ?? ''), [
      'EventTime',
      'EventLocation',
      'EventComment',
      'EventAgendaStatusName',
    ]));
    if (preg_match('/\bcancel(l)?ed\b/i', $text)) {
      return 'Will not be held';
    }
    return preg_match('/\bpostponed\b/i', $text) ? 'Postponed' : '';
  }

  /**
   * Returns midnight on the first day of the sync window.
   */
  protected function windowStart(): \DateTimeImmutable {
    return (new \DateTimeImmutable('today', $this->timezone()))
      ->modify('-' . max(0, (int) $this->setting('days_back')) . ' days');
  }

  /**
   * Fetches the configured body's meetings from Legistar.
   *
   * @return array[]
   *   Legistar event records.
   */
  public function fetchEvents(): array {
    $client = rawurlencode((string) $this->setting('client'));
    $body = str_replace("'", "''", (string) $this->setting('body_name'));
    $since = $this->windowStart()->format('Y-m-d');

    $events = [];
    $skip = 0;
    do {
      $response = $this->httpClient->request('GET', self::API_BASE . $client . '/events', [
        'query' => [
          '$filter' => "EventBodyName eq '$body' and EventDate ge datetime'$since'",
          '$orderby' => 'EventId',
          '$top' => self::PAGE_SIZE,
          '$skip' => $skip,
        ],
        'headers' => ['Accept' => 'application/json'],
        'timeout' => 30,
      ]);
      $page = json_decode((string) $response->getBody(), TRUE);
      if (!is_array($page)) {
        throw new \RuntimeException('Legistar returned a response that is not valid JSON.');
      }
      $events = array_merge($events, $page);
      $skip += self::PAGE_SIZE;
    } while (count($page) === self::PAGE_SIZE);

    return $events;
  }

  /**
   * Maps a Legistar event record to Event node field values.
   *
   * @param array $event
   *   A Legistar event record.
   * @param string $accessible_agenda
   *   URL of the accessible (HTML) agenda, when there is one.
   *
   * @return array
   *   Field values, or an empty array when the record has no usable date.
   */
  public function buildValues(array $event, string $accessible_agenda = ''): array {
    $date = $this->buildDate($event);
    if (!$date) {
      return [];
    }

    // A meeting that will not be held, or is postponed, stays published, so that people who
    // planned to attend see that it is off.
    $cancellation = $this->cancellation($event);
    $details = $this->buildDetails($accessible_agenda);
    if ($cancellation) {
      $notice = $cancellation === 'Postponed' ? 'This meeting has been postponed.' : 'This meeting will not be held.';
      $details = '<p><strong>' . $notice . '</strong></p>' . "\n" . $details;
    }

    return [
      'title' => mb_substr(($cancellation ? $cancellation . ': ' : '') . $this->setting('title'), 0, 255),
      'field_event_datetime' => $date,
      'field_summary' => [
        'value' => (string) $this->setting('summary'),
        'format' => 'plain_text',
      ],
      'field_details' => [
        'value' => $details,
        'format' => self::DETAILS_FORMAT,
      ],
    ];
  }

  /**
   * Builds the values given to a new Event only.
   *
   * These are never overwritten afterwards, so editors can change them for a
   * particular meeting.
   */
  protected function buildInitialValues(): array {
    $values = [
      'field_event_address' => [
        'country_code' => 'US',
        'address_line1' => (string) $this->setting('address_line1'),
        'locality' => (string) $this->setting('locality'),
        'administrative_area' => (string) $this->setting('administrative_area'),
        'postal_code' => (string) $this->setting('postal_code'),
      ],
    ];
    if ($category = $this->setting('category')) {
      $values['field_event_category'] = $category;
    }
    if ($image = $this->imageId()) {
      $values['field_image'] = $image;
    }
    return $values;
  }

  /**
   * Returns the media ID of the header image for imported meetings.
   *
   * This is the image chosen in the settings (saved as a media UUID) or, when
   * none is chosen, the default Government Center photo if it is in this
   * site's media library.
   */
  public function imageId(): ?int {
    if (!$this->entityTypeManager->hasDefinition('media')) {
      return NULL;
    }
    if ($uuid = (string) $this->setting('image')) {
      $media = $this->entityTypeManager->getStorage('media')->loadByProperties(['uuid' => $uuid]);
      if ($media) {
        return (int) reset($media)->id();
      }
    }
    try {
      $ids = $this->entityTypeManager->getStorage('media')->getQuery()
        ->accessCheck(FALSE)
        ->condition('acquia_dam_asset_id.asset_id', self::DEFAULT_IMAGE_ASSET)
        ->sort('mid')
        ->range(0, 1)
        ->execute();
    }
    catch (\Exception $e) {
      // The site has no DAM media.
      return NULL;
    }
    return $ids ? (int) reset($ids) : NULL;
  }

  /**
   * Finds a hand-entered Event for the same meeting.
   *
   * Only looks when an event category is configured: a match is the single
   * Event in that category starting on the same day that no other Legistar
   * meeting is linked to.
   *
   * @param int $start
   *   Start timestamp of the Legistar meeting.
   * @param array $records
   *   Existing Legistar-to-node records.
   *
   * @return int|null
   *   The node ID, or NULL when there is no unambiguous match.
   */
  protected function findExistingEvent(int $start, array $records): ?int {
    $category = $this->setting('category');
    if (!$category) {
      return NULL;
    }
    $day = (new \DateTimeImmutable('@' . $start))->setTimezone($this->timezone())->setTime(0, 0);
    $nids = $this->entityTypeManager->getStorage('node')->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', self::BUNDLE)
      ->condition('field_event_category', $category)
      ->condition('field_event_datetime.value', $day->getTimestamp(), '>=')
      ->condition('field_event_datetime.value', $day->modify('+1 day')->getTimestamp(), '<')
      ->execute();
    $nids = array_diff(array_map('intval', $nids), array_map('intval', array_column($records, 'nid')));
    return count($nids) === 1 ? reset($nids) : NULL;
  }

  /**
   * Builds the Smart Date value for a Legistar event.
   *
   * Legistar gives a date and a separate display time ("5:00 PM") in local
   * time and no end time, so timed meetings get the configured duration and
   * meetings without a time become all-day events.
   */
  protected function buildDate(array $event): array {
    $day = substr((string) ($event['EventDate'] ?? ''), 0, 10);
    $timezone = $this->timezone();
    $midnight = \DateTimeImmutable::createFromFormat('!Y-m-d', $day, $timezone);
    if (!$midnight) {
      return [];
    }

    $time = trim((string) ($event['EventTime'] ?? ''));
    $start = $time ? \DateTimeImmutable::createFromFormat('!Y-m-d g:i A', "$day $time", $timezone) : FALSE;
    if ($start) {
      $duration = max(0, (int) $this->setting('duration'));
      return [
        'value' => $start->getTimestamp(),
        'end_value' => $start->getTimestamp() + $duration * 60,
        'duration' => $duration,
        'timezone' => '',
      ];
    }

    return [
      'value' => $midnight->getTimestamp(),
      'end_value' => $midnight->setTime(23, 59)->getTimestamp(),
      'duration' => 1439,
      'timezone' => '',
    ];
  }

  /**
   * Finds the accessible (HTML) agenda link for a meeting.
   *
   * The Web API does not expose this link, so it is read from the meeting's
   * public Legistar page. Only meetings with a published agenda have one.
   *
   * @return string|null
   *   The URL, an empty string when the meeting has no accessible agenda, or
   *   NULL when the Legistar page could not be read.
   */
  public function fetchAccessibleAgendaUrl(array $event): ?string {
    $page_url = trim((string) ($event['EventInSiteURL'] ?? ''));
    if (empty($event['EventAgendaFile']) || !preg_match('#^https://[^/]+\.legistar\.com/#i', $page_url, $base)) {
      return '';
    }

    try {
      $response = $this->httpClient->request('GET', $page_url, ['timeout' => 60]);
    }
    catch (\Throwable $e) {
      $this->logger->warning('Could not read the Legistar page for meeting @id to find its accessible agenda: @message', [
        '@id' => $event['EventId'] ?? '',
        '@message' => $e->getMessage(),
      ]);
      return NULL;
    }

    if (!preg_match('#<a\b[^>]*\bid="[^"]*hypAgendaHTML"[^>]*>#i', (string) $response->getBody(), $anchor)
      || !preg_match('#\bhref="([^"]+)"#i', $anchor[0], $href)) {
      return '';
    }
    $url = Html::decodeEntities($href[1]);
    return preg_match('#^https?://#i', $url) ? $url : $base[0] . ltrim($url, '/');
  }

  /**
   * Builds the details HTML from the template in the settings.
   *
   * Only the accessible (HTML) agenda is linked. Legistar's PDF agenda and
   * minutes are left out on purpose: they do not meet WCAG 2.1 AA.
   */
  protected function buildDetails(string $accessible_agenda = ''): string {
    if (preg_match('#^https?://#i', $accessible_agenda)) {
      $agenda = '<p><a href="' . Html::escape($accessible_agenda) . '">View the agenda for this meeting</a>.</p>';
    }
    else {
      $calendar = 'https://' . rawurlencode((string) $this->setting('client')) . '.legistar.com/Calendar.aspx';
      $agenda = '<p><a href="' . $calendar . '">Meeting agendas</a> will be shared online prior to meetings.</p>';
    }
    return str_replace(self::AGENDA_TOKEN, $agenda, (string) $this->setting('details'));
  }

  /**
   * Loads the latest revision of a node, including unpublished drafts.
   */
  protected function loadLatestRevision($nid): ?NodeInterface {
    $storage = $this->entityTypeManager->getStorage('node');
    $revision_id = $storage->getLatestRevisionId($nid);
    return $revision_id ? $storage->loadRevision($revision_id) : NULL;
  }

  /**
   * Returns the site's default timezone.
   */
  protected function timezone(): \DateTimeZone {
    $name = $this->configFactory->get('system.date')->get('timezone.default') ?: 'America/New_York';
    return new \DateTimeZone($name);
  }

  /**
   * Returns a module setting, falling back to the default when never saved.
   */
  protected function setting(string $key) {
    return $this->configFactory->get('meck_legistar.settings')->get($key) ?? self::DEFAULTS[$key] ?? NULL;
  }

}
