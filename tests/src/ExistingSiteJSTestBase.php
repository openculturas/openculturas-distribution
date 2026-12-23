<?php

declare(strict_types=1);

namespace Drupal\Tests\openculturas;

use weitzman\DrupalTestTraits\ExistingSiteSelenium2DriverTestBase as OriginExistingSiteSelenium2DriverTestBase;

abstract class ExistingSiteJSTestBase extends OriginExistingSiteSelenium2DriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // Cause tests to fail if an error is sent to Drupal logs.
    $this->failOnLoggedErrors();
  }

  /**
   * Hides the cookie banner on the current page.
   *
   * The banner opens at a time that the test does not control, as soon as the
   * page has scrolled far enough, and it can cover the elements that the test
   * clicks. A style rule works before and after the banner opens. Call this
   * method again after each page load.
   */
  protected function hideCookieBanner(): void {
    $this->getSession()->executeScript("const style = document.createElement('style'); style.textContent = '#cookiesjsr { display: none !important; }'; document.head.append(style);");
  }

}
