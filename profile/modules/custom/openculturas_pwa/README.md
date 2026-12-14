# OpenCulturas Progressive Web App

Project-specific wiring for the contrib module Progressive Web App (PWA) and some of its sub-modules.

## What it wires up

- Adds a programmatic block type, allowing to enter a custom call to action for both major
mobile OS (only visible on Android and iOS respectively)
- Provides default configuration for
  - Manifest
  - Service Worker
  - Splash screen
  - Apple-specific meta tags (home screen title, status bar style), via Metatag's global defaults


## Dependencies

- `pwa`, `pwa_service_worker`, `metatag_mobile`

## Installation

- Go to /admin/modules and simply install (enable) OpenCulturas - PWA.
Confirm the installation of required further modules.
- Go to /admin/config/services/pwa/openculturas (also linked from the install
  success message) for an overview of every relevant settings form, gathered
  from across all of these modules, with a link to each:
  - Manifest & Service Worker
  - PWA URL Cache view
  - Apple meta tags (global Metatag defaults)

Please note: to avoid confusion, do not install “Progressive Web Add to Home Screen” (pwa_a2hs).
OpenCulturas installs an alternative Block (see above).

## To uninstall

- Recommended: Remove blocks and block paragraphs using the “PWA install CTA” block first.
- Go to /admin/modules/uninstall
- Uninstall OpenCulturas - PWA, then individually uninstall the dependencies:
  - PWA Service Worker
  - Progressive Web App (PWA)

This will also remove the block “PWA install CTA”. If you have placed that block in your block layout
it will result in a broken block notice. If you have included the block in a block paragraph, the
paragraph will remain but with an empty reference.

## Known limitations

### Two patches keep multilingual sites working

This module depends on two unmerged drupal.org patches against `drupal/pwa`
(see `composer.json`/`patches.lock.json`), both specific to multilingual
sites:

- drupal.org/project/pwa/issues/3393713 - without it, saving a translated
  path (e.g. `/de/...`) in the Service Worker's “URLs to cache” admin form
  is rejected as if it were a 404.
- drupal.org/files/issues/2026-09-11/pwa-service-worker-offline-fallback-missing-cache-generic.patch
  (drupal.org/project/pwa/issues/3622498) - without it, an offline visit to
  an uncached page shows the browser's own generic network-error page
  instead of any Drupal-rendered one.

Even with both patches applied, the offline fallback only renders this
site's actual, styled `/offline` page for languages whose own offline URL
(e.g. `/en/offline`, `/de/offline`) is itself listed in “URLs to cache”. If
you add a language or edit that list, keep an entry for that language's
offline page in it - otherwise visitors in that language still get the
generic, unstyled fallback the second patch produces, not a real error but
not your site's offline page either.
