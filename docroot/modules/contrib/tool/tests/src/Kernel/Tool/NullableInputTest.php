<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Exception\InputException;
use Drupal\tool\FailureCategory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that a nullable input receives NULL instead of its default.
 *
 * On an input that is not nullable null means "not given", as before. On a
 * nullable one it is a value, so a tool can tell "clear this field" from
 * "leave it unchanged" (#3583106).
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class NullableInputTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'serialization',
    'tool',
    'tool_test',
  ];

  /**
   * Tests the values the tool receives through the runner.
   *
   * @param array<string, mixed> $inputs
   *   The input values, keyed by input name.
   * @param array<string, mixed> $expected
   *   The executable values the tool must receive, beside the defaults.
   *
   * @dataProvider providerReceivedValues
   */
  #[DataProvider('providerReceivedValues')]
  public function testReceivedValues(array $inputs, array $expected): void {
    $result = $this->container->get('tool.runner')->run('nullable_input_tool', $inputs)->getResult();
    $this->assertTrue($result->isSuccess(), (string) $result->getMessage());
    $this->assertSame(array_replace([
      'summary' => 'keep',
      'title' => 'Title',
      'heading' => 'Heading',
      'fallback' => 'fallback',
      'label' => 'Label',
      'limit' => 10,
      'settings' => NULL,
      'filter' => NULL,
      'tags' => NULL,
      'names' => NULL,
    ], $expected), $result->getContextValues()['received']);
  }

  /**
   * Provides input values and the executable values the tool receives.
   */
  public static function providerReceivedValues(): \Generator {
    yield 'a nullable input left out gets its default' => [
      ['title' => 'Title'],
      [],
    ];
    yield 'a nullable input sent as null gets NULL, not its default' => [
      ['title' => 'Title', 'summary' => NULL],
      ['summary' => NULL],
    ];
    yield 'a required nullable input sent as null gets NULL' => [
      ['title' => NULL],
      ['title' => NULL],
    ];
    yield 'a required nullable input with a default sent as null gets NULL' => [
      ['title' => 'Title', 'heading' => NULL],
      ['heading' => NULL],
    ];
    yield 'an input that is not nullable still reads null as its default' => [
      ['title' => 'Title', 'fallback' => NULL],
      [],
    ];
    yield 'a nullable input that declares NotBlank reads null as its default' => [
      ['title' => 'Title', 'label' => NULL],
      [],
    ];
    yield 'a nullable integer sent as null gets NULL' => [
      ['title' => 'Title', 'limit' => NULL],
      ['limit' => NULL],
    ];
    yield 'an empty string on a nullable integer reads as its default' => [
      ['title' => 'Title', 'limit' => ''],
      [],
    ];
    yield 'a null optional property reads as absent and gets its default' => [
      ['title' => 'Title', 'settings' => ['color' => NULL, 'note' => 'n']],
      ['settings' => ['note' => 'n', 'color' => 'blue']],
    ];
    yield 'a null nullable property stays null' => [
      ['title' => 'Title', 'settings' => ['note' => NULL]],
      ['settings' => ['note' => NULL, 'color' => 'blue']],
    ];
    yield 'a null required nullable property stays null' => [
      ['title' => 'Title', 'filter' => ['status' => NULL]],
      ['filter' => ['status' => NULL]],
    ];
    yield 'a nullable list item stays null' => [
      ['title' => 'Title', 'tags' => ['a', NULL]],
      ['tags' => ['a', NULL]],
    ];
  }

  /**
   * Tests a required nullable input left out is still missing.
   */
  public function testRequiredNullableInputLeftOutIsMissing(): void {
    $result = $this->container->get('tool.runner')->run('nullable_input_tool', [])->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
    $this->assertStringContainsString('This input is required.', (string) $result->getMessage());
  }

  /**
   * Tests a required nullable property left out of its map is still missing.
   */
  public function testRequiredNullablePropertyLeftOutIsMissing(): void {
    $result = $this->container->get('tool.runner')->run('nullable_input_tool', ['title' => 'Title', 'filter' => []])->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
    $this->assertStringContainsString('This property is required.', (string) $result->getMessage());
  }

  /**
   * Tests a null item in a list whose items are not nullable is refused.
   */
  public function testNullItemInListOfNonNullableItems(): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('nullable_input_tool');
    $this->expectException(InputException::class);
    $this->expectExceptionMessage('This input must not contain NULL items.');
    $tool->setInputValue('names', ['a', NULL]);
  }

  /**
   * Tests getInputValue() tells an explicit null from a value never set.
   */
  public function testGetInputValue(): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('nullable_input_tool');
    $this->assertSame('keep', $tool->getInputValue('summary'), 'Never set reads as the default.');
    $tool->setInputValue('summary', NULL);
    $this->assertNull($tool->getInputValue('summary'), 'An explicit null on a nullable input reads as NULL.');
    $tool->setInputValue('fallback', NULL);
    $this->assertSame('fallback', $tool->getInputValue('fallback'), 'An explicit null on an input that is not nullable reads as the default.');
    $tool->setInputValue('title', NULL);
    $this->assertNull($tool->getInputValue('title'), 'A required nullable input set to null reads as NULL instead of throwing.');
  }

  /**
   * Tests every input accessor reads an explicit null on a nullable input.
   */
  public function testInputAccessors(): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('nullable_input_tool');
    $tool->setInputValue('summary', NULL);
    $tool->setInputValue('fallback', NULL);

    $values = $tool->getInputValues();
    $this->assertNull($values['summary'], 'getInputValues() reads an explicit null on a nullable input as NULL.');
    $this->assertSame('fallback', $values['fallback'], 'getInputValues() reads an explicit null on an input that is not nullable as the default.');

    $this->assertNull($tool->getExecutableValue('summary'), 'getExecutableValue() reads an explicit null on a nullable input as NULL.');
    $this->assertNull($tool->getInputData('summary')->getValue(), 'getInputData() reads an explicit null on a nullable input as NULL.');
    $this->assertSame('fallback', $tool->getInputData('fallback')->getValue(), 'getInputData() reads an explicit null on an input that is not nullable as the default.');
    $this->assertSame('fallback', $tool->getExecutableValue('fallback'), 'getExecutableValue() reads an explicit null on an input that is not nullable as the default.');
  }

  /**
   * Tests a configuration value set to null follows the same rule.
   */
  public function testConfigurationValue(): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('nullable_input_tool');
    $tool->setConfigurationValue('summary', NULL);
    $tool->setConfigurationValue('fallback', NULL);

    $this->assertNull($tool->getConfigurationValue('summary'), 'A null configuration value on a nullable input reads as NULL.');
    $this->assertSame('fallback', $tool->getConfigurationValue('fallback'), 'A null configuration value on an input that is not nullable reads as the default.');
    $this->assertNull($tool->getExecutableValue('summary'));
    $this->assertSame('fallback', $tool->getExecutableValue('fallback'));

    // Validation runs before the value is stored, and must not read a null
    // on a required nullable input as missing.
    $tool->setConfigurationValue('title', NULL);
    $this->assertNull($tool->getExecutableValue('title'));
  }

}
