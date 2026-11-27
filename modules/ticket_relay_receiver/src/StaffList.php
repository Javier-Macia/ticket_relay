<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver;

use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Active users who can handle tickets.
 */
final class StaffList {

  public function __construct(private readonly EntityTypeManagerInterface $entityTypeManager) {}

  /**
   * Names of those who can handle tickets, by user id.
   */
  public function options(): array {
    $options = [];
    foreach ($this->load() as $user) {
      $options[$user->id()] = $user->getDisplayName();
    }
    return $options;
  }

  /**
   * Accounts with the management permission, 100 at most.
   */
  private function load(): array {
    $storage = $this->entityTypeManager->getStorage('user');
    $roles = array_keys(array_filter(
      $this->entityTypeManager->getStorage('user_role')->loadMultiple(),
      static fn ($role): bool => $role->hasPermission('manage ticket relay tickets'),
    ));
    $query = $storage->getQuery()->accessCheck(FALSE)->condition('status', 1)->condition('uid', 0, '>');
    // No role filter when every authenticated user has the permission.
    if (!in_array('authenticated', $roles, TRUE)) {
      $group = $query->orConditionGroup()->condition('uid', 1);
      if ($roles) {
        $group->condition('roles', $roles, 'IN');
      }
      $query->condition($group);
    }
    return $storage->loadMultiple($query->range(0, 100)->execute());
  }

}
