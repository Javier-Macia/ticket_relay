<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\ticket_relay\Attachments;
use Drupal\ticket_relay\TicketPriority;
use Drupal\ticket_relay\TicketStatus;
use Drupal\ticket_relay\TicketType;
use Drupal\ticket_relay_receiver\Api\RequestData;
use Drupal\ticket_relay_receiver\Api\TicketSerializer;
use Drupal\ticket_relay_receiver\AttachmentStorage;
use Drupal\ticket_relay_receiver\Entity\Ticket;
use Drupal\ticket_relay_receiver\TicketManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Write side of the API: new tickets, comments and attachments.
 */
final class ApiWriteController extends ApiControllerBase {

  public function __construct(
    private readonly TicketManager $ticketManager,
    private readonly AttachmentStorage $attachments,
    private readonly TicketSerializer $serializer,
    private readonly TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get(TicketManager::class),
      $container->get(AttachmentStorage::class),
      $container->get(TicketSerializer::class),
      $container->get('datetime.time'),
    );
  }

  /**
   * Creates a ticket. The key decides the source, not the request.
   */
  public function createTicket(Request $request): JsonResponse {
    $source = $this->source($request);
    $data = RequestData::decode($request);
    $ticket = $this->entityTypeManager()->getStorage('ticket_relay_ticket')->create([
      'source' => $source->id(),
      'title' => RequestData::string($data, 'title'),
      'description' => RequestData::string($data, 'description'),
      'type' => RequestData::string($data, 'type') ?: TicketType::Incident->value,
      'priority' => RequestData::string($data, 'priority') ?: TicketPriority::Normal->value,
      'status' => TicketStatus::New->value,
      'page_url' => RequestData::string($data, 'page_url') ?: NULL,
      'author_name' => RequestData::string($data, 'author_name'),
      'author_email' => RequestData::string($data, 'author_email') ?: NULL,
      'waiting_since' => $this->time->getRequestTime(),
    ]);
    assert($ticket instanceof Ticket);
    $violations = $ticket->validate();
    if ($violations->count()) {
      $violation = $violations->get(0);
      $field = explode('.', $violation->getPropertyPath())[0];
      throw new HttpException(422, sprintf('"%s": %s', $field, strip_tags((string) $violation->getMessage())));
    }
    $ticket->save();
    return new JsonResponse($this->serializer->summary($ticket), 201);
  }

  /**
   * Adds a comment to a ticket of the website.
   */
  public function comment(Request $request, string $ticket_id): JsonResponse {
    $source = $this->source($request);
    $ticket = $this->loadOwnTicket($source, $ticket_id);
    $data = RequestData::decode($request);
    $author = RequestData::text($data, 'author_name', 255);
    $this->ticketManager->addComment(
      $ticket,
      RequestData::text($data, 'body', 10000),
      $author,
      'source',
      RequestData::email($data, 'author_email'),
    );
    if (($data['reopen'] ?? FALSE) === TRUE) {
      $this->ticketManager->reopen($ticket, $author);
    }
    return new JsonResponse(['ok' => TRUE], 201);
  }

  /**
   * Adds a file to a ticket of the website.
   */
  public function upload(Request $request, string $ticket_id): JsonResponse {
    $source = $this->source($request);
    $ticket = $this->loadOwnTicket($source, $ticket_id);
    $file = $request->files->get('file');
    if (!$file instanceof UploadedFile) {
      throw new HttpException(422, 'The file is missing.');
    }
    if ($error = Attachments::error($file)) {
      throw new HttpException(422, $error);
    }
    // Cap per ticket so a website cannot fill the disk.
    if ($this->attachments->count($ticket) >= Attachments::MAX_FILES * 4) {
      throw new HttpException(422, 'The ticket does not accept more attachments.');
    }
    if (!$this->attachments->isAvailable()) {
      throw new HttpException(503, 'The destination cannot receive attachments right now.');
    }
    $author = RequestData::text($request->request->all(), 'author_name', 255);
    $this->attachments->add($ticket, $file, $author, 'source');
    $this->ticketManager->touch($ticket);
    return new JsonResponse(['ok' => TRUE], 201);
  }

}
