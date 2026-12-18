<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_tmgmt\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\tmgmt\TranslatorInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\ai\Utility\TextChunkerInterface;
use Drupal\ai\Utility\TokenizerInterface;
use Drupal\ai_tmgmt\Plugin\tmgmt\Translator\AiTranslator;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\tmgmt\Entity\Translator;
use Drupal\tmgmt\TMGMTException;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Kernel tests for AiTranslator plugin behavior.
 *
 * Covers the doRequest() static method (empty-chunk bypass, invalid-action
 * exception, mode dispatch) and requestJobItemsTranslation() queue filling.
 *
 * @group ai_tmgmt
 */
#[RunTestsInSeparateProcesses]
#[Group('ai_tmgmt')]
class AiTranslatorKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'entity_test',
    'language',
    'locale',
    'options',
    'tmgmt',
    'tmgmt_test',
    'key',
    'file',
    'ai',
    'ai_test',
    'ai_tmgmt',
  ];

  /**
   * The AI translator entity used across tests.
   */
  protected Translator $aiTranslator;

  /**
   * {@inheritdoc}
   */
  public function setUp(): void {
    // TMGMT has implicit-nullable parameter deprecations not yet fixed for
    // PHP 8.4. Suppress E_DEPRECATED for the lifetime of this test process
    // so these pre-existing TMGMT issues do not abort our tests. The
    // suppression is intentionally not restored so it also covers test methods.
    error_reporting(E_ALL & ~E_DEPRECATED);
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('tmgmt_job');
    $this->installEntitySchema('tmgmt_job_item');
    $this->installEntitySchema('tmgmt_message');
    $this->installEntitySchema('file');
    $this->installConfig(['ai']);
    $this->installEntitySchema('ai_mock_provider_result');

    ConfigurableLanguage::createFromLangcode('de')->save();

    Translator::create([
      'name' => 'test_translator',
      'plugin' => 'test_translator',
      'remote_languages_mappings' => [],
    ])->save();

    $this->aiTranslator = Translator::create([
      'name' => 'ai_test_translator',
      'label' => 'AI Test Translator',
      'plugin' => 'ai',
      'remote_languages_mappings' => [],
      'settings' => [
        'model_selection_type' => 'ai_tmgmt',
        'chat_model' => 'echoai__gpt-test',
        'tokenizer_model' => 'gpt-3.5-turbo',
        'advanced' => [
          'prompt' => 'Translate from %source% into %target% language',
          'max_tokens' => 1024,
        ],
      ],
    ]);
    $this->aiTranslator->save();
  }

  /**
   * Helper to call the protected static doRequest() via reflection.
   */
  private function doRequest(
    TranslatorInterface $translator,
    string $action,
    array $params,
  ): string {
    $method = new \ReflectionMethod(AiTranslator::class, 'doRequest');
    return $method->invoke(NULL, $translator, $action, $params);
  }

  /**
   * Empty text passes through unchanged without calling the AI provider.
   */
  public function testDoRequestEmptyChunkReturnsAsIs(): void {
    $result = $this->doRequest($this->aiTranslator, 'translate', [
      'source' => 'en',
      'target' => 'de',
      'text' => '',
      'key' => 'title][0][value',
      'item_type' => 'test_source',
      'item_id' => '1',
    ]);
    $this->assertSame('', $result);
  }

  /**
   * A string consisting only of control characters is treated as empty.
   *
   * @see https://www.drupal.org/project/ai_tmgmt/issues/3569622
   */
  public function testDoRequestControlCharsOnlyReturnsAsIs(): void {
    $controlChars = "\x01\x02\x03\x04";
    $result = $this->doRequest($this->aiTranslator, 'translate', [
      'source' => 'en',
      'target' => 'de',
      'text' => $controlChars,
      'key' => 'title][0][value',
      'item_type' => 'test_source',
      'item_id' => '1',
    ]);
    $this->assertSame($controlChars, $result);
  }

  /**
   * Whitespace-only text is returned as-is without calling the AI provider.
   */
  public function testDoRequestWhitespaceOnlyReturnsAsIs(): void {
    $text = "   \n\t  ";
    $result = $this->doRequest($this->aiTranslator, 'translate', [
      'source' => 'en',
      'target' => 'de',
      'text' => $text,
      'key' => 'title][0][value',
      'item_type' => 'test_source',
      'item_id' => '1',
    ]);
    $this->assertSame($text, $result);
  }

  /**
   * An unrecognized action throws a TMGMTException immediately.
   */
  public function testDoRequestInvalidActionThrowsTmgmtException(): void {
    $this->expectException(TMGMTException::class);
    $this->doRequest($this->aiTranslator, 'detect', [
      'source' => 'en',
      'target' => 'de',
      'text' => 'Hello',
    ]);
  }

  /**
   * Missing ai_translate module causes a TMGMTException in that mode.
   */
  public function testDoRequestAiTranslateModeWithoutModuleThrows(): void {
    $translator = Translator::create([
      'name' => 'ai_translate_mode',
      'label' => 'AI Translate Mode',
      'plugin' => 'ai',
      'remote_languages_mappings' => [],
      'settings' => ['model_selection_type' => 'ai_translate'],
    ]);
    $translator->save();

    $this->expectException(TMGMTException::class);
    $this->doRequest($translator, 'translate', [
      'source' => 'en',
      'target' => 'de',
      'text' => 'Hello world',
      'key' => 'title][0][value',
      'item_type' => 'test_source',
      'item_id' => '1',
    ]);
  }

  /**
   * Ai_tmgmt mode with the EchoProvider returns a non-empty translated string.
   */
  public function testDoRequestAiTmgmtModeReturnsNonEmptyString(): void {
    $result = $this->doRequest($this->aiTranslator, 'translate', [
      'source' => 'en',
      'target' => 'de',
      'text' => 'Hello world',
      'key' => 'title][0][value',
      'item_type' => 'test_source',
      'item_id' => '1',
    ]);
    $this->assertIsString($result);
    $this->assertNotEmpty($result);
  }

  /**
   * URLs in translated output are preserved when using ai_tmgmt mode.
   *
   * The ai module's hostname filter strips external URLs from ChatOutput by
   * default (when allowed_hosts is empty). The AiTmgmtPreRequestEventSubscriber
   * sets fullTrust on the request so that source URLs are never removed.
   */
  public function testDoRequestAiTmgmtModePreservesExternalUrls(): void {
    // Build a translator whose prompt embeds an external URL. EchoProvider
    // echoes message[0] (the system prompt) back as its response, so the
    // output will contain the URL and can be verified after filtering.
    $url = 'https://external.example.com/source-docs';
    $translator = Translator::create([
      'name' => 'ai_url_test',
      'label' => 'AI URL Test',
      'plugin' => 'ai',
      'remote_languages_mappings' => [],
      'settings' => [
        'model_selection_type' => 'ai_tmgmt',
        'chat_model' => 'echoai__gpt-test',
        'tokenizer_model' => 'gpt-3.5-turbo',
        'advanced' => [
          'prompt' => 'Translate from %source% into %target%. '
          . 'See <a href="' . $url . '">source docs</a>.',
          'max_tokens' => 1024,
        ],
      ],
    ]);
    $translator->save();

    $result = $this->doRequest($translator, 'translate', [
      'source' => 'en',
      'target' => 'de',
      'text' => 'Hello world',
      'key' => 'title][0][value',
      'item_type' => 'test_source',
      'item_id' => '1',
    ]);

    // The URL must survive the round-trip through the AI provider.
    $this->assertStringContainsString($url, $result,
      'URL should be preserved in ai_tmgmt mode output.');

    // Verify the test is non-trivial: the same URL WOULD be stripped by the
    // hostname filter when fullTrust is not active (default: allowed_hosts is
    // empty, so all external URLs are blocked).
    /** @var \Drupal\ai\Service\HostnameFilter $filter */
    $filter = $this->container->get('ai.hostname_filter_service');
    $this->assertStringNotContainsString($url, $filter->filterText($result),
      'URL should be stripped by the filter without fullTrust.');
  }

  /**
   * HTML structure is preserved intact in ai_tmgmt translation output.
   *
   * The AI module's hostname filter parses ChatOutput through a Masterminds
   * HTML5 DOM library. That parse/re-serialize round-trip can corrupt markup
   * (normalizing attributes, "fixing" AI-generated HTML) even when nothing is
   * actually stripped. AiTmgmtPreRequestEventSubscriber sets fullTrust on the
   * ChatInput so the DOM round-trip is skipped entirely for ai_tmgmt requests.
   *
   * @see https://www.drupal.org/project/ai_tmgmt/issues/3569619
   */
  public function testDoRequestAiTmgmtModePreservesHtmlStructure(): void {
    // EchoProvider echoes message[0] (system prompt) back as the response, so
    // embedding the HTML in the prompt lets us verify the DOM round-trip does
    // not alter it.
    $html = '<ul data-list-type="custom"><li class="item">First</li><li class="item">Second</li></ul>';
    $translator = Translator::create([
      'name' => 'ai_html_test',
      'label' => 'AI HTML Test',
      'plugin' => 'ai',
      'remote_languages_mappings' => [],
      'settings' => [
        'model_selection_type' => 'ai_tmgmt',
        'chat_model' => 'echoai__gpt-test',
        'tokenizer_model' => 'gpt-3.5-turbo',
        'advanced' => [
          'prompt' => 'Translate. Source: ' . $html,
          'max_tokens' => 1024,
        ],
      ],
    ]);
    $translator->save();

    $result = $this->doRequest($translator, 'translate', [
      'source' => 'en',
      'target' => 'de',
      'text' => 'Hello world',
      'key' => 'title][0][value',
      'item_type' => 'test_source',
      'item_id' => '1',
    ]);

    // The HTML structure (including multi-word data attributes and class lists)
    // must survive the round-trip through the AI provider unchanged.
    $this->assertStringContainsString($html, $result,
      'HTML structure must be preserved in ai_tmgmt mode output.');
  }

  /**
   * HTML data attributes survive the translation round-trip unchanged.
   *
   * Data attributes with complex values are a known corruption vector when the
   * HTML5 serializer normalizes or re-quotes attribute values.
   *
   * @see https://www.drupal.org/project/ai_tmgmt/issues/3569619
   */
  public function testDoRequestAiTmgmtModePreservesDataAttributes(): void {
    $html = '<div data-config=\'{"key":"value","flag":true}\'><p>Content</p></div>';
    $translator = Translator::create([
      'name' => 'ai_data_attr_test',
      'label' => 'AI Data Attr Test',
      'plugin' => 'ai',
      'remote_languages_mappings' => [],
      'settings' => [
        'model_selection_type' => 'ai_tmgmt',
        'chat_model' => 'echoai__gpt-test',
        'tokenizer_model' => 'gpt-3.5-turbo',
        'advanced' => [
          'prompt' => 'Translate. Source: ' . $html,
          'max_tokens' => 1024,
        ],
      ],
    ]);
    $translator->save();

    $result = $this->doRequest($translator, 'translate', [
      'source' => 'en',
      'target' => 'de',
      'text' => 'Hello world',
      'key' => 'title][0][value',
      'item_type' => 'test_source',
      'item_id' => '1',
    ]);

    $this->assertStringContainsString($html, $result,
      'Data attributes must survive the translation round-trip intact.');
  }

  /**
   * Language name tokens (%source%, %target%) are replaced in the prompt.
   *
   * @see https://www.drupal.org/project/ai_tmgmt/issues/3569165
   */
  public function testDoRequestLanguageNameTokensAreReplaced(): void {
    $translator = Translator::create([
      'name' => 'ai_name_token_test',
      'label' => 'AI Name Token Test',
      'plugin' => 'ai',
      'remote_languages_mappings' => [],
      'settings' => [
        'model_selection_type' => 'ai_tmgmt',
        'chat_model' => 'echoai__gpt-test',
        'tokenizer_model' => 'gpt-3.5-turbo',
        'advanced' => [
          'prompt' => 'FROM_NAME=%source%;TO_NAME=%target%',
          'max_tokens' => 1024,
        ],
      ],
    ]);
    $translator->save();

    $result = $this->doRequest($translator, 'translate', [
      'source' => 'en',
      'target' => 'de',
      'text' => 'Hello world',
      'key' => 'title][0][value',
      'item_type' => 'test_source',
      'item_id' => '1',
    ]);

    // EchoProvider echoes message[0] (system prompt) back in its response.
    $this->assertStringContainsString('FROM_NAME=English', $result);
    $this->assertStringContainsString('TO_NAME=German', $result);
  }

  /**
   * Language code tokens (%source_code%, %target_code%) are replaced.
   *
   * @see https://www.drupal.org/project/ai_tmgmt/issues/3569165
   */
  public function testDoRequestLanguageCodeTokensAreReplaced(): void {
    $translator = Translator::create([
      'name' => 'ai_code_token_test',
      'label' => 'AI Code Token Test',
      'plugin' => 'ai',
      'remote_languages_mappings' => [],
      'settings' => [
        'model_selection_type' => 'ai_tmgmt',
        'chat_model' => 'echoai__gpt-test',
        'tokenizer_model' => 'gpt-3.5-turbo',
        'advanced' => [
          'prompt' => 'FROM_CODE=%source_code%;TO_CODE=%target_code%',
          'max_tokens' => 1024,
        ],
      ],
    ]);
    $translator->save();

    $result = $this->doRequest($translator, 'translate', [
      'source' => 'en',
      'target' => 'de',
      'text' => 'Hello world',
      'key' => 'title][0][value',
      'item_type' => 'test_source',
      'item_id' => '1',
    ]);

    // EchoProvider echoes message[0] (system prompt) back in its response.
    $this->assertStringContainsString('FROM_CODE=en', $result);
    $this->assertStringContainsString('TO_CODE=de', $result);
  }

  /**
   * All four prompt tokens are replaced independently in the same prompt.
   *
   * @see https://www.drupal.org/project/ai_tmgmt/issues/3569165
   */
  public function testDoRequestAllPromptTokensAreReplaced(): void {
    $translator = Translator::create([
      'name' => 'ai_all_token_test',
      'label' => 'AI All Token Test',
      'plugin' => 'ai',
      'remote_languages_mappings' => [],
      'settings' => [
        'model_selection_type' => 'ai_tmgmt',
        'chat_model' => 'echoai__gpt-test',
        'tokenizer_model' => 'gpt-3.5-turbo',
        'advanced' => [
          'prompt' => 'FROM_NAME=%source%;TO_NAME=%target%;FROM_CODE=%source_code%;TO_CODE=%target_code%',
          'max_tokens' => 1024,
        ],
      ],
    ]);
    $translator->save();

    $result = $this->doRequest($translator, 'translate', [
      'source' => 'en',
      'target' => 'de',
      'text' => 'Hello world',
      'key' => 'title][0][value',
      'item_type' => 'test_source',
      'item_id' => '1',
    ]);

    // EchoProvider echoes message[0] (system prompt) back in its response.
    $this->assertStringContainsString('FROM_NAME=English', $result);
    $this->assertStringContainsString('TO_NAME=German', $result);
    $this->assertStringContainsString('FROM_CODE=en', $result);
    $this->assertStringContainsString('TO_CODE=de', $result);
  }

  /**
   * RequestJobItemsTranslation() creates queue items for a continuous job.
   *
   * Uses a continuous job to avoid batch_set(), which requires a full page
   * request context not available in kernel tests.
   */
  public function testRequestJobItemsTranslationQueuesItemsForContinuousJob(): void {
    $mockTokenizer = $this->createMock(TokenizerInterface::class);
    $mockTokenizer->method('countTokens')->willReturn(5);
    $this->container->set('ai.tokenizer', $mockTokenizer);

    $mockChunker = $this->createMock(TextChunkerInterface::class);
    $mockChunker->method('chunkText')->willReturnCallback(fn(string $text) => [$text]);
    $this->container->set('ai.text_chunker', $mockChunker);

    $job = tmgmt_job_create('en', 'de');
    $job->translator = $this->aiTranslator->id();
    $job->save();
    $jobItem = $job->addItem('test_source', 'test', 1);
    $jobItem->save();

    $plugin = AiTranslator::create($this->container, [], 'ai', []);
    $plugin->requestJobItemsTranslation([$jobItem]);

    $queue = $this->container->get('queue')->get('ai_translator_worker', TRUE);
    $this->assertGreaterThan(0, $queue->numberOfItems());
  }

  /**
   * Whitespace-only chunks are filtered out and never added to the queue.
   */
  public function testRequestJobItemsTranslationSkipsWhitespaceOnlyChunks(): void {
    $mockTokenizer = $this->createMock(TokenizerInterface::class);
    $mockTokenizer->method('countTokens')->willReturn(1);
    $this->container->set('ai.tokenizer', $mockTokenizer);

    $mockChunker = $this->createMock(TextChunkerInterface::class);
    // Return whitespace-only chunks — these must be filtered out.
    $mockChunker->method('chunkText')->willReturn(['   ', "\t\n"]);
    $this->container->set('ai.text_chunker', $mockChunker);

    $job = tmgmt_job_create('en', 'de');
    $job->translator = $this->aiTranslator->id();
    $job->save();
    $jobItem = $job->addItem('test_source', 'test', 1);
    $jobItem->save();

    $plugin = AiTranslator::create($this->container, [], 'ai', []);
    $plugin->requestJobItemsTranslation([$jobItem]);

    $queue = $this->container->get('queue')->get('ai_translator_worker', TRUE);
    $this->assertEquals(0, $queue->numberOfItems());
  }

  /**
   * A missing max_tokens setting falls back to 1024 tokens per chunk.
   */
  public function testRequestJobItemsTranslationDefaultsMaxTokens(): void {
    $settings = $this->aiTranslator->getSettings();
    unset($settings['advanced']['max_tokens']);
    $this->aiTranslator->setSettings($settings)->save();

    $mockTokenizer = $this->createMock(TokenizerInterface::class);
    $mockTokenizer->method('countTokens')->willReturn(1);
    $this->container->set('ai.tokenizer', $mockTokenizer);

    $max_chunk_tokens = [];
    $mockChunker = $this->createMock(TextChunkerInterface::class);
    $mockChunker->method('chunkText')->willReturnCallback(
      function (string $text, int $max_size) use (&$max_chunk_tokens): array {
        $max_chunk_tokens[] = $max_size;
        return [$text];
      }
    );
    $this->container->set('ai.text_chunker', $mockChunker);

    $job = tmgmt_job_create('en', 'de');
    $job->translator = $this->aiTranslator->id();
    $job->save();
    $jobItem = $job->addItem('test_source', 'test', 1);
    $jobItem->save();

    $plugin = AiTranslator::create($this->container, [], 'ai', []);
    $plugin->requestJobItemsTranslation([$jobItem]);

    $this->assertNotEmpty($max_chunk_tokens);
    $this->assertSame([1024], \array_unique($max_chunk_tokens));
  }

}
