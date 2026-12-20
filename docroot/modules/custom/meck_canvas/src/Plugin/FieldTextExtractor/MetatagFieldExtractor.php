<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Plugin\FieldTextExtractor;

use Drupal\ai_translate\Attribute\FieldTextExtractor;
use Drupal\ai_translate\Plugin\FieldTextExtractor\FieldExtractorBase;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Translates a page's own meta tags (meck_canvas 0.32.0, Mike, Dec. 20).
 *
 * A page's Metatag overrides (title, description, social share text) were
 * copied in English to each translation; AI Translate now translates them.
 * Values with tokens such as [node:title] are left alone: the tokens fill
 * in the translated text themselves.
 */
#[FieldTextExtractor(
  id: 'meck_metatag',
  label: new TranslatableMarkup('Meta tags'),
  field_types: ['metatag'],
)]
class MetatagFieldExtractor extends FieldExtractorBase {

  /**
   * Meta tags that hold text for people.
   */
  private const TAGS = ['title', 'description', 'abstract', 'keywords', 'og_title', 'og_description', 'og_image_alt', 'twitter_cards_title', 'twitter_cards_description', 'twitter_cards_image_alt', 'schema_article_name', 'schema_article_description', 'schema_web_page_name', 'schema_web_page_description'];

  public function getColumns(): array {
    return self::TAGS;
  }

  private static function decode(string $value): array {
    $tags = json_decode($value, TRUE);
    if (!is_array($tags)) {
      $tags = @unserialize($value, ['allowed_classes' => FALSE]);
    }
    return is_array($tags) ? $tags : [];
  }

  public function extract(ContentEntityInterface $entity, string $fieldName): array {
    $out = [];
    foreach ($entity->get($fieldName) as $delta => $item) {
      $tags = self::decode((string) $item->value);
      $piece = ['delta' => $delta, '_columns' => []];
      foreach (self::TAGS as $tag) {
        $text = $tags[$tag] ?? '';
        if (is_string($text) && trim($text) !== '' && !str_contains($text, '[')) {
          $piece['_columns'][] = $tag;
          $piece[$tag] = $text;
        }
      }
      if ($piece['_columns']) {
        $out[] = $piece;
      }
    }
    return $out;
  }

  public function setValue(ContentEntityInterface $entity, string $fieldName, array $textMeta): void {
    $values = $entity->get($fieldName)->getValue();
    foreach ($textMeta as $delta => $piece) {
      $raw = (string) ($values[$delta]['value'] ?? '');
      $json = is_array(json_decode($raw, TRUE));
      $tags = self::decode($raw);
      foreach (self::TAGS as $tag) {
        if (isset($piece[$tag]) && is_string($piece[$tag]) && trim($piece[$tag]) !== '') {
          $tags[$tag] = trim(strip_tags($piece[$tag]));
        }
      }
      $values[$delta]['value'] = $json || $raw === '' ? json_encode($tags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : serialize($tags);
    }
    $entity->set($fieldName, $values);
  }

}
