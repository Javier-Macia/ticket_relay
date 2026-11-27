<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Routing\Access\AccessInterface;
use Drupal\ticket_relay_receiver\Entity\Source;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * API access with the key of a source website, with hourly limits.
 *
 * Applies to routes with the "_ticket_relay_key" requirement.
 */
final class SourceKeyAccessCheck implements AccessInterface {

  public const KEY_HEADER = 'X-Ticket-Relay-Key';

  // Request attribute holding the identified website.
  public const SOURCE_ATTRIBUTE = 'ticket_relay_source_account';

  private const MAX_FAILED_AUTH = 30;
  private const MAX_REQUESTS = 1000;
  private const MAX_WRITES = 120;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FloodInterface $flood,
  ) {}

  /**
   * Identifies the website or stops the request with a 401 or a 429.
   */
  public function access(Request $request): AccessResultInterface {
    $source = $this->authenticate($request);
    $this->limit('ticket_relay.request', self::MAX_REQUESTS, (string) $source->id());
    if (!$request->isMethodSafe()) {
      $this->limit('ticket_relay.write', self::MAX_WRITES, (string) $source->id());
    }
    $request->attributes->set(self::SOURCE_ATTRIBUTE, $source);
    return AccessResult::allowed()->setCacheMaxAge(0);
  }

  /**
   * Returns the source website of the key.
   */
  private function authenticate(Request $request): Source {
    if (!$this->flood->isAllowed('ticket_relay.auth_fail', self::MAX_FAILED_AUTH, 3600)) {
      throw new HttpException(429, 'Demasiados intentos fallidos.');
    }
    $key = (string) $request->headers->get(self::KEY_HEADER, '');
    if (preg_match('/^(\d{1,10})\.[A-Za-z0-9_-]+$/', $key, $matches)) {
      $source = $this->entityTypeManager->getStorage('ticket_relay_source')->load($matches[1]);
      if ($source instanceof Source && $source->acceptsKey($key)) {
        return $source;
      }
    }
    $this->flood->register('ticket_relay.auth_fail', 3600);
    throw new HttpException(401, 'Invalid key.');
  }

  /**
   * Registers the request and throws a 429 over the limit.
   */
  private function limit(string $event, int $threshold, string $identifier): void {
    if (!$this->flood->isAllowed($event, $threshold, 3600, $identifier)) {
      throw new HttpException(429, 'Request limit exceeded.');
    }
    $this->flood->register($event, 3600, $identifier);
  }

}
