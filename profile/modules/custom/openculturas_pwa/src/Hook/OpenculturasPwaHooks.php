<?php

declare(strict_types=1);

namespace Drupal\openculturas_pwa\Hook;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\MemoryCache\MemoryCacheInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Link;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Core\Url;
use Drupal\language\LanguageNegotiatorInterface;
use Drupal\openculturas_custom\GetThemeFaviconsPath;
use Drupal\views\ViewExecutable;
use Drupal\views\Views;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\HttpKernelInterface;

use function is_array;
use function is_file;
use function is_string;

/**
 * PWA manifest hook implementations for openculturas_pwa.
 */
class OpenculturasPwaHooks {

  use StringTranslationTrait;

  /**
   * Memoized result of getViewCacheData().
   *
   * Computed at most once per request.
   *
   * @var array{storage: \Drupal\views\Entity\View|null, rows: array<array{url: string, entity: \Drupal\Core\Entity\EntityInterface|null}>}|null
   */
  private ?array $viewCacheData = NULL;

  /**
   * Constructs a new OpenculturasPwaHooks.
   *
   * @param \Drupal\Core\Theme\ThemeManagerInterface $themeManager
   *   The theme manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The configuration factory.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The Symfony request stack.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   * @param \Symfony\Component\HttpKernel\HttpKernelInterface $httpKernel
   *   The HTTP kernel, used to render pages in-process (see
   *   renderPageHtml()).
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   The language manager, reset before each sub-request (see
   *   renderPageHtml()).
   * @param \Drupal\language\LanguageNegotiatorInterface $languageNegotiator
   *   The language negotiator, re-primed before each sub-request (see
   *   renderPageHtml()).
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user, passed to the language negotiator (see
   *   renderPageHtml()).
   * @param \Drupal\Core\File\FileUrlGeneratorInterface $fileUrlGenerator
   *   The file URL generator, used for the manifest icon URLs.
   * @param \Drupal\Core\Cache\MemoryCache\MemoryCacheInterface $memoryCache
   *   The memory cache, cleared around each sub-request (see
   *   renderPageHtml()).
   */
  public function __construct(
    protected ThemeManagerInterface $themeManager,
    protected ConfigFactoryInterface $configFactory,
    protected RequestStack $requestStack,
    protected ModuleHandlerInterface $moduleHandler,
    protected HttpKernelInterface $httpKernel,
    protected LanguageManagerInterface $languageManager,
    protected LanguageNegotiatorInterface $languageNegotiator,
    protected AccountInterface $currentUser,
    protected FileUrlGeneratorInterface $fileUrlGenerator,
    #[Autowire(service: 'cache.memory')]
    protected MemoryCacheInterface $memoryCache,
  ) {
  }

  /**
   * Implements hook_pwa_manifest_alter().
   *
   * The pwa module has no maskable icon support of its own
   * (see drupal.org/project/pwa/issues/3389498) and falls back to generic
   * placeholder artwork when no icon has been uploaded via its own settings
   * form (pwa.config image_fid). Reuses the active theme's own
   * favicons/site.webmanifest icons instead of duplicating icon curation:
   * themes that ship safe-zone-padded artwork (opcult) already declare
   * "purpose": "maskable" there, while themes that don't (openculturas_base)
   * simply carry over their existing "any" icons unchanged.
   * A site builder's own upload via pwa.config still takes precedence over
   * this fallback.
   */
  #[Hook('pwa_manifest_alter')]
  public function pwaManifestAlter(array &$manifestData): void {
    if (!empty($this->configFactory->get('pwa.config')->get('image_fid'))) {
      return;
    }

    $faviconsPath = GetThemeFaviconsPath::getPathForActiveTheme($this->themeManager->getActiveTheme());
    if ($faviconsPath === NULL) {
      return;
    }

    $manifestFile = \Drupal::root() . '/' . $faviconsPath . '/site.webmanifest';
    if (!is_file($manifestFile)) {
      return;
    }

    $themeManifest = Json::decode((string) file_get_contents($manifestFile));
    $icons = is_array($themeManifest) && is_array($themeManifest['icons'] ?? NULL) ? $themeManifest['icons'] : [];
    if ($icons === []) {
      return;
    }

    foreach ($icons as &$icon) {
      if (is_array($icon) && is_string($icon['src'] ?? NULL)) {
        // Includes the base path, so the icons also resolve on a site that
        // is installed in a subdirectory.
        $icon['src'] = $this->fileUrlGenerator->generateAbsoluteString($faviconsPath . '/' . ltrim($icon['src'], '/'));
      }
    }

    unset($icon);

    $manifestData['icons'] = $icons;
  }

