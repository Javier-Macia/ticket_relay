<?php

declare(strict_types=1);

namespace Drupal\ticket_relay;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Ticket priorities.
 */
enum TicketPriority: string {

  use EnumOptionsTrait;

  case Low = 'low';
  case Normal = 'normal';
  case High = 'high';

  /**
   * Visible name.
   */
  public function label(): string {
    return (string) match ($this) {
      self::Low => new TranslatableMarkup('Low'),
      self::Normal => new TranslatableMarkup('Normal'),
      self::High => new TranslatableMarkup('High'),
    };
  }

}
