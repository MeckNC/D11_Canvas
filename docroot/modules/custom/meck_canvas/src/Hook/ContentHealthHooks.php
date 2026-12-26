<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Hook;

use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Url;
use Drupal\meck_canvas\ContentHealth;
use Drupal\meck_canvas\Controller\ContentReviewController;
use Drupal\meck_canvas\Upkeep;
use Drupal\node\NodeInterface;

/**
 * Keeping pages healthy (0.30.0): see ContentHealth.
 */
final class ContentHealthHooks {

  #[Hook('mail')]
  public function mail(string $key, array &$message, array $params): void {
    if (in_array($key, ['broken', 'review', 'upkeep'], TRUE)) {
      $message['subject'] = (string) ($params['subject'] ?? '');
      $message['body'] = array_map('strval', (array) ($params['body'] ?? []));
    }
  }

  #[Hook('node_insert')]
  public function insert(EntityInterface $node): void {
    $this->saved($node);
  }

  #[Hook('node_update')]
  public function update(EntityInterface $node): void {
    $this->saved($node);
    if (!$node instanceof NodeInterface || !$node->isDefaultRevision() || $node->isPublished() || !$node->getOriginal()?->isPublished()) {
      return;
    }
    // Unpublished after a merge: offer to send its visitors to the page kept.
    $nid = (int) $node->id();
    $others = Upkeep::pairs()[$nid] ?? [];
    if ($others && \Drupal::moduleHandler()->moduleExists('redirect')) {
      $url = Url::fromRoute('meck_canvas.merge', ['node' => $nid, 'other' => array_key_first($others)]);
      if ($url->access()) {
        \Drupal::messenger()->addStatus(t('"@title" is unpublished. <a href=":url">Send its visitors to the page you kept</a>.', ['@title' => $node->label(), ':url' => $url->toString()]));
      }
    }
  }

  #[Hook('node_delete')]
  public function delete(EntityInterface $node): void {
    Upkeep::forget((int) $node->id());
  }

  private function saved(EntityInterface $node): void {
    if (!$node instanceof NodeInterface || !$node->isDefaultTranslation() || !$node->isDefaultRevision()) {
      return;
    }
    try {
      ContentHealth::updateGrade($node);
    }
    catch (\Throwable) {
      // The grade waits for the next save.
    }
    if ($node->isPublished()) {
      \Drupal::queue(ContentHealth::QUEUE)->createItem(['nid' => (int) $node->id()]);
    }
  }

  /**
   * "My content to review" where staff land after signing in: their account
   * page, or the Moderation Dashboard. Their own only.
   */
  #[Hook('user_view')]
  public function myContent(array &$build, EntityInterface $account, EntityViewDisplayInterface $display, string $view_mode): void {
    if (!in_array($view_mode, ['full', 'moderation_dashboard'], TRUE) || (int) $account->id() !== (int) \Drupal::currentUser()->id()) {
      return;
    }
    $list = ContentReviewController::mine((int) $account->id());
    if ($list) {
      $build['meck_content_review'] = $list + ['#weight' => -60];
    }
  }

  #[Hook('cron')]
  public function cron(): void {
    $state = \Drupal::state();
    $now = \Drupal::time()->getRequestTime();
    if ($now - (int) $state->get('meck_canvas.review_reminders', 0) >= 86400) {
      $state->set('meck_canvas.review_reminders', $now);
      ContentHealth::remind();
      ContentHealth::queueChecks();
    }
    if (Upkeep::monthlyDue($now)) {
      Upkeep::monthly();
    }
  }

  /**
   * Who links here, on the delete form, with an optional redirect.
   */
  #[Hook('form_alter')]
  public function deleteForm(array &$form, FormStateInterface $form_state, string $form_id): void {
    if (!preg_match('/^node_.+_delete_form$/', $form_id)) {
      return;
    }
    $node = $form_state->getFormObject()->getEntity();
    if (!$node instanceof NodeInterface || $node->isNew()) {
      return;
    }
    $links = ContentHealth::linksTo($node);
    $items = [];
    foreach ($links['pages'] as $id => $label) {
      $items[] = ['#type' => 'link', '#title' => $label ?: (string) $id, '#url' => Url::fromRoute('entity.node.canonical', ['node' => $id])];
    }
    foreach ($links['menus'] as $label) {
      $items[] = ['#markup' => t('Menu link: @label', ['@label' => $label])];
    }
    $form['meck_links_here'] = [
      '#type' => 'details',
      '#title' => $items ? t('@count pages or menu links point here', ['@count' => count($items)]) : t('Nothing on this site points here'),
      '#open' => (bool) $items,
      '#weight' => -10,
      'list' => $items ? ['#theme' => 'item_list', '#items' => $items] : ['#markup' => '<p>' . t('No pages or menu links on this site link to this page. Other sites and search engines may.') . '</p>'],
    ];
    if (\Drupal::moduleHandler()->moduleExists('redirect')) {
      $form['meck_redirect'] = [
        '#type' => 'textfield',
        '#title' => t('Send visitors to (optional)'),
        '#description' => t('A path on this site, such as /services/permits, or a full web address. Old links to this page will go there.'),
        '#weight' => -9,
      ];
      // Before the page and its alias are deleted.
      if (isset($form['actions']['submit']['#submit'])) {
        array_unshift($form['actions']['submit']['#submit'], [self::class, 'redirectSubmit']);
      }
      else {
        $form['#submit'] = $form['#submit'] ?? ['::submitForm'];
        array_unshift($form['#submit'], [self::class, 'redirectSubmit']);
      }
    }
  }

  public static function redirectSubmit(array &$form, FormStateInterface $form_state): void {
    $to = trim((string) $form_state->getValue('meck_redirect'));
    $node = $form_state->getFormObject()->getEntity();
    if ($to === '' || !$node instanceof NodeInterface) {
      return;
    }
    $uri = preg_match('~^https?://~i', $to) ? $to : 'internal:/' . ltrim($to, '/');
    $alias = \Drupal::service('path_alias.manager')->getAliasByPath('/node/' . $node->id(), $node->language()->getId());
    $storage = \Drupal::entityTypeManager()->getStorage('redirect');
    foreach (array_unique([ltrim($alias, '/'), 'node/' . $node->id()]) as $source) {
      $storage->create(['redirect_source' => ['path' => $source], 'redirect_redirect' => ['uri' => $uri], 'status_code' => 301, 'language' => 'und'])->save();
    }
    \Drupal::messenger()->addStatus(t('Old links to this page now go to @to.', ['@to' => $to]));
  }

}