  /**
   * Implements hook_token_info().
   *
   * Exposes pwa.config's own values as tokens, so other configuration can
   * reference them instead of duplicating the same value as a second,
   * independently-maintained literal that can drift out of sync. See
   * formMetatagDefaultsEditFormAlter() below for the motivating case.
   */
  #[Hook('token_info')]
  public function tokenInfo(): array {
    $types = [];
    $types['oc_pwa'] = [
      'name' => $this->t('OpenCulturas - PWA'),
      'description' => $this->t('Tokens exposing values already configured for the installed Progressive Web App manifest.'),
    ];
    $oc_pwa = [];
    $oc_pwa['application_short_name'] = [
      'name' => $this->t('Application short name'),
      'description' => $this->t('The manifest’s own short name (pwa.config), meant for constrained spaces.'),
    ];
    $oc_pwa['theme_color'] = [
      'name' => $this->t('Theme color'),
      'description' => $this->t("The manifest’s own theme color (pwa.config)."),
    ];
    return ['types' => $types, 'tokens' => ['oc_pwa' => $oc_pwa]];
  }

  /**
   * Implements hook_tokens().
   */
  #[Hook('tokens')]
  public function tokens(string $type, array $tokens, array $data, array $options, BubbleableMetadata $bubbleable_metadata): array {
    $replacements = [];
    if ($type !== 'oc_pwa') {
      return $replacements;
    }

    $pwaConfig = $this->configFactory->get('pwa.config');
    $bubbleable_metadata->addCacheableDependency($pwaConfig);

    foreach ($tokens as $name => $original) {
      if ($name === 'application_short_name') {
        $replacements[$original] = (string) $pwaConfig->get('short_name');
      }
      elseif ($name === 'theme_color') {
        $replacements[$original] = (string) $pwaConfig->get('theme_color');
      }
    }

    return $replacements;
  }

  /**
   * Implements hook_form_metatag_defaults_edit_form_alter().
   *
   * The pwa module attaches its own "theme-color" meta tag and manifest
   * <link> unconditionally once "access pwa" is granted
   * (pwa_page_attachments() in pwa.module), independently of anything
   * configured here. If a site builder also fills in the equivalents from
   * Metatag's "mobile"/"apple_mobile" groups, the outcome differs by
   * field:
   * - "Theme Color" collides on the exact same internal attachment key
   *   ("theme_color") pwa.module itself uses for its own tag, so
   *   HtmlResponseAttachmentsProcessor::processHtmlHead()'s keyed
   *   `$head[$key] = $data;` means whichever of the two happens to run
   *   last in that request silently overwrites the other - only one
   *   <meta name="theme-color"> tag survives, and which one depends on
   *   module invocation order, not on anything a site builder controls.
   *   openculturas_pwa_install() pre-fills this field with the
   *   [oc_pwa:theme_color] token (see tokens() above), which resolves from
   *   pwa.config's own "theme_color" - so both sides resolve to that one
   *   value regardless of which one wins the race, as long as the token
   *   stays in place; only replacing it with a literal color here would
   *   reopen the non-determinism.
   * - "Web Manifest" uses a different key ("web_manifest" vs. pwa.module's
   *   own "manifest"), so filling it in produces a second, literal
   *   <link rel="manifest"> tag side by side with pwa.module's own - not
   *   an override, an actual duplicate. There is no legitimate reason to
   *   want two manifest links, so this field is disabled outright instead
   *   of given a value.
   */
  #[Hook('form_metatag_defaults_edit_form_alter')]
  public function formMetatagDefaultsEditFormAlter(array &$form, FormStateInterface $form_state): void {
    $overviewLink = Link::fromTextAndUrl(
      $this->t('PWA overview'),
      Url::fromRoute('openculturas_pwa.settings_overview'),
    )->toString();
    $warning = [
      '#markup' => '<div class="messages messages--warning">' . $this->t('Some of these meta tags are already configured by the installed PWA manifest and Service Worker (see @overview). When in doubt, leave the fields below untouched.', [
        '@overview' => $overviewLink,
      ]) . '</div>',
      '#weight' => -100,
    ];

    if (isset($form['mobile'])) {
      $form['mobile']['oc_pwa_warning'] = $warning;
    }

    if (isset($form['apple_mobile'])) {
      $form['apple_mobile']['oc_pwa_warning'] = $warning;
    }

    if (isset($form['mobile']['web_manifest'])) {
      $form['mobile']['web_manifest']['#disabled'] = TRUE;
      $form['mobile']['web_manifest']['#description'] = $this->t('@original<br>Disabled: pwa.module already attaches its own manifest link under a different key, so filling this in would add a second, duplicate one rather than replacing the first.', [
        '@original' => $form['mobile']['web_manifest']['#description'] ?? '',
      ]);
    }
  }

