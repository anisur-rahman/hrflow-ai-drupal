<?php

/**
 * @file
 * Imports the Markdown files in hr-docs/ as "HR Policy" nodes.
 *
 * Re-running updates existing nodes (matched by field_source_file) and saves a
 * new revision only when something changed.
 *
 * Usage: ddev drush php:script scripts/import-hr-docs.php
 */

use Drupal\node\Entity\Node;
use League\CommonMark\CommonMarkConverter;

$dir = DRUPAL_ROOT . '/../hr-docs';
$converter = new CommonMarkConverter(['html_input' => 'escape', 'allow_unsafe_links' => FALSE]);
$storage = \Drupal::entityTypeManager()->getStorage('node');
$counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0];

foreach (glob("$dir/[!.]*.md") as $file) {
  $source = basename($file);
  $markdown = file_get_contents($file);

  // The first line is "# Title".
  preg_match('/^#\s+(.+)$/m', $markdown, $m);
  $title = trim($m[1] ?? pathinfo($source, PATHINFO_FILENAME));
  $markdown = preg_replace('/^#\s+.+\R/', '', $markdown, 1);

  // The header line: "Owner: X · Applies to: Y · Last reviewed: Z".
  $meta = ['Owner' => '', 'Applies to' => '', 'Last reviewed' => ''];
  if (preg_match('/^Owner:.*$/m', $markdown, $line)) {
    foreach (explode('·', $line[0]) as $part) {
      [$key, $value] = array_map('trim', explode(':', $part, 2)) + [1 => ''];
      if (array_key_exists($key, $meta)) {
        $meta[$key] = $value;
      }
    }
    $markdown = str_replace($line[0], '', $markdown);
  }

  $values = [
    'title' => $title,
    'body' => ['value' => trim((string) $converter->convert(trim($markdown))), 'format' => 'basic_html'],
    'field_policy_owner' => $meta['Owner'],
    'field_applies_to' => $meta['Applies to'],
    'field_last_reviewed' => $meta['Last reviewed'],
  ];

  $existing = $storage->loadByProperties(['type' => 'hr_policy', 'field_source_file' => $source]);
  $node = $existing ? reset($existing) : NULL;

  if (!$node) {
    $node = Node::create($values + [
      'type' => 'hr_policy',
      'field_source_file' => $source,
      'status' => 1,
      'uid' => 1,
      'path' => ['alias' => '/policies/' . pathinfo($source, PATHINFO_FILENAME)],
    ]);
    $node->setRevisionLogMessage("Imported from hr-docs/$source");
    $node->save();
    $counts['created']++;
    echo "Created: $title (node {$node->id()})\n";
    continue;
  }

  $changed = FALSE;
  foreach ($values as $field => $value) {
    $current = $field === 'body'
      ? ['value' => $node->body->value, 'format' => $node->body->format]
      : $node->get($field)->value;
    if ($current !== $value) {
      $node->set($field, $value);
      $changed = TRUE;
    }
  }
  if ($changed) {
    $node->setNewRevision(TRUE);
    $node->setRevisionLogMessage("Re-imported from hr-docs/$source");
    $node->save();
    $counts['updated']++;
    echo "Updated: $title (node {$node->id()})\n";
  }
  else {
    $counts['unchanged']++;
  }
}

vprintf("Done: %d created, %d updated, %d unchanged\n", $counts);
