<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality\Controller;

use Drupal\meck_ai_core\GateDeniedException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Explains one problem from the page check in Canvas (A05).
 */
final class ExplainController {

  public function explain(Request $request): JsonResponse {
    $body = json_decode((string) $request->getContent(), TRUE) ?: [];
    $line = static fn(string $key, int $max): string => mb_substr(trim(is_string($body[$key] ?? NULL) ? $body[$key] : ''), 0, $max);
    if ($line('problem', 400) === '') {
      return new JsonResponse(['error' => 'There is no problem to explain.'], 400);
    }
    $rule = preg_match('/^[a-z-]{1,40}$/', $line('rule', 40)) ? $line('rule', 40) : '';
    try {
      $answers = \Drupal::service('meck_ai_quality.explainer')->explain([['rule' => $rule, 'evidence' => $line('problem', 400), 'target' => $line('markup', 400)]], $line('page', 200));
    }
    catch (GateDeniedException $e) {
      return new JsonResponse(['error' => $e->getMessage()], 403);
    }
    catch (\Throwable $e) {
      \Drupal::logger('meck_ai_quality')->warning('No explanation: @m', ['@m' => $e->getMessage()]);
      return new JsonResponse(['error' => 'The AI service did not answer. Try again in a moment.'], 502);
    }
    return isset($answers[0]) ? new JsonResponse($answers[0]) : new JsonResponse(['error' => 'AI had no answer for this one.'], 422);
  }

}
