<?php

namespace Drupal\searchstax_ui_kit\Controller;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Core\Controller\ControllerBase;
use Drupal\searchstax_ui_kit\AppInterface;
use Drupal\searchstax_ui_kit\Form\ViewAppForm;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Provides route responses for search apps.
 */
class AppController extends ControllerBase {

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    $controller = parent::create($container);

    $controller->setMessenger($container->get('messenger'));

    return $controller;
  }

  /**
   * Displays information about a search app.
   *
   * @param \Drupal\searchstax_ui_kit\AppInterface $searchstax_ui_kit_app
   *   The app to display.
   *
   * @return array
   *   An array suitable for drupal_render().
   */
  public function page(AppInterface $searchstax_ui_kit_app): array {
    return [
      'form' => $this->formBuilder()->getForm(ViewAppForm::class, $searchstax_ui_kit_app),
    ];
  }

  /**
   * Returns the page title for an app's "View" tab.
   *
   * @param \Drupal\searchstax_ui_kit\AppInterface $searchstax_ui_kit_app
   *   The app that is displayed.
   *
   * @return FormattableMarkup
   *   The page title.
   */
  public function pageTitle(AppInterface $searchstax_ui_kit_app): FormattableMarkup {
    return new FormattableMarkup('@title', ['@title' => $searchstax_ui_kit_app->label()]);
  }

  /**
   * Enables a search app without a confirmation form.
   *
   * @param \Drupal\searchstax_ui_kit\AppInterface $searchstax_ui_kit_app
   *   The app to be enabled.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The response to send to the browser.
   *
   * @throws \Drupal\Core\Entity\EntityStorageException
   *   Thrown in case saving of the app failed.
   * @throws \Drupal\Core\Entity\EntityMalformedException
   *   Thrown in case the app URL could not be generated.
   */
  public function appBypassEnable(AppInterface $searchstax_ui_kit_app): Response {
    // Enable the app.
    $searchstax_ui_kit_app->setStatus(TRUE)->save();

    if ($searchstax_ui_kit_app->status()) {
      // Notify the user about the status change.
      $this->messenger()->addStatus($this->t('The SearchStax app %name has been enabled.', ['%name' => $searchstax_ui_kit_app->label()]));
    }
    else {
      // Notify the user that the status change did not succeed.
      $this->messenger()->addWarning($this->t('The SearchStax app %name could not be enabled.', ['%name' => $searchstax_ui_kit_app->label()]));
    }

    // Redirect to the app's "View" page.
    $url = $searchstax_ui_kit_app->toUrl('canonical');
    return $this->redirect($url->getRouteName(), $url->getRouteParameters());
  }

}
