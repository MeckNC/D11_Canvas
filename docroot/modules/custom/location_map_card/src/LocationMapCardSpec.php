<?php

declare(strict_types=1);

namespace Drupal\location_map_card;

use Drupal\meck_component_base\AltText;
use Drupal\meck_component_base\DisplayOptions;
use Drupal\meck_component_base\Heading;
use Drupal\Component\Utility\Html;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Field definitions for the Location and map card editor form and settings.
 *
 * Field types: text, textarea, select, radios, checkbox, date, number, url,
 * email, tel, media. Lists are repeating groups of fields. Every text field is
 * plain text (text or textarea), so pasted Word or Outlook formatting is
 * dropped.
 */
final class LocationMapCardSpec {

  /**
   * The form and settings definition.
   */
  public static function definition(): array {
    static $definition;
    return $definition ??= [
      'help' => 'One location: the address with a Get directions button (Google Maps), Hours and Contact sections, a map (an embedded Google map, a map image or none) with a required text description, and optional Parking, Transit and Building accessibility sections.',
      // 1.1.5: groups are vertical tabs, like office_hours_card.
      'tabs' => TRUE,
      'groups' => [
        'intro' => [
          'title' => 'Title and intro',
          'open' => TRUE,
          'weight' => -50,
        ],
        'location' => [
          'title' => 'Address and directions',
          'open' => TRUE,
          'weight' => -40,
        ],
        'hours' => [
          'title' => 'Hours and contact',
          'open' => FALSE,
          'weight' => -35,
        ],
        'map' => [
          'title' => 'Map',
          'open' => FALSE,
          'weight' => -30,
        ],
        'details' => [
          'title' => 'Parking, transit and accessibility',
          'open' => FALSE,
          'weight' => -20,
        ],
        'display' => [
          'title' => 'Colors and background',
          'open' => FALSE,
          'weight' => 50,
        ],
      ],
      // The six shared heading fields (meck_component_base), then this
      // component's own fields.
      'section' => Heading::specFields('intro', [
        'title_help' => 'Usually the location name, for example "Valerie C. Woodard Center".',
        'maxlength' => 150,
      ]) + [
        'intro' => [
          'type' => 'textarea',
          'title' => 'Intro (optional)',
          'rows' => 2,
          'maxlength' => 400,
          'description' => 'Plain text, shown under the heading. Pasted text keeps no Word or Outlook formatting.',
          'group' => 'intro',
        ],
        'name' => [
          'type' => 'text',
          'title' => 'Location name for links (optional)',
          'maxlength' => 150,
          'description' => 'Screen readers hear it in the link text, for example "Get directions to Valerie C. Woodard Center". Leave empty to use the heading.',
          'group' => 'location',
        ],
        'street' => [
          'type' => 'text',
          'title' => 'Street address',
          'maxlength' => 200,
          'required' => TRUE,
          'description' => 'For example "3205 Freedom Drive, Suite 1000".',
          'group' => 'location',
        ],
        'city' => [
          'type' => 'text',
          'title' => 'City, state and ZIP',
          'maxlength' => 120,
          'required' => TRUE,
          'description' => 'For example "Charlotte, NC 28208".',
          'group' => 'location',
        ],
        'destination' => [
          'type' => 'text',
          'title' => 'Directions address (optional)',
          'maxlength' => 250,
          'description' => 'Only when Google Maps should go somewhere other than the street address, for example a parking deck entrance. Leave empty to use the street address and city.',
          'group' => 'location',
        ],
        'directions_text' => [
          'type' => 'text',
          'title' => 'Directions button link text',
          'maxlength' => 80,
          'default' => 'Get directions',
          'description' => 'The button opens Google Maps directions to the address (no API key needed). Screen readers also hear the location name.',
          'group' => 'location',
        ],
        'directions_new_tab' => [
          'type' => 'checkbox',
          'title' => 'Open Google Maps in a new tab',
          'default' => TRUE,
          'description' => 'Screen readers hear "(opens in a new tab)" as part of the link.',
          'group' => 'location',
        ],
        'hours_notes' => [
          'type' => 'textarea',
          'title' => 'Hours notes (optional)',
          'rows' => 2,
          'maxlength' => 600,
          'description' => 'One note per line, shown under the hours.',
          'group' => 'hours',
        ],
        'hours_more_url' => [
          'type' => 'url',
          'title' => 'More hours information link (optional)',
          'maxlength' => 2048,
          'description' => 'Shown under the hours as a "More hours information" link, for example a holiday schedule page. Blocks from 1.0.x get the old "Hours and contact" button link here automatically. Starts with /, #, https:// or http://.',
          'group' => 'hours',
        ],
        'phone' => [
          'type' => 'tel',
          'title' => 'Phone (optional)',
          'maxlength' => 40,
          'size' => 24,
          'description' => 'For example 980-314-1000, or a short number: 211, 311, 411, 511, 711 or 911. Shown as a link phones can call.',
          'group' => 'hours',
        ],
        'email' => [
          'type' => 'email',
          'title' => 'Email (optional)',
          'maxlength' => 254,
          'description' => 'For example woodardcenter@MeckNC.gov. Shown as an email link.',
          'group' => 'hours',
        ],
        'contact_more_text' => [
          'type' => 'text',
          'title' => 'More contact info link text (optional)',
          'maxlength' => 80,
          'description' => 'For example "Staff contacts by service".',
          'group' => 'hours',
        ],
        'contact_more_url' => [
          'type' => 'url',
          'title' => 'More contact info link (optional)',
          'maxlength' => 2048,
          'description' => 'Both fields are needed to show the link. Starts with /, #, https:// or http://.',
          'group' => 'hours',
        ],
        'map_type' => [
          'type' => 'radios',
          'title' => 'Map type',
          'options' => [
            'none' => 'None',
            'image' => 'Map image',
            'google' => 'Embedded Google map',
          ],
          'option_descriptions' => [
            'none' => 'The card shows the address and the map description only.',
            'image' => 'A map or site plan image from Acquia DAM (Widen) or the Media Library.',
            'google' => 'An interactive Google map of the address. No upload needed.',
          ],
          // Empty means "not chosen yet": LocationMapCardData::upgrade()
          // picks Map image or None for 1.0.x blocks and Google for new ones.
          'default' => '',
          'group' => 'map',
        ],
        'map_from' => [
          'type' => 'radios',
          'title' => 'Show on the map',
          'options' => [
            'address' => 'Street address and city',
            'destination' => 'Directions address',
          ],
          'option_descriptions' => [
            'destination' => 'Uses the Directions address from "Address and directions". If it is empty, the street address is used.',
          ],
          'default' => 'address',
          'group' => 'map',
          'map_types' => ['google'],
        ],
        'map_zoom' => [
          'type' => 'select',
          'title' => 'Zoom',
          'options' => [
            '' => 'Automatic (Google decides)',
            '12' => 'City (12)',
            '14' => 'Neighborhood (14)',
            '16' => 'Streets (16)',
            '17' => 'Block (17)',
            '18' => 'Building (18)',
          ],
          'default' => '',
          'description' => 'How close the map starts. Visitors can still zoom in and out.',
          'group' => 'map',
          'map_types' => ['google'],
        ],
        'map_click_to_load' => [
          'type' => 'checkbox',
          'title' => 'Click to load',
          'default' => FALSE,
          'description' => 'Off: the map loads with the page. On: show a placeholder with a "Load interactive map" button, so nothing loads from Google (and no Google cookies are set) until a visitor asks.',
          'group' => 'map',
          'map_types' => ['google'],
        ],
        'map_image' => [
          'type' => 'media',
          'title' => 'Map image',
          'description' => 'A map or site plan image from Acquia DAM (Widen) or the Media Library.',
          'group' => 'map',
          'map_types' => ['image'],
        ],
        // 1.1.5: the shared "Alternative text" choice (meck_component_base
        // AltText). 1.1.4's "Map of NAME" choice is now written alt text.
        'map_alt' => [
          'type' => 'radios',
          'title' => 'Alternative text',
          'options' => [
            'media' => "Use the image's own alt text",
            'decorative' => 'Decorative: the text next to it already says it',
            'custom' => 'Write alt text for this block only',
          ],
          'default' => 'media',
          'description' => 'What a screen reader says for the map. The map description below is always shown as text, so a short alt text is enough, for example "Map of the Hal Marshall Center".',
          'group' => 'map',
          'map_types' => ['image'],
        ],
        'map_alt_text' => [
          'type' => 'text',
          'title' => 'Alt text for this block',
          'maxlength' => 300,
          'description' => 'For example: "Map of the Hal Marshall Center and its parking lot."',
          'group' => 'map',
          'map_types' => ['image'],
        ],
        'map_description' => [
          'type' => 'textarea',
          'title' => 'Map description',
          'rows' => 3,
          'maxlength' => 800,
          'required' => TRUE,
          'description' => 'Required. Say in words where the building is and how to find the entrance: cross streets, landmarks, parking. Shown under the map (or on its own with Map type "None"), so people who cannot see or use the map get the same facts.',
          'group' => 'map',
        ],
        'layout' => [
          'type' => 'select',
          'title' => 'Layout',
          'options' => [
            'left' => 'Map on the left, details on the right',
            'top' => 'Map on top, details below',
          ],
          'default' => 'left',
          'description' => 'On phones the map is always on top. With Map type "None", the details take the full width.',
          'group' => 'map',
        ],
        'parking' => [
          'type' => 'textarea',
          'title' => 'Parking (optional)',
          'rows' => 3,
          'maxlength' => 800,
          'description' => 'One item per line, for example "Free lot on Freedom Drive". Leave empty to hide the Parking section.',
          'group' => 'details',
        ],
        'routes' => [
          'type' => 'text',
          'title' => 'Bus or train routes (optional)',
          'maxlength' => 200,
          'description' => 'Separate with commas, for example "1, 7, 34". Shown as route tags.',
          'group' => 'details',
        ],
        'transit' => [
          'type' => 'textarea',
          'title' => 'Transit (optional)',
          'rows' => 3,
          'maxlength' => 800,
          'description' => 'One item per line, for example "Stop at Freedom Dr and Ashley Rd, 2-minute walk". Leave this, the routes and the trip link empty to hide the Transit section.',
          'group' => 'details',
        ],
        'transit_link_text' => [
          'type' => 'text',
          'title' => 'Trip planner link text (optional)',
          'maxlength' => 80,
          'default' => 'Plan a trip on CATS',
          'group' => 'details',
        ],
        'transit_link_url' => [
          'type' => 'url',
          'title' => 'Trip planner link (optional)',
          'maxlength' => 2048,
          'description' => 'For example the CATS trip planner. Leave empty for no link.',
          'group' => 'details',
        ],
        'accessibility' => [
          'type' => 'textarea',
          'title' => 'Building accessibility (optional)',
          'rows' => 4,
          'maxlength' => 1000,
          'description' => 'One feature per line, for example "Step-free entrance on Freedom Drive" or "Hearing loop at the front desk". Leave empty to hide the section.',
          'group' => 'details',
        ],
        // 1.1.8: MeckNC Colors palette picker (meck_component_base 1.4.2);
        // saved values stay the theme names.
        'button_color' => DisplayOptions::buttonColorField([
          'title' => 'Button color',
          'default' => '',
          'description' => 'Applies to the Get directions button and the Load interactive map button. Only colors that keep the text easy to read are listed.',
          'group' => 'display',
        ]),
        // 1.1.8: MeckNC Colors palette picker (meck_component_base 1.4.2);
        // saved values stay the theme names.
        'background' => DisplayOptions::backgroundField([
          'title' => 'Background',
          'default' => '',
          'group' => 'display',
        ]),
      ],
      'lists' => [
        'hours' => [
          'label' => 'Hours',
          'plural' => 'Hours',
          'description' => 'Add one row per day or range of days: pick the First day, an optional Last day for a range, and the Opens and Closes times, or check "Closed all day". The card lists the days and the times side by side in AP Style, for example "Monday to Friday" with "8 a.m. to 5 p.m.", "Saturday" with "9 a.m. to noon" and "Sunday" with "Closed". Leave the first day empty to hide the Hours rows.',
          'group' => 'hours',
          'weight' => -1000,
          'min' => 1,
          'max' => 7,
          'summary_callback' => [LocationMapCardHours::class, 'summary'],
          'fields' => [
            'first_day' => [
              'type' => 'select',
              'title' => 'First day',
              'options' => ['' => '- Choose a day -'] + LocationMapCardHours::DAYS,
              'default' => '',
              'counts' => TRUE,
            ],
            'last_day' => [
              'type' => 'select',
              'title' => 'Last day (optional)',
              'options' => ['' => '- Same day -'] + LocationMapCardHours::DAYS,
              'default' => '',
            ],
            'opens' => [
              'type' => 'select',
              'title' => 'Opens',
              'options' => LocationMapCardHours::times(),
              'default' => '08:00',
            ],
            'closes' => [
              'type' => 'select',
              'title' => 'Closes',
              'options' => LocationMapCardHours::times(),
              'default' => '17:00',
            ],
            'closed' => [
              'type' => 'checkbox',
              'title' => 'Closed all day',
              'default' => FALSE,
            ],
          ],
        ],
      ],
    ];
  }

