<?php

declare(strict_types=1);

namespace Drupal\meck_ordinance;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The content types that use the one-page layout, and their wording.
 *
 * A policy works exactly as an ordinance does: same fields, page, Contents,
 * filter, links and list. Only the words differ.
 */
final class DocumentType {

  public const ORDINANCE = 'ordinance';
  public const POLICY = 'policy';
  public const ALL = [self::ORDINANCE, self::POLICY];

  /**
   * The setting with the site-wide official version note.
   */
  public static function noteKey(string $type): string {
    return $type === self::POLICY ? 'policy_official_note' : 'official_note';
  }

  /**
   * The words a page or list shows.
   *
   * @return array<string, string>
   */
  public static function words(string $type): array {
    $words = $type === self::POLICY ? [
      'one' => new TranslatableMarkup('policy'),
      'many' => new TranslatableMarkup('policies'),
      'read_full' => new TranslatableMarkup('Read the full policy'),
      'filter_in' => new TranslatableMarkup('Filter within this policy'),
      'filter_list' => new TranslatableMarkup('Filter policies'),
      'filter_hint' => new TranslatableMarkup('Narrows the list as you type. Matches titles, descriptions, topics and, from 3 letters, the full text of every policy.'),
      'show_more' => new TranslatableMarkup('Show more policies'),
      'no_match' => new TranslatableMarkup('No policies match'),
      'none_yet' => new TranslatableMarkup('No policies have been published yet.'),
      'how_title' => new TranslatableMarkup('How to read a policy'),
    ] : [
      'one' => new TranslatableMarkup('ordinance'),
      'many' => new TranslatableMarkup('ordinances'),
      'read_full' => new TranslatableMarkup('Read the full ordinance'),
      'filter_in' => new TranslatableMarkup('Filter within this ordinance'),
      'filter_list' => new TranslatableMarkup('Filter ordinances'),
      'filter_hint' => new TranslatableMarkup('Narrows the list as you type. Matches titles, descriptions, topics and, from 3 letters, the full text of every ordinance.'),
      'show_more' => new TranslatableMarkup('Show more ordinances'),
      'no_match' => new TranslatableMarkup('No ordinances match'),
      'none_yet' => new TranslatableMarkup('No ordinances have been published yet.'),
      'how_title' => new TranslatableMarkup('How to read the code'),
    ];
    return array_map('strval', $words);
  }

}
