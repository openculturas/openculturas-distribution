<?php

/**
 * @file
 * Post update functions.
 */

declare(strict_types=1);

use Drupal\Core\Config\Entity\ConfigEntityUpdater;
use Drupal\Core\Entity\Display\EntityDisplayInterface;
use Drupal\Core\Entity\Display\EntityFormDisplayInterface;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\Sql\DefaultTableMapping;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\field\FieldConfigInterface;
use Drupal\field\FieldStorageConfigInterface;
use Drupal\image\ImageEffectInterface;
use Drupal\layout_builder\Entity\LayoutEntityDisplayInterface;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\openculturas_discussions\InstallerHelper;
use Drupal\update_helper\ConfigName;
use Drupal\update_helper\UpdateLogger;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use Drupal\views\ViewEntityInterface;
use Drupal\views\Views;

/**
 * Import or revert config.
 *
 * @param list<string> $full_config_names
 *   Names of the config to import or revert.
 * @param bool $revert
 *   When TRUE, revert the config.
 *
 * @return string
 *   Logger output.
 */
function _openculturas_post_update_import_or_revert_config(array $full_config_names, bool $revert = FALSE): string {
  /** @var \Drupal\config_update\ConfigReverter $configUpdater */
  $configUpdater = \Drupal::service('config_update.config_update');
  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');
  $configFactory = \Drupal::configFactory();
  foreach ($full_config_names as $full_config_name) {
    if (!$revert && !$configFactory->get($full_config_name)->isNew()) {
      $logger->warning(sprintf('Unable to import %s config, because configuration file exits already.', $full_config_name));
      // Do not try to import config that exits.
      continue;
    }

    $config_name = ConfigName::createByFullName($full_config_name);
    if (!$revert && $configUpdater->import($config_name->getType(), $config_name->getName())) {
      $logger->info(sprintf('Configuration %s has been successfully imported.', $full_config_name));
    }
    elseif ($revert && $configUpdater->revert($config_name->getType(), $config_name->getName())) {
      $logger->info(sprintf('Configuration %s has been successfully reverted.', $full_config_name));
    }
    else {
      $logger->warning(sprintf('Unable to import %s config, because configuration file is not found.', $full_config_name));
    }
  }

  return $logger->output();
}

/**
 * Pins the "uuid" of existing config objects to a fixed value.
 *
 * Config_devel strips "uuid" from files exported to a module's or profile's
 * config/install directory, so importing such a file via
 * _openculturas_post_update_import_or_revert_config() always assigns a
 * fresh random uuid. For field storage/field configs that matters: a later
 * "drush config:import" comparing against config/sync's fixed uuid then
 * sees a uuid mismatch for the same config name and deletes and recreates
 * the entity instead of updating it, which for field storage means losing
 * all data written to its dedicated tables in between.
 *
 * @param array<string, string> $uuids_by_config_name
 *   Full config name => the uuid it must have.
 *
 * @return string
 *   Logger output.
 */
function _openculturas_post_update_pin_config_uuid(array $uuids_by_config_name): string {
  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');
  $configFactory = \Drupal::configFactory();

  foreach ($uuids_by_config_name as $full_config_name => $uuid) {
    $config = $configFactory->getEditable($full_config_name);
    if ($config->isNew()) {
      $logger->warning(sprintf('Unable to pin uuid for %s config, because configuration does not exist.', $full_config_name));
      continue;
    }

    if ($config->get('uuid') === $uuid) {
      $logger->notice(sprintf('SKIPPED. %s already has uuid %s.', $full_config_name, $uuid));
      continue;
    }

    $config->set('uuid', $uuid)->save();
    $logger->info(sprintf('Pinned uuid %s on %s config.', $uuid, $full_config_name));
  }

  return $logger->output();
}

/**
 * Implements hook_removed_post_updates().
 */
function openculturas_removed_post_updates(): array {
  return [
    'openculturas_post_update_0045' => '2.2.0',
    'openculturas_post_update_interaction_button_section' => '2.2.0',
    'openculturas_post_update_password_policy' => '2.2.0',
    'openculturas_post_update_field_block_ref_cleanup' => '2.2.0',
    'openculturas_post_update_viewfield_missing_handler' => '2.2.0',
    'openculturas_post_update_tour_access' => '2.2.0',
    'openculturas_post_update_install_admin_toolbar_links_access_filter' => '2.2.0',
    'openculturas_post_update_formtips_replace_people_reference_selector' => '2.2.0',
    'openculturas_post_update_add_filter_autop_to_minimal_html' => '2.2.0',
    'openculturas_post_update_smart_date_recur_access' => '2.2.0',
    'openculturas_post_update_ckeditor5_migration' => '2.2.0',
    'openculturas_post_update_compact_address_map' => '2.2.0',
    'openculturas_post_update_enable_field_supporters_for_all' => '2.2.0',
    'openculturas_post_update_add_field_groups_to_page' => '2.2.0',
    'openculturas_post_update_moderation_widget_to_content_area' => '2.2.0',
    'openculturas_post_update_related_content_via_term_node_tid_depth' => '2.2.0',
    'openculturas_post_update_enable_media_edit' => '2.2.0',
    'openculturas_post_update_missing_permission_media_entity_download' => '2.2.0',
    'openculturas_post_update_add_field_badges' => '2.2.0',
    'openculturas_post_update_related_date_alternative_pager_offset' => '2.2.0',
    'openculturas_post_update_add_ief_for_location_ref_in_date' => '2.2.0',
    'openculturas_post_update_add_info_block_about_moderation_states_for_date' => '2.2.0',
    'openculturas_post_update_replace_focal_point_with_image_crop' => '2.2.0',
    'openculturas_post_update_enable_default_filename_sanitization_configuration' => '2.2.0',
    'openculturas_post_update_add_missing_default_translation_filter' => '2.2.0',
    'openculturas_post_update_change_field_group_type_type_terms' => '2.2.0',
    'openculturas_post_update_enable_media_edit_2' => '2.2.0',
    'openculturas_post_update_move_field_layout_switcher' => '2.2.0',
    'openculturas_post_update_source_string_spell_corrections' => '2.2.0',
    'openculturas_post_update_issue_3446002' => '2.5.0',
    'openculturas_post_update_issue_3446002_1' => '2.5.0',
    'openculturas_post_update_issue_3446003' => '2.5.0',
    'openculturas_post_update_issue_3446003_1' => '2.5.0',
    'openculturas_post_update_related_article_term_pager_views_infinite_scroll' => '2.5.0',
    'openculturas_post_update_oc_frontpage_disable_feed' => '2.5.0',
    'openculturas_post_update_upcoming_dates_map_local_safe' => '2.5.0',
    'openculturas_post_update_media_bundles_language_switcher' => '2.5.0',
    'openculturas_post_update_paragraph_member_non_translatable_fields' => '2.5.0',
    'openculturas_post_update_setup_search_api_exclude_entity' => '2.5.0',
    'openculturas_post_update_related_sponsor_more_displays' => '2.5.0',
    'openculturas_post_update_setup_simple_image_rotate' => '2.5.0',
    'openculturas_post_update_swiffyslider_autohide' => '2.5.0',
    'openculturas_post_update_buttons_in_user_dashboard_permanently' => '2.5.0',
    'openculturas_post_update_setup_past_dates_archive' => '2.5.0',
    'openculturas_post_update_remove_term_validation_in_views_displays' => '2.5.0',
    'openculturas_post_update_setup_office_hours' => '2.5.0',
    'openculturas_post_update_pager_id_my_content_block' => '2.5.0',
    'openculturas_post_update_search_input_label' => '2.5.0',
    'openculturas_post_update_user_admin_people_add_realname' => '2.5.0',
    'openculturas_post_update_content_moderation_revision_uid_relationship' => '2.5.0',
    'openculturas_post_update_add_field_alternative_title' => '2.5.0',
    'openculturas_post_update_setup_paragraphs_type_a11y_wheelchair' => '2.5.0',
    'openculturas_post_update_eca_upgrade_2' => '2.5.0',
    'openculturas_post_update_revert_gin_theme_overrides_1' => '2.5.0',
    'openculturas_post_update_import_block_utility_menu_account' => '2.5.0',
    'openculturas_post_update_import_block_language_toggle' => '2.5.0',
    'openculturas_post_update_import_text_slider' => '2.6.0',
    'openculturas_post_update_text_slider_setup_swiffy_slider' => '2.6.0',
    'openculturas_post_update_revert_gin_theme_overrides_2' => '2.6.0',
    'openculturas_post_update_teaser_unified_teaser_image_big' => '2.6.0',
    'openculturas_post_update_node_page_view_mode_compact' => '2.6.0',
    'openculturas_post_update_related_date_location_output' => '2.6.0',
    'openculturas_post_update_paragraph_missing_icons' => '2.6.0',
    'openculturas_post_update_content_type_page_field_mood_image_view_mode' => '2.6.0',
    'openculturas_post_update_article_teaser_author_1' => '2.6.0',
    'openculturas_post_update_article_teaser_author_2' => '2.6.0',
    'openculturas_post_update_wrapper_section_1' => '2.6.0',
    'openculturas_post_update_wrapper_section_2' => '2.6.0',
    'openculturas_post_update_wrapper_section_3' => '2.6.0',
    'openculturas_post_update_wrapper_section_4' => '2.6.0',
    'openculturas_post_update_wrapper_section_5' => '2.6.0',
    'openculturas_post_update_wrapper_section_6' => '2.6.0',
    'openculturas_post_update_event_catalogue_default_css_class' => '2.6.0',
    'openculturas_post_update_view_related_article_display_related_article_latest_pager_id' => '2.6.0',
    'openculturas_post_update_ckeditor_styles' => '2.6.0',
    'openculturas_post_update_revert_gin_theme_overrides_3' => '2.6.0',
    'openculturas_post_update_revert_gin_theme_overrides_4' => '2.6.0',
    'openculturas_post_update_ckeditor_attributes' => '2.6.0',
    'openculturas_post_update_views_filter_by_default_language' => '2.6.0',
  ];
}

