<?php

declare(strict_types=1);

namespace Drupal\meck_fontawesome\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;
use Drupal\meck_component_base\HowtoVideo;
use Drupal\meck_fontawesome\AllowedList;
use Drupal\meck_fontawesome\Catalog;
use Drupal\meck_fontawesome\Icon;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Appearance > Font Awesome icons.
 *
 * On www: tick the styles and the icons every county site may use. On any
 * other site: the same list, read-only, with when it was last read from www.
 */
final class AllowedIconsForm extends FormBase {

  public function __construct(
    protected AllowedList $allowed,
    protected Catalog $catalog,
    protected DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('meck_fontawesome.allowed'),
      $container->get('meck_fontawesome.catalog'),
      $container->get('date.formatter'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'meck_fontawesome_allowed_icons';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $source = $this->allowed->isSource();
    $editable = $source && $this->currentUser()->hasPermission('administer meck fontawesome');
    [, $why] = $this->allowed->role();
    $list = $this->allowed->current(TRUE);
    $styles = $this->catalog->styles();
    $form['#attached']['library'][] = 'meck_fontawesome/admin';
    $form['#attributes']['class'][] = 'meck-fa-admin';
    // The list lives in State and is re-read from www: never cache this page.
    $form['#cache'] = ['tags' => [AllowedList::CACHE_TAG], 'max-age' => 0];
    HowtoVideo::addToForm($form, 'meck_fontawesome', $this->t('Font Awesome icons'));

    $edition = $this->catalog->edition() === 'pro'
      ? $this->t('Font Awesome Pro @v (self-hosted in the module).', ['@v' => $this->catalog->version()])
      : $this->t('Font Awesome Free @v, a stand-in until the licensed Pro files are added. Pro-only styles appear here once they are.', ['@v' => $this->catalog->version()]);
    $form['about'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['meck-fa-admin__about']],
      'files' => ['#markup' => '<p>' . $edition . ' ' . $this->t('No kit, CDN or key is used. The font loads only on pages that show an icon.') . '</p>'],
    ];
    $county = $this->catalog->county();
    if ($county) {
      $names = array_map(fn(string $n): string => (string) $this->catalog->icon($n)[0], $county);
      $form['about']['county'] = [
        '#markup' => '<p>' . $this->t("County icons, always allowed on every site: @names. They are built from the county's Font Awesome Kit into the Solid and Duotone styles (scripts/meck-fa-from-theme.py).", ['@names' => implode(', ', $names)]) . '</p>',
      ];
    }
    if ($source) {
      $feed = Url::fromRoute('meck_fontawesome.feed', [], ['absolute' => TRUE])->toString();
      $text = $this->t('Every other county site reads it from <a href=":feed">:feed</a> and shows it read-only. They re-read it when their copy is more than @min minutes old (on cron and whenever an icon picker opens). (@why.)', [
        ':feed' => $feed,
        '@min' => 10,
        '@why' => $why,
      ]);
      $form['about']['role'] = [
        '#markup' => '<p><strong>' . $this->t('This site is www, the source of the list.') . '</strong> ' . $text . '</p>',
      ];
    }
    else {
      $status = $this->allowed->status();
      $when = $status['checked'] ? $this->dateFormatter->format((int) $status['checked'], 'short') : $this->t('never');
      $state = $status['ok'] === TRUE ? $this->t('read OK (@m)', ['@m' => $status['message']]) : ($status['ok'] === FALSE ? $this->t('could not read it (@m); the last good list is kept', ['@m' => $status['message']]) : $this->t('not read yet'));
      $origin = $list['origin'] === 'feed' ? $this->t("This is www's list.") : $this->t("www's list has not arrived yet, so the County icon set below is used until it does.");
      $text = $this->t('Last check of <code>@url</code>: @when, @state. (@why.)', [
        '@url' => $status['url'] ?: $this->allowed->feedUrl(),
        '@when' => $when,
        '@state' => $state,
        '@why' => $why,
      ]);
      $form['about']['role'] = [
        '#markup' => '<p><strong>' . $this->t('This list is managed on www and is read-only here.') . '</strong> ' . $origin . '</p><p>' . $text . '</p>',
      ];
    }

    // The County icon set: a small font every page loads.
    $set = $this->catalog->set();
    $extra = array_values(array_diff($list['icons'], $set, $county));
    $on = !array_diff($set, $list['icons']) && !$extra;
    $form['set'] = [
      '#type' => 'details',
      '#title' => $on ? $this->t('County icon set (@n icons): on', ['@n' => count($set)]) : $this->t('County icon set (@n icons): not fully on', ['@n' => count($set)]),
      '#open' => TRUE,
      'about' => [
        '#markup' => '<p>' . $this->t('These icons load fast: pages get them from one small font. An icon outside the set still works, but a page that shows it also downloads the full font, about 15 times larger.') . '</p>',
      ],
    ];
    $social = count($this->catalog->setBrands());
    if ($social) {
      $form['set']['social'] = [
        '#markup' => '<p>' . $this->t('The set also has @n social media icons (Brands), such as Facebook and Instagram. Only Department Webmasters and Developers can pick them, even when Brands is ticked below.', ['@n' => $social]) . '</p>',
      ];
    }
    if ($extra) {
      $form['set']['extra'] = [
        '#markup' => '<p>' . $this->formatPlural(count($extra), 'Allowed now but not in the set: 1 icon.', 'Allowed now but not in the set: @count icons.') . '</p>',
      ];
    }
    if ($editable && !$on) {
      $form['set']['use'] = [
        '#type' => 'submit',
        '#value' => $this->t('Use the County icon set'),
        '#name' => 'use_set',
        '#submit' => ['::useSet'],
        '#limit_validation_errors' => [],
      ];
    }

    $saved_styles = $list['styles'];
    $form['styles'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Styles sites may use'),
      '#options' => [],
      '#default_value' => array_values(array_intersect($saved_styles, array_keys($styles))),
      '#disabled' => !$editable,
      '#attributes' => ['class' => ['meck-fa-admin__styles']],
    ];
    $sample = $this->catalog->icon('house') ? 'house' : (string) array_key_first($this->catalog->icons());
    foreach ($styles as $key => $s) {
      $glyph = '';
      foreach ([$sample, 'font-awesome', 'star'] as $try) {
        if ($this->catalog->has($try, $key)) {
          $glyph = Icon::markup($try, $key);
          break;
        }
      }
      $form['styles']['#options'][$key] = Markup::create($glyph . ' ' . Html::escape($s['label']) . ' <span class="meck-fa-admin__count">(' . $this->formatPlural($s['count'], '1 icon', '@count icons') . ')</span>');
    }

    $form['icons_wrap'] = [
      '#type' => 'details',
      '#title' => $this->t('Icons sites may use (@n)', ['@n' => count($list['icons'])]),
      '#open' => TRUE,
    ];
    $grid = '';
    foreach ($list['icons'] as $name) {
      $icon = $this->catalog->icon($name);
      $draw = NULL;
      foreach ($saved_styles as $st) {
        if ($this->catalog->has($name, $st)) {
          $draw = $st;
          break;
        }
      }
      $glyph = $icon ? Icon::markup($name, $draw ?? $icon[2][0]) : '';
      // 1.0.2: an icon that is in no allowed style (a Brands icon such as
      // android while Brands is not ticked) is on the list but no picker can
      // offer it: say so on its tile.
      $note = '';
      if (!$icon) {
        $note = ' <em>' . $this->t('(not in the installed font files)') . '</em>';
      }
      elseif ($draw === NULL) {
        $note = ' <em class="meck-fa-admin__nostyle">' . $this->t('(not offered: tick @styles)', ['@styles' => $this->styleNames($icon[2])]) . '</em>';
      }
      $grid .= '<li class="meck-fa-admin__tile" data-name="' . Html::escape($name) . '" data-styles="' . Html::escape(implode(' ', $icon[2] ?? [])) . '">' . ($glyph ?: '<span class="meck-fa-picker__none" aria-hidden="true"></span>') . '<span class="meck-fa-picker__name">' . Html::escape($icon[0] ?? $name) . '</span>' . $note . '</li>';
    }
    $form['icons_wrap']['grid'] = [
      '#markup' => Markup::create('<ul class="meck-fa-admin__grid" data-meck-fa-selected tabindex="0" aria-label="' . Html::escape((string) $this->t('Allowed icons')) . '">' . $grid . '</ul>'),
    ];
    if ($editable) {
      // 1.0.2: picks in "Add or remove icons" are listed here until saved,
      // with a note when a picked icon is in no ticked style.
      $form['icons_wrap']['pending'] = [
        '#markup' => Markup::create('<div class="meck-fa-admin__pending" data-meck-fa-pending role="status" aria-live="polite"></div>'),
      ];
      $form['icons_wrap']['browse'] = [
        '#markup' => Markup::create('<div class="meck-fa-admin__browse" data-meck-fa-browse hidden></div>'),
      ];
      $form['icons_wrap']['icons'] = [
        '#type' => 'textarea',
        '#title' => $this->t('Allowed icon names, one per line'),
        '#default_value' => implode("\n", $list['icons']),
        '#rows' => 8,
        '#description' => $this->t('Font Awesome names without "fa-", for example briefcase. With JavaScript, use "Add or remove icons" above; this box follows your picks.'),
        '#attributes' => ['data-meck-fa-icons' => ''],
      ];
      $form['#attached']['drupalSettings']['meckFa'] = [
        'catalog' => Url::fromRoute('meck_fontawesome.catalog')->toString(),
        'styles' => array_map(static fn(array $st): string => (string) $st['label'], $styles),
        'save' => (string) $this->t('Save the list for all sites'),
      ];
      $form['actions'] = ['#type' => 'actions'];
      $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save the list for all sites')];
    }
    elseif (!$source) {
      $form['actions'] = ['#type' => 'actions'];
      $form['actions']['check'] = [
        '#type' => 'submit',
        '#value' => $this->t('Check www now'),
        '#submit' => ['::checkNow'],
      ];
    }
    return $form;
  }

