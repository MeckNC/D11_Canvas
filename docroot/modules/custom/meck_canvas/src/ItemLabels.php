<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItem;
use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItemList;
use Drupal\Component\Utility\Unicode;
use Drupal\Core\Entity\FieldableEntityInterface;

/**
 * Names each item in Canvas's Layers panel after its own text.
 *
 * Canvas keeps a name for each placed item and the Layers panel shows it
 * (patches/canvas-layer-names.patch); without one, eight quick links all
 * read "Quick link". This names an item "<component> · <its text>", for
 * example "Quick link · Facebook", whenever the page is saved. A name it
 * gave earlier is renewed when the text changes; any other name is kept.
 */
final class ItemLabels {

  /**
   * Settings read for the name, first match wins.
   */
  private const KEYS = ['label', 'title', 'heading', 'button_1_label', 'primary_text', 'button_text', 'story_title', 'text', 'body', 'form_id', 'part'];

  /**
   * Longest text kept in a name.
   */
  private const MAX = 40;

  /**
   * Separates the component's name from the item's text.
   */
  public const SEPARATOR = ' · ';

  /**
   * Names the items of every component tree on the entity.
   */
  public static function apply(FieldableEntityInterface $entity): void {
    foreach ($entity->getFieldDefinitions() as $name => $definition) {
      if ($definition->getType() !== ComponentTreeItem::PLUGIN_ID) {
        continue;
      }
      $tree = $entity->get($name);
      if (!$tree instanceof ComponentTreeItemList) {
        continue;
      }
      foreach ($tree as $item) {
        if ($item instanceof ComponentTreeItem) {
          static::name($item);
        }
      }
    }
  }

  /**
   * Names one item, unless it has a name that is not one of ours.
   */
  public static function name(ComponentTreeItem $item): void {
    try {
      $component = $item->getComponent();
      if ($component === NULL) {
        return;
      }
      $type = (string) $component->label();
      $current = (string) ($item->getLabel() ?? '');
      if ($current !== '' && $current !== $type && !str_starts_with($current, $type . self::SEPARATOR)) {
        return;
      }
      $text = static::text($item->getInputs() ?? []);
      $label = $text === '' ? NULL : $type . self::SEPARATOR . $text;
      if ($label !== ($current === '' ? NULL : $current)) {
        $item->setLabel($label);
      }
    }
    catch (\Throwable) {
      // A name is a convenience; never stop a save over it.
    }
  }

  /**
   * The item's own text, short and plain, or ''.
   */
  public static function text(array $inputs): string {
    foreach (self::KEYS as $key) {
      $value = static::plain($inputs[$key] ?? NULL);
      if ($value !== '') {
        return Unicode::truncate($value, self::MAX, TRUE, TRUE);
      }
    }
    return '';
  }

  /**
   * A stored input as plain text: static values, formatted text, links.
   */
  private static function plain(mixed $value): string {
    // Stored static prop sources wrap the value.
    if (is_array($value) && array_key_exists('value', $value)) {
      $value = $value['value'];
    }
    // Formatted text: ['value' => html, 'format' => ...].
    if (is_array($value) && array_key_exists('value', $value) && is_string($value['value'])) {
      $value = $value['value'];
    }
    if (!is_string($value) && !is_int($value)) {
      return '';
    }
    $text = html_entity_decode(strip_tags(str_replace('<', ' <', (string) $value)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim((string) preg_replace('/\s+/u', ' ', $text));
  }

}
