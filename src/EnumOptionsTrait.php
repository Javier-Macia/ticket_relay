<?php

declare(strict_types=1);

namespace Drupal\ticket_relay;

/**
 * Shared options and labels of the ticket enums.
 */
trait EnumOptionsTrait {

  /**
   * Labels indexed by value.
   *
   * @return array<string, string>
   *   Options for selects and lists.
   */
  public static function options(): array {
    $options = [];
    foreach (self::cases() as $case) {
      $options[$case->value] = $case->label();
    }
    return $options;
  }

  /**
   * Label of a value, or an empty string if it does not exist.
   */
  public static function labelFor(mixed $value): string {
    return is_string($value) ? (self::tryFrom($value)?->label() ?? '') : '';
  }

}