  /**
   * The names typed in the box, cleaned.
   */
  protected function typed(FormStateInterface $form_state): array {
    return static::parseNames((string) $form_state->getValue('icons'));
  }

  /**
   * Icon names from the box: one per line or comma separated.
   *
   * 1.0.2: a line copied from fontawesome.com is cleaned as a whole, so
   * "fa-brands fa-android", "fab fa-android" and
   * '<i class="fa-brands fa-android"></i>' all give android. Before, the
   * box was split on every space first, so the style prefix ("fa-brands",
   * "fab") or the HTML became a "name" of its own, the form refused it and
   * the icon was not saved. Style words alone (brands, fab, solid...) are
   * dropped: styles are ticked above.
   */
  public static function parseNames(string $value): array {
    $out = [];
    foreach (preg_split('/[\r\n,]+/', $value) ?: [] as $line) {
      $line = trim($line);
      if ($line === '') {
        continue;
      }
      $clean = Icon::cleanName($line);
      foreach (preg_split('/\s+/', $clean) ?: [] as $token) {
        $token = preg_replace('/^fa-/', '', trim($token, " \t\"'<>/")) ?? '';
        if ($token !== '' && !in_array($token, Icon::NOT_ICONS, TRUE)) {
          $out[] = $token;
        }
      }
    }
    return array_values(array_unique($out));
  }

