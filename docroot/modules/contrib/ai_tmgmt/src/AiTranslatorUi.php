<?php

namespace Drupal\ai_tmgmt;

use Drupal\Core\Form\FormStateInterface;
use Drupal\tmgmt\TranslatorPluginUiBase;

/**
 * AI translator UI.
 */
class AiTranslatorUi extends TranslatorPluginUiBase {

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildConfigurationForm($form, $form_state);

    // Ignore service loading issues to avoid making it harder to extend and
    // accept changes from TMGMT module.
    /** @var \Drupal\ai\AiProviderPluginManager $provider_manager */
    // @phpstan-ignore-next-line
    $provider_manager = \Drupal::service('ai.provider');
    $chat_models = $provider_manager->getSimpleProviderModelOptions('chat');
    /** @var \Drupal\ai\Utility\TokenizerInterface $tokenizer */
    // @phpstan-ignore-next-line
    $tokenizer = \Drupal::service('ai.tokenizer');

    /** @var \Drupal\tmgmt\TranslatorInterface $translator */
    $translator = $form_state->getFormObject()->getEntity();
    $settings = $translator->getSettings();

    $form['model_selection_type'] = [
      '#type' => 'radios',
      '#title' => $this->t('Translation method'),
      '#required' => TRUE,
      '#options' => [
        'ai_translate' => $this->t('Use AI Translate module prompts'),
        'ai_tmgmt' => $this->t('Use basic prompt'),
      ],
      '#default_value' => $settings['model_selection_type'] ?? 'ai_tmgmt',
      '#description' => $this->t('Choose how translations should be performed:<ul>
        <li><strong>AI Translate module prompts:</strong> Uses the AI Translate module\'s advanced per-language prompts and model configuration. Requires the <a href=":ai_translate">AI Translate</a> module to be installed and enabled.</li>
        <li><strong>Basic prompt:</strong> Uses a simple chat-based translation with the prompt configured below.</li>
      </ul>', [
        ':ai_translate' => 'https://www.drupal.org/project/ai_translate',
      ]),
    ];
    $form['chat_model'] = [
      '#type' => 'select',
      '#title' => $this->t('Chat translator model'),
      '#options' => $chat_models,
      '#default_value' => $settings['chat_model'] ?? '',
      '#description' => $this->t('Choose a chat model that is known to operate well with the languages you typically use.'),
      '#required' => isset($settings['model_selection_type']) && $settings['model_selection_type'] === 'ai_tmgmt',
      '#states' => [
        'visible' => [
          ':input[name="settings[model_selection_type]"]' => ['value' => 'ai_tmgmt'],
        ],
      ],
    ];
    $form['tokenizer_model'] = [
      '#type' => 'select',
      '#title' => $this->t('Tokenizer counting model'),
      '#required' => TRUE,
      '#options' => $tokenizer->getSupportedModels(),
      '#default_value' => $settings['tokenizer_model'] ?? '',
      '#description' => $this->t('Typically you should choose the same model as the translator if available for the most accurate counting. If unavailable, GPT-3.5 is a good generic count for accurate counting. This is to ensure you do not exceed limits of your model.'),
    ];
    $form['advanced'] = [
      '#type' => 'details',
      '#title' => $this->t('Advanced'),
    ];
    $form['html_filter_notice'] = [
      '#type' => 'item',
      '#markup' => '<div class="messages messages--warning">'
      . $this->t(
          'Translated content is stored as returned by the AI model and is not
          processed through Drupal\'s text format filters at translation time.
          With the basic prompt method, the AI module\'s output filtering is
          also skipped. Ensure that any text formats used to <em>display</em>
          translated content have appropriate filters enabled (such as
          <strong>Limit allowed HTML tags</strong>) so that the rendered output
          is sanitized before display.',
      )
      . '</div>',
    ];
    $form['advanced']['prompt'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Prompt'),
      '#default_value' => !empty($settings['advanced']['prompt']) ? $settings['advanced']['prompt'] : "Translate from %source% into %target% language",
      '#description' => $this->t('Prompt of the system role. You can adjust tone of the translated text and/or adjust style of the text. Supported tokens: <strong>%source%</strong> - source language name (translate from), <strong>%target%</strong> - target language name (translate to), <strong>%source_code%</strong> - source language code (e.g., en, de, fr), <strong>%target_code%</strong> - target language code (e.g., en, de, fr)'),
      '#placeholder' => $this->t('Translate from %source% into %target% language'),
      '#required' => TRUE,
      '#states' => [
        'visible' => [
          ':input[name="settings[model_selection_type]"]' => ['value' => 'ai_tmgmt'],
        ],
      ],
    ];
    $form['advanced']['max_tokens'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum chunk length'),
      '#description' => $this->t('Maximum number of tokens per chunk sent for translation; longer texts are split into chunks of this size. Keep it below the output limit of your model. (One token is roughly 4 characters for normal English text)'),
      '#min' => 200,
      '#default_value' => !empty($settings['advanced']['max_tokens']) ? $settings['advanced']['max_tokens'] : 4096,
    ];
    $form['advanced']['rate_limit_delay'] = [
      '#type' => 'number',
      '#title' => $this->t('Rate limit backoff delay'),
      '#description' => $this->t('Seconds to pause queue processing when the AI provider returns a rate limit error (HTTP 429). The queue item is kept and retried after this delay. Increase this value if your provider enforces longer rate limit windows.'),
      '#min' => 1,
      '#default_value' => $settings['advanced']['rate_limit_delay'] ?? 300,
      '#field_suffix' => $this->t('seconds'),
    ];
    $form['advanced']['max_attempts'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum translation attempts'),
      '#description' => $this->t('Maximum number of times a queue item is retried before the job item is marked as aborted. Rate limit errors do not count toward this limit. Set to 1 to disable retries.'),
      '#min' => 1,
      '#default_value' => $settings['advanced']['max_attempts'] ?? 3,
    ];
    $form += parent::addConnectButton();
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateConfigurationForm(array &$form, FormStateInterface $form_state) {
    $model_selection_type = $form_state->getValue('settings')['model_selection_type'];

    // Validate AI Translate module option.
    if (
      $model_selection_type === 'ai_translate'
      // @codingStandardsIgnoreStart
      // @phpstan-ignore-next-line
      && !\Drupal::hasService('ai_translate.text_translator')
      // @codingStandardsIgnoreEnd
    ) {
      $form_state->setErrorByName('settings][model_selection_type', $this->t('The AI Translate module is not enabled. Please install and enable the <a href=":ai_translate">AI Translate</a> module to use this option.', [
        ':ai_translate' => 'https://www.drupal.org/project/ai_translate',
      ]));
    }

    // Validate basic prompt option.
    if (
      $model_selection_type === 'ai_tmgmt'
      && !$form_state->getValue('settings')['chat_model']
    ) {
      $form_state->setErrorByName('settings][chat_model', $this->t('Please choose a chat model for basic translation.'));
    }

    parent::validateConfigurationForm($form, $form_state);
  }

}
