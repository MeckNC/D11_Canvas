<?php

declare(strict_types=1);

namespace Drupal\meck_footer_blocks\Plugin\Block;

use Drupal\Component\Utility\EmailValidatorInterface;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Meck contact info: successor to datum_block:contact-info.
 *
 * Same fields and output as the Datum contact-info component (office name,
 * phone, email), as plain block settings.
 */
#[Block(
  id: 'meck_contact_info',
  admin_label: new TranslatableMarkup('Meck contact info'),
  category: new TranslatableMarkup('Meck Components'),
)]
class MeckContactInfoBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    // Values from the WWW contactinfo block (Nov. 16 export). Public
    // contact details, not secrets.
    return [
      'name' => 'Mecklenburg County',
      'phone' => '980-314-2900',
      'email' => 'clerk@MeckNC.gov',
    ] + parent::defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $form['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Office name'),
      '#default_value' => $this->configuration['name'],
      '#maxlength' => 255,
      '#required' => TRUE,
    ];
    $form['phone'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Phone number'),
      '#description' => $this->t('As it should read, for example 980-314-2900.'),
      '#default_value' => $this->configuration['phone'],
      '#maxlength' => 64,
    ];
    $form['email'] = [
      '#type' => 'email',
      '#title' => $this->t('Email'),
      '#default_value' => $this->configuration['email'],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    $email = trim((string) $form_state->getValue('email'));
    if ($email !== '' && !$this->emailValidator()->isValid($email)) {
      $form_state->setErrorByName('email', $this->t('Enter a valid email address.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    foreach (['name', 'phone', 'email'] as $key) {
      $this->configuration[$key] = trim((string) $form_state->getValue($key));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $phone = (string) $this->configuration['phone'];
    return [
      '#theme' => 'meck_contact_info',
      '#name' => (string) $this->configuration['name'],
      '#phone' => $phone,
      '#phone_href' => meck_footer_blocks_phone_href($phone),
      '#email' => (string) $this->configuration['email'],
    ];
  }

  /**
   * The email validator.
   */
  protected function emailValidator(): EmailValidatorInterface {
    return \Drupal::service('email.validator');
  }

}
