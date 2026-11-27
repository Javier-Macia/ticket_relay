<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Url;
use Drupal\ticket_relay_receiver\Entity\Source;

/**
 * List of source websites. No deletion, to keep the record.
 */
final class SourceListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'label' => $this->t('Name'),
      'url' => $this->t('URL'),
      'status' => $this->t('Status'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    assert($entity instanceof Source);
    return [
      'label' => $entity->label(),
      'url' => $entity->get('url')->value,
      'status' => $entity->get('status')->value ? $this->t('Active') : $this->t('Disabled'),
    ] + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   */
  public function getOperations(EntityInterface $entity, ?CacheableMetadata $cacheability = NULL): array {
    $operations = parent::getOperations($entity, $cacheability);
    $operations['key'] = [
      'title' => $this->t('New key'),
      'url' => Url::fromRoute('ticket_relay_receiver.source_key', ['ticket_relay_source' => $entity->id()]),
      'weight' => 20,
    ];
    return $operations;
  }

}
