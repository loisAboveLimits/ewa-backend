<?php

namespace Drupal\ewa_trainee_fields\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;

/**
 * Only administrators may set a trainee's application Status (field_application_status:
 * Under Review / Approved / Rejected) — a trainee can't change their own status, for example
 * on their own Drupal account page. Viewing is unchanged.
 */
class StatusFieldAccessHooks {

  /**
   * Implements hook_entity_field_access().
   */
  #[Hook('entity_field_access')]
  public function entityFieldAccess(string $operation, FieldDefinitionInterface $field_definition, AccountInterface $account, ?FieldItemListInterface $items = NULL): AccessResultInterface {
    if ($field_definition->getName() === 'field_application_status' && $operation === 'edit') {
      return AccessResult::forbiddenIf(!$account->hasPermission('administer users'))->cachePerPermissions();
    }
    return AccessResult::neutral();
  }

}
