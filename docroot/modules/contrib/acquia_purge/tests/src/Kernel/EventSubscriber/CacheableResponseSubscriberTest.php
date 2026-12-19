<?php

namespace Drupal\Tests\acquia_purge\Kernel\EventSubscriber;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\acquia_purge\EventSubscriber\CacheableResponseSubscriber;
use Drupal\KernelTests\KernelTestBase;
use Drupal\purge\Plugin\Purge\TagsHeader\TagsHeadersServiceInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Tests the CacheableResponseSubscriber event subscriber.
 *
 * @group acquia_purge
 */
#[CoversClass(CacheableResponseSubscriber::class)]
#[Group('acquia_purge')]
#[RunTestsInSeparateProcesses]
class CacheableResponseSubscriberTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system'];

  /**
   * Tests that getSubscribedEvents registers onRespond at priority -1000.
   */
  public function testGetSubscribedEventsRegistersOnRespond(): void {
    $events = CacheableResponseSubscriber::getSubscribedEvents();
    $this->assertArrayHasKey(KernelEvents::RESPONSE, $events);
    $this->assertContains(['onRespond', -1000], $events[KernelEvents::RESPONSE]);
  }

  /**
   * Tests that onRespond skips sub-requests.
   */
  public function testOnRespondSkipsSubRequests(): void {
    $tagsHeaders = $this->createStub(TagsHeadersServiceInterface::class);
    $subscriber = new CacheableResponseSubscriber($tagsHeaders);
    $kernel = $this->createStub(HttpKernelInterface::class);
    $request = Request::create('/');
    $response = new Response('test');
    $initialHeaders = $response->headers->all();
    $event = new ResponseEvent(
      $kernel,
      $request,
      HttpKernelInterface::SUB_REQUEST,
      $response
    );
    $subscriber->onRespond($event);
    $this->assertSame($initialHeaders, $response->headers->all());
  }

  /**
   * Tests that onRespond skips non-cacheable responses.
   */
  public function testOnRespondSkipsNonCacheableResponses(): void {
    $tagsHeaders = $this->createStub(TagsHeadersServiceInterface::class);
    $subscriber = new CacheableResponseSubscriber($tagsHeaders);
    $kernel = $this->createStub(HttpKernelInterface::class);
    $request = Request::create('/');
    $response = new Response('test');
    $initialHeaders = $response->headers->all();
    $event = new ResponseEvent(
      $kernel,
      $request,
      HttpKernelInterface::MAIN_REQUEST,
      $response
    );
    $subscriber->onRespond($event);
    $this->assertSame($initialHeaders, $response->headers->all());
  }

}
