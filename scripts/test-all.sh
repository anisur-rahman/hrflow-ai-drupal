#!/usr/bin/env bash
# Runs every check: unit tests, coding standards, retrieval and answer
# evaluations (local models), and the browser tests.
# Run from the project root on the host after scripts/setup.sh and npm install.
set -euo pipefail

echo "== Unit tests"
ddev exec vendor/bin/phpunit -c web/core web/modules/custom/hrflow_assistant/tests/src/Unit

echo "== Coding standards"
ddev exec vendor/bin/phpcs --standard=Drupal,DrupalPractice --extensions=php,module,yml web/modules/custom scripts

echo "== Retrieval evaluation"
ddev drush php:script scripts/eval-retrieval.php

echo "== Answer evaluation (llama3.2)"
ddev drush php:script scripts/eval-answers.php

echo "== Browser tests"
npx playwright test
