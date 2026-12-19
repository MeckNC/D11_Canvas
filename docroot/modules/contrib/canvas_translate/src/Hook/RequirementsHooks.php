<?php

declare(strict_types=1);

namespace Drupal\canvas_translate\Hook;

use Drupal\canvas_translate\Controller\ApiTranslateController;
use Drupal\canvas_translate\Install\Requirements\CanvasTranslateRequirements;
use Drupal\canvas_translate\Service\TranslatableFieldGlue;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Status-report check: translation must be enabled for Canvas content.
 *
 * Canvas ships canvas_page base fields as non-translatable, and a config
 * import can silently revert the language settings. When page translation
 * cannot work at all (translation not enabled for the bundle, or no written
 * field translatable — see ApiTranslateController::translatabilitySetup()),
 * the API refuses and the SPA hides the workspace, so surface it here too.
 * Individually non-translatable fields are normal site configuration and are
 * not reported. A site that translates only other entities with a component
 * tree (e.g. nodes using Canvas Override) is not reported either: the
 * workspace works for them.
 */
final class RequirementsHooks {

  use StringTranslationTrait;

  public function __construct(
    private readonly EntityFieldManagerInterface $entityFieldManager,
    private readonly EntityTypeBundleInfoInterface $entityTypeBundleInfo,
    private readonly LanguageManagerInterface $languageManager,
    private readonly TranslatableFieldGlue $glue,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Implements hook_runtime_requirements().
   */
  #[Hook('runtime_requirements')]
  public function runtimeRequirements(): array {
    $requirements = [];
    if ($this->moduleHandler->moduleExists('canvas_multilingual')) {
      $requirements['canvas_translate_multilingual_conflict'] = CanvasTranslateRequirements::multilingualConflict();
    }
    return $requirements + $this->translatabilityRequirements();
  }

  /**
   * Reports when no Canvas content can be translated at all.
   */
  private function translatabilityRequirements(): array {
    foreach ($this->glue->treeBundles() as $entity_type_id => $bundles) {
      foreach ($bundles as $bundle) {
        $setup = ApiTranslateController::translatabilitySetup(
          $this->entityFieldManager->getFieldDefinitions($entity_type_id, $bundle),
          $this->entityTypeBundleInfo->getBundleInfo($entity_type_id),
          $entity_type_id,
          $bundle,
        );
        if (!$setup['blocked']) {
          return [];
        }
      }
    }
    return [
      'canvas_translate_translatability' => [
        'title' => $this->t('Canvas Translate'),
        'value' => $this->t('Translation is not enabled for Canvas pages.'),
        'description' => $this->t('Translating a page would overwrite the original language, so Canvas Translate hides the page-translation workspace. Enable translation for Canvas pages and select the fields you want to be translated on the <a href=":url">Content language settings</a> page.', [':url' => Url::fromRoute('language.content_settings_page')->toString()]),
        // An error once the site is actually multilingual; before that the
        // module is installed but setup is simply unfinished.
        'severity' => $this->languageManager->isMultilingual() ? RequirementSeverity::Error : RequirementSeverity::Warning,
      ],
    ];
  }

}
