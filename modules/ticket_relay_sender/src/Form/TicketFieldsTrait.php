<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_sender\Form;

use Drupal\ticket_relay\TicketPriority;
use Drupal\ticket_relay\TicketType;

/**
 * Text fields of a new ticket.
 */
trait TicketFieldsTrait {

  /**
   * Title, classification, description and page of the ticket.
   */
  protected function ticketFields(string $page_url): array {
    $form = [];
    $form['title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Title'),
      '#maxlength' => 255,
      '#required' => TRUE,
    ];
    $form['type'] = [
      '#type' => 'select',
      '#title' => $this->t('Type'),
      '#options' => TicketType::options(),
      '#default_value' => 'incident',
    ];
    $form['priority'] = [
      '#type' => 'select',
      '#title' => $this->t('Priority'),
      '#options' => TicketPriority::options(),
      '#default_value' => 'normal',
    ];
    $form['description'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Description'),
      '#maxlength' => 10000,
      '#rows' => 8,
      '#required' => TRUE,
    ];
    $form['page_url'] = [
      '#type' => 'url',
      '#title' => $this->t('Affected page (optional)'),
      '#maxlength' => 2048,
      '#default_value' => $page_url,
    ];
    return $form;
  }

}
