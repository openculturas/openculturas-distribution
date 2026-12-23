#!/usr/bin/env bash
# Purpose: Replace the copies of the lint configurations of Drupal core with
#   the current version of the core branch below. Review the diff afterwards.
#   - eslint.config.core.mjs: unchanged copy of core/eslint.config.mjs.
#   - eslint.config.core-passing.mjs: copy of core/eslint.passing.config.mjs.
#     Its import of ./eslint.config.mjs points to eslint.config.core.mjs
#     instead, because eslint.config.mjs is the configuration of this project.
#   - .stylelintrc.core.json: unchanged copy of core/.stylelintrc.json.
# Usage: scripts/update_core_lint_configs.sh (from the project root)

CORE_BRANCH="12.0.x"
BASE_URL="https://git.drupalcode.org/project/drupal/-/raw/${CORE_BRANCH}/core"
CORE_IMPORT="from './eslint.config.mjs';"
PROJECT_IMPORT="from './eslint.config.core.mjs';"

# Core file name and the name of its copy in this project.
FILES=(
  "eslint.config.mjs eslint.config.core.mjs"
  "eslint.passing.config.mjs eslint.config.core-passing.mjs"
  ".stylelintrc.json .stylelintrc.core.json"
)

temporary_directory=$(mktemp --directory)
trap 'rm -rf "${temporary_directory}"' EXIT

for pair in "${FILES[@]}"; do
  read -r core_file _ <<<"${pair}"
  if ! curl --silent --show-error --fail --location --output "${temporary_directory}/${core_file}" "${BASE_URL}/${core_file}"; then
    echo "Error: Cannot download core/${core_file} of branch ${CORE_BRANCH}." >&2
    exit 1
  fi
done

if ! grep --quiet --fixed-strings "${CORE_IMPORT}" "${temporary_directory}/eslint.passing.config.mjs"; then
  echo "Error: core/eslint.passing.config.mjs does not contain \"${CORE_IMPORT}\" anymore. Update this script." >&2
  exit 1
fi
sed --in-place "s#${CORE_IMPORT}#${PROJECT_IMPORT}#" "${temporary_directory}/eslint.passing.config.mjs"

for pair in "${FILES[@]}"; do
  read -r core_file project_file <<<"${pair}"
  mv "${temporary_directory}/${core_file}" "${project_file}"
  echo "Updated ${project_file} from core/${core_file} of Drupal ${CORE_BRANCH}."
done