/**
 * Increase the item per page (6) for the default display in view related_dates_archive.
 */
function openculturas_post_update_related_dates_archive_items_per_page(): string {
  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');

  $view = Views::getView('related_dates_archive');
  if ($view) {
    $display = $view->getDisplay();
    /** @var \Drupal\views\Plugin\views\ViewsPluginInterface|null $plugin */
    $plugin = $display->getPlugin('pager');
    if ($plugin && $plugin->getPluginId() === 'infinite_scroll') {
      /** @var array{options:array{items_per_page: int}} $plugin_options */
      $plugin_options = $display->getOption('pager');
      $plugin_options['options']['items_per_page'] = 6;
      $display->setOption('pager', $plugin_options);
      $view->save();
    }
    else {
      $logger->notice('SKIPPED. Plugin options not found.');
    }
  }
  else {
    $logger->notice('SKIPPED. View or display not found.');
  }

  return $logger->output();
}

/**
 * Increase the width/height of image.style.teaser_big when configured wrong w/h.
 */
function openculturas_post_update_image_style_teaser_big_increase_size(): string {
  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');

  $imageStyleStorage = \Drupal::entityTypeManager()->getStorage('image_style');
  /** @var \Drupal\image\ImageStyleInterface|null $imageStyle */
  $imageStyle = $imageStyleStorage->loadOverrideFree('teaser_big');
  if ($imageStyle) {
    $effectId = '418ab1de-49cf-4bc4-a560-fe9245ae3070';
    $effects = $imageStyle->getEffects();
    $effect = $effects->has($effectId) ? $effects->get($effectId) : NULL;

    if ($effect instanceof ImageEffectInterface) {
      /** @var array{data:array<?string,string|int>}  $configuration */
      $configuration = $effect->getConfiguration();
      $width = (int) ($configuration['data']['width'] ?? 0);
      $height = (int) ($configuration['data']['height'] ?? 0);
      if ($width === 680 && $height === 382) {
        $configuration['data']['width'] = 960;
        $configuration['data']['height'] = 540;
        $effect->setConfiguration($configuration);
        $imageStyle->save();
        $logger->info('Image style teaser_big updated from 680x382 to 960x540.');
      }
      else {
        $logger->info('SKIPPED. Width and height was customized.');
      }
    }
    else {
      $logger->notice('SKIPPED. Effect in image style teaser_big not found.');
    }
  }
  else {
    $logger->notice('SKIPPED. Image style teaser_big not found.');
  }

  return $logger->output();
}

/**
 * Bunch of new/updated configs.
 */
function openculturas_post_update_3_0(): string {
  $full_config_names = [
    'language.content_settings.paragraph.a11y_wheelchair',
    // Does only look good in Opcult.
    'core.entity_view_mode.paragraph.a11y',
    'core.entity_view_mode.paragraph.trigger_warnings',
    'core.entity_view_display.paragraph.gallery.grid',
    'core.entity_view_display.paragraph.a11y_wheelchair.a11y',
    'core.entity_view_display.paragraph.accessibility.a11y',
  ];

  $output = _openculturas_post_update_import_or_revert_config($full_config_names);

  $full_config_names = [
    // New display er_teaser_node and remove date from type filter in er_node_references.
    'views.view.entity_reference_node',
    // Set some CSS classes.
    'views.view.oc_frontpage',
    // New option layout-text-heavy.
    'field.storage.node.field_layout_switcher',
    // Change the description for layout-text-heavy.
    'field.field.node.page.field_layout_switcher',
    // Change the used display to er_teaser_node. Which comes via views.view.entity_reference_node revert.
    'field.field.paragraph.teaser_node.field_article',
    // New displays block_locations_by_term and attachment_map_by_term.
    'views.view.locations',
    // Enable translation.
    'field.field.media.document.field_inlanguage',

    // Was not really used. But with the new theme opcult.
    'core.entity_view_display.node.date.teaser',
    'core.entity_view_display.node.date.compact',
    'core.entity_view_display.node.date.teaser_big',
    'core.entity_view_display.node.date.teaser_unified',

    // Streamline all media form modes, show all context relevant fields.
    'core.entity_form_display.media.audio.default',
    'core.entity_form_display.media.audio.media_library',
    'core.entity_form_display.media.document.default',
    'core.entity_form_display.media.document.media_library',
    'core.entity_form_display.media.image.default',
    'core.entity_form_display.media.image.media_library',
    'core.entity_form_display.media.logo_image.default',
    'core.entity_form_display.media.logo_image.media_library',
    'core.entity_form_display.media.remote_video.default',
    'core.entity_form_display.media.remote_video.media_library',
    'core.entity_form_display.media.sponsor.default',
    'core.entity_form_display.media.sponsor.media_library',
    'core.entity_form_display.media.user_profile_picture.default',
    'core.entity_form_display.media.user_profile_picture.media_library',

    // Limit a11y paragraph field instances.
    'field.field.node.date.field_accessibility',
    'field.field.node.event.field_accessibility',

    // Hide labels.
    'core.entity_view_display.paragraph.accessibility.default',
    'core.entity_view_display.paragraph.contact_data.default',
    // Changed swiffy_slider_permalink.
    'core.entity_view_display.paragraph.text_slider.slider_multiple',

    // Compact wrapper paragraph form displays.
    'core.entity_form_display.paragraph.wrapper_section.default',
    'core.entity_form_display.paragraph.teaser_wrapper.default',
  ];

  _openculturas_post_update_import_or_revert_config($full_config_names, TRUE);
  // We revert the entity_reference_node view here, so we need to make the
  // necessary adjustments for openculturas_discussions again
  // in the same update hook.
  $openculturas_discussions_installed = \Drupal::moduleHandler()->moduleExists('openculturas_discussions');
  if ($openculturas_discussions_installed) {
    InstallerHelper::setCommentFilter();
  }

  return $output;
}

/**
 * Make field_location required when attendance mode is OfflineEventAttendanceMode.
 */
function openculturas_post_update_location_required_for_offline_event(): string {
  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');

  /** @var \Drupal\Core\Entity\EntityDisplayRepositoryInterface $entityDisplayRepository */
  $entityDisplayRepository = \Drupal::service('entity_display.repository');
  $formDisplay = $entityDisplayRepository->getFormDisplay('node', 'date');

  $component = $formDisplay->getComponent('field_location');
  if ($component === NULL) {
    $logger->warning('SKIPPED. Component field_location not found on node.date.default form display.');
    return $logger->output();
  }

  if ($formDisplay->getComponent('field_attendance_mode') === NULL) {
    $logger->warning('SKIPPED. Component field_attendance_mode not found on node.date.default form display.');
    return $logger->output();
  }

  $conditionalFieldUuid = 'e496761e-2b04-40d2-9dad-e392c395f365';
  $component['settings']['bundle'] = '';
  $component['third_party_settings']['conditional_fields'][$conditionalFieldUuid] = [
    'entity_type' => 'node',
    'bundle' => 'date',
    'dependee' => 'field_attendance_mode',
    'settings' => [
      'state' => 'required',
      'reset' => FALSE,
      'condition' => 'value',
      'grouping' => 'AND',
      'values_set' => 1,
      'value' => '',
      'values' => [],
      'value_form' => [
        ['value' => 'OfflineEventAttendanceMode'],
      ],
      'effect' => 'show',
      'effect_options' => [],
      'selector' => '',
    ],
  ];
  $formDisplay->setComponent('field_location', $component);

  $formDisplay->save();

  $logger->info('Added required conditional field rule for field_location on node.date.default.');
  return $logger->output();
}

/**
 * Updates entity view display configurations for accessibility trigger warnings.
 */
function openculturas_post_update_entity_view_display_paragraph_accessibility_trigger_warnings(): string {
  $full_config_names = [
    'core.entity_view_display.paragraph.accessibility.trigger_warnings',
  ];
  return _openculturas_post_update_import_or_revert_config($full_config_names);
}

/**
 * No-op. Revert asset_injector.css.oc_gin_theme_overrides.
 */
function openculturas_post_update_revert_gin_theme_overrides_5(): void {
}

/**
 * No-op. Revert asset_injector.css.oc_gin_theme_overrides.
 */
function openculturas_post_update_revert_gin_theme_overrides_6(): void {
}

/**
 * Adds the block-field-mood-image class to the mood image block, unless customized.
 */
