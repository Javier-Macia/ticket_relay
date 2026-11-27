<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\ticket_relay\TicketStatus;
use Drupal\ticket_relay_receiver\Entity\Ticket;

/**
 * Report figures: who sends, how much and when.
 */
final class ReportBuilder {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * One row per website: total, open, recent and last submission.
   */
  public function bySource(): array {
    $sources = $this->entityTypeManager->getStorage('ticket_relay_source')->loadMultiple();
    $storage = $this->entityTypeManager->getStorage('ticket_relay_ticket');
    $since = strtotime('-30 days');

    $rows = [];
    foreach ($sources as $id => $source) {
      $count = static function (array $conditions) use ($storage, $id): int {
        $query = $storage->getQuery()->accessCheck(FALSE)->condition('source', $id);
        foreach ($conditions as [$field, $value, $operator]) {
          $query->condition($field, $value, $operator);
        }
        return (int) $query->count()->execute();
      };
      $last = $storage->getQuery()->accessCheck(FALSE)->condition('source', $id)->sort('created', 'DESC')->range(0, 1)->execute();
      $ticket = $last ? $storage->load(reset($last)) : NULL;
      $rows[] = [
        $source->label(),
        $count([]),
        $count([['status', TicketStatus::Resolved->value, '<>']]),
        $count([['created', $since, '>=']]),
        $ticket instanceof Ticket ? $this->dateFormatter->format((int) $ticket->get('created')->value, 'short') : '-',
      ];
    }
    return $rows;
  }

  /**
   * The 50 people who sent the most tickets.
   */
  public function byAuthor(): array {
    $sources = $this->entityTypeManager->getStorage('ticket_relay_source')->loadMultiple();
    $storage = $this->entityTypeManager->getStorage('ticket_relay_ticket');
    $result = $storage->getAggregateQuery()
      ->accessCheck(FALSE)
      ->groupBy('source')
      ->groupBy('author_name')
      ->aggregate('id', 'COUNT')
      ->aggregate('created', 'MAX')
      ->execute();
    usort($result, static fn (array $a, array $b): int => $b['id_count'] <=> $a['id_count']);
    $authors = [];
    foreach (array_slice($result, 0, 50) as $row) {
      $source = $sources[$row['source_target_id'] ?? $row['source']] ?? NULL;
      $authors[] = [
        $row['author_name'],
        $source ? $source->label() : '',
        $row['id_count'],
        $this->dateFormatter->format((int) $row['created_max'], 'short'),
      ];
    }
    return $authors;
  }

}
