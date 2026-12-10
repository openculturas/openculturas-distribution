<?php

declare(strict_types=1);

namespace Drupal\Tests\openculturas\ExistingSite;

use Drupal\Tests\openculturas\ExistingSiteBase;
use Drush\Commands\openculturas\TemplateOrigins;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the detection of duplicate template names in profile themes.
 *
 * The theme registry uses one of two templates with the same file name,
 * depending on the order in which the file system lists the directories. Such
 * a theme renders differently on different machines.
 */
#[Group('openculturas')]
class TemplateOriginsTest extends ExistingSiteBase {

  public function testDuplicateFileNames(): void {
    $this->assertSame([], TemplateOrigins::duplicateFileNames([
      'templates/node/node.html.twig',
      'templates/block/block.html.twig',
    ]));

    $this->assertSame([
      'block.html.twig' => [
        'templates/block/block.html.twig',
        'templates/contrib/block.html.twig',
      ],
      'facets-item-list.html.twig' => [
        'templates/block/facets-item-list.html.twig',
        'templates/contrib/facets-item-list.html.twig',
        'templates/facets-item-list.html.twig',
      ],
    ], TemplateOrigins::duplicateFileNames([
      'templates/contrib/facets-item-list.html.twig',
      'templates/node/node.html.twig',
      'templates/facets-item-list.html.twig',
      'templates/contrib/block.html.twig',
      'templates/block/facets-item-list.html.twig',
      'templates/block/block.html.twig',
    ]));
  }

  public function testProfileThemesHaveUniqueTemplateNames(): void {
    $templateOrigins = TemplateOrigins::create($this->container);
    $themes = $templateOrigins->defaultThemes();
    $this->assertNotEmpty($themes);
    foreach ($themes as $theme) {
      $this->assertSame([], $templateOrigins->duplicateTemplates($theme), sprintf('Theme "%s" has duplicate template names.', $theme));
    }
  }

}
