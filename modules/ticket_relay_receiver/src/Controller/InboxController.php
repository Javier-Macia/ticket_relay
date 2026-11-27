<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Url;
use Drupal\ticket_relay\TicketPriority;
use Drupal\ticket_relay\TicketStatus;
use Drupal\ticket_relay\TicketType;
use Drupal\ticket_relay_receiver\AttachmentStorage;
use Drupal\ticket_relay_receiver\Entity\Ticket;
use Drupal\ticket_relay_receiver\TicketManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Board of received tickets.
 */
final class InboxController extends ControllerBase {

  // Maximum open and recently resolved cards on the board.
  private const MAX_OPEN = 500;
  private const MAX_RESOLVED = 30;

  public function __construct(
    private readonly TicketManager $ticketManager,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly AttachmentStorage $attachments,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get(TicketManager::class),
      $container->get('date.formatter'),
      $container->get(AttachmentStorage::class),
    );
  }

  /**
   * Board of every website or of one.
   */
  public function board(Request $request): array {
    $sources = $this->entityTypeManager()->getStorage('ticket_relay_source')->loadMultiple();
    $source_id = (int) $request->query->get('source', 0);
    $source_id = isset($sources[$source_id]) ? $source_id : 0;

    $columns = [];
    foreach (TicketStatus::options() as $status => $label) {
      $storage = $this->entityTypeManager()->getStorage('ticket_relay_ticket');
      $query = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('status', $status)
        ->sort('changed', 'DESC')
        ->range(0, $status === TicketStatus::Resolved->value ? self::MAX_RESOLVED : self::MAX_OPEN);
      if ($source_id) {
        $query->condition('source', $source_id);
      }
      $cards = [];
      $tickets = $storage->loadMultiple($query->execute());
      $summary = $this->ticketManager->commentSummary(array_keys($tickets));
      foreach ($tickets as $ticket) {
        assert($ticket instanceof Ticket);
        $source = $sources[$ticket->get('source')->target_id] ?? NULL;
        $params = ['ticket_relay_ticket' => $ticket->id()];
        $cards[] = [
          'title' => (string) $ticket->label(),
          'url' => Url::fromRoute('entity.ticket_relay_ticket.canonical', $params)->toString(),
          'move_url' => Url::fromRoute('ticket_relay_receiver.status', $params)->toString(),
          'priority' => (string) $ticket->get('priority')->value,
          'priority_label' => TicketPriority::labelFor($ticket->get('priority')->value),
          'type_label' => TicketType::labelFor($ticket->get('type')->value),
          'type' => (string) $ticket->get('type')->value,
          'comments' => $summary[$ticket->id()]['count'] ?? 0,
          'files' => $this->attachments->count($ticket),
          'alert' => $ticket->get('waiting_since')->isEmpty() ? '' : (string) $this->t('Awaiting reply'),
          'assignee' => (string) ($ticket->get('assignee')->entity?->label() ?? ''),
          'meta' => implode(' · ', [
            $source?->label() ?? '',
            $ticket->get('author_name')->value,
            $this->dateFormatter->format((int) $ticket->get('created')->value, 'short'),
          ]),
        ];
      }
      $columns[] = ['status' => $status, 'label' => $label, 'cards' => $cards];
    }

    return [
      '#cache' => ['max-age' => 0],
      'sources' => $this->sourceTabs($sources, $source_id),
      'board' => [
        '#type' => 'component',
        '#component' => 'ticket_relay:board',
        '#props' => ['editable' => TRUE, 'columns' => $columns],
      ],
    ];
  }

  /**
   * Filter by website, keeping the view.
   */
  private function sourceTabs(array $sources, int $active): array {
    $links = [
      0 => [
        '#type' => 'link',
        '#title' => $this->t('All websites'),
        '#url' => Url::fromRoute('ticket_relay_receiver.board'),
      ],
    ];
    foreach ($sources as $id => $source) {
      $links[$id] = [
        '#type' => 'link',
        '#title' => $source->label(),
        '#url' => Url::fromRoute('ticket_relay_receiver.board', [], ['query' => ['source' => $id]]),
      ];
    }
    $links[$active]['#attributes'] = ['aria-current' => 'page'];
    return [
      '#type' => 'html_tag',
      '#tag' => 'nav',
      '#attributes' => ['class' => ['ticket-relay-tabs'], 'aria-label' => (string) $this->t('Websites')],
      '#attached' => ['library' => ['ticket_relay/common']],
    ] + array_values($links);
  }

  /**
   * Status change when a card is dragged.
   */
  public function status(Request $request, Ticket $ticket_relay_ticket): JsonResponse {
    $data = json_decode((string) $request->getContent(), TRUE);
    $value = is_array($data) ? ($data['status'] ?? NULL) : NULL;
    $status = is_string($value) ? TicketStatus::tryFrom($value) : NULL;
    if (!$status) {
      return new JsonResponse(['error' => 'Invalid status.'], 422);
    }
    $this->ticketManager->changeStatus($ticket_relay_ticket, $status, (string) $this->currentUser()->getDisplayName());
    return new JsonResponse(['ok' => TRUE]);
  }

}
