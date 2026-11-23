<?php

declare(strict_types=1);

namespace Drupal\openculturas_custom;

/**
 * Moves the title of a block into its modal-trigger popover.
 */
final class ModalTriggerTitle {

  /**
   * Moves a block title into the popover of the block content.
   *
   * The title becomes the popover's accessible name/heading whenever it is
   * non-empty, regardless of "Display title". That toggle only decides
   * whether the title is *also* rendered inline at the page level, where
   * this method leaves it untouched. The title is stored on the content
   * build of this block, so every placement and reference of the same
   * block_content keeps its own title.
   *
   * @param array<string, mixed> $build
   *   A block render array with '#theme' => 'block' and its built content in
   *   'content'.
   *
   * @return array<string, mixed>
   *   The block render array.
   */
  public static function moveIntoPopover(array $build): array {
    if (!isset($build['content']['#modal_trigger_settings'])) {
      return $build;
    }

    $label = $build['#configuration']['label'] ?? '';
    if ($label !== '') {
      $build['content']['#modal_trigger_settings']['title'] = $label;
    }

    return $build;
  }

}
