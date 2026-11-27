<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver;

use Drupal\ticket_relay\TicketPriority;
use Drupal\ticket_relay\TicketStatus;
use Drupal\ticket_relay\TicketType;
use Drupal\views\EntityViewsData;

/**
 * Views data of the ticket, with select filters.
 */
final class TicketViewsData extends EntityViewsData {

  /**
   * Source websites for the filter select.
   */
  public static function sourceOptions(): array {
    $options = [];
    foreach (\Drupal::entityTypeManager()->getStorage('ticket_relay_source')->loadMultiple() as $id => $source) {
      $options[$id] = (string) $source->label();
    }
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function getViewsData(): array {
    $data = parent::getViewsData();
    $table = 'ticket_relay_ticket';
    $options = [
      'type' => TicketType::class,
      'priority' => TicketPriority::class,
      'status' => TicketStatus::class,
    ];
    foreach ($options as $field => $enum) {
      $data[$table][$field]['filter'] = [
        'id' => 'in_operator',
        'options callback' => $enum . '::options',
      ];
    }
    $data[$table]['source']['filter'] = [
      'id' => 'in_operator',
      'options callback' => self::class . '::sourceOptions',
    ];
    return $data;
  }

}
