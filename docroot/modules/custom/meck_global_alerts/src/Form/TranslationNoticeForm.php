<?php

declare(strict_types=1);

namespace Drupal\meck_global_alerts\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\meck_global_alerts\AlertData;
use Drupal\meck_global_alerts\AlertTranslations;
use Drupal\meck_global_alerts\TranslationNotice;

/**
 * Content > Global alerts > Translation notice (1.4.0).
 *
 * On/off, wording, contact address and translations of the notice at the
 * top of translated pages. Read only on a site that uses www's settings.
 */
final class TranslationNoticeForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'meck_global_alerts_translation_notice';
  }

  /**
   * The field labels, by TranslationNotice::DEFAULTS key.
   */
  private function labels(): array {
    return [
      'text' => $this->t('Notice (bold)'),
      'question' => $this->t('Text after it'),
      'contact' => $this->t('Contact link text'),
      'english' => $this->t('English link text'),
    ];
  }

  /**
   * The wording shown for a language now ('' when not translated yet).
   */
  private function shown(array $settings, string $code): array {
    $out = [];
    $row = $settings['translations'][$code] ?? [];
    $current = ($row['hash'] ?? '') === TranslationNotice::hash($settings);
    $storage = \Drupal::hasService('locale.storage') ? \Drupal::service('locale.storage') : NULL;
    foreach (TranslationNotice::DEFAULTS as $key => $default) {
      $out[$key] = $current ? ($row[$key] ?? '') : '';
      if ($out[$key] === '' && $settings[$key] === $default) {
        $out[$key] = (string) ($storage?->findTranslation(['source' => $default, 'context' => '', 'language' => $code])?->translation ?? '');
      }
    }
    return $out;
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $www = \Drupal::service('meck_global_alerts.data')->isSource();
    $locked = TranslationNotice::copied() !== NULL;
    $settings = TranslationNotice::settings();
    if ($locked) {
      $form['managed'] = [
        '#theme' => 'status_messages',
        '#message_list' => ['warning' => [$this->t('This notice is managed on the County site (www) and is read only here.')]],
        '#status_headings' => ['warning' => $this->t('Read only')],
      ];
    }
    $form['intro'] = [
      '#markup' => '<p>' . $this->t('A light blue row at the top of every page shown in a language other than English, under any alerts. It never shows on English pages.') . ' '
        . ($www ? $this->t('These settings apply to every county site.') : ($locked ? '' : $this->t('These settings apply to this site until the County site (www) publishes its own.'))) . '</p>',
    ];
    $form['status'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show the notice on translated pages'),
      '#default_value' => $settings['status'],
      '#disabled' => $locked,
    ];
    foreach ($this->labels() as $key => $label) {
      $form[$key] = [
        '#type' => 'textfield',
        '#title' => $label,
        '#default_value' => $settings[$key],
        '#maxlength' => 200,
        '#required' => TRUE,
        '#disabled' => $locked,
      ];
    }
    $form['contact_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Contact address'),
      '#description' => $this->t('A web address (https://…) or a path on this site (/…). Leave blank to use the page feedback form’s address: @url', ['@url' => TranslationNotice::contact(['contact_url' => ''])]),
      '#default_value' => $settings['contact_url'],
      '#maxlength' => 500,
      '#disabled' => $locked,
    ];
    $form['translations'] = [
      '#type' => 'details',
      '#title' => $this->t('Translations'),
      '#tree' => TRUE,
      'help' => [
        '#markup' => '<p>' . $this->t('When you change the English, AI translates it on save. Correct any translation here; your words stay until the English changes. Clear a box to have AI translate it again.') . '</p>',
      ],
    ];
    foreach (AlertTranslations::languages() as $code) {
      $shown = $this->shown($settings, $code);
      $name = \Drupal::languageManager()->getLanguage($code)?->getName() ?? $code;
      $form['translations'][$code] = [
        '#type' => 'details',
        '#title' => $name . ' · ' . (in_array('', $shown, TRUE) ? $this->t('not translated yet') : $this->t('translated')),
      ];
      foreach ($this->labels() as $key => $label) {
        $form['translations'][$code][$key] = [
          '#type' => 'textfield',
          '#title' => $label,
          '#default_value' => $shown[$key],
          '#maxlength' => 200,
          '#attributes' => ['lang' => $code, 'dir' => 'auto'],
          '#disabled' => $locked,
        ];
      }
    }
    $form['actions'] = ['#type' => 'actions'];
    if (!$locked) {
      $form['actions']['submit'] = [
        '#type' => 'submit',
        '#value' => $this->t('Save'),
        '#button_type' => 'primary',
      ];
    }
    $form['actions']['back'] = [
      '#type' => 'link',
      '#title' => $this->t('Back to Global alerts'),
      '#url' => Url::fromRoute('entity.meck_global_alert.collection'),
      '#attributes' => ['class' => ['button']],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $url = trim((string) $form_state->getValue('contact_url'));
    if ($url !== '' && !TranslationNotice::isAddress($url)) {
      $form_state->setErrorByName('contact_url', $this->t('Enter a web address that starts with https:// or a path that starts with /.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    if (TranslationNotice::copied() !== NULL) {
      $this->messenger()->addError($this->t('This notice is managed on the County site and cannot be changed here.'));
      return;
    }
    $old = TranslationNotice::own();
    $new = ['status' => (bool) $form_state->getValue('status'), 'contact_url' => trim((string) $form_state->getValue('contact_url'))];
    foreach (array_keys(TranslationNotice::DEFAULTS) as $key) {
      $new[$key] = (string) $form_state->getValue($key);
    }
    $new = TranslationNotice::clean($new);
    $hash = TranslationNotice::hash($new);
    $same = $hash === TranslationNotice::hash($old);
    foreach (AlertTranslations::languages() as $code) {
      $before = $this->shown($old, $code);
      $given = TranslationNotice::clean(['translations' => [$code => (array) $form_state->getValue(['translations', $code])]])['translations'][$code];
      $row = $old['translations'][$code] ?? NULL;
      $edited = FALSE;
      foreach (array_keys(TranslationNotice::DEFAULTS) as $key) {
        $changed = $given[$key] !== $before[$key];
        $edited = $edited || $changed;
        // Changed English: old words no longer apply, unless typed just now
        // or that one text is still the same.
        if (!$same && !$changed && $new[$key] !== $old[$key]) {
          $given[$key] = '';
        }
      }
      if ($edited || !$same) {
        $row = ['hash' => $hash] + $given;
      }
      if ($row !== NULL && array_filter(array_intersect_key($row, TranslationNotice::DEFAULTS), 'strlen')) {
        $new['translations'][$code] = $row;
      }
    }
    \Drupal::configFactory()->getEditable(TranslationNotice::CONFIG)->setData($new)->save();
    \Drupal\Core\Cache\Cache::invalidateTags([AlertData::CACHE_TAG]);
    @set_time_limit(180);
    $problem = TranslationNotice::translate();
    if ($problem !== '') {
      $this->messenger()->addWarning($this->t('Saved, but not every language was translated, so those pages show that wording in English: @m Save again to retry.', ['@m' => $problem]));
    }
    elseif (!$new['status']) {
      $this->messenger()->addStatus($this->t('Saved. The translation notice is off.'));
    }
    else {
      $this->messenger()->addStatus($this->t('Saved. The notice shows on translated pages.'));
    }
  }

}
