<?php

declare(strict_types=1);

namespace Drupal\meck_global_alerts\Form;

use Drupal\meck_global_alerts\AlertTranslations;
use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\meck_global_alerts\AlertData;
use Drupal\meck_global_alerts\Entity\GlobalAlert;

/**
 * Add or edit a global alert.
 */
class AlertForm extends ContentEntityForm {

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    $alert = $this->entity;
    assert($alert instanceof GlobalAlert);
    if (isset($form['text']['widget'][0])) {
      // Bold, italic and links only.
      $form['text']['widget'][0]['#allowed_formats'] = ['meck_alert'];
      $form['text']['widget'][0]['#format'] = 'meck_alert';
    }
    [$style, $name] = AlertData::splitIcon($alert->icon());
    if (\Drupal::service('element_info')->getInfo('meck_fa_icon_picker')) {
      $form['icon_picker'] = [
        '#type' => 'meck_fa_icon_picker',
        '#title' => $this->t('Icon'),
        '#default_value' => ['icon' => $name, 'style' => $style],
        '#empty_option' => FALSE,
        '#description' => $this->t('Shown in the white square at the left. Each color starts with its usual icon.'),
        '#weight' => -4,
        '#tree' => TRUE,
      ];
    }
    $form['#entity_builders'][] = [static::class, 'buildIcon'];
    $form['#entity_builders'][] = [static::class, 'clearEmptyTimes'];
    // 1.2.0: Spanish and Vietnamese.
    $alert = $this->entity;
    $languages = AlertTranslations::languages();
    if ($languages && !$alert->isNew()) {
      $stored = AlertTranslations::all($alert);
      $hash = AlertTranslations::hash($alert);
      $form['translations'] = [
        '#type' => 'details',
        '#title' => $this->t('Translations'),
        '#open' => $alert->tone() === 'red',
        '#tree' => TRUE,
        '#weight' => 90,
        'help' => ['#markup' => '<p>' . $this->t('AI translates the alert right after each save. Blue and yellow alerts show the translation at once. Red alerts show in English until a person checks the translation and ticks "Approved". Your edits are kept until the English changes.') . '</p>'],
      ];
      // 1.2.1 (QA, Dec. 20, 2026): why a translation is missing, and a way
      // to ask again without changing the alert.
      $problem = AlertTranslations::problem($alert);
      if ($problem) {
        $form['translations']['problem'] = [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#attributes' => ['class' => ['messages', 'messages--warning'], 'role' => 'status'],
          '#value' => $this->t('The last translation try (@time) did not work: @message', [
            '@time' => class_exists('\\Drupal\\meck_component_base\\ApDate') ? \Drupal\meck_component_base\ApDate::dateTime((int) $problem['time']) : \Drupal::service('date.formatter')->format((int) $problem['time']),
            '@message' => $problem['message'],
          ]),
          '#weight' => -10,
        ];
      }
      $form['translations']['translate_now'] = [
        '#type' => 'submit',
        '#value' => $this->t('Translate now'),
        '#submit' => ['::translateNow'],
        '#limit_validation_errors' => [],
        '#weight' => 100,
        '#attributes' => ['class' => ['meck-button', 'meck-button--solid', 'meck-button--primary']],
      ];
      foreach ($languages as $code) {
        $row = $stored[$code] ?? [];
        $name = \Drupal::languageManager()->getLanguage($code)?->getName() ?? $code;
        $current = ($row['hash'] ?? '') === $hash;
        $form['translations'][$code] = [
          '#type' => 'fieldset',
          '#title' => $name . ($row ? ($current ? (!empty($row['approved']) ? ' · ' . $this->t('showing') : ' · ' . $this->t('waiting for approval')) : ' · ' . $this->t('out of date: translated again after saving')) : ' · ' . $this->t('translated after saving')),
          'heading' => ['#type' => 'textfield', '#title' => $this->t('Heading'), '#default_value' => $row['heading'] ?? '', '#maxlength' => 120, '#attributes' => ['lang' => $code]],
          'text' => ['#type' => 'textarea', '#title' => $this->t('Text (simple HTML)'), '#default_value' => $row['text'] ?? '', '#rows' => 3, '#attributes' => ['lang' => $code]],
          'button' => ['#type' => 'textfield', '#title' => $this->t('Button label'), '#default_value' => $row['button'] ?? '', '#maxlength' => 60, '#attributes' => ['lang' => $code]],
          'approved' => ['#type' => 'checkbox', '#title' => $this->t('Approved'), '#default_value' => !empty($row['approved']) && $current],
        ];
      }
    }
    return $form;
  }

  /**
   * Entity builder: the picked icon, saved as "style:name".
   */
  public static function buildIcon(string $entity_type, EntityInterface $alert, array &$form, FormStateInterface $form_state): void {
    $picked = $form_state->getValue('icon_picker');
    if (is_array($picked) && ($picked['icon'] ?? '') !== '') {
      $alert->set('icon', AlertData::joinIcon((string) $picked['icon'], (string) ($picked['style'] ?? 'solid')));
    }
  }

  /**
   * Entity builder: a blank Start or End stays blank (1.2.1).
   *
   * Core's date and time widget for timestamps saves the current time when
   * left blank (it is made for "Authored on"), so a blank Start and End
   * both became "now" and failed "End must be after Start", and a blank End
   * ended the alert at once. Blank means: show from now, with no end.
   */
  public static function clearEmptyTimes(string $entity_type, EntityInterface $alert, array &$form, FormStateInterface $form_state): void {
    $input = $form_state->getUserInput();
    foreach (['start', 'end'] as $name) {
      if (!isset($input[$name][0]['value'])) {
        continue;
      }
      $raw = $input[$name][0]['value'];
      $date = is_array($raw) ? trim((string) ($raw['date'] ?? '')) : trim((string) $raw);
      $time = is_array($raw) ? trim((string) ($raw['time'] ?? '')) : '';
      if ($date === '' && $time === '') {
        $alert->set($name, NULL);
      }
    }
  }

  /**
   * Translates the alert now (1.2.1), without saving the form.
   */
  public function translateNow(array &$form, FormStateInterface $form_state): void {
    $alert = $this->entity;
    if (!$alert instanceof GlobalAlert || $alert->isNew()) {
      return;
    }
    $fresh = \Drupal::entityTypeManager()->getStorage('meck_global_alert')->load($alert->id());
    if (!$fresh instanceof GlobalAlert) {
      return;
    }
    $done = AlertTranslations::translate($fresh, TRUE);
    if ($done) {
      \Drupal\Core\Cache\Cache::invalidateTags([AlertData::CACHE_TAG]);
      $this->messenger()->addStatus($fresh->tone() === 'red'
        ? $this->formatPlural($done, 'Translated into 1 language. Red alerts stay in English until you check the translation, tick "Approved" and save.', 'Translated into @count languages. Red alerts stay in English until you check each translation, tick "Approved" and save.')
        : $this->formatPlural($done, 'Translated into 1 language. It shows on the translated pages now.', 'Translated into @count languages. They show on the translated pages now.'));
    }
    else {
      $problem = AlertTranslations::problem($fresh);
      $this->messenger()->addError($problem
        ? $this->t('Not translated: @message', ['@message' => $problem['message']])
        : $this->t('Not translated: the alert has no heading or text to translate.'));
    }
    $form_state->setRebuild(FALSE);
    $form_state->setRedirectUrl($fresh->toUrl('edit-form'));
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): mixed {
    $entity = parent::validateForm($form, $form_state);
    $start = (int) ($entity->get('start')->value ?? 0);
    $end = (int) ($entity->get('end')->value ?? 0);
    if ($start && $end && $end <= $start) {
      $form_state->setErrorByName('end', $this->t('End must be after Start.'));
    }
    return $entity;
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $result = parent::save($form, $form_state);
    $alert = $this->entity;
    assert($alert instanceof GlobalAlert);
    // 1.2.0: a person's edits, then AI for whatever changed (after the
    // response, so saving stays quick).
    $hash = AlertTranslations::hash($alert);
    $stored = AlertTranslations::all($alert);
    foreach ((array) $form_state->getValue('translations') as $code => $row) {
      if (!is_array($row) || !in_array($code, AlertTranslations::languages(), TRUE)) {
        continue;
      }
      $old = $stored[$code] ?? [];
      $edited = trim((string) ($row['heading'] ?? '')) !== trim((string) ($old['heading'] ?? ''))
        || trim((string) ($row['text'] ?? '')) !== trim((string) ($old['text'] ?? ''))
        || trim((string) ($row['button'] ?? '')) !== trim((string) ($old['button'] ?? ''));
      $stillCurrent = ($old['hash'] ?? '') === $hash;
      if (($edited || ($stillCurrent && !empty($row['approved']) !== !empty($old['approved']))) && trim((string) ($row['heading'] ?? '') . ($row['text'] ?? '')) !== '') {
        AlertTranslations::save($alert, $code, [
          'heading' => mb_substr(trim(strip_tags((string) $row['heading'])), 0, 120),
          'text' => \Drupal\Component\Utility\Xss::filter((string) $row['text'], ['a', 'strong', 'em', 'br', 'p']),
          'button' => mb_substr(trim(strip_tags((string) $row['button'])), 0, 60),
          'approved' => !empty($row['approved']) || ($alert->tone() !== 'red' && $edited),
          'ai' => FALSE,
          'time' => \Drupal::time()->getRequestTime(),
        ]);
      }
    }
    // 1.2.2 (tested on the IDE, Dec. 20, 2026): translate while saving, not
    // after the response. The after-response run never happened on Acquia
    // (no translation, no error), while the same call from "Translate now"
    // takes a few seconds. The result, or the reason, shows at once.
    $fresh = \Drupal::entityTypeManager()->getStorage('meck_global_alert')->loadUnchanged($alert->id());
    if ($fresh instanceof GlobalAlert) {
      @set_time_limit(120);
      $translated = AlertTranslations::translate($fresh);
      if ($translated) {
        \Drupal\Core\Cache\Cache::invalidateTags([AlertData::CACHE_TAG]);
        $this->messenger()->addStatus($fresh->tone() === 'red'
          ? $this->formatPlural($translated, 'Translated into 1 language. Red alerts stay in English until a person checks the translation, ticks "Approved" and saves.', 'Translated into @count languages. Red alerts stay in English until a person checks each translation, ticks "Approved" and saves.')
          : $this->formatPlural($translated, 'Translated into 1 language.', 'Translated into @count languages.'));
      }
      elseif ($problem = AlertTranslations::problem($fresh)) {
        $this->messenger()->addWarning($this->t('Not translated: @message Use "Translate now" under Translations to try again.', ['@message' => $problem['message']]));
      }
    }
    $approved = array_keys(array_filter((array) $form_state->getValue('translations'), static fn($row) => is_array($row) && !empty($row['approved'])));
    if ($alert->tone() === 'red' && $approved) {
      $this->messenger()->addStatus($this->t('Approved translations (@codes) show on the translated pages within about a minute.', ['@codes' => implode(', ', $approved)]));
    }
    $showing = $alert->isShowing(\Drupal::time()->getCurrentTime());
    $this->messenger()->addStatus($showing
      ? (\Drupal::service('meck_global_alerts.data')->isSource()
        ? $this->t('Saved. %name is showing on every county site within about a minute.', ['%name' => $alert->label()])
        : $this->t('Saved. %name is showing on this site only.', ['%name' => $alert->label()]))
      : $this->t('Saved. %name is not showing (switched off or outside its times).', ['%name' => $alert->label()]));
    $form_state->setRedirectUrl($alert->toUrl('collection'));
    return $result;
  }

}
