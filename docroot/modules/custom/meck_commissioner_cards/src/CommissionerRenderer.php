<?php

declare(strict_types=1);

namespace Drupal\meck_commissioner_cards;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Render\Markup;
use Drupal\meck_component_base\LinkField;
use Drupal\meck_fontawesome\Icon;
use Drupal\staff_directory\StaffDirectoryMedia;

/**
 * Builds the Commissioner cards render array from normalized block data.
 */
final class CommissionerRenderer {

  /**
   * Image style for grid photos and for the chair's larger photo.
   */
  public const STYLE = 'large';
  public const CHAIR_STYLE = 'wide';

  /**
   * The render array (empty when no card can be shown).
   */
  public static function build(array $data, string $seed): array {
    $cacheability = new CacheableMetadata();
    $split = CommissionerData::split($data['cards'], $data['chair_featured']);
    $chair = $split['chair'] ? static::card($split['chair'], $cacheability, self::CHAIR_STYLE) : NULL;
    $cards = [];
    foreach ($split['cards'] as $card) {
      $cards[] = static::card($card, $cacheability, ($data['layout'] ?? '') === 'vertical' ? self::CHAIR_STYLE : self::STYLE);
    }
    $build = [];
    if ($chair !== NULL || $cards !== []) {
      $build = [
        '#theme' => 'meck_commissioner_cards',
        '#id' => Html::getId('meck-cc-' . substr(hash('sha256', $seed), 0, 8)),
        '#columns' => (int) $data['columns'],
        '#style' => $data['style'] ?? 'full',
        '#layout' => $data['layout'] ?? 'horizontal',
        '#heading_tag' => 'h' . $data['heading_level'],
        // 1.8.0: the names' style class ('' keeps the card's own size).
        '#heading_class' => ($data['heading_display'] ?? '') !== '' ? 'meckco-heading-' . $data['heading_display'] : '',
        '#button_text' => $data['button_text'],
        '#icons' => [
          'arrow' => static::icon('arrow-right'),
          'pin' => static::icon('location-dot'),
        ],
        '#chair' => $chair,
        '#cards' => $cards,
        '#attached' => [
          'library' => ['meck_commissioner_cards/cards', 'meck_buttons/buttons', 'meck_component_base/heading'],
        ],
      ];
      // The Meck button colors are managed on www and can change.
      $cacheability->addCacheTags(['meck_buttons:styles']);
    }
    $cacheability->applyTo($build);
    return $build;
  }

