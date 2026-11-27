<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Access by the entity permission, never allowing deletion.
 */
class NoDeleteAccessHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    if ($operation === 'delete') {
      return AccessResult::forbidden('Ticket records cannot be deleted.');
    }
    return parent::checkAccess($entity, $operation, $account);
  }

}
