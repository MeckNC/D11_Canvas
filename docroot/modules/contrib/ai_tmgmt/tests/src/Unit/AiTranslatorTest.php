<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_tmgmt\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\tmgmt\JobInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Queue\QueueInterface;
use Drupal\Core\Url;
use Drupal\Tests\UnitTestCase;
use Drupal\ai\Utility\TextChunkerInterface;
use Drupal\ai\Utility\TokenizerInterface;
use Drupal\ai_tmgmt\Plugin\QueueWorker\AiTranslatorWorker;
use Drupal\ai_tmgmt\Plugin\tmgmt\Translator\AiTranslator;
use Drupal\tmgmt\Data;
use Drupal\tmgmt\TranslatorInterface;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Unit tests for AiTranslator plugin logic.
 *
 * @group ai_tmgmt
 */
#[Group('ai_tmgmt')]
class AiTranslatorTest extends UnitTestCase {

  /**
   * The translator plugin under test.
   */
  protected AiTranslator $plugin;

  /**
   * Mock tokenizer service.
   */
  protected TokenizerInterface $tokenizer;

  /**
   * Mock language manager.
   */
  protected LanguageManagerInterface $languageManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->languageManager = $this->createMock(LanguageManagerInterface::class);
    $this->tokenizer = $this->createMock(TokenizerInterface::class);