  /**
   * Extra validation.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Messages keyed by path (section.FIELD or lists.LIST.INDEX.FIELD).
   */
  public static function validate(array $section): array {
    $errors = [];
    if (trim((string) ($section['transit_link_url'] ?? '')) !== '' && trim((string) ($section['transit_link_text'] ?? '')) === '') {
      $errors['section.transit_link_text'] = new TranslatableMarkup('Add the trip planner link text, or clear the trip planner link.');
    }
    $more_text = trim((string) ($section['contact_more_text'] ?? ''));
    $more_url = trim((string) ($section['contact_more_url'] ?? ''));
    if ($more_url !== '' && $more_text === '') {
      $errors['section.contact_more_text'] = new TranslatableMarkup('Add the more contact info link text, or clear the more contact info link.');
    }
    elseif ($more_text !== '' && $more_url === '') {
      $errors['section.contact_more_url'] = new TranslatableMarkup('Add the more contact info link, or clear the more contact info link text.');
    }
    foreach (['hours_more_url', 'contact_more_url', 'transit_link_url'] as $key) {
      $url = trim((string) ($section[$key] ?? ''));
      if ($url !== '' && preg_match('/^(mailto|tel):/i', $url)) {
        $errors["section.$key"] = new TranslatableMarkup('Use a page link here (starts with /, #, https:// or http://).');
      }
    }
    if (($section['map_type'] ?? '') === 'image' && ($section['map_image'] ?? '') === '') {
      $errors['section.map_image'] = new TranslatableMarkup('Choose a map image, or choose another Map type.');
    }
    elseif (($section['map_type'] ?? '') === 'image') {
      $alt_error = AltText::error((string) ($section['map_alt'] ?? ''), (string) ($section['map_alt_text'] ?? ''), AltText::mediaAlt(AltText::loadMedia((string) $section['map_image'])), TRUE);
      if ($alt_error) {
        $errors['section.map_alt'] = $alt_error;
      }
    }
    foreach ($section['hours'] ?? [] as $i => $row) {
      if (!is_array($row) || ($row['first_day'] ?? '') === '') {
        continue;
      }
      foreach (LocationMapCardHours::validateRow($row) as $field => $message) {
        $errors["lists.hours.$i.$field"] = new TranslatableMarkup('Hours @n: @message', ['@n' => $i + 1, '@message' => $message]);
      }
    }
    return $errors;
  }

