<?php

declare(strict_types=1);

namespace Drupal\hrflow_assistant\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\ai\AiProviderPluginManager;
use Drupal\hrflow_assistant\HrAssistant;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The HR assistant page and its streaming answer endpoint.
 */
class HrAssistantController extends ControllerBase {

  /**
   * Longest question accepted, in characters.
   */
  protected const MAX_QUESTION_LENGTH = 1000;

  public function __construct(
    protected HrAssistant $assistant,
    protected AiProviderPluginManager $aiProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('hrflow_assistant.assistant'),
      $container->get('ai.provider'),
    );
  }

  /**
   * The chat page.
   */
  public function page(): array {
    $default = $this->aiProvider->getDefaultProviderForOperationType('chat');
    $names = $this->aiProvider->createInstance($default['provider_id'])->getConfiguredModels('chat');
    $models = [];
    foreach ($this->assistant->allowedModels() as $id) {
      $models[] = ['id' => $id, 'label' => $names[$id] ?? $id];
    }

    return [
      '#theme' => 'hrflow_assistant',
      '#models' => $models,
      '#examples' => [
        $this->t('How many unused leave days can I carry over?'),
        $this->t('How many days a week can I work from home?'),
        $this->t('What is the mileage rate for my own car?'),
        'আমি কত দিনের বার্ষিক ছুটি পাই?',
      ],
      '#attached' => [
        'library' => ['hrflow_assistant/assistant'],
        'drupalSettings' => [
          'hrflowAssistant' => [
            'askUrl' => Url::fromRoute('hrflow_assistant.ask')->toString(),
            'tokenUrl' => Url::fromRoute('system.csrftoken')->toString(),
          ],
        ],
      ],
      '#cache' => ['contexts' => ['user.permissions']],
    ];
  }

  /**
   * Answers one question as a stream of newline-delimited JSON events.
   *
   * Request body: {"question": "...", "history": [{role, text}],
   * "model": "..."}.
   * Events: {"type":"text","text":"..."} while the answer streams, then
   * {"type":"done","covered":bool,"answer":"...","sources":[...]}, or
   * {"type":"error","message":"..."}.
   */
  public function ask(Request $request): JsonResponse|StreamedResponse {
    $data = json_decode($request->getContent(), TRUE);
    $question = trim((string) ($data['question'] ?? ''));
    if ($question === '' || mb_strlen($question) > self::MAX_QUESTION_LENGTH) {
      return new JsonResponse(['type' => 'error', 'message' => 'Please enter a question of up to 1000 characters.'], 400);
    }
    $history = array_values(array_filter(
      is_array($data['history'] ?? NULL) ? $data['history'] : [],
      fn ($m) => is_array($m) && isset($m['role'], $m['text']) && is_string($m['text']) && mb_strlen($m['text']) <= 4000,
    ));
    $model = is_string($data['model'] ?? NULL) ? $data['model'] : NULL;

    $assistant = $this->assistant;
    $logger = $this->getLogger('hrflow_assistant');

    $response = new StreamedResponse(function () use ($assistant, $logger, $question, $history, $model) {
      $send = function (array $event): void {
        echo json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
        if (ob_get_level() > 0) {
          ob_flush();
        }
        flush();
      };

      try {
        $prepared = $assistant->prepare($question, $history, $model);
        $send(['type' => 'meta', 'model' => $prepared['model'], 'covered' => $prepared['covered']]);

        $raw = '';
        if ($prepared['covered']) {
          // Hold back the start of the answer until it is clear it is not the
          // NOT_COVERED marker, so the marker never flashes on screen.
          $held = TRUE;
          foreach ($assistant->stream($prepared, $question, $history) as $chunk) {
            $raw .= $chunk;
            if ($held) {
              $start = ltrim($raw);
              if (strlen($start) < strlen(HrAssistant::NOT_COVERED) && str_starts_with(HrAssistant::NOT_COVERED, $start)) {
                continue;
              }
              $held = FALSE;
              if (str_starts_with($start, HrAssistant::NOT_COVERED)) {
                // Not covered: send nothing more until "done".
                $held = NULL;
                continue;
              }
              $send(['type' => 'text', 'text' => $raw]);
              continue;
            }
            if ($held === FALSE) {
              $send(['type' => 'text', 'text' => $chunk]);
            }
          }
        }

        $send(['type' => 'done'] + $assistant->finalize($prepared, $raw));
      }
      catch (\Throwable $e) {
        $logger->error('HR assistant failed: @message', ['@message' => $e->getMessage()]);
        $send(['type' => 'error', 'message' => 'Sorry, the assistant is not available right now. Is Ollama running?']);
      }
    });
    $response->headers->set('Content-Type', 'application/x-ndjson; charset=utf-8');
    $response->headers->set('Cache-Control', 'no-cache, no-store');
    // Tell nginx (DDEV) not to buffer the stream.
    $response->headers->set('X-Accel-Buffering', 'no');
    return $response;
  }

}
