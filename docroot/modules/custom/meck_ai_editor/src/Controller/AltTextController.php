<?php

declare(strict_types=1);

namespace Drupal\meck_ai_editor\Controller;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\media\MediaInterface;
use Drupal\meck_ai_core\GateDeniedException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * POST /meck-ai/alt-text/{media}: an A06 alt text draft (0.5.0).
 */
final class AltTextController {

  /**
   * The draft, or an error message the button can show.
   */
  public function suggest(MediaInterface $media, Request $request): JsonResponse {
    $body = json_decode((string) $request->getContent(), TRUE) ?: [];
    try {
      $result = \Drupal::service('meck_ai_editor.alt_text')->suggest($media, (string) ($body['context'] ?? ''));
    }
    catch (GateDeniedException $e) {
      return new JsonResponse(['error' => $e->getMessage()], 403);
    }
    catch (\Throwable $e) {
      \Drupal::logger('meck_ai_editor')->warning('Alt text suggestion failed for media @id: @message', ['@id' => $media->id(), '@message' => $e->getMessage()]);
      return new JsonResponse(['error' => 'The AI service did not answer. Try again in a moment.'], 502);
    }
    return new JsonResponse($result + ['length' => mb_strlen($result['alt'])]);
  }

  /**
   * Access: the user can view the media item.
   */
  public function access(MediaInterface $media, AccountInterface $account): AccessResultInterface {
    return $media->access('view', $account, TRUE)->andIf(AccessResult::allowedIfHasPermission($account, 'use meck ai editor'));
  }

}
