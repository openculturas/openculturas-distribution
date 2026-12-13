<?php

declare(strict_types=1);

namespace Drupal\Tests\openculturas\ExistingSite;

use Drupal\Tests\openculturas\ExistingSiteBase;
use Drupal\Tests\openculturas\Traits\UserTrait;
use Drupal\field\FieldConfigInterface;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\ParagraphInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * Edits untranslatable paragraph fields of moderated nodes.
 *
 * Content moderation makes the paragraphs in the edit form of a moderated
 * node pending revisions. The untranslatable fields constraint rejects a
 * change to an untranslatable field of a pending revision, unless the bundle
 * hides untranslatable fields on translation forms. In the translation form
 * these fields are shown disabled, so editors can see what a paragraph
 * refers to.
 */
#[Group('openculturas')]
final class ModeratedParagraphUntranslatableFieldsTest extends ExistingSiteBase {

  use UserTrait;

  private const string LOCATION_VALUE = 'POINT(10.004077 51.705295)';

  private const string MEMBER_FIELD = 'field_people_reference[0][subform][field_member][0][target_id]';

  private const string PENDING_REVISION_ERROR = 'Non-translatable fields can only be changed when updating the current revision.';

  private const string ORIGINAL_LANGUAGE_ERROR = 'Non-translatable fields can only be changed when updating the original language.';

