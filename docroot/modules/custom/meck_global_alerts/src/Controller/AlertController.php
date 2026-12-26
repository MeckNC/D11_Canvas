<?php

declare(strict_types=1);

namespace Drupal\meck_global_alerts\Controller;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\meck_global_alerts\AlertData;
use Drupal\meck_global_alerts\Entity\GlobalAlert;
use Drupal\meck_global_alerts\TranslationNotice;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public alert feed, and Duplicate and Switch on/off from the list.
 */
final class AlertController extends ControllerBase {

  public function __construct(protected AlertData $alerts) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('meck_global_alerts.data'));
  }

  /**
   * GET /meck-global-alerts.json: the alerts showing now (www only).
   *
   * Every page on every county site reads this as it loads, so switching
   * an alert off hides it everywhere within the cache time (60 seconds).
   */
  public function feed(): Response {
    $meta = (new CacheableMetadata())->addCacheTags([AlertData::CACHE_TAG, 'config:meck_fontawesome.settings', 'config:' . TranslationNotice::CONFIG, 'config:meck_page_feedback.settings']);
    if (!$this->alerts->isSource()) {
      $response = new CacheableJsonResponse(['format' => AlertData::FORMAT, 'error' => 'This site is not www.'], 404);
      $response->addCacheableDependency($meta->setCacheMaxAge(300));
      return $response;
    }
    $now = \Drupal::time()->getCurrentTime();
    $max_age = min(AlertData::FEED_MAX_AGE, max(1, $this->alerts->secondsToNextChange($now)));
    $response = new CacheableJsonResponse([
      'format' => AlertData::FORMAT,
      'alerts' => $this->alerts->showing($now),
      // 1.4.0: the translation notice, for every site.
      'notice' => TranslationNotice::feed(\Drupal::request()->getSchemeAndHttpHost()),
    ]);
    $response->setPublic();
    $response->setMaxAge($max_age);
    $response->headers->set('Access-Control-Allow-Origin', '*');
    $response->headers->set('X-Content-Type-Options', 'nosniff');
    $response->addCacheableDependency($meta->setCacheMaxAge($max_age));
    return $response;
  }

  /**
   * Copies an alert, switched off, and opens the copy.
   */
  public function duplicate(GlobalAlert $meck_global_alert): RedirectResponse {
    $copy = $meck_global_alert->createDuplicate();
    $copy->set('label', mb_substr((string) $this->t('Copy of @name', ['@name' => $meck_global_alert->label()]), 0, 120));
    $copy->set('status', FALSE);
    $copy->save();
    $this->messenger()->addStatus($this->t('Duplicated. The copy is switched off until you switch it on.'));
    return new RedirectResponse($copy->toUrl('edit-form')->toString());
  }

  /**
   * Switches an alert on or off.
   */
  public function toggle(GlobalAlert $meck_global_alert): RedirectResponse {
    $on = !(bool) $meck_global_alert->get('status')->value;
    $meck_global_alert->set('status', $on)->save();
    $this->messenger()->addStatus($on
      ? $this->t('%name is switched on.', ['%name' => $meck_global_alert->label()])
      : $this->t('%name is switched off; it disappears from every site within about a minute.', ['%name' => $meck_global_alert->label()]));
    return new RedirectResponse($meck_global_alert->toUrl('collection')->toString());
  }

}
