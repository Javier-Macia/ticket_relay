<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_sender\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Url;
use Drupal\ticket_relay\Attachments;
use Drupal\ticket_relay\TicketPriority;
use Drupal\ticket_relay\TicketStatus;
use Drupal\ticket_relay\TicketType;
use Drupal\ticket_relay_sender\DestinationRepository;
use Drupal\ticket_relay_sender\Form\CommentForm;
use Drupal\ticket_relay_sender\RelayClient;
use Drupal\ticket_relay_sender\RelayException;
use Drupal\ticket_relay_sender\RemoteTicket;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Page of a sent ticket and download of its attachments.
 */
final class TicketController extends ControllerBase {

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
   * Ticket details with history and comment form.
   */
  public function view(string $destination, string $ticket_id): array {
    $target = $this->destinations->get($destination) ?? throw new NotFoundHttpException();
    try {
      $ticket = RemoteTicket::normalize($this->client->request($target, 'GET', "/$ticket_id"));
    }
    catch (RelayException $e) {
      if ($e->getCode() === 404) {
        throw new NotFoundHttpException();
      }
      $this->messenger()->addError($e->getMessage());
      return ['#cache' => ['max-age' => 0]];
    }

    // Received data is escaped in the template.
    $facts = [
      (string) $this->t('Destination') => $target['name'],
      (string) $this->t('Type') => TicketType::labelFor($ticket['type']),
      (string) $this->t('Priority') => TicketPriority::labelFor($ticket['priority']),
      (string) $this->t('Author') => (string) $ticket['author_name'],
      (string) $this->t('Created') => $this->dateFormatter->format((int) $ticket['created'], 'short'),
    ];

    $history = [];
    foreach ($ticket['activity'] ?? [] as $entry) {
      $is_status = $entry['kind'] === 'status';
      $history[] = [
        'kind' => $is_status ? 'status' : 'comment',
        'mine' => $entry['origin'] === 'source',
        'author' => (string) $entry['author_name'],
        'date' => $this->dateFormatter->format((int) $entry['created'], 'short'),
        'text' => $is_status
          ? (string) $this->t('Status: @from → @to', [
            '@from' => TicketStatus::labelFor($entry['from_status']),
            '@to' => TicketStatus::labelFor($entry['to_status']),
          ])
          : (string) $entry['body'],
      ];
    }

    $files = [];
    foreach ($ticket['attachments'] ?? [] as $file) {
      $files[] = [
        'name' => (string) $file['filename'],
        'url' => Url::fromRoute('ticket_relay_sender.attachment', [
          'destination' => $destination,
          'ticket_id' => (int) $ticket_id,
          'attachment_id' => (int) $file['id'],
        ])->toString(),
        'image' => Attachments::isImage((string) $file['mime']),
      ];
    }
    $page_url = (string) ($ticket['page_url'] ?? '');
    $status = TicketStatus::tryFrom((string) $ticket['status']) !== NULL ? $ticket['status'] : TicketStatus::New->value;

    return [
      '#title' => ['#plain_text' => (string) $ticket['title']],
      '#cache' => ['max-age' => 0],
      'ticket' => [
        '#type' => 'component',
        '#component' => 'ticket_relay:ticket',
        '#props' => [
          'back_url' => Url::fromRoute('ticket_relay_sender.tickets', [], ['query' => ['destination' => $destination]])->toString(),
          'status' => $status,
          'status_label' => TicketStatus::options()[$status],
          'facts' => array_map(
            static fn (string $label, string $value): array => ['label' => $label, 'value' => $value],
            array_keys($facts),
            array_values($facts),
          ),
          'page_url' => preg_match('#^https?://#i', $page_url) ? $page_url : '',
          'description' => (string) $ticket['description'],
          'files' => $files,
          'history' => $history,
        ],
        '#slots' => ['reply' => $this->formBuilder()->getForm(CommentForm::class, $destination, $ticket_id, $status === TicketStatus::Resolved->value)],
      ],
    ];
  }

  /**
   * Hands the user an attachment kept at the destination.
   */
  public function attachment(string $destination, string $ticket_id, string $attachment_id): Response {
    $target = $this->destinations->get($destination) ?? throw new NotFoundHttpException();
    try {
      [$content, $mime] = $this->client->download($target, "/$ticket_id/attachments/$attachment_id");
    }
    catch (RelayException) {
      throw new NotFoundHttpException();
    }
    // The type declared by the destination only counts if it is allowed.
    $mime = strtolower(trim(explode(';', $mime)[0]));
    $extension = Attachments::TYPES[$mime] ?? NULL;
    $disposition = Attachments::isImage($mime) ? 'inline' : 'attachment';
    return new Response($content, 200, [
      'Content-Type' => $extension ? $mime : 'application/octet-stream',
      'Content-Disposition' => sprintf('%s; filename="adjunto-%d.%s"', $disposition, $attachment_id, $extension ?? 'bin'),
      'X-Content-Type-Options' => 'nosniff',
      'Cache-Control' => 'no-store, private',
    ]);
  }

}
