<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\meck_canvas\AutoTranslate;
use Drupal\meck_canvas\Glossary;
use Drupal\meck_canvas\Languages;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Appearance > MeckNC Translation Glossary (0.26.0).
 *
 * The County's preferred translations for AI Translate:
 * - names kept exactly as written in every language;
 * - terms, one row each: the English term and its translation in each
 *   active County language.
 * Saving rebuilds the AI Translate prompt (Glossary::apply()). "Save and
 * translate all pages again" also queues every translatable page.
 */
final class GlossaryForm extends FormBase {

  /**
   * Empty rows offered for new terms.
   */
  private const EMPTY_ROWS = 5;

  public function __construct(
    private readonly Languages $languages,
    private readonly LanguageManagerInterface $languageManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('meck_canvas.languages'),
      $container->get('language_manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'meck_canvas_glossary';
  }

  /**
   * The County languages pages are translated into, by code => name.
   *
   * @return array<string, string>
   */
  private function targets(): array {
    $out = [];
    foreach ($this->languages->targets() as $code) {
      $out[$code] = $this->languageManager->getLanguage($code)?->getName() ?? $code;
    }
    return $out;
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $targets = $this->targets();
    $form['intro'] = [
      '#markup' => '<p>' . $this->t('AI Translate uses this list every time it translates a page. Names in the first box stay exactly as written in every language. Each term below always gets the translation you give for that language. A blank translation lets the AI choose.') . '</p>',
    ];
    $form['keep'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Names kept as written'),
      '#description' => $this->t('One per line, for example Mecklenburg County or CharMeck 311. People’s names are never translated.'),
      '#default_value' => implode("\n", Glossary::keep()),
      '#rows' => 6,
    ];

    $header = ['english' => $this->t('English')];
    foreach ($targets as $code => $name) {
      $header[$code] = $name;
    }
    $form['terms'] = [
      '#type' => 'table',
      '#caption' => $this->t('Terms'),
      '#header' => $header,
      '#empty' => $this->t('No County languages are active (Configuration > Regional and language > County languages).'),
      '#attributes' => ['class' => ['meck-glossary']],
    ];
    $rows = [];
    foreach (Glossary::terms() as $code => $terms) {
      foreach ($terms as $english => $text) {
        $rows[$english][$code] = $text;
      }
    }
    $list = [];
    foreach ($rows as $english => $texts) {
      $list[] = [(string) $english, $texts];
    }
    for ($n = 0; $n < (int) ($form_state->get('extra') ?? self::EMPTY_ROWS); $n++) {
      $list[] = ['', []];
    }
    foreach ($list as $i => [$english, $texts]) {
      $form['terms'][$i]['english'] = [
        '#type' => 'textfield',
        '#title' => $this->t('English term'),
        '#title_display' => 'invisible',
        '#default_value' => $english,
        '#size' => 28,
      ];
      foreach ($targets as $code => $name) {
        $form['terms'][$i][$code] = [
          '#type' => 'textfield',
          '#title' => $this->t('@language translation', ['@language' => $name]),
          '#title_display' => 'invisible',
          '#default_value' => $texts[$code] ?? '',
          '#size' => 28,
          '#attributes' => ['lang' => $code],
        ];
      }
    }
    $form['more'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add more rows'),
      '#submit' => ['::addRows'],
      '#limit_validation_errors' => [],
    ];
    if (\Drupal::moduleHandler()->moduleExists('meck_style_checker')) {
      $form['style'] = [
        '#type' => 'submit',
        '#value' => $this->t('Add names from the County style checker'),
        '#submit' => ['::addStyleNames'],
        '#limit_validation_errors' => [],
      ];
    }
    $form['help'] = [
      '#markup' => '<p>' . $this->t('To remove a term, clear its English box and save. Translations already published change the next time the page is translated: after it is published again, or with "Save and translate all pages again."') . '</p>',
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save glossary'),
      '#button_type' => 'primary',
    ];
    $form['actions']['all'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save and translate all pages again'),
      '#submit' => ['::submitForm', '::queueAll'],
    ];
    return $form;
  }

  /**
   * Adds empty rows.
   */
  public function addRows(array &$form, FormStateInterface $form_state): void {
    $form_state->set('extra', (int) ($form_state->get('extra') ?? self::EMPTY_ROWS) + self::EMPTY_ROWS);
    $form_state->setRebuild();
  }

  /**
   * Adds the County style checker's names that are not in the list yet.
   */
  public function addStyleNames(array &$form, FormStateInterface $form_state): void {
    $config = $this->configFactory()->getEditable(Glossary::CONFIG);
    $saved = $config->isNew() ? Glossary::defaults() : ['keep' => (array) $config->get('keep'), 'terms' => (array) $config->get('terms')];
    $style = Glossary::fromStyleChecker();
    $known = array_map(static fn(array $row): string => mb_strtolower((string) ($row['english'] ?? '')), $saved['terms']);
    $added = 0;
    foreach ($style['terms'] as $english) {
      if (!in_array(mb_strtolower($english), $known, TRUE)) {
        $saved['terms'][] = ['english' => $english, 'translations' => []];
        $added++;
      }
    }
    $keep = array_values(array_unique(array_merge($saved['keep'], $style['keep'])));
    $config->set('keep', $keep)->set('terms', array_values($saved['terms']))->save();
    Glossary::apply();
    $this->messenger()->addStatus($this->formatPlural($added, 'Added 1 name from the County style checker. Fill in its translations.', 'Added @count names from the County style checker. Fill in their translations.'));
    $form_state->setRebuild();
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $keep = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', (string) $form_state->getValue('keep'))), 'strlen')));
    $terms = [];
    $seen = [];
    foreach ((array) $form_state->getValue('terms') as $row) {
      $english = trim((string) ($row['english'] ?? ''));
      if ($english === '' || isset($seen[mb_strtolower($english)])) {
        continue;
      }
      $seen[mb_strtolower($english)] = TRUE;
      $translations = [];
      foreach (array_keys($this->targets()) as $code) {
        $text = trim((string) ($row[$code] ?? ''));
        if ($text !== '') {
          $translations[$code] = $text;
        }
      }
      $terms[] = ['english' => $english, 'translations' => $translations];
    }
    $this->configFactory()->getEditable(Glossary::CONFIG)
      ->set('keep', $keep)
      ->set('terms', $terms)
      ->save();
    $this->messenger()->addStatus(Glossary::apply());
  }

  /**
   * Queues every translatable page for translation again.
   */
  public function queueAll(array &$form, FormStateInterface $form_state): void {
    $auto = \Drupal::service('meck_canvas.auto_translate');
    $queue = \Drupal::queue(AutoTranslate::QUEUE);
    $pages = $auto->translatablePages();
    foreach ($pages as $nid) {
      $queue->createItem(['nid' => $nid]);
    }
    $this->messenger()->addStatus($this->formatPlural(count($pages), '1 page is queued to be translated again. It is translated over the next few minutes.', '@count pages are queued to be translated again. They are translated over the next few minutes and hours.'));
  }

}
