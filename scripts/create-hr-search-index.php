<?php

/**
 * @file
 * Creates the AI Search (RAG) server and index for HR Policy pages.
 *
 * Server: Search API "AI Search" backend -> pgvector (table "hr_policies"),
 * embeddings from Ollama nomic-embed-text (768 dimensions), split on H2
 * headings so each chunk is one policy section.
 *
 * Usage: ddev drush php:script scripts/create-hr-search-index.php
 * Then index: ddev drush search-api:index hr_policies
 */

use Drupal\search_api\Entity\Index;
use Drupal\search_api\Entity\Server;

if (!Server::load('hr_vectors')) {
  Server::create([
    'id' => 'hr_vectors',
    'name' => 'HR vectors (pgvector)',
    'description' => 'Vector database for the HR assistant. PostgreSQL + pgvector in DDEV, embeddings from Ollama.',
    'backend' => 'search_api_ai_search',
    'backend_config' => [
      'database' => 'postgres',
      'database_settings' => [
        'database_name' => 'vectors',
        'collection' => 'hr_policies',
        'metric' => 'cosine_similarity',
      ],
      'embeddings_engine' => 'ollama__nomic_embed_text_latest',
      'embeddings_engine_configuration' => [
        'set_dimensions' => TRUE,
        'dimensions' => 768,
      ],
      'embedding_strategy' => 'heading_chunks',
      'embedding_strategy_configuration' => [
        // Tokens. Each policy section is ~60-120 tokens, so one section fits
        // in one chunk.
        'chunk_size' => '500',
        'chunk_min_overlap' => '100',
        'contextual_content_max_percentage' => '30',
        'embedding_collection_size' => 10,
        'heading_levels' => [2],
        'skip_moderation' => TRUE,
      ],
      'include_raw_embedding_vector' => FALSE,
    ],
  ])->save();
  echo "Created server hr_vectors\n";
}

// Model used only to count tokens when sizing chunks (local, no API call).
// The admin form always sets it; indexing fails without it.
$server = Server::load('hr_vectors');
$backend_config = $server->getBackendConfig();
if (empty($backend_config['chat_model'])) {
  $backend_config['chat_model'] = 'ollama__llama3_2_latest';
  $server->setBackendConfig($backend_config)->save();
}

if (!Index::load('hr_policies')) {
  Index::create([
    'id' => 'hr_policies',
    'name' => 'HR policies (RAG)',
    'description' => 'Published HR Policy pages, chunked by section for the HR assistant.',
    'server' => 'hr_vectors',
    'datasource_settings' => [
      'entity:node' => [
        'bundles' => ['default' => FALSE, 'selected' => ['hr_policy']],
        'languages' => ['default' => TRUE, 'selected' => []],
      ],
    ],
    'field_settings' => [
      'title' => [
        'label' => 'Title',
        'datasource_id' => 'entity:node',
        'property_path' => 'title',
        'type' => 'string',
      ],
      'body' => [
        'label' => 'Body',
        'datasource_id' => 'entity:node',
        'property_path' => 'body',
        'type' => 'text',
      ],
      'field_applies_to' => [
        'label' => 'Applies to',
        'datasource_id' => 'entity:node',
        'property_path' => 'field_applies_to',
        'type' => 'string',
      ],
      'field_policy_owner' => [
        'label' => 'Owner',
        'datasource_id' => 'entity:node',
        'property_path' => 'field_policy_owner',
        'type' => 'string',
      ],
      'field_last_reviewed' => [
        'label' => 'Last reviewed',
        'datasource_id' => 'entity:node',
        'property_path' => 'field_last_reviewed',
        'type' => 'string',
      ],
      'nid' => [
        'label' => 'ID',
        'datasource_id' => 'entity:node',
        'property_path' => 'nid',
        'type' => 'integer',
      ],
    ],
    // Only published pages reach the assistant.
    'processor_settings' => [
      'entity_status' => [],
    ],
    'options' => [
      // Re-index (re-embed) a policy as soon as it is saved.
      'index_directly' => TRUE,
      'cron_limit' => 50,
    ],
  ])->save();
  echo "Created index hr_policies\n";
}

// How AI Search uses each field: the body is chunked and embedded, the title
// and "applies to" are prepended to every chunk, the rest is stored as
// metadata for citations.
\Drupal::configFactory()->getEditable('ai_search.index.hr_policies')->setData([
  'index_id' => 'hr_policies',
  'control_field_max_length' => FALSE,
  'exclude_chunk_from_metadata' => FALSE,
  'exclude_title' => FALSE,
  'indexing_options' => [
    'title' => ['indexing_option' => 'contextual_content'],
    'body' => ['indexing_option' => 'main_content'],
    'field_applies_to' => ['indexing_option' => 'contextual_content'],
    'url' => ['indexing_option' => 'contextual_content'],
    'field_policy_owner' => ['indexing_option' => 'attributes'],
    'field_last_reviewed' => ['indexing_option' => 'attributes'],
    'nid' => ['indexing_option' => 'attributes'],
  ],
  'results_cache_mode' => 'per_role',
])->save();

$index = Index::load('hr_policies');

// The page URL (e.g. /policies/leave-policy) on every chunk, for citations.
if (!$index->getField('url')) {
  $index->addProcessor(\Drupal::service('search_api.plugin_helper')->createProcessorPlugin($index, 'add_url'));
  $url_field = \Drupal::service('search_api.fields_helper')
    ->createField($index, 'url', [
      'label' => 'Source URL',
      'property_path' => 'search_api_url',
      'type' => 'string',
      'configuration' => ['absolute' => FALSE],
    ]);
  $index->addField($url_field);
  echo "Added url field\n";
}

// English pages only: nomic-embed-text is an English model, and the assistant
// translates Bengali questions to English before searching. Bengali
// translations of policies are for reading, not for retrieval.
$datasource = $index->getDatasource('entity:node');
$datasource_config = $datasource->getConfiguration();
if (($datasource_config['languages'] ?? []) !== ['default' => FALSE, 'selected' => ['en']]) {
  $datasource_config['languages'] = ['default' => FALSE, 'selected' => ['en']];
  $datasource->setConfiguration($datasource_config);
  echo "Index limited to English pages\n";
}

// Use the AI Search tracker. With the default "Basic" tracker, editing a page
// does not reset its chunk progress (search_api_item.processed_chunks), so the
// next indexing run deletes the old chunks and writes none: the page silently
// disappears from the vector database.
if ($index->getTrackerId() !== 'ai_search_tracker') {
  $tracker = \Drupal::service('search_api.plugin_helper')
    ->createTrackerPlugin($index, 'ai_search_tracker', ['indexing_order' => 'fifo']);
  $index->setTracker($tracker);
  echo "Switched index to the AI Search tracker\n";
}

// The pgvector table is created when the server is saved in the admin form,
// but not when the site is installed from config/sync: create it if missing.
$backend_config = Server::load('hr_vectors')->getBackendConfig();
$vdb = \Drupal::service('ai.vdb_provider')->createInstance('postgres');
$database = $backend_config['database_settings']['database_name'];
$collection = $backend_config['database_settings']['collection'];
if (!in_array($collection, $vdb->getCollections($database), TRUE)) {
  $vdb->createCollection($collection, (int) $backend_config['embeddings_engine_configuration']['dimensions'], database: $database);
  echo "Created pgvector table $collection\n";
}

// Re-saving the index makes the pgvector provider add a column for each
// "attributes" field. The table was created with the server, before these
// options existed, and inserts fail without the columns.
$index->save();

echo "AI Search index is configured\n";