function openculturas_post_update_taxonomy_term_page_type_full_mood_image_class(): string {
  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');

  // The block-field-mood-image class only styles opcult's layout builder
  // template (see theme-settings.php), so there is nothing to do on sites
  // that never installed the theme.
  if (!\Drupal::service('theme_handler')->themeExists('opcult')) {
    $logger->notice('SKIPPED. Theme opcult is not installed.');
    return $logger->output();
  }

  $displayStorage = \Drupal::entityTypeManager()->getStorage('entity_view_display');
  // The 'full_lb' view mode is the opcult theme's layout builder template,
  // copied onto 'full' when a site switches the page_type bundle to layout
  // builder output, so it needs the same fix.
  foreach (['full', 'full_lb'] as $viewMode) {
    $display = $displayStorage->load('taxonomy_term.page_type.' . $viewMode);
    if (!$display instanceof LayoutEntityDisplayInterface) {
      $logger->notice('SKIPPED. Display taxonomy_term.page_type.' . $viewMode . ' not found.');
      continue;
    }

    $moodImageComponent = NULL;
    foreach ($display->getSections() as $section) {
      foreach ($section->getComponents() as $component) {
        if ($component->getUuid() === '3cf68c61-638f-420d-b8d9-636e238efbb6' && $component->getPluginId() === 'field_block:taxonomy_term:page_type:field_mood_image') {
          $moodImageComponent = $component;
          break 2;
        }
      }
    }

    if (!$moodImageComponent) {
      $logger->notice('SKIPPED. Mood image block component not found in taxonomy_term.page_type.' . $viewMode . ' display.');
      continue;
    }

    if (!empty($moodImageComponent->get('additional'))) {
      $logger->notice('SKIPPED. Mood image block additional attributes have been customized in taxonomy_term.page_type.' . $viewMode . ' display.');
      continue;
    }

    $moodImageComponent->set('additional', [
      'component_attributes' => [
        'block_attributes' => [
          'id' => '',
          'class' => 'block-field-mood-image',
          'style' => '',
          'data' => '',
        ],
        'block_title_attributes' => [
          'id' => '',
          'class' => '',
          'style' => '',
          'data' => '',
        ],
        'block_content_attributes' => [
          'id' => '',
          'class' => '',
          'style' => '',
          'data' => '',
        ],
      ],
    ]);
    $display->save();

    $logger->info('Added block-field-mood-image class to the mood image block in taxonomy_term.page_type.' . $viewMode . ' display.');
  }

  return $logger->output();
}

/**
 * Imports configuration core.date_format.site_month_and_year.
 */
function openculturas_post_update_core_date_format_site_month_and_year(): string {
  $full_config_names = [
    'core.date_format.site_month_and_year',
  ];
  return _openculturas_post_update_import_or_revert_config($full_config_names);
}

/**
 * Imports the new "search_index" view mode and displays for media, paragraph and taxonomy_term entities.
 */
function openculturas_post_update_search_index_displays(): string {
  $full_config_names = [
    'core.entity_view_mode.media.search_index',
    'core.entity_view_mode.paragraph.search_index',
    'core.entity_view_mode.taxonomy_term.search_index',
    'core.entity_view_display.media.audio.search_index',
    'core.entity_view_display.media.document.search_index',
    'core.entity_view_display.media.image.search_index',
    'core.entity_view_display.media.logo_image.search_index',
    'core.entity_view_display.media.remote_video.search_index',
    'core.entity_view_display.media.sponsor.search_index',
    'core.entity_view_display.paragraph.a11y_wheelchair.search_index',
    'core.entity_view_display.paragraph.accessibility.search_index',
    'core.entity_view_display.paragraph.address_data.search_index',
    'core.entity_view_display.paragraph.block.search_index',
    'core.entity_view_display.paragraph.bookable_event.search_index',
    'core.entity_view_display.paragraph.contact_data.search_index',
    'core.entity_view_display.paragraph.download.search_index',
    'core.entity_view_display.paragraph.gallery.search_index',
    'core.entity_view_display.paragraph.media.search_index',
    'core.entity_view_display.paragraph.media_mention.search_index',
    'core.entity_view_display.paragraph.member.search_index',
    'core.entity_view_display.paragraph.teaser_external.search_index',
    'core.entity_view_display.paragraph.teaser_node.search_index',
    'core.entity_view_display.paragraph.teaser_term.search_index',
    'core.entity_view_display.paragraph.teaser_wrapper.search_index',
    'core.entity_view_display.paragraph.text.search_index',
    'core.entity_view_display.paragraph.text_slider.search_index',
    'core.entity_view_display.paragraph.view.search_index',
    'core.entity_view_display.paragraph.wrapper_section.search_index',
    'core.entity_view_display.taxonomy_term.article_type.search_index',
    'core.entity_view_display.taxonomy_term.category.search_index',
    'core.entity_view_display.taxonomy_term.column.search_index',
    'core.entity_view_display.taxonomy_term.event_type.search_index',
    'core.entity_view_display.taxonomy_term.location_type.search_index',
    'core.entity_view_display.taxonomy_term.page_type.search_index',
  ];

  $moduleHandler = \Drupal::moduleHandler();
  if ($moduleHandler->moduleExists('openculturas_faq')) {
    $full_config_names[] = 'core.entity_view_display.taxonomy_term.faq_category.search_index';
  }

  if ($moduleHandler->moduleExists('openculturas_section')) {
    $full_config_names[] = 'core.entity_view_display.taxonomy_term.oc_section.search_index';
  }

  return _openculturas_post_update_import_or_revert_config($full_config_names);
}

/**
 * Points paragraph/address reference fields on the node "search_index" displays at the search_index view mode.
 */
function openculturas_post_update_search_index_displays_set_reference_view_mode(): string {
  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');

  $changes = [
    'node.article.search_index' => ['field_content_paragraphs' => 'default'],
    'node.event.search_index' => [
      'field_accessibility' => 'default',
      'field_press_quotes' => 'default',
    ],
    'node.location.search_index' => [
      'field_accessibility' => 'default',
      'field_address_data' => 'address_block',
      'field_press_quotes' => 'default',
    ],
    'node.page.search_index' => ['field_content_paragraphs' => 'default'],
    'node.profile.search_index' => [
      'field_address_data' => 'address_block',
      'field_press_quotes' => 'default',
    ],
  ];
  if (\Drupal::moduleHandler()->moduleExists('openculturas_faq')) {
    $changes['node.faq.search_index'] = ['field_content_paragraphs' => 'default'];
  }

  $displayStorage = \Drupal::entityTypeManager()->getStorage('entity_view_display');
  foreach ($changes as $displayId => $fields) {
    /** @var \Drupal\Core\Entity\Display\EntityViewDisplayInterface|null $display */
    $display = $displayStorage->load($displayId);
    if (!$display instanceof EntityViewDisplayInterface) {
      $logger->notice('SKIPPED. Display ' . $displayId . ' not found.');
      continue;
    }

    $changed = FALSE;
    foreach ($fields as $fieldName => $previousViewMode) {
      $component = $display->getComponent($fieldName);
      if ($component === NULL) {
        $logger->notice('SKIPPED. Component ' . $fieldName . ' not found in ' . $displayId . ' display.');
        continue;
      }

      if (($component['settings']['view_mode'] ?? NULL) !== $previousViewMode) {
        $logger->notice('SKIPPED. ' . $fieldName . ' in ' . $displayId . ' display has been customized.');
        continue;
      }

      $component['settings']['view_mode'] = 'search_index';
      $display->setComponent($fieldName, $component);
      $changed = TRUE;
    }

    if ($changed) {
      $display->save();
      $logger->info('Updated ' . $displayId . ' display.');
    }
  }

  return $logger->output();
}

/**
 * Shows the bookable-info and people-reference fields on the node "search_index" displays.
 */
function openculturas_post_update_search_index_displays_show_reference_fields(): string {
  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');

  $peopleReferenceComponent = [
    'type' => 'entity_reference_revisions_label',
    'label' => 'hidden',
    'settings' => ['link' => FALSE],
  ];
  $changes = [
    'node.event.search_index' => [
      'field_bookable_info' => [
        'type' => 'entity_reference_revisions_entity_view',
        'label' => 'hidden',
        'settings' => ['view_mode' => 'search_index', 'link' => ''],
      ],
      'field_people_reference' => $peopleReferenceComponent,
    ],
    'node.location.search_index' => ['field_people_reference' => $peopleReferenceComponent],
    'node.profile.search_index' => ['field_people_reference' => $peopleReferenceComponent],
  ];

  $displayStorage = \Drupal::entityTypeManager()->getStorage('entity_view_display');
  foreach ($changes as $displayId => $fields) {
    /** @var \Drupal\Core\Entity\Display\EntityViewDisplayInterface|null $display */
    $display = $displayStorage->load($displayId);
    if (!$display instanceof EntityViewDisplayInterface) {
      $logger->notice('SKIPPED. Display ' . $displayId . ' not found.');
      continue;
    }

    $changed = FALSE;
    foreach ($fields as $fieldName => $component) {
      if ($display->getComponent($fieldName) !== NULL) {
        $logger->notice('SKIPPED. ' . $fieldName . ' in ' . $displayId . ' display has already been customized.');
        continue;
      }

      $display->setComponent($fieldName, $component);
      $changed = TRUE;
    }

    if ($changed) {
      $display->save();
      $logger->info('Updated ' . $displayId . ' display.');
    }
  }

  return $logger->output();
}

