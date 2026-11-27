<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Controller;

use Drupal\ticket_relay_receiver\Api\TicketSerializer;
use Drupal\ticket_relay_receiver\AttachmentStorage;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Read side of the API: each website only reaches its own tickets.
 */
final class ApiController extends ApiControllerBase {

  private const PAGE_SIZE = 50;

  public function __construct(
    private readonly TicketSerializer $serializer,
    private readonly AttachmentStorage $attachments,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get(TicketSerializer::class), $container->get(AttachmentStorage::class));
  }

  /**
   * Paginated list of the website tickets, newest first.
   */
  public function list(Request $request): JsonResponse {
    $source = $this->source($request);
    $page = max(0, (int) $request->query->get('page', 0));
    $storage = $this->entityTypeManager()->getStorage('ticket_relay_ticket');
    $query = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('source', $source->id());
    $total = (int) (clone $query)->count()->execute();
    $ids = $query->sort('id', 'DESC')->range($page * self::PAGE_SIZE, self::PAGE_SIZE)->execute();

    return new JsonResponse([
      'total' => $total,
      'page' => $page,
      'page_size' => self::PAGE_SIZE,
      'tickets' => $this->serializer->list($storage->loadMultiple($ids)),
    ]);
  }

  /**
   * One ticket of the website, with its history.
   */
  public function view(Request $request, string $ticket_id): JsonResponse {
    $source = $this->source($request);
    $ticket = $this->loadOwnTicket($source, $ticket_id);
    return new JsonResponse($this->serializer->detail($ticket));
  }

  /**
   * Downloads a file of a ticket of the website.
   */
  public function download(Request $request, string $ticket_id, string $attachment_id): Response {
    return $this->attachments->response($this->loadOwnTicket($this->source($request), $ticket_id), $attachment_id)
      ?? throw new HttpException(404, 'Attachment not found.');
  }

}
