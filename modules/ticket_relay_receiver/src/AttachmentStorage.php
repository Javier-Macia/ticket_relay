<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver;

use Drupal\Component\Utility\Crypt;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\StreamWrapper\StreamWrapperManagerInterface;
use Drupal\ticket_relay\Attachments;
use Drupal\ticket_relay_receiver\Entity\Attachment;
use Drupal\ticket_relay_receiver\Entity\Ticket;
use Drupal\file\FileInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Stores and serves attachments. Never uses public files.
 */
final class AttachmentStorage {

  private const DIRECTORY = 'private://ticket_relay';

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileSystemInterface $fileSystem,
    private readonly StreamWrapperManagerInterface $streamWrapperManager,
  ) {}

  /**
   * Whether there is private storage to write to.
   */
  public function isAvailable(): bool {
    $directory = self::DIRECTORY;
    return $this->streamWrapperManager->isValidScheme('private')
      && $this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
  }

  /**
   * Number of attachments of a ticket.
   */
  public function count(Ticket $ticket): int {
    return (int) $this->entityTypeManager->getStorage('ticket_relay_attachment')->getQuery()
      ->accessCheck(FALSE)
      ->condition('ticket', $ticket->id())
      ->count()
      ->execute();
  }

  /**
   * Attachments of a ticket, oldest first.
   *
   * @return \Drupal\ticket_relay_receiver\Entity\Attachment[]
   *   Attachment entities.
   */
  public function forTicket(Ticket $ticket): array {
    $storage = $this->entityTypeManager->getStorage('ticket_relay_attachment');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('ticket', $ticket->id())->sort('id')->execute();
    return array_filter($storage->loadMultiple($ids), static fn ($entity): bool => $entity instanceof Attachment);
  }

  /**
   * Saves a file already validated with Attachments::error().
   */
  public function add(Ticket $ticket, UploadedFile $file, string $author_name, string $origin): void {
    $mime = Attachments::mime($file);
    $size = (int) $file->getSize();
    // Random name on disk; the extension comes from the content.
    $path = self::DIRECTORY . '/' . Crypt::randomBytesBase64(24) . '.' . Attachments::TYPES[$mime];
    if (!$this->isAvailable() || !copy($file->getPathname(), $path)) {
      throw new \RuntimeException('The attachment could not be saved.');
    }
    $filename = Attachments::cleanName($file->getClientOriginalName());
    $stored = $this->entityTypeManager->getStorage('file')->create([
      'uri' => $path,
      'filename' => $filename,
      'filemime' => $mime,
      'filesize' => $size,
      'status' => 1,
    ]);
    $stored->save();
    $this->entityTypeManager->getStorage('ticket_relay_attachment')->create([
      'ticket' => $ticket->id(),
      'filename' => $filename,
      'mime' => $mime,
      'size' => $size,
      'file' => $stored->id(),
      'author_name' => $author_name,
      'origin' => $origin,
    ])->save();
  }

  /**
   * File response, or NULL if it is not of the ticket or does not exist.
   */
  public function response(Ticket $ticket, string $attachment_id): ?BinaryFileResponse {
    $attachment = $this->entityTypeManager->getStorage('ticket_relay_attachment')->load($attachment_id);
    if (!$attachment instanceof Attachment || (string) $attachment->get('ticket')->target_id !== (string) $ticket->id()) {
      return NULL;
    }
    $stored = $attachment->get('file')->entity;
    $path = $stored instanceof FileInterface ? (string) $stored->getFileUri() : '';
    if (!is_file($path)) {
      return NULL;
    }
    $mime = (string) $attachment->get('mime')->value;
    $response = new BinaryFileResponse($path, 200, [
      'Content-Type' => $mime,
      'X-Content-Type-Options' => 'nosniff',
    ], FALSE);
    $name = (string) $attachment->get('filename')->value;
    $response->setContentDisposition(
      Attachments::isImage($mime) ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT,
      $name,
      'adjunto.' . (Attachments::TYPES[$mime] ?? 'bin'),
    );
    $response->headers->set('Cache-Control', 'no-store, private');
    return $response;
  }

}
