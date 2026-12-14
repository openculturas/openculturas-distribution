<?php

declare(strict_types=1);

namespace Drupal\Tests\openculturas\Traits;

/**
 * Simulates the browser's PWA install prompt in JavaScript tests.
 *
 * The browser fires `beforeinstallprompt` only for an installable site, which
 * the test site is not. The methods dispatch the event themselves, with a
 * prompt object that records its calls.
 */
trait PwaInstallPromptTrait {

  /**
   * Dispatches a `beforeinstallprompt` event with a recording prompt.
   *
   * The test resolves the event's userChoice promise with
   * window.ocTestInstallPrompt.resolveChoice().
   */
  protected function dispatchInstallPrompt(): void {
    $this->getSession()->executeScript(<<<'JS'
      window.ocTestInstallPrompt = window.ocTestInstallPrompt || {calls: 0};
      const event = new Event('beforeinstallprompt', {cancelable: true});
      event.userChoice = new Promise((resolve) => {
        window.ocTestInstallPrompt.resolveChoice = resolve;
      });
      event.prompt = () => {
        window.ocTestInstallPrompt.calls++;
        return Promise.resolve();
      };
      window.dispatchEvent(event);
      JS);
  }

  /**
   * Resolves the userChoice promise of the last dispatched prompt.
   *
   * @param string $outcome
   *   The outcome: 'accepted' or 'dismissed'.
   */
  protected function resolveInstallChoice(string $outcome): void {
    $this->getSession()->executeScript(sprintf("window.ocTestInstallPrompt.resolveChoice({outcome: '%s', platform: ''});", $outcome));
  }

  /**
   * Dispatches the `appinstalled` event.
   */
  protected function dispatchAppInstalled(): void {
    $this->getSession()->executeScript("window.dispatchEvent(new Event('appinstalled'));");
  }

  /**
   * Returns how often a prompt was opened.
   */
  protected function getPromptCalls(): int {
    return (int) $this->getSession()->evaluateScript('window.ocTestInstallPrompt?.calls ?? 0');
  }

}
