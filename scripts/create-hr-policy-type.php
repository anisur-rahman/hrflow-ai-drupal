<?php

/**
 * @file
 * Creates the "HR Policy" content type and its fields. Safe to run again.
 *
 * Usage: ddev drush php:script scripts/create-hr-policy-type.php
 * Afterwards export with: ddev drush cex -y.
 */

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\NodeType;

$bundle = 'hr_policy';

if (!NodeType::load($bundle)) {
  NodeType::create([
    'type' => $bundle,
    'name' => 'HR Policy',
    'description' => 'An HR policy or guide. The HR assistant answers questions only from these pages.',
    'new_revision' => TRUE,
    'preview_mode' => DRUPAL_OPTIONAL,
    'display_submitted' => FALSE,
  ])->save();
  echo "Created content type hr_policy\n";
}

// Body field. node_add_body_field() is deprecated, and Drupal 11.4's standard
// profile ships no node types, so the shared body storage may not exist yet.
if (!FieldStorageConfig::loadByName('node', 'body')) {
  FieldStorageConfig::create([
    'field_name' => 'body',
    'entity_type' => 'node',
    'type' => 'text_with_summary',
  ])->save();
}
if (!FieldConfig::loadByName('node', $bundle, 'body')) {
  FieldConfig::create([
    'field_name' => 'body',
    'entity_type' => 'node',
    'bundle' => $bundle,
    'label' => 'Body',
    'settings' => ['display_summary' => FALSE],
  ])->save();
  echo "Added field body\n";
}

// Plain text fields taken from each document's header line.
$fields = [
  'field_policy_owner' => ['Owner', 'The team responsible for this policy.'],
  'field_applies_to' => ['Applies to', 'Who this policy applies to.'],
  'field_last_reviewed' => ['Last reviewed', 'When the policy was last reviewed, e.g. "January 2026".'],
  'field_source_file' => [
    'Source file',
    'File in hr-docs/ this page was imported from. Used to update instead of duplicating on re-import.',
  ],
];

$form = \Drupal::service('entity_display.repository')->getFormDisplay('node', $bundle);
$view = \Drupal::service('entity_display.repository')->getViewDisplay('node', $bundle);
$weight = 10;

foreach ($fields as $name => [$label, $help]) {
  if (!FieldStorageConfig::loadByName('node', $name)) {
    FieldStorageConfig::create([
      'field_name' => $name,
      'entity_type' => 'node',
      'type' => 'string',
      'settings' => ['max_length' => 255],
    ])->save();
  }
  if (!FieldConfig::loadByName('node', $bundle, $name)) {
    FieldConfig::create([
      'field_name' => $name,
      'entity_type' => 'node',
      'bundle' => $bundle,
      'label' => $label,
      'description' => $help,
    ])->save();
    echo "Added field $name\n";
  }
  $form->setComponent($name, ['type' => 'string_textfield', 'weight' => $weight]);
  // The source file is internal; show the other fields above the body.
  if ($name === 'field_source_file') {
    $view->removeComponent($name);
  }
  else {
    $view->setComponent($name, ['type' => 'string', 'label' => 'inline', 'weight' => $weight - 20]);
  }
  $weight++;
}

$form->setComponent('body', ['type' => 'text_textarea_with_summary', 'weight' => 5])->save();
$view->setComponent('body', ['type' => 'text_default', 'label' => 'hidden', 'weight' => 0])->save();
echo "HR Policy content type is ready\n";
