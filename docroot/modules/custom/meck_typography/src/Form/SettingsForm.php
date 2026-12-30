<?php

declare(strict_types=1);

namespace Drupal\meck_typography\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Per-site typography token overrides.
 */
class SettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['meck_typography.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'meck_typography_settings';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('meck_typography.settings');
    $form['attach_tokens'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Attach typography tokens on every page'),
      '#default_value' => $config->get('attach_tokens') ?? TRUE,
      '#description' => $this->t('The stylesheet is CSS variables only (--meck-font-*, --meck-size-*, --meck-type-*). It does not restyle headings or body text, so turning this on does not change how the site looks. Turn it off if you want the tokens only on typography admin pages.'),
    ];
    $form['load_fonts'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Load fonts on the public site'),
      '#default_value' => $config->get('load_fonts') ?? TRUE,
      '#description' => $this->t('Loads the fonts that the type styles use on public pages (not admin pages). Roboto, Lato, Merriweather and Roboto Mono come from this site. Google Fonts is asked only for another font or weight. Loading fonts alone does not change how the site looks until the theme uses the type styles.'),
    ];
    $overrides = $config->get('semantic_overrides') ?? [];
    $lines = [];
    foreach ($overrides as $token => $value) {
      $lines[] = $token . ': ' . $value;
    }
    $form['semantic_overrides_text'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Per-site semantic overrides'),
      '#default_value' => implode("\n", $lines),
      '#description' => $this->t('One override per line, as token: value. For example <code>--meck-type-h1-size: 2.5rem</code>. These sit in layer 3, on top of the semantic map.'),
      '#rows' => 8,
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    parent::validateForm($form, $form_state);
    $raw = (string) $form_state->getValue('semantic_overrides_text');
    $parsed = $this->parseOverrides($raw);
    if (is_string($parsed)) {
      $form_state->setErrorByName('semantic_overrides_text', $parsed);
    }
    else {
      $form_state->setValue('semantic_overrides', $parsed);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $this->config('meck_typography.settings')
      ->set('attach_tokens', (bool) $form_state->getValue('attach_tokens'))
      ->set('load_fonts', (bool) $form_state->getValue('load_fonts'))
      ->set('semantic_overrides', $form_state->getValue('semantic_overrides') ?? [])
      ->save();
    \Drupal::service('meck_typography.typography')->invalidate();
    parent::submitForm($form, $form_state);
  }

  /**
   * Parses "token: value" lines into an array, or returns an error string.
   *
   * @return array|string
   */
  protected function parseOverrides(string $raw) {
    $out = [];
    foreach (preg_split("/\r\n|\n|\r/", $raw) ?: [] as $i => $line) {
      $line = trim($line);
      if ($line === '' || str_starts_with($line, '#')) {
        continue;
      }
      if (!preg_match('/^(--[a-z0-9-]+)\s*:\s*(.+?);?$/i', $line, $m)) {
        return (string) $this->t('Line @n is not a token: value pair (expected --meck-type-…: value).', ['@n' => $i + 1]);
      }
      $out[$m[1]] = trim($m[2]);
    }
    return $out;
  }

}
