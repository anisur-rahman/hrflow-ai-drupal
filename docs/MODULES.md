# Modules used, and why

All modules and themes enabled on the site (54), **why each one was chosen**, the alternatives, and what is installed but deliberately left off. The list matches `/admin/modules` on the running site.

To regenerate the list: `ddev drush pm:list --status=enabled`.

**Contents:** [Screenshots](#screenshots) · [Ground rules](#ground-rules-behind-the-choices) · [At a glance](#at-a-glance) · [AI and search](#ai-and-search-modules) · [Editor AI](#editor-ai-modules) · [Custom module](#custom-module) · [Drupal core](#drupal-core) · [Not enabled](#installed-but-not-enabled) · [Libraries and tools](#libraries-and-tools) · [Updating](#when-updating)

## Screenshots

From **Extend** (`/admin/modules`) on the running site. Retake them with `npm run screenshots`.

**AI-related packages.** A checked box means enabled; an empty box means installed but deliberately left off, for example AI Automators, AI Logging and Drupal AI's own chatbot (AI Assistant API, AI Chatbot). The reasons are below.

![AI-related packages on the Extend page](screenshots/admin-modules-ai.png)

<details>
<summary><strong>Every enabled module</strong> (switched-off modules hidden; a long image)</summary>

![All enabled modules on the Extend page](screenshots/admin-modules-enabled.png)

</details>

## Ground rules behind the choices

Every choice below follows from these four rules:

1. **$0 to run.** Only local models (Ollama), with no paid AI service and no API keys. This rules out the OpenAI, Anthropic and other cloud providers, and any cloud vector database.
2. **Use Drupal AI where it works, replace it where it doesn't.** Prefer the official Drupal AI ecosystem, so the site stays maintainable by other Drupal developers. Write custom code only when a module was tried and failed with small local models, and document why.
3. **Current, maintained versions.** All versions were checked on drupal.org on 2026-11-28. Where Drupal AI 1.5 marks a built-in submodule as deprecated, the standalone project that replaces it is used, even if it is alpha or beta.
4. **Everything reproducible from git.** Settings live in `config/sync`, content comes from `hr-docs/`, and `scripts/setup.sh` rebuilds the site from a fresh clone (this was tested).

## At a glance

| Module | Version | One-line reason |
|---|---|---|
| `ai` | 1.5.3 | The standard AI framework for Drupal; everything else plugs into it |
| `ai_provider_ollama` | 1.2.0-rc3 + patch | The only provider for free, local models |
| `ai_search` | 1.3.0-alpha6 | Turns Search API into a vector search (RAG); the built-in copy is deprecated |
| `ai_vdb_provider_postgres` | 1.0.0-alpha4 | Vectors in PostgreSQL + pgvector: one familiar database, no extra service |
| `search_api` | 1.43.0 | Required by AI Search; gives indexing on save, trackers and status for free |
| `key` | 1.23 | Keeps the database password out of exported config |
| `ai_ckeditor` | 1.5.0-beta6 | AI tools inside the editor; the built-in copy is deprecated |
| `ai_content_suggestions` | 1.5.3 | Suggestions an editor reviews, instead of AI writing fields automatically |
| `field_widget_actions` | 1.5.0 | Required by AI Content Suggestions |
| `ai_translate` | 1.4.5 | One-click translation that fits Drupal's normal translation workflow |
| `ai_api_explorer` | 1.5.3 | Admin screens to test models without writing code |
| `hrflow_assistant` | custom | Drupal AI's own chatbot was unreliable with a 3B model |

## AI and search modules

### AI Core (`ai`) 1.5.3

**What it does here:**
- Connects Drupal to AI providers.
- Stores the default model for each task (chat: `llama3.2`; embeddings: `nomic-embed-text`).
- Holds the prompts as editable config entities.

**Why:**
- It is the official, actively developed AI framework for Drupal; every module below depends on it.
- Custom code (`hrflow_assistant`) calls models through the same API, so switching provider or model is a settings change, not a code change.

**Why 1.5.3, not 1.6:** 1.5.3 was the newest stable release; 1.6 was still in beta.

**Watch out:**
- In 1.5 several submodules are deprecated and live in their own projects now (AI Search, AI CKEditor and others). Install the standalone projects.
- Drupal picks the standalone copy when both exist. Check the path with `drush php:eval 'echo \Drupal::service("extension.list.module")->getPath("ai_search");'`.

### Ollama Provider (`ai_provider_ollama`) 1.2.0-rc3 + patch

**What it does here:** connects Drupal AI to the Ollama server on the Mac (`http://host.docker.internal:11434` from inside DDEV). It is the only AI provider installed.

**Why:**
- Ollama runs open models locally for free, which is rule 1.
- The models used (`llama3.2` 3B, `qwen2.5:1.5b`, `nomic-embed-text`) fit comfortably in 24 GB of RAM.

**Alternatives:**
- OpenAI, Anthropic and other cloud providers were not used, because of cost and API keys (rule 1). Because the code goes through Drupal AI, one could be added later without code changes.
- Running the models inside DDEV would make the containers heavy and slower on a Mac; Ollama on the host uses Apple Silicon directly.

**Why a release candidate:** 1.2.0-rc3 was the newest version and is compatible with AI 1.5.

**The patch ([`patches/`](../patches)):**
- `embeddingsCollection()`, the batch method AI Search uses, sent Drupal's model ID (`nomic_embed_text_latest`) instead of Ollama's model name (`nomic-embed-text:latest`), so every batch failed. AI Search then fell back to one call per chunk.
- The patch adds the same name mapping that `embeddings()` already has. It is applied by `cweagans/composer-patches`.
- **Remove it once the provider fixes this upstream.**

### AI Search (`ai_search`) 1.3.0-alpha6

**What it does here:**
- A Search API backend that stores content as vectors.
- Splits each HR policy on its H2 headings (one chunk per section, 41 chunks for 6 policies) and embeds the chunks.
- Searches by meaning.

**Why:**
- It is the Drupal AI way to do retrieval (RAG).
- It reuses Search API, so indexing on save, field mapping, access checks and the status screens come for free.

**Why this version:**

| Option | Why not |
|---|---|
| The `ai_search` copy inside `drupal/ai` 1.5 | Marked deprecated |
| AI Search 2.x | Requires the unreleased `drupal/ai` 2.x-dev |
| **1.3.0-alpha6** | The newest version that works with AI 1.5, so it was chosen |

**Settings that matter, and why:**
- **Heading-based chunking.** The policies are well structured, so one section per chunk keeps each answer and citation precise. Fixed-size chunks would cut rules in half.
- **The AI Search tracker (`ai_search_tracker`).** With Search API's default tracker, editing a page left its chunk counter stale. The next run deleted the page's vectors and wrote none, while still reporting the page as indexed. This was reproduced, then fixed by switching tracker. **Do not switch back.**
- **Only English pages are indexed.** `nomic-embed-text` is an English model. Bengali questions are translated to English before searching.
- **Each chunk carries the page title, "applies to" and the page URL**, so answers can cite and link the section.

### Postgres VDB Provider (`ai_vdb_provider_postgres`) 1.0.0-alpha4

**What it does here:** stores and searches the vectors in PostgreSQL with the pgvector extension. pgvector runs as an extra DDEV container ([`.ddev/docker-compose.pgvector.yaml`](../.ddev/docker-compose.pgvector.yaml)).

**Why:**
- PostgreSQL is a database most teams already know and can back up.
- pgvector is free and runs in a single container.
- The same stack was used in the Vue edition of this project, so its results can be compared.

**Alternatives:**
- Milvus is the other main vector database provider for Drupal AI. It needs more services and memory; it was assessed but not tried.
- Cloud vector databases such as Pinecone or Zilliz Cloud were ruled out by rule 1.

**Why Drupal itself stays on MariaDB:** DDEV's default, well-tested database runs Drupal. pgvector holds only the vectors, which can be rebuilt at any time with `drush search-api:index`.

**Watch out:**
- When the site is installed from config, the pgvector table is not created; only saving the server in the admin form creates it. `scripts/create-hr-search-index.php` creates it if missing, and `setup.sh` runs that before importing content.
- Metadata columns are added only when the index is saved or cleared; the same script re-saves the index.

### Search API (`search_api`) 1.43.0

**What it does here:**
- Provides the indexing framework: the server `hr_vectors` and the index `hr_policies`.
- Re-indexes a policy the moment it is saved, and removes unpublished or deleted ones.

**Why:** AI Search requires it, and it brings mature, well-tested indexing behaviour that would otherwise have to be written by hand.

### Key (`key`) 1.23

**What it does here:** the pgvector password setting points to a Key, and the Key reads the `PGVECTOR_PASSWORD` environment variable.

**Why:**
- Drupal config is exported to git, so a password stored directly in settings would end up in the repository.
- With Key, the exported config contains only the name of the environment variable.
- The pgvector module expects a Key for its password anyway.

## Editor AI modules

### AI CKEditor integration (`ai_ckeditor`) 1.5.0-beta6

**What it does here:**
- Adds an **AI Assistant** button to the Basic HTML editor, with these tools: Generate, Modify with a prompt, Fix spelling, Summarize, Tone (Friendly, Formal, Plain English, Concise) and Translate (English, Bengali).
- Results appear in a dialog first; the editor decides whether to insert them.

**Why:** editors stay in the tool they already use, and nothing changes until they accept it. That matters because small models make mistakes: one test run's "Plain English" rewrite changed the meaning of a rule.

**Why beta:**
- The copy inside `drupal/ai` 1.5.3 is marked deprecated.
- The standalone project replaces it, and beta6 was its newest version.

**Watch out:** the button is placed on its own toolbar row (a `-` line break). Otherwise CKEditor hides it in the "Show more items" menu, where editors miss it.

### AI Content Suggestions (`ai_content_suggestions`) 1.5.3, with Field Widget Actions (`field_widget_actions`) 1.5.0

**What it does here:** adds a sidebar on the HR Policy edit form with these tools: Summarize, Suggest title, Alter tone and Suggest keywords. Field Widget Actions is only there because this module requires it.

**Why this and not AI Automators:**
- AI Automators fills fields automatically on save. That means no human check, and an extra model call on every save.
- For HR policies, suggestions that an editor accepts are safer and cheaper.

**Change made:** the default keyword prompt returned generic words ("Employee, Company, Policy"). A custom prompt, `suggest_tags__hr_keywords`, asks for specific HR topics instead ("annual leave, sick leave…").

### AI Translate (`ai_translate`) 1.4.5

**What it does here:** adds "Translate with AI" to a policy's Translate tab and creates a Bengali translation of the whole page.

**Why:**
- It plugs into Drupal's standard translation system (`language` and `content_translation`), so translations are normal Drupal translations: editable, with revisions, and with their own publish state.
- No separate translation tool is needed.

**Setting that matters:** new translations are **unpublished drafts** (`translation_status: create_draft`). In testing, `llama3.2` translated the Leave Policy title into something like "employment prohibition period", so a person must review every translation before it goes live.

### AI API Explorer (`ai_api_explorer`) 1.5.3

**What it does here:** admin screens at `/admin/config/ai/explorers` to send a test prompt or embedding to a model.

**Why:**
- It is the quickest way to check that a model or provider works, without writing code. It was used while setting up Ollama.
- Admin only.
- It can be uninstalled on a production site.

## Custom module

### HRFlow Assistant (`hrflow_assistant`)

**What it does here:** runs the HR assistant at `/hr-assistant`. Source: [`web/modules/custom/hrflow_assistant`](../web/modules/custom/hrflow_assistant).

**Why custom:** Drupal AI's own assistant (`ai_assistant_api` with `ai_chatbot`) was configured first and tested with the same index and `llama3.2`. It got 5 of 6 test answers wrong:
- It crashed on one question: the model invented an action that does not exist.
- It said the mileage rate was 60p; the policy says USD 0.55.
- It said annual leave is 10 days; the policy says 22.
- It invented a whole company-car policy.

That assistant needs the model to plan its own actions in JSON, which is too much for a 3B model.

**How the custom module avoids that:** it keeps the same Drupal AI provider, index and models, but fixes the steps in code:
1. Always search first.
2. If nothing scores at least 0.5, answer "not covered" without calling the model.
3. Otherwise, give the model numbered sections with strict rules (answer only from them, cite `[n]`, or reply `NOT_COVERED`).
4. Build the source links in code from the citations.

**Result:** with this design, the same model passes all 13 answer-evaluation questions. The README section ["Why a custom assistant module"](../README.md#why-a-custom-assistant-module) has the full comparison.

**When to revisit:** with a larger model (cloud or local), Drupal AI's assistant or AI Agents may work well. Re-run `scripts/eval-answers.php` to compare before switching.

## Drupal core

Drupal 11.4.14 (the latest stable release; 12.0 was a release candidate). Grouped by what they do here.

| Purpose | Modules | Why |
|---|---|---|
| HR policies as content | `node`, `field`, `text`, `options`, `datetime`, `file`, `image`, `link`, `field_ui` | Policies are a normal content type (`hr_policy`) with revisions, so HR can edit them without developers, and every change is tracked and can be reverted |
| Keywords and tones | `taxonomy` | Keywords are shared terms (vocabulary `keywords`) that can be listed and reused. The editor's Tone tool reads its choices from the `tones` vocabulary |
| Editing | `ckeditor5`, `editor`, `filter` | The standard editor and the Basic HTML format, which the AI Assistant button is added to |
| Bengali translations | `language`, `content_translation` | Enabled for this project: Bengali is a site language and HR policies are translatable, which AI Translate builds on |
| Policy list and menus | `views`, `views_ui`, `menu_ui`, `menu_link_content` | `/policies` is a View (no custom code), and the main menu links to it and to the assistant |
| URLs | `path`, `path_alias` | Readable policy URLs (`/policies/leave-policy`), which the assistant uses in its source links |
| Users and access | `user` | Roles: employees read and ask; HR editors edit, translate and use the AI tools; logged-out visitors see only the login page |
| Configuration in git | `config` | Exporting and importing `config/sync`, so the whole set-up is in the repository |
| Admin interface | `navigation`, `contextual`, `help`, `claro` | Drupal 11's standard admin experience |
| Front end | `olivero`, `block`, `block_content`, `breakpoint` | Drupal's default accessible front-end theme; no custom theme was needed |
| Performance | `page_cache`, `dynamic_page_cache`, `big_pipe` | Standard caching. The assistant's answer endpoint is marked as not cacheable |
| Housekeeping | `automated_cron`, `dblog`, `update`, `system`, `mysql` | Standard. `dblog` is where errors (for example "Ollama not running") are logged |
| Not used by this project | `announcements_feed`, `layout_builder`, `layout_discovery` | Left on from Drupal's standard install; safe to uninstall |

## Installed but not enabled

Composer installs these as dependencies or as part of the same projects, but the site does not use them.

| Module | Why it is off |
|---|---|
| AI Assistant API (`ai_assistant_api`), AI Chatbot (`ai_chatbot`) | Tried first and removed. See [HRFlow Assistant](#hrflow-assistant-hrflow_assistant) |
| AI Search, the copy inside `drupal/ai` | Deprecated in AI 1.5; the standalone `ai_search` project is used |
| AI Automators (`ai_automators`) | Would fill fields automatically on save with no review; suggestions are used instead |
| AI Logging (`ai_logging`) | Would store every prompt and answer in the database; not needed. Turn it on temporarily when debugging prompts |
| AI Validations, AI ECA, AI External Moderation, AI Observability, AI Translate Tool, DropAI provider | Not needed for this project |
| Field Validation, Search API Database (and its defaults) | Not needed: the only index uses the AI Search backend |

## Libraries and tools

| Package | Used for | Why |
|---|---|---|
| `league/commonmark` | Converting the Markdown policies in `hr-docs/` to HTML on import | The documents are written in Markdown. CommonMark is the standard, well-maintained PHP parser, and AI Search uses it too |
| `cweagans/composer-patches` 2 | Applying the Ollama provider patch | The standard Drupal way to patch a contributed module: the patch is reapplied on every `composer install` and is easy to remove |
| `drush/drush` 13.8 | Setup, indexing, evaluations | The standard Drupal command line; all scripts run through it |
| `drupal/core-dev` (development only) | PHPUnit and Drupal coding standards (`phpcs`) | Drupal's official test and code-style tools |
| `@playwright/test` (npm, development only) | Browser tests in `tests/e2e` | Same tool and version as the Vue edition. It uses the installed Chrome, so no browser download is needed |
| `openai-php/client` (dependency of `drupal/ai`) | Talking to Ollama | Ollama has an OpenAI-compatible endpoint, so the provider reuses this client against your own machine. No OpenAI account or key is involved |

**Outside Drupal:**

| Tool | Why |
|---|---|
| DDEV (PHP 8.3, MariaDB) | The common local Drupal environment: one command to start, the same on every machine |
| PostgreSQL 17 + pgvector 0.8.7 | The vector store, in its own container |
| Ollama 0.40 with `llama3.2`, `qwen2.5:1.5b`, `nomic-embed-text` | Free local models |

## When updating

- **Ollama provider:** check whether the batch-embeddings bug is fixed upstream. If it is, remove the patch from `composer.json` and `patches/`.
- **AI Search, pgvector provider, AI CKEditor:** these are pre-release versions. After updating, run `scripts/test-all.sh`; the retrieval and answer evaluations catch quality changes.
- **Drupal AI 2.x:** moving to 2.x means AI Search 2.x and re-checking every module above.
- **Models:** after changing a model, re-run `scripts/eval-answers.php`, and the same with `-- <model_id>` for each allowed model.
