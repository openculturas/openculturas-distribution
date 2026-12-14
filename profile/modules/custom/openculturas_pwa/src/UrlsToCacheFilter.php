<?php

declare(strict_types=1);

namespace Drupal\openculturas_pwa;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\path_alias\AliasManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Matcher\UrlMatcherInterface;

/**
 * Removes the "URLs to cache" entries that do not exist on the site.
 *
 * The settings form of pwa_service_worker rejects a path that does not
 * exist. This filter uses the same check, so the form accepts every entry
 * that is left: resolve the path alias in the language of the path prefix,
 * then match the route without access checks.
 */
final readonly class UrlsToCacheFilter implements ContainerInjectionInterface {

  use AutowireTrait;

  /**
   * The paths that openculturas_pwa installs as "URLs to cache".
   *
   * The aliases of the "page" nodes in the default content of
   * openculturas_content. That module is optional, so the aliases are copied
   * here. Other content is cached by the "PWA URL Cache" view.
   */
  public const array DEFAULT_URLS = [
    '/en',
    '/en/calendar',
    '/en/locations',
    '/en/magazine',
    '/en/community',
    '/en/legal',
    '/en/categories',
    '/en/privacy',
    '/en/terms',
    '/en/offline',
    '/de',
    '/de/kalender',
    '/de/orte',
    '/de/magazin',
    '/de/community',
    '/de/impressum',
    '/de/kategorien',
    '/de/datenschutz',
    '/de/terms',
    '/de/offline',
  ];

  /**
   * The path of the pwa_service_worker offline page, without language prefix.
   */
  public const string OFFLINE_PATH = '/offline';

  public function __construct(
    private ConfigFactoryInterface $configFactory,
    private AliasManagerInterface $aliasManager,
    #[Autowire(service: 'router.no_access_checks')]
    private UrlMatcherInterface $router,
  ) {
  }

  /**
   * Returns the paths that exist, in their order.
   *
   * @param list<string> $urls
   *   Paths, with or without language prefix.
   *
   * @return list<string>
   *   The paths that exist.
   */
  public function filter(array $urls): array {
    return array_values(array_filter($urls, $this->exists(...)));
  }

  /**
   * Whether a path, with or without language prefix, exists.
   *
   * The front page and the offline page of a language always exist. They
   * are not checked: pwa_service_worker is a dependency of this module and
   * provides the offline route, but Drupal rebuilds the router only after
   * the module installation, so the route can be missing while
   * hook_install() runs.
   */
  public function exists(string $url): bool {
    [$langcode, $path] = $this->splitLanguagePrefix($url);
    if ($langcode !== NULL && in_array($path, ['/', self::OFFLINE_PATH], TRUE)) {
      return TRUE;
    }

    try {
      $this->router->match($this->aliasManager->getPathByAlias($path, $langcode));
      return TRUE;
    }
    catch (\Exception) {
      return FALSE;
    }
  }

  /**
   * Splits a path into the language of its prefix and the rest.
   *
   * @return array{0: string|null, 1: string}
   *   The language code, or NULL if the path has no language prefix, and
   *   the path without the prefix.
   */
  private function splitLanguagePrefix(string $url): array {
    $prefixes = $this->configFactory->get('language.negotiation')->get('url.prefixes');
    foreach (is_array($prefixes) ? $prefixes : [] as $langcode => $prefix) {
      if (!is_string($prefix) || $prefix === '') {
        continue;
      }
      if ($url === '/' . $prefix) {
        return [(string) $langcode, '/'];
      }
      if (str_starts_with($url, '/' . $prefix . '/')) {
        return [(string) $langcode, substr($url, strlen($prefix) + 1)];
      }
    }

    return [NULL, $url];
  }

}
