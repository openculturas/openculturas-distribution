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
    $this->addOption('field', NULL, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'A paragraph field of nodes. Default: all paragraph fields of nodes.');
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
    $fieldNames = is_array($fieldNames) && $fieldNames !== [] ? array_map(strval(...), $fieldNames) : $this->paragraphLangcodeAligner->fieldNames();

    $unknown = array_diff($fieldNames, $this->paragraphLangcodeAligner->fieldNames());
    if ($unknown !== []) {
      $io->error(sprintf('No paragraph field of nodes: %s.', implode(', ', $unknown)));
      return self::INVALID;
    }

    $rows = [];
    $pending = [];
    foreach ($fieldNames as $fieldName) {
      $mismatched = $this->paragraphLangcodeAligner->mismatchedParagraphs($fieldName);
      $shared = $this->paragraphLangcodeAligner->sharedMismatchedParagraphs($fieldName);
      if ($mismatched === [] && $shared === []) {
        continue;
      }

      $swaps = count(array_filter($mismatched, static fn(array $target): bool => $target['swap']));
      $rows[] = [$fieldName, count($mismatched) - $swaps, $swaps, $shared === [] ? '-' : implode(', ', $shared)];
      $pending += $mismatched;
    }

    if ($rows === []) {
      $io->success('All paragraphs have the original language of their node.');
      return self::SUCCESS;
    }

    $io->table(['Field', 'Move', 'Swap', 'Skipped (shared)'], $rows);
    $io->definitionList(
      ['Field' => 'Paragraph field of nodes.'],
      ['Move' => 'Paragraphs without a translation in the node language. They move to the node language.'],
      ['Swap' => 'Paragraphs with a translation in the node language. That translation becomes the original, the old original stays as a translation.'],
      ['Skipped (shared)' => 'IDs of paragraphs that more than one node references. They keep their language.'],
    );
    if ($pending === []) {
      return self::SUCCESS;
    }

    $io->caution('The change applies to all revisions and cannot be undone.');
    if (!$io->confirm(sprintf('Change the language of %d paragraphs?', count($pending)))) {
      $io->note('Nothing was changed.');
      return self::SUCCESS;
    }

    $io->progressStart(count($pending));
    foreach ($pending as $paragraphId => $target) {
      $this->paragraphLangcodeAligner->alignParagraph($paragraphId, $target['langcode'], $target['node']);
      $io->progressAdvance();
    }

    $io->progressFinish();
    $changed = count($pending);
    $io->success(sprintf('Changed the language of %d paragraphs.', $changed));
    return self::SUCCESS;
  }

}
