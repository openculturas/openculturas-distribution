<?php

declare(strict_types=1);

namespace Drupal\Tests\openculturas\ExistingSiteJavascript;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Session\AccountInterface;
use Drupal\Tests\openculturas\ExistingSiteJSTestBase;
use Drupal\Tests\openculturas\Traits\UserTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that the AJAX flag link stays on the page after a flag action.
 *
 * The "actionLinkFlash" command of the flag module removes the whole flag
 * element when the message animation ends and the element contains no "a"
 * element. A theme that renders the flag link with another element loses the
 * link until the next page load.
 */
#[Group('openculturas')]
class FlagLinkAfterActionTest extends ExistingSiteJSTestBase {

  use UserTrait;

  /**
   * The default theme to restore after the test, if the test changed it.
   */
  private ?string $originalDefaultTheme = NULL;

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    if ($this->originalDefaultTheme !== NULL) {
      $this->setDefaultTheme($this->originalDefaultTheme);
    }
    parent::tearDown();
  }

  /**
   * The bookmark link is still present after flag and unflag.
   */
  #[DataProvider('themeProvider')]
  public function testBookmarkLinkRemainsAfterAction(string $theme): void {
    $currentDefaultTheme = \Drupal::config('system.theme')->get('default');
    if ($currentDefaultTheme !== $theme) {
      $this->originalDefaultTheme = $currentDefaultTheme;
      $this->setDefaultTheme($theme);
    }

    $account = $this->createUser([
      'access content',
      'flag bookmark_node',
      'unflag bookmark_node',
    ]);
    $this->assertInstanceOf(AccountInterface::class, $account);
    $this->drupalLogin($account);
    $this->drupalGet('<front>');
    $this->assertSame($theme, $this->getSession()->evaluateScript('drupalSettings.ajaxPageState.theme'));
    $this->hideCookieBanner();

    foreach (['action-flag' => 'action-unflag', 'action-unflag' => 'action-flag'] as $before => $after) {
      $this->clickBookmarkLinkAndWaitForMessage($before, $after);
    }
  }

  /**
   * Clicks the bookmark link and waits until the flag message is gone.
   *
   * @param string $before
   *   The action class of the flag element before the click.
   * @param string $after
   *   The action class of the flag element after the click.
   */
  private function clickBookmarkLinkAndWaitForMessage(string $before, string $after): void {
    $page = $this->getSession()->getPage();

    $selector = '.flag-bookmark-node.' . $before . ' .flag--button';
    $this->assertTrue(
      $page->waitFor(10, static fn (): bool => $page->find('css', $selector)?->isVisible() ?? FALSE),
      sprintf('The bookmark link with the class "%s" is visible.', $before),
    );
    $link = $page->find('css', $selector);
    $this->assertNotNull($link);
    $this->assertSame('a', $link->getTagName());
    // A link with role="button" must also react to the space key.
    $this->assertNull($link->getAttribute('role'));
    // The fixed "Back to top" link of openculturas_base covers the bookmark
    // link in the browser window of the test.
    $this->getSession()->executeScript('document.querySelectorAll(".scroll-to-top").forEach((element) => element.remove())');
    $link->click();

    $this->assertTrue(
      $page->waitFor(10, static fn (): bool => $page->find('css', '.flag-bookmark-node.' . $after . ' .js-flag-message') !== NULL),
      'The flag message is shown.',
    );
    // The flag module removes the message when its animation ends.
    $this->assertTrue(
      $page->waitFor(10, static fn (): bool => $page->find('css', '.flag-bookmark-node .js-flag-message') === NULL),
      'The flag message is removed.',
    );
    $this->assertNotNull(
      $page->find('css', '.flag-bookmark-node.' . $after . ' .flag--button'),
      'The bookmark link is still present after the flag message is removed.',
    );
  }

  /**
   * Provides the themes that render the AJAX flag link.
   *
   * @return array<string, array{string}>
   *   The theme machine names, keyed by data set name.
   */
  public static function themeProvider(): array {
    return [
      'opcult' => ['opcult'],
      'openculturas_base' => ['openculturas_base'],
    ];
  }

  /**
   * Sets the default theme and invalidates the rendered cache.
   */
  private function setDefaultTheme(string $theme): void {
    \Drupal::configFactory()->getEditable('system.theme')->set('default', $theme)->save();
    Cache::invalidateTags(['rendered']);
  }

}
