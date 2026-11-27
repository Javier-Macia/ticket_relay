<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_sender;

/**
 * Gives remote ticket data the expected shape, whatever the receiver sends.
 */
final class RemoteTicket {

  private const TICKET = [
    'id' => 0,
    'title' => '',
    'description' => '',
    'type' => '',
    'priority' => '',
    'status' => '',
    'page_url' => '',
    'author_name' => '',
    'created' => 0,
    'comments' => 0,
    'attachments_count' => 0,
    'last_comment_origin' => '',
  ];

  private const ACTIVITY = [
    'kind' => '',
    'origin' => '',
    'author_name' => '',
    'body' => '',
    'from_status' => '',
    'to_status' => '',
    'created' => 0,
  ];

  private const ATTACHMENT = ['id' => 0, 'filename' => '', 'mime' => ''];

  /**
   * A ticket with every key present and typed.
   */
  public static function normalize(mixed $data): array {
    $data = is_array($data) ? $data : [];
    return self::shape($data, self::TICKET) + [
      'activity' => self::items($data['activity'] ?? NULL, self::ACTIVITY),
      'attachments' => self::items($data['attachments'] ?? NULL, self::ATTACHMENT),
    ];
  }

  /**
   * A list of entries with the same shape.
   */
  private static function items(mixed $list, array $defaults): array {
    return array_values(array_map(
      static fn (mixed $item): array => self::shape(is_array($item) ? $item : [], $defaults),
      is_array($list) ? $list : [],
    ));
  }

  /**
   * Keeps the known keys, cast to the type of their default.
   */
  private static function shape(array $data, array $defaults): array {
    $result = [];
    foreach ($defaults as $key => $default) {
      $value = is_scalar($data[$key] ?? NULL) ? $data[$key] : $default;
      $result[$key] = is_int($default) ? (int) $value : (string) $value;
    }
    return $result;
  }

}
