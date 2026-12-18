<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Plugin\FieldTextExtractor;

use Drupal\ai_translate\Attribute\FieldTextExtractor;
use Drupal\ai_translate\Plugin\FieldTextExtractor\FieldExtractorBase;
use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItem;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Lets AI Translate translate the text of a page built in Canvas.
 *
 * Canvas pages are translated "symmetrically": each language shares the
 * page's sections and items, and only their text differs. This offers each
 * item's text settings to the translator: plain text (headings, labels,
 * button text) and formatted text. Links, colors, icons, choices from a list
 * and anything with a pattern are left as they are, going by the component's
 * own settings schema. Blocks placed in Canvas are left as they are.
 *
 * Only used when AI Translate is turned on.
 */
#[FieldTextExtractor(
  id: 'meck_canvas_component_tree',
  label: new TranslatableMarkup('Canvas sections'),
  field_types: ['component_tree'],
)]
final class CanvasFieldExtractor extends FieldExtractorBase {

  /**
   * {@inheritdoc}
   */
  public function getColumns(): array {
    return ['value'];
  }

  /**
   * {@inheritdoc}
   */
  public function shouldExtract(ContentEntityInterface $entity, FieldDefinitionInterface $fieldDefinition): bool {
    return $fieldDefinition->isTranslatable();
  }

  /**
   * {@inheritdoc}
   */
  public function extract(ContentEntityInterface $entity, string $fieldName): array {
    $meta = [];
    foreach ($entity->get($fieldName) as $delta => $item) {
      if (!$item instanceof ComponentTreeItem) {
        continue;
      }
      $inputs = $item->getInputs() ?? [];
      foreach (static::textProps($item) as $prop) {
        $text = static::read($inputs[$prop] ?? NULL);
        if ($text === NULL || trim(strip_tags($text)) === '') {
          continue;
        }
        $meta[] = [
          'delta' => $delta,
          'parents' => [$prop],
          '_columns' => ['value'],
          'value' => $text,
        ];
      }
    }
    return $meta;
  }

  /**
   * {@inheritdoc}
   */
  public function setValue(ContentEntityInterface $entity, string $fieldName, array $textMeta): void {
    $list = $entity->get($fieldName);
    foreach ($textMeta as $delta => $props) {
      $item = $list->get($delta);
      if (!$item instanceof ComponentTreeItem || !is_array($props)) {
        continue;
      }
      $inputs = $item->getInputs() ?? [];
      foreach ($props as $prop => $value) {
        if (!is_array($value) || !isset($value['value']) || !is_string($value['value']) || !array_key_exists($prop, $inputs)) {
          continue;
        }
        $inputs[$prop] = static::write($inputs[$prop], $value['value']);
      }
      $item->setInput($inputs);
    }
  }

  /**
   * The component's settings that hold text people read.
   *
   * @return string[]
   */
  public static function textProps(ComponentTreeItem $item): array {
    $component = $item->getComponent();
    if ($component === NULL || !str_starts_with((string) $component->id(), 'sdc.')) {
      return [];
    }
    [, $provider, $name] = explode('.', (string) $component->id(), 3) + [NULL, '', ''];
    try {
      $sdc = \Drupal::service('plugin.manager.sdc')->find("$provider:$name");
    }
    catch (\Throwable) {
      return [];
    }
    $props = [];
    foreach ($sdc->metadata->schema['properties'] ?? [] as $prop => $schema) {
      if (($schema['type'] ?? NULL) !== 'string' || isset($schema['enum']) || isset($schema['pattern']) || isset($schema['$ref'])) {
        continue;
      }
      if (isset($schema['format']) && $schema['format'] !== '') {
        // Links, emails, dates.
        continue;
      }
      if (preg_match('/(^|_)(url|link|href|anchor|id|icon|color|image|date)$/', $prop)) {
        continue;
      }
      $props[] = $prop;
    }
    return $props;
  }

  /**
   * A stored input's text, or NULL.
   */
  private static function read(mixed $value): ?string {
    if (is_string($value)) {
      return $value;
    }
    if (is_array($value) && array_key_exists('value', $value)) {
      return static::read($value['value']);
    }
    return NULL;
  }

  /**
   * A stored input with its text replaced, in the same shape.
   */
  private static function write(mixed $stored, string $text): mixed {
    if (is_string($stored)) {
      return $text;
    }
    if (is_array($stored) && array_key_exists('value', $stored)) {
      $stored['value'] = static::write($stored['value'], $text);
    }
    return $stored;
  }

}
