<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Utility\Crypt;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Component\Utility\Xss;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_colors\Palette;
use Drupal\meck_news_page\Plugin\Block\NewsHeaderBlock;
use Drupal\meck_news_page\Plugin\Block\NewsStoryBlock;
use Drupal\meck_text\Plugin\Block\MeckTextBlock;
use Drupal\meck_text\TextData;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Shows Canvas component settings with the Layout Builder blocks' templates.
 */
final class CanvasTwigExtension extends AbstractExtension {

  public function __construct(
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly RequestStack $requestStack,
    private readonly RouteMatchInterface $routeMatch,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFunctions(): array {
    return [
      new TwigFunction('meck_canvas_news_header', $this->newsHeader(...)),
      new TwigFunction('meck_canvas_news_story', $this->newsStory(...)),
      new TwigFunction('meck_canvas_text', $this->text(...)),
    ];
  }

  /**
   * HTML from Canvas that is safe to print.
   *
   * Canvas passes text that went through its text format as markup. Anything
   * else is filtered here, so a plain string can never print a script.
   */
  public static function html(mixed $html): string {
    return $html instanceof MarkupInterface ? (string) $html : Xss::filterAdmin((string) $html);
  }

  /**
   * The news title band.
   *
   * @param array $props
   *   title, date (YYYY-MM-DD), show_share, and button_N_label and
   *   button_N_url for N from 1 to 3.
   */
  public function newsHeader(array $props): array {
    $title = trim((string) ($props['title'] ?? ''));
    $buttons = [];
    for ($n = 1; $n <= 3; $n++) {
      $label = trim((string) ($props["button_{$n}_label"] ?? ''));
      $url = trim((string) ($props["button_{$n}_url"] ?? ''));
      // A link with an unsafe protocol ("javascript:") shows no button.
      if ($label !== '' && $url !== '' && UrlHelper::stripDangerousProtocols($url) === $url) {
        $buttons[] = ['label' => $label, 'url' => $url];
      }
    }
    // No buttons or date of its own: the ones saved with the story.
    $story = $this->story();
    if ($story && $buttons === []) {
      $buttons = NewsHeaderBlock::buttons($story);
    }
    $date = NewsHeaderBlock::formatDate(trim((string) ($props['date'] ?? '')));
    if ($story && $date === NULL) {
      $date = NewsHeaderBlock::date($story);
    }
    $build = [
      '#cache' => ['contexts' => ShownPage::CONTEXTS, 'tags' => $story?->getCacheTags() ?? []],
      '#theme' => 'meck_news_header',
      '#title' => $title,
      '#date' => $date,
      '#buttons' => $buttons,
      '#attached' => ['library' => ['meck_news_page/news_page']],
    ];
    $request = $this->requestStack->getCurrentRequest();
    if (($props['show_share'] ?? TRUE) && $request && $this->moduleHandler->moduleExists('meck_event_page')) {
      // The story's own address, else the page's without its query string.
      $url = $story
        ? $story->toUrl('canonical', ['absolute' => TRUE])->toString(TRUE)->getGeneratedUrl()
        : $request->getSchemeAndHttpHost() . $request->getBaseUrl() . $request->getPathInfo();
      $id = 'meck-news-share-' . substr(Crypt::hashBase64($url), 0, 8);
      $build['#share_id'] = $id;
      $build['#share_dialog'] = [
        '#theme' => 'meck_event_share',
        '#share' => ['url' => $url, 'title' => $title, 'id' => $id],
        '#heading' => new TranslatableMarkup('Share this story'),
      ];
      $build['#attached']['library'][] = 'meck_event_page/event_page';
      $build['#cache']['contexts'][] = 'url.path';
      $build['#cache']['contexts'][] = 'url.site';
    }
    return $build;
  }

  /**
   * The news story being shown, or NULL on any other page.
   */
  private function story(): ?NodeInterface {
    $node = ShownPage::get($this->routeMatch);
    return $node?->bundle() === 'meck_news' ? $node : NULL;
  }

  /**
   * The news story body.
   *
   * @param array $props
   *   title, body (HTML), image (src, alt, width, height), image_title and
   *   image_caption.
   */
  public function newsStory(array $props): array {
    $title = trim((string) ($props['title'] ?? ''));
    $html = self::html($props['body'] ?? '');
    $text = static fn(string $piece): array => ['#markup' => Markup::create(NewsStoryBlock::titleFrames($piece, $title))];
    $image = is_array($props['image'] ?? NULL) ? $props['image'] : [];
    $has_image = trim((string) ($image['src'] ?? '')) !== '';
    $story = $this->story();
    $srcset = $has_image ? ContentTwigExtension::srcset((string) $image['src'], (int) ($image['width'] ?? 0)) : '';
    return [
      '#theme' => 'meck_news_story',
      '#news_url' => NewsStoryBlock::newsUrl(),
      '#title' => $title,
      '#body' => $html === '' ? [] : NewsStoryBlock::splitVideos($html, $text, $title, 'canvas:' . Crypt::hashBase64($title)),
      '#image' => $has_image ? [
        '#theme' => 'image',
        '#uri' => (string) $image['src'],
        '#alt' => PhotoAlt::resolve($image, $props),
        '#width' => $image['width'] ?? NULL,
        '#height' => $image['height'] ?? NULL,
        '#attributes' => array_filter([
          'srcset' => $srcset,
          'sizes' => $srcset === '' ? '' : '(min-width: 64em) 33vw, 100vw',
        ]),
      ] : NULL,
      '#image_title' => $has_image ? trim((string) ($props['image_title'] ?? '')) : '',
      '#image_caption' => $has_image ? trim((string) ($props['image_caption'] ?? '')) : '',
      '#gallery' => $story ? (NewsStoryBlock::gallery($story) ?: NULL) : NULL,
      '#attached' => ['library' => ['meck_news_page/news_page']],
      '#cache' => [
        'contexts' => ShownPage::CONTEXTS,
        'tags' => array_merge(['path_alias_list', 'node_list:meck_page'], $story?->getCacheTags() ?? []),
      ],
    ];
  }

  /**
   * The Text component.
   *
   * @param array $props
   *   text (HTML), width, align and background (a palette ref or "none").
   */
  public function text(array $props): array {
    $html = self::html($props['text'] ?? '');
    $cache = (new CacheableMetadata())->addCacheTags(Palette::TAGS);
    if (trim($html) === '') {
      $build = [];
      $cache->applyTo($build);
      return $build;
    }
    $background = (string) ($props['background'] ?? 'none');
    $data = TextData::normalize([
      'bg_color' => $background === 'none' ? '' : $background,
      'width' => (string) ($props['width'] ?? TextData::DEFAULT_WIDTH),
      'align' => (string) ($props['align'] ?? 'left'),
    ]);
    return MeckTextBlock::wrap($data, ['#markup' => Markup::create($html)], $cache);
  }

}
