<?php

declare(strict_types=1);

namespace Drupal\meck_commissioner_cards;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_component_base\LinkField;
use Drupal\meck_component_base\ContactLinks;

/**
 * Saved settings of a Commissioner cards block: defaults, cleaning, checks.
 *
 * Block data: columns ('2', '3' or '4'; 4 is the most per row),
 * heading_level ('2' to '6', every card name), heading_display (1.8.0: ''
 * looks as before, '1' to '6' styles every name like that level),
 * button_text ("View
 * Biography"), chair_featured (TRUE gives the chair its own row with a larger
 * photo; FALSE keeps it a normal card) and cards. A card is a name, role
 * (bold, "Chair", "At-Large Commissioner"), title ("County Commissioner",
 * stored as seat), district ("District 4", "At Large"), party key
 * (Party::PARTIES), photo (media UUID), short text, link (the bio page;
 * required) and chair (TRUE shows it first, on its own row, with a larger
 * photo; only one card can be chair).
 */
final class CommissionerData {

  /**
   * Most cards in one block.
   */
  public const MAX_CARDS = 16;

  /**
   * 1.6.0 (Mike, Dec. 9, 2026): social media links per card, up to this
   * many. Network key => [label, Font Awesome brands icon].
   */
  public const SOCIAL_MAX = 4;

  public const NETWORKS = [
    'facebook' => ['Facebook', 'facebook-f'],
    'x' => ['X', 'x-twitter'],
    'linkedin' => ['LinkedIn', 'linkedin-in'],
    'instagram' => ['Instagram', 'instagram'],
    'threads' => ['Threads', 'threads'],
    'youtube' => ['YouTube', 'youtube'],
  ];

  /**
   * Field length limits.
   */
  public const MAX_LENGTH = [
    'name' => 80,
    'role' => 60,
    'seat' => 80,
    'district' => 40,
    // 1.5.0: Email and Phone replace "Short text".
    'email' => 254,
    'phone' => 40,
    'button_text' => 40,
  ];

  /**
   * Default button text.
   */
  public const BUTTON_TEXT = 'View Biography';

  /**
   * Cards-per-row choices (4 is the most).
   */
  public const COLUMNS = ['2', '3', '4'];

  /**
   * Card styles (1.2.0).
   */
  public const STYLES = ['full', 'compact'];

  /**
   * 1.11.0 (Mike, Jan. 1, 2027): photo beside the text, or above it.
   */
  public const LAYOUTS = ['horizontal', 'vertical'];

  /**
   * Block defaults.
   */
  public static function defaults(): array {
    return [
      'columns' => '3',
      // 1.2.0: 'full' (the commissioner card) or 'compact' (a small photo,
      // name and two lines of text, like the event page's Members).
      'style' => 'full',
      'layout' => 'horizontal',
      'heading_level' => '3',
      // 1.8.0: the names' style ('' as before, '1' to '6').
      'heading_display' => '',
      'button_text' => self::BUTTON_TEXT,
      'chair_featured' => FALSE,
      'cards' => [],
    ];
  }

  /**
   * An empty card.
   */
  public static function emptyCard(): array {
    return [
      'name' => '',
      'role' => '',
      'seat' => '',
      'district' => '',
      'party' => 'none',
      'photo' => '',
      'email' => '',
      'phone' => '',
      'link' => '',
      'chair' => FALSE,
      'social' => [],
      // 1.7.0: the photo's alt text (AltText modes: media, decorative,
      // custom) and the text written for this card.
      'photo_alt' => 'media',
      'photo_alt_text' => '',
    ];
  }

  /**
   * Normalized block data (unknown keys dropped, types fixed).
   */
  public static function normalize(array $data): array {
    $d = static::defaults();
    $columns = (string) ($data['columns'] ?? $d['columns']);
    $level = (string) ($data['heading_level'] ?? $d['heading_level']);
    $display = (string) ($data['heading_display'] ?? $d['heading_display']);
    $cards = [];
    $chair_seen = FALSE;
    foreach ((array) ($data['cards'] ?? []) as $card) {
      if (!is_array($card)) {
        continue;
      }
      $card = static::normalizeCard($card);
      if (static::isEmpty($card)) {
        continue;
      }
      // Only the first card marked chair keeps it.
      if ($card['chair']) {
        $card['chair'] = !$chair_seen;
        $chair_seen = TRUE;
      }
      $cards[] = $card;
    }
    $button = trim((string) preg_replace('/\s+/u', ' ', (string) ($data['button_text'] ?? '')));
    $style = (string) ($data['style'] ?? $d['style']);
    $layout = (string) ($data['layout'] ?? $d['layout']);
    return [
      'columns' => in_array($columns, self::COLUMNS, TRUE) ? $columns : $d['columns'],
      'style' => in_array($style, self::STYLES, TRUE) ? $style : $d['style'],
      'layout' => in_array($layout, self::LAYOUTS, TRUE) ? $layout : $d['layout'],
      'heading_level' => preg_match('/^[2-6]$/', $level) ? $level : $d['heading_level'],
      'heading_display' => preg_match('/^[1-6]$/', $display) ? $display : $d['heading_display'],
      'button_text' => $button !== '' ? mb_substr($button, 0, self::MAX_LENGTH['button_text']) : $d['button_text'],
      'chair_featured' => !empty($data['chair_featured']),
      'cards' => array_slice($cards, 0, self::MAX_CARDS),
    ];
  }

