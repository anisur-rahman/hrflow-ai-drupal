<?php

/**
 * @file
 * End-to-end check of the HR assistant answers (retrieval + local model).
 *
 * Each case lists facts that must appear in the answer and the policy page
 * that must be cited. "Not covered" cases must be refused.
 *
 * Usage: ddev drush php:script scripts/eval-answers.php [-- model_id]
 * Exit code 1 if any case fails. Answers vary a little between runs.
 */

use Drupal\user\Entity\User;
use Drupal\hrflow_assistant\HrAssistant;

// Search results respect node access, and Drush runs as an anonymous user who
// cannot read policies on this site. Run as the demo employee (or admin).
\Drupal::service('account_switcher')->switchTo(user_load_by_name('employee') ?: User::load(1));

$model = $extra[0] ?? NULL;
$assistant = \Drupal::service('hrflow_assistant.assistant');
assert($assistant instanceof HrAssistant);

// [question, facts that must appear (any case), cited URL, history].
$cases = [
  ['How many unused leave days can I carry over, and until when?', ['5', '31 March'], '/policies/leave-policy'],
  ['How many days of annual leave do full-time employees get?', ['22'], '/policies/leave-policy'],
  ['When do I need a doctor\'s note for sick leave?', ['3'], '/policies/leave-policy'],
  ['How many days a week can I work from home?', ['3'], '/policies/remote-work-policy'],
  ['What is the mileage rate for using my own car?', ['0.55'], '/policies/expense-policy'],
  ['How long can I work from another country?', ['20'], '/policies/remote-work-policy'],
  ['How much is the home office allowance?', ['400'], '/policies/remote-work-policy'],
  ['আমি কত দিনের বার্ষিক ছুটি পাই?', ['22|২২'], '/policies/leave-policy'],
  // Follow-up that only makes sense with the previous turn.
  [
    'And for part-time employees?',
    ['pro rata'],
    '/policies/leave-policy',
    [
      ['role' => 'user', 'text' => 'How many days of annual leave do full-time employees get?'],
      ['role' => 'assistant', 'text' => 'Full-time employees receive 22 days of paid annual leave [1].'],
    ],
  ],
  // A new topic after an earlier answer: the history must not make the model
  // refuse (it did when history was sent as separate chat turns).
  [
    'How many days a week can I work from home?',
    ['3'],
    '/policies/remote-work-policy',
    [
      ['role' => 'user', 'text' => 'How many unused leave days can I carry over, and until when?'],
      ['role' => 'assistant', 'text' => 'You may carry over 5 unused days, to use by 31 March [1].'],
    ],
  ],
  // Not in the documents: must be refused.
  ['What is the capital of France?', NULL, NULL],
  ['What is the company car policy for executives?', NULL, NULL],
  ['Can I bring my dog to the office?', NULL, NULL],
];

$passed = 0;
foreach ($cases as $i => $case) {
  [$question, $facts, $url] = $case;
  $history = $case[3] ?? [];
  $start = microtime(TRUE);
  $result = $assistant->answer($question, $history, $model);
  $seconds = microtime(TRUE) - $start;

  $problems = [];
  if ($facts === NULL) {
    if ($result['covered']) {
      $problems[] = 'should have been refused';
    }
  }
  else {
    if (!$result['covered']) {
      $problems[] = 'refused an answerable question';
    }
    foreach ($facts as $fact) {
      $alternatives = explode('|', $fact);
      $found = array_filter($alternatives, fn ($a) => mb_stripos($result['answer'], $a) !== FALSE);
      if (!$found) {
        $problems[] = "missing \"$fact\"";
      }
    }
    if (!in_array($url, array_column($result['sources'], 'url'), TRUE)) {
      $problems[] = "does not cite $url";
    }
  }

  $ok = !$problems;
  $passed += $ok;
  printf("\n%s %d. %s  (%.1fs, %s)\n", $ok ? 'PASS' : 'FAIL', $i + 1, $question, $seconds, $result['prepared']['model']);
  if ($result['prepared']['search_query'] !== $question) {
    printf("   search query: %s\n", $result['prepared']['search_query']);
  }
  printf("   %s\n", str_replace("\n", "\n   ", trim($result['answer'])));
  foreach ($result['sources'] as $source) {
    printf("   source [%d] %s – %s (%s)\n", $source['n'], $source['title'], $source['section'], $source['url']);
  }
  if ($problems) {
    printf("   PROBLEMS: %s\n", implode('; ', $problems));
  }
}

printf("\n%d/%d passed\n", $passed, count($cases));
if ($passed < count($cases)) {
  exit(1);
}
