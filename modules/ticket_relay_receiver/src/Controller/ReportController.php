<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\ticket_relay\TicketPriority;
use Drupal\ticket_relay\TicketStatus;
use Drupal\ticket_relay\TicketType;
use Drupal\ticket_relay_receiver\Entity\Ticket;
use Drupal\ticket_relay_receiver\ReportBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Log of who sends, how much and when, with CSV export.
 */
final class ReportController extends ControllerBase {

  public function __construct(private readonly ReportBuilder $report) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get(ReportBuilder::class));
  }

  /**
   * Summary by website and by person.
   */
  public function summary(): array {
    return [
      '#cache' => ['max-age' => 0],
      'export' => [
        '#type' => 'link',
        '#title' => $this->t('Export all tickets to CSV'),
        '#url' => Url::fromRoute('ticket_relay_receiver.export'),
        '#attributes' => ['class' => ['button']],
      ],
      'sources' => [
        '#type' => 'table',
        '#caption' => $this->t('By website'),
        '#header' => [
          $this->t('Website'),
          $this->t('Tickets'),
          $this->t('Open'),
          $this->t('Last 30 days'),
          $this->t('Last submission'),
        ],
        '#rows' => $this->report->bySource(),
        '#empty' => $this->t('No websites.'),
      ],
      'authors' => [
        '#type' => 'table',
        '#caption' => $this->t('By person (50 most active)'),
        '#header' => [$this->t('Author'), $this->t('Website'), $this->t('Tickets'), $this->t('Last submission')],
        '#rows' => $this->report->byAuthor(),
        '#empty' => $this->t('No tickets.'),
      ],
    ];
  }

  /**
   * Downloads every ticket as CSV.
   */
  public function export(): StreamedResponse {
    $response = new StreamedResponse(function (): void {
      $output = fopen('php://output', 'w');
      // UTF-8 mark so spreadsheets keep accented characters.
      fwrite($output, "\xEF\xBB\xBF");
      $write = static function (array $row) use ($output): void {
        fputcsv($output, array_map(self::safeCell(...), $row), ';', '"', '');
      };
      $write([
        'ID',
        (string) $this->t('Website'),
        (string) $this->t('Title'),
        (string) $this->t('Type'),
        (string) $this->t('Priority'),
        (string) $this->t('Status'),
        (string) $this->t('Author'),
        (string) $this->t('Email'),
        (string) $this->t('Assignee'),
        (string) $this->t('Created'),
        (string) $this->t('Updated'),
      ]);

      $storage = $this->entityTypeManager()->getStorage('ticket_relay_ticket');
      $ids = $storage->getQuery()->accessCheck(FALSE)->sort('id')->execute();
      foreach (array_chunk($ids, 200) as $chunk) {
        foreach ($storage->loadMultiple($chunk) as $ticket) {
          assert($ticket instanceof Ticket);
          $write([
            $ticket->id(),
            $ticket->get('source')->entity?->label() ?? '',
            $ticket->label(),
            TicketType::labelFor($ticket->get('type')->value),
            TicketPriority::labelFor($ticket->get('priority')->value),
            TicketStatus::labelFor($ticket->get('status')->value),
            $ticket->get('author_name')->value,
            $ticket->get('author_email')->value,
            $ticket->get('assignee')->entity?->label() ?? '',
            date('Y-m-d H:i', (int) $ticket->get('created')->value),
            date('Y-m-d H:i', (int) $ticket->getChangedTime()),
          ]);
        }
        $storage->resetCache($chunk);
      }
      fclose($output);
    });
    $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
    $response->headers->set('Content-Disposition', 'attachment; filename="tickets-' . date('Y-m-d') . '.csv"');
    $response->headers->set('Cache-Control', 'no-store, private');
    return $response;
  }

  /**
   * Stops a spreadsheet from reading text as a formula.
   */
  public static function safeCell(mixed $value): string {
    $value = (string) $value;
    return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
  }

}
