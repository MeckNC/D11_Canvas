<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks;

use Drupal\block_content\BlockContentInterface;
use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItem;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\TypedData\TraversableTypedDataInterface;
use Drupal\layout_builder\Field\LayoutSectionItemList;
use Drupal\layout_builder\SectionComponent;
use Drupal\meck_canvas\Plugin\FieldTextExtractor\CanvasFieldExtractor;
use Drupal\node\NodeInterface;

/**
 * Every text on a page that an editor wrote, and a way to put one back.
 *
 * Fields, Canvas components, Layout Builder components and Layout Builder's
 * inline blocks. Each text has a key that says where it is.
 */
final class Texts {

  private const FORMATTED = ['text', 'text_long', 'text_with_summary'];

  /**
   * Plain fields that hold sentences, not codes, names or addresses.
   */
  private const PLAIN = '/(title|heading|summary|caption|description|intro|teaser|label)/';

  /**
   * All texts, by key.
   *
   * @return array<string, array{text: string, html: bool, role: string}>
   *   "role" is title, plain or body. The title gets fewer changes.
   */
  public static function of(NodeInterface $node): array {
    $out = self::fields($node, 'f');
    foreach ($node->getFields(FALSE) as $name => $items) {
      $type = $items->getFieldDefinition()->getType();
      if ($type === 'component_tree') {
        foreach ($items as $delta => $item) {
          if (!$item instanceof ComponentTreeItem) {
            continue;
          }
          foreach (self::component($item) as $prop => $text) {
            $out["c|$name|$delta|$prop"] = self::row($text);
          }
        }
      }
      elseif ($items instanceof LayoutSectionItemList) {
        foreach ($items->getSections() as $section) {
          foreach ($section->getComponents() as $uuid => $component) {
            $block = self::inlineBlock($component);
            if ($block) {
              $out += self::fields($block, "i|$name|$uuid");
              continue;
            }
            foreach (self::settings($component->get('configuration') ?? []) as $path => $text) {
              $out["l|$name|$uuid|$path"] = self::row($text);
            }
          }
        }
      }
    }
    return $out;
  }

  /**
   * Puts a text back in its place. FALSE when the place is gone.
   */
  public static function set(NodeInterface $node, string $key, string $text): bool {
    [$kind, $name, $where, $rest] = explode('|', $key, 4) + ['', '', '', ''];
    if ($kind === 'f') {
      return self::setField($node, $name, (int) $where, $rest, $text);
    }
    if (!$node->hasField($name)) {
      return FALSE;
    }
    if ($kind === 'c') {
      $item = $node->get($name)->get((int) $where);
      if (!$item instanceof ComponentTreeItem || !isset(self::component($item)[$rest])) {
        return FALSE;
      }
      $inputs = $item->getInputs() ?? [];
      if (str_starts_with($rest, 'block:')) {
        NestedArray::setValue($inputs, explode('/', substr($rest, 6)), $text);
      }
      else {
        $inputs[$rest] = self::write($inputs[$rest] ?? NULL, $text);
      }
      $item->setInput($inputs);
      return TRUE;
    }
    foreach ($node->get($name)->getSections() as $section) {
      $component = $section->getComponents()[$where] ?? NULL;
      if (!$component) {
        continue;
      }
      $configuration = $component->get('configuration') ?? [];
      if ($kind === 'l') {
        $parents = explode('/', $rest);
        if (!is_string(NestedArray::getValue($configuration, $parents))) {
          return FALSE;
        }
        NestedArray::setValue($configuration, $parents, $text);
      }
      else {
        // Layout Builder saves the changed block with the page, as after an
        // edit in its own form.
        $block = self::inlineBlock($component);
        [$field, $delta, $column] = explode('|', $rest) + ['', '0', 'value'];
        if (!$block || !self::setField($block, $field, (int) $delta, $column, $text)) {
          return FALSE;
        }
        $configuration['block_serialized'] = serialize($block);
      }
      $component->setConfiguration($configuration);
      return TRUE;
    }
    return FALSE;
  }

  private static function row(string $text, string $role = 'body', ?bool $html = NULL): array {
    $html ??= $text !== strip_tags($text);
    return ['text' => $text, 'html' => $html, 'role' => $html ? 'body' : $role];
  }

