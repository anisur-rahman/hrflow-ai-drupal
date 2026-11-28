<?php

/**
 * @file
 * Fills empty Keywords on HR policies with AI suggestions (local llama3.2).
 *
 * Uses the same prompt as the "Suggest taxonomy terms" button on the edit
 * form (ai_prompt suggest_tags__hr_keywords). Each change is a new revision
 * marked as AI-suggested, so HR editors can review or revert it. Policies
 * that already have keywords are left alone.
 *
 * Usage: ddev drush php:script scripts/suggest-keywords.php
 */

use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\taxonomy\Entity\Term;

$prompt = \Drupal::entityTypeManager()->getStorage('ai_prompt')->load('suggest_tags__hr_keywords')->get('prompt');
$provider = \Drupal::service('ai.provider')->createInstance('ollama');
$provider->setConfiguration(['temperature' => 0.1]);
$terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term');

$nodes = \Drupal::entityTypeManager()->getStorage('node')->loadByProperties(['type' => 'hr_policy']);
foreach ($nodes as $node) {
  if (!$node->get('field_keywords')->isEmpty()) {
    continue;
  }
  $text = $node->getTitle() . "\n\n" . trim(strip_tags($node->body->value));
  $reply = $provider->chat(new ChatInput([new ChatMessage('user', $prompt . "\n\n" . $text)]), 'llama3_2_latest', ['hrflow_keywords'])
    ->getNormalized()->getText();

  // "annual-leave, Sick leave." -> ["Annual leave", "Sick leave"].
  $keywords = [];
  foreach (preg_split('/[,\n]/', $reply) as $word) {
    $word = trim(str_replace('-', ' ', $word), " \t.*\"'");
    if ($word !== '' && mb_strlen($word) <= 40 && str_word_count($word) <= 4) {
      $keywords[mb_strtolower($word)] = mb_strtoupper(mb_substr($word, 0, 1)) . mb_substr($word, 1);
    }
  }
  $keywords = array_slice($keywords, 0, 5);

  $ids = [];
  foreach ($keywords as $name) {
    $existing = $terms->loadByProperties(['vid' => 'keywords', 'name' => $name]);
    $term = $existing ? reset($existing) : Term::create(['vid' => 'keywords', 'name' => $name]);
    $term->save();
    $ids[] = ['target_id' => $term->id()];
  }
  $node->set('field_keywords', $ids);
  $node->setNewRevision(TRUE);
  $node->setRevisionLogMessage('Keywords suggested by AI (llama3.2): ' . implode(', ', $keywords));
  $node->save();
  printf("%s: %s\n", $node->getTitle(), implode(', ', $keywords));
}
