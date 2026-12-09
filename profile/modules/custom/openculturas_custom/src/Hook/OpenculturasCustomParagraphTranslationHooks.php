<?php

declare(strict_types=1);

namespace Drupal\openculturas_custom\Hook;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Element;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\paragraphs\Plugin\Field\FieldWidget\ParagraphsWidget;

/**
 * Shows untranslatable paragraph fields disabled on translation forms.
 *
 * Paragraph bundles in moderated content must hide untranslatable fields on
 * translation forms, otherwise a change to such a field fails in a draft. For
 * some bundles the hidden field tells what the paragraph refers to, for
 * example the person of a people paragraph. These fields are shown disabled
 * instead, so editors see what they translate.
 *
 * Bundles without translatable fields, such as teaser_node and teaser_term,
 * are not listed: Paragraphs keeps them closed on translation forms and shows
 * their summary, which already contains the referenced entity.
 */
class OpenculturasCustomParagraphTranslationHooks {

  /**
   * Paragraph bundles whose hidden untranslatable fields are shown disabled.
   */
  private const array BUNDLES = ['member'];

  /**
   * Implements hook_field_widget_single_element_WIDGET_TYPE_form_alter().
   *
   * @param array<string, mixed> $element
   *   The form element of one paragraph.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param array<string, mixed> $context
   *   The widget context.
   */
  #[Hook('field_widget_single_element_paragraphs_form_alter')]
  public function fieldWidgetSingleElementParagraphsFormAlter(array &$element, FormStateInterface $form_state, array $context): void {
    if (!in_array($element['#paragraph_type'] ?? NULL, self::BUNDLES, TRUE) || !isset($element['subform']) || !is_array($element['subform'])) {
      return;
    }

    $paragraph = $this->paragraph($element, $form_state, $context);
    // Paragraphs hides untranslatable fields only in a translation of a
    // bundle with the "Hide non translatable fields" setting.
    if (!$paragraph instanceof ParagraphInterface || $paragraph->isDefaultTranslation() || !$paragraph->isDefaultTranslationAffectedOnly()) {
      return;
    }

    foreach (Element::children($element['subform']) as $field_name) {
      if (!$paragraph->hasField($field_name) || !is_array($element['subform'][$field_name]) || ($element['subform'][$field_name]['#access'] ?? TRUE) !== FALSE) {
        continue;
      }

      $items = $paragraph->get($field_name);
      $definition = $items->getFieldDefinition();
      $is_paragraph_field = $definition->getType() === 'entity_reference_revisions' && $definition->getSetting('target_type') === 'paragraph';
      // A field without edit access is hidden for another reason.
      if ($definition->isTranslatable() || $is_paragraph_field || !$items->access('edit')) {
        continue;
      }

      $element['subform'][$field_name]['#access'] = TRUE;
      $element['subform'][$field_name]['#disabled'] = TRUE;
      if (isset($element['subform'][$field_name]['widget']) && is_array($element['subform'][$field_name]['widget'])) {
        $element['subform'][$field_name]['widget']['#after_build'][] = [ParagraphsWidget::class, 'addTranslatabilityClue'];
      }
    }
  }

  /**
   * Returns the paragraph of a paragraphs widget element.
   *
   * @param array<string, mixed> $element
   *   The form element of one paragraph.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param array<string, mixed> $context
   *   The widget context.
   */
  private function paragraph(array $element, FormStateInterface $form_state, array $context): ?ParagraphInterface {
    $items = $context['items'] ?? NULL;
    $parents = $element['#field_parents'] ?? NULL;
    if (!$items instanceof FieldItemListInterface || !is_array($parents) || !isset($context['delta'])) {
      return NULL;
    }

    $widget_state = WidgetBase::getWidgetState($parents, $items->getFieldDefinition()->getName(), $form_state);
    $paragraph = $widget_state['paragraphs'][$context['delta']]['entity'] ?? NULL;
    return $paragraph instanceof ParagraphInterface ? $paragraph : NULL;
  }

}
