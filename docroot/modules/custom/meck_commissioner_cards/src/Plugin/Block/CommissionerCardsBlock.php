<?php

declare(strict_types=1);

namespace Drupal\meck_commissioner_cards\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_commissioner_cards\CommissionerData;
use Drupal\meck_commissioner_cards\CommissionerRenderer;
use Drupal\meck_commissioner_cards\Party;
use Drupal\meck_component_base\Element\MediaPicker;
use Drupal\meck_component_base\Heading;
use Drupal\meck_component_base\AltText;
use Drupal\meck_component_base\LinkField;
use Drupal\staff_directory\StaffDirectoryData;

/**
 * Commissioner cards: photo, name, seat, party band, short text and a link.
 *
 * Everything is typed into the block (nothing is pulled from other pages).
 * One card can be marked as the chair: it shows first, on its own row, with
 * a larger photo.
 */
#[Block(
  id: 'meck_commissioner_cards',
  admin_label: new TranslatableMarkup('Commissioner cards'),
  category: new TranslatableMarkup('Mecklenburg Components'),
)]
final class CommissionerCardsBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [
      'label_display' => '0',
      'data' => CommissionerData::defaults(),
      // 1.3.0: the shared component title area (heading + intro).
      'title_intro' => ['heading' => '', 'heading_level' => '2', 'intro' => ''],
    ] + parent::defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildConfigurationForm($form, $form_state);
    Heading::adminLabelField($form);
    return $form;
  }

  /**
   * The normalized saved settings.
   */
  protected function data(): array {
    return CommissionerData::normalize((array) ($this->configuration['data'] ?? []));
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state) {
    $d = $this->data();

    // 1.3.0 (Mike, Dec. 7, 2026): the shared "Title and intro" area, as on
    // the other Meck components. An empty Title prints no heading (existing
    // blocks look the same until a Title is added).
    $title = (array) ($this->configuration['title_intro'] ?? []);
    $form['title_intro'] = Heading::formElements($title, [
      'group' => TRUE,
      'min_level' => 2,
      'maxlength' => 120,
      'label_fallback' => FALSE,
      'title_help' => (string) $this->t('For example "Meet your County Commissioners". Leave empty for no heading. Commissioner names go one level below it.'),
    ]);
    unset($form['title_intro']['heading_none']);
    $form['title_intro']['intro'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Intro (optional)'),
      '#default_value' => (string) ($title['intro'] ?? ''),
      '#rows' => 3,
      '#maxlength' => 600,
      '#description' => $this->t('A sentence or two under the title. Plain text.'),
      '#weight' => 50,
    ];

    $form['layout'] = [
      '#type' => 'details',
      '#title' => $this->t('Layout'),
      '#open' => TRUE,
    ];
    $form['layout']['style'] = [
      '#type' => 'radios',
      '#title' => $this->t('Card style'),
      '#options' => [
        'full' => $this->t('Full: party bar, party and district, View Biography button'),
        'compact' => $this->t('Compact: small photo, name and two lines of text; the whole card links to the bio'),
      ],
      '#default_value' => $d['style'] ?? 'full',
      '#description' => $this->t('Compact suits a list of members on an event or committee page. It does not show the party, district or button.'),
    ];
    // 1.11.0 (Mike, Jan. 1, 2027).
    $form['layout']['layout'] = [
      '#type' => 'radios',
      '#title' => $this->t('Card layout'),
      '#options' => [
        'horizontal' => $this->t('Horizontal: photo beside the text'),
        'vertical' => $this->t('Vertical: photo on top, text below'),
      ],
      '#default_value' => $d['layout'],
      '#description' => $this->t("Vertical suits one card in a side column, as on a commissioner's own page. It applies to the Full style."),
    ];
    $form['layout']['columns'] = [
      '#type' => 'radios',
      '#title' => $this->t('Cards per row'),
      '#options' => [
        '2' => $this->t('2 per row'),
        '3' => $this->t('3 per row'),
        '4' => $this->t('4 per row'),
      ],
      '#default_value' => $d['columns'],
      '#description' => $this->t('The most per row on a wide screen. In a narrow region or on a phone, fewer fit and the cards wrap. The chair card always gets its own row.'),
    ];
    $form['layout']['heading_level'] = [
      '#type' => 'select',
      '#title' => $this->t('Name heading level'),
      '#options' => Heading::levelOptions(2),
      '#default_value' => $d['heading_level'],
      '#description' => $this->t('Use H3 when the cards sit under an H2 section heading, like "Meet your County Commissioners".'),
    ];
    // 1.8.0: how big the names look, apart from their level.
    $form['layout']['heading_display'] = [
      '#type' => 'select',
      '#title' => $this->t('Name style'),
      '#options' => array_diff_key(Heading::displayOptions(), [Heading::HIDDEN => '']),
      '#default_value' => $d['heading_display'] ?? '',
      '#description' => $this->t('How big the heading looks. It does not change the heading level.'),
    ];
    $form['layout']['chair_featured'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Give the Chair a row of its own with a larger photo'),
      '#default_value' => $d['chair_featured'],
      '#description' => $this->t('Off: the Chair is a normal card in its position (put it first). On: the Chair spans the row above the others.'),
    ];
    $form['layout']['button_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Button text'),
      '#default_value' => $d['button_text'],
      '#maxlength' => CommissionerData::MAX_LENGTH['button_text'],
      '#description' => $this->t('Shown on every card, for example "View Biography". Screen readers also hear the name: "View Biography, Mark Jerrell".'),
    ];

    $form['cards_help'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('Up to @max cards. Each card needs a name; the whole card links to the bio page. The party color is used on the top bar, underline, icon and button of each card, and the party name is written out; pick "No party shown" for nonpartisan seats. Clear every field of a card to remove it.', ['@max' => CommissionerData::MAX_CARDS]),
    ];
    // 1.4.0 (Mike, Dec. 7, 2026): drag handles and Move up / Move down
    // buttons (js/reorder.js) set the Position selects.
    $form['cards'] = [
      '#type' => 'container',
      '#tree' => TRUE,
      '#attributes' => ['data-meck-cc-order' => ''],
      '#attached' => ['library' => ['meck_commissioner_cards/reorder']],
    ];
    $rows = $d['cards'];
    // Room for two more than are saved, up to the limit.
    $show = min(CommissionerData::MAX_CARDS, max(count($rows) + 2, 9));
    while (count($rows) < $show) {
      $rows[] = CommissionerData::emptyCard();
    }
    $bundles = StaffDirectoryData::imageMediaTypes();
    foreach ($rows as $i => $card) {
      $n = $i + 1;
      $filled = !CommissionerData::isEmpty($card);
      $title = $filled
        ? $this->t('Card @n: @name', [
          '@n' => $n,
          '@name' => $card['name'] . ($card['chair'] ? ' (' . $this->t('Chair') . ')' : ''),
        ])
        : $this->t('Card @n (empty)', ['@n' => $n]);
      $form['cards'][$i] = [
        '#type' => 'details',
        '#title' => $title,
        '#open' => !$filled && $i === count($d['cards']) && $i < 1,
      ];
      $c = &$form['cards'][$i];
      $c['name'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Name'),
        '#default_value' => $card['name'],
        '#maxlength' => CommissionerData::MAX_LENGTH['name'],
      ];
      $c['role'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Role (optional)'),
        '#default_value' => $card['role'],
        '#maxlength' => CommissionerData::MAX_LENGTH['role'],
        '#description' => $this->t('Bold, under the name, for example "Chair", "Vice Chair" or "At-Large Commissioner".'),
      ];
      $c['seat'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Title (optional)'),
        '#default_value' => $card['seat'],
        '#maxlength' => CommissionerData::MAX_LENGTH['seat'],
        '#description' => $this->t('Under the role, for example "County Commissioner".'),
      ];
      $c['district'] = [
        '#type' => 'textfield',
        '#title' => $this->t('District (optional)'),
        '#default_value' => $card['district'],
        '#maxlength' => CommissionerData::MAX_LENGTH['district'],
        '#description' => $this->t('Shown beside the party with a map pin, for example "District 4" or "At Large".'),
      ];
      $c['party'] = [
        '#type' => 'select',
        '#title' => $this->t('Party'),
        '#options' => Party::options(),
        '#default_value' => $card['party'],
      ];
      $c['chair'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('This is the Chair'),
        '#description' => $this->t('Adds a "Chair" label to the photo and a border around the card. Gets a row of its own when that layout option is on.'),
        '#default_value' => $card['chair'],
      ];
      $c['photo'] = $this->photoField($bundles, $card['photo']);
      // 1.7.0 (Mike, Dec. 9, 2026): the alt text the photo gets from the
      // DAM is shown and can be replaced for this card (the shared Meck
      // "Alternative text" choice).
      $media = $card['photo'] !== '' ? AltText::loadMedia($card['photo']) : NULL;
      $c += AltText::elements('photo_alt', 'photo_alt_text', $card['photo_alt'], $card['photo_alt_text'], AltText::mediaAlt($media), [
        'picked' => $media !== NULL,
        'id' => 'meck-cc-' . $i,
        'help' => $this->t('What a screen reader says for the photo. The first choice shows the alt text from the DAM; choose "Write alt text for this block only" to change it for this card (it starts with the DAM text).'),
      ]);
      // 1.5.0 (Mike, Dec. 7, 2026): Email and Phone replace "Short text";
      // each shows on its own line as a link.
      $c['email'] = [
        '#type' => 'email',
        '#title' => $this->t('Email (optional)'),
        '#default_value' => $card['email'],
        '#maxlength' => CommissionerData::MAX_LENGTH['email'],
        '#description' => $this->t('Shown under Contact me as a round email icon that opens an email to this address.'),
      ];
      $c['phone'] = [
        '#type' => 'tel',
        '#title' => $this->t('Phone (optional)'),
        '#default_value' => $card['phone'],
        '#maxlength' => CommissionerData::MAX_LENGTH['phone'],
        '#description' => $this->t('A 10-digit number, for example 980-314-2000. Shown as typed, as a link that calls it.'),
      ];
      // 1.6.0 (Mike, Dec. 9, 2026): up to four social media links, each a
      // network and an address; shown as round icons under Contact me.
      $c['social'] = [
        '#type' => 'fieldset',
        '#title' => $this->t('Social media (optional)'),
        '#description' => $this->t('Up to @max. Pick the network and paste the full address of the page, starting with https://. Each shows as a round icon in the party color.', ['@max' => CommissionerData::SOCIAL_MAX]),
        '#attributes' => ['class' => ['meck-cc-social-fields']],
      ];
      $networks = array_map(static fn(array $n): string => $n[0], CommissionerData::NETWORKS);
      for ($s = 0; $s < CommissionerData::SOCIAL_MAX; $s++) {
        $saved = $card['social'][$s] ?? ['network' => '', 'url' => ''];
        $c['social'][$s] = [
          '#type' => 'container',
          '#attributes' => ['class' => ['container-inline', 'meck-cc-social-row']],
        ];
        $c['social'][$s]['network'] = [
          '#type' => 'select',
          '#title' => $this->t('Social link @s network', ['@s' => $s + 1]),
          '#title_display' => 'invisible',
          '#options' => $networks,
          '#empty_option' => $this->t('- Network -'),
          '#default_value' => $saved['network'],
        ];
        $c['social'][$s]['url'] = [
          '#type' => 'url',
          '#title' => $this->t('Social link @s address', ['@s' => $s + 1]),
          '#title_display' => 'invisible',
          '#default_value' => $saved['url'],
          '#maxlength' => 2048,
          '#size' => 40,
          '#placeholder' => 'https://',
        ];
      }
      $c['link'] = LinkField::element([
        '#title' => $this->t('Bio page'),
        '#description' => $this->t("The commissioner's bio page. The button goes there, and so does a click anywhere on the card. Leave it empty when the card is on that page."),
      ], $card['link']);
      $c['weight'] = [
        '#type' => 'select',
        '#title' => $this->t('Position'),
        '#options' => array_combine(range(1, $show), range(1, $show)),
        '#default_value' => $n,
        '#description' => $this->t('Cards show in this order (left to right, then down). The Move up and Move down buttons and the drag handle set this for you.'),
      ];
      unset($c);
    }
    return $form;
  }

  /**
   * The photo picker (Acquia DAM first, then the Media Library).
   */
  protected function photoField(array $bundles, string $uuid): array {
    $id = $uuid !== '' ? StaffDirectoryData::mediaIdFromUuid($uuid) : NULL;
    if ($bundles && MediaPicker::available()) {
      return [
        '#type' => 'meck_media_picker',
        '#title' => $this->t('Photo (optional)'),
        '#description' => $this->t('A head-and-shoulders photo. Its alt text comes from the DAM description; you can see it and change it for this card under Alternative text. @how', ['@how' => MediaPicker::chooseHelp($bundles, TRUE)]),
        '#allowed_bundles' => $bundles,
        '#dam_default' => TRUE,
        '#default_value' => $id,
      ];
    }
    return [
      '#type' => 'item',
      '#title' => $this->t('Photo'),
      '#markup' => $this->t('The photo picker needs the Media Library module and an image media type on this site.'),
      'keep' => ['#type' => 'value', '#value' => $uuid],
    ];
  }

  /**
   * The media UUID from a picker value ("media:ID") or a kept UUID.
   */
  protected static function photoUuid(mixed $value): string {
    if (is_array($value) && isset($value['keep'])) {
      return (string) $value['keep'];
    }
    $target = is_array($value) ? (string) ($value['target_id'] ?? '') : (string) $value;
    if (preg_match('/^media:(\d+)$/', $target, $m)) {
      $media = \Drupal::entityTypeManager()->getStorage('media')->load((int) $m[1]);
      return $media ? (string) $media->uuid() : '';
    }
    return '';
  }

  /**
   * The submitted cards, in position order, each keyed by its form index.
   *
   * @return array<int, array>
   *   Form index => normalized card (empty cards dropped).
   */
  protected function submittedCards(FormStateInterface $form_state): array {
    $rows = [];
    foreach ((array) $form_state->getValue('cards') as $i => $row) {
      if (!is_array($row)) {
        continue;
      }
      $card = CommissionerData::normalizeCard([
        'name' => $row['name'] ?? '',
        'role' => $row['role'] ?? '',
        'seat' => $row['seat'] ?? '',
        'district' => $row['district'] ?? '',
        'party' => $row['party'] ?? 'none',
        'photo' => static::photoUuid($row['photo'] ?? ''),
        'email' => $row['email'] ?? '',
        'phone' => $row['phone'] ?? '',
        'link' => $row['link'] ?? '',
        'chair' => !empty($row['chair']),
        'social' => $row['social'] ?? [],
        'photo_alt' => $row['photo_alt'] ?? 'media',
        'photo_alt_text' => $row['photo_alt_text'] ?? '',
      ]);
      if (CommissionerData::isEmpty($card)) {
        continue;
      }
      $rows[(int) $i] = ['card' => $card, 'weight' => (int) ($row['weight'] ?? ((int) $i + 1))];
    }
    uksort($rows, static fn(int $a, int $b): int => [$rows[$a]['weight'], $a] <=> [$rows[$b]['weight'], $b]);
    return array_map(static fn(array $r): array => $r['card'], $rows);
  }

  /**
   * {@inheritdoc}
   */
  public function blockValidate($form, FormStateInterface $form_state) {
    $cards = $this->submittedCards($form_state);
    if ($cards === []) {
      $form_state->setError($form['cards'][0]['name'], $this->t('Add at least one card with a name.'));
      return;
    }
    $chairs = 0;
    foreach ($cards as $i => $card) {
      foreach (CommissionerData::cardErrors($card, $i + 1) as $field => $message) {
        $form_state->setError($form['cards'][$i][$field], $message);
      }
      // 1.7.0: the photo needs alt text from the DAM, written here, or
      // Decorative.
      if ($card['photo'] !== '') {
        $media = AltText::loadMedia($card['photo']);
        $error = AltText::error($card['photo_alt'], $card['photo_alt_text'], AltText::mediaAlt($media), $media !== NULL);
        if ($error && isset($form['cards'][$i]['photo_alt'])) {
          $form_state->setError($form['cards'][$i]['photo_alt'], $this->t('Card @n: @error', ['@n' => $i + 1, '@error' => $error]));
        }
      }
      if ($card['chair'] && ++$chairs > 1) {
        $form_state->setError($form['cards'][$i]['chair'], $this->t('Only one card can be the Chair.'));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state) {
    $this->configuration['label_display'] = '0';
    $this->configuration['data'] = CommissionerData::normalize([
      'columns' => $form_state->getValue(['layout', 'columns']),
      'style' => $form_state->getValue(['layout', 'style']),
      'layout' => $form_state->getValue(['layout', 'layout']),
      'heading_level' => $form_state->getValue(['layout', 'heading_level']),
      'heading_display' => $form_state->getValue(['layout', 'heading_display']),
      'button_text' => $form_state->getValue(['layout', 'button_text']),
      'chair_featured' => (bool) $form_state->getValue(['layout', 'chair_featured']),
      'cards' => array_values($this->submittedCards($form_state)),
    ]);
    $title = (array) $form_state->getValue('title_intro');
    $heading = Heading::fromForm($title);
    unset($heading['heading_none']);
    $heading['heading_level'] = (string) max(2, min(5, (int) $heading['heading_level']));
    $intro = trim(preg_replace('/[ \t]+/', ' ', (string) ($title['intro'] ?? '')));
    $this->configuration['title_intro'] = $heading + ['intro' => mb_substr($intro, 0, 600)];
  }

  /**
   * {@inheritdoc}
   */
  public function build() {
    $data = $this->data();
    $title = (array) ($this->configuration['title_intro'] ?? []);
    $resolved = Heading::resolve(['heading_none' => FALSE] + $title);
    $has_heading = trim((string) $resolved['text']) !== '';
    // Names sit one level below the title so the page outline holds.
    if ($has_heading && (int) $data['heading_level'] <= (int) $resolved['heading_level']) {
      $data['heading_level'] = (string) min(6, (int) $resolved['heading_level'] + 1);
    }
    $seed = 'block:' . ($this->configuration['label'] ?? '') . ':' . hash('sha256', serialize($data + $title));
    $cards = CommissionerRenderer::build($data, $seed);
    $intro = trim((string) ($title['intro'] ?? ''));
    if (!$has_heading && $intro === '') {
      return $cards;
    }
    if ($cards === []) {
      return [];
    }
    $id = ($cards['#id'] ?? 'meck-cc') . '-title';
    $build = [
      '#type' => 'html_tag',
      '#tag' => $has_heading ? 'section' : 'div',
      '#attributes' => ['class' => ['meck-cc-block']] + ($has_heading ? ['aria-labelledby' => $id] : []),
      '#attached' => $cards['#attached'] ?? [],
      '#cache' => $cards['#cache'] ?? [],
    ];
    $build['head'] = ['#type' => 'container', '#attributes' => ['class' => ['meck-cc__head']]];
    if ($has_heading) {
      // 1.4.2 (Mike, Dec. 7, 2026): the homepage section heading design
      // (meck_heading): teal, the Typography size of its level and the
      // Light Orange Darker accent bar, like the other section headings.
      $level = (string) $resolved['heading_level'];
      $look = preg_match('/^[1-6]$/', (string) $resolved['heading_display']) ? (string) $resolved['heading_display'] : $level;
      $classes = ['meck-heading', 'meck-heading--h' . $look, 'meck-heading--bar', 'meck-cc__heading'];
      if (!empty($resolved['heading_center'])) {
        $classes[] = 'meck-heading--center';
      }
      if ($resolved['heading_display'] === Heading::HIDDEN) {
        $classes = ['visually-hidden'];
      }
      $build['head']['heading'] = [
        '#type' => 'html_tag',
        '#tag' => 'h' . $level,
        '#value' => \Drupal\Component\Utility\Html::escape((string) $resolved['text']),
        '#attributes' => [
          'id' => $id,
          'class' => $classes,
          'style' => '--meck-heading-bar: var(--meck-park-and-rec-light-orange-darker, #bf472d)',
        ],
        '#attached' => \Drupal::moduleHandler()->moduleExists('meck_heading') ? ['library' => ['meck_heading/heading']] : [],
      ];
    }
    if ($intro !== '') {
      $build['head']['intro'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => \Drupal\Component\Utility\Html::escape($intro), '#attributes' => ['class' => ['meck-cc__intro']]];
    }
    $build['cards'] = $cards;
    return $build;
  }

}
