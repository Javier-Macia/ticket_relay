<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\ticket_relay_receiver\Access\SourceKeyAccessCheck;
use Drupal\ticket_relay_receiver\Entity\Source;
use Drupal\ticket_relay_receiver\Entity\Ticket;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Identified website and access to its tickets.
 */
abstract class ApiControllerBase extends ControllerBase {

  /**
   * Source website identified by the route access check.
   */
  protected function source(Request $request): Source {
    $source = $request->attributes->get(SourceKeyAccessCheck::SOURCE_ATTRIBUTE);
    assert($source instanceof Source);
    return $source;
  }

  /**
   * Loads a ticket of the website or throws a 404.
   */
  protected function loadOwnTicket(Source $source, string $ticket_id): Ticket {
    $ticket = $this->entityTypeManager()->getStorage('ticket_relay_ticket')->load($ticket_id);
    // Another website's ticket answers like a missing one.
    if (!$ticket instanceof Ticket || (string) $ticket->get('source')->target_id !== (string) $source->id()) {
      throw new HttpException(404, 'Ticket not found.');
    }
    return $ticket;
  }

}
