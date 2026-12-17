<?php

declare(strict_types=1);

namespace Drupal\openculturas_discussions;

use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\views\ViewExecutable;
use Drupal\views\Views;

class InstallerHelper {

  public static function install(): void {
    self::setCommentFilter();
  }

  /**
   * Adds the "field_comments_mode" widget to the node form displays.
   */
  public static function addCommentsModeWidget(string $bundle): void {
    /** @var \Drupal\Core\Entity\EntityDisplayRepositoryInterface $entityDisplayRepository */
    $entityDisplayRepository = \Drupal::service('entity_display.repository');
    $display = $entityDisplayRepository->getFormDisplay('node', $bundle, 'bulk_edit');
    if (!$display->isNew()) {
      $display->setComponent('field_comments_mode', ['weight' => 5]);
      $display->save();
    }

    $display = $entityDisplayRepository->getFormDisplay('node', $bundle, EntityDisplayRepositoryInterface::DEFAULT_DISPLAY_MODE);
    if (!$display->isNew()) {
      $display->setComponent('field_comments_mode', ['weight' => 1]);
      $settings = $display->getThirdPartySetting('field_group', 'group_administrative');
      if (is_array($settings)) {
        $settings['children'][] = 'field_comments_mode';
        $settings['children'] = array_values(array_unique($settings['children']));
        $display->setThirdPartySetting('field_group', 'group_administrative', $settings);
      }

      $display->save();
    }
  }

  public static function setCommentFilter(): void {
    $view = Views::getView('entity_reference_node');
    if ($view instanceof ViewExecutable) {
      $type_filter_configuration = $view->getHandler('er_node_references', 'filter', 'type');
      if (is_array($type_filter_configuration)) {
        $type_filter_configuration['value']['comment'] = 'comment';
        $view->setHandler('er_node_references', 'filter', 'type', $type_filter_configuration);
      }
      else {
        $type_filter_configuration = [
          'value' => ['comment' => 'comment'],
          'operator' => 'not in',
        ];
        $view->addHandler('er_node_references', 'filter', 'node_field_data', 'type', $type_filter_configuration);
      }

      $view->save();
    }
  }

}
