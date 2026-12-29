<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;
use Drupal\meck_canvas\PageTemplates;
use Drupal\meck_canvas\TemplateBuilder;
use Drupal\meck_component_base\FormattedText;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * New page from a template (0.34.0, Mike, Dec. 20, 2026).
 *
 * The editor names the page and picks a County layout; the page is saved as
 * an unpublished draft with the layout's sections and opens in Canvas.
 */
final class NewPageForm extends FormBase {

  private const SUMMARY = 'field_summary';

  public function __construct(private readonly PageTemplates $templates) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('meck_canvas.page_templates'));
  }

  public function getFormId(): string {
    return 'meck_canvas_new_page';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attached']['library'][] = 'meck_canvas/new_page';
    $form['#attributes']['class'][] = 'meck-new-page';
    $available = $this->templates->available($this->currentUser());
    // 0.35.1: from a content type in the Create menu, only its layouts.
    $bundle = (string) $this->getRequest()->query->get('type', '');
    $type = $bundle !== '' ? \Drupal::entityTypeManager()->getStorage('node_type')->load($bundle) : NULL;
    if ($type) {
      $available = $this->templates->forBundle($this->currentUser(), $bundle);
      $form['#title'] = $this->t('New @type', ['@type' => $type->label()]);
      $form['type'] = ['#type' => 'value', '#value' => $bundle];
    }
    if ($available === []) {
      $form['none'] = ['#markup' => '<p>' . $this->t('No page templates are ready on this site for your account. Ask a web administrator, or use <a href=":url">Add content</a>.', [':url' => Url::fromRoute('node.add_page')->toString()]) . '</p>'];
      return $form;
    }
    $form['intro'] = ['#markup' => '<p>' . $this->t('Pick a layout and name the page. It opens in Canvas with the sections in place and sample text to replace. It is saved as an unpublished draft, so visitors see nothing until you publish.') . '</p>'];
    $form['title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Page title'),
      '#required' => TRUE,
      '#maxlength' => 255,
      '#description' => $this->t('You can change it later. Use plain words a resident would search for.'),
    ];
    // Required on every County page. Asked here, or the page would be refused
    // much later, when someone publishes it.
    $summaries = [];
    foreach ($available as $id => $definition) {
      if ($this->summary($definition['bundle'])?->isRequired()) {
        $summaries[] = $id;
      }
    }
    if ($summaries !== []) {
      $form['summary'] = [
        '#type' => 'textarea',
        '#title' => $this->t('Summary'),
        '#rows' => 3,
        '#maxlength' => 300,
        '#description' => $this->t('One or two sentences on what residents can do or learn on this page. It shows in search results and lists. You can change it later.'),
        '#required' => count($summaries) === count($available),
      ];
      if (count($summaries) !== count($available)) {
        $form['summary']['#states'] = ['visible' => array_merge(...array_map(static fn(int $i, string $id): array => $i ? ['or', [':input[name="template"]' => ['value' => $id]]] : [[':input[name="template"]' => ['value' => $id]]], array_keys($summaries), $summaries))];
      }
    }
    $options = [];
    foreach ($available as $id => $definition) {
      $options[$id] = $definition['label'];
    }
    $form['template'] = [
      '#type' => 'radios',
      '#title' => $this->t('Layout'),
      '#options' => $options,
      '#default_value' => array_key_first($options),
      '#required' => TRUE,
      '#attributes' => ['class' => ['meck-new-page__choices']],
    ];
    foreach ($available as $id => $definition) {
      $parts = array_map(static fn(string $part): string => '<li>' . Html::escape($part) . '</li>', $this->templates->partLabels($id));
      $form['template'][$id] = [
        '#description' => Markup::create('<span class="meck-new-page__text">' . Html::escape($definition['description']) . '</span>'
          . '<span class="visually-hidden">' . Html::escape((string) $this->t('Sections, top to bottom:')) . '</span>'
          . '<ol class="meck-new-page__parts">' . implode('', $parts) . '</ol>'),
      ];
    }
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Create and open in Canvas'),
      '#attributes' => ['class' => ['meck-button', 'meck-button--solid', 'meck-button--blue']],
    ];
    if ($type) {
      $form['actions']['classic'] = [
        '#type' => 'link',
        '#title' => $this->t('Use the full @type form instead', ['@type' => $type->label()]),
        '#url' => Url::fromRoute('node.add', ['node_type' => $bundle], ['query' => ['classic' => 1]]),
        '#attributes' => ['class' => ['meck-new-page__news']],
      ];
    }
    elseif (\Drupal::entityTypeManager()->getAccessControlHandler('node')->createAccess('meck_news', $this->currentUser())) {
      $form['actions']['news'] = [
        '#type' => 'link',
        '#title' => $this->t('Writing a news story? Use the news form'),
        '#url' => Url::fromRoute('node.add', ['node_type' => 'meck_news']),
        '#attributes' => ['class' => ['meck-new-page__news']],
      ];
    }
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $id = (string) $form_state->getValue('template');
    if (!isset($this->templates->available($this->currentUser())[$id])) {
      $form_state->setErrorByName('template', $this->t('Pick one of the layouts.'));
      return;
    }
    $bundle = $this->templates->definitions()[$id]['bundle'];
    if ($this->summary($bundle)?->isRequired() && trim((string) $form_state->getValue('summary')) === '' && empty($form['summary']['#required'])) {
      $form_state->setErrorByName('summary', $this->t('Summary is required.'));
    }
  }

  /**
   * The Summary field of a content type, or NULL.
   */
  private function summary(string $bundle): ?FieldDefinitionInterface {
    return \Drupal::service('entity_field.manager')->getFieldDefinitions('node', $bundle)[self::SUMMARY] ?? NULL;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $id = (string) $form_state->getValue('template');
    $definition = $this->templates->definitions()[$id];
    try {
      $tree = $this->templates->tree($id);
    }
    catch (\RuntimeException $e) {
      $this->logger('meck_canvas')->error($e->getMessage());
      $this->messenger()->addError($this->t('That layout could not be built. Try another one, or ask a web administrator.'));
      $form_state->setRebuild();
      return;
    }
    $node = \Drupal::entityTypeManager()->getStorage('node')->create([
      'type' => $definition['bundle'],
      'title' => trim((string) $form_state->getValue('title')),
      'uid' => $this->currentUser()->id(),
      'status' => 0,
    ]);
    if ($tree !== [] && $node->hasField(TemplateBuilder::FIELD)) {
      $node->set(TemplateBuilder::FIELD, $tree);
    }
    $summary = trim((string) $form_state->getValue('summary'));
    if ($summary !== '' && $node->hasField(self::SUMMARY)) {
      $html = str_starts_with($node->getFieldDefinition(self::SUMMARY)->getType(), 'text');
      $node->set(self::SUMMARY, $html ? ['value' => '<p>' . Html::escape($summary) . '</p>', 'format' => FormattedText::preferredFormat('full_html') ?? FormattedText::firstAllowed()] : $summary);
    }
    if ($node->hasField('moderation_state')) {
      $node->set('moderation_state', 'draft');
    }
    $node->setRevisionLogMessage('Started from the "' . $definition['label'] . '" template.');
    $node->save();
    $this->messenger()->addStatus($this->t('Draft saved. Replace the sample text, then publish when it is ready.'));
    $form_state->setRedirect('canvas.boot.entity', ['entity_type' => 'node', 'entity' => $node->id()]);
  }

}
