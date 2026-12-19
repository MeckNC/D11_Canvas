<?php

namespace Drupal\jsonapi_extras\Hook;

use Drupal\Component\Utility\DeprecationHelper;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Theme\ThemePreprocess;

/**
 * Hook implementations for jsonapi_extras.
 */
class JsonapiExtrasHooks {
  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match) {
    switch ($route_name) {
      case 'entity.jsonapi_resource_config.collection':
        $output = '';
        $output .= '<p>' . $this->t('The following table shows the list of JSON:API resource types available.') . '</p>';
        $output .= '<p>' . $this->t("Use the overwrite operation to overwrite a resource type's configuration. You can revert back to the default configuration using the revert operation.") . '</p>';
        return $output;
    }
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme() {
    return [
      'expandable_rows_table' => [
        'variables' => [
          'header' => NULL,
          'rows' => NULL,
          'footer' => NULL,
          'attributes' => [],
          'caption' => NULL,
          'colgroups' => [],
          'sticky' => FALSE,
          'responsive' => TRUE,
          'empty' => '',
        ],
        'initial preprocess' => self::class . ':preprocessExpandableRowsTable',
      ],
    ];
  }

  /**
   * Prepares variables for the expandable rows table template.
   *
   * @param array $variables
   *   The variables of the 'expandable_rows_table' theme hook.
   */
  public function preprocessExpandableRowsTable(array &$variables): void {
    DeprecationHelper::backwardsCompatibleCall(
      \Drupal::VERSION,
      '11.3.0',
      function () use (&$variables) {
        \Drupal::service(ThemePreprocess::class)->preprocessTable($variables);
      },
      function () use (&$variables) {
        template_preprocess_table($variables);
      },
    );
  }

}
