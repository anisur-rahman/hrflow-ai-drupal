<?php

declare(strict_types=1);

namespace Drupal\hrflow_assistant;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\ai\AiProviderPluginManager;
use Drupal\ai\Plugin\ProviderProxy;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;

/**
 * Answers HR questions from the HR policy chunks in AI Search (RAG).
 *
 * The pipeline is fixed in code rather than left to the model, because the
 * small local models do not reliably decide when to search or how to cite:
 *   1. Build a search query (translated to English for non-Latin scripts,
 *      since the embedding model is English-only).
 *   2. Retrieve the top sections; if none reaches min_score, the question is
 *      not covered and no model call is made.
 *   3. Ask the model to answer only from the numbered excerpts, citing [n],
 *      or to reply NOT_COVERED.
 *   4. Build the source links from the excerpts the answer cites.
 */
class HrAssistant {

  /**
   * Marker the model must reply with when the excerpts do not answer.
   */
  public const NOT_COVERED = 'NOT_COVERED';

  public const SYSTEM_PROMPT = <<<'TXT'
You are the HR assistant for HRFlow Demo Ltd, a fictional company.
Answer the question using ONLY the numbered HR policy excerpts in the user's message.
Rules:
- If the excerpts do not contain the answer, reply with exactly NOT_COVERED and nothing else.
- Do not add any facts, numbers, examples or advice that are not written in the excerpts.
- Answer in 1 to 4 full sentences. Copy numbers, amounts and dates exactly as written.
- End each sentence with the number of the excerpt it comes from in square brackets.
Example: "Employees may work remotely for up to 3 days per week [2]."
- Reply in %s.
TXT;

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected AiProviderPluginManager $aiProvider,
  ) {}

  /**
   * Returns the model IDs a user may choose, default first.
   */
  public function allowedModels(): array {
    $config = $this->config();
    return array_values(array_unique(array_merge([$config->get('default_model')], $config->get('allowed_models') ?? [])));
  }

  /**
   * Retrieves the excerpts for a question and decides whether it is covered.
   *
   * @param string $question
   *   The user's question.
   * @param array $history
   *   Previous messages, each ['role' => 'user'|'assistant', 'text' => ...].
   * @param string|null $model
   *   A model ID; anything not in the allowed list falls back to the default.
   *
   * @return array
   *   Keys: model, language, search_query, excerpts, covered.
   */
  public function prepare(string $question, array $history = [], ?string $model = NULL): array {
    $model = in_array($model, $this->allowedModels(), TRUE) ? $model : $this->config()->get('default_model');
    $bengali = (bool) preg_match('/\p{Bengali}/u', $question);

    // The search query is always translated with the default model: the
    // smaller model sometimes replied with a question instead of a translation.
    $search_query = $bengali ? $this->translateToEnglish($question, $this->config()->get('default_model')) : $question;
    // Short follow-ups ("and until when?") need the previous question to find
    // the right section.
    $previous = $this->lastUserMessage($history);
    if ($previous !== '' && str_word_count($search_query) <= 8) {
      $search_query = $previous . ' ' . $search_query;
    }

    $excerpts = $this->retrieve($search_query);
    $min_score = (float) $this->config()->get('min_score');
    $covered = $excerpts && $excerpts[0]['score'] >= $min_score;

    return [
      'model' => $model,
      'language' => $bengali ? 'Bengali' : 'the same language as the question',
      'search_query' => $search_query,
      'excerpts' => $covered ? $excerpts : [],
      'covered' => $covered,
    ];
  }

  /**
   * Streams the model's raw answer for a prepared question.
   *
   * @return \Generator<string>
   *   Text chunks as they arrive.
   */
  public function stream(array $prepared, string $question, array $history = []): \Generator {
    $provider = $this->chatProvider();
    $provider->streamedOutput(TRUE);
    $output = $provider->chat($this->buildInput($prepared, $question, $history), $prepared['model'], ['hrflow_assistant'])->getNormalized();
    foreach ($output as $chunk) {
      $text = $chunk->getText();
      if ($text !== '') {
        yield $text;
      }
    }
  }

  /**
   * Turns the raw model answer into the text and sources to show.
   *
   * @return array
   *   Keys: covered (bool), answer (string), sources (list of n, title,
   *   section, url).
   */
  public function finalize(array $prepared, string $raw): array {
    $raw = trim($raw);
    // Small models sometimes write the marker as "Not covered." on its own.
    $marker_only = strtolower(preg_replace('/[^a-z]/i', '', $raw)) === 'notcovered';
    if (!$prepared['covered'] || $raw === '' || $marker_only || str_contains($raw, self::NOT_COVERED)) {
      return ['covered' => FALSE, 'answer' => $this->notCoveredMessage($prepared), 'sources' => []];
    }

    // A reply that is only citations (e.g. "[1]") answers nothing: quote the
    // best-matching section instead of showing an empty answer.
    if (!preg_match('/[\p{L}\p{N}]/u', preg_replace('/\[\d+\]/', '', $raw))) {
      $best = $prepared['excerpts'][0];
      $raw = trim(preg_replace('/^Applies to: .*$/m', '', $best['text'])) . " [1]";
    }

    preg_match_all('/\[(\d+)\]/', $raw, $m);
    $cited = array_unique(array_map('intval', $m[1]));
    $sources = [];
    foreach ($prepared['excerpts'] as $excerpt) {
      if (in_array($excerpt['n'], $cited, TRUE)) {
        $sources[] = array_intersect_key($excerpt, array_flip(['n', 'title', 'section', 'url']));
      }
    }
    // The model answered but cited nothing: show the best match rather than
    // an answer without any source.
    if (!$sources && $prepared['excerpts']) {
      $sources[] = array_intersect_key($prepared['excerpts'][0], array_flip(['n', 'title', 'section', 'url']));
    }
    return ['covered' => TRUE, 'answer' => $raw, 'sources' => $sources];
  }

  /**
   * Answers a question without streaming (CLI, tests).
   */
  public function answer(string $question, array $history = [], ?string $model = NULL): array {
    $prepared = $this->prepare($question, $history, $model);
    $raw = '';
    if ($prepared['covered']) {
      foreach ($this->stream($prepared, $question, $history) as $chunk) {
        $raw .= $chunk;
      }
    }
    return $this->finalize($prepared, $raw) + ['prepared' => $prepared, 'raw' => $raw];
  }

  /**
   * The reply when the HR documents do not answer the question.
   */
  public function notCoveredMessage(array $prepared): string {
    return $prepared['language'] === 'Bengali'
      ? 'এই প্রশ্নের উত্তর HR নথিতে নেই। অনুগ্রহ করে People Team-এর সাথে যোগাযোগ করুন।'
      : 'The HR documents do not cover this question. Please contact the People Team.';
  }

  /**
   * Searches the index and returns numbered excerpts, best first.
   */
  protected function retrieve(string $query_string): array {
    /** @var \Drupal\search_api\IndexInterface $index */
    $index = $this->entityTypeManager->getStorage('search_api_index')->load($this->config()->get('index'));
    $query = $index->query(['limit' => (int) $this->config()->get('top_k')]);
    // One result per section chunk, not one per policy page.
    $query->setOption('search_api_ai_get_chunks_result', TRUE);
    $query->keys($query_string);

    $excerpts = [];
    foreach ($query->execute()->getResultItems() as $item) {
      $content = (string) $item->getExtraData('content');
      preg_match('/^Source URL: (.*)$/m', $content, $url);
      preg_match('/^Title: (.*)$/m', $content, $title);
      $url = trim($url[1] ?? '');
      $excerpts[] = [
        'n' => count($excerpts) + 1,
        'score' => (float) $item->getScore(),
        'title' => trim($title[1] ?? ''),
        'section' => trim(strtok($content, "\n")),
        // Only site-relative links are ever shown.
        'url' => str_starts_with($url, '/') ? $url : '',
        // The URL and title are in the excerpt header, not the body.
        'text' => trim(preg_replace('/^(Source URL|Title): .*$/m', '', $content)),
      ];
    }
    return $excerpts;
  }

  /**
   * Builds the chat input: system prompt, excerpts, earlier turns, question.
   */
  protected function buildInput(array $prepared, string $question, array $history): ChatInput {
    // Earlier turns go into the one user message as labelled context, not as
    // separate chat turns: with separate turns, small models answered
    // NOT_COVERED to a new, unrelated question even though the right excerpt
    // was retrieved. Old citations are removed because their numbers refer to
    // excerpts the model no longer sees.
    $conversation = '';
    $limit = (int) $this->config()->get('history_messages');
    foreach (array_slice($history, -$limit) as $message) {
      $role = ($message['role'] ?? '') === 'assistant' ? 'Assistant' : 'Employee';
      $text = trim(preg_replace('/\s*\[\d+\]/', '', (string) ($message['text'] ?? '')));
      if ($text !== '') {
        $conversation .= "$role: $text\n";
      }
    }

    $context = '';
    foreach ($prepared['excerpts'] as $excerpt) {
      $context .= sprintf("[%d] %s - %s\n%s\n\n", $excerpt['n'], $excerpt['title'], $excerpt['section'], $excerpt['text']);
    }
    $prompt = "HR policy excerpts:\n\n" . $context;
    if ($conversation !== '') {
      $prompt .= "Earlier conversation (only to understand the question; answer from the excerpts):\n" . $conversation . "\n";
    }
    $prompt .= 'Question: ' . $question;

    $input = new ChatInput([new ChatMessage('user', $prompt)]);
    $input->setSystemPrompt(sprintf(self::SYSTEM_PROMPT, $prepared['language']));
    return $input;
  }

  /**
   * Translates a question to English for the English-only embedding model.
   */
  protected function translateToEnglish(string $question, string $model): string {
    $input = new ChatInput([new ChatMessage('user', $question)]);
    $input->setSystemPrompt('Translate the user message to English. Reply with the English translation only, no explanation.');
    $provider = $this->chatProvider();
    $text = trim($provider->chat($input, $model, ['hrflow_assistant', 'translate_query'])->getNormalized()->getText());
    return $text !== '' ? $text : $question;
  }

  /**
   * The chat provider (Ollama) with a low temperature for factual answers.
   */
  protected function chatProvider(): ProviderProxy {
    $default = $this->aiProvider->getDefaultProviderForOperationType('chat');
    $provider = $this->aiProvider->createInstance($default['provider_id']);
    $provider->setConfiguration(['temperature' => (float) $this->config()->get('temperature')]);
    return $provider;
  }

  /**
   * The text of the most recent user message in the history.
   */
  protected function lastUserMessage(array $history): string {
    foreach (array_reverse($history) as $message) {
      if (($message['role'] ?? '') === 'user' && trim((string) ($message['text'] ?? '')) !== '') {
        return trim((string) $message['text']);
      }
    }
    return '';
  }

  /**
   * The module settings.
   */
  protected function config() {
    return $this->configFactory->get('hrflow_assistant.settings');
  }

}
