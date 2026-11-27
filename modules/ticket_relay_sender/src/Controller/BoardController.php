<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_sender\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Url;
use Drupal\ticket_relay\TicketPriority;
use Drupal\ticket_relay\TicketStatus;
use Drupal\ticket_relay\TicketType;
use Drupal\ticket_relay_sender\DestinationRepository;
use Drupal\ticket_relay_sender\RelayClient;
use Drupal\ticket_relay_sender\RelayException;
use Drupal\ticket_relay_sender\RemoteTicket;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Board of sent tickets. The data comes from the receiver.
 */
final class BoardController extends ControllerBase {

  // Maximum API pages requested for the board.
  private const MAX_PAGES = 4;

  public function __construct(
    private readonly DestinationRepository $destinations,
    private readonly RelayClient $client,
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get(DestinationRepository::class),
      $container->get(RelayClient::class),
      $container->get('date.formatter'),
    );
  }

  /**
   * Tickets of a destination.
   */
  public function list(Request $request): array {
    $build = ['#cache' => ['max-age' => 0]];
    $options = $this->destinations->options();
    if (!$options) {
      $build['empty'] = ['#markup' => $this->t('No destination is configured yet.')];
      return $build;
    }

    $id = (string) $request->query->get('destination', '');
    $id = isset($options[$id]) ? $id : (string) array_key_first($options);
    if (count($options) > 1) {
      $links = [];
      foreach ($options as $key => $name) {
        $links[] = [
          '#type' => 'link',
          '#title' => $name,
          '#url' => Url::fromRoute('ticket_relay_sender.tickets', [], ['query' => ['destination' => $key]]),
          '#attributes' => $key === $id ? ['aria-current' => 'page'] : [],
        ];
      }
      $build['destinations'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['ticket-relay-tabs']],
        '#attached' => ['library' => ['ticket_relay/common']],
      ] + $links;
    }

    $tickets = [];
    $total = 0;
    try {
      $destination = $this->destinations->get($id);
      for ($page = 0; $page < self::MAX_PAGES; $page++) {
        $data = $this->client->request($destination, 'GET', '', ['query' => ['page' => $page]]);
        $total = (int) ($data['total'] ?? 0);
        $tickets = array_merge($tickets, is_array($data['tickets'] ?? NULL) ? $data['tickets'] : []);
        if (empty($data['tickets']) || count($tickets) >= $total) {
          break;
        }
      }
    }
    catch (RelayException $e) {
      $this->messenger()->addError($e->getMessage());
      return $build;
    }
    $tickets = array_map(RemoteTicket::normalize(...), $tickets);

    $columns = [];
    foreach (TicketStatus::options() as $status => $label) {
      $cards = [];
      foreach ($tickets as $ticket) {
        if ($ticket['status'] !== $status) {
          continue;
        }
        $cards[] = [
          'title' => (string) $ticket['title'],
          'url' => Url::fromRoute('ticket_relay_sender.view', [
            'destination' => $id,
            'ticket_id' => (int) $ticket['id'],
          ])->toString(),
          'move_url' => '',
          'priority' => TicketPriority::tryFrom((string) $ticket['priority'])->value ?? TicketPriority::Normal->value,
          'priority_label' => TicketPriority::labelFor($ticket['priority']),
          'type_label' => TicketType::labelFor($ticket['type']),
          'meta' => $ticket['author_name'] . ' · ' . $this->dateFormatter->format((int) $ticket['created'], 'short'),
          'type' => TicketType::tryFrom((string) $ticket['type'])->value ?? TicketType::Task->value,
          'comments' => (int) ($ticket['comments'] ?? 0),
          'files' => (int) ($ticket['attachments_count'] ?? 0),
          'alert' => ($ticket['last_comment_origin'] ?? '') === 'receiver' ? (string) $this->t('Support replied') : '',
          'assignee' => '',
        ];
      }
      $columns[] = ['status' => $status, 'label' => $label, 'cards' => $cards];
    }
    if ($total > count($tickets)) {
      $build['truncated'] = ['#markup' => $this->t('Showing the @count most recent tickets.', ['@count' => count($tickets)])];
    }
    $build['board'] = [
      '#type' => 'component',
      '#component' => 'ticket_relay:board',
      '#props' => ['editable' => FALSE, 'columns' => $columns],
    ];
    return $build;
  }

}
