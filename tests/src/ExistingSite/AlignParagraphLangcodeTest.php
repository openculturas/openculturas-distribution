<?php

declare(strict_types=1);

namespace Drupal\Tests\openculturas\ExistingSite;

use Drupal\Tests\openculturas\ExistingSiteBase;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\openculturas_custom\ParagraphLangcodeAligner;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\ParagraphInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * Paragraphs get the original language of their node.
 *
 * The test aligns only its own paragraphs, so it does not change other
 * content of the site.
 *
 * @see \Drupal\openculturas_custom\ParagraphLangcodeAligner
 */
#[Group('openculturas')]
final class AlignParagraphLangcodeTest extends ExistingSiteBase {

  private const string FIELD_NAME = 'field_address_data';

  public function testParagraphWithoutTranslationMoves(): void {
    $paragraph = $this->createAddress('en', 'Moved');
    $node = $this->createLocation($paragraph);
    // A second revision, to check that every revision changes.
    $node->setNewRevision();
    $node->save();
    $paragraph_id = (int) $paragraph->id();

    $aligner = \Drupal::service(ParagraphLangcodeAligner::class);
    $this->assertSame(['node' => (int) $node->id(), 'langcode' => 'de', 'swap' => FALSE], $aligner->mismatchedParagraphs(self::FIELD_NAME)[$paragraph_id] ?? NULL);

    $aligner->alignParagraph($paragraph_id, 'de', (int) $node->id());

    $aligned = $this->loadParagraph($paragraph_id);
    $this->assertSame('de', $aligned->getUntranslated()->language()->getId());
    $this->assertSame(['de'], array_keys($aligned->getTranslationLanguages()));
    $this->assertSame('Moved', $aligned->get('field_address')->locality);
    $this->assertSame('auto', $aligned->get('field_location_precision')->value);
    $this->assertCount(0, $aligned->validate());
    $this->assertSame(['de'], $this->revisionLangcodes($paragraph_id));
    $this->assertArrayNotHasKey($paragraph_id, $aligner->mismatchedParagraphs(self::FIELD_NAME));
  }

  public function testTranslationInNodeLanguageBecomesOriginal(): void {
    $paragraph = $this->createAddress('en', 'English');
    $paragraph->addTranslation('de', $paragraph->toArray())->get('field_address')->locality = 'Deutsch';
    $node = $this->createLocation($paragraph);
    $paragraph_id = (int) $paragraph->id();

    $aligner = \Drupal::service(ParagraphLangcodeAligner::class);
    $this->assertTrue($aligner->mismatchedParagraphs(self::FIELD_NAME)[$paragraph_id]['swap'] ?? NULL);

    $aligner->alignParagraph($paragraph_id, 'de', (int) $node->id());

    $aligned = $this->loadParagraph($paragraph_id);
    $this->assertSame('de', $aligned->getUntranslated()->language()->getId());
    $this->assertSame('Deutsch', $aligned->getUntranslated()->get('field_address')->locality);
    $this->assertTrue($aligned->hasTranslation('en'));
    $this->assertSame('English', $aligned->getTranslation('en')->get('field_address')->locality);
    // Untranslatable fields are stored only in the original language.
    $this->assertSame('auto', $aligned->getUntranslated()->get('field_location_precision')->value);
    $this->assertCount(0, $aligned->validate());
    $this->assertSame(['de'], $this->revisionLangcodes($paragraph_id));
    $this->assertArrayNotHasKey($paragraph_id, $aligner->mismatchedParagraphs(self::FIELD_NAME));
  }

  public function testSharedParagraphIsSkipped(): void {
    $paragraph = $this->createAddress('en', 'Shared');
    $this->createLocation($paragraph);
    $paragraph_id = (int) $paragraph->id();
    $this->createLocation([
      'target_id' => $paragraph_id,
      'target_revision_id' => (int) $paragraph->getRevisionId(),
    ]);

    $aligner = \Drupal::service(ParagraphLangcodeAligner::class);
    $this->assertArrayNotHasKey($paragraph_id, $aligner->mismatchedParagraphs(self::FIELD_NAME));
    $this->assertContains($paragraph_id, $aligner->sharedMismatchedParagraphs(self::FIELD_NAME));
  }