  /**
   * Style labels joined by "or": Brands, or Solid or Regular.
   */
  protected function styleNames(array $keys): string {
    $styles = $this->catalog->styles();
    $names = array_map(static fn(string $k): string => (string) ($styles[$k]['label'] ?? $k), $keys);
    return implode(' ' . $this->t('or') . ' ', $names);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (!$this->allowed->isSource() || !empty($form_state->getTriggeringElement()['#submit'])) {
      return;
    }
    $before = $this->allowed->current()['icons'];
    $bad = [];
    foreach ($this->typed($form_state) as $name) {
      if (!Icon::isValidName($name) || ($this->catalog->icon($name) === NULL && !in_array($name, $before, TRUE))) {
        $bad[] = $name;
      }
    }
    if ($bad) {
      $form_state->setErrorByName('icons', $this->t('Not Font Awesome icon names in the installed files: @names.', ['@names' => implode(', ', array_slice($bad, 0, 20))]));
    }
    if (count($this->typed($form_state)) > AllowedList::MAX_ICONS) {
      $form_state->setErrorByName('icons', $this->t('Keep the list to @max icons.', ['@max' => AllowedList::MAX_ICONS]));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    if (!$this->allowed->isSource() || !$this->currentUser()->hasPermission('administer meck fontawesome')) {
      return;
    }
    $shipped = array_keys($this->catalog->styles());
    $ticked = array_values(array_filter((array) $form_state->getValue('styles')));
    // Styles saved earlier that are not in the installed files stay on.
    $keep = array_diff($this->allowed->current()['styles'], $shipped);
    $save_styles = array_merge($ticked, $keep);
    $icons = $this->typed($form_state);
    $this->allowed->save($save_styles, $icons);
    $this->messenger()->addStatus($this->t('Saved. Other county sites pick this list up when their copy is more than 10 minutes old (on cron, or when an icon picker opens).'));
    // 1.0.2: say which saved icons no picker can offer because none of
    // their styles is ticked (for example a Brands icon such as android
    // while Brands is not ticked).
    $orphans = [];
    foreach ($icons as $name) {
      $icon = $this->catalog->icon($name);
      if ($icon && !array_intersect($icon[2], $save_styles)) {
        $orphans[] = $this->t('@icon (tick @styles)', ['@icon' => $icon[0], '@styles' => $this->styleNames($icon[2])]);
      }
    }
    if ($orphans) {
      $this->messenger()->addWarning($this->t('Saved, but pickers will not offer these icons until one of their styles is ticked under "Styles sites may use": @list.', ['@list' => implode(', ', $orphans)]));
    }
  }

  /**
   * Handles "Use the County icon set": the list becomes the set.
   *
   * The ticked styles stay, and Solid is on. Icons saved on pages are not
   * touched, so one that is no longer on the list still shows.
   */
  public function useSet(array &$form, FormStateInterface $form_state): void {
    if (!$this->allowed->isSource() || !$this->currentUser()->hasPermission('administer meck fontawesome')) {
      return;
    }
    $this->allowed->save(array_unique(['solid', ...$this->allowed->current()['styles']]), $this->catalog->set());
    $this->messenger()->addStatus($this->t('The County icon set is on. Other county sites pick it up within about 10 minutes. Icons already on pages do not change.'));
  }

  /**
   * Handles "Check www now" on other sites.
   */
  public function checkNow(array &$form, FormStateInterface $form_state): void {
    if ($this->allowed->refresh()) {
      $this->messenger()->addStatus($this->t('Read the list from www.'));
    }
    else {
      $this->messenger()->addWarning($this->t('Could not read the list from www: @m. The last good list is kept.', ['@m' => $this->allowed->status()['message']]));
    }
  }

}
