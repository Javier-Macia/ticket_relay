<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ticket_relay\TicketPriority;
use Drupal\ticket_relay\TicketStatus;
use Drupal\ticket_relay\TicketType;
use Drupal\ticket_relay_receiver\NoDeleteAccessHandler;
use Drupal\ticket_relay_receiver\TicketViewsData;

/**
 * Ticket received from a source website.
 */
#[ContentEntityType(
  id: 'ticket_relay_ticket',
  label: new TranslatableMarkup('Relayed ticket'),
  entity_keys: ['id' => 'id', 'uuid' => 'uuid', 'label' => 'title'],
  handlers: [
    'access' => NoDeleteAccessHandler::class,
    'views_data' => TicketViewsData::class,
  ],
  links: ['canonical' => '/admin/content/ticket-relay-inbox/{ticket_relay_ticket}'],
  admin_permission: 'manage ticket relay tickets',
  base_table: 'ticket_relay_ticket',
)]
final class Ticket extends ContentEntityBase implements TicketInterface {

  use EntityChangedTrait;
  use TicketFieldsTrait;

  /**
   * Author of the change about to be saved: name and origin.
   *
   * @var array{0: string, 1: string}|null
   */
  protected ?array $actor = NULL;

  /**
   * {@inheritdoc}
   */
  public function getStatus(): TicketStatus {
    return TicketStatus::from((string) $this->get('status')->value);
  }

  /**
   * {@inheritdoc}
   */
  public function setStatus(TicketStatus $status): static {
    $this->set('status', $status->value);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getType(): TicketType {
    return TicketType::from((string) $this->get('type')->value);
  }

  /**
   * {@inheritdoc}
   */
  public function getPriority(): TicketPriority {
    return TicketPriority::from((string) $this->get('priority')->value);
  }

  /**
   * {@inheritdoc}
   */
  public function getWaitingSince(): ?int {
    return $this->get('waiting_since')->isEmpty() ? NULL : (int) $this->get('waiting_since')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function setActor(string $name, string $origin): static {
    $this->actor = [$name, $origin];
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function preSave(EntityStorageInterface $storage): void {
    parent::preSave($storage);
    // Resolving ends the wait; a later comment from the website restarts it.
    $original = $this->isNew() ? NULL : $this->getOriginal();
    $was_resolved = $original instanceof TicketInterface && $original->getStatus() === TicketStatus::Resolved;
    if ($this->getStatus() === TicketStatus::Resolved && !$was_resolved) {
      $this->set('waiting_since', NULL);
    }
  }

  /**
   * {@inheritdoc}
   *
   * Records every status change, wherever it comes from.
   */
  public function postSave(EntityStorageInterface $storage, $update = TRUE): void {
    parent::postSave($storage, $update);
    $original = $update ? $this->getOriginal() : NULL;
    if ($original instanceof TicketInterface && $original->getStatus() !== $this->getStatus()) {
      [$name, $origin] = $this->actor ?? [(string) \Drupal::currentUser()->getDisplayName(), 'receiver'];
      \Drupal::entityTypeManager()->getStorage('ticket_relay_activity')->create([
        'ticket' => $this->id(),
        'kind' => 'status',
        'from_status' => $original->getStatus()->value,
        'to_status' => $this->getStatus()->value,
        'author_name' => $name,
        'origin' => $origin,
      ])->save();
    }
    $this->actor = NULL;
  }

}
