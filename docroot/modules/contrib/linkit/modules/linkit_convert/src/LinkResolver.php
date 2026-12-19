<?php

declare(strict_types=1);

namespace Drupal\linkit_convert;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Path\PathValidatorInterface;
use Drupal\Core\StreamWrapper\PublicStream;
use Drupal\file\FileInterface;
use Drupal\linkit\SubstitutionManagerInterface;
use Drupal\path_alias\AliasManagerInterface;
use Drupal\redirect\Entity\Redirect;
use Drupal\redirect\Exception\RedirectLoopException;
use Drupal\redirect\RedirectRepository;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Resolves internal link targets to the entities Linkit can reference.
 */
class LinkResolver implements LinkResolverInterface {

  /**
   * A source path without redirect, used to reset the redirect repository.
   */
  protected const REDIRECT_RESET_PATH = 'linkit-convert-no-redirect';

  /**
   * The redirects found for source paths, keyed by path, query and language.
   *
   * @var array<string, \Drupal\redirect\Entity\Redirect|null>
   */
  protected array $redirects = [];

  /**
   * Constructs a LinkResolver object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Path\PathValidatorInterface $pathValidator
   *   The path validator.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   * @param \Drupal\Core\File\FileUrlGeneratorInterface $fileUrlGenerator
   *   The file URL generator.
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   The language manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\path_alias\AliasManagerInterface|null $aliasManager
   *   The alias manager, if the Path alias module is installed.
   * @param \Drupal\redirect\RedirectRepository|null $redirectRepository
   *   The redirect repository, if the Redirect module is installed.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected PathValidatorInterface $pathValidator,
    protected RequestStack $requestStack,
    protected ModuleHandlerInterface $moduleHandler,
    protected FileUrlGeneratorInterface $fileUrlGenerator,
    protected LanguageManagerInterface $languageManager,
    protected ConfigFactoryInterface $configFactory,
    protected ?AliasManagerInterface $aliasManager = NULL,
    protected ?RedirectRepository $redirectRepository = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function resolve(string $href, ?string $langcode = NULL, array $options = []): ?array {
    $href = trim($href);
    $path = $this->getInternalPath($href, $options['local_urls'] ?? []);
    if ($path !== NULL) {
      // A language prefix selects the language of the URL alias and redirect,
      // like it does for a request to the path.
      [$path, $prefixLangcode] = $this->stripLanguagePrefix($path);
      $langcode = $prefixLangcode ?? $langcode;
    }
    // The front page is linked on purpose and is not converted, even if it
    // shows an entity.
    if ($path === NULL || $path === '/') {
      return NULL;
    }

    // A redirect takes precedence, because visitors following the link are
    // redirected to its target.
    if (!empty($options['redirects']) && $this->redirectRepository) {
      $resolved = $this->resolveRedirect($href, $path, $langcode, $options);
      if ($resolved) {
        return $resolved;
      }
    }

    $entity = $this->resolvePath($path, $langcode);
    if (!$entity) {
      return NULL;
    }
    return [
      'entity' => $entity,
      'substitution' => $entity instanceof FileInterface ? 'file' : SubstitutionManagerInterface::DEFAULT_SUBSTITUTION,
      'href' => NULL,
    ];
  }

  /**
   * Resolves an internal path to an entity.
   *
   * @param string $path
   *   The path, starting with a slash and without the base path of the site.
   * @param string|null $langcode
   *   The language code used to look up URL aliases.
   *
   * @return \Drupal\Core\Entity\EntityInterface|null
   *   The entity, or NULL if the path is not the URL of an entity.
   */
  protected function resolvePath(string $path, ?string $langcode): ?EntityInterface {
    if ($file = $this->resolveFile($path)) {
      return $file;
    }

    if ($this->aliasManager) {
      $path = $this->aliasManager->getPathByAlias($path, $langcode);
    }

    $url = $this->pathValidator->getUrlIfValidWithoutAccessCheck($path);
    if (!$url || !$url->isRouted()) {
      return NULL;
    }
    if (!preg_match('/^entity\.([a-z0-9_]+)\.canonical$/', $url->getRouteName(), $matches)) {
      return NULL;
    }
    $entityTypeId = $matches[1];
    $parameters = $url->getRouteParameters();
    if (!isset($parameters[$entityTypeId])) {
      return NULL;
    }
    return $this->loadEntity($entityTypeId, $parameters[$entityTypeId]);
  }

