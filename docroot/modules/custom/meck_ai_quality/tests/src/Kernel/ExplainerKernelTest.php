<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_quality\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_ai_core\Model;
use Drupal\meck_ai_quality\Controller\ExplainController;
use Drupal\meck_ai_quality\Explainer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * A05: explanations are asked once, stay with their problem and change nothing.
 */
#[Group('meck_ai_quality')]
#[RunTestsInSeparateProcesses]
final class ExplainerKernelTest extends KernelTestBase {

  protected static $modules = ['system', 'user', 'node', 'field', 'text', 'filter', 'path_alias', 'meck_ai_core', 'meck_ai_quality', 'meck_component_base', 'meck_keys'];

  public function testExplain(): void {
    $model = $this->createMock(Model::class);
    $asked = [];
    $model->method('available')->willReturn(TRUE);
    $model->method('json')->willReturnCallback(function (string $agent, string $system, string $user) use (&$asked): array {
      $asked[] = $user;
      return ['answers' => [
        ['problem' => 2, 'who' => '<b>People</b> who listen.', 'how' => 'Use a real heading.', 'words' => 'Fees'],
        ['problem' => 1, 'who' => 'People who listen.', 'how' => 'Say where it goes.', 'words' => 'Click here'],
        ['problem' => 9, 'who' => 'x', 'how' => 'Not a problem on the list.', 'words' => ''],
      ]];
    });
    $explainer = new Explainer($model, \Drupal::service('meck_ai_core.gate'), \Drupal::service('keyvalue.expirable'));
    $problems = [
      ['rule' => 'link-vague', 'evidence' => 'Link text "Click here"', 'target' => '<a>'],
      ['rule' => 'heading-fake', 'evidence' => 'Bold text used as a heading', 'target' => '<p>'],
    ];
    // An ordinance: no new words, and nothing kept that has them left out.
    $answers = $explainer->explain($problems, 'Noise', TRUE);
    $this->assertSame(['', ''], array_column($answers, 'words'));
    $this->assertSame([], $explainer->kept($problems));

    $answers = $explainer->explain($problems, 'Fees');
    $this->assertSame([0, 1], array_keys($answers));
    $this->assertSame(['who' => 'People who listen.', 'how' => 'Say where it goes.', 'words' => ''], $answers[0], 'Vague words are dropped.');
    $this->assertSame('Fees', $answers[1]['words']);
    $this->assertCount(2, $asked);
    // The same problems are not asked again.
    $this->assertSame($answers, $explainer->explain($problems, 'Fees'));
    $this->assertCount(2, $asked);

    $this->container->set('meck_ai_quality.explainer', $explainer);
    $send = static fn(array $body) => (new ExplainController())->explain(Request::create('/x', 'POST', [], [], [], [], json_encode($body)));
    $this->assertSame(400, $send([])->getStatusCode());
    $this->assertStringContainsString('Say where it goes.', (string) $send(['rule' => 'link-name', 'problem' => 'Link with no text'])->getContent());
  }

}
