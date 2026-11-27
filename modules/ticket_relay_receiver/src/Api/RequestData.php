<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Api;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Reads and validates request bodies.
 */
final class RequestData {

  private const MAX_BODY_BYTES = 65536;

  /**
   * JSON body of the request.
   */
  public static function decode(Request $request): array {
    if ($request->getContentTypeFormat() !== 'json') {
      throw new HttpException(415, 'The content must be application/json.');
    }
    $content = (string) $request->getContent();
    if (strlen($content) > self::MAX_BODY_BYTES) {
      throw new HttpException(413, 'Request too large.');
    }
    $data = json_decode($content, TRUE);
    if (!is_array($data)) {
      throw new HttpException(400, 'Invalid JSON.');
    }
    return $data;
  }

  /**
   * Required plain text with a maximum length.
   */
  public static function text(array $data, string $name, int $max): string {
    $value = $data[$name] ?? NULL;
    $value = is_string($value) ? trim($value) : '';
    if ($value === '' || mb_strlen($value) > $max) {
      throw new HttpException(422, sprintf('"%s" is required and allows %d characters.', $name, $max));
    }
    return $value;
  }

  /**
   * Trimmed text as received; the entity validates it afterwards.
   */
  public static function string(array $data, string $name): string {
    $value = $data[$name] ?? '';
    if (!is_string($value)) {
      throw new HttpException(422, sprintf('"%s" debe ser texto.', $name));
    }
    return trim($value);
  }

  /**
   * Optional email address.
   */
  public static function email(array $data, string $name): string {
    $value = $data[$name] ?? '';
    if ($value !== '' && (!is_string($value) || strlen($value) > 254 || !filter_var($value, FILTER_VALIDATE_EMAIL))) {
      throw new HttpException(422, sprintf('"%s" is not a valid email address.', $name));
    }
    return $value;
  }

}
