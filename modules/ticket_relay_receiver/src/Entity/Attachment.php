<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ticket_relay\Attachments;
use Drupal\ticket_relay_receiver\ImmutableAccessHandler;
use Drupal\views\EntityViewsData;

/**
 * File of a ticket, kept in private storage.
 */
#[ContentEntityType(
  id: 'ticket_relay_attachment',
  label: new TranslatableMarkup('Ticket attachment'),
  entity_keys: ['id' => 'id', 'uuid' => 'uuid'],
  handlers: [
    'access' => ImmutableAccessHandler::class,
    'views_data' => EntityViewsData::class,
  ],
  admin_permission: 'manage ticket relay tickets',
  base_table: 'ticket_relay_attachment',
)]
final class Attachment extends ContentEntityBase {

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
      'filename' => new TranslatableMarkup('Name'),
      'mime' => new TranslatableMarkup('Type'),
      'author_name' => new TranslatableMarkup('Author'),
      // "source" (source website) or "receiver".
      'origin' => new TranslatableMarkup('Origin'),
    ];
    foreach ($strings as $name => $label) {
      $fields[$name] = BaseFieldDefinition::create('string')->setLabel($label);
    }

    // The file field records File usage and protects its download.
    $fields['file'] = BaseFieldDefinition::create('file')
      ->setLabel(new TranslatableMarkup('File'))
      ->setSetting('uri_scheme', 'private')
      ->setSetting('file_extensions', implode(' ', Attachments::TYPES));

    $fields['size'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Size'));

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Date'));

    return $fields;
  }

}
