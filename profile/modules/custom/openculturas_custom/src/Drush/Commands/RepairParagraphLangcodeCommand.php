<?php

declare(strict_types=1);

namespace Drupal\openculturas_custom\Drush\Commands;

use Drupal\openculturas_custom\ParagraphLangcodeAligner;
use Drush\Commands\AutowireTrait;
use Drush\Style\DrushStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Gives paragraphs the original language of their node.
 *
 * @see \Drupal\openculturas_custom\ParagraphLangcodeAligner
 */
#[AsCommand(
  name: self::NAME,
  description: 'Gives the paragraphs of node fields the original language of their node.',
)]
final class RepairParagraphLangcodeCommand extends Command {

  use AutowireTrait;

  public const string NAME = 'openculturas:repair-paragraph-langcode';

  public function __construct(
    private readonly ParagraphLangcodeAligner $paragraphLangcodeAligner,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function configure(): void {
    $this->addOption('field', NULL, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'A paragraph field of nodes. Default: all paragraph fields of nodes and of paragraphs.');
    $this->addUsage(self::NAME . ' --no');
    $this->addUsage(self::NAME . ' --field=field_address_data --yes');
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new DrushStyle($input, $output);
    $fieldNames = $input->getOption('field');
    $fieldNames = is_array($fieldNames) ? array_values(array_map(strval(...), $fieldNames)) : [];

    $unknown = array_diff($fieldNames, $this->paragraphLangcodeAligner->fieldNames());
    if ($unknown !== []) {
      $io->error(sprintf('No paragraph field of nodes: %s.', implode(', ', $unknown)));
      return self::INVALID;
    }

    $fields = $this->fields($fieldNames);
    [$rows, $pending] = $this->summary($fields);
    if ($rows === []) {
      $io->success('All paragraphs have the original language of their parent.');
      return self::SUCCESS;
    }

    $io->table(['Parent', 'Field', 'Move', 'Swap', 'Skipped (shared)'], $rows);
    $io->definitionList(
      ['Parent' => 'Entity type of the parent: node, or paragraph for nested paragraphs.'],
      ['Field' => 'Paragraph field of the parent.'],
      ['Move' => 'Paragraphs without a translation in the parent language. They move to the parent language.'],
      ['Swap' => 'Paragraphs with a translation in the parent language. That translation becomes the original, the old original stays as a translation.'],
      ['Skipped (shared)' => 'IDs of paragraphs that more than one parent references. They keep their language.'],
    );
    if ($pending === 0) {
      return self::SUCCESS;
    }

    $io->caution('The change applies to all revisions and cannot be undone. Nested paragraphs follow their parent paragraph, so more of them can change than listed.');
    if (!$io->confirm(sprintf('Change the language of %d paragraphs?', $pending))) {
      $io->note('Nothing was changed.');
      return self::SUCCESS;
    }

    $changed = 0;
    foreach ($fields as [$parentType, $fieldName]) {
      if ($parentType === 'node') {
        $changed += $this->alignField($fieldName, 'node');
      }
    }

    if ($fieldNames === []) {
      $changed += $this->alignNested();
    }

    $io->success(sprintf('Changed the language of %d paragraphs.', $changed));
    return self::SUCCESS;
  }

  /**
   * Returns the fields to check.
   *
   * Nested paragraphs only count without --field, because they follow the
   * paragraphs of all fields.
   *
   * @param list<string> $fieldNames
   *   The node fields from --field, or an empty list for all fields.
   *
   * @return list<array{string, string}>
   *   The parent entity type and the field name of each field.
   */
  private function fields(array $fieldNames): array {
    if ($fieldNames !== []) {
      return array_map(static fn(string $fieldName): array => ['node', $fieldName], $fieldNames);
    }

    $fields = [];
    foreach (ParagraphLangcodeAligner::PARENT_TYPES as $parentType) {
      foreach ($this->paragraphLangcodeAligner->fieldNames($parentType) as $fieldName) {
        $fields[] = [$parentType, $fieldName];
      }
    }

    return $fields;
  }

  /**
   * Counts the paragraphs to change per field.
   *
   * @param list<array{string, string}> $fields
   *   The parent entity type and the field name of each field.
   *
   * @return array{list<list<int|string>>, int}
   *   The table rows of the fields with paragraphs to change or to skip, and
   *   the number of paragraphs to change.
   */
  private function summary(array $fields): array {
    $rows = [];
    $pending = 0;
    foreach ($fields as [$parentType, $fieldName]) {
      $mismatched = $this->paragraphLangcodeAligner->mismatchedParagraphs($fieldName, $parentType);
      $shared = $this->paragraphLangcodeAligner->sharedMismatchedParagraphs($fieldName, $parentType);
      if ($mismatched === [] && $shared === []) {
        continue;
      }

      $swaps = count(array_filter($mismatched, static fn(array $target): bool => $target['swap']));
      $rows[] = [$parentType, $fieldName, count($mismatched) - $swaps, $swaps, $shared === [] ? '-' : implode(', ', $shared)];
      $pending += count($mismatched);
    }

    return [$rows, $pending];
  }

  /**
   * Changes the language of nested paragraphs, one level per pass.
   *
   * @return int
   *   The number of changed paragraphs.
   */
  private function alignNested(): int {
    $changed = 0;
    for ($pass = 0; $pass < 10; $pass++) {
      $changedInPass = 0;
      foreach ($this->paragraphLangcodeAligner->fieldNames('paragraph') as $fieldName) {
        $changedInPass += $this->alignField($fieldName, 'paragraph');
      }

      $changed += $changedInPass;
      if ($changedInPass === 0) {
        break;
      }
    }

    return $changed;
  }

  /**
   * Changes the language of the mismatched paragraphs of one field.
   *
   * @return int
   *   The number of changed paragraphs.
   */
  private function alignField(string $fieldName, string $parentType): int {
    $mismatched = $this->paragraphLangcodeAligner->mismatchedParagraphs($fieldName, $parentType);
    foreach ($mismatched as $paragraphId => $target) {
      $this->paragraphLangcodeAligner->alignParagraph($paragraphId, $target['langcode'], $target['parent'], $parentType);
    }

    return count($mismatched);
  }

}
