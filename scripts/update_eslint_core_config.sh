#!/usr/bin/env bash
# Purpose: Replace the copies of the ESLint configuration of Drupal core with
#   the current version of the core branch below. Review the diff afterwards.
#   - eslint.config.core.mjs: unchanged copy of core/eslint.config.mjs.
#   - eslint.config.core-passing.mjs: copy of core/eslint.passing.config.mjs.
#     Its import of ./eslint.config.mjs points to eslint.config.core.mjs
#     instead, because eslint.config.mjs is the configuration of this project.
# Usage: scripts/update_eslint_core_config.sh (from the project root)

CORE_BRANCH="12.0.x"
BASE_URL="https://git.drupalcode.org/project/drupal/-/raw/${CORE_BRANCH}/core"
CORE_IMPORT="from './eslint.config.mjs';"
PROJECT_IMPORT="from './eslint.config.core.mjs';"

temporary_directory=$(mktemp --directory)
trap 'rm -rf "${temporary_directory}"' EXIT

for file in eslint.config.mjs eslint.passing.config.mjs; do
  if ! curl --silent --show-error --fail --location --output "${temporary_directory}/${file}" "${BASE_URL}/${file}"; then
    echo "Error: Cannot download core/${file} of branch ${CORE_BRANCH}." >&2
    exit 1
  fi
done

if ! grep --quiet --fixed-strings "${CORE_IMPORT}" "${temporary_directory}/eslint.passing.config.mjs"; then
  echo "Error: core/eslint.passing.config.mjs does not contain \"${CORE_IMPORT}\" anymore. Update this script." >&2
  exit 1
fi
sed --in-place "s#${CORE_IMPORT}#${PROJECT_IMPORT}#" "${temporary_directory}/eslint.passing.config.mjs"

mv "${temporary_directory}/eslint.config.mjs" eslint.config.core.mjs
mv "${temporary_directory}/eslint.passing.config.mjs" eslint.config.core-passing.mjs
echo "Updated eslint.config.core.mjs and eslint.config.core-passing.mjs from Drupal core ${CORE_BRANCH}."
