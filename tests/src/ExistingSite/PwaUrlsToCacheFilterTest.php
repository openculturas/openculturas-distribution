<?php

declare(strict_types=1);

namespace Drupal\Tests\openculturas\ExistingSite;

use Drupal\Core\Form\FormState;
use Drupal\Tests\openculturas\ExistingSiteBase;
use Drupal\openculturas_pwa\UrlsToCacheFilter;
use Drupal\pwa_service_worker\Form\ServiceWorkerConfigurationForm;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the filter for the "URLs to cache" that openculturas_pwa installs.
 *
 * The test site has the languages "en" and "de", with the URL prefixes "en"
 * and "de".
 */
#[Group('openculturas')]
class PwaUrlsToCacheFilterTest extends ExistingSiteBase {

  /**
   * Paths that do not exist are left out, the others keep their order.
   */
  public function testFilterKeepsOnlyExistingPaths(): void {
    $alias = '/oc-test-page-' . strtolower($this->randomMachineName());
    $this->createNode([
      'type' => 'page',
      'title' => 'PWA URLs to cache test',
      'langcode' => 'de',
      'status' => 1,
      'moderation_state' => 'published',
      'path' => ['alias' => $alias, 'pathauto' => 0],
    ]);

    $urls = $this->getFilter()->filter([
      '/en',
      '/en' . $alias,
      '/en/offline',
      '/de',
      '/de' . $alias,
      '/de/oc-test-missing-' . strtolower($this->randomMachineName()),
      '/de/offline',
      '/fr',
      '/fr/offline',
    ]);

    $this->assertSame(['/en', '/en/offline', '/de', '/de' . $alias, '/de/offline'], $urls, 'The German alias, the front pages and the offline pages are kept. The alias in a language without it, the missing alias and the paths with an unknown prefix are left out.');
    foreach ($urls as $url) {
      $this->assertSame([], $this->validateUrlToCache($url), sprintf('The settings form accepts "%s".', $url));
    }
  }

  /**
   * The settings form accepts every default path that the filter keeps.
   */
  public function testDefaultUrlsPassValidation(): void {
    $urls = $this->getFilter()->filter(UrlsToCacheFilter::DEFAULT_URLS);
    $this->assertNotEmpty($urls);
    foreach ($urls as $url) {
      $this->assertSame([], $this->validateUrlToCache($url), sprintf('The settings form accepts "%s".', $url));
    }
  }

  /**
   * Returns the class under test.
   */
  private function getFilter(): UrlsToCacheFilter {
    return $this->container->get('class_resolver')->getInstanceFromDefinition(UrlsToCacheFilter::class);
  }

  /**
   * Validates one "URLs to cache" entry with the pwa_service_worker form.
   *
   * @return array<string, mixed>
   *   The form errors.
   */
  private function validateUrlToCache(string $url): array {
    $formObject = ServiceWorkerConfigurationForm::create($this->container);
    $formState = new FormState();
    $form = $formObject->buildForm([], $formState);
    $formState->setValues([
      'urls_to_cache' => $url,
      'urls_to_exclude' => '',
      'offline_page' => $this->container->get('config.factory')->get('pwa_service_worker.config')->get('offline_page'),
    ]);
    $formObject->validateForm($form, $formState);
    return $formState->getErrors();
  }

}
