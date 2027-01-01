<?php

declare(strict_types=1);

namespace Drupal\meck_site_import;

use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;

/**
 * Makes a commissioner's page match the cards on the board's front page.
 *
 * The photo and contact details become the same Commissioner card, and the
 * title band says "Commissioner At Large" or the district (Mike, Jan. 1, 2027).
 */
final class Commissioner {

  /**
   * The card on the front page that links to a page, or NULL.
   *
   * @param \Drupal\layout_builder\Section[] $front
   *   The new front page.
   */
  public static function card(array $front, string $path): ?array {
    foreach ($front as $section) {
      foreach ($section->getComponents() as $component) {
        $c = $component->get('configuration');
        foreach ($c['id'] === 'meck_commissioner_cards' ? $c['data']['cards'] : [] as $card) {
          if (strcasecmp((string) $card['link'], $path) === 0) {
            return $card;
          }
        }
      }
    }
    return NULL;
  }

  /**
   * What the title band says under the name.
   */
  public static function office(array $card): string {
    return 'Commissioner' . (preg_match('/\d/', $card['district']) ? ', ' : ' ') . $card['district'];
  }

  /**
   * The page with the card in place of the photo and contact details.
   *
   * @param \Drupal\layout_builder\Section[] $sections
   *
   * @return \Drupal\layout_builder\Section[]
   *   Unchanged when the page is made another way.
   */
  public static function page(array $sections, array $card): array {
    $first = $sections[0] ?? NULL;
    if (!$first instanceof Section || $first->getLayoutId() !== 'meck_two_column') {
      return $sections;
    }
    $side = $first->getComponentsByRegion('column_two');
    foreach ($side as $component) {
      if ($component->get('configuration')['id'] !== 'meck_text') {
        return $sections;
      }
    }
    if (!$side) {
      return $sections;
    }
    foreach ($side as $component) {
      $first->removeComponent($component->getUuid());
    }
    foreach ($first->getComponentsByRegion('column_one') as $component) {
      // "Ann Sample, District 1": the title band has it now.
      $c = $component->get('configuration');
      if ($c['id'] === 'meck_heading' && preg_match('/\b(?:District\s+\d+|At[\s-]Large)$/i', $c['heading'])) {
        $first->removeComponent($component->getUuid());
      }
      break;
    }
    if (preg_match('/^District \d+$/', $card['district'])) {
      foreach ($sections as $section) {
        foreach ($section->getComponents() as $component) {
          $c = $component->get('configuration');
          if ($c['id'] === 'responsive_google_map' && str_starts_with((string) ($c['map']['title'] ?? ''), 'Map: ')) {
            $c['map']['title'] = 'Map of ' . $card['district'];
            $component->setConfiguration($c);
          }
        }
      }
    }
    // The page itself is the biography.
    $card = ['link' => ''] + $card;
    $first->appendComponent(new SectionComponent(\Drupal::service('uuid')->generate(), 'column_two', [
      'id' => 'meck_commissioner_cards',
      'label' => 'meck_commissioner_cards',
      'label_display' => '0',
      'provider' => 'meck_commissioner_cards',
      'data' => ['cards' => [$card], 'columns' => '2', 'layout' => 'vertical', 'heading_level' => '2'],
    ]));
    return $sections;
  }

}
