<?php

declare(strict_types=1);

namespace Drupal\meck_director_card;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Render\Markup;
use Drupal\meck_commissioner_cards\CommissionerRenderer;
use Drupal\meck_component_base\AltText;
use Drupal\meck_component_base\ContactLinks;
use Drupal\meck_component_base\LinkField;
use Drupal\meck_fontawesome\Icon;
use Drupal\staff_directory\StaffDirectoryMedia;

/**
 * Builds the director card with the Commissioner cards template.
 *
 * The card is the Commissioner card's featured ("chair") card: its own row,
 * photo beside the text on wide regions and above it in narrow ones. The
 * party band carries the department name and icon instead, in the card
 * color.
 */
final class DirectorRenderer {

  /**
   * The card color as CSS: the palette variable with its hex as fallback.
   */
  public static function colorCss(string $ref): string {
    $hex = DirectorData::DEFAULT_HEX;
    if (\Drupal::hasService('meck_colors.palette')) {
      $resolved = \Drupal::service('meck_colors.palette')->resolve($ref);
      if ($resolved) {
        $hex = (string) ($resolved['hex'] ?? $hex);
        $css = (string) ($resolved['css'] ?? '');
        if (preg_match('/^var\((--[a-z0-9-]+)\)$/', $css, $m)) {
          return 'var(' . $m[1] . ', ' . $hex . ')';
        }
      }
    }
    return $hex;
  }

  /**
   * The render array (empty when there is no name).
   */
  public static function build(array $d, string $seed): array {
    $d = DirectorData::normalize($d);
    if ($d['name'] === '') {
      return [];
    }
    $cacheability = new CacheableMetadata();
    $cacheability->addCacheTags(['config:meck_colors.settings', 'meck_buttons:styles']);

    $photo = NULL;
    if ($d['photo'] !== '') {
      $image = StaffDirectoryMedia::image($d['photo'], $cacheability, CommissionerRenderer::CHAIR_STYLE);
      if ($image !== NULL && !empty($image['src'])) {
        $photo = [
          'src' => $image['src'],
          'srcset' => $image['srcset'] ?? '',
          'width' => $image['width'] ?? NULL,
          'height' => $image['height'] ?? NULL,
          'position' => (string) ($image['position'] ?? ''),
          'alt' => AltText::resolve($d['photo_alt'], $d['photo_alt_text'], trim((string) ($image['media_alt'] ?? $image['alt'] ?? '')), trim((string) ($image['alt'] ?? ''))),
        ];
      }
    }

    $link = NULL;
    $href = $d['workplan'] !== '' ? LinkField::safe($d['workplan']) : NULL;
    if ($href !== NULL) {
      $extra = CommissionerRenderer::isCounty($href) ? ['attributes' => [], 'suffix' => ''] : LinkField::attributes($href);
      $link = [
        'href' => CommissionerRenderer::href($href),
        'target' => $extra['attributes']['target'] ?? NULL,
        'rel' => $extra['attributes']['rel'] ?? NULL,
        'suffix' => $extra['suffix'] ?? '',
      ];
    }

    $icon = class_exists(Icon::class) ? Icon::markup($d['icon'], $d['icon_style']) : '';
    $color = self::colorCss($d['color']);
    $card = [
      'name' => $d['name'],
      'role' => $d['title'],
      'seat' => '',
      'district' => '',
      'email' => $d['email'] !== '' && filter_var($d['email'], FILTER_VALIDATE_EMAIL) ? $d['email'] : '',
      'phone' => $d['phone'],
      'tel' => $d['phone'] !== '' ? (ContactLinks::tel($d['phone']) ?? '') : '',
      // 1.1.0 (Mike, Jan. 1, 2027): the address in words beside the icon.
      'icons' => array_map(static fn(array $i): array => $i + ['text' => $d['email']], CommissionerRenderer::contactIcons(['name' => $d['name'], 'email' => $d['email'], 'social' => []])),
      // The button gets the card color in css/director-card.css; the tone
      // class only makes it a Meck button.
      'tone' => 'purple',
      'party' => [
        'key' => 'director',
        'label' => $d['department'],
        'icon' => $icon !== '' ? Markup::create($icon) : '',
        'color' => $color,
      ],
      'photo' => $photo,
      'link' => $link,
    ];
    if ($d['department'] === '' && $icon === '') {
      $card['party'] = NULL;
    }

    $build = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['meck-dc'],
        'style' => '--mdc-color: ' . $color,
      ],
      '#attached' => ['library' => ['meck_director_card/card', 'meck_component_base/heading']],
      'card' => [
        '#theme' => 'meck_commissioner_cards',
        '#id' => Html::getId('meck-dc-' . substr(hash('sha256', $seed), 0, 8)),
        '#columns' => 2,
        '#style' => 'full',
        '#heading_tag' => 'h' . $d['heading_level'],
        '#heading_class' => $d['heading_display'] !== '' ? 'meckco-heading-' . $d['heading_display'] : '',
        '#button_text' => $d['workplan_text'],
        '#icons' => [
          'arrow' => CommissionerRenderer::icon('arrow-right'),
          'pin' => CommissionerRenderer::icon('location-dot'),
        ],
        '#chair' => $card,
        '#cards' => [],
      ],
    ];
    $cacheability->applyTo($build);
    return $build;
  }

}
