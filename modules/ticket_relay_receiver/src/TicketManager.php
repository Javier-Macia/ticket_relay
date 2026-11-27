<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\ticket_relay\TicketStatus;
use Drupal\ticket_relay_receiver\Entity\Activity;
use Drupal\ticket_relay_receiver\Entity\TicketInterface;

/**
 * Ticket operations that must be recorded in the history.
 */
final class TicketManager {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Adds a comment. $origin is "source" or "receiver".
   */
  public function addComment(TicketInterface $ticket, string $body, string $author_name, string $origin, string $author_email = ''): void {
    if ($origin === 'receiver') {
      $ticket->set('waiting_since', NULL);
    }
    elseif ($ticket->get('waiting_since')->isEmpty()) {
      $ticket->set('waiting_since', $this->time->getRequestTime());
    }
    $this->record($ticket, [
      'kind' => 'comment',
      'body' => $body,
      'author_name' => $author_name,
      'author_email' => $author_email ?: NULL,
      'origin' => $origin,
    ]);
    $this->touch($ticket);
  }

  /**
   * Internal note: staff only. The API must not return it.
   */
  public function addNote(TicketInterface $ticket, string $body, string $author_name): void {
    $this->record($ticket, [
      'kind' => 'note',
      'body' => $body,
      'author_name' => $author_name,
      'origin' => 'receiver',
    ]);
  }

  /**
   * Reopens a resolved ticket at the source website's request.
   */
  public function reopen(TicketInterface $ticket, string $author_name): void {
    if ($ticket->getStatus() !== TicketStatus::Resolved) {
      return;
    }
    $status = $ticket->get('assignee')->isEmpty() ? TicketStatus::New : TicketStatus::InProgress;
    $this->changeStatus($ticket, $status, $author_name, 'source');
  }

  /**
   * Changes the status on behalf of whoever asks.
   */
  public function changeStatus(TicketInterface $ticket, TicketStatus $status, string $author_name, string $origin = 'receiver'): void {
    if ($ticket->getStatus() !== $status) {
      $ticket->setActor($author_name, $origin)->setStatus($status)->save();
    }
  }

  /**
   * Marks the ticket as updated.
   */
  public function touch(TicketInterface $ticket): void {
    $ticket->setChangedTime($this->time->getRequestTime())->save();
  }

  /**
   * Number of comments and origin of the last one, by ticket.
   */
  public function commentSummary(array $ticket_ids): array {
    $summary = [];
    if (!$ticket_ids) {
      return $summary;
    }
    $storage = $this->entityTypeManager->getStorage('ticket_relay_activity');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('ticket', $ticket_ids, 'IN')
      ->condition('kind', 'comment')
      ->sort('id')
      ->execute();
    foreach ($storage->loadMultiple($ids) as $entry) {
      assert($entry instanceof Activity);
      $id = $entry->get('ticket')->target_id;
      $summary[$id] = [
        'count' => ($summary[$id]['count'] ?? 0) + 1,
        'last_origin' => $entry->get('origin')->value,
      ];
    }
    return $summary;
  }

  /**
   * Saves a history entry.
   */
  private function record(TicketInterface $ticket, array $values): void {
    $this->entityTypeManager->getStorage('ticket_relay_activity')
      ->create(['ticket' => $ticket->id()] + $values)
      ->save();
  }

}