/**
 * Adds "field_location_precision" and shows it on the address_data form.
 *
 * The view displays need no update: a field that is absent from a display's
 * "content" is rendered as hidden regardless of whether it is listed under
 * "hidden" (see EntityDisplayBase::getComponent()), so existing sites hide
 * the new field automatically without any config change.
 *
 * Also switches "field_address_location" and "field_location_precision" to
 * field_permissions' custom permission type and grants the resulting
 * permissions, so non-admin roles keep seeing/editing these fields the way
 * they could before the field-level permissions were introduced.
 */
function openculturas_post_update_address_data_location_precision(): string {
  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');

  $output = _openculturas_post_update_import_or_revert_config([
    'field.storage.paragraph.field_location_precision',
    'field.field.paragraph.address_data.field_location_precision',
  ]);

  $output .= _openculturas_post_update_pin_config_uuid([
    'field.storage.paragraph.field_location_precision' => '2ad9a0c5-f49a-4121-9d59-e9711ba4537e',
    'field.field.paragraph.address_data.field_location_precision' => '895bfdfd-ec1c-4c4d-b5ab-3dd2e3893bfb',
  ]);

  $output .= _openculturas_post_update_import_or_revert_config([
    'core.entity_form_display.paragraph.address_data.default',
    'field.field.paragraph.address_data.field_address_location',
    'field.storage.paragraph.field_address_location',
  ], TRUE);

  Role::loadOverrideFree('anonymous')?->grantPermissions([
    'view field_address_location',
    'view field_location_precision',
  ])->save();
  Role::loadOverrideFree('authenticated')?->grantPermissions([
    'view field_address_location',
    'view field_location_precision',
  ])->save();
  Role::loadOverrideFree('oc_admin')?->grantPermissions([
    'create field_address_location',
    'create field_location_precision',
    'edit field_address_location',
    'edit field_location_precision',
  ])->save();
  $logger->info('Granted field_address_location and field_location_precision permissions to the anonymous, authenticated and oc_admin roles.');

  return $output . $logger->output();
}

/**
 * Enables lazy loading for field_address_location in the "map" view mode.
 */
function openculturas_post_update_address_data_map_lazy_load(): string {
  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');

  $displayStorage = \Drupal::entityTypeManager()->getStorage('entity_view_display');
  /** @var \Drupal\Core\Entity\Display\EntityViewDisplayInterface|null $display */
  $display = $displayStorage->load('paragraph.address_data.map');
  if (!$display instanceof EntityViewDisplayInterface) {
    $logger->notice('SKIPPED. Display paragraph.address_data.map not found.');
    return $logger->output();
  }

  $component = $display->getComponent('field_address_location');
  if ($component === NULL) {
    $logger->notice('SKIPPED. Component field_address_location not found in paragraph.address_data.map display.');
    return $logger->output();
  }

  if (($component['settings']['map_lazy_load']['lazy_load'] ?? NULL) !== FALSE) {
    $logger->notice('SKIPPED. field_address_location lazy loading in paragraph.address_data.map display has been customized.');
    return $logger->output();
  }

  $component['settings']['map_lazy_load']['lazy_load'] = TRUE;
  $display->setComponent('field_address_location', $component);
  $display->save();

  $logger->info('Enabled lazy loading for field_address_location in paragraph.address_data.map display.');
  return $logger->output();
}

/**
 * Sets "field_location_precision" to "auto" on existing address data.
 *
 * Writes the field's dedicated tables directly instead of loading and saving
 * every address_data paragraph (and every one of its translations) through
 * the Entity API, since that would resave every revision of every such
 * paragraph across the whole site just to set one column.
 */
function openculturas_post_update_address_data_location_precision_default_value(): void {
  $fieldStorage = FieldStorageConfig::loadByName('paragraph', 'field_location_precision');
  if (!$fieldStorage instanceof FieldStorageConfigInterface) {
    return;
  }

  /** @var \Drupal\Core\Entity\Sql\SqlContentEntityStorage $storage */
  $storage = \Drupal::entityTypeManager()->getStorage('paragraph');
  $tableMapping = $storage->getTableMapping();
  $dataTable = $storage->getDataTable();
  $revisionDataTable = $storage->getRevisionDataTable();
  if (!$tableMapping instanceof DefaultTableMapping || !is_string($dataTable) || !is_string($revisionDataTable)) {
    return;
  }

  $fieldTable = $tableMapping->getDedicatedDataTableName($fieldStorage);
  $fieldRevisionTable = $tableMapping->getDedicatedRevisionTableName($fieldStorage);
  $valueColumn = $tableMapping->getFieldColumnName($fieldStorage, 'value');

  $database = \Drupal::database();

  $select = $database->select($dataTable, 'base');
  $select->leftJoin($fieldTable, 'existing', 'existing.entity_id = base.id AND existing.langcode = base.langcode');
  $select->condition('base.type', 'address_data');
  $select->isNull('existing.entity_id');
  $select->addField('base', 'type', 'bundle');
  $select->addField('base', 'id', 'entity_id');
  $select->addField('base', 'revision_id', 'revision_id');
  $select->addField('base', 'langcode', 'langcode');
  $select->addExpression('0', 'deleted');
  $select->addExpression('0', 'delta');
  $select->addExpression("'auto'", $valueColumn);
  $database->insert($fieldTable)->from($select)->execute();

  // "paragraphs_item_field_data" has one row per translation, so joining it
  // directly onto every revision would multiply rows for entities with more
  // than one translation. Bundle is immutable for a given paragraph id, so
  // deduplicate to one row per id first.
  $bundles = $database->select($dataTable, 'bundles')
    ->fields('bundles', ['id', 'type'])
    ->distinct();

  $select = $database->select($revisionDataTable, 'revision');
  $select->innerJoin($bundles, 'base', 'base.id = revision.id');
  $select->leftJoin($fieldRevisionTable, 'existing', 'existing.entity_id = revision.id AND existing.revision_id = revision.revision_id AND existing.langcode = revision.langcode');
  $select->condition('base.type', 'address_data');
  $select->isNull('existing.entity_id');
  $select->addField('base', 'type', 'bundle');
  $select->addField('revision', 'id', 'entity_id');
  $select->addField('revision', 'revision_id', 'revision_id');
  $select->addField('revision', 'langcode', 'langcode');
  $select->addExpression('0', 'deleted');
  $select->addExpression('0', 'delta');
  $select->addExpression("'auto'", $valueColumn);
  $database->insert($fieldRevisionTable)->from($select)->execute();
}

/**
 * Adds "field_licenses" to the document and remote video media types.
 */
function openculturas_post_update_media_field_licenses(): string {
  $output = _openculturas_post_update_import_or_revert_config([
    'field.field.media.document.field_licenses',
    'field.field.media.remote_video.field_licenses',
    'core.entity_view_display.media.document.content_asset',
    'core.entity_view_display.media.document.gallery',
  ]);

  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');

  $formDisplayStorage = \Drupal::entityTypeManager()->getStorage('entity_form_display');
  foreach ([
    'media.document.default',
    'media.document.media_library',
    'media.remote_video.default',
    'media.remote_video.media_library',
  ] as $displayId) {
    /** @var \Drupal\Core\Entity\Display\EntityFormDisplayInterface|null $display */
    $display = $formDisplayStorage->load($displayId);
    if (!$display instanceof EntityFormDisplayInterface) {
      $logger->notice('SKIPPED. Display ' . $displayId . ' not found.');
      continue;
    }

    $display->setComponent('field_licenses', [
      'type' => 'attribution_source_author_license',
      'region' => 'content',
    ])->save();
    $logger->info('Added field_licenses widget to ' . $displayId . ' form display.');
  }

  $viewDisplayStorage = \Drupal::entityTypeManager()->getStorage('entity_view_display');
  foreach ([
    'media.document.download' => ['type' => 'attribution_creative_commons_refined', 'label' => 'above'],
    'media.document.media_library' => ['type' => 'attribution_creative_commons_icons', 'label' => 'hidden'],
    'media.remote_video.default' => ['type' => 'attribution_creative_commons_icons', 'label' => 'above'],
    'media.remote_video.content_asset' => ['type' => 'attribution_creative_commons_refined', 'label' => 'hidden'],
    'media.remote_video.gallery' => ['type' => 'attribution_creative_commons_refined', 'label' => 'above'],
    'media.remote_video.media_library' => ['type' => 'attribution_creative_commons_icons', 'label' => 'hidden'],
  ] as $displayId => $formatter) {
    /** @var \Drupal\Core\Entity\Display\EntityViewDisplayInterface|null $display */
    $display = $viewDisplayStorage->load($displayId);
    if (!$display instanceof EntityViewDisplayInterface) {
      $logger->notice('SKIPPED. Display ' . $displayId . ' not found.');
      continue;
    }

    $display->setComponent('field_licenses', $formatter + ['region' => 'content'])->save();
    $logger->info('Added field_licenses formatter to ' . $displayId . ' view display.');
  }

  // The document teaser only shows the download link now; the filesize,
  // language and mimetype are surfaced on the dedicated download/gallery
  // view modes instead.
  /** @var \Drupal\Core\Entity\Display\EntityViewDisplayInterface|null $documentDefaultDisplay */
  $documentDefaultDisplay = $viewDisplayStorage->load('media.document.default');
  if ($documentDefaultDisplay instanceof EntityViewDisplayInterface) {
    $documentDefaultDisplay
      ->removeComponent('field_filesize')
      ->removeComponent('field_inlanguage')
      ->removeComponent('field_mimetype')
      ->save();
    $logger->info('Hide field_filesize, field_inlanguage and field_mimetype on media.document.default view display.');
  }

  return $output . $logger->output();
}

