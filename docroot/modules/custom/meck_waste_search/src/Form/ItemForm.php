<?php

declare(strict_types=1);

namespace Drupal\meck_waste_search\Form;

use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\meck_waste_search\Plugin\Block\WasteSearchBlock;
use Drupal\meck_waste_search\WasteList;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Adds or changes one item of the waste search.
 */
final class ItemForm extends FormBase {

  public function __construct(private readonly WasteList $list) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('meck_waste_search.list'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'meck_waste_search_item';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?string $item = NULL): array {
    $saved = $item === NULL ? [] : ($this->list->items()[$item] ?? throw new NotFoundHttpException());
    $form_state->set('item', $item);
    $form['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Item'),
      '#description' => $this->t('For example, “Car batteries” or “Paint (latex).”'),
      '#default_value' => $saved['name'] ?? '',
      '#maxlength' => 120,
      '#required' => TRUE,
    ];
    $form['ways'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('What to do with it'),
      '#options' => array_map(static fn(array $way) => $way['label'], WasteSearchBlock::ways()),
      '#default_value' => $saved['ways'] ?? [],
    ];
    foreach (WasteSearchBlock::ways() as $key => $way) {
      $form['ways'][$key]['#description'] = strip_tags((string) $way['text']);
    }
    $form['words'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Other words people type'),
      '#description' => $this->t('Put a comma between them, for example: fridge, freezer, AC. Visitors do not see these words. You do not need plurals or small typing mistakes: the search handles those.'),
      '#default_value' => implode(', ', $saved['words'] ?? []),
      '#rows' => 2,
    ];
    $form['note'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Note'),
      '#description' => $this->t('Limits, safety tips or examples. Shown under the answer.'),
      '#default_value' => $saved['note'] ?? '',
      '#rows' => 2,
      '#maxlength' => 400,
    ];
    $form['link'] = [
      '#type' => 'details',
      '#title' => $this->t('Link after the note (optional)'),
      '#open' => !empty($saved['link']),
    ];
    $form['link']['link_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Link text'),
      '#default_value' => $saved['link']['text'] ?? '',
      '#maxlength' => 120,
    ];
    $form['link']['link_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Link address'),
      '#description' => $this->t('Starts with https:// or with / for a page on this site.'),
      '#default_value' => $saved['link']['url'] ?? '',
      '#maxlength' => 500,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['save'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save'),
      '#button_type' => 'primary',
    ];
    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Cancel'),
      '#url' => Url::fromRoute('meck_waste_search.items'),
      '#attributes' => ['class' => ['button']],
    ];
    if ($item !== NULL) {
      $form['actions']['delete'] = [
        '#type' => 'link',
        '#title' => $this->t('Delete'),
        '#url' => Url::fromRoute('meck_waste_search.delete', ['item' => $item]),
        '#attributes' => ['class' => ['button', 'button--danger']],
      ];
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $name = trim((string) $form_state->getValue('name'));
    if ($name !== '' && $this->list->named($name, $form_state->get('item'))) {
      $form_state->setErrorByName('name', $this->t('“@name” is already on the list. Change that item instead.', ['@name' => $name]));
    }
    if (!array_filter((array) $form_state->getValue('ways')) && trim((string) $form_state->getValue('note')) === '') {
      $form_state->setErrorByName('ways', $this->t('Choose what to do with the item, or write a note.'));
    }
    foreach (['name', 'note', 'words', 'link_text'] as $field) {
      if (preg_match('/<[a-z\/!]/i', (string) $form_state->getValue($field))) {
        $form_state->setErrorByName($field, $this->t('Use plain text, with no HTML.'));
      }
    }
    $text = trim((string) $form_state->getValue('link_text'));
    $url = trim((string) $form_state->getValue('link_url'));
    if ($url !== '' && !(preg_match('#^https?://#', $url) ? UrlHelper::isValid($url, TRUE) : preg_match('#^/(?!/)\S*$#', $url))) {
      $form_state->setErrorByName('link_url', $this->t('Start the address with https:// or with / for a page on this site.'));
    }
    if (($text === '') !== ($url === '')) {
      $form_state->setErrorByName($text === '' ? 'link_text' : 'link_url', $this->t('A link needs both its text and its address.'));
    }
    if ($url !== '' && trim((string) $form_state->getValue('note')) === '') {
      $form_state->setErrorByName('note', $this->t('Write a note for the link to follow.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $words = [];
    foreach (preg_split('/[,;\n]+/', (string) $form_state->getValue('words')) as $word) {
      $word = trim((string) preg_replace('/\s+/', ' ', $word));
      if ($word !== '') {
        $words[mb_strtolower($word)] ??= $word;
      }
    }
    $name = trim((string) $form_state->getValue('name'));
    $this->list->save([
      'name' => $name,
      'ways' => array_keys(array_filter((array) $form_state->getValue('ways'))),
      'words' => array_values($words),
      'note' => (string) $form_state->getValue('note'),
      'link' => ['text' => trim((string) $form_state->getValue('link_text')), 'url' => trim((string) $form_state->getValue('link_url'))],
    ], $form_state->get('item'));
    $this->messenger()->addStatus($this->t('“@name” is saved and shows in the search now.', ['@name' => $name]));
    $form_state->setRedirect('meck_waste_search.items');
  }

}
