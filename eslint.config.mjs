// The rules of Drupal core: eslint.config.core-passing.mjs is a copy of
// core/eslint.passing.config.mjs of Drupal 12, the configuration that the core
// CI runs with --quiet. It imports eslint.config.core.mjs, a copy of
// core/eslint.config.mjs. Drupal 11 core still ships an ESLint 8
// configuration, so web/core cannot be extended. Do not edit the copies:
// update them with "npm run update:eslint-core-config" and review the diff.
import { defineConfig, globalIgnores } from 'eslint/config';
import corePassingConfig from './eslint.config.core-passing.mjs';

export default defineConfig(
  corePassingConfig,
  globalIgnores([
    // The copies keep the import style of core, which import-x reports.
    'eslint.config.core.mjs',
    'eslint.config.core-passing.mjs',

    'web/**',
    'vendor/**',
    '.ddev/**',
    'profile/config/update/**',
    'profile/modules/custom/openculturas_content/content/**',

    // Exported Drupal configuration (drush config:export / config_devel), not
    // hand-authored YAML.
    'config/sync/**',
    '**/config/install/**',
    '**/config/optional/**',
    '**/assets/vendor/**',

    // Theme build tooling: dependencies live in each theme's own package.json,
    // never installed by the root npm ci in CI.
    '**/gulpfile.js',
    '**/gulpfile.mjs',

    'tests/**',
    'scripts/**',
    'screenshots/**',
  ]),
  {
    // core/eslint.passing.config.mjs turns this off. --quiet hides these
    // warnings in CI, and locally they show disable comments that are not
    // necessary anymore.
    linterOptions: {
      reportUnusedDisableDirectives: 'warn',
    },
  },
  {
    rules: {
      'jsdoc/require-param': [
        'warn',
        {
          exemptedBy: ['inheritdoc', 'inheritDoc', 'override', 'file'],
        },
      ],
      // Drupal coding standards: one blank line between the description and
      // the tags. The plugin default removes it.
      'jsdoc/tag-lines': ['warn', 'any', { startLines: 1 }],
    },
  },
  {
    files: ['profile/modules/custom/openculturas_custom/js/**/*.js'],
    languageOptions: {
      globals: {
        L: 'readonly',
      },
    },
  },
);