  /**
   * Resolves a link to the source path of a redirect to the redirect target.
   *
   * @param string $href
   *   The value of the href attribute.
   * @param string $path
   *   The internal path of the link.
   * @param string|null $langcode
   *   The language code used to look up the redirect.
   * @param array $options
   *   The options, see ::resolve().
   *
   * @return array|null
   *   The resolved link, see ::resolve(), or NULL if there is no redirect to
   *   an entity.
   */
  protected function resolveRedirect(string $href, string $path, ?string $langcode, array $options): ?array {
    parse_str((string) parse_url($href, PHP_URL_QUERY), $query);
    $redirectLangcode = $langcode ?? LanguageInterface::LANGCODE_NOT_SPECIFIED;
    // Like the Redirect module, ignore trailing slashes.
    $sourcePath = rtrim($path, '/');
    $key = $sourcePath . '?' . http_build_query($query) . '|' . $redirectLangcode;
    // Each source is only looked up once, which is faster for content with
    // many links to the same path.
    if (!array_key_exists($key, $this->redirects)) {
      $this->redirects[$key] = $this->findRedirect($sourcePath, $query, $redirectLangcode);
    }
    $redirect = $this->redirects[$key];
    if (!$redirect instanceof Redirect) {
      return NULL;
    }

    $uri = $redirect->getRedirect()['uri'] ?? '';
    $entity = NULL;
    if (preg_match('/^entity:([a-z0-9_]+)\/(.+)$/', $uri, $matches)) {
      $entity = $this->loadEntity($matches[1], $matches[2]);
    }
    elseif (str_starts_with($uri, 'internal:') || str_starts_with($uri, 'base:')) {
      $targetPath = $this->getInternalPath(substr($uri, strpos($uri, ':') + 1), []);
      $entity = $targetPath !== NULL && $targetPath !== '/' ? $this->resolvePath($targetPath, $langcode) : NULL;
    }
    elseif (preg_match('/^https?:\/\//i', $uri)) {
      $targetPath = $this->getInternalPath($uri, $options['local_urls'] ?? []);
      $entity = $targetPath !== NULL && $targetPath !== '/' ? $this->resolvePath($targetPath, $langcode) : NULL;
    }
    if (!$entity) {
      return NULL;
    }

    $isFile = $entity instanceof FileInterface;
    // Like links inserted with Linkit, the new href is the internal path of
    // the target, without URL alias.
    $newHref = $isFile
      ? $this->fileUrlGenerator->generateString($entity->getFileUri())
      : $entity->toUrl('canonical', ['path_processing' => FALSE])->toString();
    $parts = parse_url($href);
    if (isset($parts['query'])) {
      $newHref .= '?' . $parts['query'];
    }
    if (isset($parts['fragment'])) {
      $newHref .= '#' . $parts['fragment'];
    }

    return [
      'entity' => $entity,
      'substitution' => $isFile ? 'file' : SubstitutionManagerInterface::DEFAULT_SUBSTITUTION,
      'href' => $newHref,
    ];
  }

  /**
   * Finds the redirect for a source path.
   *
   * The redirect repository keeps the IDs of the redirects it found, to detect
   * loops. Up to Redirect 8.x-1.13, some lookups don't reset them, so finding
   * the same redirect again (e.g. for a second link to it) reports a loop. See
   * https://www.drupal.org/node/3587786. A lookup without a result resets
   * them, so after a loop is reported, they are reset and the lookup is
   * repeated once. A real loop is reported again.
   *
   * @param string $sourcePath
   *   The source path.
   * @param array $query
   *   The query parameters of the link.
   * @param string $langcode
   *   The language code.
   *
   * @return \Drupal\redirect\Entity\Redirect|null
   *   The redirect, or NULL if there is none or the redirects form a loop.
   */
  protected function findRedirect(string $sourcePath, array $query, string $langcode): ?Redirect {
    for ($attempt = 0; $attempt < 2; $attempt++) {
      try {
        return $this->redirectRepository->findMatchingRedirect($sourcePath, $query, $langcode);
      }
      catch (RedirectLoopException) {
        $this->redirectRepository->findMatchingRedirect(static::REDIRECT_RESET_PATH);
      }
    }
    return NULL;
  }

  /**
   * Loads a content entity with a UUID.
   *
   * @param string $entityTypeId
   *   The entity type ID.
   * @param int|string $id
   *   The entity ID.
   *
   * @return \Drupal\Core\Entity\ContentEntityInterface|null
   *   The entity, or NULL if it doesn't exist or isn't a content entity.
   */
  protected function loadEntity(string $entityTypeId, int|string $id): ?ContentEntityInterface {
    if (!$this->entityTypeManager->hasDefinition($entityTypeId)) {
      return NULL;
    }
    $entity = $this->entityTypeManager->getStorage($entityTypeId)->load($id);
    return $entity instanceof ContentEntityInterface && $entity->uuid() ? $entity : NULL;
  }

