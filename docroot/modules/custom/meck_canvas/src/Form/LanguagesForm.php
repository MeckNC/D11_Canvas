<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;
use Drupal\meck_canvas\Languages;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configuration > Regional and language > County languages.
 *
 * Laid out like Appearance > Font Awesome icons: tiles in three groups.
 * - Quick access: the tiles at the top of "Select a language" (up to four,
 *   the site language first; arrows set their order).
 * - More languages: listed A to Z under them.
 * - Inactive: every other language, with a search.
 * Each tile's buttons move it between the groups; Save applies the change.
 * Without JavaScript, the codes can be typed in "Language codes".
 */
final class LanguagesForm extends FormBase {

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
    return 'meck_canvas_languages';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $catalog = $this->languages->catalog();
    $quick = array_values(array_filter($this->languages->quick(), static fn(string $c): bool => isset($catalog[$c])));
    $more = array_values(array_filter($this->languages->more(), static fn(string $c): bool => isset($catalog[$c])));
    $active = array_merge($quick, $more);
    $default = $this->languageManager->getDefaultLanguage()->getId();
    // More languages are shown A to Z by English name, as in the select.
    usort($more, static fn(string $a, string $b): int => strcasecmp($catalog[$a]['english'], $catalog[$b]['english']));

    $form['#attached']['library'][] = 'meck_canvas/languages_admin';
    $form['#attributes']['class'][] = 'meck-langs';
    $form['#attributes']['data-meck-langs'] = '';
    $form['#attributes']['data-max-quick'] = Languages::MAX_QUICK;
    $form['#cache']['tags'][] = 'config:meck_canvas.languages';
    $form['#cache']['tags'][] = 'config:language_entity_list';

    $form['about'] = [
      '#markup' => '<p>' . $this->t('Choose the languages visitors can pick in "Select a language" and that published pages are translated into. Quick access languages are the tiles at the top of the window (up to @max, @site first); More languages are listed A to Z under them. Each active language is translated on every publish, so every one adds AI cost and time.', [
        '@max' => Languages::MAX_QUICK,
        '@site' => $catalog[$default]['name'] ?? $default,
      ]) . '</p><p>' . $this->t('Making a language inactive keeps its translations but stops offering and updating them; visitors who open them are sent to the page in @site. To delete a language and all its translations, use <a href=":languages">Languages</a>.', [
        '@site' => $catalog[$default]['english'] ?? $default,
        ':languages' => Url::fromRoute('entity.configurable_language.collection')->toString(),
      ]) . '</p>',
    ];

    $form['quick_group'] = $this->group('quick', $this->t('Quick access'), $quick, $catalog, $default,
      $this->t('Up to @max. Use the arrows to set their order.', ['@max' => Languages::MAX_QUICK]));
    $form['more_group'] = $this->group('more', $this->t('More languages'), $more, $catalog, $default,
      $this->t('Listed A to Z by English name.'));

    $inactive = array_values(array_diff(array_keys($catalog), $active));
    $form['inactive_group'] = $this->group('inactive', $this->t('Inactive languages'), $inactive, $catalog, $default,
      $this->t('Every other language Drupal knows. "Make active" adds it to More languages; it is added to the site when you save.'), TRUE);

    $form['codes'] = [
      '#type' => 'details',
      '#title' => $this->t('Language codes'),
      '#description' => $this->t('The groups as codes, comma separated. They follow the buttons above; type here if JavaScript is off.'),
      '#open' => FALSE,
    ];
    $form['codes']['quick'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Quick access'),
      '#default_value' => implode(', ', $quick),
      '#maxlength' => 255,
      '#attributes' => ['data-meck-langs-field' => 'quick'],
    ];
    $form['codes']['more'] = [
      '#type' => 'textarea',
      '#title' => $this->t('More languages'),
      '#default_value' => implode(', ', $more),
      '#rows' => 3,
      '#attributes' => ['data-meck-langs-field' => 'more'],
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save languages')];
    return $form;
  }

