<?php

declare(strict_types=1);

namespace Drupal\ticket_relay;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Ticket statuses.
 */
enum TicketStatus: string {

  use EnumOptionsTrait;

  case New = 'new';
  case InProgress = 'in_progress';
  case OnHold = 'on_hold';
  case Resolved = 'resolved';

  /**
   * Visible name.
   */
  public function label(): string {
    return (string) match ($this) {
      self::New => new TranslatableMarkup('New'),
      self::InProgress => new TranslatableMarkup('In progress'),
      self::OnHold => new TranslatableMarkup('On hold'),
      self::Resolved => new TranslatableMarkup('Resolved'),
    };
  }

}
