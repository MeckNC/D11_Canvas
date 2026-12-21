<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_canvas\Unit;

use Drupal\meck_canvas\BatchTranslate;
use Drupal\Tests\UnitTestCase;

/**
 * Batch translation requests and answers (0.36.0).
 *
 * @group meck_canvas
 */
final class BatchTranslateTest extends UnitTestCase {

  /**
   * Two English pieces as AI Translate extracts them.
   */
  private function pieces(): array {
    return [
      ['_columns' => ['value'], 'value' => 'Pay your taxes & fees', 'format' => NULL],
      ['_columns' => ['value', 'summary'], 'value' => '<p>See <a href="https://www.mecknc.gov/tax">tax help</a> by Aug. 6, 2026.</p>', 'summary' => '', 'format' => 'full_html'],
    ];
  }

  public function testIdsAndItems(): void {
    $hash = BatchTranslate::hash($this->pieces());
    $id = BatchTranslate::customId(42, 'zh-hant', $hash);
    $this->assertSame([42, 'zh-hant', substr($hash, 0, 12)], BatchTranslate::parseId($id));
    $this->assertSame([7, 'prs', substr($hash, 0, 12)], BatchTranslate::parseId(BatchTranslate::customId(7, 'prs', $hash)));
    $this->assertNull(BatchTranslate::parseId('task-0'));
    // Empty columns are not sent; reviewed pieces are skipped.
    $this->assertSame(['0.value', '1.value'], array_keys(BatchTranslate::items($this->pieces())));
    $this->assertSame(['1.value'], array_keys(BatchTranslate::items($this->pieces(), [0])));
    // The fingerprint changes with the English text.
    $changed = $this->pieces();
    $changed[0]['value'] = 'Pay your taxes';
    $this->assertNotSame($hash, BatchTranslate::hash($changed));
  }

  public function testRequestLine(): void {
    $system = BatchTranslate::systemPrompt('Spanish', ['Rules:', '1. Keep HTML.']);
    $this->assertStringContainsString('from English to Spanish', $system);
    $this->assertStringContainsString('Reply with JSON only', $system);
    $line = BatchTranslate::request('n1:es:abcdef012345', 'translate-batch', $system, ['0.value' => 'Hello']);
    $this->assertSame('/v1/chat/completions', $line['url']);
    $this->assertSame('translate-batch', $line['body']['model']);
    $this->assertSame(['type' => 'json_object'], $line['body']['response_format']);
    $this->assertSame('{"items":[{"id":"0.value","text":"Hello"}]}', $line['body']['messages'][1]['content']);
  }

  public function testParseLine(): void {
    $ok = json_encode(['custom_id' => 'n1:es:abcdef012345', 'response' => ['status_code' => 200, 'body' => ['choices' => [['message' => ['content' => json_encode(['items' => [['id' => '0.value', 'text' => 'Hola']]])]]]]]]);
    $this->assertSame(['id' => 'n1:es:abcdef012345', 'items' => ['0.value' => 'Hola'], 'error' => ''], BatchTranslate::parseLine($ok));
    $failed = json_encode(['custom_id' => 'n2:es:abcdef012345', 'error' => ['message' => 'Rate limited']]);
    $this->assertSame('Rate limited', BatchTranslate::parseLine($failed)['error']);
    $prose = json_encode(['custom_id' => 'n3:es:abcdef012345', 'response' => ['status_code' => 200, 'body' => ['choices' => [['message' => ['content' => 'Hola, aquí está']]]]]]);
    $this->assertSame('the answer is not the JSON asked for', BatchTranslate::parseLine($prose)['error']);
    $this->assertSame('unreadable line', BatchTranslate::parseLine('{oops')['error']);
  }

  public function testLinks(): void {
    $english = '<p>See <a href="https://www.mecknc.gov/tax">tax help</a>.</p>';
    $this->assertTrue(BatchTranslate::linksSafe($english, '<p>Vea <a href="https://www.mecknc.gov/tax">ayuda</a>.</p>'));
    $this->assertFalse(BatchTranslate::linksSafe($english, '<p>Vea <a href="https://evil.example/tax">ayuda</a>.</p>'));
    $this->assertFalse(BatchTranslate::linksSafe('Call 311.', 'Llame al 311 o visite https://evil.example.'));
    $this->assertTrue(BatchTranslate::linksSafe('Visit www.mecknc.gov.', 'Visite www.mecknc.gov.'));
  }

  public function testAssemble(): void {
    $pieces = $this->pieces();
    $answer = [
      '0.value' => 'Pague sus impuestos &amp; tarifas',
      '1.value' => '<p>Vea <a href="https://www.mecknc.gov/tax">ayuda</a> antes del 6 de agosto de 2026.</p>',
    ];
    $done = BatchTranslate::assemble($pieces, $answer, []);
    // Plain text is decoded, as AI Translate does; empty columns stay empty.
    $this->assertSame('Pague sus impuestos & tarifas', $done[0]['translated']['value']);
    $this->assertSame('', $done[1]['translated']['summary']);
    $this->assertStringContainsString('6 de agosto', $done[1]['translated']['value']);
    // A reviewed piece is kept as reviewed and needs no answer.
    $reviewed = $pieces[0] + ['translated' => ['value' => 'Pague sus impuestos y tarifas']];
    $done = BatchTranslate::assemble($pieces, ['1.value' => $answer['1.value']], [0 => $reviewed]);
    $this->assertSame('Pague sus impuestos y tarifas', $done[0]['translated']['value']);
    // A missing item or an added link means nothing is saved for the page.
    $this->assertNull(BatchTranslate::assemble($pieces, ['0.value' => 'Hola'], []));
    $this->assertNull(BatchTranslate::assemble($pieces, ['0.value' => 'Hola', '1.value' => '<p><a href="https://evil.example">x</a></p>'], []));
  }

}