/**
 * Shows the thumbnail on the "gallery" view display for audio media.
 */
function openculturas_post_update_media_audio_gallery_thumbnail(): string {
  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');

  $displayStorage = \Drupal::entityTypeManager()->getStorage('entity_view_display');
  /** @var \Drupal\Core\Entity\Display\EntityViewDisplayInterface|null $display */
  $display = $displayStorage->load('media.audio.gallery');
  if (!$display instanceof EntityViewDisplayInterface) {
    $logger->notice('SKIPPED. Display media.audio.gallery not found.');
    return $logger->output();
  }

  if ($display->getComponent('thumbnail') === NULL) {
    $display->setComponent('thumbnail', [
      'type' => 'image',
      'label' => 'hidden',
      'settings' => [
        'image_link' => '',
        'image_style' => 'media_library',
        'image_loading' => ['attribute' => 'lazy'],
        'svg_attributes' => ['width' => 220, 'height' => 220],
        'svg_render_as_image' => TRUE,
      ],
      'third_party_settings' => [
        'field_formatter_class' => ['class' => ''],
      ],
      'region' => 'content',
    ])->save();
    $logger->info('Added thumbnail formatter to media.audio.gallery view display.');
  }
  else {
    $logger->notice('SKIPPED. thumbnail component already exists in media.audio.gallery display.');
  }

  return $logger->output();
}

/**
 * Event status in view "related_dates_archive" in displays "related_date_event" and "related_date_location".
 */
function openculturas_post_update_related_dates_archive_event_status(): string {
  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');
  $view_id = 'related_dates_archive';
  $texts = [
    'related_date_event' => "<div class=\"teaser--top\">\r\n</div>\r\n<div class=\"teaser--body\">\r\n  <h3 class=\"teaser\">\r\n    <div class=\"field--name-field-event-status\"><span class=\"field__item\">{{ field_event_status_1 }}</span></div>\r\n    <div class=\"teaser--date\">{{ field_date }}</div>\r\n    <div class=\"teaser--title\">{{ field_premiere_1 }}{{ delta }}</div>\r\n  </h3>\r\n  {{ nothing }}\r\n</div>",
    'related_date_location' => "<div class=\"teaser--top\">\r\n  <div class=\"field--name-field-mood-image\">\r\n    {{ field_mood_image }}\r\n  </div>\r\n</div>\r\n<div class=\"teaser--body\">\r\n  <h3 class=\"teaser\">\r\n    <div class=\"field--name-field-event-status\"><span class=\"field__item\">{{ field_event_status_1 }}</span></div>\r\n    <div class=\"teaser--date\">{{ field_date }}</div>\r\n    <div class=\"field--name-field-sub-type\">{{ field_sub_type }}</div>\r\n    <div class=\"teaser--title\">{{ field_premiere_1 }}{{ delta }}</div>\r\n  </h3>\r\n  <div class=\"subtitle\">{{ field_subtitle }}</div>\r\n  {{ nothing }}\r\n</div>",
  ];

  foreach ($texts as $display_id => $text) {
    $view = Views::getView($view_id);
    if ($view && $view->setDisplay($display_id)) {
      $display = $view->getDisplay();
      /** @var \Drupal\views\Plugin\views\field\FieldHandlerInterface|null $handler */
      $handler = $display->getHandler('field', 'nothing_1');
      if ($handler) {
        $fields = $display->getOption('fields');
        $field_nothing = &$fields['nothing_1'];
        $field_nothing['alter']['text'] = $text;
        $display->setOption('fields', $fields);
        $view->save();
      }
      else {
        $logger->notice(sprintf('SKIPPED. Field nothing_1 not found in view %s and display %s.', $view_id, $display_id));
      }
    }
    else {
      $logger->notice(sprintf('SKIPPED. View (%s) or display (%s) not found.', $view_id, $display_id));
    }
  }

  return $logger->output();
}

/**
 * Recomputes cache_metadata for views using a "Rendered entity" field.
 */
function openculturas_post_update_rendered_entity_field_cache_metadata(?array &$sandbox = NULL): void {
  // Re-runs core's views_post_update_rendered_entity_field_cache_metadata()
  // (issue #3187770), removed in Drupal 11.0 on the assumption every site
  // already passed through it. dashboard, media_library, my_bookmarks and
  // my_recommendations still carried the stale tags regardless.
  $sandbox ??= [];
  \Drupal::classResolver(ConfigEntityUpdater::class)->update($sandbox, 'view', function (ViewEntityInterface $view): bool {
    foreach ($view->get('display') as $display) {
      foreach ($display['display_options']['fields'] ?? [] as $field) {
        if (($field['plugin_id'] ?? NULL) === 'rendered_entity') {
          return TRUE;
        }
      }
    }

    return FALSE;
  });
}

/**
 * Use entity reference views for the selection of reference fields.
 */
function openculturas_post_update_entity_reference_views(): string {
  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');
  $moduleHandler = \Drupal::moduleHandler();

  _openculturas_post_update_import_or_revert_config(['views.view.entity_reference_term']);
  // The shipped view lists only the vocabularies of the profile.
  if ($moduleHandler->moduleExists('openculturas_faq')) {
    $moduleHandler->loadInclude('openculturas_faq', 'install');
    openculturas_faq_set_term_reference_allowed(TRUE);
    $logger->info('Allowed referencing faq_category terms in views.view.entity_reference_term.');
  }

  if ($moduleHandler->moduleExists('openculturas_section')) {
    $moduleHandler->loadInclude('openculturas_section', 'install');
    openculturas_section_set_term_reference_allowed(TRUE);
    $logger->info('Allowed referencing oc_section terms in views.view.entity_reference_term.');
  }

  // New displays used by the fields below.
  _openculturas_post_update_import_or_revert_config(['views.view.entity_reference_node'], TRUE);
  // The revert drops the adjustments of openculturas_discussions.
  if ($moduleHandler->moduleExists('openculturas_discussions')) {
    InstallerHelper::setCommentFilter();
    $logger->info('Excluded comments from the er_node_references display again.');
  }

  $views_by_field = [
    'node.article.field_author' => ['entity_reference_node', 'er_profiles'],
    'node.date.field_event_description' => ['entity_reference_node', 'er_event'],
    'node.date.field_location' => ['entity_reference_node', 'er_locations'],
    'node.date.field_parent_date' => ['entity_reference_node', 'er_date'],
    'paragraph.bookable_event.field_contact_person' => ['entity_reference_node', 'er_profiles_contact'],
    'paragraph.member.field_member' => ['entity_reference_node', 'er_profiles'],
    'paragraph.teaser_term.field_term' => ['entity_reference_term', 'er_terms'],
  ];
  // Fields whose widget can create new entities (e.g. Inline Entity Form)
  // need a handler that accepts them. The handler keeps the target bundles
  // of the default handler, so the widget only offers these for new entities.
  // @see \Drupal\openculturas_custom\Plugin\EntityReferenceSelection\ViewsAutocreateSelection
  $autocreate_fields = ['node.date.field_location'];
  foreach ($views_by_field as $field_id => [$view_name, $display_name]) {
    $field = FieldConfig::load($field_id);
    if (!$field instanceof FieldConfigInterface) {
      $logger->warning(sprintf('SKIPPED. Field %s not found.', $field_id));
      continue;
    }

    // Keep a selection handler that was changed on the site.
    if (!str_starts_with((string) $field->getSetting('handler'), 'default')) {
      $logger->notice(sprintf('SKIPPED. Field %s does not use the default selection handler.', $field_id));
      continue;
    }

    $handler_settings = [
      'view' => [
        'view_name' => $view_name,
        'display_name' => $display_name,
        'arguments' => [],
      ],
    ];
    $handler = 'views';
    if (in_array($field_id, $autocreate_fields, TRUE)) {
      $handler = 'views_autocreate';
      $handler_settings['target_bundles'] = $field->getSetting('handler_settings')['target_bundles'] ?? NULL;
    }

    $field->setSetting('handler', $handler);
    $field->setSetting('handler_settings', $handler_settings);
    $field->save();
    $logger->info(sprintf('Field %s selects its targets with the %s display of views.view.%s.', $field_id, $display_name, $view_name));
  }

  return $logger->output();
}

/**
 * Show 20 instead of 10 autocomplete suggestions for reference fields.
 */