  /**
   * One group of tiles.
   */
  private function group(string $key, $title, array $codes, array $catalog, string $default, $help, bool $search = FALSE): array {
    $tiles = '';
    foreach ($codes as $code) {
      $tiles .= $this->tile($catalog[$code], $default);
    }
    $head = '<h2 class="meck-langs__title">' . Html::escape((string) $title) . ' <span class="meck-langs__count" data-meck-langs-count>(' . count($codes) . ')</span></h2>'
      . '<p class="meck-langs__help">' . Html::escape((string) $help) . '</p>';
    if ($search) {
      $label = (string) $this->t('Search inactive languages');
      $head .= '<div class="meck-langs__search"><label class="visually-hidden" for="meck-langs-search">' . Html::escape($label) . '</label>'
        . '<input type="search" id="meck-langs-search" class="form-text" placeholder="' . Html::escape((string) $this->t('Search by language name or code')) . '" autocomplete="off" data-meck-langs-search>'
        . '<p class="meck-langs__none" data-meck-langs-none hidden>' . Html::escape((string) $this->t('No inactive language matches.')) . '</p></div>';
    }
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['meck-langs__group', 'meck-langs__group--' . $key], 'data-meck-langs-group' => $key],
      'tiles' => [
        '#markup' => Markup::create($head . '<ul class="meck-langs__grid" data-meck-langs-list="' . $key . '" aria-label="' . Html::escape((string) $title) . '">' . $tiles . '</ul>'),
      ],
    ];
  }

  /**
   * One language tile with its buttons.
   */
  private function tile(array $info, string $default): string {
    $code = $info['code'];
    $flag = $this->languages->flagUrl($code);
    $english = $info['english'] !== $info['name'] ? '<span class="meck-langs__english" lang="en" dir="ltr">' . Html::escape($info['english']) . '</span>' : '';
    $note = '';
    if ($code === $default) {
      $note = '<span class="meck-langs__note">' . Html::escape((string) $this->t('Site language')) . '</span>';
    }
    elseif ($info['exists']) {
      $note = '<span class="meck-langs__note meck-langs__note--kept" data-meck-langs-kept>' . Html::escape((string) $this->t('On this site')) . '</span>';
    }
    $buttons = '';
    if ($code !== $default) {
      $b = fn(string $move, string $text, string $label): string => '<button type="button" class="meck-langs__btn" data-meck-langs-move="' . $move . '" aria-label="' . Html::escape($label) . '">' . Html::escape($text) . '</button>';
      $name = $info['english'];
      $buttons = '<span class="meck-langs__actions">'
        . '<button type="button" class="meck-langs__btn meck-langs__btn--arrow" data-meck-langs-move="up" aria-label="' . Html::escape((string) $this->t('Move @lang earlier', ['@lang' => $name])) . '">↑</button>'
        . '<button type="button" class="meck-langs__btn meck-langs__btn--arrow" data-meck-langs-move="down" aria-label="' . Html::escape((string) $this->t('Move @lang later', ['@lang' => $name])) . '">↓</button>'
        . $b('quick', (string) $this->t('Quick access'), (string) $this->t('Add @lang to Quick access', ['@lang' => $name]))
        . $b('more', (string) $this->t('More languages'), (string) $this->t('Move @lang to More languages', ['@lang' => $name]))
        . $b('inactive', (string) $this->t('Make inactive'), (string) $this->t('Make @lang inactive', ['@lang' => $name]))
        . $b('active', (string) $this->t('Make active'), (string) $this->t('Make @lang active', ['@lang' => $name]))
        . '</span>';
    }
    $terms = mb_strtolower($info['name'] . ' ' . $info['english'] . ' ' . $code);
    return '<li class="meck-langs__tile" data-code="' . Html::escape($code) . '" data-english="' . Html::escape(mb_strtolower($info['english'])) . '" data-terms="' . Html::escape($terms) . '"' . ($code === $default ? ' data-site-language' : '') . '>'
      . ($flag ? '<img class="meck-langs__flag" src="' . Html::escape($flag) . '" alt="" width="36" height="24" loading="lazy">' : '')
      . '<span class="meck-langs__names"><span class="meck-langs__name" lang="' . Html::escape($code) . '" dir="' . $info['dir'] . '">' . Html::escape($info['name']) . '</span>' . $english . $note . '</span>'
      . $buttons
      . '</li>';
  }

  /**
   * Codes from a field: comma, space or line separated.
   */
  private static function codes(string $value): array {
    return array_values(array_unique(array_filter(array_map(static fn(string $c): string => strtolower(trim($c)), preg_split('/[\s,]+/', $value) ?: []))));
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $catalog = $this->languages->catalog();
    $quick = self::codes((string) $form_state->getValue('quick'));
    $more = self::codes((string) $form_state->getValue('more'));
    $unknown = array_diff(array_merge($quick, $more), array_keys($catalog));
    if ($unknown) {
      $form_state->setErrorByName('quick', $this->t('Not language codes Drupal knows: @codes.', ['@codes' => implode(', ', $unknown)]));
    }
    $default = $this->languageManager->getDefaultLanguage()->getId();
    if (count(array_unique(array_merge([$default], $quick))) > Languages::MAX_QUICK) {
      $form_state->setErrorByName('quick', $this->t('Quick access holds up to @max languages, @site included.', [
        '@max' => Languages::MAX_QUICK,
        '@site' => $catalog[$default]['english'] ?? $default,
      ]));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $before = $this->languages->active();
    $added = $this->languages->save(
      self::codes((string) $form_state->getValue('quick')),
      self::codes((string) $form_state->getValue('more')),
    );
    $catalog = $this->languages->catalog();
    $names = static fn(array $codes): string => implode(', ', array_map(static fn(string $c): string => $catalog[$c]['english'] ?? $c, $codes));
    $this->messenger()->addStatus($this->t('Saved: @n active languages.', ['@n' => count($this->languages->active())]));
    if ($added) {
      $this->messenger()->addStatus($this->t('Added to the site: @list. Pages are translated into them the next time each is published (or with drush meck-canvas:translate-now).', ['@list' => $names($added)]));
    }
    $dropped = array_diff($before, $this->languages->active());
    if ($dropped) {
      $this->messenger()->addStatus($this->t('No longer offered or translated: @list. Their translations are kept; delete them on the Languages page if wanted.', ['@list' => $names($dropped)]));
    }
  }

}
