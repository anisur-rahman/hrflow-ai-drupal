# HRFlow AI Assistant: Drupal edition

An HR policy assistant built **inside Drupal 11 with the Drupal AI module**, running entirely on **local models (Ollama)**. Employees ask questions and get short answers taken only from the company's HR policy pages, with links to the exact sections used. HR editors manage those policies as normal Drupal content and get AI tools in the editor: summarize, rewrite, translate (including Bengali), generate and keyword suggestions.

It is a rebuild of [HRFlow AI Assistant (Vue + Node)](https://github.com/anisur-rahman/hrflow-ai-vue-claude) on a different stack: the same fictional company and HR documents, delivered as AI inside a CMS.

> HRFlow Demo Ltd is fictional. The six HR documents in [`hr-docs/`](hr-docs) are sample data written for this demo.

**Contents:** [Screenshots](#screenshots) · [Features](#features) · [How it works](#how-it-works) · [Why a custom assistant module](#why-a-custom-assistant-module) · [Problems found and fixed](#problems-found-and-fixed) · [Versions](#versions) · [Modules used and why](docs/MODULES.md) · [Setup](#setup) · [Tests](#tests) · [Cost and billing](#cost-and-billing) · [Limitations](#limitations) · [Project structure](#project-structure)

## Screenshots

**HR assistant**: an answer with its cited section, a second question in the same conversation, and a question the policies do not cover.

![HR assistant chat](docs/screenshots/hr-assistant-chat.png)

| On a phone | HR policies list |
|---|---|
| ![HR assistant on a phone](docs/screenshots/hr-assistant-mobile.png) | ![HR policies list](docs/screenshots/policies-list.png) |

**Editor AI tools** (HR editors only): the AI Assistant menu in the editor, the Tone tool rewriting a section in Plain English, and keyword suggestions in the sidebar.

![AI Assistant menu in the editor](docs/screenshots/editor-ai-menu.png)

![Tone tool](docs/screenshots/editor-ai-tone.png)

![Keyword suggestions](docs/screenshots/editor-suggestions.png)

## Features

**For employees** (any logged-in user)
- **HR assistant** at `/hr-assistant` (also the front page):
  - Answers come only from the HR policy pages, as short answers citing `[1]`, `[2]`, with links to the policy sections used.
  - If the policies do not cover a question, it says so instead of guessing.
  - Answers stream in as they are written.
  - Follow-up questions use the conversation ("And for part-time employees?").
  - Bengali questions get Bengali answers.
  - Choice of the allowed local models: `llama3.2` (default) or `qwen2.5:1.5b`.
- **HR policies** list at `/policies` and the policy pages themselves.

**For HR editors** (role `HR editor`)
- HR policies as Drupal content, with revisions: every save is a revision and can be reverted. Saving a policy re-indexes it for the assistant straight away.
- **AI Assistant** in the editor toolbar: Generate with AI, Modify with a prompt, Fix spelling, Summarize, Tone (Friendly, Formal, Plain English, Concise) and Translate (English and Bengali). Results appear in a dialog first, and the editor decides whether to insert them.
- **Sidebar suggestions** on the edit form: summary, title, tone and keywords. A custom prompt keeps keywords specific ("annual leave, sick leave…") instead of generic ("employee, company…").
- **Translate with AI**: Bengali translations of whole policies are created as **unpublished drafts** for review.

**Access**
- Logged-out visitors only see the login form; it is an internal HR site.
- Only administrators can change the AI settings.

## How it works

```mermaid
flowchart LR
    Q[Question] --> T{Bengali?}
    T -- yes --> TR[Translate the query<br>to English, llama3.2]
    T -- no --> S
    TR --> S[Search the HR policy sections<br>Search API + AI Search<br>pgvector, nomic-embed-text]
    S --> C{Best score<br>at least 0.5?}
    C -- no --> N[Not covered<br>no model call]
    C -- yes --> L[llama3.2 answers from the<br>numbered sections only,<br>cites them or says NOT_COVERED]
    L --> F[Code builds the source<br>links from the citations]
```

| Part | How it is done |
|---|---|
| Stack | Drupal 11.4 on DDEV (PHP 8.3, MariaDB), Olivero front end, Claro admin |
| Models | [Ollama](https://ollama.com) on the Mac: `llama3.2` (chat), `qwen2.5:1.5b` (chat), `nomic-embed-text` (embeddings, 768 dimensions) |
| AI framework | [Drupal AI](https://www.drupal.org/project/ai) with the Ollama provider |
| Vector database | PostgreSQL 17 + pgvector 0.8 in a DDEV container ([`.ddev/docker-compose.pgvector.yaml`](.ddev/docker-compose.pgvector.yaml)) |
| Indexing | Search API + AI Search: each policy is split on its H2 headings, so one section is one chunk (6 policies, 41 chunks). The chunk text carries the policy title, who it applies to and the page URL. Only published English pages are indexed. |
| Assistant | Custom module [`hrflow_assistant`](web/modules/custom/hrflow_assistant): service `HrAssistant`, a page at `/hr-assistant` and a streaming endpoint `POST /hr-assistant/ask` (newline-delimited JSON events, CSRF-protected) |
| Editor AI | AI CKEditor, AI Content Suggestions, AI Translate |
| Configuration | Everything is in [`config/sync`](config/sync); the scripts in [`scripts/`](scripts) set up content and re-apply settings |

## Why a custom assistant module

The Drupal AI module ships its own assistant and chatbot. I tried it first, with the same index and `llama3.2`, and most answers were wrong:

| Question | Built-in assistant |
|---|---|
| Carry-over days | Crashed: the model invented an action name that does not exist |
| Mileage rate | "60p per mile" (the policy says USD 0.55) |
| Annual leave, in Bengali | 10 days (the policy says 22) |
| Company car policy (not in the documents) | Invented a whole policy |
| Doctor's note | Right fact plus four rules it made up |

That assistant needs the model to plan its own actions in JSON, and it writes the final answer with its own general prompt. A 3B local model cannot do that reliably. The `hrflow_assistant` module keeps the same Drupal AI provider, index and models, but fixes the steps in code:
- It always searches first.
- It skips the model when nothing relevant is found.
- It gives the model numbered sections with strict rules.
- It builds the source links itself.

With the same model, it answers all 12 evaluation questions correctly (see [Tests](#tests)).

## Problems found and fixed

These came up while building and are worth knowing for anyone combining these modules:

1. **Pages silently disappeared from the vector database after an edit.**
   - Cause: AI Search remembers how many chunks of each page it has indexed. With Search API's default tracker, that counter is not reset when a page changes, so the next run deletes the old chunks and writes none, while still reporting the page as indexed.
   - Fix: use the **AI Search tracker** (`ai_search_tracker`), set in [`scripts/create-hr-search-index.php`](scripts/create-hr-search-index.php).
2. **Batch embeddings failed with Ollama.** The provider's batch method sent Drupal's model ID (`nomic_embed_text_latest`) instead of Ollama's name (`nomic-embed-text:latest`). A small patch is applied with Composer: [`patches/`](patches).
3. **Installing from config left no pgvector table.** The table is created when the search server is saved in the admin form, not when it is imported. The index script now creates it if it is missing.
4. **pgvector metadata columns** are only added when the index is saved or cleared; the script re-saves the index.
5. **AI Search needs a tokenizer model setting**, which the admin form fills in automatically. Without it, indexing crashes.
6. **The editor's AI button was hidden** in CKEditor's "Show more items" menu. A toolbar line break puts it on its own row.

## Versions

| Release | Date | Contents |
|---|---|---|
| [v1.0.1](https://github.com/anisur-rahman/hrflow-ai-drupal/releases/tag/v1.0.1) (latest) | 2026-11-28 | Fix: no false "not covered" on a new topic mid-conversation; reliable Bengali search with either model; module guide; project structure |
| [v1.0](https://github.com/anisur-rahman/hrflow-ai-drupal/releases/tag/v1.0) | 2026-11-28 | HR assistant with RAG, editor AI tools, roles, tests |

| Component | Version |
|---|---|
| Drupal core | 11.4.14 |
| Drupal AI (`drupal/ai`) | 1.5.3 |
| Ollama provider (`ai_provider_ollama`) | 1.2.0-rc3, plus a local patch |
| AI Search (`ai_search`) | 1.3.0-alpha6 |
| pgvector provider (`ai_vdb_provider_postgres`) | 1.0.0-alpha4 |
| AI CKEditor (`ai_ckeditor`) | 1.5.0-beta6 |
| AI Content Suggestions / AI Translate | 1.5.3 / 1.4.5 |
| Search API | 1.43.0 |
| Drush | 13.8 |
| PostgreSQL / pgvector | 17 / 0.8.7 |
| Ollama | 0.40 |

Why each module was chosen (with the alternatives), what each one is used for, and what is installed but left off are in **[docs/MODULES.md](docs/MODULES.md)**.

Several of these modules are alpha, beta or release candidate versions. They were the newest available on 2026-11-28, and the stable alternatives were deprecated or needed the unreleased Drupal AI 2.x.

## Setup

Needs [DDEV](https://ddev.com) with Docker, and [Ollama](https://ollama.com) running on the host with the three models:

```bash
ollama pull llama3.2
ollama pull qwen2.5:1.5b
ollama pull nomic-embed-text
```

Then, from the project folder:

```bash
scripts/setup.sh
```

[`scripts/setup.sh`](scripts/setup.sh) does the following:
1. Starts DDEV, including the pgvector container.
2. Installs Drupal from `config/sync`.
3. Imports the six policies from `hr-docs/`.
4. Builds the search index.
5. Configures the editor AI tools.
6. Creates the roles and the local demo accounts.

The site is at https://hrflow-ai-drupal.ddev.site. Optionally, `ddev drush php:script scripts/suggest-keywords.php` fills in AI-suggested keywords for each policy.

| Demo account (local only) | Password | Can |
|---|---|---|
| `employee` | `demo-employee` | Read policies, use the HR assistant |
| `hr.editor` | `demo-hr-editor` | Also edit, revise and translate policies, with AI tools |
| `admin` | `admin` | Everything |

Ollama is reached from the containers at `http://host.docker.internal:11434`. Editing a file in `hr-docs/` and running `ddev drush php:script scripts/import-hr-docs.php` updates the matching page as a new revision.

## Tests

Run everything with `npm install` (first time only), then `scripts/test-all.sh`:

| Check | What it covers | Result for v1.0 |
|---|---|---|
| Unit tests (PHPUnit) | How replies become answers: refusals, citations, guards for small-model mistakes | 10/10 |
| Coding standards (`phpcs`, Drupal and DrupalPractice) | Custom module and scripts | Clean |
| [`eval-retrieval.php`](scripts/eval-retrieval.php) | 15 questions with known answers: is the right policy and section found? | Right policy first: 15/15; right section first: 15/15 |
| [`eval-answers.php`](scripts/eval-answers.php) | 13 questions through the whole pipeline: facts, cited page, Bengali, a follow-up, a new topic mid-conversation, 3 questions the policies do not cover | `llama3.2` 13/13; `qwen2.5:1.5b` (add `-- qwen2_5_1_5b`) 13/13 on 2 of 3 runs, sometimes leaving the number out of its Bengali answer |
| Browser tests (Playwright, installed Chrome) | Access per role, the assistant (sources, follow-up, Bengali, refusals, second model, CSRF, phone width), the editor AI tools | 14/14 |

The evaluations and browser tests use the real local models, so wording varies between runs; the checks look for facts and sources, not exact text. `npm run screenshots` retakes the README screenshots.

Before tagging v1.0, a fresh clone was set up with `scripts/setup.sh` and passed the unit tests, both evaluations and the browser tests.

## Cost and billing

**Running this project costs nothing.**
- All AI runs locally in Ollama: chat, embeddings, translation and editor tools.
- No paid AI provider module is installed, and there are no API keys.
- Nothing is sent to OpenAI, Anthropic or any other AI service.

The `openai-php/client` library in `vendor/` is a dependency of Drupal AI. The Ollama provider uses it only as a client for Ollama's OpenAI-compatible endpoint on your own machine.

## Limitations

- **Small local models.**
  - The assistant is reliable on the evaluation questions, but a 3B model can still misread a question that is phrased unusually.
  - The editor tools are suggestions to review. In one test run, the Tone tool's Plain English rewrite of the sick leave section changed its meaning ("not paid out" became something different). Another run was faithful.
- **Bengali.**
  - Answers in the assistant get the facts right, but the wording can be clumsy.
  - Whole-page translations with `llama3.2` are not good enough to publish. In a test, the Leave Policy title came out as something like "employment prohibition period". This is why AI translations are saved as unpublished drafts.
- **Streaming arrives in a few bursts**, not word by word. The Ollama provider reads the model's stream in chunks; the same happens inside PHP.
- **Pre-release modules** (alpha, beta, release candidate) and one local patch: check them when updating.

## Project structure

A standard Drupal 11 Composer project. Everything specific to HRFlow is in the folders marked ★; the rest is Drupal, contributed modules and tooling.

```text
hrflow-ai-drupal/
├── ★ web/modules/custom/hrflow_assistant/   The HR assistant (custom Drupal module)
├── ★ config/sync/                           All site configuration, exported to YAML (201 files)
├── ★ hr-docs/                               The six fictional HR policies, in Markdown
├── ★ scripts/                               Setup, configuration, evaluation and test scripts
├── ★ tests/e2e/                             Playwright browser tests and screenshot tasks
├── ★ patches/                               Local fix for the Ollama provider
├── ★ docs/                                  Module guide and screenshots
├── .ddev/                                   Local environment: DDEV + the pgvector container
├── web/                                     Drupal web root (core and contrib are installed by Composer)
├── composer.json · composer.lock            PHP dependencies (Drupal, Drupal AI, Search API…)
├── patches.lock.json                        Records the applied patches (composer-patches 2)
├── package.json · playwright.config.ts      Browser test tooling
└── README.md
```

### The HR assistant module

[`web/modules/custom/hrflow_assistant`](web/modules/custom/hrflow_assistant): the only custom PHP in the project.

```text
hrflow_assistant/
├── src/
│   ├── HrAssistant.php                      The RAG pipeline: translate the query, search, decide "covered",
│   │                                        prompt the model, turn citations into source links
│   ├── Controller/HrAssistantController.php The /hr-assistant page and the streaming endpoint POST /hr-assistant/ask
│   └── Hook/HrflowAssistantHooks.php        hook_theme (Drupal 11 attribute-based hooks)
├── js/hr-assistant.js                       Chat UI: sends the question, reads the event stream, shows sources
├── css/hr-assistant.css                     Chat styles (phone-friendly)
├── templates/hrflow-assistant.html.twig     Page markup: intro, example questions, messages, form
├── config/
│   ├── install/hrflow_assistant.settings.yml  Defaults: models allowed, top 4 sections, minimum score 0.5…
│   └── schema/hrflow_assistant.schema.yml     Config schema for those settings
├── tests/src/Unit/HrAssistantTest.php       Unit tests: refusals, citations, guards (no model needed)
├── hrflow_assistant.routing.yml             Routes, permission checks and CSRF protection
├── hrflow_assistant.permissions.yml         "Use the HR assistant" permission
├── hrflow_assistant.services.yml            Registers the HrAssistant service
├── hrflow_assistant.libraries.yml           Attaches the JS and CSS
├── hrflow_assistant.links.menu.yml          "HR Assistant" link in the main menu
└── hrflow_assistant.info.yml                Module definition and dependencies
```

### Scripts

[`scripts/`](scripts): run from the project folder; the PHP scripts run inside Drupal with `ddev drush php:script`. They are safe to run more than once.

| Script | What it does | When |
|---|---|---|
| [`setup.sh`](scripts/setup.sh) | Builds the whole site from the repository (runs the steps below in order) | Once, after cloning |
| [`test-all.sh`](scripts/test-all.sh) | Runs every check: unit tests, coding standards, evaluations, browser tests | Before committing |
| [`create-hr-policy-type.php`](scripts/create-hr-policy-type.php) | The HR Policy content type and its fields | Already in `config/sync`; kept as documentation |
| [`import-hr-docs.php`](scripts/import-hr-docs.php) | Imports `hr-docs/*.md` as HR Policy pages; re-running updates changed pages as new revisions | After editing a file in `hr-docs/` |
| [`create-hr-search-index.php`](scripts/create-hr-search-index.php) | Search server, index, tracker, the pgvector table and its columns | Setup; after changing index settings |
| [`configure-ai-editor-tools.php`](scripts/configure-ai-editor-tools.php) | The AI Assistant button in the editor and the Tones terms | Setup |
| [`configure-ai-content-suggestions.php`](scripts/configure-ai-content-suggestions.php) | The edit-form sidebar and the HR keywords prompt | When re-applying settings |
| [`configure-roles.php`](scripts/configure-roles.php) | Access rules, the HR editor role, the local demo accounts | Setup |
| [`suggest-keywords.php`](scripts/suggest-keywords.php) | Fills empty Keywords with AI suggestions, saved as reviewable revisions | Optional |
| [`eval-retrieval.php`](scripts/eval-retrieval.php) | 15 known-answer questions: is the right section found? | After changing chunking, index or embeddings |
| [`eval-answers.php`](scripts/eval-answers.php) | 13 questions through the whole pipeline (add `-- <model_id>` for another model) | After changing prompts, models or `HrAssistant.php` |

### Configuration

[`config/sync`](config/sync) holds the whole site setup. The files specific to this project:

| What | Files |
|---|---|
| HR Policy content type | `node.type.hr_policy`, `field.field.node.hr_policy.*`, `core.entity_*_display.node.hr_policy.default` |
| Search and vectors | `search_api.server.hr_vectors`, `search_api.index.hr_policies`, `ai_search.index.hr_policies`, `ai_vdb_provider_postgres.settings`, `key.key.pgvector_password` |
| AI models and prompts | `ai.settings` (default models), `ai_provider_ollama.settings`, `ai.ai_prompt.*` (including `suggest_tags__hr_keywords`) |
| Editor AI | `editor.editor.basic_html` (AI Assistant button), `ai_ckeditor.settings`, `ai_content_suggestions.settings`, `ai_translate.settings` |
| The assistant | `hrflow_assistant.settings` |
| Access and roles | `user.role.*` (including `hr_editor`), `system.site` (front page, login page for 403) |
| Lists, menus, vocabularies | `views.view.hr_policies`, `core.menu.static_menu_link_overrides`, `taxonomy.vocabulary.keywords`, `taxonomy.vocabulary.tones` |
| Bengali | `language.entity.bn`, `language.content_settings.node.hr_policy` |

Change settings in the admin UI, then run `ddev drush config:export` and commit the YAML.

### Tests

| Where | What |
|---|---|
| [`web/modules/custom/hrflow_assistant/tests/src/Unit`](web/modules/custom/hrflow_assistant/tests/src/Unit) | PHPUnit unit tests |
| [`tests/e2e/access.spec.ts`](tests/e2e/access.spec.ts) | Who can see and edit what |
| [`tests/e2e/assistant.spec.ts`](tests/e2e/assistant.spec.ts) | The assistant: sources, follow-ups, Bengali, refusals, second model, CSRF, phone width |
| [`tests/e2e/editor-tools.spec.ts`](tests/e2e/editor-tools.spec.ts) | The editor AI tools |
| [`tests/e2e/screenshots.spec.ts`](tests/e2e/screenshots.spec.ts) | Retakes the screenshots in `docs/screenshots` (`npm run screenshots`) |
| [`tests/e2e/helpers.ts`](tests/e2e/helpers.ts) | Log in as a demo account, ask the assistant a question |
| [`scripts/eval-*.php`](scripts) | Retrieval and answer evaluations against the real models |

### Where to look when you want to…

| …change | Look at |
|---|---|
| How answers are built, refused or cited | `src/HrAssistant.php` (prompt in `SYSTEM_PROMPT`) |
| Allowed models, number of sections, minimum score | `config/sync/hrflow_assistant.settings.yml` (no admin form): edit it and run `ddev drush config:import`, or use `ddev drush config:edit hrflow_assistant.settings` |
| The chat page or its streaming | `src/Controller/HrAssistantController.php`, `js/hr-assistant.js` |
| What goes into the vector index | `scripts/create-hr-search-index.php`, then re-index |
| An HR policy | Edit the page in Drupal, or the Markdown in `hr-docs/` and re-import |
| The editor's AI tools | `scripts/configure-ai-editor-tools.php`, `scripts/configure-ai-content-suggestions.php` |
| Who can do what | `scripts/configure-roles.php` |
| The pgvector container | `.ddev/docker-compose.pgvector.yaml` |

### Not in the repository

| What | Why |
|---|---|
| `vendor/`, `web/core/`, `web/modules/contrib/` | Installed by `ddev composer install` from `composer.lock` |
| `web/sites/*/files/`, the database, the vectors | Site data; `scripts/setup.sh` rebuilds it |
| `node_modules/`, `test-results/`, `playwright-report/` | Installed or generated by npm and Playwright |
