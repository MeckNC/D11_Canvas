<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks;

use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItem;
use Drupal\media\MediaInterface;
use Drupal\meck_ai_editor\AltTextSuggester;
use Drupal\meck_ai_quality\A11yChecker;
use Drupal\meck_canvas\PhotoAlt;
use Drupal\meck_component_base\AltText;
use Drupal\node\NodeInterface;

/**
 * Photos on a page with missing or poor alt text, and alt text for them.
 *
 * The alt text is written for this page only. The photo's own alt text in the
 * DAM is used by other pages too and is not changed here.
 */
class Photos {

  public function __construct(
    private readonly ?AltTextSuggester $writer,
  ) {}

  /**
   * Photos that need alt text.
   *
   * @return array<int, array{key: string, media: int, alt: string, tag: string}>
   *   "key" is "p|field|delta" for a Canvas photo, and a text's key for a
   *   photo inside a text, which "tag" shows.
   */
  public static function find(NodeInterface $node, array $texts): array {
    $out = [];
    if (class_exists(PhotoAlt::class) && \Drupal::moduleHandler()->moduleExists('meck_canvas')) {
      foreach ($node->getFields(FALSE) as $name => $items) {
        if ($items->getFieldDefinition()->getType() !== 'component_tree') {
          continue;
        }
        foreach ($items as $delta => $item) {
          if (!$item instanceof ComponentTreeItem || !in_array(explode('@', (string) $item->getComponentId())[0], PhotoAlt::COMPONENTS, TRUE)) {
            continue;
          }
          $inputs = $item->getInputs() ?? [];
          $media = PhotoAlt::targetId($inputs['image'] ?? NULL);
          if (!$media) {
            continue;
          }
          $mode = self::value($inputs['image_alt_mode'] ?? NULL) ?: PhotoAlt::MEDIA;
          $alt = PhotoAlt::resolve(['alt' => $mode === PhotoAlt::MEDIA ? PhotoAlt::mediaAlt($media) : ''], ['image_alt_mode' => $mode, 'image_alt' => self::value($inputs['image_alt'] ?? NULL)]);
          if (PhotoAlt::problem($item) || self::poor($alt)) {
            $out[] = ['key' => "p|$name|$delta", 'media' => $media, 'alt' => $alt, 'tag' => ''];
          }
        }
      }
    }
    foreach ($texts as $key => $row) {
      if (!$row['html'] || !preg_match_all('~<drupal-media\b[^>]*>~i', $row['text'], $m)) {
        continue;
      }
      foreach ($m[0] as $tag) {
        if (!preg_match('~data-entity-uuid="([^"]+)"~i', $tag, $uuid)) {
          continue;
        }
        $media = \Drupal::service('entity.repository')->loadEntityByUuid('media', $uuid[1]);
        if (!$media instanceof MediaInterface || $media->getSource()->getPluginId() === 'oembed:video') {
          continue;
        }
        $own = preg_match('~\salt="([^"]*)"~i', $tag, $a) ? html_entity_decode($a[1], ENT_QUOTES | ENT_HTML5) : NULL;
        // CKEditor writes alt="&quot;&quot;" for a decorative photo.
        if ($own === '""') {
          continue;
        }
        $alt = $own !== NULL && $own !== '' ? $own : AltText::mediaAlt($media);
        if ($alt === '' || self::poor($alt)) {
          $out[] = ['key' => $key, 'media' => (int) $media->id(), 'alt' => $alt, 'tag' => $tag];
        }
      }
    }
    return $out;
  }

  /**
   * A long alt text is not wrong, only long.
   */
  private static function poor(string $alt): bool {
    $why = A11yChecker::poorAlt($alt);
    return $why !== '' && !str_starts_with($why, 'is too long');
  }

  /**
   * Alt text without "photo of" in front, or '' when that is not the problem.
   */
  public static function shorter(string $alt): string {
    $rest = (string) preg_replace('~^(?:an? )?(?:image|picture|photo|graphic|photograph) of (?:an? |the )?~i', '', $alt, 1, $n);
    return $n && mb_strlen($rest) > 4 && !self::poor(mb_strtoupper(mb_substr($rest, 0, 1)) . mb_substr($rest, 1)) ? mb_strtoupper(mb_substr($rest, 0, 1)) . mb_substr($rest, 1) : '';
  }

