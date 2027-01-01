<?php

declare(strict_types=1);

namespace Drupal\meck_global_content\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\meck_global_content\GlobalContent;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Appearance > Meck Global Content: what www shares with every site.
 */
class GlobalContentForm extends FormBase {

  public function __construct(protected GlobalContent $global, protected EntityTypeManagerInterface $entityTypeManager) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('meck_global_content.sync'), $container->get('entity_type.manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'meck_global_content_settings';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $source = $this->global->isSource();
    $form['intro'] = [
      '#markup' => '<p>' . $this->t('Content every county site shows the same way. www chooses it here; the other sites copy it when code is deployed or with <a href=":sync">Global content sync</a> (Run cron menu). It never runs on a schedule.', [
        ':sync' => Url::fromRoute('meck_global_content.sync_now')->toString(),
      ]) . '</p>',
    ];
    if (!$source) {
      $form['readonly'] = [
        '#markup' => '<p><strong>' . $this->t('Managed on @host. Copied blocks are read-only here.', ['@host' => $this->global->sourceHost()]) . '</strong></p>',
      ];
      return $form;
    }
    $shared = $this->global->shared();
    $options = [];
    $storage = $this->entityTypeManager->getStorage('block_content');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('reusable', TRUE)->sort('info')->execute();
    foreach ($storage->loadMultiple($ids) as $block) {
      $options[$block->uuid()] = $block->label() . ' (' . $block->bundle() . ')';
    }
    $form['blocks'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Shared blocks'),
      '#options' => $options,
      '#default_value' => array_values(array_intersect($shared['blocks'], array_keys($options))),
      '#description' => $this->t('Reusable blocks from the Custom block library, copied to every site with the same ID, for example the County Subscriptions tab on /subscribe. Each site places them where it wants (a page, a Meck Tabs panel).'),
    ];
    $form['redirects'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Shared redirects'),
      '#rows' => 4,
      '#default_value' => implode("\n", array_map(static fn(array $r): string => $r['from'] . ' => ' . $r['to'], $shared['redirects'])),
      '#placeholder' => '/old-address => https://www.mecknc.gov/new-address',
      '#description' => $this->t('One per line: a path on every other site => the page on www (https://). Not for the policy pages: links to those are updated instead.'),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save'), '#button_type' => 'primary'];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $blocks = array_values(array_filter((array) $form_state->getValue('blocks')));
    $redirects = GlobalContent::parseRedirects((string) $form_state->getValue('redirects'));
    $this->global->saveShared($blocks, $redirects);
    $this->messenger()->addStatus($this->t('Saved: @b shared blocks and @r redirects. Other sites copy them at their next deploy or Global content sync.', [
      '@b' => count($blocks),
      '@r' => count($redirects),
    ]));
  }

}
