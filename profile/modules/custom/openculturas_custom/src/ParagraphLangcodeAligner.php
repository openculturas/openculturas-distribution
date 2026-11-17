<?php

declare(strict_types=1);

namespace Drupal\openculturas_custom;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Sql\DefaultTableMapping;
use Drupal\Core\Entity\Sql\SqlEntityStorageInterface;

/**
 * Gives the paragraphs of node fields the original language of their node.
 *
 * Paragraphs get the language of the node when an editor creates them in the
 * node form. Imports and APIs without a language context created them in the
 * default language of the site, and a later change of the node language did
 * not change them. The original language of such a paragraph differs from
 * its node, which breaks translations and the save of the node.
 *
 * The data is changed directly in the database, in all revisions, because
 * the entity API cannot change the original language of an entity:
 * - Without a translation in the node language, the original moves to the
 *   node language.
 * - With a translation in the node language, that translation becomes the
 *   original. The old original stays as a translation. Drupal stores the
 *   values of untranslatable fields only in the original language, so these
 *   values move to the new original.
 */
final readonly class ParagraphLangcodeAligner {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private EntityFieldManagerInterface $entityFieldManager,
    private Connection $database,
  ) {}

  /**
   * Lists the paragraph fields of nodes.
   *
   * @return list<string>
   *   The field names.
   */
  public function fieldNames(): array {
    $fieldNames = [];
    $storageDefinitions = $this->entityFieldManager->getFieldStorageDefinitions('node');
    foreach (array_keys($this->entityFieldManager->getFieldMapByFieldType('entity_reference_revisions')['node'] ?? []) as $fieldName) {
      if (isset($storageDefinitions[$fieldName]) && $storageDefinitions[$fieldName]->getSetting('target_type') === 'paragraph') {
        $fieldNames[] = (string) $fieldName;
      }
    }

    sort($fieldNames);
    return $fieldNames;
  }

  /**
   * Lists the paragraphs of a node field with another language than the node.
   *
   * The node is the parent of the paragraph. Paragraphs that the default or
   * the latest revision of more than one node references are not listed,
   * because they can have the language of only one node.
   *
   * @param string $fieldName
   *   The name of a paragraph field of nodes.
   *
   * @return array<int, array{node: int, langcode: string, swap: bool}>
   *   The node, its original language and whether the paragraph has a
   *   translation in that language, keyed by paragraph ID.
   */
  public function mismatchedParagraphs(string $fieldName): array {
    $mismatched = $this->mismatchQuery($fieldName);
    foreach (array_chunk(array_keys($mismatched), 1000) as $chunk) {
      foreach ($this->sharedAmong($fieldName, $chunk) as $paragraphId) {
        unset($mismatched[$paragraphId]);
      }
    }

    return $mismatched;
  }

  /**
   * Lists the paragraphs with another language that several nodes reference.
   *
   * Only the default and the latest revision of each node count.
   *
   * @param string $fieldName
   *   The name of a paragraph field of nodes.
   *
   * @return list<int>
   *   The paragraph IDs.
   */
  public function sharedMismatchedParagraphs(string $fieldName): array {
    $shared = [];
    foreach (array_chunk(array_keys($this->mismatchQuery($fieldName)), 1000) as $chunk) {
      $shared = [...$shared, ...$this->sharedAmong($fieldName, $chunk)];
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
   * @param int $nodeId
   *   The node of the paragraph. Its caches are invalidated.
   */
  public function alignParagraph(int $paragraphId, string $langcode, int $nodeId): void {
    $entityType = $this->entityTypeManager->getDefinition('paragraph');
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
    $this->entityTypeManager->getStorage('node')->resetCache([$nodeId]);
    Cache::invalidateTags(['paragraph:' . $paragraphId, 'node:' . $nodeId]);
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
   * Finds the paragraphs of a field with another language than their node.
   *
   * @param string $fieldName
   *   The name of a paragraph field of nodes.
   *
   * @return array<int, array{node: int, langcode: string, swap: bool}>
   *   The node, its original language and whether the paragraph has a
   *   translation in that language, keyed by paragraph ID.
   */
  private function mismatchQuery(string $fieldName): array {
    $table = 'node_revision__' . $fieldName;
    if (!$this->database->schema()->tableExists($table)) {
      return [];
    }

    $dataTable = (string) $this->entityTypeManager->getDefinition('paragraph')->getDataTable();
    $query = $this->database->select($dataTable, 'paragraph');
    $query->join('node_field_data', 'node', '[node].[nid] = [paragraph].[parent_id] AND [node].[default_langcode] = 1');
    // Only paragraphs that a revision of their parent references. This leaves
    // out orphaned paragraphs.
    $query->join($table, 'reference', '[reference].[entity_id] = [node].[nid] AND [reference].[' . $fieldName . '_target_id] = [paragraph].[id]');
    $query->leftJoin($dataTable, 'translation', '[translation].[id] = [paragraph].[id] AND [translation].[langcode] = [node].[langcode]');
    $query->condition('paragraph.default_langcode', 1);
    $query->condition('paragraph.parent_type', 'node');
    $query->condition('paragraph.parent_field_name', $fieldName);
    $query->where('[paragraph].[langcode] <> [node].[langcode]');
    $query->addField('paragraph', 'id');
    $query->addField('node', 'nid');
    $query->addField('node', 'langcode');
    $query->addExpression('COUNT([translation].[id])', 'swap');
    $query->groupBy('paragraph.id');
    $query->groupBy('node.nid');
    $query->groupBy('node.langcode');
    $query->orderBy('paragraph.id');

    $rows = [];
    foreach ($query->execute()?->fetchAll() ?? [] as $row) {
      $rows[(int) $row->id] = [
        'node' => (int) $row->nid,
        'langcode' => (string) $row->langcode,
        'swap' => (int) $row->swap > 0,
      ];
    }

    return $rows;
  }

  /**
   * Returns the given paragraphs that more than one node references.
   *
   * Only the default and the latest revision of each node count. Older
   * revisions can still reference a paragraph that a node shared before.
   *
   * @param string $fieldName
   *   The name of a paragraph field of nodes.
   * @param list<int> $paragraphIds
   *   The paragraph IDs to check.
   *
   * @return list<int>
   *   The paragraph IDs that more than one node references.
   */
  private function sharedAmong(string $fieldName, array $paragraphIds): array {
    if ($paragraphIds === []) {
      return [];
    }

    $latestRevisions = $this->database->select('node_revision', 'revision');
    $latestRevisions->addField('revision', 'nid');
    $latestRevisions->addExpression('MAX([revision].[vid])', 'vid');
    $latestRevisions->groupBy('revision.nid');

    $column = $fieldName . '_target_id';
    $query = $this->database->select('node_revision__' . $fieldName, 'reference');
    $query->leftJoin('node', 'node', '[node].[vid] = [reference].[revision_id]');
    $query->leftJoin($latestRevisions, 'latest', '[latest].[vid] = [reference].[revision_id]');
    $query->addField('reference', $column);
    $query->condition('reference.' . $column, $paragraphIds, 'IN');
    $query->where('[node].[vid] IS NOT NULL OR [latest].[vid] IS NOT NULL');
    $query->groupBy('reference.' . $column);
    $query->having('COUNT(DISTINCT [reference].[entity_id]) > 1');
    return array_values(array_map(intval(...), $query->execute()?->fetchCol() ?? []));
  }

}
