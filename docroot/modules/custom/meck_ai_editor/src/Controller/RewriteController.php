<?php

declare(strict_types=1);

namespace Drupal\meck_ai_editor\Controller;

use Drupal\meck_ai_core\GateDeniedException;
use Drupal\meck_ai_core\Style;
use Drupal\meck_ai_editor\Assistant;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * AI text actions in the editor toolbar (0.6.0).
 */
final class RewriteController {

  /**
   * Whether this user may use the AI menu (the toolbar asks once).
   */
  public function status(): JsonResponse {
    $response = new JsonResponse([
      'aiEditor' => \Drupal::currentUser()->hasPermission('use meck ai editor'),
      'actions' => array_keys(Assistant::REWRITES),
    ]);
    $response->setPrivate();
    return $response;
  }

  /**
   * Whether the text is on the form of an ordinance or policy.
   *
   * The browser says which page asks; it is always this site's own.
   */
  private static function onRecord(Request $request): bool {
    $path = (string) parse_url((string) $request->headers->get('referer', ''), PHP_URL_PATH);
    if (preg_match('~/node/add/([a-z0-9_-]+)~', $path, $m)) {
      return Style::isRecord(str_replace('-', '_', $m[1]));
    }
    if (preg_match('~/node/(\d+)~', $path, $m)) {
      $node = \Drupal::entityTypeManager()->getStorage('node')->load($m[1]);
      return $node !== NULL && Style::isOfficial($node);
    }
    return FALSE;
  }

  /**
   * One rewrite of the selected text.
   */
  public function rewrite(Request $request): JsonResponse {
    $body = json_decode((string) $request->getContent(), TRUE) ?: [];
    $html = trim((string) ($body['html'] ?? ''));
    $action = (string) ($body['action'] ?? '');
    if ($html === '' || mb_strlen($html) > 8000) {
      return new JsonResponse(['error' => 'Select some text first (up to about 1,500 words).'], 400);
    }
    if (!isset(Assistant::REWRITES[$action])) {
      return new JsonResponse(['error' => 'Unknown action.'], 400);
    }
    if (self::onRecord($request)) {
      return new JsonResponse(['error' => 'AI does not reword an ordinance or policy. The text has to stay as it was adopted.'], 403);
    }
    try {
      $result = \Drupal::service('meck_ai_editor.assistant')->rewrite($html, $action, (string) ($body['context'] ?? ''), ['detail' => ['action' => $action]]);
    }
    catch (GateDeniedException $e) {
      return new JsonResponse(['error' => $e->getMessage()], 403);
    }
    catch (\Throwable $e) {
      \Drupal::logger('meck_ai_editor')->warning('Rewrite failed: @message', ['@message' => $e->getMessage()]);
      return new JsonResponse(['error' => 'The AI service did not answer. Try again in a moment.'], 502);
    }
    return new JsonResponse($result, $result['error'] === '' ? 200 : 422);
  }

}
