<?php

declare(strict_types=1);

namespace Drupal\Tests\openculturas\ExistingSite;

use Drupal\Tests\openculturas\ExistingSiteBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the "log in" links that replace flag links for anonymous users.
 *
 * Anonymous users have no flag permissions. On Layout Builder displays, the
 * flag links are extra field blocks, which openculturas_custom replaces with a
 * link to the login form.
 */
#[Group('openculturas')]
class AnonymousFlagLoginLinksTest extends ExistingSiteBase {

  /**
   * The flag blocks of an event show login links when claiming is allowed.
   */
  public function testEventWithClaimingAllowed(): void {
    $event = $this->createNode([
      'type' => 'event',
      'title' => 'Event with claiming allowed',
      'field_allow_claiming' => TRUE,
      'moderation_state' => 'published',
    ]);
    $this->drupalGet($event->toUrl());
    $this->assertSession()->statusCodeEquals(200);

    foreach (['bookmark-node', 'recommendation-node', 'report-abuse', 'claim-ownership'] as $flag) {
      $this->assertLoginLink($flag);
    }
  }

  /**
   * The claim ownership block shows no login link when claiming is not allowed.
   */
  public function testEventWithClaimingNotAllowed(): void {
    $event = $this->createNode([
      'type' => 'event',
      'title' => 'Event with claiming not allowed',
      'field_allow_claiming' => FALSE,
      'moderation_state' => 'published',
    ]);
    $this->drupalGet($event->toUrl());
    $this->assertSession()->statusCodeEquals(200);

    foreach (['bookmark-node', 'recommendation-node', 'report-abuse'] as $flag) {
      $this->assertLoginLink($flag);
    }
    $this->assertSession()->elementNotExists('css', '.flag-claim-ownership');
  }

  /**
   * The bookmark block of a taxonomy term shows a login link.
   */
  public function testTerm(): void {
    $vocabulary = $this->container->get('entity_type.manager')->getStorage('taxonomy_vocabulary')->load('category');
    $this->assertNotNull($vocabulary);
    $term = $this->createTerm($vocabulary, ['name' => 'Category with bookmark']);
    $this->drupalGet($term->toUrl());
    $this->assertSession()->statusCodeEquals(200);

    $this->assertLoginLink('bookmark-term');
  }

  /**
   * Asserts the login link that replaces a flag link.
   *
   * @param string $flag
   *   The flag ID with hyphens, as used in the CSS class of the flag element.
   */
  private function assertLoginLink(string $flag): void {
    $link = $this->assertSession()->elementExists('css', '.flag-' . $flag . ' a.flag--button.disabled');
    $href = (string) $link->getAttribute('href');
    $this->assertStringContainsString('/user/login?destination=', $href, sprintf('The "%s" flag links to the login form.', $flag));
  }

}
