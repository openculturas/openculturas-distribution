/**
 * @file
 * Reveals whichever install-CTA segment applies: Android via the real
 * `beforeinstallprompt` event, iOS via user-agent sniffing (there is no
 * `beforeinstallprompt` equivalent on iOS, so this is client-side detection
 * rather than a capability check).
 *
 * `beforeinstallprompt` and `appinstalled` are not part of a W3C
 * Recommendation. They come from the WICG Manifest Incubations draft, and
 * not every browser supports them. Where they are missing, the Android
 * segment stays hidden.
 *
 * MDN recommends the newer `<install>` element or `navigator.install()`, and
 * `beforeinstallprompt` only as a fallback for browsers without them. This
 * file still uses `beforeinstallprompt` only, because:
 * - The newer APIs are experimental and need Chromium 158 or later. Firefox
 *   and Safari support neither the newer APIs nor `beforeinstallprompt`, so
 *   the newer APIs reach no additional browser.
 * - Both newer APIs need a manifest ID. The pwa module writes "id" from
 *   pwa.config app_id, which is empty by default. Without an ID,
 *   `navigator.install()` without arguments fails with a DataError.
 * Use `<install>` with the button as fallback content when older Chromium
 * versions no longer matter, or when more browsers support the newer APIs.
 * Set pwa.config app_id first.
 *
 * @see https://developer.mozilla.org/en-US/docs/Web/API/Window/beforeinstallprompt_event
 * @see https://developer.mozilla.org/en-US/docs/Web/API/Window/appinstalled_event
 * @see https://web.dev/learn/pwa/installation-prompt
 * @see https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Elements/install
 * @see https://developer.mozilla.org/en-US/docs/Web/API/Navigator/install
 * @see https://developer.mozilla.org/en-US/docs/Web/Progressive_web_apps/How_to/Trigger_install_prompt
 */
((Drupal, once) => {
  const ANDROID_SELECTOR = '.oc-pwa-install-cta__segment--android';
  const ANDROID_BUTTON_SELECTOR = '.oc-pwa-install-cta__android-button';
  const IOS_SELECTOR = '.oc-pwa-install-cta__segment--ios';
  const VISIBLE_CLASS = 'is-visible';

  /**
   * The deferred install prompt, while the browser offers one.
   *
   * The listeners below are added when this file loads, not when the
   * behavior attaches. A segment that attaches later (for example from an
   * AJAX response) thus still gets an event that fired before it existed.
   *
   * @type {Event|null}
   */
  let deferredPrompt = null;

  /**
   * The Android segments on the page.
   *
   * @type {Set<Element>}
   */
  const androidSegments = new Set();

  /**
   * Shows or hides every Android segment, depending on the deferred prompt.
   */
  function updateAndroidSegments() {
    androidSegments.forEach((segment) => {
      segment.classList.toggle(VISIBLE_CLASS, deferredPrompt !== null);
    });
  }

  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredPrompt = event;
    updateAndroidSegments();
  });

  // The app was installed, from this CTA or from the browser's own menu.
  window.addEventListener('appinstalled', () => {
    deferredPrompt = null;
    updateAndroidSegments();
  });

  /**
   * Detects an iOS browsing context, including iPadOS 13+ (which reports as
   * desktop Safari but exposes multi-touch on a Mac platform string).
   *
   * Matches any browser on iOS/iPadOS, not just Safari - every browser
   * there (Chrome, Firefox, Edge, ...) is a WebKit wrapper sharing the same
   * UA/touch signals, which is also why the segment's copy doesn't name
   * Safari specifically.
   *
   * @return {boolean}
   *   Whether this looks like an iOS browsing context.
   */
  function isIosDevice() {
    const isAppleTouchDevice = /iPad|iPhone|iPod/.test(navigator.userAgent);
    const isModernIpad =
      navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1;
    return isAppleTouchDevice || isModernIpad;
  }

  /**
   * Opens the deferred install prompt.
   *
   * A prompt can only be used once. After the visitor's choice, the
   * segments hide until the browser offers a new prompt.
   *
   * @see https://developer.mozilla.org/en-US/docs/Web/API/BeforeInstallPromptEvent/prompt
   * @see https://developer.mozilla.org/en-US/docs/Web/API/BeforeInstallPromptEvent/userChoice
   */
  function onButtonClick() {
    if (!deferredPrompt) {
      return;
    }

    const prompt = deferredPrompt;
    deferredPrompt = null;
    prompt.prompt();
    prompt.userChoice.finally(updateAndroidSegments);
  }

  /**
   * Registers the Android segment and wires its button.
   *
   * @param {Element} element
   *   The Android segment.
   */
  function attachAndroidInstallHandling(element) {
    androidSegments.add(element);
    element.classList.toggle(VISIBLE_CLASS, deferredPrompt !== null);
    element
      .querySelector(ANDROID_BUTTON_SELECTOR)
      ?.addEventListener('click', onButtonClick);
  }

  Drupal.behaviors.openculturasPwaInstallCta = {
    attach(context) {
      once('openculturas-pwa-install-cta-ios', IOS_SELECTOR, context).forEach(
        (element) => {
          if (isIosDevice() && !window.navigator.standalone) {
            element.classList.add(VISIBLE_CLASS);
          }
        },
      );

      once(
        'openculturas-pwa-install-cta-android',
        ANDROID_SELECTOR,
        context,
      ).forEach(attachAndroidInstallHandling);
    },
    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }
      once
        .remove(
          'openculturas-pwa-install-cta-android',
          ANDROID_SELECTOR,
          context,
        )
        .forEach((element) => androidSegments.delete(element));
    },
  };
})(Drupal, once);
