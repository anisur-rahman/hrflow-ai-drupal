<?php

/**
 * @file
 * Enables AI Content Suggestions on HR Policy edit forms. Safe to rerun.
 *
 * Sidebar tools: summarise, suggest keywords (taxonomy tags), suggest title
 * and alter tone, on the local Ollama llama3.2 model, with each plugin's
 * default prompt.
 *
 * Usage: ddev drush php:script scripts/configure-ai-content-suggestions.php
 */

$model = 'ollama__llama3_2_latest';
$enabled = ['summarise', 'taxonomy_suggest', 'title_suggest', 'tone'];

$manager = \Drupal::service('plugin.manager.ai_content_suggestions');
$plugins = [];
foreach (array_keys($manager->getDefinitions()) as $id) {
  $plugins[$id] = $manager->createInstance($id)->defaultConfiguration();
  if (in_array($id, $enabled, TRUE)) {
    $plugins[$id]['enabled'] = TRUE;
    $plugins[$id]['model'] = $model;
  }
}
// The default tags prompt gave generic words ("Employee, Company, Policy");
// ask for the specific HR topics instead.
$prompt_storage = \Drupal::entityTypeManager()->getStorage('ai_prompt');
if (!$prompt_storage->load('suggest_tags__hr_keywords')) {
  $prompt_storage->create([
    'id' => 'suggest_tags__hr_keywords',
    'label' => 'HR policy keywords',
    'type' => 'suggest_tags',
    'prompt' => 'Suggest up to five specific keywords for the topics covered by the following HR policy text, for example "annual leave", "sick leave" or "expense approval". Do not use generic words such as employee, company, policy, handbook or guidelines. Use the same language as the input text. Reply with a comma delimited list only.',
  ])->save();
  echo "Created prompt suggest_tags__hr_keywords\n";
}
$plugins['taxonomy_suggest']['prompt_open'] = 'suggest_tags__hr_keywords';

// Offer the same tones as the editor's Tone tool.
$plugins['tone']['taxonomy_enabled'] = TRUE;
$plugins['tone']['taxonomy'] = 'tones';

$config = \Drupal::configFactory()->getEditable('ai_content_suggestions.settings');
$config->set('plugins', $plugins);
// Only HR Policy pages get the suggestions sidebar.
$config->set('entity_types', ['node' => ['mode' => 'enable', 'bundles' => ['hr_policy' => 'hr_policy']]]);
$config->save();

echo 'Enabled: ' . implode(', ', $enabled) . " on node:hr_policy\n";
