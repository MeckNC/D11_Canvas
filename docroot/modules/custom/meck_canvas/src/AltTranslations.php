<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\Core\Cache\Cache;
use Drupal\meck_component_base\AltText;

/**
 * Photo alt texts in Spanish, Vietnamese and the other page languages (0.25.0).
 *
 * A photo's own alt text (its DAM description) is English only. When a page
 * in another language shows it, AltText::translated() asks for it here: the
 * text is queued once, translated with AI Translate (the County translation
 * prompt and glossary) by the queue (cron, and after each page translation
 * run), and stored in the meck_alt_translations key-value collection. The
 * media item's cache tag is then cleared so pages show the translation.
 */
final class AltTranslations {

  public const QUEUE = 'meck_canvas_alt_translate';

  /**
   * Requests already queued in this request.
   *
   * @var array<string, true>
   */
  private array $asked = [];

  /**
   * Queues an alt text for translation, once per text and language.
   */
  public function request(string $alt, string $langcode, int $media_id): void {
    $key = $langcode . ':' . sha1($alt);
    if (isset($this->asked[$key]) || !in_array($langcode, \Drupal::service('meck_canvas.languages')->targets(), TRUE)) {
      return;
    }
    $this->asked[$key] = TRUE;
    $pending = \Drupal::keyValue(AltText::TRANSLATIONS . '_pending');
    if ($pending->get($key)) {
      return;
    }
    $pending->set($key, \Drupal::time()->getRequestTime());
    \Drupal::queue(self::QUEUE)->createItem(['alt' => $alt, 'langcode' => $langcode, 'media' => $media_id]);
  }

  /**
   * Translates one queued alt text and stores it.
   *
   * @throws \Throwable
   *   When AI Translate fails: the item stays queued.
   */
  public function translate(array $item): void {
    $alt = (string) ($item['alt'] ?? '');
    $langcode = (string) ($item['langcode'] ?? '');
    $key = $langcode . ':' . sha1($alt);
    $languages = \Drupal::languageManager();
    $to = $languages->getLanguage($langcode);
    if ($alt === '' || $to === NULL) {
      \Drupal::keyValue(AltText::TRANSLATIONS . '_pending')->delete($key);
      return;
    }
    $text = trim(\Drupal::service('ai_translate.text_translator')->translateContent($alt, $to, $languages->getDefaultLanguage()));
    if ($text === '') {
      throw new \RuntimeException('AI Translate returned no alt text.');
    }
    \Drupal::keyValue(AltText::TRANSLATIONS)->set($key, $text);
    \Drupal::keyValue(AltText::TRANSLATIONS . '_pending')->delete($key);
    if (!empty($item['media'])) {
      Cache::invalidateTags(['media:' . (int) $item['media']]);
    }
  }

  /**
   * Works through the queue for up to $seconds; returns how many were done.
   */
  public function runQueue(int $seconds = 60): int {
    $queue = \Drupal::queue(self::QUEUE);
    $end = time() + $seconds;
    $done = 0;
    while (time() < $end && ($claimed = $queue->claimItem(60))) {
      try {
        $this->translate((array) $claimed->data);
        $queue->deleteItem($claimed);
        $done++;
      }
      catch (\Throwable $e) {
        $queue->releaseItem($claimed);
        \Drupal::logger('meck_canvas')->warning('Alt text translation waits: @message', ['@message' => $e->getMessage()]);
        break;
      }
    }
    return $done;
  }

}
