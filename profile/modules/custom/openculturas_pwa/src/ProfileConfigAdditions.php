<?php

declare(strict_types=1);

namespace Drupal\openculturas_pwa;

/**
 * What this module adds to config that the installation profile ships.
 *
 * The install hook adds these values, the uninstall hook removes them, and
 * the config_devel subscriber keeps them out of exports into the profile's
 * config directories.
 */
final class ProfileConfigAdditions {

  /**
   * The permission granted to ROLES.
   */
  public const string PERMISSION = 'access pwa';

  /**
   * The roles that get PERMISSION.
   *
   * @var list<string>
   */
  public const array ROLES = ['anonymous', 'authenticated'];

  /**
   * The module that provides PERMISSION.
   */
  public const string PERMISSION_PROVIDER = 'pwa';

  /**
   * Global Metatag defaults, set only where the tag is empty.
   *
   * @var array<string, string>
   */
  public const array METATAG_DEFAULTS = [
    'apple_mobile_web_app_capable' => 'yes',
    'apple_mobile_web_app_status_bar_style' => 'default',
    'apple_mobile_web_app_title' => '[oc_pwa:application_short_name]',
    'theme_color' => '[oc_pwa:theme_color]',
  ];

  /**
   * The block category of this module's blocks.
   */
  public const string BLOCK_CATEGORY = 'PWA';

  /**
   * The plugin ID of the install call-to-action block.
   */
  public const string BLOCK_PLUGIN_ID = 'openculturas_pwa_install_cta';

  /**
   * The block_field fields whose allowlist gets this module's block.
   *
   * @var list<array{0: string, 1: string, 2: string}>
   *   Entity type ID, bundle and field name.
   */
  public const array BLOCK_ALLOWLIST_FIELDS = [
    ['paragraph', 'block', 'field_block_ref'],
    ['block_content', 'system_block_modal', 'field_block_ref'],
  ];

  /**
   * The config name of the global Metatag defaults.
   */
  public const string METATAG_GLOBAL = 'metatag.metatag_defaults.global';

}
