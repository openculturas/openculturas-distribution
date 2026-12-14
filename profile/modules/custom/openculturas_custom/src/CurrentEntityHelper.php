<?php

declare(strict_types=1);

namespace Drupal\openculturas_custom;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\node\NodeInterface;
use function reset;

/**
 * Helper class for getting the current entity regardless of entity type.
 */
final class CurrentEntityHelper {

  /**
   * The memory cache ID of the current page entity.
   */
  public const string CACHE_ID = 'openculturas_custom.current_page_entity';

  /**
   * Gets current page entity regardless of entity type.
   * // phpcs:disable Drupal.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
   */
  public static function get_current_page_entity(): ?ContentEntityInterface {
    // phpcs:enable.
    $memoryCache = \Drupal::cache('memory');
    $cached = $memoryCache->get(self::CACHE_ID);
    if ($cached !== FALSE && $cached->data instanceof ContentEntityInterface) {
      return $cached->data;
    }

    $types = array_keys(\Drupal::entityTypeManager()->getDefinitions());
    $route = \Drupal::routeMatch();
    $params = $route->getParameters()->all();
    foreach ($types as $type) {
      if (empty($params[$type])) {
        continue;
      }

      if (!$params[$type] instanceof ContentEntityInterface) {
        continue;
      }

      $memoryCache->set(self::CACHE_ID, $params[$type]);
      return $params[$type];
    }

    return NULL;
  }

  /**
   * The date bundle takes the values from the referenced event bundle entity.
   *
   * @see \Drupal\openculturas_custom\Plugin\Block\HeroImageBlock::build()
   * @see \Drupal\openculturas_custom\Plugin\Block\PageTitleBlock::build()
   */
  public static function getEventReference(?ContentEntityInterface $entity): ?ContentEntityInterface {
    if (!$entity instanceof ContentEntityInterface) {
      return NULL;
    }

    if ($entity->bundle() !== 'date') {
      return $entity;
    }

    if (!$entity->hasField('field_event_description')) {
      return $entity;
    }

    if ($entity->get('field_event_description')->isEmpty()) {
      return $entity;
    }

    /** @var \Drupal\Core\Field\EntityReferenceFieldItemListInterface $event_list */
    $event_list = $entity->get('field_event_description');
    $entities = $event_list->referencedEntities();
    if ($entities === []) {
      return $entity;
    }

    $event_node = reset($entities);
    if (!$event_node instanceof NodeInterface) {
      return $entity;
    }

    return $event_node;
  }

}
