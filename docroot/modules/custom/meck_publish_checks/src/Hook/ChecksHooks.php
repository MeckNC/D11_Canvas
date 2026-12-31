<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks\Hook;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Link;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\meck_publish_checks\Fingerprint;
use Drupal\meck_publish_checks\Form\ChecksForm;
use Drupal\meck_publish_checks\PublishGate;
use Drupal\meck_publish_checks\Runner;
use Drupal\meck_publish_checks\Store;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Holds pages back, starts the checks and shows where they are.
 */
final class ChecksHooks {

  use StringTranslationTrait;

  public function __construct(
    #[Autowire(service: 'meck_publish_checks.gate')]
    private readonly PublishGate $gate,
    #[Autowire(service: 'meck_publish_checks.runner')]
    private readonly Runner $runner,
    #[Autowire(service: 'meck_publish_checks.store')]
    private readonly Store $store,
    private readonly MessengerInterface $messenger,
  ) {}

  /**
   * Before Content Moderation decides which version is live.
   */
  #[Hook('node_presave')]
  public function presave(NodeInterface $node): void {
    $main = $node->getUntranslated();
    $this->gate->keepApproval($main);
    if ($this->gate->publishesInCanvas($main) && ($this->gate->isCleared($main) || $this->gate->allowed($main))) {
      foreach ([$main, $node] as $translation) {
        $translation->set('moderation_state', 'published');
      }
    }
    if ($this->gate->hold($node)) {
      $node->meckHeldBack = TRUE;
    }
    $this->gate->settle($node);
  }

  #[Hook('node_insert')]
  public function insert(NodeInterface $node): void {
    $this->saved($node);
  }

  #[Hook('node_update')]
  public function update(NodeInterface $node): void {
    $this->saved($node);
  }

  private function saved(NodeInterface $node): void {
    $main = $node->getUntranslated();
    if (!empty($node->meckPublishChecks) || !$this->gate->applies($main)) {
      return;
    }
    $nid = (int) $node->id();
    // Canvas removes its own copy after it has published it.
    if (!$node->isSyncing() && \Drupal::routeMatch()->getRouteName() !== 'canvas.api.auto-save.post') {
      $this->runner->carryOver($node);
    }
    if ($this->gate->goesLive($main) && $main->isPublished()) {
      if ($this->store->run($nid)) {
        $this->store->setRun($nid, ['status' => 'published', 'message' => '']);
      }
      return;
    }
    if (!$this->gate->enforce || !$this->gate->isWaiting($main)) {
      return;
    }
    $link = Link::fromTextAndUrl($this->t('See the publishing checks'), Url::fromRoute('meck_publish_checks.page', ['node' => $nid]))->toString();
    if (Store::passed($this->store->approval($nid, Fingerprint::of($this->runner->current($nid) ?? $main)))) {
      $this->messenger->addStatus($this->t('Both publishing checks have passed. The page is ready for a webmaster to publish. @link.', ['@link' => $link]));
      return;
    }
    $this->runner->request($nid);
    if (!empty($node->meckHeldBack)) {
      $this->messenger->addWarning($this->t('"@title" was not published. A page can go live only after its accessibility and editorial checks pass. Your changes are saved and submitted, and the checks have started. @link.', ['@title' => $node->label(), '@link' => $link]));
    }
    else {
      $this->messenger->addStatus($this->t('The page is submitted. The accessibility and editorial checks have started. @link.', ['@link' => $link]));
    }
  }

  /**
   * "Save draft" in Canvas.
   */
  #[Hook('meck_canvas_draft_saved')]
  public function draftSaved(EntityInterface $entity): void {
    if ($entity instanceof NodeInterface) {
      $this->runner->draftSaved((int) $entity->id());
    }
  }

  /**
   * Tells Canvas's own page check that this one decides.
   */
  #[Hook('js_settings_alter')]
  public function settings(array &$settings): void {
    if (isset($settings['canvas'])) {
      $settings['meckPublishChecksOn'] = $this->gate->on();
    }
  }

  #[Hook('node_delete')]
  public function deleted(NodeInterface $node): void {
    $this->store->forget((int) $node->id());
  }

