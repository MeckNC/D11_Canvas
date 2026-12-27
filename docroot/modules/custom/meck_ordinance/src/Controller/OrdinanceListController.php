<?php

declare(strict_types=1);

namespace Drupal\meck_ordinance\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\meck_ordinance\DocumentType;
use Drupal\meck_ordinance\OrdinanceListBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The /ordinances page. The list banner is the page's only H1; the theme's
 * page title is suppressed in meck_ordinance_preprocess_page_title().
 */
final class OrdinanceListController extends ControllerBase {

  public function __construct(private readonly OrdinanceListBuilder $builder) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('meck_ordinance.list_builder'));
  }

  /**
   * The /policies page.
   */
  public function policies(): array {
    $page = $this->page();
    $page['list'] = $this->builder->build(['type' => DocumentType::POLICY, 'heading' => 'Policies', 'heading_level' => '1', 'banner' => TRUE], 'meck-ord-list-page');
    return $page;
  }

  /**
   * Page callback.
   */
  public function page(): array {
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['meck-ord-wrap', 'meck-ord-wrap--list']],
      'list' => $this->builder->build([
        'heading' => 'Code of Ordinances',
        'heading_level' => '1',
        'banner' => TRUE,
      ], 'meck-ord-list-page'),
    ];
  }

}