  /**
   * Returns the decoded path of an internal link target.
   *
   * @param string $href
   *   The value of the href attribute.
   * @param string[] $localUrls
   *   Additional URLs of this site: host names (e.g. "www.example.com"),
   *   base URLs (e.g. "https://dev.example.com/drupal/") or base paths (e.g.
   *   "/drupal/").
   *
   * @return string|null
   *   The path, starting with a slash and without the base path of the site,
   *   or NULL if the link target is not internal.
   */
  protected function getInternalPath(string $href, array $localUrls): ?string {
    if ($href === '' || str_starts_with($href, '#') || str_starts_with($href, '?')) {
      return NULL;
    }
    $parts = parse_url($href);
    if ($parts === FALSE) {
      return NULL;
    }
    $isAbsolute = isset($parts['scheme']) || isset($parts['host']);
    if (isset($parts['scheme']) && !in_array(strtolower($parts['scheme']), ['http', 'https'], TRUE)) {
      return NULL;
    }
    if ($isAbsolute && !isset($parts['host'])) {
      return NULL;
    }

    $path = rawurldecode($parts['path'] ?? '');
    // Paths without a leading slash, like "node/123" from older content, are
    // treated as relative to the root of the site.
    if (!str_starts_with($path, '/')) {
      $path = '/' . $path;
    }

    // Find the longest matching base path of a local URL with the same host
    // (or any base path for relative links).
    $basePath = NULL;
    foreach ($this->getLocalUrls($localUrls) as [$host, $localBasePath]) {
      if ($isAbsolute && ($host === NULL || $host !== strtolower($parts['host']))) {
        continue;
      }
      if (!$isAbsolute && $host !== NULL && $localBasePath === '') {
        continue;
      }
      if ($localBasePath === '' || $path === $localBasePath || str_starts_with($path, $localBasePath . '/')) {
        if ($basePath === NULL || strlen($localBasePath) > strlen($basePath)) {
          $basePath = $localBasePath;
        }
      }
    }
    if ($basePath === NULL) {
      return $isAbsolute ? NULL : $path;
    }
    $path = substr($path, strlen($basePath));
    return $path === '' || $path === FALSE ? '/' : $path;
  }

  /**
   * Removes the URL language prefix from a path.
   *
   * @param string $path
   *   The path, starting with a slash and without the base path of the site.
   *
   * @return array{0: string, 1: string|null}
   *   The path without the language prefix, and the code of the language of
   *   the prefix, or NULL if the path has no language prefix.
   */
  protected function stripLanguagePrefix(string $path): array {
    if (!$this->languageManager->isMultilingual()) {
      return [$path, NULL];
    }
    // Like the language path processor, only use the prefixes if the URL
    // detection method is enabled for a language type.
    $types = $this->configFactory->get('language.types');
    $urlEnabled = FALSE;
    foreach ($types->get('configurable') ?? [] as $type) {
      if (isset($types->get('negotiation.' . $type . '.enabled')['language-url'])) {
        $urlEnabled = TRUE;
        break;
      }
    }
    $config = $this->configFactory->get('language.negotiation');
    if (!$urlEnabled || ($config->get('url.source') ?? 'path_prefix') !== 'path_prefix') {
      return [$path, NULL];
    }
    $prefixes = $config->get('url.prefixes') ?? [];
    $languages = $this->languageManager->getLanguages();
    [, $firstSegment] = explode('/', $path, 3) + [1 => ''];
    foreach ($prefixes as $langcode => $prefix) {
      if ($prefix !== '' && $prefix === $firstSegment && isset($languages[$langcode])) {
        $path = substr($path, strlen('/' . $prefix));
        return [$path === '' ? '/' : $path, (string) $langcode];
      }
    }
    return [$path, NULL];
  }

  /**
   * Returns the host names and base paths of this site.
   *
   * @param string[] $localUrls
   *   Additional URLs of this site, see ::getInternalPath().
   *
   * @return list<array{0: string|null, 1: string}>
   *   Pairs of lowercase host name (NULL for base paths without host) and
   *   base path without trailing slash.
   */
  protected function getLocalUrls(array $localUrls): array {
    $result = [];
    $request = $this->requestStack->getCurrentRequest();
    if ($request) {
      $result[] = [strtolower($request->getHost()), rtrim($request->getBasePath(), '/')];
    }
    foreach ($localUrls as $localUrl) {
      $localUrl = trim((string) $localUrl);
      if ($localUrl === '') {
        continue;
      }
      // Host names without scheme, e.g. "www.example.com/drupal".
      if (!str_starts_with($localUrl, '/') && !preg_match('/^[a-z][a-z0-9+.-]*:\/\//i', $localUrl)) {
        $localUrl = '//' . $localUrl;
      }
      $parts = parse_url($localUrl);
      if ($parts === FALSE) {
        continue;
      }
      $result[] = [
        isset($parts['host']) ? strtolower($parts['host']) : NULL,
        rtrim($parts['path'] ?? '', '/'),
      ];
    }
    return $result;
  }

  /**
   * Loads the file entity a public or private file URL points to.
   *
   * @param string $path
   *   The path, without the base path of the site.
   *
   * @return \Drupal\Core\Entity\EntityInterface|null
   *   The file entity, or NULL if the path is not the URL of a managed file.
   */
  protected function resolveFile(string $path): ?EntityInterface {
    if (!$this->moduleHandler->moduleExists('file')) {
      return NULL;
    }

    $uri = NULL;
    $publicPath = '/' . trim(PublicStream::basePath(), '/') . '/';
    if (str_starts_with($path, $publicPath)) {
      $uri = 'public://' . substr($path, strlen($publicPath));
    }
    elseif (str_starts_with($path, '/system/files/')) {
      $uri = 'private://' . substr($path, strlen('/system/files/'));
    }
    if ($uri === NULL) {
      return NULL;
    }

    $files = $this->entityTypeManager->getStorage('file')->loadByProperties(['uri' => $uri]);
    return $files ? reset($files) : NULL;
  }

}