  /**
   * Implements hook_form_pwa_service_worker_configuration_form_alter().
   *
   * Points site builders to the "PWA URL Cache" view, whose active displays
   * (see cacheUrlsAlter() below) add further URLs to this same cache list at
   * request time - not otherwise visible from this form, since none of it
   * is stored in "urls_to_cache" itself. Also warns against emptying this
   * field entirely: cacheUrlsAssetsAlter()'s own per-page asset precaching
   * rides on the same core alter dispatch as this field's own processing,
   * which core only invokes when this field (or the always-populated
   * "Offline page" default) is non-empty - see cacheUrlsAssetsAlter()'s own
   * docblock.
   */
  #[Hook('form_pwa_service_worker_configuration_form_alter')]
  public function formPwaServiceWorkerConfigurationFormAlter(array &$form, FormStateInterface $form_state): void {
    $urlCacheViewLink = Link::fromTextAndUrl(
      $this->t('PWA URL Cache view'),
      Url::fromRoute('entity.view.edit_form', ['view' => 'pwa_url_cache']),
    )->toString();
    $form['urls_to_cache']['#description'] = $this->t('@original<br>Also fed by the @view_link: its active displays add further content URLs here at request time, on top of whatever is listed above. This list must not be empty.', [
      '@original' => $form['urls_to_cache']['#description'],
      '@view_link' => $urlCacheViewLink,
    ]);
  }