  /**
   * The settings override of the geocoder settings before the test.
   *
   * @var array<string, mixed>|null
   */
  private ?array $geocoderSettingsOverride = NULL;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // Saving a new address paragraph geocodes its address with an external
    // service. The test does not need the geocoding result. The override
    // applies only to saves in the test process. Form submissions do not save
    // the address paragraph with a changed address, so they do not geocode.
    $this->geocoderSettingsOverride = $GLOBALS['config']['geocoder.settings'] ?? NULL;
    $GLOBALS['config']['geocoder.settings']['geocoder_presave_disabled'] = TRUE;
    \Drupal::configFactory()->reset('geocoder.settings');
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    if ($this->geocoderSettingsOverride === NULL) {
      unset($GLOBALS['config']['geocoder.settings']);
    }
    else {
      $GLOBALS['config']['geocoder.settings'] = $this->geocoderSettingsOverride;
    }
    \Drupal::configFactory()->reset('geocoder.settings');
    parent::tearDown();
  }

  /**
   * Every translatable bundle with untranslatable fields hides them.
   */
  public function testBundlesHideUntranslatableFields(): void {
    $translation_manager = \Drupal::service('content_translation.manager');
    $field_manager = \Drupal::service('entity_field.manager');
    $bundles = \Drupal::service('entity_type.bundle.info')->getBundleInfo('paragraph');

    $failing_bundles = [];
    foreach (array_keys($bundles) as $bundle) {
      $bundle = (string) $bundle;
      if (!$translation_manager->isEnabled('paragraph', $bundle)) {
        continue;
      }
      foreach ($field_manager->getFieldDefinitions('paragraph', $bundle) as $definition) {
        if ($definition instanceof FieldConfigInterface && !$definition->isTranslatable()) {
          $settings = $translation_manager->getBundleTranslationSettings('paragraph', $bundle);
          if (empty($settings['untranslatable_fields_hide'])) {
            $failing_bundles[] = $bundle;
          }
          break;
        }
      }
    }

    $this->assertSame([], $failing_bundles, 'Paragraph bundles with untranslatable fields must hide them on translation forms.');
  }

  /**
   * Changes the person of a people paragraph in a draft.
   */
  public function testChangeMemberInDraft(): void {
    $first_profile = $this->createProfile();
    $second_profile = $this->createProfile();
    $member = Paragraph::create([
      'type' => 'member',
      'langcode' => 'de',
      'field_member' => $first_profile,
      'field_member_function' => 'Function ' . $this->randomMachineName(),
    ]);
    $node_id = $this->createLocation(['field_people_reference' => $member])->id();
    $this->assertNotNull($node_id);
    $this->loginWithRole('administrator');

    $this->drupalGet('/node/' . $node_id . '/edit', ['language' => \Drupal::languageManager()->getLanguage('en')]);
    $this->getSession()->getPage()->pressButton('field_people_reference_0_edit');
    $this->submitForm([
      self::MEMBER_FIELD => $second_profile->label() . ' (' . $second_profile->id() . ')',
      'moderation_state[0][state]' => 'draft',
    ], 'edit-submit');

    $this->assertSession()->pageTextNotContains(self::PENDING_REVISION_ERROR);
    $this->assertSession()->pageTextContains('has been updated.');
    $paragraph = $this->latestRevision($node_id)->get('field_people_reference')->entity;
    $this->assertInstanceOf(ParagraphInterface::class, $paragraph);
    $this->assertSame((string) $second_profile->id(), (string) $paragraph->get('field_member')->target_id);
  }

  /**
   * Shows the person of a people paragraph disabled in a translation.
   */
  public function testTranslationShowsMemberDisabled(): void {
    $profile = $this->createProfile();
    $member = Paragraph::create([
      'type' => 'member',
      'langcode' => 'de',
      'field_member' => $profile,
      'field_member_function' => 'Function ' . $this->randomMachineName(),
    ]);
    $node_id = $this->createLocation(['field_people_reference' => $member])->id();
    $this->assertNotNull($node_id);
    $this->loginWithRole('administrator');

    $this->drupalGet('/node/' . $node_id . '/translations/add/de/en', ['language' => \Drupal::languageManager()->getLanguage('en')]);

    $field = $this->assertSession()->fieldExists(self::MEMBER_FIELD);
    $this->assertTrue($field->hasAttribute('disabled'), 'The person field is disabled in the translation form.');

    $this->submitForm([], 'edit-submit');

    $this->assertSession()->pageTextNotContains(self::ORIGINAL_LANGUAGE_ERROR);
    $this->assertSession()->pageTextContains('has been updated.');
    $revision = $this->latestRevision($node_id);
    $this->assertTrue($revision->hasTranslation('en'));
    $paragraph = $revision->get('field_people_reference')->entity;
    $this->assertInstanceOf(ParagraphInterface::class, $paragraph);
    $this->assertSame((string) $profile->id(), (string) $paragraph->get('field_member')->target_id);
  }

  /**
   * Creates a published German profile.
   */
  private function createProfile(): NodeInterface {
    $profile = Node::create([
      'type' => 'profile',
      'langcode' => 'de',
      'title' => 'Untranslatable fields test profile ' . $this->randomMachineName(),
      'moderation_state' => 'published',
    ]);
    $profile->save();
    $this->markEntityForCleanup($profile);
    return $profile;
  }

  /**
   * Creates a published German location with an address paragraph.
   *
   * @param array<string, \Drupal\paragraphs\ParagraphInterface> $paragraphs
   *   Additional paragraphs, keyed by field name.
   */
  private function createLocation(array $paragraphs): NodeInterface {
    $address = Paragraph::create([
      'type' => 'address_data',
      'langcode' => 'de',
      'field_address' => [
        'country_code' => 'DE',
        'locality' => 'Northeim',
        'postal_code' => '37154',
        'address_line1' => 'Obere Str. 1',
      ],
      'field_address_location' => self::LOCATION_VALUE,
      'field_location_precision' => 'auto',
    ]);
    $node = Node::create([
      'type' => 'location',
      'langcode' => 'de',
      'title' => 'Untranslatable fields test location ' . $this->randomMachineName(),
      'moderation_state' => 'published',
      'field_address_data' => $address,
    ] + $paragraphs);
    $node->save();

    // Delete the node before its paragraphs.
    $this->markEntityForCleanup($node);
    $this->markEntityForCleanup($address);
    foreach ($paragraphs as $paragraph) {
      $this->markEntityForCleanup($paragraph);
    }
    return $node;
  }

  /**
   * Loads the latest revision of a node from storage.
   */
  private function latestRevision(int|string $node_id): NodeInterface {
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $storage->resetCache([$node_id]);

    $revision_id = $storage->getLatestRevisionId($node_id);
    $this->assertNotNull($revision_id);
    $revision = $storage->loadRevision($revision_id);
    $this->assertInstanceOf(NodeInterface::class, $revision);
    return $revision;
  }

}
