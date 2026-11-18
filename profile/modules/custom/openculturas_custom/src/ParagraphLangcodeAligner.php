<?php

declare(strict_types=1);

namespace Drupal\openculturas_custom;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Sql\DefaultTableMapping;
use Drupal\Core\Entity\Sql\SqlEntityStorageInterface;

/**
 * Gives paragraphs the original language of their parent.
 *
 * The parent is a node or, for nested paragraphs, another paragraph.
 * Paragraphs get the language of the node when an editor creates them in the
 * node form. Imports and APIs without a language context created them in the
 * default language of the site, and a later change of the node language did
 * not change them. The original language of such a paragraph differs from
 * its parent, which breaks translations and the save of the node.
 *
 * The data is changed directly in the database, in all revisions, because
 * the entity API cannot change the original language of an entity:
 * - Without a translation in the parent language, the original moves to the
 *   parent language.
 * - With a translation in the parent language, that translation becomes the
 *   original. The old original stays as a translation. Drupal stores the
 *   values of untranslatable fields only in the original language, so these
 *   values move to the new original.
 */
final class ParagraphLangcodeAligner {

  /**
   * The entity types that can be the parent of a paragraph.
   */
  public const PARENT_TYPES = ['node', 'paragraph'];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityFieldManagerInterface $entityFieldManager,
    private readonly Connection $database,
  ) {}

  /**
   * Lists the paragraph fields of an entity type.
   *
   * @param string $parentType
   *   The entity type ID of the parent: "node" or "paragraph".
   *
   * @return list<string>
   *   The field names.
   */
  public function fieldNames(string $parentType = 'node'): array {
    $fieldNames = [];
    $storageDefinitions = $this->entityFieldManager->getFieldStorageDefinitions($parentType);
    foreach (array_keys($this->entityFieldManager->getFieldMapByFieldType('entity_reference_revisions')[$parentType] ?? []) as $fieldName) {
      if (isset($storageDefinitions[$fieldName]) && $storageDefinitions[$fieldName]->getSetting('target_type') === 'paragraph') {
        $fieldNames[] = (string) $fieldName;
      }
    }

    sort($fieldNames);
    return $fieldNames;
  }

  /**
   * Lists the paragraphs of a field with another language than their parent.
   *
   * Paragraphs that the default or the latest revision of more than one
   * parent references are not listed, because they can have the language of
   * only one parent.
   *
   * @param string $fieldName
   *   The name of a paragraph field of the parent entity type.
   * @param string $parentType
   *   The entity type ID of the parent: "node" or "paragraph".
   *
   * @return array<int, array{parent: int, langcode: string, swap: bool}>
   *   The parent, its original language and whether the paragraph has a
   *   translation in that language, keyed by paragraph ID.
   */
  public function mismatchedParagraphs(string $fieldName, string $parentType = 'node'): array {
    $mismatched = $this->mismatchQuery($fieldName, $parentType);
    foreach (array_chunk(array_keys($mismatched), 1000) as $chunk) {
      foreach ($this->sharedAmong($fieldName, $parentType, $chunk) as $paragraphId) {
        unset($mismatched[$paragraphId]);
      }
    }

    return $mismatched;
  }

  /**
   * Lists the paragraphs with another language that several parents reference.
   *
   * Only the default and the latest revision of each parent count.
   *
   * @param string $fieldName
   *   The name of a paragraph field of the parent entity type.
   * @param string $parentType
   *   The entity type ID of the parent: "node" or "paragraph".
   *
   * @return list<int>
   *   The paragraph IDs.
   */
  public function sharedMismatchedParagraphs(string $fieldName, string $parentType = 'node'): array {
    $shared = [];
    foreach (array_chunk(array_keys($this->mismatchQuery($fieldName, $parentType)), 1000) as $chunk) {
      $shared = [...$shared, ...$this->sharedAmong($fieldName, $parentType, $chunk)];
    }

    sort($shared);
    return $shared;
  }

  /**
   * Changes the original language of a paragraph in all its revisions.
   *
   * @param int $paragraphId
   *   The paragraph ID.
   * @param string $langcode
   *   The new original language.
   * @param int $parentId
   *   The parent of the paragraph. Its caches are invalidated.
   * @param string $parentType
   *   The entity type ID of the parent: "node" or "paragraph".
   */
  public function alignParagraph(int $paragraphId, string $langcode, int $parentId, string $parentType = 'node'): void {
    $entityType = $this->entityType('paragraph');
    $storage = $this->entityTypeManager->getStorage('paragraph');
    $tableMapping = $storage instanceof SqlEntityStorageInterface ? $storage->getTableMapping() : NULL;
    if (!$tableMapping instanceof DefaultTableMapping) {
      throw new \LogicException('Paragraphs need the SQL entity storage.');
    }

    $baseTable = (string) $entityType->getBaseTable();
    $revisionTable = (string) $entityType->getRevisionTable();
    $dataTable = (string) $entityType->getDataTable();
    $revisionDataTable = (string) $entityType->getRevisionDataTable();
    $bundle = $this->database->select($baseTable, 'paragraph')
      ->fields('paragraph', ['type'])
      ->condition('paragraph.id', $paragraphId)
      ->execute()?->fetchField();
    if (!is_string($bundle)) {
      return;
    }

    // The translatability of each field table, keyed by table name.
    $fieldTables = [];
    $revisionFieldTables = [];
    foreach ($this->entityFieldManager->getFieldDefinitions('paragraph', $bundle) as $fieldDefinition) {
      $storageDefinition = $fieldDefinition->getFieldStorageDefinition();
      if ($tableMapping->requiresDedicatedTableStorage($storageDefinition)) {
        $fieldTables[$tableMapping->getDedicatedDataTableName($storageDefinition)] = $fieldDefinition->isTranslatable();
        $revisionFieldTables[$tableMapping->getDedicatedRevisionTableName($storageDefinition)] = $fieldDefinition->isTranslatable();
      }
    }

    $transaction = $this->database->startTransaction();
    try {
      $this->database->update($baseTable)
        ->fields(['langcode' => $langcode])
        ->condition('id', $paragraphId)
        ->execute();
      $this->database->update($revisionTable)
        ->fields(['langcode' => $langcode])
        ->condition('id', $paragraphId)
        ->execute();

      $this->alignRows($dataTable, $fieldTables, 'id', $paragraphId, 'entity_id', $langcode);
      $revisionIds = $this->database->select($revisionTable, 'revision')
        ->fields('revision', ['revision_id'])
        ->condition('revision.id', $paragraphId)
        ->execute()?->fetchCol() ?? [];
      foreach ($revisionIds as $revisionId) {
        $this->alignRows($revisionDataTable, $revisionFieldTables, 'revision_id', (int) $revisionId, 'revision_id', $langcode);
      }
    }
    catch (\Throwable $throwable) {
      $transaction->rollBack();
      throw $throwable;
    }

    unset($transaction);
    $storage->resetCache([$paragraphId]);
    $this->entityTypeManager->getStorage($parentType)->resetCache([$parentId]);
    Cache::invalidateTags(['paragraph:' . $paragraphId, $parentType . ':' . $parentId]);
  }

  /**
   * Changes the original language of one paragraph or paragraph revision.
   *
   * @param string $dataTable
   *   The data table or the revision data table.
   * @param array<string, bool> $fieldTables
   *   The translatability of the matching dedicated field tables, keyed by
   *   table name.
   * @param string $dataKey
   *   The ID column of the data table.
   * @param int $value
   *   The paragraph ID or the revision ID.
   * @param string $fieldKey
   *   The ID column of the field tables.
   * @param string $langcode
   *   The new original language.
   */
  private function alignRows(string $dataTable, array $fieldTables, string $dataKey, int $value, string $fieldKey, string $langcode): void {
    $original = $this->database->select($dataTable, 'row')
      ->fields('row', ['langcode'])
      ->condition('row.' . $dataKey, $value)
      ->condition('row.default_langcode', 1)
      ->execute()?->fetchField();
    if (!is_string($original) || $original === $langcode) {
      return;
    }

    $hasTranslation = (bool) $this->database->select($dataTable, 'row')
      ->fields('row', ['langcode'])
      ->condition('row.' . $dataKey, $value)
      ->condition('row.langcode', $langcode)
      ->range(0, 1)
      ->execute()?->fetchField();
    if ($hasTranslation) {
      $hasSource = $this->database->schema()->fieldExists($dataTable, 'content_translation_source');
      $this->database->update($dataTable)
        ->fields(['default_langcode' => 1] + ($hasSource ? ['content_translation_source' => 'und'] : []))
        ->condition($dataKey, $value)
        ->condition('langcode', $langcode)
        ->execute();
      $this->database->update($dataTable)
        ->fields(['default_langcode' => 0] + ($hasSource ? ['content_translation_source' => $langcode] : []))
        ->condition($dataKey, $value)
        ->condition('langcode', $original)
        ->execute();
      // Rows of untranslatable fields in another language than the original
      // are ignored when the paragraph is loaded, so they are replaced.
      $this->moveFieldRows(array_keys(array_filter($fieldTables, static fn(bool $translatable): bool => !$translatable)), $fieldKey, $value, $original, $langcode, TRUE);
      return;
    }

    $this->database->update($dataTable)
      ->fields(['langcode' => $langcode])
      ->condition($dataKey, $value)
      ->condition('langcode', $original)
      ->execute();
    $this->moveFieldRows(array_keys($fieldTables), $fieldKey, $value, $original, $langcode);
  }

  /**
   * Moves the field values of a paragraph or revision to another language.
   *
   * @param list<string> $fieldTables
   *   The dedicated field tables.
   * @param string $fieldKey
   *   The ID column of the field tables.
   * @param int $value
   *   The paragraph ID or the revision ID.
   * @param string $from
   *   The old language.
   * @param string $to
   *   The new language.
   * @param bool $replace
   *   TRUE to delete existing values in the new language first.
   */
  private function moveFieldRows(array $fieldTables, string $fieldKey, int $value, string $from, string $to, bool $replace = FALSE): void {
    foreach ($fieldTables as $fieldTable) {
      if ($replace) {
        $this->database->delete($fieldTable)
          ->condition($fieldKey, $value)
          ->condition('langcode', $to)
          ->execute();
      }

      $this->database->update($fieldTable)
        ->fields(['langcode' => $to])
        ->condition($fieldKey, $value)
        ->condition('langcode', $from)
        ->execute();
    }
  }

  /**
   * Finds the paragraphs of a field with another language than their parent.
   *
   * @param string $fieldName
   *   The name of a paragraph field of the parent entity type.
   * @param string $parentType
   *   The entity type ID of the parent: "node" or "paragraph".
   *
   * @return array<int, array{parent: int, langcode: string, swap: bool}>
   *   The parent, its original language and whether the paragraph has a
   *   translation in that language, keyed by paragraph ID.
   */
  private function mismatchQuery(string $fieldName, string $parentType): array {
    $tables = $this->parentTables($fieldName, $parentType);
    if ($tables === NULL) {
      return [];
    }

    $dataTable = (string) $this->entityType('paragraph')->getDataTable();
    $query = $this->database->select($dataTable, 'paragraph');
    $query->join($tables['data'], 'parent', '[parent].[' . $tables['id'] . '] = [paragraph].[parent_id] AND [parent].[default_langcode] = 1');
    // Only paragraphs that a revision of their parent references. This leaves
    // out orphaned paragraphs.
    $query->join($tables['reference'], 'reference', '[reference].[entity_id] = [parent].[' . $tables['id'] . '] AND [reference].[' . $fieldName . '_target_id] = [paragraph].[id]');
    $query->leftJoin($dataTable, 'translation', '[translation].[id] = [paragraph].[id] AND [translation].[langcode] = [parent].[langcode]');
    $query->condition('paragraph.default_langcode', 1);
    $query->condition('paragraph.parent_type', $parentType);
    $query->condition('paragraph.parent_field_name', $fieldName);
    $query->where('[paragraph].[langcode] <> [parent].[langcode]');
    $query->addField('paragraph', 'id');
    $query->addField('parent', $tables['id'], 'parent_id');
    $query->addField('parent', 'langcode');
    $query->addExpression('COUNT([translation].[id])', 'swap');
    $query->groupBy('paragraph.id');
    $query->groupBy('parent.' . $tables['id']);
    $query->groupBy('parent.langcode');
    $query->orderBy('paragraph.id');

    $rows = [];
    foreach ($query->execute()?->fetchAll() ?? [] as $row) {
      $rows[(int) $row->id] = [
        'parent' => (int) $row->parent_id,
        'langcode' => (string) $row->langcode,
        'swap' => (int) $row->swap > 0,
      ];
    }

    return $rows;
  }

  /**
   * Returns the given paragraphs that more than one parent references.
   *
   * Only the default and the latest revision of each parent count. Older
   * revisions can still reference a paragraph that a node shared before.
   *
   * @param string $fieldName
   *   The name of a paragraph field of the parent entity type.
   * @param string $parentType
   *   The entity type ID of the parent: "node" or "paragraph".
   * @param list<int> $paragraphIds
   *   The paragraph IDs to check.
   *
   * @return list<int>
   *   The paragraph IDs that more than one parent references.
   */
  private function sharedAmong(string $fieldName, string $parentType, array $paragraphIds): array {
    $tables = $this->parentTables($fieldName, $parentType);
    if ($paragraphIds === [] || $tables === NULL) {
      return [];
    }

    $latestRevisions = $this->database->select($tables['revision'], 'revision');
    $latestRevisions->addField('revision', $tables['id']);
    $latestRevisions->addExpression('MAX([revision].[' . $tables['revision_id'] . '])', 'revision_id');
    $latestRevisions->groupBy('revision.' . $tables['id']);

    $column = $fieldName . '_target_id';
    $query = $this->database->select($tables['reference'], 'reference');
    $query->leftJoin($tables['base'], 'parent', '[parent].[' . $tables['revision_id'] . '] = [reference].[revision_id]');
    $query->leftJoin($latestRevisions, 'latest', '[latest].[revision_id] = [reference].[revision_id]');
    $query->addField('reference', $column);
    $query->condition('reference.' . $column, $paragraphIds, 'IN');
    $query->where('[parent].[' . $tables['revision_id'] . '] IS NOT NULL OR [latest].[revision_id] IS NOT NULL');
    $query->groupBy('reference.' . $column);
    $query->having('COUNT(DISTINCT [reference].[entity_id]) > 1');
    return array_values(array_map(intval(...), $query->execute()?->fetchCol() ?? []));
  }

  /**
   * Returns the tables of a parent entity type and its paragraph field.
   *
   * @param string $fieldName
   *   The name of a paragraph field of the parent entity type.
   * @param string $parentType
   *   The entity type ID of the parent: "node" or "paragraph".
   *
   * @return array{base: string, data: string, revision: string, reference: string, id: string, revision_id: string}|null
   *   The table and column names, or NULL if the field has no table.
   */
  private function parentTables(string $fieldName, string $parentType): ?array {
    $storage = $this->entityTypeManager->getStorage($parentType);
    $tableMapping = $storage instanceof SqlEntityStorageInterface ? $storage->getTableMapping() : NULL;
    $storageDefinition = $this->entityFieldManager->getFieldStorageDefinitions($parentType)[$fieldName] ?? NULL;
    if (!$tableMapping instanceof DefaultTableMapping || $storageDefinition === NULL) {
      return NULL;
    }

    $reference = $tableMapping->getDedicatedRevisionTableName($storageDefinition);
    if (!$this->database->schema()->tableExists($reference)) {
      return NULL;
    }

    $entityType = $this->entityType($parentType);
    return [
      'base' => (string) $entityType->getBaseTable(),
      'data' => (string) $entityType->getDataTable(),
      'revision' => (string) $entityType->getRevisionTable(),
      'reference' => $reference,
      'id' => (string) $entityType->getKey('id'),
      'revision_id' => (string) $entityType->getKey('revision'),
    ];
  }

  /**
   * Returns the definition of an entity type.
   */
  private function entityType(string $entityTypeId): EntityTypeInterface {
    $entityType = $this->entityTypeManager->getDefinition($entityTypeId);
    if (!$entityType instanceof EntityTypeInterface) {
      throw new \LogicException(sprintf('The entity type %s does not exist.', $entityTypeId));
    }

    return $entityType;
  }

}
