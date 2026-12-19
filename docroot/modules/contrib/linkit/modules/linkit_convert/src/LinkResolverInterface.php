<?php

declare(strict_types=1);

namespace Drupal\linkit_convert;

/**
 * Resolves internal link targets to the entities Linkit can reference.
 */
interface LinkResolverInterface {

  /**
   * Resolves a link target to an entity and a Linkit substitution type.
   *
   * Supported are root-relative paths (e.g. "/node/123"), paths without a
   * leading slash (e.g. "node/123"), URL aliases, paths with a URL language
   * prefix (e.g. "/de/node/123"), paths that include the base path of the
   * site, absolute URLs to this site or one of the local
   * URLs and the URLs of public and private files. Query strings and
   * fragments are ignored for the lookup.
   *
   * @param string $href
   *   The value of the href attribute.
   * @param string|null $langcode
   *   (optional) The language code used to look up URL aliases and
   *   redirects. The language of a URL language prefix takes precedence.
   * @param array $options
   *   (optional) An array with these optional keys:
   *   - local_urls: Additional URLs of this site, besides the one of the
   *     current request: host names (e.g. "www.example.com"), base URLs
   *     (e.g. "https://dev.example.com/drupal/") or base paths (e.g.
   *     "/drupal/").
   *   - redirects: TRUE to follow redirects of the Redirect module. A link to
   *     the source path of a redirect resolves to the redirect's target.
   *
   * @return array{entity: \Drupal\Core\Entity\EntityInterface, substitution: string, href: string|null}|null
   *   The linked entity, the ID of the Linkit substitution plugin to use and,
   *   if the link pointed to a redirect, the new href (the internal path of
   *   the target with the query and fragment of the link). NULL if the link
   *   target is not an entity Linkit can reference.
   */
  public function resolve(string $href, ?string $langcode = NULL, array $options = []): ?array;

}
