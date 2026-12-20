<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Controller;

use Drupal\canvas\AutoSave\AutoSaveManager;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Page data for the page check in Canvas (0.28.0).
 *
 * The check itself runs in the editor, on the preview of the working copy.
 * This adds what the preview does not show: the summary and the meta
 * description of the working copy (or the saved page when there is none).
 */
final class PageCheckController implements ContainerInjectionInterface {

  use AutowireTrait;

  public function __construct(
    private readonly AutoSaveManager $autoSaveManager,
  ) {}

  public function data(EntityInterface $entity): JsonResponse {
    $working = $this->autoSaveManager->getAutoSaveEntity($entity)->entity ?? $entity;
    $out = ['summary' => NULL, 'description' => NULL];
    if ($working instanceof FieldableEntityInterface) {
      if ($working->hasField('field_summary')) {
        $out['summary'] = trim(strip_tags((string) $working->get('field_summary')->value));
      }
      foreach (['field_metatag', 'field_meta_tags', 'metatag'] as $field) {
        if ($working->hasField($field) && !$working->get($field)->isEmpty()) {
          $value = (string) $working->get($field)->value;
          $tags = json_decode($value, TRUE);
          if (!is_array($tags)) {
            $tags = @unserialize($value, ['allowed_classes' => FALSE]);
          }
          if (is_array($tags) && isset($tags['description']) && is_string($tags['description'])) {
            $out['description'] = trim($tags['description']);
          }
          break;
        }
      }
    }
    $response = new JsonResponse($out);
    $response->setPrivate();
    return $response;
  }


  /**
   * A07: a summary draft for the working copy (0.30.0).
   */
  public function summaryDraft(EntityInterface $entity): JsonResponse {
    if (!\Drupal::hasService('meck_ai_editor.assistant') || !\Drupal::currentUser()->hasPermission('use meck ai editor')) {
      return new JsonResponse(['error' => 'AI suggestions are not available to you.'], 403);
    }
    $working = $this->autoSaveManager->getAutoSaveEntity($entity)->entity ?? $entity;
    $text = '';
    if (\Drupal::hasService('ai_translate.text_extractor')) {
      foreach (\Drupal::service('ai_translate.text_extractor')->extractTextMetadata($working) as $piece) {
        foreach ((array) ($piece['_columns'] ?? []) as $column) {
          $text .= ' ' . strip_tags((string) ($piece[$column] ?? ''));
        }
      }
    }
    try {
      $result = \Drupal::service('meck_ai_editor.assistant')->metadata((string) $working->label(), '', trim($text), ['entity_type' => $entity->getEntityTypeId(), 'entity_id' => (string) $entity->id()]);
    }
    catch (\Throwable $e) {
      return new JsonResponse(['error' => 'The AI service did not answer: ' . $e->getMessage()], 502);
    }
    return new JsonResponse(['summary' => $result['summary']['text'] ?? '', 'flags' => $result['summary']['flags'] ?? [], 'description' => $result['description']['text'] ?? '']);
  }

}
