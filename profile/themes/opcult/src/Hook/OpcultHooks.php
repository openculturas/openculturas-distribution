<?php

declare(strict_types=1);

namespace Drupal\opcult\Hook;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Xss;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Markup;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Template\Attribute;
use Drupal\address\AddressInterface;
use Drupal\file\FileInterface;
use Drupal\geofield\Plugin\Field\FieldType\GeofieldItem;
use Drupal\image\ImageStyleInterface;
use Drupal\media\MediaInterface;
use Drupal\node\NodeInterface;

/**
 * Hook implementations for opcult.
 */
class OpcultHooks {
  use StringTranslationTrait;

  /**
   * Constructs a new OpcultHooks.
   *
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Entity\EntityRepositoryInterface $entityRepository
   *   The entity repository.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The current user.
   */
  public function __construct(
    protected RouteMatchInterface $routeMatch,
    protected ThemeSettingsProvider $themeSettingsProvider,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected EntityRepositoryInterface $entityRepository,
    protected ModuleHandlerInterface $moduleHandler,
    protected AccountProxyInterface $currentUser,
  ) {
  }

  /**
   * Implements hook_preprocess_HOOK() for html.html.twig.
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    // Set entity type for adding a class to the body.
    foreach ($this->routeMatch->getParameters()->all() as $parameter) {
      if ($parameter instanceof FieldableEntityInterface) {
        $variables['entity_type_id'] = $parameter->getEntityTypeId();
        break;
      }
    }

    // Drives the manifest <link> choice in html.html.twig: drupal/pwa's own
    // config-driven /manifest.json when it will actually render its tags,
    // the static per-theme favicons/site.webmanifest otherwise. Mirrors
    // pwa_page_attachments()'s own gate (module enabled AND the current user
    // has 'access pwa') exactly, since a user denied that permission would
    // otherwise get neither set of tags at all.
    $variables['pwa_enabled'] = $this->moduleHandler->moduleExists('pwa') && $this->currentUser->hasPermission('access pwa');
    new CacheableMetadata()->addCacheContexts(['user.permissions'])->applyTo($variables);

    $hero_layout = $this->themeSettingsProvider->getSetting('hero_layout');
    if (is_string($hero_layout) && $hero_layout !== '') {
      /** @var array<string, mixed> $attributes */
      $attributes =& $variables['attributes'];
      /** @var list<string> $classes */
      $classes =& $attributes['class'];
      $classes[] = $hero_layout;
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for page.html.twig.
   *
   * Provides header image to serve as layout background.
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    $bg_image = $this->themeSettingsProvider->getSetting('background_image.mode') ?? 'mood_image';
    $mood_image_uri = NULL;
    if ($bg_image === 'mood_image' || $bg_image === 'mood_image_high_resolution') {
      $mood_image_uri = $this->getRouteEntityMoodImageUri();
    }
    elseif ($bg_image === 'global_image') {
      $mood_image_uri = $this->themeSettingsProvider->getSetting('background_image.path');
    }

