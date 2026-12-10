<?php

declare(strict_types=1);

namespace Drush\Commands\openculturas;

use Drush\Style\DrushStyle;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Marks the current origin templates of theme templates as checked.
 *
 * @see \Drush\Commands\openculturas\TemplateOrigins
 */
#[AsCommand(
  name: self::NAME,
  description: 'Marks the current origin templates of theme templates as checked.',
)]
final class TemplateOriginsAcceptCommand extends Command {

  public const string NAME = 'openculturas:template-origins:accept';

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
    $this->addArgument('themes', InputArgument::IS_ARRAY, 'Themes to accept. Defaults to the installed themes of the OpenCulturas profile.');
    $this->addOption('template', NULL, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Accept only this template (path relative to the theme directory). Can be repeated.');
    $this->addUsage(self::NAME . ' opcult --template=templates/node/node.html.twig');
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
    /** @var list<string> $templates */
    $templates = $input->getOption('template');
    if ($templates !== [] && count($themes) !== 1) {
      $io->error('The --template option requires exactly one theme.');
      return self::INVALID;
    }

    $lock = $this->templateOrigins->readLock();
    $accepted = 0;
    foreach ($themes as $theme) {
      $duplicates = $this->templateOrigins->duplicateTemplates($theme);
      if ($duplicates !== []) {
        $io->error(sprintf('Theme "%s" has duplicate template names: %s. The theme registry uses one of them depending on the file system order, so the accepted state would differ between machines. Give every template a unique file name first.', $theme, implode(', ', array_merge(...array_values($duplicates)))));
        return self::INVALID;
      }

      $current = $this->templateOrigins->currentState($theme);
      $locked = $lock[$theme] ?? [];
      $unknown = array_diff($templates, array_keys($current), array_keys($locked));
      if ($unknown !== []) {
        $io->error(sprintf('Theme "%s" has no template %s.', $theme, implode(', ', $unknown)));
        return self::INVALID;
      }

      $selected = $templates === [] ? array_keys($current + $locked) : $templates;
      $accepted += $this->accept($selected, $current, $locked);
      $lock[$theme] = $locked;
    }

    $this->templateOrigins->writeLock($lock);
    $io->success(sprintf('Accepted %d changed template origins.', $accepted));
    return self::SUCCESS;
  }

  /**
   * Copies the current origin of templates into the accepted state.
   *
   * @param list<string> $templates
   *   Templates to accept.
   * @param array<string, array{origin: string|null, hash: string|null}> $current
   *   Current state of the theme.
   * @param array<string, array{origin: string|null, hash: string|null}> $locked
   *   Accepted state of the theme. Templates the theme no longer has are
   *   removed.
   *
   * @return int
   *   Number of templates whose accepted state changed.
   */
  private function accept(array $templates, array $current, array &$locked): int {
    $changed = 0;
    foreach ($templates as $template) {
      if (($current[$template] ?? NULL) !== ($locked[$template] ?? NULL)) {
        $changed++;
      }

      if (isset($current[$template])) {
        $locked[$template] = $current[$template];
      }
      else {
        unset($locked[$template]);
      }
    }

    return $changed;
  }

}
