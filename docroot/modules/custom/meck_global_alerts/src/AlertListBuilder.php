<?php

declare(strict_types=1);

namespace Drupal\meck_global_alerts;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Url;
use Drupal\meck_global_alerts\Entity\GlobalAlert;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Content > Global alerts: every alert, with switch, duplicate and delete.
 */
class AlertListBuilder extends EntityListBuilder {

  public function __construct(
    EntityTypeInterface $entity_type,
    EntityStorageInterface $storage,
    protected DateFormatterInterface $dateFormatter,
    protected TimeInterface $time,
  ) {
    parent::__construct($entity_type, $storage);
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    return new static(
      $entity_type,
      $container->get('entity_type.manager')->getStorage($entity_type->id()),
      $container->get('date.formatter'),
      $container->get('datetime.time'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function load(): array {
    $ids = $this->getStorage()->getQuery()->accessCheck(FALSE)->sort('status', 'DESC')->sort('changed', 'DESC')->execute();
    return $this->storage->loadMultiple($ids);
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'label' => $this->t('Name'),
      'tone' => $this->t('Color'),
      'state' => $this->t('Showing now'),
      'when' => $this->t('Start / end'),
      'changed' => $this->t('Changed'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    assert($entity instanceof GlobalAlert);
    $format = fn(int $t): string => $t ? $this->dateFormatter->format($t, 'short') : '–';
    $active = (bool) $entity->get('status')->value;
    $state = $entity->isShowing($this->time->getCurrentTime())
      ? $this->t('Yes')
      : ($active ? $this->t('No (outside its times)') : $this->t('No (switched off)'));
    return [
      'label' => $entity->label(),
      'tone' => ucfirst($entity->tone()),
      'state' => $state,
      'when' => $format((int) $entity->get('start')->value) . ' / ' . $format((int) $entity->get('end')->value),
      'changed' => $format((int) $entity->get('changed')->value),
    ] + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   */
  protected function getDefaultOperations(EntityInterface $entity): array {
    $operations = parent::getDefaultOperations($entity);
    if ($entity->access('update')) {
      $operations['toggle'] = [
        'title' => $entity->get('status')->value ? $this->t('Switch off') : $this->t('Switch on'),
        'weight' => -5,
        'url' => Url::fromRoute('entity.meck_global_alert.toggle', ['meck_global_alert' => $entity->id()]),
      ];
      $operations['duplicate'] = [
        'title' => $this->t('Duplicate'),
        'weight' => 20,
        'url' => Url::fromRoute('entity.meck_global_alert.duplicate', ['meck_global_alert' => $entity->id()]),
      ];
    }
    return $operations;
  }

  /**
   * {@inheritdoc}
   */
  public function render(): array {
    $www = \Drupal::service('meck_global_alerts.data')->isSource();
    $build['intro'] = [
      '#markup' => '<p>' . ($www
        ? $this->t('Alerts across the top of every page on every county site. Switching one on or off shows or hides it everywhere within about a minute. Up to three show at once, red first. Keep ready-made alerts here switched off and switch them on when needed.')
        : $this->t('<strong>Site alerts</strong> show across the top of every page on <strong>this site only</strong>, beside any global alerts from the County site (www). Up to three show at once, red first, then the global ones before this site’s. Alerts for every county site are posted on www.')) . '</p>',
    ];
    // 1.4.0: the translation notice is set up here too.
    $notice = TranslationNotice::settings();
    $build['notice'] = [
      '#type' => 'table',
      '#caption' => $this->t('Translation notice'),
      '#header' => [$this->t('Text'), $this->t('Shows on'), $this->t('Status'), $this->t('Operations')],
      '#rows' => [[
        $notice['text'] . ' ' . $notice['question'],
        $this->t('Every page not in English, under any alerts'),
        $notice['status'] ? $this->t('On') : $this->t('Off'),
        ['data' => [
          '#type' => 'link',
          '#title' => TranslationNotice::copied() === NULL ? $this->t('Edit') : $this->t('View (managed on www)'),
          '#url' => Url::fromRoute('meck_global_alerts.translation_notice'),
          '#attributes' => ['class' => ['button', 'button--small'], 'aria-label' => $this->t('Edit the translation notice')],
        ]],
      ]],
      '#cache' => ['tags' => ['config:' . TranslationNotice::CONFIG, AlertData::COPY_TAG]],
    ];
    return $build + parent::render();
  }

}