function openculturas_post_update_entity_reference_autocomplete_match_limit(): string {
  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');
  /** @var \Drupal\Core\Entity\EntityDisplayRepositoryInterface $entityDisplayRepository */
  $entityDisplayRepository = \Drupal::service('entity_display.repository');

  $field_names_by_bundle = [
    'node' => [
      'article' => ['field_author', 'field_references'],
      'date' => ['field_event_description', 'field_organizer', 'field_parent_date'],
    ],
    'paragraph' => [
      'bookable_event' => ['field_contact_person'],
      'member' => ['field_member'],
      'teaser_node' => ['field_article'],
      'teaser_term' => ['field_term'],
    ],
  ];
  foreach ($field_names_by_bundle as $entity_type_id => $field_names_of_bundles) {
    foreach ($field_names_of_bundles as $bundle => $field_names) {
      $formDisplay = $entityDisplayRepository->getFormDisplay($entity_type_id, $bundle);
      $changed = FALSE;
      foreach ($field_names as $field_name) {
        $component = $formDisplay->getComponent($field_name);
        // Keep a limit that was changed on the site.
        if ($component === NULL || ($component['type'] ?? NULL) !== 'entity_reference_autocomplete' || ($component['settings']['match_limit'] ?? NULL) !== 10) {
          $logger->notice(sprintf('SKIPPED. %s on %s.%s.default has no autocomplete widget with 10 suggestions.', $field_name, $entity_type_id, $bundle));
          continue;
        }

        $component['settings']['match_limit'] = 20;
        $formDisplay->setComponent($field_name, $component);
        $changed = TRUE;
        $logger->info(sprintf('Set 20 autocomplete suggestions for %s on %s.%s.default.', $field_name, $entity_type_id, $bundle));
      }

      if ($changed) {
        $formDisplay->save();
      }
    }
  }

  return $logger->output();
}

/**
 * Revert asset_injector.css.oc_gin_theme_overrides.
 */
function openculturas_post_update_revert_gin_theme_overrides_7(): string {
  $full_config_names = [
    'asset_injector.css.oc_gin_theme_overrides',
  ];
  return _openculturas_post_update_import_or_revert_config($full_config_names, TRUE);
}

/**
 * Revert asset_injector.css.opcult_overrides if it exists and is disabled.
 */
function openculturas_post_update_revert_opcult_overrides_1(): string {
  $full_config_name = 'asset_injector.css.opcult_overrides';

  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');
  $configuration = \Drupal::config($full_config_name);
  // A site may have deleted the injector on purpose, so don't recreate it.
  if ($configuration->isNew()) {
    $logger->notice(sprintf('SKIPPED. %s does not exist.', $full_config_name));
    return $logger->output();
  }

  // Unlike oc_gin_theme_overrides, this injector is an opt-in CSS override
  // template for site builders (status: false by default). An enabled
  // injector carries a site's own customization, which an unconditional
  // revert would overwrite.
  if ($configuration->get('status')) {
    $logger->notice(sprintf('SKIPPED. %s is enabled, left as-is.', $full_config_name));
    return $logger->output();
  }

  return _openculturas_post_update_import_or_revert_config([$full_config_name], TRUE);
}

/**
 * Adds the modal-trigger fields and the system_block_modal block type.
 */
function openculturas_post_update_block_content_modal_trigger(): string {
  $output = _openculturas_post_update_import_or_revert_config([
    'field.storage.block_content.field_modal_trigger_mode',
    'field.storage.block_content.field_modal_trigger_delay',
    'field.storage.block_content.field_modal_cooldown_days',
    'field.storage.block_content.field_modal_permanent_dismiss',
    'field.storage.block_content.field_block_ref',
    'field.storage.block_content.field_modal_button_text',
    'field.storage.block_content.field_modal_button_class',
    'block_content.type.system_block_modal',
    'field.field.block_content.basic.field_modal_trigger_mode',
    'field.field.block_content.basic.field_modal_trigger_delay',
    'field.field.block_content.basic.field_modal_cooldown_days',
    'field.field.block_content.basic.field_modal_permanent_dismiss',
    'field.field.block_content.basic.field_modal_button_text',
    'field.field.block_content.basic.field_modal_button_class',
    'field.field.block_content.system_block_modal.field_block_ref',
    'field.field.block_content.system_block_modal.field_modal_trigger_mode',
    'field.field.block_content.system_block_modal.field_modal_trigger_delay',
    'field.field.block_content.system_block_modal.field_modal_cooldown_days',
    'field.field.block_content.system_block_modal.field_modal_permanent_dismiss',
    'field.field.block_content.system_block_modal.field_modal_button_text',
    'field.field.block_content.system_block_modal.field_modal_button_class',
    'core.entity_form_display.block_content.system_block_modal.default',
    'core.entity_view_display.block_content.system_block_modal.default',
    'language.content_settings.block_content.system_block_modal',
  ]);

  // The revert adds the new fields, their conditional visibility and the
  // "Modal layer" field group to the basic block_content displays.
  return $output . _openculturas_post_update_import_or_revert_config([
    'core.entity_form_display.block_content.basic.default',
    'core.entity_view_display.block_content.basic.default',
  ], TRUE);
}

/**
 * Adds the block_editorial ("Block (content)") paragraph type.
 */
function openculturas_post_update_paragraph_block_editorial(): string {
  $output = _openculturas_post_update_import_or_revert_config([
    'paragraphs.paragraphs_type.block_editorial',
    'field.field.paragraph.block_editorial.field_block_ref',
    'core.base_field_override.paragraph.block_editorial.created',
    'core.base_field_override.paragraph.block_editorial.status',
    'core.entity_form_display.paragraph.block_editorial.default',
    'core.entity_view_display.paragraph.block_editorial.default',
    // openculturas_post_update_search_index_displays() imports it too, but
    // post updates run in alphabetical order, so on sites updating from
    // before 3.1.0 this function runs first.
    'core.entity_view_mode.paragraph.search_index',
    'core.entity_view_display.paragraph.block_editorial.search_index',
    'language.content_settings.paragraph.block_editorial',
  ]);

  _openculturas_post_update_add_target_bundle('node.article.field_content_paragraphs', 'block_editorial');
  _openculturas_post_update_add_target_bundle('node.page.field_content_paragraphs', 'block_editorial');
  _openculturas_post_update_add_target_bundle('paragraph.wrapper_section.field_content_paragraphs', 'block_editorial');

  Role::loadOverrideFree(RoleInterface::ANONYMOUS_ID)?->grantPermissions(['view paragraph content block_editorial'])->save();
  Role::loadOverrideFree(RoleInterface::AUTHENTICATED_ID)?->grantPermissions(['view paragraph content block_editorial'])->save();

  Role::loadOverrideFree('magazine_editor')?->grantPermissions([
    'access block library',
    'create paragraph content block_editorial',
    'update paragraph content block_editorial',
    'delete paragraph content block_editorial',
  ])->save();

  Role::loadOverrideFree('oc_admin')?->grantPermissions([
    'access block library',
    'administer block content',
    'create basic block content',
    'edit any basic block content',
    'create paragraph content block_editorial',
    'update paragraph content block_editorial',
    'delete paragraph content block_editorial',
  ])->save();

  return $output;
}

/**
 * Adds a bundle to a field_content_paragraphs field's allowed target bundles.
 */
function _openculturas_post_update_add_target_bundle(string $fieldConfigId, string $bundle): void {
  // Load without translation overrides, so save() keeps the original label
  // and description.
  $field = \Drupal::entityTypeManager()->getStorage('field_config')->loadOverrideFree($fieldConfigId);
  if (!$field instanceof FieldConfig) {
    return;
  }

  /** @var \Drupal\Core\Config\StorageInterface $installStorage */
  $installStorage = \Drupal::service('config_update.extension_storage');
  $installConfiguration = $installStorage->read('field.field.' . $fieldConfigId);
  $installWeights = is_array($installConfiguration) ? $installConfiguration['settings']['handler_settings']['target_bundles_drag_drop'] ?? [] : [];

  $settings = $field->getSettings();
  $settings['handler_settings']['target_bundles'][$bundle] = $bundle;
  $settings['handler_settings']['target_bundles_drag_drop'][$bundle]['enabled'] = TRUE;

  // Fresh installs list the paragraph types in a new order. Apply the same
  // order on existing sites, but keep which types a site allows.
  foreach ($installWeights as $installBundle => $installItem) {
    if (isset($settings['handler_settings']['target_bundles_drag_drop'][$installBundle], $installItem['weight'])) {
      $settings['handler_settings']['target_bundles_drag_drop'][$installBundle]['weight'] = $installItem['weight'];
    }
  }

  $field->setSettings($settings);
  $field->save();
}

/**
 * Stops auto-expanding nested paragraphs when a new paragraph is added.
 */
