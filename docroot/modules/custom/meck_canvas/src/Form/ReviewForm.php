<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Form;

use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\meck_canvas\ContentHealth;
use Drupal\meck_canvas\Upkeep;
use Drupal\meck_component_base\ApDate;
use Drupal\node\NodeInterface;

/**
 * A page's owner, review-by date and health (0.30.0).
 */
final class ReviewForm extends FormBase {

  public function getFormId(): string {
    return 'meck_canvas_review';
  }

  public function title(NodeInterface $node): string {
    return (string) $this->t('Review: @title', ['@title' => $node->label()]);
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?NodeInterface $node = NULL): array {
    $form_state->set('nid', (int) $node->id());
    $review = ContentHealth::review($node);
    $now = \Drupal::time()->getRequestTime();
    $owner = \Drupal::entityTypeManager()->getStorage('user')->load($review['owner']);
    $form['#attached']['library'][] = 'meck_canvas/content_tools';
    $form['status'] = [
      '#markup' => '<p class="' . ($review['due'] < $now ? 'meck-review-overdue' : '') . '">'
        . ($review['due'] < $now ? $this->t('Review overdue since @date.', ['@date' => ApDate::date($review['due'])]) : $this->t('Review by @date.', ['@date' => ApDate::date($review['due'])]))
        . '</p>',
    ];
    $form['why'] = $this->why($node);
    $form['owner'] = [
      '#type' => 'entity_autocomplete',
      '#target_type' => 'user',
      '#title' => $this->t('Owner'),
      '#description' => $this->t('Gets the review reminders and the broken-link emails for this page.'),
      '#default_value' => $owner,
      '#required' => TRUE,
    ];
    $saved = (array) (\Drupal::keyValue(ContentHealth::REVIEW)->get((string) $node->id()) ?? []);
    $form['emails'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Also email'),
      '#description' => $this->t('A group or other addresses, separated by commas, such as a department mailbox. They get the same reminders and broken-link emails as the owner.')
        . (($team = (string) \Drupal::state()->get(ContentHealth::TEAM, '')) !== '' ? ' ' . $this->t('The site team (@team) gets them for every page.', ['@team' => $team]) : ''),
      '#default_value' => (string) ($saved['emails'] ?? ''),
      '#maxlength' => 500,
    ];
    $form['interval'] = [
      '#type' => 'select',
      '#title' => $this->t('Review every'),
      '#options' => [3 => $this->t('3 months'), 6 => $this->t('6 months'), 12 => $this->t('12 months'), 24 => $this->t('24 months')],
      '#default_value' => $review['interval'],
    ];
    $form['due'] = [
      '#type' => 'date',
      '#title' => $this->t('Review by'),
      '#default_value' => date('Y-m-d', $review['due']),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['reviewed'] = ['#type' => 'submit', '#value' => $this->t('Mark reviewed'), '#name' => 'reviewed', '#button_type' => 'primary'];
    $form['actions']['save'] = ['#type' => 'submit', '#value' => $this->t('Save'), '#name' => 'save'];

    $grade = \Drupal::keyValue(ContentHealth::GRADE)->get((string) $node->id());
    $check = (array) (\Drupal::keyValue(ContentHealth::CHECKS)->get((string) $node->id()) ?? []);
    $links = ContentHealth::linksTo($node);
    $lines = [
      $grade === NULL ? $this->t('Reading grade: not enough text to measure.') : $this->t('Reading grade: @g (aim for 8 or lower).', ['@g' => $grade]),
      isset($check['time']) ? $this->formatPlural(count($check['broken'] ?? []), 'Last check (@date): 1 broken link or photo.', 'Last check (@date): @count broken links or photos.', ['@date' => ApDate::dateTime((int) $check['time'])]) : $this->t('Links and photos are checked after each publish.'),
      $this->formatPlural(count($links['pages']) + count($links['menus']), '1 page or menu link on this site points here.', '@count pages or menu links on this site point here.'),
    ];
    $form['health'] = ['#type' => 'details', '#title' => $this->t('Page health'), '#open' => TRUE, 'list' => ['#theme' => 'item_list', '#items' => $lines]];
    if (!empty($check['broken'])) {
      $form['health']['broken'] = ['#theme' => 'item_list', '#title' => $this->t('Broken'), '#items' => array_map(static fn($b) => ($b['kind'] === 'photo' ? 'Photo: ' : 'Link: ') . $b['url'], $check['broken'])];
    }
    return $form;
  }

  /**
   * What A08 found on this page, with the evidence.
   */
  private function why(NodeInterface $node): array {
    if (!Upkeep::on()) {
      return [];
    }
    $page = ContentHealth::pages()[(int) $node->id()] ?? NULL;
    $items = [];
    foreach ($page['upkeep']['dated'] ?? [] as $sentence) {
      $items[] = $this->t('This date has passed: "@text"', ['@text' => $sentence]);
    }
    foreach ($page['upkeep']['pairs'] ?? [] as $nid => $pair) {
      $other = \Drupal::entityTypeManager()->getStorage('node')->load($nid);
      if (!$other?->access('view')) {
        continue;
      }
      $url = Url::fromRoute('meck_canvas.merge', ['node' => $node->id(), 'other' => $nid]);
      $items[] = [
        '#markup' => $this->t('@percent% of the text matches "@title". @note', ['@percent' => (int) round($pair['match'] * 100), '@title' => $other->label(), '@note' => $pair['note']]) . ' ',
        'compare' => $url->access() ? ['#type' => 'link', '#title' => $this->t('Compare the two pages'), '#url' => $url] : [],
      ];
    }
    if (!empty($page['upkeep']['noowner'])) {
      $items[] = $this->t('Pick an owner below: the current one is a closed or shared account.');
    }
    if (!empty($page['upkeep']['orphan'])) {
      $items[] = $this->t('No page or menu on this site links to this page. Link to it from a page people use, or unpublish it.');
    }
    if (!empty($page['upkeep']['quiet'])) {
      $items[] = $this->formatPlural($page['upkeep']['quiet'], 'Google Analytics counted 1 visitor on the live page in the past year. If nobody has to have this page, unpublish it or merge it into one people use.', 'Google Analytics counted @count visitors on the live page in the past year. If nobody has to have this page, unpublish it or merge it into one people use.');
    }
    if (!empty($page['upkeep']['hard'])) {
      $items[] = $this->t('The text reads at grade @grade. Aim for 8 or lower. The plain-language review on the edit form can help.', ['@grade' => $page['upkeep']['hard']]);
    }
    return $items ? ['#theme' => 'item_list', '#title' => $this->t('What to fix'), '#items' => $items] : [];
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $list = trim((string) $form_state->getValue('emails'));
    if ($list !== '' && count(ContentHealth::addresses($list)) !== count(preg_split('/[\s,;]+/', $list, -1, PREG_SPLIT_NO_EMPTY))) {
      $form_state->setErrorByName('emails', $this->t('Check the email addresses: one of them is not valid.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $node = \Drupal::entityTypeManager()->getStorage('node')->load($form_state->get('nid'));
    if (!$node instanceof NodeInterface) {
      return;
    }
    $interval = (int) $form_state->getValue('interval');
    $now = \Drupal::time()->getRequestTime();
    $reviewed = ($form_state->getTriggeringElement()['#name'] ?? '') === 'reviewed';
    $due = $reviewed
      ? $now + $interval * 2628000
      : (new DrupalDateTime((string) $form_state->getValue('due')))->getTimestamp();
    ContentHealth::saveReview($node, ['emails' => implode(', ', ContentHealth::addresses((string) $form_state->getValue('emails'))), 'owner' => (int) $form_state->getValue('owner'), 'interval' => $interval, 'due' => $due] + ($reviewed ? ['reviewed' => $now] : []));
    $this->messenger()->addStatus($this->t('Next review by @date.', ['@date' => ApDate::date($due)]));
  }

}
