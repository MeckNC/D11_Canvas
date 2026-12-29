<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks;

use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItem;
use Drupal\Component\Serialization\Json;
use Drupal\layout_builder\Section;
use Drupal\node\NodeInterface;

/**
 * A fingerprint of what a page says, in its main language.
 *
 * Approvals belong to a fingerprint, not to a page: any later change to the
 * content gives another one, and then the page has to pass again. Moving a
 * page through the workflow, or saving it unchanged, keeps it.
 */
final class Fingerprint {

  /**
   * Fields that are about the page, not in it.
   */
  public const SKIP = [
    'nid', 'uuid', 'vid', 'langcode', 'type', 'status', 'uid', 'created', 'changed', 'promote', 'sticky',
    'default_langcode', 'revision_default', 'revision_timestamp', 'revision_uid', 'revision_log',
    'revision_translation_affected', 'moderation_state', 'path', 'publish_on', 'unpublish_on',
    'publish_state', 'unpublish_state', 'content_translation_source', 'content_translation_outdated',
    'content_translation_uid', 'content_translation_status', 'content_translation_created', 'content_translation_changed',
    'scheduled_publication', 'scheduled_moderation_state', 'menu_link',
  ];

  public static function of(NodeInterface $node): string {
    $node = clone $node->getUntranslated();
    $values = [];
    foreach ($node->getFields(FALSE) as $name => $items) {
      if (in_array($name, self::SKIP, TRUE)) {
        continue;
      }
      // Canvas tidies the settings of its components when it saves them. That
      // is not a change, so it is done here first.
      if ($items->getFieldDefinition()->getType() === 'component_tree') {
        foreach ($items as $item) {
          if ($item instanceof ComponentTreeItem) {
            $item->optimizeInputs();
          }
        }
      }
      $value = self::clean($items->getValue());
      // Canvas writes the default tags of the site into the page when it opens
      // it. They are made of tokens only; what a person wrote stays.
      if ($value !== NULL && $items->getFieldDefinition()->getType() === 'metatag') {
        $value = self::written($value);
      }
      if ($value !== NULL) {
        $values[$name] = $value;
      }
    }
    ksort($values);
    return hash('sha256', serialize($values));
  }

  /**
   * Meta tags without the ones that only repeat fields of the page.
   */
  private static function written(mixed $value): mixed {
    if (!is_array($value)) {
      return trim((string) preg_replace('~\[[^\[\]\s]+:[^\[\]]+\]|[|\s]~', '', (string) $value)) === '' ? NULL : $value;
    }
    return array_filter(array_map(self::written(...), $value), static fn(mixed $item): bool => $item !== NULL) ?: NULL;
  }

  /**
   * The same content always in the same shape; NULL for nothing.
   */
  public static function clean(mixed $value): mixed {
    if ($value instanceof Section) {
      $value = $value->toArray();
    }
    if (is_object($value) || $value === NULL || $value === '' || $value === []) {
      return NULL;
    }
    if (is_bool($value)) {
      return $value ? '1' : '0';
    }
    if (is_scalar($value)) {
      $text = (string) $value;
      if ($text !== '' && ($text[0] === '{' || $text[0] === '[')) {
        $data = Json::decode($text);
        if (is_array($data)) {
          return self::clean($data);
        }
      }
      // The editor writes "&nbsp;" and line breaks its own way.
      $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5);
      return trim((string) preg_replace(['~[\s\x{00A0}]+~u', '~>\s+<~', '~\s*/>~'], [' ', '><', '>'], $text));
    }
    $out = [];
    foreach ($value as $key => $item) {
      // Component versions and Layout Builder Plus ids change by themselves.
      if (in_array((string) $key, ['component_version', 'lb_plus', '_attributes'], TRUE)) {
        continue;
      }
      $item = self::clean($item);
      if ($item !== NULL) {
        $out[$key] = $item;
      }
    }
    if (!$out) {
      return NULL;
    }
    if (!array_is_list($value)) {
      ksort($out);
    }
    return $out;
  }

}