  /**
   * Texts in the entity's own fields.
   */
  private static function fields(ContentEntityInterface $entity, string $prefix): array {
    $out = [];
    foreach ($entity->getFields(FALSE) as $name => $items) {
      $type = $items->getFieldDefinition()->getType();
      $title = $name === $entity->getEntityType()->getKey('label');
      if ($name === 'revision_log' || ($title && !$entity instanceof NodeInterface)) {
        continue;
      }
      $columns = match (TRUE) {
        $title => ['value'],
        $type === 'text_with_summary' => ['value', 'summary'],
        in_array($type, self::FORMATTED, TRUE) => ['value'],
        in_array($type, ['string', 'string_long'], TRUE) && str_starts_with($name, 'field_') && preg_match(self::PLAIN, $name) => ['value'],
        default => [],
      };
      foreach ($columns ? $items : [] as $delta => $item) {
        foreach ($columns as $column) {
          $text = (string) ($item->get($column)->getValue() ?? '');
          if (trim(strip_tags($text, ['img', 'drupal-media'])) !== '') {
            $out["$prefix|$name|$delta|$column"] = self::row($text, $title ? 'title' : 'plain', in_array($type, self::FORMATTED, TRUE) ? NULL : FALSE);
          }
        }
      }
    }
    return $out;
  }

  private static function setField(ContentEntityInterface $entity, string $name, int $delta, string $column, string $text): bool {
    $item = $entity->hasField($name) ? $entity->get($name)->get($delta) : NULL;
    if (!$item) {
      return FALSE;
    }
    // The whole item, so that the processed text is made again.
    $item->setValue([$column => $text] + $item->getValue());
    return TRUE;
  }

  /**
   * A Canvas component's texts, by setting.
   */
  private static function component(ComponentTreeItem $item): array {
    if (!class_exists(CanvasFieldExtractor::class) || !\Drupal::moduleHandler()->moduleExists('meck_canvas')) {
      return [];
    }
    $out = [];
    $inputs = $item->getInputs() ?? [];
    foreach (CanvasFieldExtractor::textProps($item) as $prop) {
      $text = self::read($inputs[$prop] ?? NULL);
      if ($text !== NULL && trim(strip_tags($text, ['img', 'drupal-media'])) !== '') {
        $out[$prop] = $text;
      }
    }
    foreach (CanvasFieldExtractor::blockTexts($item) as $path => $text) {
      $out["block:$path"] = $text;
    }
    return $out;
  }

  /**
   * A Layout Builder component's readable settings, by path.
   *
   * Goes by the block's settings schema, as for blocks in Canvas.
   */
  private static function settings(array $configuration): array {
    $name = 'block.settings.' . ($configuration['id'] ?? '');
    $typed = \Drupal::service('config.typed');
    if (!$typed->hasConfigSchema($name)) {
      return [];
    }
    $out = [];
    $walk = static function ($element, array $parents) use (&$walk, &$out): void {
      if ($element instanceof TraversableTypedDataInterface) {
        foreach ($element as $key => $child) {
          $walk($child, [...$parents, (string) $key]);
        }
        return;
      }
      $value = $element->getValue();
      $definition = $element->getDataDefinition();
      if ($parents && is_string($value) && trim(strip_tags($value)) !== ''
        && (!empty($definition['translatable']) || in_array($definition->getDataType(), ['label', 'text'], TRUE))) {
        $out[implode('/', $parents)] = $value;
      }
    };
    try {
      $walk($typed->createFromNameAndData($name, $configuration), []);
    }
    catch (\Throwable) {
      return [];
    }
    if (empty($configuration['label_display'])) {
      unset($out['label']);
    }
    return $out;
  }

  /**
   * The block entity of a Layout Builder inline block, or NULL.
   */
  private static function inlineBlock(SectionComponent $component): ?ContentEntityInterface {
    $configuration = $component->get('configuration') ?? [];
    if (!str_starts_with((string) ($configuration['id'] ?? ''), 'inline_block:')) {
      return NULL;
    }
    if (!empty($configuration['block_serialized'])) {
      // Written by Layout Builder or by set() above, never by a visitor.
      // phpcs:ignore DrupalPractice.FunctionCalls.InsecureUnserialize
      $block = unserialize($configuration['block_serialized']);
    }
    elseif (!empty($configuration['block_revision_id'])) {
      $block = \Drupal::entityTypeManager()->getStorage('block_content')->loadRevision($configuration['block_revision_id']);
      $block = $block ? clone $block : NULL;
    }
    return ($block ?? NULL) instanceof BlockContentInterface ? $block : NULL;
  }

  private static function read(mixed $value): ?string {
    if (is_array($value) && array_key_exists('value', $value)) {
      return self::read($value['value']);
    }
    return is_string($value) ? $value : NULL;
  }

  private static function write(mixed $stored, string $text): mixed {
    if (is_array($stored) && array_key_exists('value', $stored)) {
      $stored['value'] = self::write($stored['value'], $text);
      return $stored;
    }
    return $text;
  }

}