  /**
   * Implements hook_config_schema_info_alter().
   *
   * "dir", "scope", "lang" and "app_id" in pwa.config's own schema
   * (drupal/pwa's, not ours) are typed as a translatable "label" with no
   * translation context of their own - so Locale's automatic config-
   * translation sync (LocaleConfigManager) matches their stored value
   * against the entire, unrelated community interface-translation string
   * table, with nothing to scope that lookup down to "this is a manifest
   * member value, not prose." Confirmed live: a plain module install
   * matched "dir" and "scope" against generic strings and silently stored
   * German overrides that then shipped straight through into the manifest
   * JSON verbatim.
   *
   * Marking them untranslatable outright would be wrong, not just
   * overcautious - and for "dir" specifically, counterproductive: unlike
   * "scope"/"lang"/"app_id", a text direction keyword is exactly the kind
   * of value the community *should* be able to translate correctly, e.g.
   * "ltr" into "rtl" for Hebrew or Arabic on a site that also has a
   * left-to-right language. "dir" gets its own purpose-named context
   * ("reading_direction_indicator", not a generic one) specifically so a
   * community translator can find and populate it correctly - the same
   * reason context strings elsewhere in this codebase
   * ("entity_bundle_name", "field_group_label" -
   * OpenculturasCustomIntegrationHooks::configSchemaInfoAlter()) are named
   * for what they disambiguate, not just given an arbitrary unique string.
   * "scope"/"lang"/"app_id" have no comparable translation of their own to
   * invite - a URL path, a language code, an app identifier are never
   * meaningfully "translated" - so they share one more plainly-defensive
   * context whose only job is keeping them off the generic string table.
   * Either way, a site builder can still open Config Translation's own UI
   * and set a deliberate override by hand - it renders as a plain text
   * field there, not the original settings form's radios/select (see the
   * config_translation module's own FormElement plugins: none of them
   * render a restricted-choice widget, and building one would mean a new
   * plugin class, duplicating these options a second time with no
   * schema-level source to read them from - not attempted here).
   */
  #[Hook('config_schema_info_alter')]
  public function configSchemaInfoAlter(array &$definitions): void {
    if (isset($definitions['pwa.config']['mapping']['dir'])) {
      $definitions['pwa.config']['mapping']['dir']['translation context'] = 'reading_direction_indicator';
    }

    foreach (['scope', 'lang', 'app_id'] as $key) {
      if (isset($definitions['pwa.config']['mapping'][$key])) {
        $definitions['pwa.config']['mapping'][$key]['translation context'] = 'manifest_protocol_value';
      }
    }
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'openculturas_pwa_install_cta' => [
        'variables' => [
          'android_intro_text' => NULL,
          'android_button_text' => NULL,
          'ios_intro_text' => NULL,
        ],
      ],
    ];
  }

  /**
   * Implements hook_pwa_service_worker_cache_urls_alter().
   *
   * Feeds the "PWA URL Cache" view's displays into the service worker's
   * precache list. Displays are auto-discovered, not hardcoded: any display
   * on this view (other than "default", which is never executed directly)
   * that has a field named "view_node" is read, so a site builder can add a
   * new display - e.g. by duplicating an existing one and changing its
   * filters - without a developer having to touch this module. A display
   * opts in to actually producing URLs via its own "kill filter" (a
   * deliberately-impossible filter, e.g. "Content: ID" is less than 0, whose
   * admin label tells a site owner to delete it to activate the display);
   * this hook doesn't know or care about that, it just reads whatever rows
   * come back. See the view's own "Administrative comment" (on its default
   * display) for the "view_node" field-name convention this relies on.
   */
  #[Hook('pwa_service_worker_cache_urls_alter')]
  public function cacheUrlsAlter(array &$cacheUrls, CacheableMetadata &$cacheableMetadata): void {
    $data = $this->getViewCacheData();
    if ($data['storage'] !== NULL) {
      $cacheableMetadata->addCacheableDependency($data['storage']);
    }

    foreach ($data['rows'] as $row) {
      $cacheUrls[] = $row['url'];
      if ($row['entity'] !== NULL) {
        $cacheableMetadata->addCacheableDependency($row['entity']);
      }
    }
  }

  /**
   * Implements hook_pwa_service_worker_cache_urls_assets_alter().
   *
   * The core controller's own per-page asset extraction
   * (ServiceWorkerController::fetchOfflinePageResources()) only ever runs
   * against the admin-entered "URLs to cache" list, not the pages this
   * module adds via cacheUrlsAlter() above - so without this, none of the
   * view's pages would get their own CSS/JS/image assets precached at all.
   * That core method is itself only ever invoked if "URLs to cache on
   * install" (plus the always-populated "Offline page" default) is
   * non-empty - this hook rides on that same core alter dispatch, so an
   * administrator who empties both fields would silently stop this, too.
   * formPwaServiceWorkerConfigurationFormAlter() below documents the
   * constraint on the form itself rather than working around it here.
   *
   * Deliberately does not call that method: it fetches each page over a real
   * HTTP round-trip back to the site's own public address, which - proven
   * by reproducing it directly against this very PHP-FPM pool - can
   * deadlock. The handling worker occupies one of a small, fixed pool of
   * workers while it waits on its own self-request, which needs a second
   * worker from that same pool to actually render the page; if the pool
   * has no spare worker at that moment, neither request can ever finish.
   * More pages in this list (which, by design, grows over time) means more
   * chances to hit that condition. renderPageHtml() below sidesteps it
   * entirely by rendering each page in-process via the HTTP kernel, the
   * same pattern core itself uses for this kind of internal re-render (see
   * e.g. CommentController::commentPermalink()) - no network round-trip, no
   * second worker ever needed.
   */
  #[Hook('pwa_service_worker_cache_urls_assets_alter')]
  public function cacheUrlsAssetsAlter(array &$resources): void {
    try {
      foreach ($this->getViewCacheData()['rows'] as $row) {
        $html = $this->renderPageHtml($row['url']);
        if ($html === NULL) {
          continue;
        }

        foreach ($this->extractPageAssets($html, $row['url']) as $resource) {
          $resources[] = $resource;
        }
      }
    }
    finally {
      // Leaves the language manager pointed at whatever the last
      // sub-request happened to negotiate otherwise - reset it so the rest
      // of this same (outer) request re-negotiates fresh against its own
      // path next time something asks.
      $this->languageManager->reset();
      // Same reasoning as renderPageHtml()'s own reset below, for whatever
      // memory cache state the last sub-request left behind for the rest of
      // this outer request.
      $this->memoryCache->deleteAll();
    }
  }

  /**
   * Renders a path in-process, as the current user sees it.
   *
   * Core's AuthenticationSubscriber authenticates only the main request, so
   * the sub-request keeps the current user of the parent request. The asset
   * list therefore contains the assets that this user gets, for example
   * toolbar assets for an editor. The list contains asset URLs only, and no
   * page content. The pwa module's own fetchOfflinePageResources() uses an
   * HTTP client without cookies and thus collects the anonymous assets.
   *
   * The sub-request has no session: core's Session middleware adds a session
   * to the main request only. The HTTP kernel converts every throwable during
   * the render into an error response (Drupal enables handleAllThrowables in
   * the http_kernel.basic service), and core logs it. A page without a 200
   * response is skipped.
   *
   * Resolves $path against the site's own scheme and host (from the current
   * master request) rather than letting Request::create() default it to
   * "localhost": sites that set $settings['trusted_host_patterns'] (a
   * recommended hardening step) reject "localhost" as an untrusted host,
   * which would otherwise make every sub-request fail with HTTP 400 and
   * return no assets for every page - confirmed by this app's own trusted-host
   * config in settings.ddev.php using a wildcard, which papers over exactly
   * this on this dev site.
   *
   * Also re-primes language negotiation first: Drupal only re-negotiates the
   * active language for the main request (see
   * LanguageRequestSubscriber::onKernelRequestLanguage()'s own
   * isMainRequest() guard, which core never lifts for sub-requests), and two
   * separate caches then paper over every sub-request after that - the
   * language manager's own per-type cache (cleared by
   * LanguageManagerInterface::reset()), and LanguageNegotiator's own
   * internal per-method cache *and* its negotiation loop being gated on its
   * $currentUser property ever having been set at all
   * (LanguageNegotiator::initializeType() silently falls back to the site's
   * default language whenever that's empty, regardless of path - which it
   * silently is here, since nothing before this ever calls
   * LanguageNegotiator::setCurrentUser() for this request). Confirmed
   * directly: resetting the manager alone still 404s a `/de/...` row
   * whenever it's the first sub-request issued in the process; adding
   * setCurrentUser() (which also resets the negotiator's own cache) fixes
   * it in every order tried, rendering `<html lang="de">` correctly.
   */
  private function renderPageHtml(string $path): ?string {
    $baseUrl = $this->requestStack->getCurrentRequest()?->getSchemeAndHttpHost() ?? '';
    $request = Request::create($baseUrl . $path, 'GET');
    $request->headers->set('Accept', 'text/html');

    $this->languageManager->reset();
    $this->languageNegotiator->setCurrentUser($this->currentUser);

    // A sub-request shares the master request's PHP process and service
    // container, so it sees every memory cache entry of the master request
    // and of the sub-requests before it. Confirmed live:
    // CurrentEntityHelper::get_current_page_entity() (keyed on the memory
    // cache entry CurrentEntityHelper::CACHE_ID) kept returning the first
    // node rendered in this loop while rendering every later one, baking
    // that first node's title block into every other page's cached
    // response. Clear the whole memory cache (not just that one key) as a
    // blanket guard against the same class of leak from caches nobody's
    // found yet.
    $this->memoryCache->deleteAll();

    $response = $this->httpKernel->handle($request, HttpKernelInterface::SUB_REQUEST);

    if ($response->getStatusCode() !== 200) {
      return NULL;
    }

    $content = $response->getContent();
    return $content !== FALSE ? $content : NULL;
  }

  /**
   * Extracts a page's CSS/JS/image asset URLs from its rendered HTML.
   *
   * Mirrors ServiceWorkerController::fetchOfflinePageResources()'s own
   * extraction exactly (same four queries, same inline-style regex), so
   * existing hook_pwa_service_worker_cache_urls_assets_page_alter()
   * implementations elsewhere keep working unchanged against this $xpath.
   */
  private function extractPageAssets(string $html, string $page): array {
    $pageResources = [];

    $dom = new \DOMDocument();
    @$dom->loadHTML($html);
    $xpath = new \DOMXPath($dom);

    foreach ($this->queryElements($xpath, '//script[@src]') as $script) {
      $pageResources[] = $script->getAttribute('src');
    }

    foreach ($this->queryElements($xpath, '//link[@rel="stylesheet"][@href]') as $stylesheet) {
      $pageResources[] = $stylesheet->getAttribute('href');
    }

    foreach ($this->queryElements($xpath, '//style[@media="all" or @media="screen"]') as $style) {
      preg_match_all(
        "#(/(\S*?\.\S*?))(\s|\;|\)|\]|\[|\{|\}|,|\"|'|:|\<|$|\.\s)#i",
        ' ' . $style->textContent,
        $matches
      );
      $pageResources = array_merge($pageResources, $matches[0]);
    }

    foreach ($this->queryElements($xpath, '//img[@src]') as $image) {
      $pageResources[] = $image->getAttribute('src');
    }

    $this->moduleHandler->alter('pwa_service_worker_cache_urls_assets_page', $pageResources, $page, $xpath);
    $this->themeManager->alter('pwa_service_worker_cache_urls_assets_page', $pageResources, $page, $xpath);

    return $pageResources;
  }

  /**
   * Runs an xpath query, returning only its element nodes.
   *
   * @return \DOMElement[]
   *   The matched element nodes, excluding any non-element node type.
   */
  private function queryElements(\DOMXPath $xpath, string $expression): array {
    $result = $xpath->query($expression);
    if ($result === FALSE) {
      return [];
    }

    return array_values(array_filter(iterator_to_array($result), static fn (\DOMNode|\DOMNameSpaceNode $node): bool => $node instanceof \DOMElement));
  }

  /**
   * Every URL from the "PWA URL Cache" view's active displays, loaded once.
   *
   * CacheUrlsAlter() and cacheUrlsAssetsAlter() both need this same data on
   * every service-worker-file build, and the latter renders every one of
   * these pages in full - so this is computed at most once per request
   * (both hooks fire within the same one) rather than re-running the view,
   * reloading it per display, and re-rendering every page twice over.
   *
   * @return array{storage: \Drupal\views\Entity\View|null, rows: array<array{url: string, entity: \Drupal\Core\Entity\EntityInterface|null}>}
   *   The view's own storage entity (or NULL if the view is missing or
   *   disabled), and every row collected from its active displays.
   */
  private function getViewCacheData(): array {
    if ($this->viewCacheData !== NULL) {
      return $this->viewCacheData;
    }

    $rows = [];
    $storage = NULL;

    $view = Views::getView('pwa_url_cache');
    // Views::getView() returning non-NULL does not mean the view is
    // enabled - status() is only checked in ViewExecutable::access(), which
    // this headless call path never goes through.
    if ($view !== NULL && $view->storage->status()) {
      $storage = $view->storage;
      foreach (array_keys($view->storage->get('display')) as $displayId) {
        if ((string) $displayId !== 'default') {
          $this->collectRowsFromDisplay($view, (string) $displayId, $rows);
        }
      }
    }

    return $this->viewCacheData = ['storage' => $storage, 'rows' => $rows];
  }

  /**
   * Reads one display's "view_node" field into $rows, if it has one.
   *
   * Takes the already-loaded $view rather than loading its own copy per
   * display: ViewExecutable::destroy() resets execution state between runs
   * without invalidating the instance, which is exactly what repeated
   * execution of one loaded view is for.
   */
  private function collectRowsFromDisplay(ViewExecutable $view, string $displayId, array &$rows): void {
    $view->setDisplay($displayId);
    if (!$view->display_handler->isEnabled() || !isset($view->getHandlers('field', $displayId)['view_node'])) {
      return;
    }

    $view->preExecute();
    $view->execute($displayId);

    foreach ($view->result as $index => $row) {
      $url = $this->extractUrl((string) $view->style_plugin->getField($index, 'view_node'));
      if ($url !== NULL) {
        $rows[] = ['url' => $url, 'entity' => $row->_entity];
      }
    }

    $view->destroy();
  }

  /**
   * Extracts the plain URL from a rendered "view_node" field.
   *
   * Covers both shapes the "view_node" field convention can take: a bare
   * path string from "Content: Link to content" with "Output the URL as
   * text" (most displays), or an anchor tag from a field whose own
   * path/text rewrite embeds per-row tokens (the calendar display's
   * per-occurrence date_delta link, which repeats its own href as the link
   * text rather than a node title).
   *
   * The text output needs no html_entity_decode(): Drupal URL-encodes the
   * path, so an alias "/a&b" is output as "/a%26b", without HTML entities.
   * Only the href attribute contains entities such as "&amp;".
   */
  private function extractUrl(string $rendered): ?string {
    if (preg_match('/href="([^"]*)"/', $rendered, $matches) === 1) {
      return html_entity_decode($matches[1]);
    }

    $url = trim(strip_tags($rendered));
    return $url !== '' ? $url : NULL;
  }

}
