<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Entity;

use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ticket_relay\TicketPriority;
use Drupal\ticket_relay\TicketStatus;
use Drupal\ticket_relay\TicketType;

/**
 * Ticket fields and allowed values of their lists.
 */
trait TicketFieldsTrait {

  /**
   * Allowed values of the status field.
   */
  public static function statusValues(): array {
    return TicketStatus::options();
  }

  /**
   * Allowed values of the type field.
   */
  public static function typeValues(): array {
    return TicketType::options();
  }

  /**
   * Allowed values of the priority field.
   */
  public static function priorityValues(): array {
    return TicketPriority::options();
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['source'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Source website'))
      ->setSetting('target_type', 'ticket_relay_source')
      ->setRequired(TRUE);

    $fields['title'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Title'))
      ->setRequired(TRUE);

    $fields['description'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Description'))
      ->addPropertyConstraints('value', ['Length' => ['max' => 10000]])
      ->setRequired(TRUE);

    $lists = [
      'type' => [new TranslatableMarkup('Type'), 'typeValues', TicketType::Incident->value],
      'priority' => [new TranslatableMarkup('Priority'), 'priorityValues', TicketPriority::Normal->value],
      'status' => [new TranslatableMarkup('Status'), 'statusValues', TicketStatus::New->value],
    ];
    foreach ($lists as $name => [$label, $callback, $default]) {
      $fields[$name] = BaseFieldDefinition::create('list_string')
        ->setLabel($label)
        ->setSetting('allowed_values_function', self::class . '::' . $callback)
        ->setDefaultValue($default)
        ->setRequired(TRUE);
    }

    $fields['page_url'] = BaseFieldDefinition::create('uri')
      ->setLabel(new TranslatableMarkup('Affected URL'))
      // Only http and https, so the link is safe to show.
      ->addPropertyConstraints('value', [
        'Length' => ['max' => 2048],
        'Regex' => ['pattern' => '#^https?://[^\\s]+$#i'],
      ]);

    $fields['author_name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Author'))
      ->setRequired(TRUE);

    $fields['author_email'] = BaseFieldDefinition::create('email')
      ->setLabel(new TranslatableMarkup('Author email'));

    $fields['assignee'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Assigned to'))
      ->setSetting('target_type', 'user');

    // Since when the source website awaits a reply. Empty: not waiting.
    $fields['waiting_since'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(new TranslatableMarkup('Awaiting reply since'));

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Created'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Updated'));

    return $fields;
  }

}
