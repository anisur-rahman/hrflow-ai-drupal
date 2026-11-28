<?php

declare(strict_types=1);

namespace Drupal\Tests\hrflow_assistant\Unit;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\ai\AiProviderPluginManager;
use Drupal\hrflow_assistant\HrAssistant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests how model replies become answers and sources (no model needed).
 */
#[CoversClass(HrAssistant::class)]
#[Group('hrflow_assistant')]
class HrAssistantTest extends UnitTestCase {

  /**
   * The assistant under test.
   */
  protected HrAssistant $assistant;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $config = $this->getConfigFactoryStub([
      'hrflow_assistant.settings' => [
        'default_model' => 'llama3_2_latest',
        'allowed_models' => ['qwen2_5_1_5b', 'llama3_2_latest'],
      ],
    ]);
    // The provider manager is final, so it cannot be mocked; the methods
    // tested here never call it.
    $ai_provider = (new \ReflectionClass(AiProviderPluginManager::class))->newInstanceWithoutConstructor();
    $this->assistant = new HrAssistant(
      $config,
      $this->createMock(EntityTypeManagerInterface::class),
      $ai_provider,
    );
  }

  /**
   * A prepared question with two retrieved excerpts.
   */
  protected function prepared(array $overrides = []): array {
    return $overrides + [
      'model' => 'llama3_2_latest',
      'language' => 'the same language as the question',
      'search_query' => 'carry over leave',
      'covered' => TRUE,
      'excerpts' => [
        [
          'n' => 1,
          'score' => 0.8,
          'title' => 'Leave Policy',
          'section' => 'Carrying over annual leave',
          'url' => '/policies/leave-policy',
          'text' => "Carrying over annual leave\n\nYou may carry over up to 5 unused days.\n\nApplies to: all permanent employees",
        ],
        [
          'n' => 2,
          'score' => 0.6,
          'title' => 'Employee Benefits Guide',
          'section' => 'Health insurance',
          'url' => '/policies/benefits-guide',
          'text' => "Health insurance\n\nDental treatment is not covered by the basic plan.",
        ],
      ],
    ];
  }

  /**
   * The default model is offered first, without duplicates.
   */
  public function testAllowedModelsPutsDefaultFirst(): void {
    $this->assertSame(['llama3_2_latest', 'qwen2_5_1_5b'], $this->assistant->allowedModels());
  }

  /**
   * Only the excerpts the answer cites are listed as sources.
   */
  public function testCitedExcerptsBecomeSources(): void {
    $result = $this->assistant->finalize($this->prepared(), 'Dental treatment is not covered by the basic plan [2].');
    $this->assertTrue($result['covered']);
    $this->assertSame(['/policies/benefits-guide'], array_column($result['sources'], 'url'));
    $this->assertSame('Health insurance', $result['sources'][0]['section']);
  }

  /**
   * An answer without citations still shows the best-matching source.
   */
  public function testUncitedAnswerFallsBackToBestExcerpt(): void {
    $result = $this->assistant->finalize($this->prepared(), 'You may carry over up to 5 unused days.');
    $this->assertTrue($result['covered']);
    $this->assertSame([1], array_column($result['sources'], 'n'));
  }

  /**
   * The NOT_COVERED marker becomes the friendly refusal, without sources.
   */
  public function testNotCoveredMarkerIsRefused(): void {
    $result = $this->assistant->finalize($this->prepared(), 'NOT_COVERED');
    $this->assertFalse($result['covered']);
    $this->assertSame([], $result['sources']);
    $this->assertStringContainsString('do not cover', $result['answer']);
  }

  /**
   * Small models sometimes write the marker as plain words.
   */
  public function testMarkerWrittenAsWordsIsRefused(): void {
    $this->assertFalse($this->assistant->finalize($this->prepared(), 'Not covered.')['covered']);
  }

  /**
   * A real answer containing "not covered" (e.g. insurance) is kept.
   */
  public function testNotCoveredWithinAnswerIsKept(): void {
    $result = $this->assistant->finalize($this->prepared(), 'Dental treatment is not covered by the basic plan [2].');
    $this->assertTrue($result['covered']);
    $this->assertStringContainsString('Dental treatment', $result['answer']);
  }

  /**
   * A reply of only "[1]" quotes the best section instead of answering nothing.
   */
  public function testCitationOnlyReplyQuotesBestSection(): void {
    $result = $this->assistant->finalize($this->prepared(), '[1]');
    $this->assertTrue($result['covered']);
    $this->assertStringContainsString('You may carry over up to 5 unused days.', $result['answer']);
    $this->assertStringNotContainsString('Applies to:', $result['answer']);
    $this->assertSame([1], array_column($result['sources'], 'n'));
  }

  /**
   * Below the score threshold the model's text is never shown.
   */
  public function testUncoveredQuestionIsRefusedWhateverTheModelSays(): void {
    $prepared = $this->prepared(['covered' => FALSE, 'excerpts' => []]);
    $result = $this->assistant->finalize($prepared, 'Paris is the capital of France.');
    $this->assertFalse($result['covered']);
    $this->assertSame([], $result['sources']);
  }

  /**
   * An empty reply is treated as not covered.
   */
  public function testEmptyReplyIsRefused(): void {
    $this->assertFalse($this->assistant->finalize($this->prepared(), "  \n")['covered']);
  }

  /**
   * Bengali questions get the refusal in Bengali.
   */
  public function testBengaliQuestionGetsBengaliRefusal(): void {
    $result = $this->assistant->finalize($this->prepared(['language' => 'Bengali']), 'NOT_COVERED');
    $this->assertMatchesRegularExpression('/\p{Bengali}/u', $result['answer']);
  }

}
