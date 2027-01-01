<?php

declare(strict_types=1);

namespace Drupal\meck_waste_search\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\meck_component_base\ApDate;
use Drupal\meck_waste_search\Plugin\Block\WasteSearchBlock;
use Drupal\meck_waste_search\WasteList;
use Drupal\user\Entity\User;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The items of the waste search, with a filter and Undo.
 */
final class ItemsForm extends FormBase {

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
    return 'meck_waste_search_items';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $items = $this->list->items();
    $form['#attached']['library'][] = 'meck_waste_search/admin';
    $form['#cache']['max-age'] = 0;
    $form['intro'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('These are the items in the CheckMeck Waste Search. Choose one to change what to do with it or the other words people type for it. Changes show on the site right away.'),
    ];
    $change = $this->list->lastChange();
    if ($change) {
      $form['last'] = ['#type' => 'container', '#attributes' => ['class' => ['meck-waste-admin__last']]];
      $form['last']['text'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Last change: @what by @who, @when.', [
          '@what' => $this->what($change),
          '@who' => User::load($change['uid'])?->getDisplayName() ?? $this->t('a former user'),
          '@when' => ApDate::dateTime($change['time']),
        ]),
      ];
      if ($this->list->canUndo()) {
        $form['last']['undo'] = [
          '#type' => 'submit',
          '#value' => $this->t('Undo the last change'),
        ];
      }
    }
    $form['find'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Find an item'),
      '#description' => $this->t('Looks at names and other words.'),
      '#attributes' => ['class' => ['meck-waste-admin__find'], 'autocomplete' => 'off'],
      '#size' => 40,
    ];
    $form['count'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->formatPlural(count($items), '1 item', '@count items'),
      '#attributes' => ['class' => ['meck-waste-admin__count'], 'role' => 'status'],
    ];
    $labels = WasteSearchBlock::ways();
    $rows = [];
    foreach ($items as $id => $item) {
      $rows[] = [
        ['data' => Link::fromTextAndUrl($item['name'], Url::fromRoute('meck_waste_search.edit', ['item' => $id]))->toRenderable(), 'class' => ['priority-high']],
        implode(', ', array_map(static fn(string $way): string => (string) ($labels[$way]['label'] ?? $way), $item['ways'])) ?: $this->t('See the note'),
        implode(', ', $item['words']),
      ];
    }
    $form['items'] = [
      '#type' => 'table',
      '#header' => [$this->t('Item'), $this->t('What to do'), $this->t('Other words people type')],
      '#rows' => $rows,
      '#attributes' => ['class' => ['meck-waste-admin__items']],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // The one button on this page is Undo.
    $change = $this->list->undo();
    if ($change) {
      $this->messenger()->addStatus($this->t('Undone: @what.', ['@what' => $this->what($change)]));
    }
  }

  /**
   * A change in words.
   */
  private function what(array $change): TranslatableMarkup {
    return match ($change['what']) {
      'added' => $this->t('“@name” added', ['@name' => $change['name']]),
      'deleted' => $this->t('“@name” deleted', ['@name' => $change['name']]),
      default => $this->t('“@name” changed', ['@name' => $change['name']]),
    };
  }

}
