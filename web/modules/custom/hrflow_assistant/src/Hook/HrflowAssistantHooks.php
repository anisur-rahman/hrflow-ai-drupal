<?php

declare(strict_types=1);

namespace Drupal\hrflow_assistant\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for the HRFlow Assistant module.
 */
class HrflowAssistantHooks {

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'hrflow_assistant' => [
        'variables' => ['models' => [], 'examples' => []],
      ],
    ];
  }

}
