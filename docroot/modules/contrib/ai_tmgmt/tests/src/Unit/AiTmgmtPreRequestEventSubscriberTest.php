<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_tmgmt\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\Tests\UnitTestCase;
use Drupal\ai\Dto\HostnameFilterDto;
use Drupal\ai\Event\PreGenerateResponseEvent;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\TranslateText\TranslateTextInput;
use Drupal\ai_tmgmt\EventSubscriber\AiTmgmtPreRequestEventSubscriber;

/**
 * Unit tests for AiTmgmtPreRequestEventSubscriber.
 *
 * Verifies that the subscriber correctly sets full-trust hostname filtering
 * on AI translation requests tagged with 'ai_tmgmt', while leaving all
 * other requests untouched.
 *
 * @group ai_tmgmt
 */
#[Group('ai_tmgmt')]
class AiTmgmtPreRequestEventSubscriberTest extends UnitTestCase {

  /**
   * Builds a PreGenerateResponseEvent with the given input and tags.
   */
  private function makeEvent(
    mixed $input,
    array $tags = [],
  ): PreGenerateResponseEvent {
    return new PreGenerateResponseEvent(
      requestThreadId: 'test-thread',
      providerId: 'echoai',
      operationType: 'chat',
      configuration: [],
      input: $input,
      modelId: 'gpt-test',
      tags: $tags,
    );
  }

  /**
   * The subscriber registers the correct event name.
   */
  public function testGetSubscribedEventsReturnsCorrectEventName(): void {
    $events = AiTmgmtPreRequestEventSubscriber::getSubscribedEvents();
    $this->assertArrayHasKey(PreGenerateResponseEvent::EVENT_NAME, $events);
  }

  /**
   * Non-ChatInput events are skipped without mutation.
   */
  public function testOnPreRequestIgnoresNonChatInput(): void {
    $subscriber = new AiTmgmtPreRequestEventSubscriber();
    $input = new \stdClass();
    $event = $this->makeEvent($input, ['ai_tmgmt']);
    $subscriber->onPreRequest($event);
    $this->assertSame($input, $event->getInput());
  }

  /**
   * Events without the ai_tmgmt tag are skipped.
   */
  public function testOnPreRequestIgnoresRequestsWithoutTag(): void {
    $subscriber = new AiTmgmtPreRequestEventSubscriber();
    $input = new ChatInput([]);
    $event = $this->makeEvent($input, ['some_other_tag']);
    $subscriber->onPreRequest($event);
    $this->assertNull($input->getHostnameFilter());
  }

  /**
   * An ai_tmgmt-tagged event with no tags at all is also skipped.
   */
  public function testOnPreRequestIgnoresRequestsWithEmptyTags(): void {
    $subscriber = new AiTmgmtPreRequestEventSubscriber();
    $input = new ChatInput([]);
    $event = $this->makeEvent($input, []);
    $subscriber->onPreRequest($event);
    $this->assertNull($input->getHostnameFilter());
  }

  /**
   * An existing hostname filter is never overwritten.
   */
  public function testOnPreRequestDoesNotOverrideExistingFilter(): void {
    $subscriber = new AiTmgmtPreRequestEventSubscriber();
    $input = new ChatInput([]);
    $existing = new HostnameFilterDto(fullTrust: FALSE);
    $input->setHostnameFilter($existing);
    $event = $this->makeEvent($input, ['ai_tmgmt']);
    $subscriber->onPreRequest($event);
    $this->assertSame($existing, $input->getHostnameFilter());
  }

  /**
   * TranslateTextInput is never touched, keeping ai_translate mode safe.
   *
   * ProviderProxy only applies hostname filtering to ChatOutput/ChatInput, so
   * the ai_translate path (which uses TranslateTextInput) cannot have URLs
   * stripped regardless of tags. This test documents that invariant.
   */
  public function testOnPreRequestIgnoresTranslateTextInput(): void {
    $subscriber = new AiTmgmtPreRequestEventSubscriber();
    $input = new TranslateTextInput(
      '<a href="https://external.example.com">link</a>',
      'en',
      'de',
    );
    $event = $this->makeEvent($input, ['ai_tmgmt']);
    $subscriber->onPreRequest($event);
    // Subscriber bails out on non-ChatInput; input object is unchanged.
    $this->assertSame($input, $event->getInput());
  }

  /**
   * Tagged ChatInput with no filter gets fullTrust set to TRUE.
   */
  public function testOnPreRequestSetsTrustOnTaggedChatInput(): void {
    $subscriber = new AiTmgmtPreRequestEventSubscriber();
    $input = new ChatInput([]);
    $event = $this->makeEvent($input, ['ai_tmgmt']);
    $subscriber->onPreRequest($event);
    $filter = $input->getHostnameFilter();
    $this->assertNotNull($filter);
    $this->assertTrue($filter->fullTrust);
  }

}
