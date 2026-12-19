<?php

declare(strict_types=1);

namespace Drupal\linkit_convert\Form;

/**
 * Lists the optional modules the link converter supports.
 */
trait IntegrationsTrait {

  /**
   * Builds a table of the supported optional modules.
   *
   * @param array<string, array{label: string, installed: bool, description: string}> $integrations
   *   The integrations, see LinkConverterInterface::getIntegrations().
   *
   * @return array
   *   A render array.
   */
  protected function buildIntegrations(array $integrations): array {
    $rows = [];
    foreach ($integrations as $integration) {
      $rows[] = [
        $integration['label'],
        $integration['installed'] ? $this->t('Installed') : $this->t('Not installed'),
        $integration['description'],
      ];
    }
    return [
      '#type' => 'details',
      '#title' => $this->t('Supported modules'),
      '#description' => $this->t('The link converter supports these optional modules when they are installed.'),
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Module'), $this->t('Status'), $this->t('Support')],
        '#rows' => $rows,
        '#attributes' => ['class' => ['linkit-convert-integrations']],
      ],
    ];
  }

}