  /**
   * Template variables for one card.
   */
  public static function card(array $card, CacheableMetadata $cacheability, string $style): array {
    $party = Party::get($card['party']);
    $photo = NULL;
    if ($card['photo'] !== '') {
      $image = StaffDirectoryMedia::image($card['photo'], $cacheability, $style);
      if ($image !== NULL && !empty($image['src'])) {
        $photo = [
          'src' => $image['src'],
          'srcset' => $image['srcset'] ?? '',
          'width' => $image['width'] ?? NULL,
          'height' => $image['height'] ?? NULL,
          'position' => (string) ($image['position'] ?? ''),
          // 1.4.1 (Mike, Dec. 7, 2026): the photo's alt text comes from the
          // DAM (the media's description, AltText::mediaAlt); empty only
          // when the DAM has none.
          // 1.7.0: or the card's own alt text, or none (Decorative).
          'alt' => \Drupal\meck_component_base\AltText::resolve($card['photo_alt'] ?? 'media', $card['photo_alt_text'] ?? '', trim((string) ($image['media_alt'] ?? $image['alt'] ?? '')), trim((string) ($image['alt'] ?? ''))),
        ];
      }
    }
    $link = NULL;
    $href = $card['link'] !== '' ? LinkField::safe($card['link']) : NULL;
    if ($href !== NULL) {
      // County sites (*.mecknc.gov) open in the same tab, as the site's
      // external link settings treat them as internal.
      $extra = static::isCounty($href) ? ['attributes' => [], 'suffix' => ''] : LinkField::attributes($href);
      $link = [
        'href' => static::href($href),
        'target' => $extra['attributes']['target'] ?? NULL,
        'rel' => $extra['attributes']['rel'] ?? NULL,
        'suffix' => $extra['suffix'] ?? '',
      ];
    }
    $icon = '';
    if ($party !== NULL && $party['icon'] !== '' && class_exists(Icon::class)) {
      $icon = Icon::markup($party['icon'], $party['style']);
    }
    return [
      'name' => $card['name'],
      'role' => $card['role'],
      'seat' => $card['seat'],
      // 1.9.0: a label on the photo and a border, at the normal card size.
      'is_chair' => !empty($card['chair']),
      'district' => $card['district'],
      // 1.5.0 (Mike, Dec. 7, 2026): Email and Phone, each a link only when
      // valid (mailto:, tel: with digits only); the text shown is as typed.
      'email' => $card['email'] !== '' && filter_var($card['email'], FILTER_VALIDATE_EMAIL) ? $card['email'] : '',
      'phone' => $card['phone'],
      'tel' => $card['phone'] !== '' ? (\Drupal\meck_component_base\ContactLinks::tel($card['phone']) ?? '') : '',
      // 1.6.0: the round icons under Contact me (email, then social).
      'icons' => static::contactIcons($card),
      'tone' => Party::tone($card['party']),
      'party' => $party === NULL ? NULL : [
        'key' => $party['key'],
        'label' => $party['label'],
        'icon' => $icon !== '' ? Markup::create($icon) : '',
        'color' => Party::css($party['key']),
      ],
      'photo' => $photo,
      'link' => $link,
    ];
  }

  /**
   * 1.6.0: Contact me icons: email first, then the social links in order.
   *
   * @return array<int, array{href: string, label: string, icon: \Drupal\Core\Render\Markup|string, kind: string}>
   *   Each a link; label is the accessible name ("Email Mark Jerrell",
   *   "Mark Jerrell on Facebook").
   */
  public static function contactIcons(array $card): array {
    $name = $card['name'];
    $out = [];
    if ($card['email'] !== '' && filter_var($card['email'], FILTER_VALIDATE_EMAIL)) {
      $out[] = [
        'href' => 'mailto:' . $card['email'],
        'label' => (string) t('Email @name', ['@name' => $name]),
        'title' => $card['email'],
        'icon' => static::icon('envelope'),
        'kind' => 'email',
      ];
    }
    foreach ($card['social'] ?? [] as $row) {
      $url = CommissionerData::socialUrl((string) $row['url']);
      $network = CommissionerData::NETWORKS[$row['network']] ?? NULL;
      if ($url === NULL || $network === NULL) {
        continue;
      }
      $markup = class_exists(Icon::class) ? Icon::markup($network[1], 'brands') : '';
      $out[] = [
        'href' => $url,
        // 1.7.1: the site's external-link icon is hidden on these round
        // icons, so the name says it instead.
        'label' => (string) t('@name on @network (link is external)', ['@name' => $name, '@network' => $network[0]]),
        'title' => $network[0],
        'icon' => $markup !== '' ? Markup::create($markup) : '',
        'kind' => $row['network'],
      ];
    }
    return $out;
  }

  /**
   * Decorative icon markup (empty when meck_fontawesome cannot draw it).
   */
  public static function icon(string $name): Markup|string {
    $markup = class_exists(Icon::class) ? Icon::markup($name, 'solid') : '';
    return $markup !== '' ? Markup::create($markup) : '';
  }

  /**
   * TRUE for links to mecknc.gov or any of its subdomains.
   */
  public static function isCounty(string $href): bool {
    $host = strtolower((string) parse_url($href, PHP_URL_HOST));
    return $host === 'mecknc.gov' || str_ends_with($host, '.mecknc.gov');
  }

  /**
   * A site path as a URL with the base path; full addresses unchanged.
   */
  public static function href(string $value): string {
    if (str_starts_with($value, '/') && !str_starts_with($value, '//')) {
      return rtrim(base_path(), '/') . $value;
    }
    return $value;
  }

}
