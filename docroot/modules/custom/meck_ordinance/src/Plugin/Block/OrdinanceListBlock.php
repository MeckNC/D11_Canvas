<?php

declare(strict_types=1);

namespace Drupal\meck_ordinance\Plugin\Block;

use Drupal\meck_ordinance\CardBar;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_ordinance\DocumentType;
use Drupal\meck_ordinance\OrdinanceListBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\meck_component_base\Heading;
use Drupal\meck_component_base\HowtoVideo;

/**
 * Filterable ordinance cards for the homepage.
 */
#[Block(
  id: 'meck_ordinance_list',
  admin_label: new TranslatableMarkup('Ordinance list'),
  category: new TranslatableMarkup('Mecklenburg Components'),
)]
final class OrdinanceListBlock extends BlockBase implements ContainerFactoryPluginInterface {

  public function __construct(array $configuration, $plugin_id, $plugin_definition, private readonly OrdinanceListBuilder $builder) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static($configuration, $plugin_id, $plugin_definition, $container->get('meck_ordinance.list_builder'));
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    // The component prints its own heading; hide the block title.
    return ['label_display' => '0'] + OrdinanceListBuilder::DEFAULTS;
  }

  /**
   * {@inheritdoc}
   *
   * Core adds the Title field before blockForm(), so it is relabelled here.
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildConfigurationForm($form, $form_state);
    // "Admin label (editors only)", and no core "Display title" checkbox.
    Heading::adminLabelField($form);
    return $form;
  }

  /**
   * Settings, with blocks saved before 1.1.7 read in the new shape.
   *
   * @return array<string, mixed>
   *   Settings.
   */
  protected function settings(): array {
    $c = $this->configuration;
    if (isset($c['heading_style']) && !isset($c['banner'])) {
      $c['banner'] = $c['heading_style'] === 'banner';
      if ($c['heading_style'] === 'hidden') {
        $c['heading_display'] = Heading::HIDDEN;
      }
      if (trim((string) ($c['heading'] ?? '')) === '') {
        $c['heading_none'] = TRUE;
      }
    }
    unset($c['heading_style']);
    return $c + OrdinanceListBuilder::DEFAULTS;
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    // "Watch how to update this component", once
    // meck_ordinance/howto/meck_ordinance.mp4 is added. A plain type="button"; it never submits the form.
    HowtoVideo::addToForm($form, 'meck_ordinance', $this->t('Ordinance list'));
    $c = $this->configuration;
    $form['type'] = [
      '#type' => 'radios',
      '#title' => $this->t('Show'),
      '#options' => [DocumentType::ORDINANCE => $this->t('Ordinances'), DocumentType::POLICY => $this->t('Policies')],
      '#default_value' => $c['type'] ?? DocumentType::ORDINANCE,
    ];
    // The shared "Title and intro" fields (meck_component_base), then the
    // Banner toggle.
    $form['title_intro'] = Heading::formElements($this->settings(), [
      'group' => TRUE,
      'title_help' => (string) $this->t('For example "Code of Ordinances".'),
    ]);
    $form['title_intro']['banner'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show the title in a purple banner with the intro text'),
      '#default_value' => !empty($this->settings()['banner']),
      '#weight' => 0,
    ];
    $form['title_intro']['intro'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Intro (optional)'),
      '#default_value' => $c['intro'],
      '#maxlength' => 255,
      '#description' => $this->t('Plain text. Shown in the banner.'),
      '#states' => ['visible' => [':input[name="settings[title_intro][banner]"]' => ['checked' => TRUE]]],
      '#weight' => 1,
    ];
    $form['show_how'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show the "How to read" box'),
      '#default_value' => $c['show_how'],
    ];
    $form['how_text'] = [
      '#type' => 'textarea',
      '#title' => $this->t('"How to read" text'),
      '#default_value' => $c['how_text'],
      '#rows' => 3,
      '#description' => $this->t('Plain text.'),
      '#states' => ['visible' => [':input[name="settings[show_how]"]' => ['checked' => TRUE]]],
    ];
    $form['show_official'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show "Official version" box'),
      '#default_value' => $c['show_official'],
      '#description' => $this->t('Uses the site-wide default note from Ordinance and policy settings.'),
    ];
    // 1.1.10: card top bar color (MeckNC Colors Addendum 17).
    $form[CardBar::KEY] = CardBar::element($c[CardBar::KEY] ?? '');
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    // 1.1.10: a chosen card top bar color needs 3:1.
    if ($error = CardBar::error($form_state->getValue(CardBar::KEY))) {
      $form_state->setErrorByName(CardBar::KEY, $error);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $group = (array) $form_state->getValue('title_intro');
    $this->configuration = Heading::fromForm($group) + $this->configuration;
    $this->configuration['banner'] = !empty($group['banner']);
    $this->configuration['intro'] = trim(strip_tags((string) ($group['intro'] ?? '')));
    foreach (['show_how', 'how_text', 'show_official'] as $key) {
      $value = $form_state->getValue($key);
      $this->configuration[$key] = is_bool(OrdinanceListBuilder::DEFAULTS[$key]) ? (bool) $value : trim(strip_tags((string) $value));
    }
    unset($this->configuration['heading_style'], $this->configuration['type']);
    if ($form_state->getValue('type') === DocumentType::POLICY) {
      $this->configuration['type'] = DocumentType::POLICY;
    }
    // 1.1.10: the default bar color is not saved (same settings and id).
    $bar = CardBar::toSave($form_state->getValue(CardBar::KEY));
    if ($bar === NULL) {
      unset($this->configuration[CardBar::KEY]);
    }
    else {
      $this->configuration[CardBar::KEY] = $bar;
    }
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    // 1.1.10: the card top bar color is not part of the id.
    $seed = $this->configuration;
    unset($seed[CardBar::KEY]);
    $id = 'meck-ord-list-' . substr(hash('crc32b', $this->getPluginId() . serialize($seed)), 0, 8);
    $settings = $this->settings();
    // Shared empty-title fallback and "No heading" (meck_component_base).
    $resolved = Heading::resolve($settings, (string) ($this->configuration['label'] ?? ''), !empty($this->configuration['label_display']));
    return $this->builder->build(['text' => $resolved['text']] + $settings, $id);
  }

}
