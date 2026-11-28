# Modules used

All modules and themes enabled on the site (54), what each one does in this project, and what is installed but deliberately left off. This matches `/admin/modules` on the running site.

To regenerate the list: `ddev drush pm:list --status=enabled`.

**Contents:** [AI and search](#ai-and-search-contributed) · [Custom](#custom) · [Drupal core](#drupal-core) · [Installed but not enabled](#installed-but-not-enabled) · [Libraries and tools](#libraries-and-tools)

## AI and search (contributed)

The modules that make up the AI part of the site.

| Module | Version | Used for |
|---|---|---|
| [AI Core](https://www.drupal.org/project/ai) (`ai`) | 1.5.3 | The AI framework: providers, default models per task (chat: `llama3.2`, embeddings: `nomic-embed-text`) and editable prompts |
| [Ollama Provider](https://www.drupal.org/project/ai_provider_ollama) (`ai_provider_ollama`) | 1.2.0-rc3 + [patch](../patches) | Connects Drupal AI to the local Ollama server; the only AI provider installed. The patch fixes batch embeddings (wrong model name sent to Ollama) |
| [AI Search](https://www.drupal.org/project/ai_search) (`ai_search`) | 1.3.0-alpha6 | Search API backend for vector databases: splits each policy on its H2 headings (one chunk per section), embeds the chunks, and tracks re-indexing with the AI Search tracker |
| [Postgres VDB Provider](https://www.drupal.org/project/ai_vdb_provider_postgres) (`ai_vdb_provider_postgres`) | 1.0.0-alpha4 | Stores and searches the vectors in PostgreSQL + pgvector (table `hr_policies`) |
| [Search API](https://www.drupal.org/project/search_api) (`search_api`) | 1.43.0 | The indexing framework: server `hr_vectors` and index `hr_policies` (published English HR policies) |
| [Key](https://www.drupal.org/project/key) (`key`) | 1.23 | Holds the pgvector password as a reference to an environment variable, so no password is stored in config |
| [AI CKEditor integration](https://www.drupal.org/project/ai_ckeditor) (`ai_ckeditor`) | 1.5.0-beta6 | The **AI Assistant** button in the editor: Generate, Modify with a prompt, Fix spelling, Summarize, Tone, Translate |
| [AI Content Suggestions](https://www.drupal.org/project/ai_content_suggestions) (`ai_content_suggestions`) | 1.5.3 | Sidebar on the HR Policy edit form: summary, title, tone and keyword suggestions (keywords use the custom prompt `suggest_tags__hr_keywords`) |
| Field Widget Actions (`field_widget_actions`) | 1.5.0 | Required by AI Content Suggestions |
| [AI Translate](https://www.drupal.org/project/ai_translate) (`ai_translate`) | 1.4.5 | "Translate with AI" on a policy's Translate tab; Bengali translations are saved as unpublished drafts |
| AI API Explorer (`ai_api_explorer`) | 1.5.3 | Admin test screens for prompts and embeddings (`/admin/config/ai/explorers`), used while setting up the models |

## Custom

| Module | Used for |
|---|---|
| HRFlow Assistant (`hrflow_assistant`) | The HR assistant at `/hr-assistant`: retrieves the policy sections, asks the model to answer only from them with citations, says "not covered" when nothing matches, and streams the answer. Source: [`web/modules/custom/hrflow_assistant`](../web/modules/custom/hrflow_assistant). See the README for [why it is custom](../README.md#why-a-custom-assistant-module) |

## Drupal core

Drupal 11.4.14. Grouped by what they do here.

| Purpose | Modules |
|---|---|
| HR policies as content | `node` (HR Policy content type, revisions), `field`, `text`, `options`, `datetime`, `file`, `image`, `link`, `field_ui` |
| Keywords and tones | `taxonomy` (vocabularies `keywords` and `tones`) |
| Editing | `ckeditor5`, `editor`, `filter` (Basic HTML format with the AI button) |
| Bengali translations | `language`, `content_translation` (enabled for this project) |
| Policy list and menus | `views`, `views_ui` (the `/policies` page), `menu_ui`, `menu_link_content` |
| URLs | `path`, `path_alias` (`/policies/leave-policy` and so on) |
| Users and access | `user` (roles: HR editor; anonymous visitors see only the login page) |
| Configuration in git | `config` (export and import of `config/sync`) |
| Admin interface | `navigation`, `contextual`, `help`, `claro` (admin theme) |
| Front end | `olivero` (theme), `block`, `block_content`, `breakpoint` |
| Performance | `page_cache`, `dynamic_page_cache`, `big_pipe` |
| Housekeeping | `automated_cron`, `dblog` (log messages), `update` (update status), `system`, `mysql` (database driver) |
| From the standard install, not used by this project | `announcements_feed`, `layout_builder`, `layout_discovery` |

## Installed but not enabled

Composer installs these as dependencies or as part of the same projects, but the site does not use them.

| Module | Why it is off |
|---|---|
| AI Assistant API (`ai_assistant_api`), AI Chatbot (`ai_chatbot`) | Drupal AI's built-in assistant. Tried first: with the local 3B model it crashed, gave wrong numbers and invented a policy, so it was removed in favour of `hrflow_assistant` (see the README) |
| AI Search, the copy inside `drupal/ai` | Deprecated in AI 1.5; the standalone `ai_search` project is used instead |
| AI Logging, AI Validations, AI Automators, AI ECA, AI External Moderation, AI Observability, AI Translate Tool, DropAI provider | Not needed for this project |
| Field Validation, Search API Database (and its defaults) | Not needed: the index uses the AI Search backend |

## Libraries and tools

| Package | Used for |
|---|---|
| `league/commonmark` | Converts the Markdown policies in `hr-docs/` to HTML on import (`scripts/import-hr-docs.php`) |
| `cweagans/composer-patches` | Applies the Ollama provider patch in `patches/` |
| `drush/drush` | Command line: setup, indexing, evaluations |
| `drupal/core-dev` (development only) | PHPUnit and the Drupal coding standards (`phpcs`) |
| `@playwright/test` (npm, development only) | Browser tests in `tests/e2e` |
| `openai-php/client` (dependency of `drupal/ai`) | Used by the Ollama provider as a client for Ollama's OpenAI-compatible endpoint on your own machine; no OpenAI account or key is involved |

Outside Drupal: DDEV (PHP 8.3, MariaDB), PostgreSQL 17 with pgvector 0.8.7 (container defined in [`.ddev/docker-compose.pgvector.yaml`](../.ddev/docker-compose.pgvector.yaml)), and Ollama 0.40 with `llama3.2`, `qwen2.5:1.5b` and `nomic-embed-text`.
