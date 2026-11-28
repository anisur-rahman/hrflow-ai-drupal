<?php

/**
 * @file
 * Adds the AI tools button (ai_ckeditor) to the Basic HTML editor.
 *
 * Safe to rerun.
 *
 * Tools: Generate, Modify with a prompt, Fix spelling, Summarize, Tone
 * (rewrite, using the "Tones" vocabulary) and Translate (site languages,
 * English and Bengali), all on the local Ollama llama3.2 model.
 *
 * Usage: ddev drush php:script scripts/configure-ai-editor-tools.php
 */

use Drupal\editor\Entity\Editor;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;

if (!Vocabulary::load('tones')) {
  Vocabulary::create([
    'vid' => 'tones',
    'name' => 'Tones',
    'description' => 'Tones offered by the AI Tone (rewrite) tool in the editor.',
  ])->save();
  echo "Created Tones vocabulary\n";
}
// The terms are content, not config, so a site installed from config/sync has
// the vocabulary but no terms yet.
$term_storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
foreach (['Friendly', 'Formal', 'Plain English', 'Concise'] as $weight => $name) {
  if (!$term_storage->loadByProperties(['vid' => 'tones', 'name' => $name])) {
    Term::create(['vid' => 'tones', 'name' => $name, 'weight' => $weight])->save();
    echo "Added tone $name\n";
  }
}

$model = 'ollama__llama3_2_latest';
$editor = Editor::load('basic_html');
$settings = $editor->getSettings();
// Put the AI button on its own toolbar row. A line break ("-") also stops
// CKEditor from hiding buttons in the "Show more items" menu when the
// toolbar is narrow, where the AI button was easy to miss.
$items = array_values(array_diff($settings['toolbar']['items'], ['aickeditor']));
while (in_array(end($items), ['|', '-'], TRUE)) {
  array_pop($items);
}
$items[] = '-';
$items[] = 'aickeditor';
$settings['toolbar']['items'] = $items;
$settings['plugins']['ai_ckeditor_ai'] = [
  'dialog' => [
    'autoresize' => 'min-width: 600px',
    'height' => '750',
    'width' => '900',
    'dialog_class' => 'ai-ckeditor-modal',
  ],
  'plugins' => [
    'ai_ckeditor_completion' => ['enabled' => TRUE, 'provider' => $model],
    'ai_ckeditor_help' => ['enabled' => FALSE, 'provider' => NULL],
    'ai_ckeditor_modify_prompt' => ['enabled' => TRUE, 'provider' => $model],
    'ai_ckeditor_reformat_html' => ['enabled' => FALSE, 'provider' => NULL],
    'ai_ckeditor_spellfix' => ['enabled' => TRUE, 'provider' => $model],
    'ai_ckeditor_summarize' => ['enabled' => TRUE, 'provider' => $model],
    'ai_ckeditor_tone' => [
      'enabled' => TRUE,
      'provider' => $model,
      'autocreate' => FALSE,
      'tone_vocabulary' => 'tones',
      'use_description' => FALSE,
    ],
    'ai_ckeditor_translate' => [
      'enabled' => TRUE,
      'provider' => $model,
      'language_source' => 'lang',
      'autocreate' => FALSE,
      'translate_vocabulary' => NULL,
      'use_description' => FALSE,
    ],
  ],
];
$editor->setSettings($settings);

// Validate against the config schema before saving, like the admin form does.
$violations = $editor->getTypedData()->validate();
foreach ($violations as $violation) {
  echo ' - ' . $violation->getPropertyPath() . ': ' . strip_tags((string) $violation->getMessage()) . "\n";
}
$editor->save();
printf("Basic HTML editor saved with AI tools (%d validation messages)\n", count($violations));
