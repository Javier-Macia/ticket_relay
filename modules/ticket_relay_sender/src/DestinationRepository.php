<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_sender;

use Drupal\Component\Uuid\UuidInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\State\StateInterface;

/**
 * Configured destinations. Kept in State so keys are not exported.
 */
final class DestinationRepository {

  public const CACHE_TAG = 'ticket_relay_destinations';

  private const STATE_KEY = 'ticket_relay.destinations';

  public function __construct(
    private readonly StateInterface $state,
    private readonly UuidInterface $uuid,
    private readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
  ) {}

  /**
   * Destinations by identifier.
   *
   * @return array<string, array{name: string, url: string, key: string}>
   *   Name, base URL and key of each destination.
   */
  public function all(): array {
    return $this->state->get(self::STATE_KEY, []);
  }

  /**
   * One destination, or NULL if it does not exist.
   */
  public function get(string $id): ?array {
    return $this->all()[$id] ?? NULL;
  }

  /**
   * Creates or updates a destination and returns its identifier.
   */
  public function save(?string $id, string $name, string $url, string $key): string {
    $id ??= $this->uuid->generate();
    $destinations = $this->all();
    $destinations[$id] = ['name' => $name, 'url' => rtrim($url, '/'), 'key' => $key];
    $this->store($destinations);
    return $id;
  }

  /**
   * Removes a destination from this site. Tickets stay at the receiver.
   */
  public function delete(string $id): void {
    $destinations = $this->all();
    unset($destinations[$id]);
    $this->store($destinations);
  }

  /**
   * Saves and refreshes what depends on having destinations.
   */
  private function store(array $destinations): void {
    $this->state->set(self::STATE_KEY, $destinations);
    $this->cacheTagsInvalidator->invalidateTags([self::CACHE_TAG]);
  }

  /**
   * Destination names, for selects.
   */
  public function options(): array {
    return array_map(static fn (array $destination): string => $destination['name'], $this->all());
  }

}
