<?php

declare(strict_types=1);

namespace Drupal\tool_test\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Attribute\ToolOutput;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;

/**
 * GreetingTool written the typed way, blending both styles.
 *
 * The "salutation" input keeps a hand-written definition in the attribute;
 * the "name" input and the output come from the __invoke() signature.
 */
#[Tool(
  id: 'typed_salutation_tool',
  label: new TranslatableMarkup('Typed Salutation Tool'),
  description: new TranslatableMarkup('A typed test tool that writes a salutation.'),
  operation: ToolOperation::Transform,
  input_definitions: [
    'salutation' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Salutation'),
      description: new TranslatableMarkup('The salutation to use.'),
      required: FALSE,
    ),
  ],
)]
final class TypedSalutationTool extends ToolBase {

  /**
   * Writes the salutation.
   *
   * @param string $name
   *   The name to address.
   * @param string|null $salutation
   *   The salutation to use.
   *
   * @return string
   *   The generated message.
   */
  #[ToolOutput(name: 'message')]
  public function __invoke(string $name, ?string $salutation = NULL): string {
    return ($salutation ?? 'Hello') . ", $name!";
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
