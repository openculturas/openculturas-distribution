<?php

declare(strict_types=1);

namespace Drupal\openculturas_pwa\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Provides an OS-aware "Add to Home Screen" call to action.
 *
 * Renders both an Android and an iOS segment and lets client-side JS reveal
 * whichever one applies, following the same convention for both: hidden via
 * CSS by default, an "is-visible" class added once eligible, so page/dynamic
 * caching stays unaffected by device detection either way. The two segments
 * reach "eligible" by different means because the platforms aren't
 * symmetric. Android is modeled on the `pwa_a2hs` submodule of the
 * contrib `pwa` project (not a dependency of this module - its own block is
 * not installed, only its approach is reused): it listens for the real
 * `beforeinstallprompt` event the browser fires when the site is
 * installable. Safari never fires that event and offers no programmatic
 * install API at all, so the iOS segment needed an extension beyond what
 * `pwa_a2hs` provides - it detects eligibility via user-agent sniffing
 * instead, the only method available on that platform. Both segments still
 * end up in the same observable state (hidden or revealed), so one generic
 * visibility check can treat them alike regardless of which one it is.
 */
#[Block(
  id: 'openculturas_pwa_install_cta',
  admin_label: new TranslatableMarkup('PWA install CTA'),
  category: new TranslatableMarkup('PWA'),
)]
class InstallCtaBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function defaultConfiguration(): array {
    return [
      'android_intro_text' => [
        'value' => '<p>Install this app for quicker access and an app-like experience.</p>',
        'format' => 'basic_html',
      ],
      'android_button_text' => 'Install app',
      'ios_intro_text' => [
        'value' => "<p>To install this app on your iPhone or iPad: tap the Share icon in your browser, then choose 'Add to Home Screen'.</p>",
        'format' => 'basic_html',
      ],
    ] + parent::defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   *
   * BlockPluginTrait::buildConfigurationForm() builds "label"/"label_display"
   * itself and merges blockForm()'s return value in via `$form +=
   * $this->blockForm(...)` - a shallow merge that never overwrites keys
   * already present, so setting #multilingual on $form['label'] from inside
   * blockForm() would silently have no effect. Overriding
   * buildConfigurationForm() instead, after the parent's own merge has
   * already happened, is the only point these two elements can actually be
   * reached.
   *
   * The top-level '#multilingual' => TRUE here matters just as much:
   * BlockFieldWidget::formElement() wraps this whole returned array inside
   * its own `$element['settings']` container (#type: container) *before*
   * merging it in via the same kind of `+=`. ContentTranslationHandler's
   * form walker stops at the first element with a #type it meets and checks
   * #multilingual right there - so without this top-level key, it never
   * even reaches the "android"/"ios" fieldsets below; it tags the whole
   * settings container in one go.
   */
  #[\Override]
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildConfigurationForm($form, $form_state);
    $form['#multilingual'] = TRUE;
    $form['label']['#multilingual'] = TRUE;
    $form['label_display']['#multilingual'] = TRUE;
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function blockForm($form, FormStateInterface $form_state): array {
    $form = parent::blockForm($form, $form_state);

    // Deliberately not '#tree' => FALSE: per
    // \Drupal\Core\Form\FormBuilder::doBuildForm() (~line 1117), #tree=>FALSE
    // doesn't just skip this one fieldset's own nesting level - it resets
    // #parents to [$key], i.e. back to the FORM ROOT, and every descendant
    // inherits that same FALSE unless it re-nests itself. That sent
    // "android_intro_text" etc. clean outside the "settings" subtree
    // BlockFieldWidget extracts for blockSubmit(), so they were never in the
    // values it re-roots - silently NULL, not merely nested one level off.
    // Leaving #tree unset lets these fieldsets inherit TRUE from the
    // ancestor "settings" container (#tree: TRUE) like any other field here,
    // keeping real nesting; blockSubmit() reads the nested path explicitly.
    //
    // #multilingual tells ContentTranslationHandler::entityFormSharedElements()
    // this fieldset's own content varies per language - without it, the
    // walker stops at the fieldset itself (since it has a #type and #title)
    // and never looks inside, so it tags the whole thing "(all languages)"
    // even though every field in it belongs to the translatable
    // field_block_ref this form is nested inside.
    $form['android'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Android'),
      '#multilingual' => TRUE,
    ];
    $form['android']['android_intro_text'] = [
      '#type' => 'text_format',
      '#title' => $this->t('Introduction text'),
      '#format' => $this->configuration['android_intro_text']['format'],
      '#default_value' => $this->configuration['android_intro_text']['value'],
    ];
    $form['android']['android_button_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Button text'),
      '#default_value' => $this->configuration['android_button_text'],
    ];

    $form['ios'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('iOS'),
      '#multilingual' => TRUE,
    ];
    $form['ios']['ios_intro_text'] = [
      '#type' => 'text_format',
      '#title' => $this->t('Introduction text'),
      '#format' => $this->configuration['ios_intro_text']['format'],
      '#default_value' => $this->configuration['ios_intro_text']['value'],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    parent::blockSubmit($form, $form_state);
    $this->configuration['android_intro_text'] = $form_state->getValue(['android', 'android_intro_text']);
    $this->configuration['android_button_text'] = $form_state->getValue(['android', 'android_button_text']);
    $this->configuration['ios_intro_text'] = $form_state->getValue(['ios', 'ios_intro_text']);
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    return [
      '#attached' => [
        'library' => ['openculturas_pwa/install_cta'],
      ],
      '#theme' => 'openculturas_pwa_install_cta',
      '#android_intro_text' => [
        '#type' => 'processed_text',
        '#text' => $this->configuration['android_intro_text']['value'],
        '#format' => $this->configuration['android_intro_text']['format'],
      ],
      '#android_button_text' => [
        '#markup' => $this->configuration['android_button_text'],
      ],
      '#ios_intro_text' => [
        '#type' => 'processed_text',
        '#text' => $this->configuration['ios_intro_text']['value'],
        '#format' => $this->configuration['ios_intro_text']['format'],
      ],
    ];
  }

}
