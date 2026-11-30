<?php

namespace Drupal\ewa_trainee_fields\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Runs the module's setup (ewa_trainee_fields_setup() in ewa_trainee_fields.install) on
 * "Clear all caches" (admin/config/development/performance) or drush cr. Sites updated by FTP,
 * where update.php or drush can't be used, get the Application content type, the account Status
 * on the user form and the Status column on People this way. Safe to run any number of times.
 */
class SetupHooks {

  /**
   * Implements hook_rebuild().
   */
  #[Hook('rebuild')]
  public function rebuild(): void {
    \Drupal::moduleHandler()->loadInclude('ewa_trainee_fields', 'install');
    try {
      ewa_trainee_fields_setup();
    }
    catch (\Throwable $e) {
      // never break the cache rebuild; the problem is in the log (Reports → Recent log messages)
      \Drupal::logger('ewa_trainee_fields')->error('Setup on cache rebuild failed: @message', ['@message' => $e->getMessage()]);
    }
  }

}
