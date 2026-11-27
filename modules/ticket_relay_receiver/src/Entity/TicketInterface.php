<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\ticket_relay\TicketPriority;
use Drupal\ticket_relay\TicketStatus;
use Drupal\ticket_relay\TicketType;

/**
 * Ticket received from a source website.
 */
interface TicketInterface extends ContentEntityInterface, EntityChangedInterface {

  /**
   * Current status.
   */
  public function getStatus(): TicketStatus;

  /**
   * Changes the status. The history is written on save.
   */
  public function setStatus(TicketStatus $status): static;

  /**
   * Ticket type.
   */
  public function getType(): TicketType;

  /**
   * Priority.
   */
  public function getPriority(): TicketPriority;

  /**
   * Since when the source website awaits a reply, or NULL.
   */
  public function getWaitingSince(): ?int;

  /**
   * Who makes the change about to be saved.
   *
   * @param string $name
   *   Name shown in the history.
   * @param string $origin
   *   Origin: "source" (source website) or "receiver".
   */
  public function setActor(string $name, string $origin): static;

}
