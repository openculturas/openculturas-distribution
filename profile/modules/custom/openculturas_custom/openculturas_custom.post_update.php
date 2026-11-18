<?php

declare(strict_types=1);

use Drupal\Core\Site\Settings;
use Drupal\openculturas_custom\ParagraphLangcodeAligner;
use Drupal\openculturas_custom\PeopleParagraphUnsharer;

/**
 * Implements hook_removed_post_updates().
 */
function openculturas_custom_removed_post_updates(): array {
  return [
    'openculturas_custom_post_update_set_allowed_values_function_for_field_status' => '2.2.0',
    'openculturas_custom_post_update_set_allowed_values_function_for_field_premiere' => '2.2.0',
    'openculturas_custom_post_update_grant_administer_openculturas_custom_configuration' => '2.2.0',
  ];
}

/**
 * Gives every node its own copy of a people paragraph shared with another node.
 */
function openculturas_custom_post_update_unshare_people_paragraphs(?array &$sandbox = NULL): string {
  $sandbox ??= [];
  $unsharer = \Drupal::service(PeopleParagraphUnsharer::class);
  if (!isset($sandbox['pending'])) {
    $pending = [];
    foreach ($unsharer->sharedReferences() as $nodeId => $owners) {
      $pending[] = [$nodeId, array_keys($owners)];
    }

    $sandbox['pending'] = $pending;
    $sandbox['total'] = count($pending);
    $sandbox['duplicates'] = 0;
  }

  /** @var list<array{int, list<int>}> $pending */
  $pending = $sandbox['pending'];
  /** @var int $duplicates */
  $duplicates = $sandbox['duplicates'];
  /** @var int $total */
  $total = $sandbox['total'];
  $batchSize = Settings::get('entity_update_batch_size', 50);
  foreach (array_splice($pending, 0, is_int($batchSize) ? $batchSize : 50) as [$nodeId, $targetIds]) {
    $duplicates += $unsharer->unshareNode($nodeId, $targetIds);
  }

  $sandbox['pending'] = $pending;
  $sandbox['duplicates'] = $duplicates;
  $sandbox['#finished'] = $total === 0 ? 1 : ($total - count($pending)) / $total;
  return $pending === [] ? sprintf('Created %d people paragraph duplicates for %d nodes.', $duplicates, $total) : '';
}

/**
 * Gives paragraphs of nodes the original language of their node.
 */
function openculturas_custom_post_update_use_parent_langcode_for_paragraphs(?array &$sandbox = NULL): string {
  // Core runs post-updates in alphabetical order. The name makes this update
  // run after openculturas_custom_post_update_unshare_people_paragraphs(),
  // because the duplicates of that update keep the language of the shared
  // paragraph.
  $sandbox ??= [];
  $aligner = \Drupal::service(ParagraphLangcodeAligner::class);
  if (!isset($sandbox['pending'])) {
    $pending = [];
    $shared = [];
    foreach ($aligner->fieldNames() as $fieldName) {
      foreach ($aligner->mismatchedParagraphs($fieldName) as $paragraphId => $target) {
        $pending[] = [$paragraphId, $target['langcode'], $target['parent']];
      }

      $shared = [...$shared, ...$aligner->sharedMismatchedParagraphs($fieldName)];
    }

    $sandbox['pending'] = $pending;
    $sandbox['total'] = count($pending);
    $sandbox['shared'] = $shared;
  }

  /** @var list<array{int, string, int}> $pending */
  $pending = $sandbox['pending'];
  /** @var int $total */
  $total = $sandbox['total'];
  $batchSize = Settings::get('entity_update_batch_size', 50);
  foreach (array_splice($pending, 0, is_int($batchSize) ? $batchSize : 50) as [$paragraphId, $langcode, $nodeId]) {
    $aligner->alignParagraph($paragraphId, $langcode, $nodeId);
  }

  $sandbox['pending'] = $pending;
  $sandbox['#finished'] = $total === 0 ? 1 : ($total - count($pending)) / $total;
  if ($pending !== []) {
    return '';
  }

  /** @var list<int> $shared */
  $shared = $sandbox['shared'];
  $message = sprintf('Changed the language of %d paragraphs.', $total);
  if ($shared !== []) {
    $message .= sprintf(' Skipped paragraphs that several nodes reference: %s.', implode(', ', $shared));
  }

  return $message;
}

/**
 * Gives nested paragraphs the original language of their parent paragraph.
 */
function openculturas_custom_post_update_use_parent_langcode_for_paragraphs_nested(?array &$sandbox = NULL): string {
  $sandbox ??= [];
  $aligner = \Drupal::service(ParagraphLangcodeAligner::class);
  /** @var list<array{int, string, int}> $pending */
  $pending = $sandbox['pending'] ?? [];
  /** @var int $passes */
  $passes = $sandbox['passes'] ?? 0;
  /** @var int $changed */
  $changed = $sandbox['changed'] ?? 0;
  /** @var list<int> $shared */
  $shared = $sandbox['shared'] ?? [];
  /** @var int $found */
  $found = $sandbox['found'] ?? 0;

  // Each pass handles one level of nesting: a changed paragraph can make its
  // own children differ from it. The passes stop when one finds nothing.
  if ($pending === [] && $passes < 10) {
    $shared = [];
    foreach ($aligner->fieldNames('paragraph') as $fieldName) {
      foreach ($aligner->mismatchedParagraphs($fieldName, 'paragraph') as $paragraphId => $target) {
        $pending[] = [$paragraphId, $target['langcode'], $target['parent']];
      }

      $shared = [...$shared, ...$aligner->sharedMismatchedParagraphs($fieldName, 'paragraph')];
    }

    $found = count($pending);
    $passes++;
  }

  $batchSize = Settings::get('entity_update_batch_size', 50);
  foreach (array_splice($pending, 0, is_int($batchSize) ? $batchSize : 50) as [$paragraphId, $langcode, $parentId]) {
    $aligner->alignParagraph($paragraphId, $langcode, $parentId, 'paragraph');
    $changed++;
  }

  $sandbox['pending'] = $pending;
  $sandbox['passes'] = $passes;
  $sandbox['changed'] = $changed;
  $sandbox['shared'] = $shared;
  $sandbox['found'] = $found;
  $finished = $pending === [] && ($found === 0 || $passes >= 10);
  $sandbox['#finished'] = $finished ? 1 : 0.5;
  if (!$finished) {
    return '';
  }

  $message = sprintf('Changed the language of %d nested paragraphs.', $changed);
  if ($shared !== []) {
    $message .= sprintf(' Skipped paragraphs that several paragraphs reference: %s.', implode(', ', $shared));
  }

  return $message;
}
