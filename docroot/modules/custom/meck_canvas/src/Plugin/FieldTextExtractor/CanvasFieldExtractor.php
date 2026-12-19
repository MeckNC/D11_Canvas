<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Plugin\FieldTextExtractor;

use Drupal\ai_translate\Attribute\FieldTextExtractor;
use Drupal\ai_translate\Plugin\FieldTextExtractor\FieldExtractorBase;
use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItem;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\TypedData\TraversableTypedDataInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Lets AI Translate translate the text of a page built in Canvas.
 *
 * Canvas pages are translated "symmetrically": each language shares the
 * page's sections and items, and only their text differs. This offers each
 * item's text settings to the translator: plain text (headings, labels,
 * button text) and formatted text. Links, colors, icons, choices from a list
 * and anything with a pattern are left as they are, going by the component's
 * own settings schema.
 *
 * Blocks placed in Canvas (such as the hero with search) are translated too
 * (0.14.4): the settings their block schema marks as translatable text
 * (types "label" and "text") are offered, at any depth; everything else in
 * the block's settings is left as it is.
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
      foreach (static::blockTexts($item) as $path => $text) {
        $meta[] = [
          'delta' => $delta,
          'parents' => [self::BLOCK_PREFIX . $path],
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
        if (!is_array($value) || !isset($value['value']) || !is_string($value['value'])) {
          continue;
        }
        // A block setting, by its path in the block's settings.
        if (str_starts_with((string) $prop, self::BLOCK_PREFIX)) {
          $parents = explode('/', substr((string) $prop, strlen(self::BLOCK_PREFIX)));
          if (is_string(NestedArray::getValue($inputs, $parents))) {
            NestedArray::setValue($inputs, $parents, $value['value']);
          }
          continue;
        }
        if (!array_key_exists($prop, $inputs)) {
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
   * Marks a block setting's path (parts joined with "/") in the text list.
   */
  private const BLOCK_PREFIX = 'block:';

  /**
   * A block's readable text settings: path => text.
   *
   * Goes by the block's settings schema (block.settings.PLUGIN_ID): a value
   * whose type is translatable ("label", "text" and the like) is text people
   * read; links, colors, IDs and choices are not.
   *
   * @return array<string, string>
   */
  public static function blockTexts(ComponentTreeItem $item): array {
    $component = $item->getComponent();
    if ($component === NULL || !str_starts_with((string) $component->id(), 'block.')) {
      return [];
    }
    $plugin = substr((string) $component->id(), strlen('block.'));
    $inputs = $item->getInputs() ?? [];
    $typed = \Drupal::service('config.typed');
    $name = 'block.settings.' . $plugin;
    if (!$typed->hasConfigSchema($name)) {
      return [];
    }
    try {
      $data = $typed->createFromNameAndData($name, $inputs);
    }
    catch (\Throwable) {
      return [];
    }
    $texts = [];
    $walk = function ($element, array $parents) use (&$walk, &$texts): void {
      if ($element instanceof TraversableTypedDataInterface) {
        foreach ($element as $key => $child) {
          $walk($child, array_merge($parents, [(string) $key]));
        }
        return;
      }
      $value = $element->getValue();
      $definition = $element->getDataDefinition();
      $translatable = !empty($definition['translatable']) || in_array($definition->getDataType(), ['label', 'text'], TRUE);
      if ($parents && $translatable && is_string($value) && trim(strip_tags($value)) !== '') {
        $texts[implode('/', $parents)] = $value;
      }
    };
    $walk($data, []);
    // The block's admin label is shown only when "Display title" is on.
    if (empty($inputs['label_display'])) {
      unset($texts['label']);
    }
    return $texts;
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
