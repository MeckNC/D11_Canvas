<?php

declare(strict_types=1);

namespace Drupal\meck_waste_search\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\meck_waste_search\WasteList;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Takes an item off the waste search.
 */
final class DeleteForm extends ConfirmFormBase {

  /**
   * The item's ID and name.
   */
  private string $item = '';
  private string $name = '';

  public function __construct(private readonly WasteList $list) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('meck_waste_search.list'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'meck_waste_search_delete';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, string $item = ''): array {
    $this->item = $item;
    $this->name = $this->list->items()[$item]['name'] ?? throw new NotFoundHttpException();
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion(): TranslatableMarkup {
    return $this->t('Delete “@name” from the waste search?', ['@name' => $this->name]);
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): TranslatableMarkup {
    return $this->t('People will no longer find it. You can undo this on the list of items.');
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText(): TranslatableMarkup {
    return $this->t('Delete');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    return Url::fromRoute('meck_waste_search.edit', ['item' => $this->item]);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->list->delete($this->item);
    $this->messenger()->addStatus($this->t('“@name” is deleted.', ['@name' => $this->name]));
    $form_state->setRedirect('meck_waste_search.items');
  }

}
