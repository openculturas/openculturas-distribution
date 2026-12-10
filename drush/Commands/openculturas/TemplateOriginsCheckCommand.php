<?php

declare(strict_types=1);

namespace Drush\Commands\openculturas;

use Drush\Style\DrushStyle;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Reports theme templates whose origin template changed or disappeared.
 *
 * @see \Drush\Commands\openculturas\TemplateOrigins
 */
#[AsCommand(
  name: self::NAME,
  description: 'Reports theme templates whose origin template in the base theme or module changed or disappeared.',
)]
final class TemplateOriginsCheckCommand extends Command {

  public const string NAME = 'openculturas:template-origins:check';

  /**
   * Exit code if only warnings were found.
   */
  public const int WARNING = 1;

  /**
   * Exit code if at least one error was found.
   */
  public const int ERROR = 2;

  public function __construct(
    private readonly TemplateOrigins $templateOrigins,
  ) {
    parent::__construct();
  }

  public static function create(ContainerInterface $container): self {
    return new self(TemplateOrigins::create($container));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function configure(): void {
    $this->addArgument('themes', InputArgument::IS_ARRAY, 'Themes to check. Defaults to the installed themes of the OpenCulturas profile.');
    $this->addUsage(self::NAME);
    $this->addUsage(self::NAME . ' opcult');
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new DrushStyle($input, $output);
    /** @var list<string> $themes */
    $themes = $input->getArgument('themes') ?: $this->templateOrigins->defaultThemes();
    $lock = $this->templateOrigins->readLock();

    $rows = [];
    $hasDuplicates = FALSE;
    foreach ($themes as $theme) {
      $duplicates = $this->duplicateRows($theme);
      $hasDuplicates = $hasDuplicates || $duplicates !== [];
      $rows = [...$rows, ...$duplicates];
      $current = $this->templateOrigins->currentState($theme);
      $accepted = $lock[$theme] ?? [];
      foreach (array_unique([...array_keys($current), ...array_keys($accepted)]) as $template) {
        // The origin of a duplicate depends on the file system order, so a
        // comparison would give different results on different machines.
        if (in_array($template, array_column($duplicates, 2), TRUE)) {
          continue;
        }

        $finding = $this->compare($current[$template] ?? NULL, $accepted[$template] ?? NULL);
        if ($finding !== NULL) {
          $rows[] = [$finding[0], $theme, $template, $finding[1]];
        }
      }
    }

    if ($rows === []) {
      $io->success(sprintf('The origin templates of %s are unchanged.', implode(', ', $themes)));
      return self::SUCCESS;
    }

    usort($rows, static fn(array $a, array $b): int => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);
    $io->table(['Level', 'Theme', 'Template', 'Finding'], $rows);
    if ($hasDuplicates) {
      $io->note('Give every template of a theme a unique file name first. ' . TemplateOriginsAcceptCommand::NAME . ' refuses themes with duplicate template names.');
    }

    $io->note([
      'Review each template against its origin. Then accept the current state:',
      TemplateOriginsAcceptCommand::NAME . ' <theme> --template=<template>',
    ]);

    return in_array('error', array_column($rows, 0), TRUE) ? self::ERROR : self::WARNING;
  }

  /**
   * Reports templates of a theme that share their file name with another one.
   *
   * @return list<array{0: 'error', 1: string, 2: string, 3: string}>
   *   Table rows: level, theme, template, finding.
   */
  private function duplicateRows(string $theme): array {
    $rows = [];
    foreach ($this->templateOrigins->duplicateTemplates($theme) as $paths) {
      foreach ($paths as $template) {
        $others = array_values(array_diff($paths, [$template]));
        $rows[] = ['error', $theme, $template, sprintf('Duplicate template name, also at %s. The theme registry uses one of them depending on the file system order.', implode(', ', $others))];
      }
    }

    return $rows;
  }

  /**
   * Compares the current with the accepted origin of a template.
   *
   * @param array{origin: string|null, hash: string|null}|null $current
   *   Current origin, NULL if the theme no longer has the template.
   * @param array{origin: string|null, hash: string|null}|null $accepted
   *   Accepted origin, NULL if the template was never accepted.
   *
   * @return array{0: 'error'|'warning', 1: string}|null
   *   Level and description, or NULL if nothing changed.
   */
  private function compare(?array $current, ?array $accepted): ?array {
    if ($accepted === NULL) {
      return ['error', 'New template, not accepted yet' . ($current['origin'] ?? NULL ? sprintf(' (origin: %s)', $current['origin']) : '')];
    }

    if ($current === NULL) {
      return ['error', 'Template no longer exists in the theme'];
    }

    if ($accepted['origin'] === NULL) {
      return $current['origin'] === NULL ? NULL : ['warning', sprintf('Template now has an origin: %s', $current['origin'])];
    }

    if ($current['origin'] === NULL || $current['hash'] === NULL) {
      return ['error', sprintf('Origin no longer exists: %s', $accepted['origin'])];
    }

    if ($current['origin'] !== $accepted['origin']) {
      return ['warning', sprintf('Origin moved: %s -> %s', $accepted['origin'], $current['origin'])];
    }

    if ($current['hash'] !== $accepted['hash']) {
      return ['warning', sprintf('Origin changed: %s', $current['origin'])];
    }

    return NULL;
  }

}
