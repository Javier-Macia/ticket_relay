<?php

declare(strict_types=1);

namespace Drupal\ticket_relay\Hook;

use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Translation hooks.
 */
final class TranslationHooks {

  public function __construct(private readonly ExtensionPathResolver $extensionPathResolver) {}

  /**
   * Implements hook_locale_translation_projects_alter().
   *
   * Finds the translations wherever the module is installed.
   */
  #[Hook('locale_translation_projects_alter')]
  public function localeTranslationProjectsAlter(array &$projects): void {
    if (isset($projects['ticket_relay'])) {
      $path = $this->extensionPathResolver->getPath('module', 'ticket_relay');
      $projects['ticket_relay']['info']['interface translation server pattern'] = $path . '/translations/%language.po';
    }
  }

}
