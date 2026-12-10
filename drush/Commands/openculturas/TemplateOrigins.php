<?php

declare(strict_types=1);

namespace Drush\Commands\openculturas;

use Drupal\Core\Extension\ExtensionList;
use Drupal\Core\Theme\Registry;
use Psr\Container\ContainerInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Resolves the origin templates of theme template overrides.
 *
 * The origin of a theme template is the template that the base theme uses for
 * the same theme hook. For a theme hook suggestion that the base theme does not
 * know, the next less specific suggestion is used, down to the base hook
 * (node--event--teaser, node--event, node). A template without an origin is a
 * partial or belongs to a theme hook that the theme defines itself.
 *
 * The accepted state is stored in drush/template-origins.yml.
 */
final readonly class TemplateOrigins {

  public const string LOCK_FILE = __DIR__ . '/../../template-origins.yml';

  private const string TEMPLATE_EXTENSION = '.html.twig';

  public function __construct(
    private ContainerInterface $container,
    private string $appRoot,
  ) {
  }

  public static function create(ContainerInterface $container): self {
    $appRoot = $container->get('kernel')->getAppRoot();
    assert(is_string($appRoot));
    return new self($container, $appRoot);
  }

  /**
   * Returns the installed themes that the OpenCulturas profile provides.
   *
   * @return list<string>
   *   Theme machine names.
   */
  public function defaultThemes(): array {
    $profilePath = $this->extensionList('extension.list.profile')->getPath('openculturas') . '/';
    $themes = [];
    foreach ($this->extensionList('extension.list.theme')->getAllInstalledInfo() as $theme => $information) {
      $path = $this->extensionList('extension.list.theme')->getPath($theme);
      if (str_starts_with($path, $profilePath) && isset($information['base theme'])) {
        $themes[] = $theme;
      }
    }

    sort($themes);
    return $themes;
  }

  /**
   * Returns the current origin of every template of a theme.
   *
   * @return array<string, array{origin: string|null, hash: string|null}>
   *   Origin path (relative to the web root) and SHA-256 hash of its content,
   *   keyed by template path relative to the theme directory.
   */
  public function currentState(string $theme): array {
    $themePath = $this->extensionList('extension.list.theme')->getPath($theme);
    $information = $this->extensionList('extension.list.theme')->getExtensionInfo($theme);
    $baseTheme = $information['base theme'] ?? NULL;
    if (!is_string($baseTheme)) {
      throw new \RuntimeException(sprintf('Theme "%s" has no base theme, so its templates have no origin.', $theme));
    }

    $hooks = $this->registeredTemplateHooks($theme, $themePath);
    $baseRegistry = $this->registry($baseTheme);
    $state = [];
    foreach ($this->templateFiles($themePath) as $template) {
      $origin = isset($hooks[$template]) ? $this->resolveOrigin($hooks[$template], $baseRegistry) : NULL;
      $hash = $origin !== NULL ? $this->hash($origin) : NULL;
      $state[$template] = ['origin' => $origin, 'hash' => $hash];
    }

    ksort($state);
    return $state;
  }

  /**
   * Returns the template file names that occur more than once in a theme.
   *
   * The theme registry finds templates by file name only. Of two templates
   * with the same file name it uses the one that readdir() returns last. That
   * order depends on the file system, so the same code base can use a
   * different template on another machine.
   *
   * @return array<string, list<string>>
   *   Template paths relative to the theme directory, keyed by file name.
   */
  public function duplicateTemplates(string $theme): array {
    $themePath = $this->extensionList('extension.list.theme')->getPath($theme);
    return self::duplicateFileNames($this->templateFiles($themePath));
  }

  /**
   * Groups template paths whose file name occurs more than once.
   *
   * @param list<string> $templates
   *   Template paths.
   *
   * @return array<string, list<string>>
   *   Sorted template paths keyed by file name. Only file names with more than
   *   one path.
   */
  public static function duplicateFileNames(array $templates): array {
    $pathsByFileName = [];
    foreach ($templates as $template) {
      $pathsByFileName[basename($template)][] = $template;
    }

    $duplicates = array_filter($pathsByFileName, static fn(array $paths): bool => count($paths) > 1);
    foreach ($duplicates as &$paths) {
      sort($paths);
    }

    ksort($duplicates);
    return $duplicates;
  }

  /**
   * Returns the SHA-256 hash of a file, or NULL if it does not exist.
   */
  public function hash(string $path): ?string {
    $hash = @hash_file('sha256', $this->appRoot . '/' . $path);
    return $hash === FALSE ? NULL : $hash;
  }

  /**
   * Reads the accepted state of all themes.
   *
   * @return array<string, array<string, array{origin: string|null, hash: string|null}>>
   *   Accepted state keyed by theme.
   */
  public function readLock(): array {
    if (!is_file(self::LOCK_FILE)) {
      return [];
    }

    $lock = Yaml::parseFile(self::LOCK_FILE);
    if (!is_array($lock)) {
      return [];
    }

    /** @var array<string, array<string, array{origin: string|null, hash: string|null}>> $lock */
    return $lock;
  }

  /**
   * Writes the accepted state of all themes.
   *
   * @param array<string, array<string, array{origin: string|null, hash: string|null}>> $lock
   *   Accepted state keyed by theme.
   */
  public function writeLock(array $lock): void {
    ksort($lock);
    foreach ($lock as &$templates) {
      ksort($templates);
    }

    $header = "# Accepted origin templates of the theme template overrides.\n"
      . "# Check: drush openculturas:template-origins:check\n"
      . "# Accept: drush openculturas:template-origins:accept\n";
    file_put_contents(self::LOCK_FILE, $header . Yaml::dump($lock, 3, 2));
  }

  /**
   * Maps template files of the theme to the theme hook they implement.
   *
   * @return array<string, string>
   *   Theme hook keyed by template path relative to the theme directory.
   */
  private function registeredTemplateHooks(string $theme, string $themePath): array {
    $hooks = [];
    foreach ($this->registry($theme) as $information) {
      if (!isset($information['template'], $information['path']) || !str_starts_with($information['path'] . '/', $themePath . '/')) {
        continue;
      }

      $template = substr($information['path'] . '/' . $information['template'] . self::TEMPLATE_EXTENSION, strlen($themePath) + 1);
      // Registry entries of suggestions without an own template point to the
      // base hook template. Derive the hook from the file name instead.
      $hooks[$template] = strtr($information['template'], '-', '_');
    }

    return $hooks;
  }

  /**
   * Finds the base theme template for a theme hook.
   *
   * @param string $hook
   *   Theme hook, possibly a suggestion such as node__event__teaser.
   * @param array<string, array<string, mixed>> $baseRegistry
   *   Theme registry of the base theme.
   *
   * @return string|null
   *   Template path relative to the web root, or NULL if the base theme does
   *   not know the theme hook.
   */
  private function resolveOrigin(string $hook, array $baseRegistry): ?string {
    $candidate = $hook;
    while (TRUE) {
      $information = $baseRegistry[$candidate] ?? [];
      if (isset($information['template'], $information['path']) && is_string($information['template']) && is_string($information['path'])) {
        return $information['path'] . '/' . $information['template'] . self::TEMPLATE_EXTENSION;
      }

      $position = strrpos($candidate, '__');
      if ($position === FALSE) {
        return NULL;
      }

      $candidate = substr($candidate, 0, $position);
    }
  }

  /**
   * Lists the template files of a theme.
   *
   * @return list<string>
   *   Template paths relative to the theme directory.
   */
  private function templateFiles(string $themePath): array {
    $directory = $this->appRoot . '/' . $themePath;
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveCallbackFilterIterator(
        new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS),
        static fn(\SplFileInfo $file): bool => $file->getFilename() !== 'node_modules',
      ),
    );
    $templates = [];
    foreach ($iterator as $file) {
      assert($file instanceof \SplFileInfo);
      if (str_ends_with($file->getFilename(), self::TEMPLATE_EXTENSION)) {
        $templates[] = substr($file->getPathname(), strlen($directory) + 1);
      }
    }

    return $templates;
  }

  /**
   * Builds the theme registry of a specific theme.
   *
   * @return array<string, array<string, mixed>>
   *   Theme registry.
   */
  private function registry(string $theme): array {
    $registry = new Registry(
      $this->appRoot,
      $this->container->get('cache.default'),
      $this->container->get('lock'),
      $this->container->get('module_handler'),
      $this->container->get('theme_handler'),
      $this->container->get('theme.initialization'),
      $this->container->get('cache.bootstrap'),
      $this->container->get('extension.list.module'),
      $this->container->get('kernel'),
      $theme,
      $this->container->get('keyvalue'),
    );
    $registry->setThemeManager($this->container->get('theme.manager'));
    return $registry->get();
  }

  private function extensionList(string $service): ExtensionList {
    $extensionList = $this->container->get($service);
    assert($extensionList instanceof ExtensionList);
    return $extensionList;
  }

}
