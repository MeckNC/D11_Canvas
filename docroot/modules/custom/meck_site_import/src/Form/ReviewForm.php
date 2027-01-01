<?php

declare(strict_types=1);

namespace Drupal\meck_site_import\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\meck_site_import\Store;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * One page: live beside new, what became what, and the answer.
 */
final class ReviewForm extends FormBase {

  public function __construct(
    private readonly Store $store,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  public static function create(ContainerInterface $container): self {
    return new self($container->get('meck_site_import.store'), $container->get('entity_type.manager'));
  }

  public function getFormId(): string {
    return 'meck_site_import_review';
  }

  public function buildForm(array $form, FormStateInterface $form_state, string $site = '', int $page = 0): array {
    $pages = $this->store->pages($site);
    $row = $pages[$page] ?? throw new NotFoundHttpException();
    $node = $this->entityTypeManager->getStorage('node')->load($row['nid']);
    $form_state->set('site', $site)->set('page', $page);
    $keys = array_keys($pages);
    $at = (int) array_search($page, $keys, TRUE);
    $form['#attached']['library'][] = 'meck_site_import/review';
    $form['#attributes']['class'][] = 'msi';
    $form['#cache']['max-age'] = 0;

    $form['top'] = ['#type' => 'container', '#attributes' => ['class' => ['msi-top']]];
    $form['top']['state'] = ['#markup' => '<p class="msi-where"><strong>' . $this->t('Page @n of @all', ['@n' => $at + 1, '@all' => count($keys)]) . '</strong> <span class="msi-state msi-state--' . $row['status'] . '">' . $this->t(Store::LABELS[$row['status']]) . '</span> <code>' . Html::escape($row['path']) . '</code></p>'];
    $links = [];
    foreach (['Previous page' => $keys[$at - 1] ?? NULL, 'Next page' => $keys[$at + 1] ?? NULL] as $label => $to) {
      if ($to !== NULL) {
        $links[] = ['#type' => 'link', '#title' => $this->t($label), '#url' => Url::fromRoute('meck_site_import.page', ['site' => $site, 'page' => $to])];
      }
    }
    $links[] = ['#type' => 'link', '#title' => $this->t('All pages'), '#url' => Url::fromRoute('meck_site_import.site', ['site' => $site])];
    if ($node) {
      $links[] = ['#type' => 'link', '#title' => $this->t('Edit the new page'), '#url' => $node->toUrl('edit-form')];
    }
    $form['top']['links'] = ['#theme' => 'item_list', '#items' => $links, '#attributes' => ['class' => ['msi-links']]];

    $form['view'] = ['#type' => 'container', '#attributes' => ['class' => ['msi-view'], 'data-msi-view' => '']];
    $form['view']['size'] = [
      '#type' => 'inline_template',
      '#template' => '<div class="msi-size" role="group" aria-label="{{ label }}"><button type="button" class="button button--small" data-msi-size="desktop" aria-pressed="true">{{ computer }}</button> <button type="button" class="button button--small" data-msi-size="phone" aria-pressed="false">{{ phone }}</button></div><div class="msi-size"><button type="button" class="button button--small" data-msi-whole aria-pressed="false">{{ whole }}</button></div>',
      '#context' => ['label' => $this->t('Screen size'), 'computer' => $this->t('Computer'), 'phone' => $this->t('Phone'), 'whole' => $this->t('Show whole pages')],
    ];
    $form['view']['frames'] = [
      '#type' => 'inline_template',
      '#template' => '<div class="msi-frames">
        <section class="msi-side"><h2>{{ live }}</h2><div class="msi-box"><iframe data-msi-frame="live" src="{{ live_url }}" title="{{ live }}" sandbox="allow-same-origin allow-popups"></iframe></div></section>
        <section class="msi-side"><h2>{{ new }}</h2>{% if new_url %}<div class="msi-box"><iframe data-msi-frame="new" src="{{ new_url }}" title="{{ new }}"></iframe></div>{% else %}<p>{{ gone }}</p>{% endif %}</section>
      </div>',
      '#context' => [
        'live' => $this->t('Live page today'),
        'new' => $this->t('New page'),
        'gone' => $this->t('The new page was deleted.'),
        'live_url' => Url::fromRoute('meck_site_import.live', ['site' => $site, 'page' => $page])->toString(),
        'new_url' => $node ? $node->toUrl()->toString() : '',
      ],
    ];

    $items = [];
    foreach ($row['map'] as $i => $m) {
      $items[] = [
        'data' => [
          ['data' => ['#type' => 'inline_template', '#template' => '<button type="button" class="msi-find" data-msi-find="{{ find }}"><span class="visually-hidden">{{ show }}</span> {{ n }}</button>', '#context' => ['find' => $m['find'], 'n' => $i + 1, 'show' => $this->t('Show component')]]],
          $m['old'],
          $m['new'] !== '' ? $m['new'] : $this->t('Left out'),
          $m['find'],
          $m['note'],
        ],
        'class' => $m['new'] === '' ? ['msi-out'] : [],
      ];
    }
    $form['map'] = [
      '#type' => 'table',
      '#caption' => $this->t('What each component became. Press a number to see it in both pages.'),
      '#header' => [$this->t('Show'), $this->t('Live page'), $this->t('New page'), $this->t('Starts with'), $this->t('Note')],
      '#rows' => $items,
      '#empty' => $this->t('The live page had no components.'),
    ];
    foreach (['notes' => $this->t('Things to check'), 'missing' => $this->t('On the live page, but not found on the new page')] as $key => $title) {
      if ($row[$key]) {
        $form[$key] = [
          '#theme' => 'item_list',
          '#title' => $title,
          '#items' => array_map(static fn(string $s): array => ['#plain_text' => $s], $row[$key]),
          '#wrapper_attributes' => ['class' => ['msi-list']],
        ];
      }
    }
    $form['comment'] = [
      '#type' => 'textarea',
      '#title' => $this->t('What should change?'),
      '#description' => $this->t('Needed for "Needs work."'),
      '#default_value' => (string) $row['comment'],
      '#rows' => 2,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['approve'] = ['#type' => 'submit', '#value' => $this->t('Approve'), '#button_type' => 'primary', '#status' => Store::APPROVED, '#name' => 'approve'];
    $form['actions']['work'] = ['#type' => 'submit', '#value' => $this->t('Needs work'), '#status' => Store::WORK, '#name' => 'work'];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (($form_state->getTriggeringElement()['#status'] ?? '') === Store::WORK && trim((string) $form_state->getValue('comment')) === '') {
      $form_state->setErrorByName('comment', $this->t('Say what should change on this page.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $site = (string) $form_state->get('site');
    $page = (int) $form_state->get('page');
    $status = (string) $form_state->getTriggeringElement()['#status'];
    $this->store->review($site, $page, $status, (string) $form_state->getValue('comment'), $this->currentUser());
    $pages = $this->store->pages($site);
    $this->messenger()->addStatus($this->t('@page: @state.', ['@page' => $pages[$page]['title'], '@state' => $this->t(Store::LABELS[$status])]));
    // On to the next page that waits, or back to the list.
    $keys = array_keys($pages);
    $at = (int) array_search($page, $keys, TRUE);
    foreach ([...array_slice($keys, $at + 1), ...array_slice($keys, 0, $at)] as $next) {
      if ($pages[$next]['status'] === Store::NEW) {
        $form_state->setRedirect('meck_site_import.page', ['site' => $site, 'page' => $next]);
        return;
      }
    }
    $form_state->setRedirect('meck_site_import.site', ['site' => $site]);
  }

}
