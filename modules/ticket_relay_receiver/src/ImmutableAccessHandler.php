<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Entries that, once created, are neither changed nor deleted.
 */
final class ImmutableAccessHandler extends NoDeleteAccessHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    if ($operation === 'update') {
      return AccessResult::forbidden('The history cannot be changed.');
    }
    return parent::checkAccess($entity, $operation, $account);
  }

}
