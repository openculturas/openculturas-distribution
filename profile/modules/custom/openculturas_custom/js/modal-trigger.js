/**
 * @file
 * Shows a block_content entity's content in a popover, triggered by a delay
 * or by scrolling its anchor into view, with a per-entity dismiss cooldown.
 *
 * The cookie consent UI always has priority over the popover.
 */
((Drupal, once, drupalSettings) => {
  const STORAGE_PREFIX = 'oc-modal-trigger:';
  const COOKIE_BANNER_CONTAINER_SELECTOR = '#cookiesjsr';
  // The consent banner and the settings layer of cookiesjsr.
  const COOKIE_CONSENT_UI_SELECTOR =
    '.cookiesjsr-banner--active, .cookiesjsr-layer-wrapper';
  // 100 years.
  const PERMANENT_DISMISS_MS = 100 * 365 * 24 * 60 * 60 * 1000;

  /**
   * Reads a dismissal record from localStorage.
   *
   * @param {string} dismissKey
   *   The popover's dismiss key.
   * @return {{until: number}|null}
   *   The parsed record, or null if absent/invalid/unavailable.
   */
  function readDismissal(dismissKey) {
    try {
      const raw = window.localStorage.getItem(STORAGE_PREFIX + dismissKey);
      if (!raw) {
        return null;
      }
      const parsed = JSON.parse(raw);
      return typeof parsed?.until === 'number' ? parsed : null;
    } catch {
      return null;
    }
  }

  /**
   * Writes a dismissal record to localStorage.
   *
   * @param {string} dismissKey
   *   The popover's dismiss key.
   * @param {number} until
   *   Epoch milliseconds until the popover may show again.
   */
  function writeDismissal(dismissKey, until) {
    try {
      window.localStorage.setItem(
        STORAGE_PREFIX + dismissKey,
        JSON.stringify({ until }),
      );
    } catch {
      // Without storage, for example in private mode, the popover simply
      // opens again on the next page view.
    }
  }

  /**
   * Whether a cookie with the given name exists.
   *
   * @param {string} name
   *   The cookie name.
   * @return {boolean}
   *   True if the cookie exists.
   */
  function hasCookie(name) {
    return document.cookie
      .split(';')
      .some((cookie) => cookie.trim().startsWith(`${name}=`));
  }

  /**
   * Whether the cookie consent banner or settings layer is showing.
   *
   * @return {boolean}
   *   True if the cookie consent UI is present.
   */
  function isCookieBannerVisible() {
    return document.querySelector(COOKIE_CONSENT_UI_SELECTOR) !== null;
  }

  const MODAL_TRIGGER_CONTENT_SELECTOR = '.modal-trigger__content';
  // Mirrors OpenculturasCustomModalTriggerHooks::isRenderedContentEmpty()'s
  // own tag list - these are the only elements that can be meaningful with
  // no text at all (an image-only block, for instance).
  const VISIBLE_MEDIA_SELECTOR =
    'img, svg, video, audio, iframe, canvas, object, embed';

  /**
   * Whether the wrapped content has anything actually rendered right now.
   *
   * Element-agnostic on purpose: a block can be structurally non-empty
   * server-side (so OpenculturasCustomModalTriggerHooks's own emptiness
   * check sees real markup) yet stay invisible until client-side JS reveals
   * it later - e.g. a block whose segments are `display: none` by default
   * and only gain a reveal class once some per-segment eligibility check
   * passes. This has no notion of what that per-block logic is.
   *
   * Deliberately not "does any element have a non-zero bounding box": the
   * content wrapper itself (and any themed wrapper around it) almost always
   * has its own padding/min-height from CSS, which would report a non-zero
   * box regardless of whether anything meaningful is inside - a false
   * positive baked into the wrapper, not the actual content. `innerText` is
   * rendering-aware (unlike `textContent`, it already excludes anything
   * under a `display: none` ancestor) and immune to a wrapper's own box
   * model, so it's checked first; the media-tag fallback below is scoped to
   * specific replaced elements only, never to generic wrapper divs, for the
   * same reason.
   *
   * @param {HTMLElement} content
   *   The popover's content wrapper.
   * @return {boolean}
   *   True if the content area has visible text or a visible media element.
   */
  function hasVisibleContent(content) {
    if (content.innerText.trim() !== '') {
      return true;
    }
    return [...content.querySelectorAll(VISIBLE_MEDIA_SELECTOR)].some(
      (element) => {
        const rect = element.getBoundingClientRect();
        return rect.width > 0 && rect.height > 0;
      },
    );
  }

  /**
   * Shows a popover, unless the cookie banner is currently up or the
   * wrapped content turns out to have nothing actually visible in it.
   *
   * The cookie check always wins and runs first: nothing below it ever
   * gets a chance to open the popover while the banner is up. Checking
   * content visibility has to happen *after* showPopover(): popovers are
   * `display: none` at the UA-stylesheet level until shown, so descendant
   * layout can't be measured while closed.
   *
   * `%dialog-wrapper` (`base/_modal-dialog.scss`) animates its own open and
   * close with a CSS transition, so showing it, measuring synchronously, and
   * hiding it again if empty still plays that transition both ways - the
   * visitor sees the popover fade/scale open and then immediately fade/scale
   * closed again. The `data-modal-trigger-measuring` attribute, set for
   * exactly this window, forces the popover invisible and disables that
   * transition (see the same SCSS file) so nothing ever actually paints.
   * `aria-hidden` is set alongside it for the same reason, since the popover
   * enters the top layer - and the accessibility tree - the moment
   * `showPopover()` runs. Both are cleared once the outcome is known - but
   * only *after* `hidePopover()` if the content turns out empty, so that
   * call itself still happens with the transition suppressed; otherwise
   * right away, so the normal entrance transition plays from there.
   *
   * The empty-content hide is flagged the same way `watchCookieBanner()`
   * flags a banner-forced close, so the `toggle` handler below knows this
   * isn't a real dismissal and doesn't start a dismiss cooldown over it.
   * cookiesjsr also mounts its banner asynchronously, so it can appear after
   * the popover already opened - `watchCookieBanner()` covers that case too.
   *
   * @param {HTMLElement} popover
   *   The popover element.
   * @return {boolean}
   *   True if the popover was hidden again because its content is empty.
   */
  function openPopover(popover) {
    if (isCookieBannerVisible()) {
      return false;
    }
    popover.dataset.modalTriggerMeasuring = 'true';
    popover.setAttribute('aria-hidden', 'true');
    try {
      popover.showPopover();
    } catch (error) {
      delete popover.dataset.modalTriggerMeasuring;
      popover.removeAttribute('aria-hidden');
      console.warn('modal-trigger: showPopover() failed.', error);
      return false;
    }
    const content = popover.querySelector(MODAL_TRIGGER_CONTENT_SELECTOR);
    const isEmpty = Boolean(content) && !hasVisibleContent(content);
    if (isEmpty) {
      // Still under data-modal-trigger-measuring here, on purpose: hiding
      // while it's set keeps the transition suppressed, so the close is
      // instant rather than playing the (still invisible, but real) exit
      // animation.
      popover.dataset.modalTriggerSuppressedByEmptyContent = 'true';
      popover.hidePopover();
      // The browser starts transitions at its next style update, not at
      // hidePopover(). Without an update here, that update sees the closed
      // popover without the measuring attribute. The `display` transition
      // with `allow-discrete` then keeps the popover rendered while its
      // opacity goes from 0 to 1, and the visitor sees it flash. Reading the
      // layout forces the style update while the transition is still off.
      popover.getBoundingClientRect();
    }
    delete popover.dataset.modalTriggerMeasuring;
    popover.removeAttribute('aria-hidden');
    return isEmpty;
  }

  /**
   * Follows changes of the popover content that can change its visibility.
   *
   * A block can show or hide its own content after the page loaded. For
   * example, the PWA install CTA shows its Android segment only after the
   * browser offers an install prompt, and hides it again after the visitor's
   * choice or after the app was installed.
   *
   * - An open popover whose content stops being visible closes. Without
   *   this, it stays open with only its title bar. The close is flagged like
   *   the empty-content hide in openPopover(), so the `toggle` handler writes
   *   no dismissal: the visitor did not close the popover.
   * - A closed popover cannot be measured: its content is not rendered. Any
   *   change of the content therefore calls `onContentChange`. The trigger
   *   runs again if it hid the popover for empty content, and openPopover()
   *   measures again. Without this, a popover whose content shows only after
   *   the trigger ran never opens on this page view.
   *
   * @param {HTMLElement} popover
   *   The popover element.
   * @param {{onContentEmptied?: () => void, onContentChange?: () => void}} [handlers]
   *   Optional callbacks from attachTrigger().
   */
  function watchContentVisibility(
    popover,
    { onContentEmptied, onContentChange } = {},
  ) {
    const content = popover.querySelector(MODAL_TRIGGER_CONTENT_SELECTOR);
    if (!content) {
      return;
    }
    const observer = new MutationObserver(() => {
      if (!popover.matches(':popover-open')) {
        onContentChange?.();
        return;
      }
      if (hasVisibleContent(content)) {
        return;
      }
      popover.dataset.modalTriggerSuppressedByEmptyContent = 'true';
      popover.hidePopover();
      onContentEmptied?.();
    });
    observer.observe(content, {
      attributes: true,
      attributeFilter: ['class', 'style', 'hidden'],
      childList: true,
      subtree: true,
    });
  }

  /**
   * Watches `#cookiesjsr` for the cookie consent UI appearing or disappearing.
   *
   * cookiesjsr has no events for this. When the UI appears, it closes an
   * open popover and flags it, so the `toggle` handler writes no cooldown.
   * Then `onSuppress` re-arms the trigger. When the UI disappears, `onHide`
   * runs the trigger again.
   *
   * A BigPipe placeholder can add the container after this behavior
   * attached. The body is then watched until the container exists.
   *
   * @param {HTMLElement} popover
   *   The popover element to guard.
   * @param {{onHide?: () => void, onSuppress?: () => void}} [handlers]
   *   Optional callbacks for the cookie UI disappearing and for a popover
   *   it force-closed.
   */
  function watchCookieBanner(popover, { onHide, onSuppress } = {}) {
    const observeContainer = (container) => {
      let visible = false;
      const update = () => {
        const isVisible = isCookieBannerVisible();
        if (isVisible === visible) {
          return;
        }
        visible = isVisible;
        if (isVisible) {
          if (popover.matches(':popover-open')) {
            popover.dataset.modalTriggerSuppressedByBanner = 'true';
            popover.hidePopover();
            onSuppress?.();
          }
          return;
        }
        onHide?.();
      };
      new MutationObserver(update).observe(container, {
        childList: true,
        subtree: true,
      });
      update();
    };

    const container = document.querySelector(COOKIE_BANNER_CONTAINER_SELECTOR);
    if (container) {
      observeContainer(container);
      return;
    }
    const bodyObserver = new MutationObserver(() => {
      const addedContainer = document.querySelector(
        COOKIE_BANNER_CONTAINER_SELECTOR,
      );
      if (addedContainer) {
        bodyObserver.disconnect();
        observeContainer(addedContainer);
      }
    });
    bodyObserver.observe(document.body, { childList: true, subtree: true });
  }

  // Time after the cookie UI closes before a scroll-mode popover opens, so
  // the visitor can reorient first.
  const SCROLL_REORIENT_BUFFER_MS = 1000;

  /**
   * Attaches the configured trigger (delay or scroll) to an anchor.
   *
   * A trigger that the cookie UI blocks or interrupts runs again after the
   * cookie UI closes, so the visitor does not lose the popover.
   *
   * - 'delay' mode starts the full delay again: the delay is a dwell time.
   * - 'scroll' mode opens when the anchor is in view and the cookie UI has
   *   been closed for `SCROLL_REORIENT_BUFFER_MS`. While consent is missing,
   *   it also waits until the page has scrolled past the scroll limit of
   *   cookiesjsr (`getScrollFloor()`). Otherwise the popover could open just
   *   before the banner appears on scroll.
   *
   * @param {HTMLElement} anchor
   *   The in-flow sentinel element.
   * @param {HTMLElement} popover
   *   The popover element it controls.
   * A trigger whose popover was hidden for empty content runs again after
   * the content changed (see `watchContentVisibility()`), with the same
   * rules: 'delay' mode waits the full delay, 'scroll' mode opens when the
   * anchor is in view.
   *
   * @return {{onHide: () => void, onSuppress: () => void, onContentEmptied: () => void, onContentChange: () => void}|undefined}
   *   Handlers for `watchCookieBanner()` and `watchContentVisibility()`, or
   *   undefined for an unsupported mode.
   */
  function attachTrigger(anchor, popover) {
    const { modalTriggerMode: mode, modalTriggerDelay: delay } = anchor.dataset;

    if (mode === 'delay') {
      const delaySeconds = Math.max(0, Number(delay) || 0);
      let opened = false;
      let hiddenForEmptyContent = false;
      const fire = () => {
        window.setTimeout(() => {
          if (opened || isCookieBannerVisible()) {
            return;
          }
          opened = true;
          hiddenForEmptyContent = openPopover(popover);
        }, delaySeconds * 1000);
      };
      fire();
      return {
        onHide: () => {
          if (!opened) {
            fire();
          }
        },
        onSuppress: () => {
          opened = false;
        },
        onContentEmptied: () => {
          hiddenForEmptyContent = true;
        },
        onContentChange: () => {
          if (!hiddenForEmptyContent) {
            return;
          }
          hiddenForEmptyContent = false;
          opened = false;
          fire();
        },
      };
    }

    if (mode !== 'scroll' || typeof IntersectionObserver !== 'function') {
      return undefined;
    }

    const cookiesConfig = drupalSettings?.cookies?.cookiesjsr?.config;
    const cookieScrollLimit = cookiesConfig?.library?.scrollLimit;
    const consentCookieName = cookiesConfig?.cookie?.name || 'cookiesjsr';

    /**
     * The scroll position the popover waits for before it opens.
     *
     * cookiesjsr shows its banner on scroll only while consent is missing,
     * and caps its scroll limit at the scrollable height of the page.
     *
     * @return {number}
     *   The scroll position in pixels.
     */
    function getScrollFloor() {
      if (
        typeof cookieScrollLimit !== 'number' ||
        hasCookie(consentCookieName)
      ) {
        return 0;
      }
      const scrollableHeight =
        document.documentElement.scrollHeight -
        document.documentElement.clientHeight;
      return Math.max(0, Math.min(cookieScrollLimit + 1, scrollableHeight));
    }

    let isAnchorVisible = false;
    let cookieClearedAt = isCookieBannerVisible() ? null : 0;
    let opened = false;
    let hiddenForEmptyContent = false;
    let intersectionObserver;

    /**
     * Opens the popover once the anchor is visible and the cookie UI is gone.
     */
    function tryOpen() {
      if (opened || !isAnchorVisible || window.scrollY < getScrollFloor()) {
        return;
      }
      if (isCookieBannerVisible() || cookieClearedAt === null) {
        return;
      }
      const elapsed = Date.now() - cookieClearedAt;
      if (elapsed < SCROLL_REORIENT_BUFFER_MS) {
        window.setTimeout(tryOpen, SCROLL_REORIENT_BUFFER_MS - elapsed);
        return;
      }
      opened = true;
      hiddenForEmptyContent = openPopover(popover);
      intersectionObserver.disconnect();
      window.removeEventListener('scroll', tryOpen);
    }

    /**
     * Waits for the anchor and the scroll position again.
     */
    function rearm() {
      opened = false;
      intersectionObserver.observe(anchor);
      window.addEventListener('scroll', tryOpen, { passive: true });
    }

    intersectionObserver = new IntersectionObserver((entries) => {
      isAnchorVisible = entries.some((entry) => entry.isIntersecting);
      if (isAnchorVisible) {
        tryOpen();
      }
    });
    intersectionObserver.observe(anchor);
    window.addEventListener('scroll', tryOpen, { passive: true });

    return {
      onHide: () => {
        cookieClearedAt = Date.now();
        window.setTimeout(tryOpen, SCROLL_REORIENT_BUFFER_MS);
      },
      onSuppress: () => {
        cookieClearedAt = null;
        rearm();
      },
      onContentEmptied: () => {
        hiddenForEmptyContent = true;
      },
      onContentChange: () => {
        if (!hiddenForEmptyContent) {
          return;
        }
        hiddenForEmptyContent = false;
        rearm();
      },
    };
  }

  Drupal.behaviors.modalTrigger = {
    attach(context) {
      once('modalTrigger', '[data-modal-trigger-popover]', context).forEach(
        (anchor) => {
          const popover = document.getElementById(
            anchor.dataset.modalTriggerPopover,
          );
          if (!popover || typeof popover.showPopover !== 'function') {
            return;
          }

          const {
            modalTriggerMode: mode,
            modalTriggerDismissKey: dismissKey,
            modalTriggerCooldownDays: cooldownDays,
          } = anchor.dataset;

          // A button click never has a cooldown, so a dismissal left over
          // from an earlier 'delay'/'scroll' configuration of this same
          // entity must not suppress it.
          if (mode !== 'button') {
            const dismissal = readDismissal(dismissKey);
            if (dismissal && dismissal.until > Date.now()) {
              return;
            }
          }

          const triggerHandlers = attachTrigger(anchor, popover);
          watchCookieBanner(popover, triggerHandlers);
          watchContentVisibility(popover, triggerHandlers);

          // The cookie consent UI always has priority over the popover.
          // 'delay'/'scroll' already check this before calling
          // showPopover(); a button's native popovertarget click has no such
          // gate otherwise.
          popover.addEventListener('beforetoggle', (event) => {
            if (event.newState === 'open' && isCookieBannerVisible()) {
              event.preventDefault();
            }
          });

          const dontShowAgainButton = popover.querySelector(
            '[data-modal-trigger-dont-show-again]',
          );
          if (dontShowAgainButton) {
            dontShowAgainButton.addEventListener('click', () => {
              popover.dataset.dismissPermanently = 'true';
              popover.hidePopover();
            });
          }

          // popover="manual" has no light dismiss, so a click on the cookie
          // banner never counts as a dismissal. Escape must still close it.
          document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && popover.matches(':popover-open')) {
              popover.hidePopover();
            }
          });

          popover.addEventListener('toggle', (event) => {
            if (event.newState !== 'closed') {
              return;
            }
            if (popover.dataset.modalTriggerSuppressedByBanner === 'true') {
              // Closed by the cookie UI, not by the visitor.
              delete popover.dataset.modalTriggerSuppressedByBanner;
              return;
            }
            if (
              popover.dataset.modalTriggerSuppressedByEmptyContent === 'true'
            ) {
              delete popover.dataset.modalTriggerSuppressedByEmptyContent;
              // Same reasoning as the banner case above: openPopover()'s own
              // immediate hide-if-empty is not a user dismissal either.
              return;
            }
            if (popover.dataset.dismissPermanently === 'true') {
              writeDismissal(dismissKey, Date.now() + PERMANENT_DISMISS_MS);
              return;
            }
            const days = Number(cooldownDays) || 0;
            if (days > 0) {
              writeDismissal(
                dismissKey,
                Date.now() + days * 24 * 60 * 60 * 1000,
              );
            }
          });
        },
      );
    },
  };
})(Drupal, once, drupalSettings);
