<?php

declare(strict_types=1);

namespace Drupal\openculturas_pwa\EventSubscriber;

use Drupal\Core\Extension\ProfileExtensionList;
use Drupal\config_devel\Event\ConfigDevelEvents;
use Drupal\config_devel\Event\ConfigDevelSaveEvent;
use Drupal\openculturas_pwa\ProfileConfigAdditions;
use Drupal\user\PermissionHandlerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Exports the profile's config as it is on a site without this module.
 *
 * The profile's config/install is imported before this module is installed,
 * and update hooks import from it on sites that never install this module.
 * It must not contain what openculturas_pwa_install() adds, so config_devel
 * exports of the profile leave out the PWA permission, the PWA Metatag
 * defaults and the PWA block allowlist entries.
 */
final readonly class ConfigDevelSubscriber implements EventSubscriberInterface {

  public function __construct(
    private ProfileExtensionList $profileExtensionList,
    #[Autowire(service: 'user.permissions')]
    private PermissionHandlerInterface $permissionHandler,
    #[Autowire(param: 'install_profile')]
    private string $installProfile,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    if (!class_exists(ConfigDevelEvents::class)) {
      return [];
    }

    return [
      ConfigDevelEvents::SAVE => ['onConfigDevelSave'],
    ];
  }

  /**
   * Removes this module's additions from profile config before it is written.
   */
  public function onConfigDevelSave(ConfigDevelSaveEvent $event): void {
    $fileNames = $event->getFileNames();
    if (!$this->writesToProfile($fileNames)) {
      return;
    }

    $configName = pathinfo((string) reset($fileNames), PATHINFO_FILENAME);
    $data = $event->getData();

    if (in_array($configName, array_map(static fn(string $role): string => 'user.role.' . $role, ProfileConfigAdditions::ROLES), TRUE)) {
      $event->setData($this->withoutPermission($data));
    }
    elseif ($configName === ProfileConfigAdditions::METATAG_GLOBAL) {
      $event->setData($this->withoutMetatagDefaults($data));
    }
    elseif (in_array($configName, $this->blockAllowlistConfigNames(), TRUE)) {
      $event->setData($this->withoutBlockAllowlistEntries($data));
    }
  }

  /**
   * Removes the PWA permission and the module dependency it causes.
   *
   * @param array<string, mixed> $data
   *   The user role config data.
   *
   * @return array<string, mixed>
   *   The data without the permission.
   */
  private function withoutPermission(array $data): array {
    $permissions = is_array($data['permissions'] ?? NULL) ? $data['permissions'] : [];
    $permissions = array_values(array_filter($permissions, static fn(mixed $permission): bool => $permission !== ProfileConfigAdditions::PERMISSION));
    $data['permissions'] = $permissions;

    $allPermissions = $this->permissionHandler->getPermissions();
    $stillProvided = array_any($permissions, static fn(mixed $permission): bool => is_string($permission) && ($allPermissions[$permission]['provider'] ?? NULL) === ProfileConfigAdditions::PERMISSION_PROVIDER);
    if (!$stillProvided && is_array($data['dependencies']['module'] ?? NULL)) {
      $modules = array_values(array_filter($data['dependencies']['module'], static fn(mixed $module): bool => $module !== ProfileConfigAdditions::PERMISSION_PROVIDER));
      if ($modules === []) {
        unset($data['dependencies']['module']);
      }
      else {
        $data['dependencies']['module'] = $modules;
      }
    }

    return $data;
  }

  /**
   * Removes the Metatag defaults that still have this module's value.
   *
   * A tag with a different value was set by a site builder and stays.
   *
   * @param array<string, mixed> $data
   *   The global Metatag defaults config data.
   *
   * @return array<string, mixed>
   *   The data without this module's default tags.
   */
  private function withoutMetatagDefaults(array $data): array {
    if (!is_array($data['tags'] ?? NULL)) {
      return $data;
    }

    foreach (ProfileConfigAdditions::METATAG_DEFAULTS as $key => $value) {
      if (($data['tags'][$key] ?? NULL) === $value) {
        unset($data['tags'][$key]);
      }
    }

    return $data;
  }

  /**
   * Removes this module's block from a block_field allowlist.
   *
   * @param array<string, mixed> $data
   *   The field config data.
   *
   * @return array<string, mixed>
   *   The data without the PWA block category and plugin ID.
   */
  private function withoutBlockAllowlistEntries(array $data): array {
    if (!is_array($data['settings']['selection_settings'] ?? NULL)) {
      return $data;
    }

    $selectionSettings = $data['settings']['selection_settings'];
    if (is_array($selectionSettings['categories'] ?? NULL)) {
      unset($selectionSettings['categories'][ProfileConfigAdditions::BLOCK_CATEGORY]);
    }

    if (is_array($selectionSettings['plugin_ids'] ?? NULL)) {
      unset($selectionSettings['plugin_ids'][ProfileConfigAdditions::BLOCK_PLUGIN_ID]);
    }

    $data['settings']['selection_settings'] = $selectionSettings;
    return $data;
  }

  /**
   * The config names of the fields with a PWA block allowlist entry.
   *
   * @return list<string>
   *   Field config names.
   */
  private function blockAllowlistConfigNames(): array {
    return array_map(
      static fn(array $field): string => 'field.field.' . implode('.', $field),
      ProfileConfigAdditions::BLOCK_ALLOWLIST_FIELDS,
    );
  }

  /**
   * Whether config_devel writes into the profile's config directories.
   *
   * @param array<int, string> $fileNames
   *   The files config_devel writes to.
   */
  private function writesToProfile(array $fileNames): bool {
    $profileConfigPath = $this->profileExtensionList->getPath($this->installProfile) . '/config/';
    return array_any($fileNames, fn(string $fileName): bool => str_starts_with($fileName, $profileConfigPath));
  }

}