  /**
   * Alters the editor form.
   *
   * Shows the Google map settings or the map image fields for the chosen
   * Map type (#states; without JavaScript every field shows), adds the
   * read-only map title, the Contact sub-heading and the "Closed all day"
   * switch for each hours row.
   */
  public static function alterElement(array &$element, array $section): void {
    $parents = $element['#parents'] ?? [];
    $name = static function (array $path) use ($parents): string {
      $all = array_merge($parents, $path);
      $first = array_shift($all);
      return $first . ($all ? '[' . implode('][', $all) . ']' : '');
    };
    $type = ':input[name="' . $name(['map', 'map_type']) . '"]';
    $definition = static::definition();
    foreach ($definition['section'] as $field => $def) {
      if (empty($def['map_types']) || !isset($element['map'][$field])) {
        continue;
      }
      $conditions = [];
      foreach ($def['map_types'] as $value) {
        $conditions[] = [$type => ['value' => $value]];
      }
      $element['map'][$field]['#states']['visible'] = count($conditions) === 1 ? $conditions[0] : $conditions;
      $class = in_array('google', $def['map_types'], TRUE) ? 'lmc-builder__google' : 'lmc-builder__image';
      if (($element['map'][$field]['#type'] ?? '') === 'fieldset' || !empty($element['map'][$field]['#meck_media_picker'])) {
        $element['map'][$field]['#attributes']['class'][] = $class;
      }
      else {
        $element['map'][$field]['#wrapper_attributes']['class'][] = $class;
      }
    }
    if (isset($element['map']['map_alt'], $element['map']['map_alt_text'])) {
      $picked = AltText::loadMedia((string) ($section['map_image'] ?? ''));
      AltText::decorate($element['map']['map_alt'], $element['map']['map_alt_text'], AltText::mediaAlt($picked), implode('-', $parents) . '-map', $picked !== NULL);
    }
    if (isset($element['map']['map_click_to_load'])) {
      $weight = $element['map']['map_click_to_load']['#weight'];
      $element['map']['map_title'] = [
        '#type' => 'item',
        '#title' => new TranslatableMarkup('Map title for screen readers'),
        // The value is a child, not #markup: core applies #states to an
        // item's wrapper only when its #markup is empty.
        'value' => [
          '#markup' => '<p class="lmc-builder__readonly">' . Html::escape(LocationMapCardRenderer::mapTitle(LocationMapCardRenderer::placeName($section))) . '</p>',
        ],
        '#description' => new TranslatableMarkup('Built from the Location name (or the title). Screen readers hear it on the map and on its Skip map link. Saved changes to the name show here the next time the form opens.'),
        '#weight' => $weight + 0.1,
        '#wrapper_attributes' => ['class' => ['lmc-builder__google']],
        '#states' => ['visible' => [$type => ['value' => 'google']]],
      ];
      $element['map']['map_kept'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['lmc-builder__note']],
        '#weight' => $weight + 0.2,
        '#states' => ['visible' => [$type => ['value' => 'google']]],
        'text' => [
          '#markup' => new TranslatableMarkup('The Map image and Alternative text fields are hidden while "Embedded Google map" is selected. Their values are kept, so switching back restores the image.'),
        ],
      ];
    }
    if (isset($element['hours']['phone'])) {
      $element['hours']['contact_heading'] = [
        '#type' => 'html_tag',
        // An h2: the form's own heading is the page h1 (full-page form) or
        // the dialog's h2 title (off-canvas), so an h3 here skips a level.
        '#tag' => 'h2',
        '#value' => new TranslatableMarkup('Contact'),
        '#attributes' => ['class' => ['lmc-builder__subhead']],
        '#weight' => $element['hours']['phone']['#weight'] - 0.5,
      ];
    }
    foreach ($element['hours']['hours']['items'] ?? [] as $i => $box) {
      if (!is_int($i) || !isset($box['closed'])) {
        continue;
      }
      $closed = ':input[name="' . $name(['hours', 'hours', 'items', $i, 'closed']) . '"]';
      foreach (['opens', 'closes'] as $field) {
        $element['hours']['hours']['items'][$i][$field]['#states']['disabled'] = [$closed => ['checked' => TRUE]];
      }
      $element['hours']['hours']['items'][$i]['#attributes']['class'][] = 'lmc-builder__hours-row';
    }
  }

  /**
   * Editor notes for the Layout Builder preview.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup[]
   *   Notes; visitors do not see them.
   */
  public static function editorNotes(array $section): array {
    $notes = [];
    $type = (string) ($section['map_type'] ?? '');
    if ($type === 'none') {
      $notes[] = new TranslatableMarkup('Editor note: Map type is "None", so the card shows the address and the map description only. Visitors do not see this note.');
    }
    elseif ($type === 'image' && LocationMapCardData::loadMedia((string) ($section['map_image'] ?? '')) === NULL) {
      $notes[] = new TranslatableMarkup('Editor note: the map image is missing or no longer exists, so the card shows the address and the map description only. Choose another image or another Map type. Visitors do not see this note.');
    }
    elseif ($type === 'google' && LocationMapCardRenderer::apiKey() === '') {
      $notes[] = new TranslatableMarkup('Editor note: the Google map uses the keyless embed, which Google does not document and may change. For the official Maps Embed API, enable Responsive Google Map and add its API key. Visitors do not see this note.');
    }
    $desc = trim((string) ($section['map_description'] ?? ''));
    if ($desc !== '' && mb_strlen($desc) < 40) {
      $notes[] = new TranslatableMarkup('Editor note: the map description is short. Say where the building is and how to find the entrance (cross streets, landmarks, parking), so people who cannot see the map get the same facts. Visitors do not see this note.');
    }
    $vague = '/^(click here|here|more|read more|learn more|link|go|map)$/i';
    foreach (['directions_text', 'contact_more_text', 'transit_link_text'] as $key) {
      if (preg_match($vague, trim((string) ($section[$key] ?? '')))) {
        $notes[] = new TranslatableMarkup('Editor note: a link says "@t". Say where it goes, for example "Staff contacts by service". Visitors do not see this note.', ['@t' => $section[$key]]);
      }
    }
    return $notes;
  }

}
