<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Api;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\ticket_relay_receiver\AttachmentStorage;
use Drupal\ticket_relay_receiver\Entity\Activity;
use Drupal\ticket_relay_receiver\Entity\Ticket;
use Drupal\ticket_relay_receiver\TicketManager;

/**
 * Ticket data returned to its website.
 */
final class TicketSerializer {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly TicketManager $ticketManager,
    private readonly AttachmentStorage $attachments,
  ) {}

  /**
   * Data of one ticket returned to its website.
   */
  public function summary(Ticket $ticket): array {
    return [
      'id' => (int) $ticket->id(),
      'title' => $ticket->get('title')->value,
      'description' => $ticket->get('description')->value,
      'type' => $ticket->get('type')->value,
      'priority' => $ticket->get('priority')->value,
      'status' => $ticket->get('status')->value,
      'page_url' => $ticket->get('page_url')->value,
      'author_name' => $ticket->get('author_name')->value,
      'created' => (int) $ticket->get('created')->value,
      'changed' => (int) $ticket->getChangedTime(),
    ];
  }

  /**
   * Data of several tickets.
   */
  public function list(array $tickets): array {
    $data = [];
    $summary = $this->ticketManager->commentSummary(array_keys($tickets));
    foreach ($tickets as $ticket) {
      if ($ticket instanceof Ticket) {
        $data[] = $this->summary($ticket) + [
          'comments' => $summary[$ticket->id()]['count'] ?? 0,
          'last_comment_origin' => $summary[$ticket->id()]['last_origin'] ?? NULL,
          'attachments_count' => $this->attachments->count($ticket),
        ];
      }
    }
    return $data;
  }

  /**
   * Ticket with its history and attachments.
   */
  public function detail(Ticket $ticket): array {
    $storage = $this->entityTypeManager->getStorage('ticket_relay_activity');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('ticket', $ticket->id())
      // Closed list: internal notes never leave this site.
      ->condition('kind', ['comment', 'status'], 'IN')
      ->sort('id')
      ->execute();

    // Author email addresses are not returned.
    $activity = [];
    foreach ($storage->loadMultiple($ids) as $entry) {
      if (!$entry instanceof Activity) {
        continue;
      }
      $activity[] = [
        'kind' => $entry->get('kind')->value,
        'origin' => $entry->get('origin')->value,
        'author_name' => $entry->get('author_name')->value,
        'body' => $entry->get('body')->value,
        'from_status' => $entry->get('from_status')->value,
        'to_status' => $entry->get('to_status')->value,
        'created' => (int) $entry->get('created')->value,
      ];
    }
    $files = [];
    foreach ($this->attachments->forTicket($ticket) as $attachment) {
      $files[] = [
        'id' => (int) $attachment->id(),
        'filename' => $attachment->get('filename')->value,
        'mime' => $attachment->get('mime')->value,
        'size' => (int) $attachment->get('size')->value,
        'author_name' => $attachment->get('author_name')->value,
        'created' => (int) $attachment->get('created')->value,
      ];
    }
    return $this->summary($ticket) + ['activity' => $activity, 'attachments' => $files];
  }

}
