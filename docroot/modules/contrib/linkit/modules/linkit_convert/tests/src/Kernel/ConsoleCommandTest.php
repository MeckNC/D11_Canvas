<?php

declare(strict_types=1);

namespace Drupal\Tests\linkit_convert\Kernel;

use Drupal\Core\Command\DrupalApplication;
use Drupal\node\NodeInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests the command of the Drupal core console ("dr").
 */
#[Group('linkit')]
#[RunTestsInSeparateProcesses]
class ConsoleCommandTest extends LinkConvertKernelTestBase {

  /**
   * The page that contains the link.
   */
  protected NodeInterface $source;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->source = $this->createPage('<a href="/node/' . $this->target->id() . '">Link</a> <a href="https://www.example.com/about-us">About</a>');
  }

  /**
   * Runs the command in the Drupal core console.
   */
  protected function runCommand(array $input, array $context = []): ApplicationTester {
    $context += [
      'kernel.environment' => 'testing',
      'kernel.allow_dumping' => FALSE,
    ];
    $application = new DrupalApplication($this->classLoader, $context);
    $application->setAutoExit(FALSE);
    $tester = new ApplicationTester($application);
    $tester->run(['command' => 'linkit:convert-links'] + $input, ['capture_stderr_separately' => TRUE]);
    return $tester;
  }

  /**
   * Tests the command.
   */
  public function testCommand(): void {
    $id = $this->target->id();

    // Without a site URL, the command warns that absolute links are not
    // converted.
    $tester = $this->runCommand(['--dry-run' => TRUE]);
    $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    $this->assertStringContainsString('/node/' . $id, $tester->getDisplay());
    $this->assertStringContainsString('Links to convert: 1. Entities affected: 1.', $this->collapse($tester->getErrorOutput()));
    $this->assertStringContainsString('The site URL is unknown', $this->collapse($tester->getErrorOutput()));

    // Additional URLs of the site.
    $tester = $this->runCommand(['--dry-run' => TRUE, '--additional-url' => 'www.example.com', '--format' => 'json']);
    $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    $rows = json_decode($tester->getDisplay(), TRUE);
    $this->assertSame(['/node/' . $id, 'https://www.example.com/about-us'], array_column($rows, 'href'));
    $this->assertSame(['node:' . $id, 'node:' . $this->aliasedTarget->id()], array_column($rows, 'target'));
    $this->assertStringNotContainsString('The site URL is unknown', $this->collapse($tester->getErrorOutput()));
    $this->assertStringNotContainsString('data-entity-uuid', $this->reloadNode($this->source)->get('body')->value);

    // The site URL of the console, given with --url or DRUPAL_URI.
    $tester = $this->runCommand(['--dry-run' => TRUE, '--format' => 'json'], ['DRUPAL_URI' => 'https://www.example.com']);
    $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    $this->assertCount(2, json_decode($tester->getDisplay(), TRUE));
    $this->assertStringNotContainsString('The site URL is unknown', $this->collapse($tester->getErrorOutput()));

    // The conversion needs a confirmation.
    $tester = $this->runCommand(['--no-interaction' => TRUE]);
    $this->assertSame(Command::FAILURE, $tester->getStatusCode());
    $this->assertStringNotContainsString('data-entity-uuid', $this->reloadNode($this->source)->get('body')->value);

    $tester = $this->runCommand([
      '--yes' => TRUE,
      '--entity-type' => 'node',
      '--field-name' => 'body',
      '--bundle' => 'page',
    ]);
    $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    $this->assertStringContainsString('Links converted: 1. Entities saved: 1.', $this->collapse($tester->getErrorOutput()));
    $this->assertStringContainsString('data-entity-uuid="' . $this->target->uuid() . '"', $this->reloadNode($this->source)->get('body')->value);

    // Invalid options.
    $cases = [
      [['--text-format' => 'other_html,missing'], 'These text formats do not exist or are disabled: missing'],
      [['--ignore-selector' => 'a[href'], 'The --ignore-selector option is not a valid CSS selector'],
      [['--entity-type' => 'user'], 'These entity types have no formatted text fields: user'],
      [['--redirects' => TRUE], 'The --redirects option requires the Redirect module.'],
      [['--include-drafts' => TRUE], 'The --include-drafts option requires the Content Moderation module.'],
    ];
    foreach ($cases as [$input, $message]) {
      $tester = $this->runCommand(['--dry-run' => TRUE] + $input);
      $this->assertSame(Command::FAILURE, $tester->getStatusCode(), $message);
      $this->assertStringContainsString($message, $this->collapse($tester->getErrorOutput()));
    }
    $tester = $this->runCommand(['--dry-run' => TRUE, '--format' => 'xml']);
    $this->assertSame(Command::INVALID, $tester->getStatusCode());
  }

  /**
   * Collapses the whitespace of the output, which wraps long lines.
   */
  protected function collapse(string $output): string {
    return trim((string) preg_replace('/[\s!]+/', ' ', str_replace(['[OK]', '[WARNING]', '[ERROR]'], '', $output)));
  }

}