  /**
   * The edit form: where the page stands, and the checks page after saving.
   */
  #[Hook('form_node_form_alter')]
  public function nodeForm(array &$form, FormStateInterface $form_state): void {
    $node = $form_state->getFormObject()->getEntity();
    // Only the checks set "Ready to publish", also for someone who may use
    // every step of the workflow.
    if ($node instanceof NodeInterface && $this->gate->applies($node) && isset($form['moderation_state']['widget'][0]['state']['#options'][PublishGate::SUBMITTED])) {
      unset($form['moderation_state']['widget'][0]['state']['#options'][PublishGate::READY]);
    }
    if (!$node instanceof NodeInterface || !$this->gate->applies($node) || \Drupal::routeMatch()->getRouteName() === 'canvas.api.form.content_entity') {
      return;
    }
    $form['meck_publish_checks'] = [
      '#type' => 'details',
      '#title' => $this->t('Publishing checks'),
      '#group' => 'advanced',
      '#weight' => -10,
      '#open' => TRUE,
      'text' => ['#markup' => '<p>' . (\Drupal::service('meck_ai_core.gate')->stopped()
        ? $this->t('Set the page to Submitted when it is done. AI is off, so spelling and grammar are not checked. When both checks pass, the page is ready for a webmaster to publish. If not, it goes back to Draft with a list of what to fix.')
        : $this->t('Set the page to Submitted when it is done. AI fixes what it can. When both checks pass, the page is ready for a webmaster to publish. If not, it goes back to Draft with a list of what to fix.')) . '</p>'],
    ];
    if (!$node->isNew()) {
      $form['meck_publish_checks']['badges'] = ChecksForm::badges($this->store->approval((int) $node->id(), Fingerprint::of($this->runner->current((int) $node->id()) ?? $node)), $this->store->busy((int) $node->id())) + ['#weight' => -1];
      $form['meck_publish_checks']['link'] = ['#type' => 'link', '#title' => $this->t('See the checks'), '#url' => Url::fromRoute('meck_publish_checks.page', ['node' => $node->id()])];
    }
    if (!$node->isNew() && $this->runner->workingCopy((int) $node->id())) {
      $form['meck_publish_canvas'] = [
        '#theme' => 'status_messages',
        '#message_list' => ['warning' => [$this->t('This page has changes in Canvas that are not published yet, and this form does not show them. What you change here is added to them. @link', [
          '@link' => Link::fromTextAndUrl($this->t('Open the page in Canvas'), Url::fromRoute('canvas.boot.entity', ['entity_type' => 'node', 'entity' => $node->id()]))->toString(),
        ])]],
        '#status_headings' => ['warning' => $this->t('Warning message')],
        '#weight' => -100,
      ];
    }
    // The checks set "Ready to publish", nobody else. An edit of such a page is
    // submitted again.
    $state = &$form['moderation_state']['widget'][0]['state'];
    if (isset($state['#options']) && !isset($state['#options'][PublishGate::READY]) && isset($state['#options'][PublishGate::SUBMITTED]) && $this->gate->state($node) === PublishGate::READY) {
      $state['#default_value'] = PublishGate::SUBMITTED;
    }
    unset($state);
    $form['#attached']['library'][] = 'meck_publish_checks/checks';
    foreach (['submit', 'publish'] as $button) {
      if (isset($form['actions'][$button]['#submit'])) {
        $form['actions'][$button]['#submit'][] = [self::class, 'toChecks'];
      }
    }
  }

  /**
   * Moderation Sidebar: the same.
   */
  #[Hook('form_moderation_sidebar_quick_transition_form_alter')]
  public function sidebar(array &$form, FormStateInterface $form_state): void {
    // Only the checks set "Ready to publish".
    unset($form['checks_passed']);
    foreach ($form as $key => $element) {
      if (is_array($element) && ($element['#type'] ?? '') === 'submit') {
        $form[$key]['#submit'] = array_merge($element['#submit'] ?? ['::submitForm'], [[self::class, 'toChecks']]);
      }
    }
  }

  /**
   * Opens the checks after a page is submitted.
   */
  public static function toChecks(array &$form, FormStateInterface $form_state): void {
    $object = $form_state->getFormObject();
    $node = $form_state->get('entity') ?: (method_exists($object, 'getEntity') ? $object->getEntity() : NULL);
    if (!$node instanceof NodeInterface || $node->isNew()) {
      return;
    }
    $latest = \Drupal::service('meck_publish_checks.runner')->subject((int) $node->id(), FALSE);
    $gate = \Drupal::service('meck_publish_checks.gate');
    if ($latest && $gate->applies($latest) && $gate->isWaiting($latest)) {
      \Drupal::request()->query->remove('destination');
      $form_state->setRedirect('meck_publish_checks.page', ['node' => $node->id()]);
    }
  }

}
