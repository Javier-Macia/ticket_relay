<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Url;
use Drupal\ticket_relay\Attachments;
use Drupal\ticket_relay\TicketPriority;
use Drupal\ticket_relay\TicketStatus;
use Drupal\ticket_relay\TicketType;
use Drupal\ticket_relay_receiver\AttachmentStorage;
use Drupal\ticket_relay_receiver\Entity\Activity;
use Drupal\ticket_relay_receiver\Entity\Ticket;
use Drupal\ticket_relay_receiver\Form\ManageTicketForm;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Page of a received ticket and download of its attachments.
 */
final class TicketViewController extends ControllerBase {

  public function __construct(
    private readonly DateFormatterInterface $dateFormatter,
    private readonly AttachmentStorage $attachments,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get('date.formatter'), $container->get(AttachmentStorage::class));
  }

  /**
   * Ticket details with history and management form.
   */
  public function view(Ticket $ticket_relay_ticket): array {
    $ticket = $ticket_relay_ticket;
    $source = $ticket->get('source')->entity;
    $facts = [
      (string) $this->t('Website') => $source ? $source->label() : '',
      (string) $this->t('Type') => TicketType::labelFor($ticket->get('type')->value),
      (string) $this->t('Priority') => TicketPriority::labelFor($ticket->get('priority')->value),
      (string) $this->t('Author') => trim($ticket->get('author_name')->value . ' ' . $ticket->get('author_email')->value),
      (string) $this->t('Assigned to') => (string) ($ticket->get('assignee')->entity?->label() ?? $this->t('Nobody')),
      (string) $this->t('Created') => $this->dateFormatter->format((int) $ticket->get('created')->value, 'short'),
    ];

    $storage = $this->entityTypeManager()->getStorage('ticket_relay_activity');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('ticket', $ticket->id())->sort('id')->execute();
    $history = [];
    foreach ($storage->loadMultiple($ids) as $entry) {
      assert($entry instanceof Activity);
      $kind = (string) $entry->get('kind')->value;
      $is_status = $kind === 'status';
      $history[] = [
        'kind' => $kind,
        'mine' => $entry->get('origin')->value === 'receiver',
        'author' => (string) $entry->get('author_name')->value,
        'date' => $this->dateFormatter->format((int) $entry->get('created')->value, 'short'),
        'text' => $is_status
          ? (string) $this->t('Status: @from → @to', [
            '@from' => TicketStatus::labelFor($entry->get('from_status')->value),
            '@to' => TicketStatus::labelFor($entry->get('to_status')->value),
          ])
          : (string) $entry->get('body')->value,
      ];
    }

    $files = [];
    foreach ($this->attachments->forTicket($ticket) as $attachment) {
      $files[] = [
        'name' => (string) $attachment->get('filename')->value,
        'url' => Url::fromRoute('ticket_relay_receiver.attachment', [
          'ticket_relay_ticket' => $ticket->id(),
          'attachment_id' => $attachment->id(),
        ])->toString(),
        'image' => Attachments::isImage((string) $attachment->get('mime')->value),
      ];
    }
    $page_url = (string) $ticket->get('page_url')->value;

    return [
      '#title' => ['#plain_text' => (string) $ticket->label()],
      '#cache' => ['max-age' => 0],
      'ticket' => [
        '#type' => 'component',
        '#component' => 'ticket_relay:ticket',
        '#props' => [
          'back_url' => Url::fromRoute('view.ticket_relay_tickets.page_waiting')->toString(),
          'status' => (string) $ticket->get('status')->value,
          'status_label' => TicketStatus::labelFor($ticket->get('status')->value),
          'facts' => array_map(
            static fn (string $label, string $value): array => ['label' => $label, 'value' => $value],
            array_keys($facts),
            array_map('strval', array_values($facts)),
          ),
          'page_url' => preg_match('#^https?://#i', $page_url) ? $page_url : '',
          'description' => (string) $ticket->get('description')->value,
          'files' => $files,
          'history' => $history,
        ],
        '#slots' => ['reply' => $this->formBuilder()->getForm(ManageTicketForm::class, $ticket)],
      ],
    ];
  }

  /**
   * Attachment download for the staff.
   */
  public function attachment(Ticket $ticket_relay_ticket, string $attachment_id): BinaryFileResponse {
    return $this->attachments->response($ticket_relay_ticket, $attachment_id) ?? throw new NotFoundHttpException();
  }

}
