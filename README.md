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
| v1.0 | 2026-11-28 | HR assistant with RAG, editor AI tools, roles, tests |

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

```
config/sync/                     Drupal configuration (content type, index, AI settings, roles, views…)
hr-docs/                         The six fictional HR policies (Markdown), imported as pages
patches/                         Local patch for the Ollama provider (batch embeddings)
scripts/
  setup.sh                       Build the site from this repository
  test-all.sh                    Run all checks
  create-hr-policy-type.php      HR Policy content type and fields
  import-hr-docs.php             Markdown -> HR Policy pages (re-runnable, revisions)
  create-hr-search-index.php     AI Search server + index, pgvector table, tracker
  configure-ai-editor-tools.php  AI Assistant in the editor toolbar, tones
  configure-ai-content-suggestions.php  Sidebar suggestions and the keywords prompt
  configure-roles.php            Access, HR editor role, demo accounts
  suggest-keywords.php           AI keywords for the policies (optional)
  eval-retrieval.php             Retrieval evaluation
  eval-answers.php               Answer evaluation
tests/e2e/                       Playwright browser tests and screenshot tasks
web/modules/custom/hrflow_assistant/   The HR assistant module (service, controller, JS, CSS, unit tests)
.ddev/docker-compose.pgvector.yaml     pgvector container
```