function openculturas_post_update_paragraphs_widget_edit_mode(): string {
  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');
  $displayStorage = \Drupal::entityTypeManager()->getStorage('entity_form_display');

  $fieldNamesByDisplay = [
    'node.article.default' => 'field_content_paragraphs',
    'node.faq.default' => 'field_content_paragraphs',
    'node.page.default' => 'field_content_paragraphs',
  ];
  foreach ($fieldNamesByDisplay as $displayId => $fieldName) {
    /** @var \Drupal\Core\Entity\Display\EntityFormDisplayInterface|null $display */
    $display = $displayStorage->load($displayId);
    if (!$display instanceof EntityFormDisplayInterface) {
      $logger->notice(sprintf('SKIPPED. Display %s not found.', $displayId));
      continue;
    }

    $component = $display->getComponent($fieldName);
    if ($component === NULL) {
      $logger->notice(sprintf('SKIPPED. Component %s not found in %s display.', $fieldName, $displayId));
      continue;
    }

    $editMode = $component['settings']['edit_mode'] ?? NULL;
    if ($editMode === 'closed') {
      $logger->notice(sprintf('SKIPPED. %s edit_mode in %s display is already closed.', $fieldName, $displayId));
      continue;
    }

    if ($editMode !== 'closed_expand_nested') {
      $logger->notice(sprintf('SKIPPED. %s edit_mode in %s display has been customized.', $fieldName, $displayId));
      continue;
    }

    $component['settings']['edit_mode'] = 'closed';
    $display->setComponent($fieldName, $component)->save();
    $logger->info(sprintf('Set %s edit_mode to closed in %s display.', $fieldName, $displayId));
  }

  return $logger->output();
}

/**
 * Opens the editorial field group by default on wrapper/teaser paragraphs.
 */
function openculturas_post_update_paragraphs_wrapper_group_open(): string {
  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');
  $displayStorage = \Drupal::entityTypeManager()->getStorage('entity_form_display');

  $groupNamesByDisplay = [
    'paragraph.teaser_wrapper.default' => 'group_editorial',
    'paragraph.wrapper_section.default' => 'group_editorial',
  ];
  foreach ($groupNamesByDisplay as $displayId => $groupName) {
    /** @var \Drupal\Core\Entity\Display\EntityFormDisplayInterface|null $display */
    $display = $displayStorage->load($displayId);
    if (!$display instanceof EntityFormDisplayInterface) {
      $logger->notice(sprintf('SKIPPED. Display %s not found.', $displayId));
      continue;
    }

    $groupSettings = $display->getThirdPartySetting('field_group', $groupName);
    if ($groupSettings === NULL) {
      $logger->notice(sprintf('SKIPPED. Field group %s not found in %s display.', $groupName, $displayId));
      continue;
    }

    $open = $groupSettings['format_settings']['open'] ?? NULL;
    if ($open === TRUE) {
      $logger->notice(sprintf('SKIPPED. %s in %s display is already open.', $groupName, $displayId));
      continue;
    }

    if ($open !== FALSE) {
      $logger->notice(sprintf('SKIPPED. %s in %s display has been customized.', $groupName, $displayId));
      continue;
    }

    $groupSettings['format_settings']['open'] = TRUE;
    $display->setThirdPartySetting('field_group', $groupName, $groupSettings)->save();
    $logger->info(sprintf('Opened %s by default in %s display.', $groupName, $displayId));
  }

  return $logger->output();
}

/**
 * Hides untranslatable fields on translation forms of all teaser and member paragraphs.
 */
function openculturas_post_update_paragraph_untranslatable_fields_hide(): string {
  // Content moderation saves the paragraphs of a moderated node as pending
  // revisions. Without this setting, a change to an untranslatable field of
  // such a paragraph fails with the error "Non-translatable fields can only
  // be changed when updating the current revision".
  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');
  if (!\Drupal::moduleHandler()->moduleExists('content_translation')) {
    $logger->notice('SKIPPED. Content Translation is not installed.');
    return $logger->output();
  }

  $translationManager = \Drupal::service('content_translation.manager');
  foreach (['member', 'teaser_external', 'teaser_node', 'teaser_term'] as $bundle) {
    if (!$translationManager->isEnabled('paragraph', $bundle)) {
      $logger->notice(sprintf('SKIPPED. Translation of %s paragraphs is not enabled.', $bundle));
      continue;
    }

    $settings = $translationManager->getBundleTranslationSettings('paragraph', $bundle);
    if (!empty($settings['untranslatable_fields_hide'])) {
      $logger->notice(sprintf('SKIPPED. %s paragraphs already hide untranslatable fields.', $bundle));
      continue;
    }

    $settings['untranslatable_fields_hide'] = '1';
    $translationManager->setBundleTranslationSettings('paragraph', $bundle, $settings);
    $logger->info(sprintf('%s paragraphs now hide untranslatable fields on translation forms.', $bundle));
  }

  return $logger->output();
}

/**
 * Builds the "Location" Layout Builder section added to event displays.
 *
 * @see openculturas_post_update_event_location_defaults()
 */
function _openculturas_post_update_event_location_section(): Section {
  $attendanceMode = new SectionComponent('72bb46cd-d148-4dce-a4c2-4c4f7d44db0e', 'first', [
    'id' => 'field_block:node:event:field_attendance_mode',
    'label' => 'Location',
    'label_display' => 'visible',
    'provider' => 'layout_builder',
    'context_mapping' => [
      'entity' => 'layout_builder.entity',
      'view_mode' => 'view_mode',
    ],
    'formatter' => [
      'type' => 'list_default',
      'label' => 'inline',
      'settings' => [],
      'third_party_settings' => ['field_formatter_class' => ['class' => '']],
    ],
  ]);
  $attendanceMode->setWeight(0);

  $locationVirtual = new SectionComponent('7e2d9bfe-d660-4cb5-a3f6-1e92e9e4c5e9', 'first', [
    'id' => 'field_block:node:event:field_location_virtual',
    'label_display' => '0',
    'context_mapping' => ['entity' => 'layout_builder.entity'],
    'formatter' => [
      'type' => 'link',
      'label' => 'inline',
      'settings' => [
        'trim_length' => 80,
        'url_only' => FALSE,
        'url_plain' => FALSE,
        'rel' => '0',
        'target' => '0',
      ],
      'third_party_settings' => ['field_formatter_class' => ['class' => '']],
    ],
  ]);
  $locationVirtual->setWeight(1);

  $location = new SectionComponent('482e9477-d223-453f-b508-d29b339842d8', 'first', [
    'id' => 'field_block:node:event:field_location',
    'label_display' => '0',
    'context_mapping' => ['entity' => 'layout_builder.entity'],
    'formatter' => [
      'type' => 'entity_reference_entity_view',
      'label' => 'hidden',
      'settings' => ['view_mode' => 'compact', 'link' => FALSE],
      'third_party_settings' => ['field_formatter_class' => ['class' => '']],
    ],
  ]);
  $location->setWeight(2);

  $addressData = new SectionComponent('3a548c4e-1950-4872-a92c-bba997a3e55f', 'first', [
    'id' => 'extra_field_block:node:event:extra_field_location_address_data',
    'label' => 'Address data',
    'label_display' => '0',
    'provider' => 'layout_builder',
    'context_mapping' => ['entity' => 'layout_builder.entity'],
    'formatter' => ['settings' => [], 'third_party_settings' => []],
  ], [
    'component_attributes' => [
      'block_attributes' => ['id' => '', 'class' => 'space-before', 'style' => '', 'data' => ''],
      'block_title_attributes' => ['id' => '', 'class' => '', 'style' => '', 'data' => ''],
      'block_content_attributes' => ['id' => '', 'class' => '', 'style' => '', 'data' => ''],
    ],
  ]);
  $addressData->setWeight(3);

  $organizer = new SectionComponent('675325c1-d3c2-4ca2-85f0-d25a8cee478a', 'second', [
    'id' => 'field_block:node:event:field_organizer',
    'label' => 'Organizer',
    'label_display' => '0',
    'provider' => 'layout_builder',
    'context_mapping' => [
      'entity' => 'layout_builder.entity',
      'view_mode' => 'view_mode',
    ],
    'formatter' => [
      'type' => 'entity_reference_entity_view',
      'label' => 'above',
      'settings' => ['view_mode' => 'teaser'],
      'third_party_settings' => ['field_formatter_class' => ['class' => '']],
    ],
  ]);
  $organizer->setWeight(0);

  return new Section('layout_oc2col_section', [
    'label' => 'Location',
    'context_mapping' => [],
    'layout_custom_classes' => '',
    'first' => ['layout_custom_classes' => ''],
    'second' => ['layout_custom_classes' => 'section--aside'],
    'layout_bg_color' => '',
    'layout_id' => 'location',
  ], [$attendanceMode, $location, $locationVirtual, $organizer, $addressData]);
}

/**
 * Inserts the "Location" section into one event display, unless already present.
 *
 * A display without Layout Builder (the classic display) does not show the
 * new fields, so it gets no section.
 *
 * @see openculturas_post_update_event_location_defaults()
 */
