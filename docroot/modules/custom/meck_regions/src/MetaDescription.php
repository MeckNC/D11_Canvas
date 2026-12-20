<?php

namespace Drupal\meck_regions;

use Drupal\node\NodeInterface;

/**
 * A meta description for pages whose summary is missing or copied.
 *
 * 1.0.20 (Mike, Dec. 12, 2026, #991): the node default description is the
 * page summary ([node:field_summary]). Park pages (meck_park) have no
 * summary, so 159 parks pages had no description, and copied summaries gave
 * 38 park project pages "Learn about Sheffield Park" and 12 athletics pages
 * "League Information". When the summary is empty, or the same summary is on
 * another published page of the same type, the description becomes the
 * page title plus "in Mecklenburg County" (parks say what the page offers).
 * A description typed into a page's own Meta tags field always wins.
 */
final class MetaDescription {

  /**
   * The description to use instead, or NULL to keep the configured one.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The page.
   * @param string $configured
   *   The description tag as configured (a token such as
   *   "[node:field_summary]", text from the page's Meta tags field, or '').
   */
  public static function fallback(NodeInterface $node, string $configured): ?string {
    $configured = trim($configured);
    // Text an editor typed for this page (anything but a bare summary token).
    if ($configured !== '' && !preg_match('/^\[node:(field_)?summary(:[a-z_]+)?\]$/', $configured)) {
      return NULL;
    }
    $summary = static::summary($node);
    if ($summary !== '' && !static::isShared($node, $summary) && !static::untranslated($node, $summary)) {
      return NULL;
    }
    return static::fromTitle($node);
  }

  /**
   * The page's summary as plain text, or ''.
   */
  public static function summary(NodeInterface $node): string {
    if (!$node->hasField('field_summary') || $node->get('field_summary')->isEmpty()) {
      return '';
    }
    $text = strip_tags((string) $node->get('field_summary')->value);
    return trim(preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5)));
  }

  /**
   * Whether a translated page still has the English summary (1.0.27, QA).
   *
   * A page translated before its summary was set as translatable keeps the
   * English text in Spanish and Vietnamese; the title-based description in
   * the page's language reads better than English until it is translated.
   */
  public static function untranslated(NodeInterface $node, string $summary): bool {
    if ($node->isDefaultTranslation()) {
      return FALSE;
    }
    return $summary === static::summary($node->getUntranslated());
  }

  /**
   * Whether another published page of the same type has the same summary.
   */
  public static function isShared(NodeInterface $node, string $summary): bool {
    if (!$node->hasField('field_summary')) {
      return FALSE;
    }
    try {
      $query = \Drupal::entityQuery('node')
        ->accessCheck(FALSE)
        ->condition('type', $node->bundle())
        ->condition('status', 1)
        ->condition('field_summary', $summary)
        ->range(0, 1);
      if (!$node->isNew()) {
        $query->condition('nid', $node->id(), '<>');
      }
      return (bool) $query->execute();
    }
    catch (\Throwable) {
      return FALSE;
    }
  }

  /**
   * The title-based description.
   */
  public static function fromTitle(NodeInterface $node): string {
    $title = trim(preg_replace('/\s+/u', ' ', (string) $node->label()));
    // In the page's language (meck_regions, Dec. 20, 2026): the sentence
    // around the title is translated with the site's other text.
    $options = ['langcode' => $node->language()->getId()];
    if ($node->bundle() === 'meck_park') {
      return (string) t('@title, a Mecklenburg County park: hours, amenities, address, contacts and map.', ['@title' => $title], $options);
    }
    return (string) t('@title in Mecklenburg County.', ['@title' => $title], $options);
  }

}
