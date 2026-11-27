<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_sender;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ticket_relay\Attachments;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * Client of the receiver API.
 */
final class RelayClient {

  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Calls the API of a destination and returns the JSON response.
   *
   * @param array $destination
   *   Destination with "url" and "key".
   * @param string $method
   *   HTTP method.
   * @param string $path
   *   Path under /api/ticket-relay/v1/tickets.
   * @param array $options
   *   Guzzle options, such as "json" or "query".
   *
   * @throws \Drupal\ticket_relay_sender\RelayException
   */
  public function request(array $destination, string $method, string $path = '', array $options = []): array {
    $response = $this->send($destination, $method, $path, $options);
    $status = $response->getStatusCode();
    $data = json_decode((string) $response->getBody(), TRUE);
    if ($status >= 200 && $status < 300 && is_array($data)) {
      return $data;
    }
    $this->logger->warning('@url answered @status.', ['@url' => $destination['url'], '@status' => $status]);
    $error = is_array($data) && is_string($data['error'] ?? NULL) ? $data['error'] : (string) new TranslatableMarkup('Invalid response.');
    // The remote message is appended as is: it is escaped when displayed.
    $answer = (string) new TranslatableMarkup('The destination answered @status:', ['@status' => $status]);
    throw new RelayException($answer . ' ' . $error, $status);
  }

  /**
   * Content of an attachment.
   *
   * @return array{0: string, 1: string}
   *   Content and type declared by the destination.
   *
   * @throws \Drupal\ticket_relay_sender\RelayException
   */
  public function download(array $destination, string $path): array {
    $response = $this->send($destination, 'GET', $path);
    if ($response->getStatusCode() !== 200) {
      throw new RelayException((string) new TranslatableMarkup('The attachment could not be downloaded.'), $response->getStatusCode());
    }
    return [(string) $response->getBody(), $response->getHeaderLine('Content-Type')];
  }

  /**
   * Sends the authenticated request.
   */
  private function send(array $destination, string $method, string $path, array $options = []): ResponseInterface {
    try {
      return $this->httpClient->request($method, $destination['url'] . '/api/ticket-relay/v1/tickets' . $path, [
        'headers' => ['X-Ticket-Relay-Key' => $destination['key'], 'Accept' => 'application/json'],
        // A redirect could take the key to another server.
        'allow_redirects' => FALSE,
        'http_errors' => FALSE,
        'connect_timeout' => 5,
        'timeout' => 20,
      ] + $options);
    }
    catch (GuzzleException $e) {
      $this->logger->error('Could not connect to @url: @message', [
        '@url' => $destination['url'],
        '@message' => $e->getMessage(),
      ]);
      throw new RelayException((string) new TranslatableMarkup('Could not connect to the destination.'), 0, $e);
    }
  }

  /**
   * Uploads files to a ticket and returns those that failed.
   *
   * @param array $destination
   *   Destination.
   * @param int $ticket_id
   *   Ticket at the destination.
   * @param \Symfony\Component\HttpFoundation\File\UploadedFile[] $files
   *   Files already validated.
   * @param string $author_name
   *   Who sends them.
   *
   * @return string[]
   *   One message per file not sent.
   */
  public function upload(array $destination, int $ticket_id, array $files, string $author_name): array {
    $errors = [];
    foreach ($files as $file) {
      try {
        $this->request($destination, 'POST', "/$ticket_id/attachments", [
          'multipart' => [
            ['name' => 'author_name', 'contents' => $author_name],
            [
              'name' => 'file',
              'contents' => Utils::tryFopen($file->getPathname(), 'r'),
              'filename' => Attachments::cleanName($file->getClientOriginalName()),
            ],
          ],
        ]);
      }
      catch (RelayException $e) {
        $errors[] = Attachments::cleanName($file->getClientOriginalName()) . ': ' . $e->getMessage();
      }
    }
    return $errors;
  }

}
