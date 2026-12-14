<?php

declare(strict_types=1);

namespace Drupal\Tests\openculturas\ExistingSiteJavascript;

use Drupal\Tests\openculturas\ExistingSiteJSTestBase;
use Drupal\Tests\openculturas\Traits\PwaInstallPromptTrait;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the Android segment of the PWA install CTA block in the browser.
 */
#[Group('openculturas')]
class PwaInstallCtaTest extends ExistingSiteJSTestBase {

  use PwaInstallPromptTrait;

  private const string ANDROID_SEGMENT = '.oc-pwa-install-cta__segment--android';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $block = $this->container->get('entity_type.manager')->getStorage('block')->create([
      'id' => 'pwa_install_cta_test_' . strtolower($this->randomMachineName()),
      'theme' => $this->container->get('config.factory')->get('system.theme')->get('default'),
      'region' => 'content',
      'weight' => -100,
      'plugin' => 'openculturas_pwa_install_cta',
      'settings' => [
        'label' => 'PWA install CTA test',
        'label_display' => '0',
        'provider' => 'openculturas_pwa',
      ],
    ]);
    $block->save();
    $this->markEntityForCleanup($block);

    $this->drupalGet('<front>');
    $this->assertSession()->elementExists('css', self::ANDROID_SEGMENT);
  }

  /**
   * The segment shows once the browser offers an install prompt.
   */
  public function testSegmentShowsWhenPromptIsOffered(): void {
    $this->assertFalse($this->isSegmentVisible(), 'The segment is hidden before the browser offers a prompt.');

    $this->dispatchInstallPrompt();
    $this->assertTrue($this->waitForSegmentVisibility(TRUE), 'The segment shows after the browser offers a prompt.');
  }

  /**
   * The segment hides after the visitor's choice and shows for a new prompt.
   */
  public function testSegmentHidesAfterChoice(): void {
    $this->dispatchInstallPrompt();
    $this->assertTrue($this->waitForSegmentVisibility(TRUE), 'The segment shows.');

    $this->click(self::ANDROID_SEGMENT . ' .oc-pwa-install-cta__android-button');
    $this->assertSame(1, $this->getPromptCalls(), 'A click opens the install prompt.');

    $this->resolveInstallChoice('dismissed');
    $this->assertTrue($this->waitForSegmentVisibility(FALSE), 'The segment hides after the visitor dismissed the prompt.');

    // A used prompt cannot open again.
    $this->getSession()->executeScript(sprintf("document.querySelector('%s .oc-pwa-install-cta__android-button').click();", self::ANDROID_SEGMENT));
    $this->assertSame(1, $this->getPromptCalls(), 'A click after the choice does not open the used prompt again.');

    $this->dispatchInstallPrompt();
    $this->assertTrue($this->waitForSegmentVisibility(TRUE), 'The segment shows again when the browser offers a new prompt.');
  }

  /**
   * The segment hides when the app was installed.
   */
  public function testSegmentHidesWhenAppIsInstalled(): void {
    $this->dispatchInstallPrompt();
    $this->assertTrue($this->waitForSegmentVisibility(TRUE), 'The segment shows.');

    $this->dispatchAppInstalled();
    $this->assertTrue($this->waitForSegmentVisibility(FALSE), 'The segment hides after the app was installed.');
  }

  /**
   * A segment that attaches after the prompt was offered still shows.
   *
   * This is the case for a block from an AJAX response.
   */
  public function testLateSegmentShowsForEarlierPrompt(): void {
    $this->dispatchInstallPrompt();
    $this->assertTrue($this->waitForSegmentVisibility(TRUE), 'The segment shows.');

    $this->getSession()->executeScript(sprintf(
      "const copy = document.querySelector('%s').closest('.oc-pwa-install-cta').cloneNode(true); copy.id = 'oc-test-late-cta'; copy.querySelector('%s').classList.remove('is-visible'); copy.querySelector('%s').removeAttribute('data-once'); document.body.appendChild(copy); Drupal.attachBehaviors(copy, drupalSettings);",
      self::ANDROID_SEGMENT,
      self::ANDROID_SEGMENT,
      self::ANDROID_SEGMENT,
    ));
    $this->assertTrue($this->waitForSegmentVisibility(TRUE, '#oc-test-late-cta ' . self::ANDROID_SEGMENT), 'A segment that attaches after the event shows.');
  }

  /**
   * Whether the Android segment is visible.
   */
  private function isSegmentVisible(string $selector = self::ANDROID_SEGMENT): bool {
    return (bool) $this->getSession()->evaluateScript(sprintf("document.querySelector('%s').checkVisibility()", $selector));
  }

  /**
   * Waits until the Android segment is visible or hidden.
   */
  private function waitForSegmentVisibility(bool $visible, string $selector = self::ANDROID_SEGMENT): bool {
    return $this->getSession()->wait(5000, sprintf("document.querySelector('%s').checkVisibility() === %s", $selector, $visible ? 'true' : 'false'));
  }

}
