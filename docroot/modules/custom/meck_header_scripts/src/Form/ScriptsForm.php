<?php

declare(strict_types=1);

namespace Drupal\meck_header_scripts\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\meck_header_scripts\SharedStore;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Header scripts: this site's, or (www) any site's and Global.
 */
final class ScriptsForm extends FormBase {

  /**
   * The shared store.
   */
  protected SharedStore $store;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    $form = new self();
    $form->store = $container->get('meck_header_scripts.store');
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'meck_header_scripts_form';
  }

  /**
   * The set being edited: 'global' or a site key.
   */
  protected function target(string $scope): string {
    $own = $this->store->siteKey();
    if ($scope !== 'all') {
      return $own;
    }
    $asked = (string) $this->getRequest()->query->get('target', 'global');
    return $asked === 'global' ? 'global' : (SharedStore::cleanKey($asked) ?: $own);
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, string $scope = 'site'): array {
    $own = $this->store->siteKey();
    try {
      $this->store->register((string) $this->config('system.site')->get('name'));
    }
    catch (\Throwable) {
      // Shown below as a warning when saving fails.
    }
    $target = $this->target($scope);
    $set = $this->store->load($target);
    $form_state->set('target', $target);

    $form['intro'] = [
      '#markup' => '<p>' . $this->t('JavaScript added to every page, without Google Tag Manager. Paste a snippet as you were given it (with its &lt;script&gt; tags), or plain JavaScript. Changes show within five minutes on every page, logged in or not.') . '</p>'
        . '<p><strong>' . $this->t('Scripts run with full access to every page and visitor. Only add code from a trusted source, and test it on Stage first.') . '</strong></p>',
    ];
    if (!$this->store->isShared()) {
      $this->messenger()->addWarning($this->t('This environment has no shared files folder: the scripts here apply to this site only, and Global scripts are not shared.'));
    }

    if ($scope === 'all') {
      $links = ['global' => $this->t('Global (every site)')];
      foreach ($this->store->sites() as $key => $name) {
        $links[$key] = $name . ' (' . $key . ')';
      }
      $links[$own] ??= $this->t('This site (@key)', ['@key' => $own]);
      $form['target'] = [
        '#type' => 'select',
        '#title' => $this->t('Scripts for'),
        '#options' => $links,
        '#default_value' => $target,
        '#description' => $this->t('Sites show here once they have this module (after their next cron run).'),
        '#attributes' => ['onchange' => 'window.location.search = "target=" + encodeURIComponent(this.value);'],
      ];
    }
    $form['heading'] = [
      '#markup' => '<h2>' . ($target === 'global' ? $this->t('Global scripts: every site') : $this->t('Scripts for @key', ['@key' => $target])) . '</h2>'
        . ($set['updated'] ? '<p>' . $this->t('Last saved @date by @by.', ['@date' => date('M j, Y g:i a', $set['updated']), '@by' => $set['by'] ?: '?']) . '</p>' : ''),
    ];

    if ($target !== 'global') {
      $form['use_global'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Also run the Global scripts (set on www for every site)'),
        '#default_value' => $set['use_global'],
      ];
      if ($scope !== 'all') {
        $global = $this->store->load('global')['scripts'];
        $items = array_map(fn($s) => ($s['label'] ?: $this->t('Untitled')) . ' (' . ($s['placement'] === 'body' ? $this->t('end of page') : $this->t('header')) . ($s['enabled'] ? '' : ', ' . $this->t('off')) . ')', $global);
        $form['global_list'] = [
          '#theme' => 'item_list',
          '#title' => $this->t('Global scripts (managed on www)'),
          '#items' => $items ?: [$this->t('None.')],
        ];
      }
    }

    $form['scripts'] = ['#tree' => TRUE];
    $scripts = $set['scripts'];
    $scripts[] = ['label' => '', 'code' => '', 'placement' => 'head', 'admin' => FALSE, 'enabled' => TRUE];
    foreach ($scripts as $i => $script) {
      $new = $script['code'] === '';
      $form['scripts'][$i] = [
        '#type' => 'details',
        '#title' => $new ? $this->t('Add a script') : ($script['label'] ?: $this->t('Script @n', ['@n' => $i + 1])) . ($script['enabled'] ? '' : ' ' . $this->t('(off)')),
        '#open' => $new && !$set['scripts'],
      ];
      $form['scripts'][$i]['label'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Name'),
        '#description' => $this->t('For you, for example "Siteimprove" or "Chat widget".'),
        '#default_value' => $script['label'],
        '#maxlength' => 120,
      ];
      $form['scripts'][$i]['code'] = [
        '#type' => 'textarea',
        '#title' => $this->t('Code'),
        '#default_value' => $script['code'],
        '#rows' => 8,
        '#attributes' => ['spellcheck' => 'false', 'style' => 'font-family: monospace'],
        '#description' => $new ? $this->t('Leave empty to add nothing.') : $this->t('Empty it to remove this script.'),
      ];
      $form['scripts'][$i]['placement'] = [
        '#type' => 'radios',
        '#title' => $this->t('Where'),
        '#options' => ['head' => $this->t('Page header (top of &lt;head&gt;)'), 'body' => $this->t('End of the page (before &lt;/body&gt;)')],
        '#default_value' => $script['placement'],
      ];
      $form['scripts'][$i]['enabled'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('On'),
        '#default_value' => $script['enabled'],
      ];
      $form['scripts'][$i]['admin'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Also on admin pages (editing screens)'),
        '#default_value' => $script['admin'],
      ];
    }

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save')];
    if ($scope === 'site' && $this->currentUser()->hasPermission('administer meck header scripts on all sites')) {
      $form['actions']['all'] = [
        '#type' => 'link',
        '#title' => $this->t('All sites and Global'),
        '#url' => Url::fromRoute('meck_header_scripts.all'),
        '#attributes' => ['class' => ['button']],
      ];
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    foreach ((array) $form_state->getValue('scripts') as $i => $script) {
      $code = (string) ($script['code'] ?? '');
      if (mb_strlen($code) > SharedStore::MAX_CODE) {
        $form_state->setErrorByName("scripts][$i][code", $this->t('A script can be at most @n characters.', ['@n' => SharedStore::MAX_CODE]));
      }
      if (preg_match('~<\?php~i', $code)) {
        $form_state->setErrorByName("scripts][$i][code", $this->t('PHP is not allowed.'));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $target = (string) $form_state->get('target');
    try {
      $this->store->save($target, array_values((array) $form_state->getValue('scripts')), (bool) $form_state->getValue('use_global', TRUE), (string) $this->currentUser()->getAccountName());
      Cache::invalidateTags(['meck_header_scripts']);
      $this->messenger()->addStatus($this->t('Saved. Pages pick up the change within five minutes.'));
      $this->logger('meck_header_scripts')->notice('Header scripts for @target saved by @user.', ['@target' => $target, '@user' => $this->currentUser()->getAccountName()]);
    }
    catch (\Throwable $e) {
      $this->messenger()->addError(Html::escape($e->getMessage()));
    }
  }

}
