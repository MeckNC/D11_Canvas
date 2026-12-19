<?php

namespace Drupal\searchstax_ui_kit\Form;

use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Utility\Error;
use Drupal\searchstax_ui_kit\AppInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a form for creating and editing SearchStax apps.
 */
class AppForm extends EntityForm {

  /**
   * Constructs a new class instance.
   *
   * @param \Drupal\Core\Messenger\MessengerInterface $messenger
   *   The messenger.
   */
  public function __construct(MessengerInterface $messenger) {
    $this->messenger = $messenger;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    $messenger = $container->get('messenger');

    return new static($messenger);
  }

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);

    /** @var \Drupal\searchstax_ui_kit\AppInterface $app */
    $app = $this->getEntity();

    // Set the page title according to whether we are creating or editing the
    // app.
    if ($app->isNew()) {
      $form['#title'] = $this->t('Add SearchStax app');
    }
    else {
      $form['#title'] = $this->t('Edit SearchStax app %label', ['%label' => $app->label()]);
    }

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('App name'),
      '#description' => $this->t('Enter the displayed name for the app within Drupal. This does not need to match the name of the app in SearchStax.'),
      '#default_value' => $app->label(),
      '#required' => TRUE,
    ];
    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $app->isNew() ? NULL : $app->id(),
      '#maxlength' => 50,
      '#required' => TRUE,
      '#machine_name' => [
        'exists' => '\Drupal\searchstax_ui_kit\Entity\App::load',
        'source' => ['label'],
      ],
      '#disabled' => !$app->isNew(),
    ];
    $form['status'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enabled'),
      '#description' => $this->t('Only enabled apps provide proxy endpoints.'),
      '#default_value' => $app->status(),
    ];

    $form['model'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Model'),
      '#description' => $this->t('The model to use for requests to this app.'),
      '#default_value' => $app->get('model'),
    ];
    $form['searchURL'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Select Endpoint URL'),
      '#description' => $this->t('Copy &amp; paste the Select Endpoint value from App Settings » All APIs » Search &amp; Indexing.'),
      '#default_value' => $app->get('searchURL'),
    ];
    $form['suggesterURL'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Auto-Suggest Endpoint URL'),
      '#description' => $this->t('Copy &amp; paste the Auto-Suggest Endpoint value from App Settings » All APIs » Search &amp; Indexing.'),
      '#default_value' => $app->get('suggesterURL'),
    ];

    $auth_type = $app->get('authType');
    $auth_value = $app->get('searchAuth');
    $form['authType'] = [
      '#type' => 'select',
      '#title' => $this->t('Authentication type'),
      '#description' => $this->t('The type of authentication used by the app.'),
      '#options' => [
        '' => $this->t('Not specified'),
        'basic' => $this->t('Basic Auth'),
        'token' => $this->t('Token Auth'),
      ],
      '#default_value' => $auth_type,
    ];
    $form['searchAuth_basic_user'] = [
      '#type' => 'textfield',
      '#title' => $this->t('User ID'),
      '#description' => $this->t('Copy &amp; paste the User ID value from App Settings » All APIs » Search &amp; Indexing » Read-Only API Credentials.'),
      '#default_value' => '',
      '#states' => [
        'visible' => [
          ':input[name="authType"]' => ['value' => 'basic'],
        ],
      ],
    ];
    $form['searchAuth_basic_password'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Password'),
      '#description' => $this->t('Copy &amp; paste the Password value from App Settings » All APIs » Search &amp; Indexing » Read-Only API Credentials.'),
      '#default_value' => '',
      '#states' => [
        'visible' => [
          ':input[name="authType"]' => ['value' => 'basic'],
        ],
      ],
    ];
    $form['searchAuth_token'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Read-only token'),
      '#description' => $this->t('Copy &amp; paste a token value from App Settings » All APIs » Search &amp; Indexing, making sure that it has "Access Rights" set to "Read Only". Create a new token if necessary or desired.'),
      '#default_value' => '',
      '#states' => [
        'visible' => [
          ':input[name="authType"]' => ['value' => 'token'],
        ],
      ],
    ];
    // Set the default value for the selected authentication type, but not for
    // the other one.
    switch ($auth_type) {
      case 'basic':
        $auth_value = base64_decode($auth_value);
        if (!$auth_value) {
          break;
        }
        [$user, $pass] = explode(':', $auth_value, 2) + [1 => ''];
        $form['searchAuth_basic_user']['#default_value'] = $user;
        $form['searchAuth_basic_password']['#default_value'] = $pass;
        break;

      case 'token':
        $form['searchAuth_token']['#default_value'] = $auth_value;
        break;
    }

    $form['analyticsBaseUrl'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Analytics Tracking URL'),
      '#description' => $this->t('Copy &amp; paste the Analytics Tracking URL value from App Settings » All APIs » Analytics.'),
      '#default_value' => $app->get('analyticsBaseUrl') ?: 'https://app.searchstax.com',
    ];
    $form['trackApiKey'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Analytics Tracking Key'),
      '#description' => $this->t('Copy &amp; paste the Analytics Tracking Key value from App Settings » All APIs » Analytics.'),
      '#default_value' => $app->get('trackApiKey'),
    ];
    $form['relatedSearchesURL'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Related Searches API Endpoint'),
      '#description' => $this->t('Copy &amp; paste an endpoint from App Settings » All APIs » Discovery.'),
      '#default_value' => $app->get('relatedSearchesURL'),
    ];
    $form['relatedSearchesAPIKey'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Discovery API Key'),
      '#description' => $this->t('Copy &amp; paste the Discovery API Key value from App Settings » All APIs » Discovery.'),
      '#default_value' => $app->get('relatedSearchesAPIKey'),
    ];
    $form['questionURL'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Smart Answers Endpoint'),
      '#description' => $this->t('Copy &amp; paste the Smart Answers Endpoint value from App Settings » All APIs » Search &amp; Indexing.'),
      '#default_value' => $app->get('questionURL'),
    ];
    $form['geocodingURL'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Geocoding Endpoint'),
      '#description' => $this->t('Copy &amp; paste one of the Geocoding Endpoint values from App Settings » All APIs » Geocoding.'),
      '#default_value' => $app->get('geocodingURL'),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): AppInterface {
    parent::submitForm($form, $form_state);

    /** @var \Drupal\searchstax_ui_kit\AppInterface $app */
    $app = $this->getEntity();
    $auth_type = $app->get('authType');
    $auth_value = '';
    switch ($auth_type) {
      case 'basic':
        $user = $form_state->getValue('searchAuth_basic_user');
        $pass = $form_state->getValue('searchAuth_basic_password');
        if ($user !== '' || $pass !== '') {
          $auth_value = base64_encode("$user:$pass");
        }
        break;

      case 'token':
        $auth_value = $form_state->getValue('searchAuth_token');
        break;
    }
    $app->set('searchAuth', $auth_value);

    return $app;
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    // Only save the app if the form doesn't need to be rebuilt.
    if (!$form_state->isRebuilding()) {
      try {
        $app = $this->getEntity();
        $return = $app->save();
        $this->messenger->addStatus($this->t('The app was successfully saved.'));
        $form_state->setRedirect('entity.searchstax_ui_kit_app.canonical', ['searchstax_ui_kit_app' => $app->id()]);
        return $return;
      }
      catch (EntityStorageException $e) {
        $form_state->setRebuild();

        $message = '%type: @message in %function (line %line of %file).';
        $variables = Error::decodeException($e);
        $this->getLogger('searchstax_ui_kit')->error($message, $variables);

        $this->messenger->addError($this->t('The app could not be saved.'));
      }
    }
    return 0;
  }

}
