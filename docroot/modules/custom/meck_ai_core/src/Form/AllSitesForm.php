<?php

declare(strict_types=1);

namespace Drupal\meck_ai_core\Form;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\meck_ai_core\AllSites;
use Drupal\meck_ai_core\Gate;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Asks before AI is stopped, or turned on, on every County site (parent only).
 */
final class AllSitesForm extends ConfirmFormBase {

  private bool $stop = TRUE;

  public function __construct(
    private readonly AllSites $allSites,
    private readonly Gate $gate,
  ) {}

  public static function create(ContainerInterface $container): self {
    return new self($container->get('meck_ai_core.all_sites'), $container->get('meck_ai_core.gate'));
  }

  /**
   * The page exists on the parent site only.
   */
  public static function access(): AccessResultInterface {
    return AccessResult::allowedIf(\Drupal::service('meck_ai_core.all_sites')->isParent())->setCacheMaxAge(0);
  }

  public function getFormId(): string {
    return 'meck_ai_all_sites';
  }

  public function buildForm(array $form, FormStateInterface $form_state, string $action = 'stop'): array {
    $this->stop = $action === 'stop';
    $form = parent::buildForm($form, $form_state);
    if (\Drupal::moduleHandler()->moduleExists('meck_buttons')) {
      $form['#attached']['library'][] = 'meck_buttons/buttons';
    }
    $form['actions']['submit']['#attributes']['class'] = ['meck-button', 'meck-button--solid', 'meck-button--' . ($this->stop ? 'red' : 'blue')];
    return $form;
  }

  public function getQuestion(): TranslatableMarkup {
    return $this->stop ? $this->t('Stop AI on all County sites?') : $this->t('Turn AI on for all County sites?');
  }

  public function getDescription(): TranslatableMarkup {
    return $this->stop
      ? $this->t('Every site refuses AI calls within about a minute. AI buttons stay, grayed out. Checks by fixed rules go on, and pages can be published without the AI review. You can turn AI back on here at any time.')
      : $this->t('AI works again on every site within about a minute. A site that was stopped with its own “Stop all AI on this site” setting stays stopped.');
  }

  public function getConfirmText(): TranslatableMarkup {
    return $this->stop ? $this->t('Stop AI on all sites') : $this->t('Turn AI on for all sites');
  }

  public function getCancelUrl(): Url {
    return Url::fromRoute('meck_ai_core.center');
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->gate->setStopAllSites($this->stop);
    $this->messenger()->addStatus($this->stop
      ? $this->t('AI is stopped on all County sites. The other sites follow within about a minute.')
      : $this->t('AI is on for all County sites. The other sites follow within about a minute.'));
    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
