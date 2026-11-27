<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ticket_relay_receiver\ImmutableAccessHandler;
use Drupal\views\EntityViewsData;

/**
 * History entry of a ticket: comment or status change.
 */
#[ContentEntityType(
  id: 'ticket_relay_activity',
  label: new TranslatableMarkup('Ticket activity'),
  entity_keys: ['id' => 'id', 'uuid' => 'uuid'],
  handlers: [
    'access' => ImmutableAccessHandler::class,
    'views_data' => EntityViewsData::class,
  ],
  admin_permission: 'manage ticket relay tickets',
  base_table: 'ticket_relay_activity',
)]
final class Activity extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['ticket'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Ticket'))
      ->setSetting('target_type', 'ticket_relay_ticket')
      ->setRequired(TRUE);

    $strings = [
      // "comment" or "status".
      'kind' => new TranslatableMarkup('Kind'),
      // "source" (source website) or "receiver".
      'origin' => new TranslatableMarkup('Origin'),
      'author_name' => new TranslatableMarkup('Author'),
      'from_status' => new TranslatableMarkup('Previous status'),
      'to_status' => new TranslatableMarkup('New status'),
    ];
    foreach ($strings as $name => $label) {
      $fields[$name] = BaseFieldDefinition::create('string')
        ->setLabel($label);
    }

    $fields['author_email'] = BaseFieldDefinition::create('email')
      ->setLabel(new TranslatableMarkup('Author email'));

    $fields['body'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Comment'));

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Date'));

    return $fields;
  }

}