  /**
   * Writes alt text for the photos.
   *
   * @param bool $ai
   *   FALSE while all AI is stopped: then only code corrects alt text.
   *
   * @return array<int, array>
   *   Fixes, already made on the page. A photo that AI cannot describe is
   *   left as it is.
   */
  public function fix(NodeInterface $node, array $photos, array $declined, bool $ai = TRUE): array {
    $fixes = [];
    foreach ($photos as $photo) {
      $media = \Drupal::entityTypeManager()->getStorage('media')->load($photo['media']);
      $mark = Store::mark('img-alt', $photo['key'] . $photo['media'] . $photo['tag']);
      if (((!$ai || !$this->writer) && self::shorter($photo['alt']) === '') || !$media instanceof MediaInterface || in_array($mark, $declined, TRUE)) {
        continue;
      }
      $texts = Texts::of($node);
      $short = self::shorter($photo['alt']);
      $near = $photo['tag'] !== '' ? ($texts[$photo['key']]['text'] ?? '') : implode(' ', array_column(array_filter($texts, static fn(string $k): bool => str_starts_with($k, 'c' . substr($photo['key'], 1) . '|'), ARRAY_FILTER_USE_KEY), 'text'));
      // "Photo of Ann Lee at her desk" only needs to lose its first words.
      $draft = $short !== '' ? ['alt' => $short, 'decorative' => FALSE] : $this->writer->suggest($media, $node->label() . '. ' . $near);
      if (!$draft['decorative'] && ($draft['alt'] === '' || self::poor($draft['alt']) || mb_strlen($draft['alt']) > 200)) {
        continue;
      }
      $fix = ['check' => 'accessibility', 'rule' => 'img-alt', 'key' => $photo['key'], 'mark' => $mark, 'media' => $photo['media'],
        'reason' => $draft['decorative'] ? 'This photo adds nothing to the text, so screen readers skip it now.' : ($short !== '' ? 'Screen readers already say that it is an image.' : 'This photo had no useful alt text. It was written for this page only.'),
        'show' => [$photo['alt'], $draft['decorative'] ? 'Decorative' : $draft['alt']],
      ];
      if ($photo['tag'] !== '') {
        $value = $draft['decorative'] ? '&quot;&quot;' : htmlspecialchars($draft['alt'], ENT_QUOTES | ENT_HTML5);
        $tag = (string) preg_replace('~\salt="[^"]*"~i', '', $photo['tag']);
        $tag = (string) preg_replace('~^<drupal-media\b~i', '$0 alt="' . addcslashes($value, '\\$') . '"', $tag);
        $text = $texts[$photo['key']]['text'] ?? '';
        $at = strpos($text, $photo['tag']);
        if ($at === FALSE || !Texts::set($node, $photo['key'], substr_replace($text, $tag, $at, strlen($photo['tag'])))) {
          continue;
        }
        $fix += ['before' => $photo['tag'], 'after' => $tag];
      }
      else {
        $before = self::choice($node, $photo['key']);
        $after = ['mode' => $draft['decorative'] ? PhotoAlt::DECORATIVE : PhotoAlt::CUSTOM, 'alt' => $draft['alt']];
        if (!self::choose($node, $photo['key'], $after)) {
          continue;
        }
        $fix += ['before' => $before, 'after' => $after];
      }
      $fixes[] = $fix;
    }
    return $fixes;
  }

  /**
   * The alt text choice of a Canvas photo.
   */
  public static function choice(NodeInterface $node, string $key): ?array {
    $item = self::item($node, $key);
    if (!$item) {
      return NULL;
    }
    $inputs = $item->getInputs() ?? [];
    return ['mode' => self::value($inputs['image_alt_mode'] ?? NULL) ?: PhotoAlt::MEDIA, 'alt' => self::value($inputs['image_alt'] ?? NULL)];
  }

  public static function choose(NodeInterface $node, string $key, array $choice): bool {
    $item = self::item($node, $key);
    if (!$item) {
      return FALSE;
    }
    $inputs = $item->getInputs() ?? [];
    foreach (['image_alt_mode' => $choice['mode'], 'image_alt' => $choice['alt']] as $prop => $value) {
      if (is_array($inputs[$prop] ?? NULL) && array_key_exists('value', $inputs[$prop])) {
        $inputs[$prop]['value'] = $value;
      }
      elseif ($value === '') {
        unset($inputs[$prop]);
      }
      else {
        $inputs[$prop] = $value;
      }
    }
    $item->setInput($inputs);
    return TRUE;
  }

  private static function item(NodeInterface $node, string $key): ?ComponentTreeItem {
    [, $name, $delta] = explode('|', $key) + ['', '', '0'];
    $item = $node->hasField($name) ? $node->get($name)->get((int) $delta) : NULL;
    return $item instanceof ComponentTreeItem ? $item : NULL;
  }

  private static function value(mixed $input): string {
    if (is_array($input)) {
      return self::value($input['value'] ?? NULL);
    }
    return is_scalar($input) ? trim((string) $input) : '';
  }

}
