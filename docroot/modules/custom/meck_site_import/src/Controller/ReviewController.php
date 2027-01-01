<?php

declare(strict_types=1);

namespace Drupal\meck_site_import\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\meck_site_import\LivePage;
use Drupal\meck_site_import\Source;
use Drupal\meck_site_import\Store;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The review screen: sites, pages, and the copied live page.
 */
final class ReviewController extends ControllerBase {

  public function __construct(private readonly Store $store) {}

  public static function create(ContainerInterface $container): self {
    return new self($container->get('meck_site_import.store'));
  }

  /**
   * The sites brought over so far.
   */
  public function sites(): array {
    $rows = [];
    foreach ($this->store->counts() as $site => $n) {
      $all = array_sum($n);
      $rows[] = [
        Link::createFromRoute('/' . $site, 'meck_site_import.site', ['site' => $site]),
        $all,
        $n[Store::APPROVED] ?? 0,
        $n[Store::WORK] ?? 0,
        $n[Store::NEW] ?? 0,
      ];
    }
    return [
      '#cache' => ['max-age' => 0],
      'intro' => ['#markup' => '<p>' . $this->t('One site comes over at a time. The next one waits until every page here is approved.') . '</p>'],
      'sites' => [
        '#type' => 'table',
        '#header' => [$this->t('Site'), $this->t('Pages'), $this->t('Approved'), $this->t('Needs work'), $this->t('To review')],
        '#rows' => $rows,
        '#empty' => $this->t('No site has been brought over yet.'),
      ],
    ];
  }

  public function siteTitle(string $site): string {
    return (string) $this->t('Live pages to approve: /@site', ['@site' => $site]);
  }

  /**
   * The pages of a site, and what each kind of component became.
   */
  public function site(string $site): array {
    $pages = $this->store->pages($site);
    if ($pages === []) {
      throw new NotFoundHttpException();
    }
    $rows = [];
    $kinds = [];
    $counts = array_fill_keys(array_keys(Store::LABELS), 0);
    foreach ($pages as $old_nid => $p) {
      $counts[$p['status']]++;
      $look = count($p['notes']) + count($p['missing']);
      $rows[] = [
        'data' => [
          Link::createFromRoute($p['title'], 'meck_site_import.page', ['site' => $site, 'page' => $old_nid]),
          $p['path'],
          ['data' => ['#markup' => '<span class="msi-state msi-state--' . $p['status'] . '">' . $this->t(Store::LABELS[$p['status']]) . '</span>']],
          $look ?: '',
          (string) $p['comment'],
        ],
      ];
      foreach ($p['map'] as $m) {
        $new = $m['new'] !== '' ? $m['new'] : (string) $this->t('Left out');
        $kinds[$m['old']][$new] = ($kinds[$m['old']][$new] ?? 0) + 1;
      }
    }
    ksort($kinds);
    $became = [];
    foreach ($kinds as $old => $news) {
      arsort($news);
      foreach ($news as $new => $n) {
        $became[] = [$old, $new, $n];
      }
    }
    return [
      '#attached' => ['library' => ['meck_site_import/review']],
      '#cache' => ['max-age' => 0],
      'progress' => ['#markup' => '<p>' . $this->t('@done of @all pages approved. @work need work.', ['@done' => $counts[Store::APPROVED], '@all' => count($pages), '@work' => $counts[Store::WORK]]) . '</p>'],
      'pages' => [
        '#type' => 'table',
        '#caption' => $this->t('Pages'),
        '#header' => [$this->t('Page'), $this->t('New address'), $this->t('Review'), $this->t('Things to check'), $this->t('Comment')],
        '#rows' => $rows,
      ],
      'kinds' => [
        '#type' => 'table',
        '#caption' => $this->t('What each old component became'),
        '#header' => [$this->t('On the live site'), $this->t('On the new site'), $this->t('How many')],
        '#rows' => $became,
      ],
    ];
  }

  public function pageTitle(string $site, int $page): string {
    return (string) ($this->store->page($site, $page)['title'] ?? $this->t('Page'));
  }

  /**
   * The copied live page. No script runs in it.
   */
  public function live(string $site, int $page): Response {
    $source = $this->source($site);
    $html = $source->html($page);
    if ($html === NULL) {
      throw new NotFoundHttpException();
    }
    $css = static fn(string $path): string => Url::fromRoute('meck_site_import.css', ['site' => $site, 'name' => md5($path)], ['absolute' => TRUE])->toString();
    return $this->safe(LivePage::html($html, $source->host, $css), 'text/html');
  }

  /**
   * One of the copied stylesheets.
   */
  public function css(string $site, string $name): Response {
    $source = $this->source($site);
    $css = $source->css($name);
    if ($css === NULL) {
      throw new NotFoundHttpException();
    }
    return $this->safe(LivePage::css($css, $source->cssPath($name), $source->host), 'text/css');
  }

  private function source(string $site): Source {
    try {
      return Source::load($site);
    }
    catch (\RuntimeException) {
      throw new NotFoundHttpException();
    }
  }

  private function safe(string $body, string $type): Response {
    return new Response($body, 200, [
      'Content-Type' => "$type; charset=utf-8",
      'Content-Security-Policy' => "script-src 'none'; object-src 'none'; frame-src 'none'; form-action 'none'; frame-ancestors 'self'",
      'X-Robots-Tag' => 'noindex',
      'X-Content-Type-Options' => 'nosniff',
      'Cache-Control' => 'private, no-store',
    ]);
  }

}