    if (is_string($mood_image_uri)) {
      // The backdrop is a single non-responsive derivative (a CSS
      // background-image can't use srcset). It always renders at a 16:9
      // ratio, independent of whatever ratio the in-grid Header image
      // formatter uses: the backdrop is blurred and cropped with
      // background-size: cover, so it doesn't need to match the in-grid
      // ratio, and 16:9 suits full-bleed coverage on wide viewports better
      // than the taller ratios recommended for in-grid use. Resolution is a
      // separate, explicit site-builder choice via this theme setting
      // (medium 1200px vs. high 2000px) since a blurred backdrop rarely
      // needs full detail. The oc_16_9_* styles ship with the optional
      // openculturas_responsive_images module, so the backdrop follows the
      // installed module, also before its switch and after a revert. Until
      // the crops are migrated there are no oc_16_9 crops, and the styles
      // fall back to a centered 16:9 crop. Without the module, the backdrop
      // uses the header_image style.
      $width_tier = $bg_image === 'mood_image_high_resolution' ? 2000 : 1200;

      /** @var \Drupal\image\ImageStyleStorageInterface $imageStorage */
      $imageStorage = $this->entityTypeManager->getStorage('image_style');

      // Installing the module creates the oc_16_9_* styles but flushes no
      // render cache, so a page rendered before is invalidated by the style
      // list instead.
      new CacheableMetadata()
        ->addCacheTags($imageStorage->getEntityType()->getListCacheTags())
        ->applyTo($variables);

      $style_name = $this->moduleHandler->moduleExists('openculturas_responsive_images') ? 'oc_16_9_' . $width_tier : 'header_image';
      $mood_image_style = $imageStorage->load($style_name) ?? $imageStorage->load('header_image');
      if (!$mood_image_style instanceof ImageStyleInterface) {
        return;
      }

      $mood_image_bg = $mood_image_style->buildUrl($mood_image_uri);
      $variables['mood_image_bg'] = $mood_image_bg;
    }
  }

  /**
   * Returns the mood image file URI of the current node or term page.
   */
  private function getRouteEntityMoodImageUri(): ?string {
    /** @var \Drupal\node\NodeInterface|null $entity */
    $entity = $this->routeMatch->getParameter('node');
    if (!$entity instanceof NodeInterface) {
      /** @var \Drupal\taxonomy\TermInterface|null $entity */
      $entity = $this->routeMatch->getParameter('taxonomy_term');
    }

    if (!$entity instanceof ContentEntityInterface || !$entity->hasField('field_mood_image')) {
      return NULL;
    }

    $mood_image = $entity->get('field_mood_image')->entity;
    if (!$mood_image instanceof MediaInterface) {
      return NULL;
    }

    /** @var \Drupal\Core\Field\EntityReferenceFieldItemListInterface $field */
    $field = $mood_image->get('field_media_image');
    $references = $field->referencedEntities();
    $file = reset($references);
    return $file instanceof FileInterface ? $file->getFileUri() : NULL;
  }

  /**
   * Implements hook_preprocess_HOOK() for node.html.twig.
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    /** @var \Drupal\node\NodeInterface $node */
    $node = $variables['node'];
    // Provide classes based on certain fields.
    /** @var array<string, mixed> $attributes */
    $attributes =& $variables['attributes'];
    /** @var list<string> $classes */
    $classes =& $attributes['class'];
    if ($variables["view_mode"] === 'full' && $node->hasField('field_layout_switcher') && !$node->get('field_layout_switcher')->isEmpty()) {
      /** @var string $layout_switcher_value */
      $layout_switcher_value = $node->get('field_layout_switcher')->value;
      $classes[] = $layout_switcher_value;
    }

    if ($variables["view_mode"] === 'full' && $node->hasField('field_event_status') && !$node->get('field_event_status')->isEmpty()) {
      /** @var string $event_status_value */
      $event_status_value = $node->get('field_event_status')->value;
      $classes[] = $event_status_value;
    }

    // View mode full is built by Layout builder.
    if ($variables["view_mode"] !== 'full' && $node->bundle() === 'date' && $node->hasField('field_event_description') && !$node->get('field_event_description')->isEmpty()) {
      /** @var \Drupal\Core\Field\EntityReferenceFieldItemListInterface $list */
      $list = $node->get('field_event_description');
      $events = $list->referencedEntities();
      if ($events !== []) {
        $event = reset($events);
        if ($event instanceof NodeInterface) {
          $variables['label'] = $event->label();
        }
      }
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for field.html.twig.
   */
  #[Hook('preprocess_field')]
  public function preprocessField(array &$variables): void {
    /** @var array $element */
    $element = $variables['element'];
    // Adds a class depending on referenced entity to links of entity_reference fields.
    if ($variables['field_type'] === 'entity_reference' && is_array($variables['items'])) {
      foreach ($variables["items"] as $item) {
        /** @var array $item */
        $content = $item['content'] ?? NULL;
        $options = is_array($content) ? $content['#options'] ?? NULL : NULL;
        if ($item['attributes'] instanceof Attribute && is_array($options) && isset($options['entity_type'], $options['entity'])) {
          $entityType = $options['entity_type'];
          if (is_string($entityType)) {
            $item['attributes']->addClass('reference--' . $entityType);
            $entity = $options['entity'];
            if ($entity instanceof ContentEntityInterface) {
              $item['attributes']->addClass('reference--' . $entityType . '--' . $entity->bundle());
            }
          }
        }
      }
    }

    if ($variables['field_name'] === 'field_badges') {
      $fieldItems = $element['#items'];
      if ($fieldItems instanceof FieldItemListInterface && is_array($variables['items'])) {
        foreach ($variables['items'] as $delta => $item) {
          /** @var array $item */
          if (!$item['attributes'] instanceof Attribute) {
            continue;
          }

          $fieldItem = $fieldItems->get($delta);
          if ($fieldItem !== NULL) {
            $item['attributes']->addClass('badge--' . $fieldItem->getString());
          }
        }
      }
    }

    $this->preprocessFieldLicensesPopoverIds($variables, $element);

    if ($variables['field_name'] === 'field_content_paragraphs' && ($element['#view_mode'] ?? NULL) === 'synopsis') {
      // We want to provide a url as a fallback in case the body text for smart trim
      // is too short, but the entity has content in this field.
      $variables['url'] = NULL;
      $fieldableEntity = $element['#object'];
      if ($fieldableEntity instanceof FieldableEntityInterface && $fieldableEntity->hasLinkTemplate('canonical')) {
        $translatedEntity = $this->entityRepository->getTranslationFromContext($fieldableEntity);
        $variables['url'] = $translatedEntity->toUrl()->toString();
      }
    }
  }

  /**
   * Sets a deterministic popover id on each field_licenses item.
   *
   * Not Html::getUniqueId(): its per-request counter can desync from a
   * render cache hit, emitting the same id twice in one response.
   *
   * @param array $variables
   *   The field.html.twig variables, keyed by 'items'.
   * @param array $element
   *   The field render element, for '#object', '#view_mode', '#language'.
   */
  private function preprocessFieldLicensesPopoverIds(array &$variables, array $element): void {
    if ($variables['field_name'] !== 'field_licenses' || !is_array($variables['items'])) {
      return;
    }

    $fieldableEntity = $element['#object'];
    if (!$fieldableEntity instanceof FieldableEntityInterface) {
      return;
    }

    $entityId = $fieldableEntity->id() !== NULL ? (string) $fieldableEntity->id() : (string) $fieldableEntity->uuid();
    $viewMode = (string) ($element['#view_mode'] ?? '');
    $langcode = (string) ($element['#language'] ?? '');
    foreach ($variables['items'] as $delta => $item) {
      $variables['items'][$delta]['popover_id'] = Html::getId('popover--attribution-' . $fieldableEntity->getEntityTypeId() . '-' . $entityId . '-' . $delta . '-' . $viewMode . '-' . $langcode);
    }
  }

  /**
   * Implements hook_theme_suggestions_taxonomy_term_alter().
   */
  #[Hook('theme_suggestions_taxonomy_term_alter')]
  public function themeSuggestionsTaxonomyTermAlter(array &$suggestions, array $variables): void {
    /** @var array $elements */
    $elements = $variables['elements'];
    /** @var \Drupal\taxonomy\TermInterface $term */
    $term = $elements['#taxonomy_term'];
    /** @var string $view_mode */
    $view_mode = $elements['#view_mode'];
    $sanitized_view_mode = strtr($view_mode, '.', '_');
    // Add view mode theme suggestions.
    $suggestions[] = 'taxonomy_term__' . $sanitized_view_mode;
    $suggestions[] = 'taxonomy_term__' . $term->bundle() . '__' . $sanitized_view_mode;
    $suggestions[] = 'taxonomy_term__' . $term->id() . '__' . $sanitized_view_mode;
  }

  /**
   * Implements hook_preprocess_HOOK() for paragraph.html.twig.
   */
  #[Hook('preprocess_paragraph')]
  public function preprocessParagraph(array &$variables): void {
    $variables['address_links'] = NULL;
    /** @var \Drupal\paragraphs\ParagraphInterface $paragraph */
    $paragraph = $variables['paragraph'];
    // openculturas_address_links.address_service is a soft dependency: the
    // module is not a required dependency of this theme (see opcult.info.yml),
    // so this cannot be constructor-injected without breaking sites where it
    // is not installed.
    if ($paragraph->bundle() === 'address_data' && \Drupal::hasService('openculturas_address_links.address_service')) {
      $links = [];
      if ($paragraph->hasField('field_address_location') && !$paragraph->get('field_address_location')->isEmpty()) {
        /** @var \Drupal\geofield\Plugin\Field\FieldType\GeofieldItem|null $item */
        $item = $paragraph->get('field_address_location')->first();
        if ($item instanceof GeofieldItem) {
          /** @var \Drupal\openculturas_address_links\AddressService $addressService */
          $addressService = \Drupal::service('openculturas_address_links.address_service');
          if ($url = $addressService->buildUrlFromGeofield($item, 'directions')) {
            $links['directions'] = [
              '#type' => 'link',
              '#title' => $this->t('Navigation'),
              '#url' => $url,
              '#theme_wrappers' => [
                'container' => [
                  '#attributes' => [
                    'class' => [
                      'address-navigation',
                    ],
                  ],
                ],
              ],
            ];
          }
        }
      }

      if ($paragraph->hasField('field_address') && !$paragraph->get('field_address')->isEmpty()) {
        $item = $paragraph->get('field_address')->first();
        if ($item instanceof AddressInterface) {
          /** @var \Drupal\openculturas_address_links\AddressService $addressService */
          $addressService = \Drupal::service('openculturas_address_links.address_service');
          if ($url = $addressService->buildUrlFromAddress($item, 'public_transport')) {
            $links['public_transport'] = [
              '#type' => 'link',
              '#title' => $this->t('Public transport'),
              '#url' => $url,
              '#theme_wrappers' => [
                'container' => [
                  '#attributes' => [
                    'class' => [
                      'public-transport',
                    ],
                  ],
                ],
              ],
            ];
          }
        }
      }

      if ($links !== []) {
        $variables['address_links'] = $links;
      }
    }

    if ($paragraph->bundle() === 'member' && $paragraph->hasField('field_member') && !$paragraph->get('field_member')->isEmpty()) {
      /** @var \Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem|null $entityReferenceItem */
      $entityReferenceItem = $paragraph->get('field_member')->first();
      if (!$entityReferenceItem instanceof EntityReferenceItem) {
        return;
      }

      $variables['member_is_published'] = FALSE;
      $variables['user_has_edit_access'] = FALSE;
      /** @var \Drupal\node\NodeInterface|null $node */
      $node = $entityReferenceItem->entity ?? NULL;
      if (!$node instanceof NodeInterface) {
        return;
      }

      $variables['member_is_published'] = $node->isPublished();
      $variables['user_has_edit_access'] = $node->access('edit');
    }

    if ($paragraph->bundle() === 'wrapper_section' || $paragraph->bundle() === 'teaser_wrapper') {
      $variables['attributes']['class'][] = 'wrapper-paragraph';
    }
  }

  /**
   * Implements hook_theme_suggestions_HOOK_alter() for field.html.twig.
   *
   * Adds the view_mode of the field to the twig template suggestions.
   */
  #[Hook('theme_suggestions_field_alter')]
  public function themeSuggestionsFieldAlter(array &$suggestions, array $variables): void {
    // Add view_mode of the element (if available) to each field template suggestion.
    /** @var array $element */
    $element = $variables['element'];
    $viewMode = $element['#view_mode'] ?? NULL;
    if (!is_string($viewMode) || $viewMode === '') {
      return;
    }

    $result = [];
    foreach ($suggestions as $suggestion) {
      if (!is_string($suggestion)) {
        continue;
      }

      $result[] = $suggestion;
      $result[] = $suggestion . '__view_mode_' . $viewMode;
    }

    $suggestions = $result;
  }

  /**
   * Implements hook_preprocess_HOOK() for 'heading.html.twig'.
   */
  #[Hook('preprocess_heading')]
  public function preprocessHeading(array &$variables): void {
    $text = $variables['text'];
    if (is_string($text) && $text !== '') {
      $variables['text'] = Markup::create(Xss::filter($text, [
        'span',
        'abbr',
        'em',
      ]));
    }
  }

  /**
   * Implements hook_preprocess_image_widget().
   */
  #[Hook('preprocess_image_widget')]
  public function preprocessImageWidget(array &$variables): void {
    /** @var array $data */
    $data =& $variables['data'];
    // This prevents image widget templates from rendering preview container HTML
    // to users that do not have permission to access these previews.
    // @todo revisit in https://drupal.org/node/953034
    // @todo revisit in https://drupal.org/node/3114318
    $preview = $data['preview'] ?? NULL;
    if (is_array($preview) && ($preview['#access'] ?? TRUE) === FALSE) {
      unset($data['preview']);
    }
  }

  /**
   * Implements hook_preprocess_entity_moderation_form().
   *
   * Set custom moderation button text.
   */
  #[Hook('preprocess_entity_moderation_form')]
  public function preprocessEntityModerationForm(array &$variables): void {
    if (is_array($variables['form']) && is_array($variables['form']['submit']) && isset($variables['form']['submit']['#value'])) {
      $variables['form']['submit']['#value'] = $this->t('Set status');
    }
  }

}
