<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Entity;

use Drupal\Component\Utility\Crypt;
use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ticket_relay_receiver\Form\SourceForm;
use Drupal\ticket_relay_receiver\SourceListBuilder;
use Drupal\ticket_relay_receiver\SourceAccessHandler;
use Drupal\views\EntityViewsData;

/**
 * Website allowed to send tickets. It is content: not exported with config.
 */
#[ContentEntityType(
  id: 'ticket_relay_source',
  label: new TranslatableMarkup('Source website'),
  entity_keys: ['id' => 'id', 'uuid' => 'uuid', 'label' => 'label'],
  handlers: [
    'access' => SourceAccessHandler::class,
    'list_builder' => SourceListBuilder::class,
    'views_data' => EntityViewsData::class,
    'form' => ['default' => SourceForm::class],
  ],
  links: [
    'collection' => '/admin/config/services/ticket-relay-sources',
    'edit-form' => '/admin/config/services/ticket-relay-sources/{ticket_relay_source}/edit',
  ],
  admin_permission: 'administer ticket relay sources',
  base_table: 'ticket_relay_source',
)]
final class Source extends ContentEntityBase {

  /**
   * Generates a new key, voids the old one and stores only its hash.
   *
   * The entity must be saved, because the key starts with its ID.
   */
  public function generateKey(): string {
    $key = $this->id() . '.' . Crypt::randomBytesBase64(32);
    $this->set('key_hash', hash('sha256', $key))->save();
    return $key;
  }

  /**
   * Whether the key belongs to this website and the website is active.
   */
  public function acceptsKey(string $key): bool {
    $hash = (string) $this->get('key_hash')->value;
    return $hash !== '' && (bool) $this->get('status')->value && hash_equals($hash, hash('sha256', $key));
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['label'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Name'))
      ->setRequired(TRUE)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 0]);

    $fields['url'] = BaseFieldDefinition::create('uri')
      ->setLabel(new TranslatableMarkup('Website URL'))
      ->setRequired(TRUE)
      ->setDisplayOptions('form', ['type' => 'uri', 'weight' => 1]);

    $fields['status'] = BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('Active'))
      ->setDefaultValue(TRUE)
      ->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 2]);

    $fields['key_hash'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Key hash'))
      ->setSetting('max_length', 64)
      ->setInternal(TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Added'));

    return $fields;
  }

}
