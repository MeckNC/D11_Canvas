<?php

declare(strict_types=1);

namespace Drupal\meck_site_import;

use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;

/**
 * Makes a department director's page with the Department director card.
 *
 * The live pages have "Name, Department Director" over the biography, and a
 * photo, an email link and a button beside it.
 */
final class Director {

  /**
   * Moves the photo and contact details into the card.
   *
   * @param \Drupal\layout_builder\Section[] $sections
   *   The new page.
   *
   * @return string
   *   What the title band says, such as "Director, Finance". Empty when this is
   *   not such a page, and then nothing changed.
   */
  public static function page(array $sections): string {
    $first = $sections[0] ?? NULL;
    if (!$first instanceof Section || $first->getLayoutId() !== 'meck_two_column') {
      return '';
    }
    $heading = array_values($first->getComponentsByRegion('column_one'))[0] ?? NULL;
    $side = $first->getComponentsByRegion('column_two');
    $words = $heading?->get('configuration')['heading'] ?? '';
    if (!$side || !preg_match('/^([^,]+),\s+(?:(.+?)\s+)?((?:Interim |Acting |Executive )?Director)$/', $words, $m)) {
      return '';
    }
    $card = ['name' => $m[1], 'title' => $m[3], 'department' => $m[2], 'heading_level' => '2'];
    foreach ($side as $component) {
      $c = $component->get('configuration');
      if ($c['id'] === 'meck_quick_links' && count($c['data']['tiles']) === 1) {
        if ($c['data']['tiles'][0]['link'] !== '') {
          $card['workplan'] = $c['data']['tiles'][0]['link'];
          $card['workplan_text'] = $c['data']['tiles'][0]['label'];
        }
        continue;
      }
      if ($c['id'] !== 'meck_text') {
        return '';
      }
      $html = $c['data']['text']['value'];
      if (preg_match('/data-entity-uuid="([^"]+)"/', $html, $p)) {
        $card['photo'] = $p[1];
        if (preg_match('/<drupal-media alt="([^"]+)"/', $html, $a)) {
          $card += ['photo_alt' => 'custom', 'photo_alt_text' => html_entity_decode($a[1], ENT_QUOTES | ENT_HTML5)];
        }
      }
      if (preg_match('/href="mailto:([^"?]+)/', $html, $p)) {
        $card['email'] = $p[1];
      }
      if (preg_match('/href="tel:[^"]*"[^>]*>([^<]+)</', $html, $p)) {
        $card['phone'] = trim($p[1]);
      }
    }
    if (empty($card['photo'])) {
      return '';
    }
    foreach ([$heading, ...$side] as $component) {
      $first->removeComponent($component->getUuid());
    }
    $first->appendComponent(new SectionComponent(\Drupal::service('uuid')->generate(), 'column_two', [
      'id' => 'meck_director_card',
      'label' => 'meck_director_card',
      'label_display' => '0',
      'provider' => 'meck_director_card',
      'data' => $card,
    ]));
    return $card['department'] !== '' ? "$card[title], $card[department]" : $card['title'];
  }

}
