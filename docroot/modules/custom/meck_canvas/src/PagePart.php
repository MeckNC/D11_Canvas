<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

/**
 * What the Page details component can show, by its "part" setting.
 */
final class PagePart {

  /**
   * Parts shown by a block that reads the page.
   */
  public const BLOCKS = [
    'event_banner' => 'meck_event_banner',
    'event_info' => 'meck_event_info',
    'event_contacts' => 'meck_event_contacts',
    'event_dates' => 'meck_event_future_dates',
    'event_related' => 'meck_event_related',
    'property_header' => 'meck_property_header',
    'property_details' => 'meck_property_details',
    'property_map' => 'meck_property_map',
  ];

  /**
   * Parts shown by a field, as in the standard Layout Builder pages.
   */
  public const FIELDS = [
    'about' => ['field' => 'field_details', 'formatter' => ['type' => 'text_default']],
    'address' => ['field' => 'field_address', 'formatter' => ['type' => 'address_default']],
    'location' => [
      'field' => 'field_location',
      'formatter' => ['type' => 'string', 'settings' => ['link_to_entity' => FALSE]],
    ],
  ];

}
