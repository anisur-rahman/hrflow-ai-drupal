#!/usr/bin/env bash
# Builds the site from this repository: Drupal from config/sync, the six HR
# policies, the search index (pgvector), the editor AI tools, roles and the
# local demo accounts. Run from the project root on the host: scripts/setup.sh
# Needs DDEV and Ollama (with llama3.2, qwen2.5:1.5b and nomic-embed-text).
set -euo pipefail

ddev start
ddev composer install --no-interaction
ddev drush site:install --existing-config --account-name=admin --account-pass=admin -y
# The index script creates the pgvector table, so it runs before the import.
ddev drush php:script scripts/create-hr-search-index.php
ddev drush php:script scripts/import-hr-docs.php
ddev drush php:script scripts/configure-ai-editor-tools.php
ddev drush php:script scripts/configure-roles.php
ddev drush search-api:index hr_policies
ddev drush cache:rebuild

echo
echo "Ready: https://$(ddev describe -j | python3 -c 'import json,sys; print(json.load(sys.stdin)["raw"]["hostname"])')"
echo "Demo logins (local only): employee / demo-employee, hr.editor / demo-hr-editor, admin / admin"
echo "Optional: ddev drush php:script scripts/suggest-keywords.php (AI keywords for the policies)"
