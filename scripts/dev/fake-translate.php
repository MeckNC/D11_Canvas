<?php

/**
 * @file
 * Runs AutoTranslate on a node with a stand-in translator that prefixes each
 * piece of text with [code]. drush php:script fake-translate.php -- NID
 */

use Drupal\ai_translate\EntityTranslationOrchestratorInterface;
use Drupal\ai_translate\EntityTranslationResult;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Session\AccountInterface;

$real = \Drupal::service('ai_translate.translation_orchestrator');
$fake = new class($real) implements EntityTranslationOrchestratorInterface {
  public function __construct(private EntityTranslationOrchestratorInterface $real) {}
  public function checkTranslateAccess(ContentEntityInterface $entity, AccountInterface $account, string $langTo): \Drupal\Core\Access\AccessResultInterface { return $this->real->checkTranslateAccess($entity, $account, $langTo); }
  public function resolveSourceEntity(ContentEntityInterface $e, string $l): ContentEntityInterface { return $this->real->resolveSourceEntity($e, $l); }
  public function extractTextMetadata(ContentEntityInterface $e): array { return $this->real->extractTextMetadata($e); }
  public function translateTextMetadataItem(array $f, LanguageInterface $from, LanguageInterface $to, array $c = []): ?array {
    $f['translated'] = [];
    foreach ($f['_columns'] as $col) {
      $v = (string) ($f[$col] ?? '');
      $f['translated'][$col] = preg_match('/^\s*</', $v) ? preg_replace('/>([^<\s])/u', '>[' . $to->getId() . '] $1', $v, 1) : '[' . $to->getId() . '] ' . $v;
    }
    return $f;
  }
  public function saveTranslatedEntity(ContentEntityInterface $e, string $l, array $p, array $f = []): EntityTranslationResult { return $this->real->saveTranslatedEntity($e, $l, $p, $f); }
  public function translateEntity(ContentEntityInterface $e, string $a, string $b): EntityTranslationResult { return $this->real->translateEntity($e, $a, $b); }
};
\Drupal::getContainer()->set('ai_translate.translation_orchestrator', $fake);
$nid = (int) $extra[0];
$report = \Drupal::service('meck_canvas.auto_translate')->translate($nid);
print_r($report);
$node = \Drupal::entityTypeManager()->getStorage('node')->loadUnchanged($nid);
foreach ($node->getTranslationLanguages() as $code => $lang) {
  $t = $node->getTranslation($code);
  printf("%-8s %s | published=%d | state=%s\n", $code, $t->getTitle(), $t->isPublished(), $t->hasField('moderation_state') ? $t->get('moderation_state')->value : '-');
}
