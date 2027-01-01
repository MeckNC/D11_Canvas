<?php

declare(strict_types=1);

namespace Drupal\meck_waste_search\Plugin\Block;

use Drupal\Component\Utility\Html;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_component_base\Heading;
use Drupal\meck_fontawesome\Icon;

/**
 * Type an item and see how to recycle or dispose of it.
 */
#[Block(
  id: 'meck_waste_search',
  admin_label: new TranslatableMarkup('CheckMeck Waste Search'),
  category: new TranslatableMarkup('Mecklenburg Components'),
)]
final class WasteSearchBlock extends BlockBase {

  public function defaultConfiguration(): array {
    return [
      'heading' => 'Search for an item',
      'heading_level' => '2',
      // 1.1.0: '' (same as the level), '1' to '6' or 'hidden'.
      'heading_display' => '',
      'intro' => "Type the name of an item and we'll tell you how to recycle or dispose of it.",
      'label_display' => '0',
    ];
  }

  public function blockForm($form, FormStateInterface $form_state): array {
    $form['heading'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Heading'),
      '#default_value' => $this->configuration['heading'],
      '#maxlength' => 255,
    ];
    $form['heading_level'] = [
      '#type' => 'select',
      '#title' => $this->t('Heading level'),
      '#options' => ['2' => 'H2', '3' => 'H3', '4' => 'H4'],
      '#default_value' => $this->configuration['heading_level'],
    ];
    $form['heading_display'] = [
      '#type' => 'select',
      '#title' => $this->t('Heading style'),
      '#options' => Heading::displayOptions(),
      '#default_value' => static::display($this->configuration['heading_display'] ?? ''),
      '#description' => $this->t('How big the heading looks. It does not change the heading level.'),
    ];
    $form['intro'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Intro'),
      '#rows' => 2,
      '#default_value' => $this->configuration['intro'],
    ];
    return $form;
  }

  public function blockSubmit($form, FormStateInterface $form_state): void {
    $this->configuration['heading'] = trim((string) $form_state->getValue('heading'));
    $level = (string) $form_state->getValue('heading_level');
    $this->configuration['heading_level'] = in_array($level, ['2', '3', '4'], TRUE) ? $level : '2';
    $this->configuration['heading_display'] = static::display($form_state->getValue('heading_display'));
    $this->configuration['intro'] = trim((string) $form_state->getValue('intro'));
  }

  /**
   * The full-service drop-off centers, the same page from every County site.
   */
  public const CENTERS = 'https://wipeoutwaste.mecknc.gov/where-can-i-recycle';

  /**
   * Searches offered under the field: what people look for most.
   */
  public const POPULAR = ['Batteries', 'Paint', 'Electronics', 'Mattresses', 'Tires', 'Light bulbs', 'Cardboard', 'Yard waste'];

  /**
   * The items: name, ways, and if any a note, a link and other words.
   *
   * @return array<int, array{name: string, ways: string[], note?: string, link?: array{text: string, url: string}, words?: string}>
   *   The items, A to Z.
   */
  public static function items(): array {
    static $items;
    if ($items === NULL) {
      $raw = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/data/items.json'), TRUE);
      $items = is_array($raw) ? ($raw['items'] ?? []) : [];
    }
    return $items;
  }

  /**
   * What each way means: a short label, an icon and what to do.
   */
  public function ways(): array {
    return [
      'recycle' => [
        'label' => $this->t('Recycle'),
        'icon' => Icon::build('recycle', 'solid'),
        'text' => $this->t('Put it in your curbside recycling.'),
      ],
      'donate' => [
        'label' => $this->t('Donate'),
        'icon' => Icon::build('hand-holding-heart', 'solid'),
        'text' => $this->t('Consider donating it to <a href="https://www.goodwill.org/locator/?cat=1">Goodwill</a>, <a href="https://satruck.org/">Salvation Army</a> or <a href="https://www.cltregionrestore.org/donate/">Habitat for Humanity ReStore</a>. Check first, because what they accept may differ.'),
      ],
      'dropoff' => [
        'label' => $this->t('Drop off'),
        'icon' => Icon::build('location-dot', 'solid'),
        'text' => $this->t('Take it to a <a href=":url">full-service drop-off center</a>.', [':url' => self::CENTERS]),
      ],
      'bulky' => [
        'label' => $this->t('Bulky pickup'),
        'icon' => Icon::build('truck', 'solid'),
        'text' => $this->t('Call your collector for bulky item pickup.'),
      ],
      'trash' => [
        'label' => $this->t('Trash'),
        'icon' => Icon::build('trash-can', 'solid'),
        'text' => $this->t('Put it in your regular trash.'),
      ],
    ];
  }

  /**
   * A heading style: '', '1' to '6' or 'hidden' ('' for anything else).
   */
  public static function display(mixed $value): string {
    $value = is_scalar($value) ? (string) $value : '';
    return isset(Heading::displayOptions()[$value]) ? $value : '';
  }

  /**
   * The heading class for a style: '', meckco-heading-N or visually-hidden.
   */
  public static function displayClass(string $display): string {
    return match ($display) {
      '' => '',
      Heading::HIDDEN => 'visually-hidden',
      default => 'meckco-heading-' . $display,
    };
  }

  public function build(): array {
    $c = $this->configuration;
    $id = Html::getUniqueId('meck-waste-search');
    return [
      '#theme' => 'meck_waste_search',
      '#id' => $id,
      '#heading' => (string) ($c['heading'] ?? ''),
      '#heading_level' => in_array((string) ($c['heading_level'] ?? '2'), ['2', '3', '4'], TRUE) ? (string) $c['heading_level'] : '2',
      '#heading_class' => static::displayClass(static::display($c['heading_display'] ?? '')),
      '#intro' => (string) ($c['intro'] ?? ''),
      '#ways' => $this->ways(),
      '#items' => static::items(),
      '#clear_icon' => Icon::build('xmark', 'solid'),
      '#popular' => self::POPULAR,
      '#attached' => ['library' => ['meck_waste_search/search']],
    ];
  }

}