  /**
   * One normalized card.
   *
   * 1.5.0: Email and Phone replace "Short text"; a saved card's old text is
   * moved by meck_commissioner_cards_post_update_email_phone().
   */
  public static function normalizeCard(array $card): array {
    $out = static::emptyCard();
    foreach (['name', 'role', 'seat', 'district', 'email', 'phone'] as $key) {
      $out[$key] = trim((string) preg_replace('/\s+/u', ' ', (string) ($card[$key] ?? '')));
    }
    $out['email'] = \Drupal\meck_component_base\StaffEmail::format($out['email'], $out['name']);
    $out['party'] = Party::key((string) ($card['party'] ?? ''));
    $photo = trim((string) ($card['photo'] ?? ''));
    $out['photo'] = preg_match('/^[0-9a-f-]{36}$/i', $photo) ? strtolower($photo) : '';
    $out['link'] = trim((string) ($card['link'] ?? ''));
    $out['chair'] = !empty($card['chair']);
    $out['social'] = static::cleanSocial($card['social'] ?? []);
    $mode = (string) ($card['photo_alt'] ?? 'media');
    $out['photo_alt'] = in_array($mode, ['media', 'decorative', 'custom'], TRUE) ? $mode : 'media';
    $out['photo_alt_text'] = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) ($card['photo_alt_text'] ?? ''))), 0, 300);
    return $out;
  }

  /**
   * 1.6.0: social links in order, [network, url] each, up to SOCIAL_MAX.
   *
   * Rows with no network or no address are dropped; the address is kept as
   * typed (cardErrors() checks it).
   */
  public static function cleanSocial($rows): array {
    $out = [];
    foreach (is_array($rows) ? $rows : [] as $row) {
      if (!is_array($row)) {
        continue;
      }
      $network = (string) ($row['network'] ?? '');
      $url = trim((string) ($row['url'] ?? ''));
      if (!isset(self::NETWORKS[$network]) || $url === '') {
        continue;
      }
      $out[] = ['network' => $network, 'url' => $url];
      if (count($out) >= self::SOCIAL_MAX) {
        break;
      }
    }
    return $out;
  }

  /**
   * 1.6.0: a social address that may be linked (https:// only), or NULL.
   */
  public static function socialUrl(string $url): ?string {
    if (!preg_match('#^https://[^\s/]+\.[^\s]+$#i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
      return NULL;
    }
    return mb_strlen($url) <= 2048 ? $url : NULL;
  }

  /**
   * TRUE when the editor left every field of a card empty.
   */
  public static function isEmpty(array $card): bool {
    foreach (['name', 'role', 'seat', 'district', 'photo', 'email', 'phone', 'link'] as $key) {
      if (trim((string) ($card[$key] ?? '')) !== '') {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * Problems that block saving one (non-empty) card: field => message.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Empty when the card can be saved.
   */
  public static function cardErrors(array $card, int $n): array {
    $errors = [];
    $args = ['@n' => $n];
    if ($card['name'] === '') {
      $errors['name'] = new TranslatableMarkup('Card @n: add the name (or clear the whole card).', $args);
    }
    // 1.10.0: no link on the commissioner's own page.
    if ($card['link'] !== '' && LinkField::safe($card['link']) === NULL) {
      $errors['link'] = new TranslatableMarkup('Card @n link: pick a page or paste a full web address starting with https://.', $args);
    }
    // 1.5.0: Email and Phone are checked, so only real addresses and
    // numbers become links.
    if ($card['email'] !== '' && !filter_var($card['email'], FILTER_VALIDATE_EMAIL)) {
      $errors['email'] = new TranslatableMarkup('Card @n email: enter an address like First.Last@MeckNC.gov.', $args);
    }
    if ($card['phone'] !== '' && ContactLinks::tel($card['phone']) === NULL) {
      $errors['phone'] = new TranslatableMarkup('Card @n phone: enter a 10-digit number like 980-314-2000.', $args);
    }
    foreach ($card['social'] ?? [] as $row) {
      if (static::socialUrl($row['url']) === NULL) {
        $errors['social'] = new TranslatableMarkup('Card @n @network: paste the full address of the page, starting with https://.', $args + ['@network' => self::NETWORKS[$row['network']][0]]);
        break;
      }
    }
    foreach (self::MAX_LENGTH as $key => $max) {
      if (isset($card[$key]) && !isset($errors[$key]) && mb_strlen((string) $card[$key]) > $max) {
        $errors[$key] = new TranslatableMarkup('Card @n: keep it to @max characters.', $args + ['@max' => $max]);
      }
    }
    return $errors;
  }

  /**
   * The chair card (when featured), then the rest in their order.
   *
   * Without $featured every card stays in the grid in its own position.
   *
   * @return array
   *   Keys: chair (the chair card or NULL) and cards (the rest).
   */
  public static function split(array $cards, bool $featured = TRUE): array {
    $chair = NULL;
    $rest = [];
    foreach ($cards as $card) {
      if ($featured && $card['chair'] && $chair === NULL) {
        $chair = $card;
        continue;
      }
      $rest[] = $card;
    }
    return ['chair' => $chair, 'cards' => $rest];
  }

}