function _openculturas_post_update_event_location_section_insert(string $displayId, UpdateLogger $logger): void {
  /** @var \Drupal\Core\Entity\EntityStorageInterface $displayStorage */
  $displayStorage = \Drupal::entityTypeManager()->getStorage('entity_view_display');
  $display = $displayStorage->load($displayId);
  if ($display === NULL) {
    $logger->notice(sprintf('SKIPPED. Display %s not found.', $displayId));
    return;
  }

  if (!$display instanceof LayoutEntityDisplayInterface || !$display->isLayoutBuilderEnabled()) {
    $logger->notice(sprintf('SKIPPED. Layout Builder is not enabled for the %s display.', $displayId));
    return;
  }

  foreach ($display->getSections() as $section) {
    foreach ($section->getComponents() as $component) {
      if ($component->getUuid() === '3a548c4e-1950-4872-a92c-bba997a3e55f') {
        $logger->notice(sprintf('SKIPPED. "Location" section already exists in %s display.', $displayId));
        return;
      }
    }
  }

  $insertDelta = NULL;
  foreach ($display->getSections() as $delta => $section) {
    if (($section->getLayoutSettings()['layout_id'] ?? NULL) === 'mentions') {
      $insertDelta = (int) $delta;
      break;
    }
  }

  if ($insertDelta === NULL) {
    $logger->warning(sprintf('"mentions" section not found in %s display, appending "Location" section at the end instead.', $displayId));
    $display->appendSection(_openculturas_post_update_event_location_section());
  }
  else {
    $display->insertSection($insertDelta, _openculturas_post_update_event_location_section());
  }

  $display->save();
  $logger->info(sprintf('Added the "Location" section to the %s display.', $displayId));
}

/**
 * Adds the new event fields to one event form display.
 *
 * Adds only the components of field_attendance_mode, field_location_virtual,
 * field_location and field_organizer. Their settings and weights come from
 * the shipped display. All other components keep the configuration of the
 * site, including widgets that other modules added.
 *
 * In the "default" form mode, the shipped display puts the fields into the
 * "group_date_defaults" field group. This group is added as a child of its
 * parent group in the shipped display.
 *
 * @see openculturas_post_update_event_location_defaults()
 */
function _openculturas_post_update_event_location_form_insert(string $formMode, UpdateLogger $logger): void {
  /** @var \Drupal\Core\Entity\EntityDisplayRepositoryInterface $entityDisplayRepository */
  $entityDisplayRepository = \Drupal::service('entity_display.repository');
  $formDisplay = $entityDisplayRepository->getFormDisplay('node', 'event', $formMode);
  if ($formDisplay->getComponent('field_location') !== NULL) {
    $logger->notice(sprintf('SKIPPED. field_location already present on node.event.%s.', $formMode));
    return;
  }

  /** @var \Drupal\config_update\ConfigReverter $configUpdater */
  $configUpdater = \Drupal::service('config_update.config_update');
  $configName = ConfigName::createByFullName('core.entity_form_display.node.event.' . $formMode);
  $shipped = $configUpdater->getFromExtension($configName->getType(), $configName->getName());
  if ($shipped === FALSE) {
    $logger->warning(sprintf('SKIPPED. No shipped config found for node.event.%s.', $formMode));
    return;
  }

  foreach (['field_attendance_mode', 'field_location_virtual', 'field_location', 'field_organizer'] as $fieldName) {
    if (isset($shipped['content'][$fieldName])) {
      $formDisplay->setComponent($fieldName, $shipped['content'][$fieldName]);
    }
  }

  // Only the "default" form mode has the "group_date_defaults" field group.
  // The "bulk_edit" form mode has no field groups.
  $fieldGroup = $shipped['third_party_settings']['field_group']['group_date_defaults'] ?? NULL;
  if (is_array($fieldGroup)) {
    $formDisplay->setThirdPartySetting('field_group', 'group_date_defaults', $fieldGroup);

    $parentGroup = $formDisplay->getThirdPartySetting('field_group', $fieldGroup['parent_name']);
    if (is_array($parentGroup)) {
      $parentGroup['children'][] = 'group_date_defaults';
      $parentGroup['children'] = array_values(array_unique($parentGroup['children']));
      $formDisplay->setThirdPartySetting('field_group', $fieldGroup['parent_name'], $parentGroup);
    }
    else {
      $logger->warning(sprintf('"%s" group not found on node.event.%s, "group_date_defaults" was added without a parent.', $fieldGroup['parent_name'], $formMode));
    }
  }

  $formDisplay->save();
  $logger->info(sprintf('Added field_location and its sibling fields to node.event.%s.', $formMode));
}

/**
 * Adds "field_location" and its sibling fields to the event bundle.
 */
function openculturas_post_update_event_location_defaults(): string {
  /** @var \Drupal\update_helper\UpdateLogger $logger */
  $logger = \Drupal::service('update_helper.logger');

  $output = _openculturas_post_update_import_or_revert_config([
    'field.field.node.event.field_location',
    'field.field.node.event.field_attendance_mode',
    'field.field.node.event.field_location_virtual',
    'field.field.node.event.field_organizer',
  ]);

  $output .= _openculturas_post_update_pin_config_uuid([
    'field.field.node.event.field_location' => '0b49f4fc-e108-4db6-979e-e25f6d226d21',
    'field.field.node.event.field_attendance_mode' => '12546fad-03ad-42e9-b901-5c4167643f01',
    'field.field.node.event.field_location_virtual' => '3efd48d3-031a-41de-b701-9eadae3ba553',
    'field.field.node.event.field_organizer' => 'ac2b5895-7b6a-47c5-8bf9-0e7e7ce24ade',
  ]);

  // Other view displays need no update.
  $output .= _openculturas_post_update_import_or_revert_config([
    'core.entity_view_display.node.event.teaser',
    'core.entity_view_display.node.event.teaser_big',
  ], TRUE);

  // "default" and "bulk_edit" might have been customized,
  // so the new fields are inserted surgically.
  foreach (['default', 'bulk_edit'] as $formMode) {
    _openculturas_post_update_event_location_form_insert($formMode, $logger);
  }

  // Sites likely customized these Layout Builder displays, so they only get
  // the new section.
  _openculturas_post_update_event_location_section_insert('node.event.full', $logger);
  if (_openculturas_post_update_event_full_lb_is_unused_template()) {
    $output .= _openculturas_post_update_import_or_revert_config([
      'core.entity_view_display.node.event.full_lb',
    ], TRUE);
  }
  else {
    _openculturas_post_update_event_location_section_insert('node.event.full_lb', $logger);
  }

  return $output . $logger->output();
}

/**
 * Checks if "node.event.full_lb" is only the unused opcult template.
 *
 * The opcult theme copies "full_lb" onto "full" when a site switches the
 * event bundle to Layout Builder output. Until then, "full_lb" is a template
 * that the site does not use, so it can be reverted as a whole.
 *
 * @see openculturas_post_update_event_location_defaults()
 */
function _openculturas_post_update_event_full_lb_is_unused_template(): bool {
  if (!\Drupal::service('theme_handler')->themeExists('opcult')) {
    return FALSE;
  }

  $displayStorage = \Drupal::entityTypeManager()->getStorage('entity_view_display');
  if ($displayStorage->load('node.event.full_lb') === NULL) {
    return FALSE;
  }

  $fullDisplay = $displayStorage->load('node.event.full');
  return $fullDisplay instanceof LayoutEntityDisplayInterface && !$fullDisplay->isLayoutBuilderEnabled();
}

/**
 * Removes the "co_authors" component from the entity form displays.
 */
function openculturas_post_update_remove_co_authors_form_display(?array &$sandbox = NULL): void {
  $sandbox ??= [];
  \Drupal::classResolver(ConfigEntityUpdater::class)->update($sandbox, 'entity_form_display', _openculturas_post_update_remove_co_authors_component(...));
}

/**
 * Removes the "co_authors" component from the entity view displays.
 */
function openculturas_post_update_remove_co_authors_view_display(?array &$sandbox = NULL): void {
  $sandbox ??= [];
  \Drupal::classResolver(ConfigEntityUpdater::class)->update($sandbox, 'entity_view_display', _openculturas_post_update_remove_co_authors_component(...));
}

/**
 * Removes the "co_authors" component from an entity display.
 *
 * The node_co_authors module provided the "co_authors" field. The module was
 * uninstalled again before the first release, but the displays kept the
 * component. A display is not changed when its bundle has a "co_authors"
 * field, because then a site has installed the module itself.
 *
 * @return bool
 *   TRUE if the display must be saved.
 */
function _openculturas_post_update_remove_co_authors_component(EntityDisplayInterface $display): bool {
  $content = $display->get('content');
  $hidden = $display->get('hidden');
  if (!isset($content['co_authors']) && !isset($hidden['co_authors'])) {
    return FALSE;
  }

  $fieldDefinitions = \Drupal::service('entity_field.manager')->getFieldDefinitions($display->getTargetEntityTypeId(), $display->getTargetBundle());
  if (isset($fieldDefinitions['co_authors'])) {
    return FALSE;
  }

  unset($content['co_authors'], $hidden['co_authors']);
  $display->set('content', $content);
  $display->set('hidden', $hidden);
  return TRUE;
}

/**
 * Deletes the base field overrides of the "moderation_state" field.
 *
 * Content Moderation replaces these overrides at runtime, so they have no
 * effect. But they break the installation from existing configuration, because
 * the field does not exist before the workflow is imported.
 *
 * The configuration is deleted directly, because the deletion of the entity
 * fails when the field does not exist.
 *
 * @see https://www.drupal.org/node/3129874
 */
function openculturas_post_update_delete_moderation_state_base_field_overrides(): void {
  $configFactory = \Drupal::configFactory();
  foreach ($configFactory->listAll('core.base_field_override.') as $name) {
    if (str_ends_with($name, '.moderation_state')) {
      $configFactory->getEditable($name)->delete();
    }
  }
}
