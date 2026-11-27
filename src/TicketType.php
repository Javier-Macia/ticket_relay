<?php

declare(strict_types=1);

namespace Drupal\ticket_relay;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Ticket types.
 */
enum TicketType: string {

  use EnumOptionsTrait;

  case Incident = 'incident';
  case Task = 'task';
  case Suggestion = 'suggestion';

  /**
   * Visible name.
   */
  public function label(): string {
    return (string) match ($this) {
      self::Incident => new TranslatableMarkup('Incident'),
      self::Task => new TranslatableMarkup('Task'),
      self::Suggestion => new TranslatableMarkup('Suggestion'),
    };
  }

}
