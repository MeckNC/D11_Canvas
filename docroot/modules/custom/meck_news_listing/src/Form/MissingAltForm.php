<?php

declare(strict_types=1);

namespace Drupal\meck_news_listing\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\media\MediaInterface;
use Drupal\meck_news_listing\CardImage;

/**
 * News photos missing alt text (1.7.0, Mike, Dec. 19, 2026).
 *
 * Lists the photos in news stories' Image field that have no alt text, each
 * with its stories, a box for the alt text and, for people who may use the
 * AI editor, a "Suggest alt text (AI)" button. Saving writes the photo's own
 * alt text, so every card, rollup and page that shows the photo gets it; no
 * story needs editing. The DAM keeps its own metadata: a later DAM sync with
 * no alt text keeps what is saved here (MappedAltSubscriber).
 */
final class MissingAltForm extends FormBase {

  /**
   * How many of the newest stories are checked.
   */
  private const STORIES = 1000;

  public function getFormId(): string {
    return 'meck_news_listing_missing_alt';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    // 1.7.1 (QA, Dec. 20, 2026): reading a photo that is gone from the DAM
    // makes Acquia DAM add a raw API warning for each one. Those are
    // replaced by one plain message; the photos still list without a
    // preview, so their alt text can still be written.
    $messenger = $this->messenger();
    $before = count($messenger->messagesByType('warning'));
    $photos = $this->photos();
    $warnings = $messenger->messagesByType('warning');
    if (count($warnings) > $before) {
      $kept = array_slice($warnings, 0, $before);
      $dam = 0;
      foreach (array_slice($warnings, $before) as $warning) {
        if (str_contains((string) $warning, 'Cannot get the version list') || str_contains((string) $warning, 'widencollective')) {
          $dam++;
        }
        else {
          $kept[] = $warning;
        }
      }
      if ($dam) {
        $messenger->deleteByType('warning');
        foreach ($kept as $warning) {
          $messenger->addWarning($warning);
        }
        $messenger->addWarning($this->formatPlural($dam, '1 photo could not be read from the DAM (it may have been removed there). It is listed without a preview.', '@count photos could not be read from the DAM (they may have been removed there). They are listed without a preview.'));
      }
    }
    $ai = \Drupal::moduleHandler()->moduleExists('meck_ai_editor') && $this->currentUser()->hasPermission('use meck ai editor');

    $form['#attached']['library'][] = 'meck_news_listing/missing_alt';
    $form['intro'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('News photos with no alt text, newest stories first. Alt text you save here goes on the photo itself, so every card, rollup and page that shows it gets the text. No story needs editing.'),
    ];
    if (!$photos) {
      $form['none'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Every news photo has alt text.'),
      ];
      return $form;
    }
    $form['count'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->formatPlural(count($photos), '1 photo needs alt text.', '@count photos need alt text.'),
    ];

    $form['photos'] = ['#tree' => TRUE];
    foreach ($photos as $id => $photo) {
      /** @var \Drupal\media\MediaInterface $media */
      $media = $photo['media'];
      $links = [];
      foreach (array_slice($photo['stories'], 0, 3) as $story) {
        $links[] = '<a href="' . Html::escape($story['url']) . '">' . Html::escape($story['title']) . '</a>';
      }
      $more = count($photo['stories']) - count($links);
      $form['photos'][$id] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['meck-missing-alt__row'], 'data-media-id' => $id],
        'image' => $photo['src'] !== '' ? [
          '#type' => 'html_tag',
          '#tag' => 'img',
          '#attributes' => [
            'src' => $photo['src'],
            'alt' => '',
            'loading' => 'lazy',
            'class' => ['meck-missing-alt__img'],
          ],
        ] : [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#attributes' => ['class' => ['meck-missing-alt__img', 'meck-missing-alt__img--none']],
          '#value' => $this->t('No preview: this photo could not be read from the DAM.'),
        ],
        'details' => [
          '#type' => 'container',
          '#attributes' => ['class' => ['meck-missing-alt__details']],
          'name' => [
            '#type' => 'html_tag',
            '#tag' => 'p',
            '#attributes' => ['class' => ['meck-missing-alt__name']],
            '#value' => Html::escape((string) $media->label()),
          ],
          'stories' => [
            '#type' => 'html_tag',
            '#tag' => 'p',
            '#attributes' => ['class' => ['meck-missing-alt__stories']],
            '#value' => $this->t('In:') . ' ' . implode(', ', $links) . ($more > 0 ? ' ' . $this->formatPlural($more, 'and 1 more', 'and @count more') : ''),
          ],
          'alt' => [
            '#type' => 'textarea',
            '#title' => $this->t('Alt text'),
            '#rows' => 2,
            '#maxlength' => 500,
            '#attributes' => ['class' => ['meck-missing-alt__alt'], 'data-media-id' => $id],
            '#description' => $this->t('Say what the photo shows that matters to the story, in about 150 characters or fewer. Leave it empty to skip this photo.'),
          ],
        ],
      ];
      if ($ai) {
        $form['photos'][$id]['details']['suggest'] = [
          '#type' => 'html_tag',
          '#tag' => 'button',
          '#value' => $this->t('Suggest alt text (AI)'),
          '#attributes' => [
            'type' => 'button',
            'class' => ['button', 'button--small', 'meck-missing-alt__suggest'],
            'data-media-id' => $id,
            'data-context' => $photo['stories'][0]['title'] ?? '',
          ],
        ];
      }
    }
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save alt text'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $saved = 0;
    $denied = 0;
    $storage = \Drupal::entityTypeManager()->getStorage('media');
    foreach ((array) $form_state->getValue('photos') as $id => $row) {
      $alt = trim((string) ($row['details']['alt'] ?? ''));
      if ($alt === '') {
        continue;
      }
      $media = $storage->load($id);
      if (!$media instanceof MediaInterface) {
        continue;
      }
      if (!$media->access('update')) {
        $denied++;
        continue;
      }
      if (self::setAlt($media, $alt)) {
        $media->save();
        $saved++;
      }
    }
    if ($saved) {
      $this->messenger()->addStatus($this->formatPlural($saved, 'Saved alt text for 1 photo.', 'Saved alt text for @count photos.'));
    }
    if ($denied) {
      $this->messenger()->addWarning($this->formatPlural($denied, 'You may not edit 1 photo, so its alt text was not saved.', 'You may not edit @count photos, so their alt text was not saved.'));
    }
    if (!$saved && !$denied) {
      $this->messenger()->addStatus($this->t('No alt text to save.'));
    }
  }

  /**
   * Writes a photo's own alt text; FALSE when the media has nowhere for it.
   */
  public static function setAlt(MediaInterface $media, string $alt): bool {
    if ($media->hasField('acquia_dam_alt_text')) {
      $media->set('acquia_dam_alt_text', $alt);
      return TRUE;
    }
    $field = $media->getSource()->getConfiguration()['source_field'] ?? '';
    if ($field && $media->hasField($field) && $media->get($field)->getFieldDefinition()->getType() === 'image' && !$media->get($field)->isEmpty()) {
      $media->get($field)->first()->set('alt', $alt);
      return TRUE;
    }
    return FALSE;
  }

  /**
   * Photos with no alt text in the newest stories, keyed by media ID.
   *
   * @return array<int, array{media: \Drupal\media\MediaInterface, src: string, stories: array<int, array{title: string, url: string}>}>
   */
  private function photos(): array {
    $nodes = \Drupal::entityTypeManager()->getStorage('node');
    $ids = $nodes->getQuery()
      ->accessCheck(TRUE)
      ->exists(CardImage::FIELD)
      ->sort('created', 'DESC')
      ->range(0, self::STORIES)
      ->execute();
    /** @var \Drupal\meck_news_listing\CardImage $cards */
    $cards = \Drupal::service('meck_news_listing.card_image');
    $photos = [];
    foreach (array_chunk($ids, 100) as $chunk) {
      foreach ($nodes->loadMultiple($chunk) as $node) {
        if (!$node->hasField(CardImage::FIELD)) {
          continue;
        }
        $media = $node->get(CardImage::FIELD)->entity;
        if (!$media instanceof MediaInterface || $cards->alt($media) !== '') {
          continue;
        }
        $mid = (int) $media->id();
        if (!isset($photos[$mid])) {
          $image = $cards->forMedia($media);
          $photos[$mid] = ['media' => $media, 'src' => $image['src'] ?? '', 'stories' => []];
        }
        $photos[$mid]['stories'][] = [
          'title' => (string) $node->label(),
          'url' => $node->toUrl()->toString(),
        ];
      }
      $nodes->resetCache($chunk);
    }
    return $photos;
  }

  /**
   * The page's address, for links elsewhere.
   */
  public static function url(): Url {
    return Url::fromRoute('meck_news_listing.missing_alt');
  }

}
