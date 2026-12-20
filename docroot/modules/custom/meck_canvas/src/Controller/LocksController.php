<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Controller;

use Drupal\Core\Entity\EntityInterface;
use Drupal\meck_canvas\Locks;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Locked page parts, for the editor (0.30.0).
 */
final class LocksController {

  public function get(EntityInterface $entity): JsonResponse {
    $response = new JsonResponse([
      'locked' => Locks::get($entity),
      'canLock' => \Drupal::currentUser()->hasPermission(Locks::PERMISSION),
    ]);
    $response->setPrivate();
    return $response;
  }

  public function set(EntityInterface $entity, Request $request): JsonResponse {
    $body = json_decode((string) $request->getContent(), TRUE) ?: [];
    $uuid = (string) ($body['uuid'] ?? '');
    if (!preg_match('/^[0-9a-f-]{36}$/i', $uuid)) {
      return new JsonResponse(['error' => 'Unknown item.'], 400);
    }
    Locks::set($entity, $uuid, strip_tags((string) ($body['label'] ?? '')), !empty($body['locked']));
    return new JsonResponse(['locked' => Locks::get($entity)]);
  }

}
