<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Controller;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\media\MediaInterface;
use Drupal\meck_ai_core\Style;
use Drupal\meck_canvas\PhotoAlt;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Alt text and AI suggestions for Canvas's settings panel (0.24.0).
 *
 * - GET  /meck-canvas/photo-alt/{media}: the photo's own alt text, for the
 *   hint under "Alternative text".
 * - Alt text drafts: POST /meck-ai/alt-text/{media} (meck_ai_editor).
 * - POST /meck-canvas/ai/text: A01 rewrites of one short field.
 *
 * Suggestions are only filled into the panel; the editor saves them.
 */
final class PhotoAltController {

  /**
   * The photo's own alt text, or '' when it has none.
   */
  public function show(MediaInterface $media): JsonResponse {
    $alt = PhotoAlt::mediaAlt((int) $media->id());
    return new JsonResponse([
      'alt' => $alt,
      'name' => (string) $media->label(),
      'dam' => str_starts_with((string) $media->bundle(), 'acquia_dam'),
    ]);
  }

  /**
   * Access: the user can view the media item.
   */
  public function viewAccess(MediaInterface $media, AccountInterface $account): AccessResultInterface {
    return $media->access('view', $account, TRUE)->andIf(AccessResult::allowedIfHasPermission($account, 'access content'));
  }

  /**
   * Whether the current user gets AI suggestions in the panel.
   */
  public function status(): JsonResponse {
    $response = new JsonResponse([
      'aiEditor' => \Drupal::hasService('meck_ai_editor.assistant') && \Drupal::currentUser()->hasPermission('use meck ai editor'),
      // 0.39.0: whole-page suggestions, and explanations in the page check.
      'review' => $this->on('A01'),
      'metadata' => $this->on('A07'),
      'explain' => \Drupal::hasService('meck_ai_quality.explainer') && $this->on('A05'),
    ]);
    $response->setPrivate();
    return $response;
  }

  /**
   * Whether the current user may use an agent (without writing to its log).
   */
  private function on(string $agent): bool {
    $config = \Drupal::config('meck_ai_core.settings');
    return \Drupal::hasService('meck_ai_editor.assistant') && \Drupal::currentUser()->hasPermission('use meck ai editor')
      && !$config->get('stop_all') && !empty(($config->get('enabled') ?? [])[$agent]);
  }

  /**
   * A01: plain-language suggestions for the whole page (0.39.0).
   *
   * The editor sends the words it shows, one block on each line, so that a
   * suggestion can be found on the page again.
   */
  public function review(EntityInterface $entity, Request $request): JsonResponse {
    if (!\Drupal::hasService('meck_ai_editor.assistant')) {
      return $this->error('AI suggestions are not set up on this site.', 503);
    }
    if (Style::isRecord($entity->bundle())) {
      return $this->error('AI does not reword an ordinance or policy. The text has to stay as it was adopted.', 403);
    }
    $body = json_decode((string) $request->getContent(), TRUE) ?: [];
    $text = trim(is_string($body['text'] ?? NULL) ? $body['text'] : '');
    if ($text === '') {
      return $this->error('There is no text to review yet.', 400);
    }
    // Kept under what one question holds, at the end of a line.
    $part = mb_substr($text, 0, 7500);
    if (mb_strlen($text) > 7500) {
      $part = mb_substr($part, 0, (int) (mb_strrpos($part, "\n") ?: 7500));
    }
    $context = ['entity_type' => $entity->getEntityTypeId(), 'entity_id' => (string) $entity->id()];
    try {
      $result = \Drupal::service('meck_ai_editor.assistant')->plainLanguage(nl2br(htmlspecialchars($part)), $context);
    }
    catch (\Drupal\meck_ai_core\GateDeniedException $e) {
      return $this->error($e->getMessage(), 403);
    }
    catch (\Throwable $e) {
      \Drupal::logger('meck_canvas')->warning('Page review failed: @message', ['@message' => $e->getMessage()]);
      return $this->error('The AI service did not answer. Try again in a moment.', 502);
    }
    return new JsonResponse($result + ['part' => mb_strlen($part) < mb_strlen($text)]);
  }

  /**
   * A01 rewrites of one short field.
   */
  public function text(Request $request): JsonResponse {
    if (!\Drupal::hasService('meck_ai_editor.assistant')) {
      return $this->error('AI suggestions are not set up on this site.', 503);
    }
    $body = json_decode((string) $request->getContent(), TRUE) ?: [];
    $text = trim((string) ($body['text'] ?? ''));
    if ($text === '' || mb_strlen($text) > 2000) {
      return $this->error('Type some text first (up to 2,000 characters).', 400);
    }
    $label = mb_substr(trim(strip_tags((string) ($body['label'] ?? 'Text'))), 0, 80);
    $page = mb_substr(strip_tags((string) ($body['context'] ?? '')), 0, 1500);
    $max = max(0, min(2000, (int) ($body['max'] ?? 0)));
    try {
      $result = \Drupal::service('meck_ai_editor.assistant')->fieldText($text, $label, $page, $max);
    }
    catch (\Drupal\meck_ai_core\GateDeniedException $e) {
      return $this->error($e->getMessage(), 403);
    }
    catch (\Throwable $e) {
      \Drupal::logger('meck_canvas')->warning('Text suggestion failed: @message', ['@message' => $e->getMessage()]);
      return $this->error('The AI service did not answer. Try again in a moment.', 502);
    }
    return new JsonResponse($result);
  }

  /**
   * A JSON error message for the panel.
   */
  private function error(string $message, int $status): JsonResponse {
    return new JsonResponse(['error' => $message], $status);
  }

}
