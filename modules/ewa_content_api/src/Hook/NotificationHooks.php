<?php

namespace Drupal\ewa_content_api\Hook;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\ewa_content_api\Applications;
use Drupal\ewa_content_api\CompanyNeeds;
use Drupal\webform\WebformSubmissionInterface;
use Drupal\ewa_content_api\Notifications;
use Drupal\ewa_content_api\TraineeProfile;
use Drupal\node\NodeInterface;
use Drupal\user\UserInterface;

/**
 * Sends the trainee / administrator e-mails (\Drupal\ewa_content_api\Notifications) when a
 * status changes, wherever it is changed: the Admin Dashboard, Drupal's own edit forms or the
 * trainee's dashboard. New accounts are e-mailed from the signup (RegisterApiController).
 */
class NotificationHooks {

  /**
   * Implements hook_ENTITY_TYPE_update() for users: account Status and completed registration.
   */
  #[Hook('user_update')]
  public function userUpdate(UserInterface $account): void {
    $original = self::original($account);
    if (!$original instanceof UserInterface || TraineeProfile::isAdmin($account)) {
      return;
    }
    if (!TraineeProfile::isComplete($original) && TraineeProfile::isComplete($account)) {
      Notifications::registrationCompleted($account);
    }
    $old = TraineeProfile::applicationStatus($original);
    $new = TraineeProfile::applicationStatus($account);
    if ($old !== $new) {
      Notifications::accountStatusChanged($account, $old, $new);
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_insert() for nodes: a new application (not the signup's first one).
   */
  #[Hook('node_insert')]
  public function nodeInsert(NodeInterface $node): void {
    if ($node->bundle() === Applications::BUNDLE && !Notifications::$quiet) {
      Notifications::applicationSubmitted($node);
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_update() for nodes: application Status and seat confirmation.
   */
  #[Hook('node_update')]
  public function nodeUpdate(NodeInterface $node): void {
    if ($node->bundle() !== Applications::BUNDLE) {
      return;
    }
    $original = self::original($node);
    if (!$original instanceof NodeInterface) {
      return;
    }
    $old = Applications::status($original);
    $new = Applications::status($node);
    if ($old !== $new) {
      Notifications::applicationStatusChanged($node, $old, $new);
    }
    if (!$original->get('field_seat_confirmed')->value && $node->get('field_seat_confirmed')->value) {
      Notifications::seatConfirmed($node);
    }
  }

  /**
   * Implements hook_rebuild(): the EWA e-mails use the HTML mailer (also on sites updated by FTP).
   */
  #[Hook('rebuild')]
  public function rebuild(): void {
    Notifications::useHtmlMailer();
    CompanyNeeds::ensureWebform();
  }

  /**
   * Implements hook_ENTITY_TYPE_insert() for webform submissions: Company Needs requests and
   * Contact form messages are e-mailed to the administrators (the company gets a confirmation).
   */
  #[Hook('webform_submission_insert')]
  public function webformSubmissionInsert(WebformSubmissionInterface $submission): void {
    match ($submission->getWebform()->id()) {
      CompanyNeeds::WEBFORM => Notifications::companyRequest($submission),
      'ewa_contact_us' => Notifications::contactMessage($submission),
      default => NULL,
    };
  }

  /** The entity as it was before this save. */
  protected static function original(EntityInterface $entity): ?EntityInterface {
    if (method_exists($entity, 'getOriginal')) {
      return $entity->getOriginal();
    }
    return $entity->original ?? NULL;
  }

}
