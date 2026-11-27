<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\views\ViewExecutable;

/**
 * Views hooks.
 */
final class ViewsHooks {

  /**
   * Implements hook_views_pre_render().
   */
  #[Hook('views_pre_render')]
  public function viewsPreRender(ViewExecutable $view): void {
    if ($view->id() === 'ticket_relay_tickets') {
      $view->element['#attached']['library'][] = 'ticket_relay/common';
    }
  }

}