    $this->plugin = new AiTranslator(
      [],
      'ai',
      [],
      $this->languageManager,
      $this->createMock(Data::class),
      $this->tokenizer,
      $this->createMock(TextChunkerInterface::class),
      $this->createMock(QueueInterface::class),
      $this->createMock(AiTranslatorWorker::class),
    );
    $this->plugin->setStringTranslation($this->getStringTranslationStub());
  }

  /**
   * CheckAvailable() returns yes when model_selection_type is 'ai_translate'.
   */
  public function testCheckAvailableWithAiTranslateMode(): void {
    $translator = $this->createMock(TranslatorInterface::class);
    $translator->method('getSettings')->willReturn([
      'model_selection_type' => 'ai_translate',
    ]);
    $this->assertTrue($this->plugin->checkAvailable($translator)->getSuccess());
  }

  /**
   * CheckAvailable() returns yes when ai_tmgmt mode has a valid model.
   */
  public function testCheckAvailableWithAiTmgmtModeAndValidModel(): void {
    $translator = $this->createMock(TranslatorInterface::class);
    $translator->method('getSettings')->willReturn([
      'model_selection_type' => 'ai_tmgmt',
      'chat_model' => 'echoai__gpt-test',
    ]);
    $this->assertTrue($this->plugin->checkAvailable($translator)->getSuccess());
  }

  /**
   * CheckAvailable() returns no when ai_tmgmt mode has no model set.
   */
  public function testCheckAvailableWithAiTmgmtModeNoModel(): void {
    $translator = $this->createMock(TranslatorInterface::class);
    $translator->method('getSettings')->willReturn(['model_selection_type' => 'ai_tmgmt']);
    $translator->method('label')->willReturn('AI Translator');
    $translator->method('toUrl')->willReturn($this->makeUrlMock());
    $this->assertFalse($this->plugin->checkAvailable($translator)->getSuccess());
  }

  /**
   * Regression: empty chat_model string must report unavailable.
   *
   * @see https://www.drupal.org/project/ai_tmgmt/issues/3529800
   */
  public function testCheckAvailableWithEmptyModelReturnsUnavailable(): void {
    $translator = $this->createMock(TranslatorInterface::class);
    $translator->method('getSettings')->willReturn([
      'model_selection_type' => 'ai_tmgmt',
      'chat_model' => '',
    ]);
    $translator->method('label')->willReturn('AI Translator');
    $translator->method('toUrl')->willReturn($this->makeUrlMock());
    $this->assertFalse($this->plugin->checkAvailable($translator)->getSuccess());
  }

  /**
   * Fresh install with no model settings must report unavailable.
   *
   * @see https://www.drupal.org/project/ai_tmgmt/issues/3529800
   */
  public function testCheckAvailableWithNoSettingsReturnsUnavailable(): void {
    $translator = $this->createMock(TranslatorInterface::class);
    $translator->method('getSettings')->willReturn([]);
    $translator->method('label')->willReturn('AI Translator');
    $translator->method('toUrl')->willReturn($this->makeUrlMock());
    $this->assertFalse($this->plugin->checkAvailable($translator)->getSuccess());
  }

  /**
   * GetSupportedTargetLanguages() excludes the source language from the result.
   */
  public function testGetSupportedTargetLanguagesExcludesSource(): void {
    $this->languageManager->method('getLanguages')->willReturn([
      'en' => $this->makeLanguage('en', 'English'),
      'de' => $this->makeLanguage('de', 'German'),
      'fr' => $this->makeLanguage('fr', 'French'),
    ]);

    $result = $this->plugin->getSupportedTargetLanguages(
      $this->createMock(TranslatorInterface::class),
      'en',
    );
    $this->assertArrayNotHasKey('en', $result);
    $this->assertArrayHasKey('de', $result);
    $this->assertArrayHasKey('fr', $result);
  }

  /**
   * Unknown source language returns an empty target language list.
   */
  public function testGetSupportedTargetLanguagesUnknownSourceReturnsEmpty(): void {
    $this->languageManager->method('getLanguages')->willReturn([
      'en' => $this->makeLanguage('en', 'English'),
    ]);
    $result = $this->plugin->getSupportedTargetLanguages(
      $this->createMock(TranslatorInterface::class),
      'xx',
    );
    $this->assertEmpty($result);
  }

  /**
   * All site languages are returned as a langcode-to-name map.
   */
  public function testGetSupportedRemoteLanguagesReturnsAllSiteLanguages(): void {
    $this->languageManager->method('getLanguages')->willReturn([
      'en' => $this->makeLanguage('en', 'English'),
      'de' => $this->makeLanguage('de', 'German'),
    ]);
    $result = $this->plugin->getSupportedRemoteLanguages(
      $this->createMock(TranslatorInterface::class),
    );
    $this->assertEquals(['en' => 'English', 'de' => 'German'], $result);
  }

  /**
   * HtmlSplitter() fits all nodes in one chunk when under token limit.
   */
  public function testHtmlSplitterFitsInSingleChunk(): void {
    // 10 tokens per node, limit 100 → both nodes fit.
    $this->tokenizer->method('countTokens')->willReturn(10);

    $chunks = $this->plugin->htmlSplitter('<p>Hello</p><p>World</p>', 100);
    $this->assertCount(1, $chunks);
    $this->assertStringContainsString('Hello', $chunks[0]);
    $this->assertStringContainsString('World', $chunks[0]);
  }

  /**
   * HtmlSplitter() splits into multiple chunks when tokens exceed the limit.
   */
  public function testHtmlSplitterExceedingLimitProducesMultipleChunks(): void {
    // 60 tokens per node, limit 100 → two nodes (120) do not fit together.
    $this->tokenizer->method('countTokens')->willReturn(60);

    $chunks = $this->plugin->htmlSplitter('<p>Hello</p><p>World</p>', 100);
    $this->assertCount(2, $chunks);
  }

  /**
   * HtmlSplitter() returns an empty array for HTML with an empty body.
   */
  public function testHtmlSplitterEmptyBodyReturnsEmptyArray(): void {
    $this->tokenizer->method('countTokens')->willReturn(0);

    $chunks = $this->plugin->htmlSplitter('<html><body></body></html>', 1024);
    $this->assertEmpty($chunks);
  }

  /**
   * HtmlSplitter() only returns the body content of a full HTML document.
   */
  public function testHtmlSplitterFullDocumentReturnsBodyContent(): void {
    $this->tokenizer->method('countTokens')->willReturn(1);

    $chunks = $this->plugin->htmlSplitter('<!DOCTYPE html><html><head><title>T</title></head><body><p>Hi</p><p>There</p></body></html>', 1024);
    $this->assertSame(['<p>Hi</p><p>There</p>'], $chunks);
  }

  /**
   * HtmlSplitter() preserves markup that libxml would move into <head>.
   *
   * @see https://www.drupal.org/project/ai_tmgmt/issues/3565543
   *
   * @dataProvider providerHtmlSplitterPreservesMarkup
   */
  #[DataProvider('providerHtmlSplitterPreservesMarkup')]
  public function testHtmlSplitterPreservesMarkup(string $html): void {
    $this->tokenizer->method('countTokens')->willReturn(1);

    $chunks = $this->plugin->htmlSplitter($html, 1024);
    $this->assertSame($html, \implode('', $chunks));
  }

  /**
   * Data provider for testHtmlSplitterPreservesMarkup().
   *
   * @return array<string, array{string}>
   *   HTML fragments that must survive splitting unchanged.
   */
  public static function providerHtmlSplitterPreservesMarkup(): array {
    return [
      'style only' => ['<style>.a{color:red}</style>'],
      'comment only' => ['<!-- just a comment -->'],
      'leading style before content' => ['<style>.a{color:red}</style><div class="a"><p>Hello world</p></div>'],
      'leading script before content' => ['<script>var a = 1;</script><p>Hello</p>'],
      'leading link and meta before content' => ['<link rel="stylesheet" href="x.css"><meta charset="utf-8"><p>Hello</p>'],
      'leading title before content' => ['<title>Title</title><p>Hello</p>'],
      'leading whitespace and style' => ["\n  <style>.a{}</style>\n<p>Hi</p>"],
      'style between content' => ['<p>Intro</p><style>.a{color:red}</style><p>Outro</p>'],
      'leading text node' => ['Hello <strong>world</strong>'],
      'multibyte characters' => ['<p>Café naïve — 日本語</p>'],
    ];
  }

  /**
   * HtmlSplitter() does not emit warnings when there is no body content.
   *
   * @see https://www.drupal.org/project/ai_tmgmt/issues/3565543
   */
  public function testHtmlSplitterHeadOnlyMarkupDoesNotWarn(): void {
    $this->tokenizer->method('countTokens')->willReturn(1);

    $warnings = [];
    \set_error_handler(function (int $errno, string $errstr) use (&$warnings): bool {
      $warnings[] = $errstr;
      return TRUE;
    });
    try {
      $chunks = $this->plugin->htmlSplitter('<style>.a{color:red}</style>', 1024);
    }
    finally {
      \restore_error_handler();
    }

    $this->assertSame([], $warnings);
    $this->assertSame(['<style>.a{color:red}</style>'], $chunks);
  }

  /**
   * IsHtml() returns true for a string that contains HTML tags.
   */
  public function testIsHtmlReturnsTrueForHtmlContent(): void {
    $method = new \ReflectionMethod(AiTranslator::class, 'isHtml');
    $this->assertTrue($method->invoke($this->plugin, '<p>Hello world</p>'));
  }

  /**
   * IsHtml() returns false for plain-text input.
   */
  public function testIsHtmlReturnsFalseForPlainText(): void {
    $method = new \ReflectionMethod(AiTranslator::class, 'isHtml');
    $this->assertFalse($method->invoke($this->plugin, 'Plain text here'));
  }

  /**
   * IsHtml() returns false for plain text using angle brackets.
   */
  public function testIsHtmlReturnsFalseForAngleBracketsInPlainText(): void {
    $method = new \ReflectionMethod(AiTranslator::class, 'isHtml');
    $this->assertFalse($method->invoke($this->plugin, 'a < b > c'));
    $this->assertTrue($method->invoke($this->plugin, '<!-- comment -->'));
  }

  /**
   * IsHtml() returns false for an empty string.
   */
  public function testIsHtmlReturnsFalseForEmptyString(): void {
    $method = new \ReflectionMethod(AiTranslator::class, 'isHtml');
    $this->assertFalse($method->invoke($this->plugin, ''));
  }

  /**
   * HasCheckoutSettings() always returns false for this translator.
   */
  public function testHasCheckoutSettingsReturnsFalse(): void {
    $this->assertFalse($this->plugin->hasCheckoutSettings(
      $this->createMock(JobInterface::class),
    ));
  }

  /**
   * Creates a mock LanguageInterface.
   */
  private function makeLanguage(string $id, string $name): LanguageInterface {
    $language = $this->createMock(LanguageInterface::class);
    $language->method('getId')->willReturn($id);
    $language->method('getName')->willReturn($name);
    return $language;
  }

  /**
   * Creates a Url mock that returns a non-empty string from toString().
   */
  private function makeUrlMock(): Url {
    $url = $this->createMock(Url::class);
    $url->method('toString')->willReturn('/admin/tmgmt/translators/manage/test');
    return $url;
  }

}
