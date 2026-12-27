<?php

declare(strict_types=1);

namespace Drupal\meck_ordinance\Plugin\Field\FieldWidget;

use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_ordinance\DocumentType;
use Drupal\meck_ordinance\OrdinanceMarkup;

/**
 * Edit one ordinance section. Rows are draggable (core multi-value widget).
 */
#[FieldWidget(
  id: 'meck_ordinance_section_default',
  label: new TranslatableMarkup('Ordinance section'),
  field_types: ['meck_ordinance_section'],
)]
final class OrdinanceSectionWidget extends WidgetBase {

  /**
   * {@inheritdoc}
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state): array {
    $item = $items[$delta];
    $level = (string) ($item->level ?? 'section') ?: 'section';
    $number = (string) ($item->number ?? '');
    $heading = (string) ($item->heading ?? '');
    $policy = $items->getEntity()->bundle() === DocumentType::POLICY;
    $levels = [
      'article' => $policy ? $this->t('Main section') : $this->t('Article'),
      'section' => $this->t('Section'),
      'subsection' => $this->t('Subsection'),
    ];
    $summary = trim(($levels[$level] ?? '') . ' ' . $number . ' ' . $heading);
    $is_new = $heading === '' && $number === '';

    unset($element['#title_display'], $element['#description']);
    $element['#type'] = 'details';
    $element['#title'] = $is_new ? $this->t('New item') : $summary;
    $element['#open'] = $is_new || $form_state->getErrors();
    $element['#attributes']['class'][] = 'meck-ord-widget';
    $element['level'] = [
      '#type' => 'select',
      '#title' => $this->t('Level'),
      '#options' => $levels,
      '#default_value' => $level,
    ];
    $element['number'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Number'),
      '#default_value' => $number,
      '#size' => 14,
      '#maxlength' => 64,
      '#description' => $policy ? $this->t('For example 1, 1.1 or 1.1.1, as the policy has it. Used for the link, for example #sec-1-1.') : $this->t('For example 7.000 (article), 7.200 (section) or 7.210 (subsection). Used for the link, for example #sec-7-200.'),
    ];
    $element['heading'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Heading'),
      '#default_value' => $heading,
      '#maxlength' => 255,
    ];
    $element['body'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Body'),
      '#default_value' => (string) ($item->body ?? ''),
      '#rows' => 8,
      '#description' => $this->t('Basic HTML only: @tags. Rebuild tables as real tables with a caption and header cells, not images. A picture needs alt text and must be a file on this site.', ['@tags' => '<' . implode('> <', OrdinanceMarkup::ALLOWED_TAGS) . '>']),
    ];
    $element['history'] = [
      '#type' => 'textarea',
      '#title' => $this->t('History notes'),
      '#default_value' => (string) ($item->history ?? ''),
      '#rows' => 2,
      '#description' => $this->t('Amendment notes from the ordinance text, one per line. Plain text. Shown under this item.'),
    ];
    return $element;
  }

}
