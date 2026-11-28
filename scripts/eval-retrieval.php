<?php

/**
 * @file
 * Retrieval evaluation for the hr_policies AI Search index.
 *
 * For each question with a known answer, checks that the right policy is the
 * top result (hit@1) or in the top 3 (hit@3), and that the top chunk is the
 * right section. Off-topic questions show the best score the index gives
 * when the documents do not cover the question, to help choose a cut-off.
 *
 * Usage: ddev drush php:script scripts/eval-retrieval.php
 * Exit code 1 if hit@3 is below 100%.
 */

use Drupal\user\Entity\User;
use Drupal\search_api\Entity\Index;

// Search results respect node access, and Drush runs as an anonymous user who
// cannot read policies on this site. Run as the demo employee (or admin).
\Drupal::service('account_switcher')->switchTo(user_load_by_name('employee') ?: User::load(1));

// Question => [source file, heading of the section holding the answer].
$cases = [
  'How many days of annual leave do full-time employees get?' => ['leave-policy.md', 'Annual leave'],
  'How many unused leave days can I carry over, and until when?' => ['leave-policy.md', 'Carrying over annual leave'],
  'Do I need a doctor\'s note when I am sick?' => ['leave-policy.md', 'Sick leave'],
  'How many days a week can I work from home?' => ['remote-work-policy.md', 'Hybrid working pattern'],
  'Can I work from another country for a few weeks?' => ['remote-work-policy.md', 'Working from abroad'],
  'Is there an allowance for a desk and chair at home?' => ['remote-work-policy.md', 'Home office setup'],
  'What is the yearly budget for training courses?' => ['benefits-guide.md', 'Learning and development budget'],
  'How much does the company contribute to my pension?' => ['benefits-guide.md', 'Pension'],
  'Who needs to approve an expense over the limit?' => ['expense-policy.md', 'Approval limits'],
  'What is the mileage rate for using my own car?' => ['expense-policy.md', 'Mileage'],
  'How long is the probation period?' => ['onboarding-guide.md', 'Probation period'],
  'What happens on my first day?' => ['onboarding-guide.md', 'Your first day'],
  'What does each performance rating mean?' => ['performance-review.md', 'Rating scale'],
  'When are salaries reviewed?' => ['performance-review.md', 'Salary review'],
  'Can I appeal my performance rating?' => ['performance-review.md', 'Appeals'],
];
$off_topic = [
  'What is the capital of France?',
  'How do I bake sourdough bread?',
  'What is the company car policy for executives?',
];

$index = Index::load('hr_policies');
$nodes = \Drupal::entityTypeManager()->getStorage('node')->loadByProperties(['type' => 'hr_policy']);
$nid_by_file = [];
foreach ($nodes as $node) {
  $nid_by_file[$node->get('field_source_file')->value] = $node->id();
}

$search = function (string $question) use ($index): array {
  $query = $index->query(['limit' => 3]);
  $query->keys($question);
  $rows = [];
  foreach ($query->execute()->getResultItems() as $item) {
    $meta = $item->getAllExtraData();
    preg_match('#entity:node/(\d+)#', $item->getId(), $m);
    $rows[] = [
      'nid' => $m[1] ?? NULL,
      'score' => (float) $item->getScore(),
      'section' => trim(strtok($meta['content'] ?? '', "\n")),
    ];
  }
  return $rows;
};

$hit1 = $hit3 = $section1 = 0;
$top_scores = [];
printf("%-62s %-6s %-6s %-7s %s\n", 'Question', 'hit@1', 'hit@3', 'section', 'score');
foreach ($cases as $question => [$file, $heading]) {
  $rows = $search($question);
  $expected = $nid_by_file[$file] ?? NULL;
  $rank = array_search($expected, array_column($rows, 'nid'));
  $h1 = $rank === 0;
  $h3 = $rank !== FALSE;
  $sec = $h1 && strcasecmp($rows[0]['section'], $heading) === 0;
  $hit1 += $h1;
  $hit3 += $h3;
  $section1 += $sec;
  $top_scores[] = $rows[0]['score'] ?? 0;
  printf("%-62s %-6s %-6s %-7s %.3f%s\n", mb_strimwidth($question, 0, 61, '…'), $h1 ? 'yes' : 'NO', $h3 ? 'yes' : 'NO',
    $sec ? 'yes' : 'NO', $rows[0]['score'] ?? 0, $sec ? '' : '  (got: ' . ($rows[0]['section'] ?? '-') . ')');
}

$n = count($cases);
printf("\nhit@1 %d/%d (%.0f%%)  hit@3 %d/%d (%.0f%%)  right section at #1 %d/%d (%.0f%%)\n",
  $hit1, $n, 100 * $hit1 / $n, $hit3, $n, 100 * $hit3 / $n, $section1, $n, 100 * $section1 / $n);
printf("Top score on answerable questions: min %.3f, avg %.3f\n", min($top_scores), array_sum($top_scores) / $n);

echo "\nOff-topic questions (should score low):\n";
foreach ($off_topic as $question) {
  $rows = $search($question);
  printf("  %-60s %.3f  (%s)\n", $question, $rows[0]['score'] ?? 0, $rows[0]['section'] ?? '-');
}

if ($hit3 < $n) {
  exit(1);
}