  public function testOlderRevisionOfAnotherNodeDoesNotShare(): void {
    $paragraph = $this->createAddress('en', 'Owned');
    $owner = $this->createLocation($paragraph);
    $paragraph_id = (int) $paragraph->id();

    // Another node referenced the paragraph only in an older revision, as a
    // date cloned from an event did before its paragraphs were unshared.
    $other = $this->createLocation([
      'target_id' => $paragraph_id,
      'target_revision_id' => (int) $paragraph->getRevisionId(),
    ]);
    $replacement = $this->createAddress('de', 'Replacement');
    $this->markEntityForCleanup($replacement);
    $other->set(self::FIELD_NAME, $replacement);
    $other->setNewRevision();
    $other->save();

    // The save of the other node made it the parent. Make the owner the
    // parent again, as the unsharing did.
    $shared = $this->loadParagraph($paragraph_id);
    $shared->setParentEntity($owner, self::FIELD_NAME);
    $shared->setNewRevision(FALSE);
    $shared->save();

    $aligner = \Drupal::service(ParagraphLangcodeAligner::class);
    $this->assertSame((int) $owner->id(), $aligner->mismatchedParagraphs(self::FIELD_NAME)[$paragraph_id]['node'] ?? NULL);
    $this->assertNotContains($paragraph_id, $aligner->sharedMismatchedParagraphs(self::FIELD_NAME));
  }

  public function testFieldNamesListParagraphFieldsOfNodes(): void {
    $field_names = \Drupal::service(ParagraphLangcodeAligner::class)->fieldNames();
    foreach (['field_address_data', 'field_contact_data', 'field_people_reference', 'field_accessibility', 'field_content_paragraphs'] as $field_name) {
      $this->assertContains($field_name, $field_names);
    }
  }

  /**
   * Creates an address paragraph, as an import without language context did.
   */
  private function createAddress(string $langcode, string $locality): ParagraphInterface {
    return Paragraph::create([
      'type' => 'address_data',
      'langcode' => $langcode,
      'field_address' => ['country_code' => 'DE', 'locality' => $locality],
      'field_location_precision' => 'auto',
    ]);
  }

  /**
   * Creates a German location that references the address paragraph.
   *
   * @param \Drupal\paragraphs\ParagraphInterface|array<string, int> $address
   *   The paragraph or a reference to it.
   */
  private function createLocation(ParagraphInterface|array $address): NodeInterface {
    $node = Node::create([
      'type' => 'location',
      'langcode' => 'de',
      'title' => 'Align paragraph langcode test ' . $this->randomMachineName(),
      self::FIELD_NAME => $address,
    ]);
    $node->save();
    // Delete the nodes before the paragraphs.
    $this->markEntityForCleanup($node);
    if ($address instanceof ParagraphInterface) {
      $this->markEntityForCleanup($address);
    }

    return $node;
  }

  private function loadParagraph(int $paragraph_id): ParagraphInterface {
    $paragraph = \Drupal::entityTypeManager()->getStorage('paragraph')->load($paragraph_id);
    $this->assertInstanceOf(ParagraphInterface::class, $paragraph);
    return $paragraph;
  }

  /**
   * Returns the original languages of all revisions of a paragraph.
   *
   * @return list<string>
   *   The distinct langcodes.
   */
  private function revisionLangcodes(int $paragraph_id): array {
    $langcodes = \Drupal::database()->select('paragraphs_item_revision_field_data', 'revision')
      ->fields('revision', ['langcode'])
      ->condition('revision.id', $paragraph_id)
      ->condition('revision.default_langcode', 1)
      ->distinct()
      ->execute()?->fetchCol() ?? [];
    return array_values(array_map(strval(...), $langcodes));
  }

}
