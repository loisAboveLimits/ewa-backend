<?php

namespace Drupal\ewa_content_api;

use Drupal\node\NodeInterface;
use Drupal\taxonomy\TermInterface;
use Drupal\user\UserInterface;

/**
 * Trainee applications: one "Application" node (content type created by ewa_trainee_fields)
 * per trainee and program, each with its own Status set by administrators:
 * Under Review / Approved (Accepted) / Not Accepted (Rejected), plus "Seat confirmed" (set by the
 * trainee from the dashboard once accepted) and an optional "Confirm seat by" date.
 *
 * Application nodes are unpublished: they are read through the API only.
 */
class Applications {

  public const BUNDLE = 'application';
  public const STATUSES = ['under_review', 'accepted', 'rejected'];

  /** TRUE when the "Application" content type exists (ewa_trainee_fields update 10003). */
  public static function available(): bool {
    return (bool) \Drupal::entityTypeManager()->getStorage('node_type')->load(self::BUNDLE);
  }

  /** The trainee's applications, newest first. */
  public static function forAccount(UserInterface $account): array {
    if (!self::available()) {
      return [];
    }
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', self::BUNDLE)
      ->condition('field_applicant', $account->id())
      ->sort('created', 'DESC')
      ->sort('nid', 'DESC')
      ->execute();
    return array_values($storage->loadMultiple($ids));
  }

  public static function status(NodeInterface $application): string {
    $value = $application->get('field_application_status')->isEmpty() ? '' : (string) $application->get('field_application_status')->value;
    return in_array($value, self::STATUSES, TRUE) ? $value : 'under_review';
  }

  /**
   * Applies the trainee to a program. An open (not rejected) application for the same program
   * is returned as it is; after a rejection a new application can be made.
   */
  public static function apply(UserInterface $account, NodeInterface $program, string $initialStatus = 'under_review'): NodeInterface {
    foreach (self::forAccount($account) as $existing) {
      if ((int) $existing->get('field_program')->target_id === (int) $program->id() && self::status($existing) !== 'rejected') {
        return $existing;
      }
    }
    $names = array_filter([
      $account->hasField('field_first_name') ? (string) $account->get('field_first_name')->value : '',
      $account->hasField('field_last_name') ? (string) $account->get('field_last_name')->value : '',
    ]);
    $who = $names ? implode(' ', $names) : (string) $account->getEmail();
    $program_title = (string) ($program->hasTranslation('en') ? $program->getTranslation('en') : $program)->label();

    $application = \Drupal::entityTypeManager()->getStorage('node')->create([
      'type' => self::BUNDLE,
      'langcode' => 'en',
      'title' => mb_substr($who . ' — ' . $program_title, 0, 255),
      'uid' => $account->id(),
      'status' => 0,
      'promote' => 0,
      'field_applicant' => $account->id(),
      'field_program' => $program->id(),
      'field_application_status' => in_array($initialStatus, self::STATUSES, TRUE) ? $initialStatus : 'under_review',
      'field_seat_confirmed' => FALSE,
    ]);
    $application->save();

    // keep the account's "Applied programs" list in step
    if ($account->hasField(TraineeProfile::APPLIED_FIELD)) {
      $current = array_map('intval', array_column($account->get(TraineeProfile::APPLIED_FIELD)->getValue(), 'target_id'));
      if (!in_array((int) $program->id(), $current, TRUE)) {
        $current[] = (int) $program->id();
        $account->set(TraineeProfile::APPLIED_FIELD, $current);
        $account->save();
      }
    }
    return $application;
  }

  /**
   * One status for the account, for the dashboard pages: "accepted" when an application was
   * accepted, "rejected" when every application was rejected, otherwise "under_review".
   */
  public static function overallStatus(UserInterface $account): string {
    if (!self::available()) {
      return TraineeProfile::applicationStatus($account);
    }
    $statuses = array_map([self::class, 'status'], self::forAccount($account));
    if (in_array('accepted', $statuses, TRUE)) {
      return 'accepted';
    }
    if ($statuses && !array_diff($statuses, ['rejected'])) {
      return 'rejected';
    }
    return 'under_review';
  }

  /** The application for the Next.js dashboard, in the given language. */
  public static function toArray(NodeInterface $application, string $langcode): array {
    $program = $application->get('field_program')->entity;
    $out = [
      'id' => (int) $application->id(),
      'status' => self::status($application),
      'submitted' => gmdate('Y-m-d\TH:i:s\Z', (int) $application->getCreatedTime()),
      'updated' => gmdate('Y-m-d\TH:i:s\Z', (int) $application->getChangedTime()),
      'seat_confirmed' => (bool) $application->get('field_seat_confirmed')->value,
      'confirm_by' => $application->get('field_confirm_by')->isEmpty() ? NULL : substr((string) $application->get('field_confirm_by')->value, 0, 10),
      'program' => NULL,
    ];
    if ($program instanceof NodeInterface) {
      $p = $program->hasTranslation($langcode) ? $program->getTranslation($langcode) : $program;
      $alias = \Drupal::service('path_alias.manager')->getAliasByPath('/node/' . $program->id(), 'en');
      $term = function (string $field) use ($p, $langcode): string {
        if (!$p->hasField($field) || $p->get($field)->isEmpty()) {
          return '';
        }
        $t = $p->get($field)->entity;
        if (!$t instanceof TermInterface) {
          return '';
        }
        return (string) ($t->hasTranslation($langcode) ? $t->getTranslation($langcode) : $t)->label();
      };
      $location = $p->hasField('field_location') ? trim(strip_tags((string) $p->get('field_location')->value)) : '';
      // "On-Site (Main Campus, Rabigh)" → "Main Campus"
      if (preg_match('/[(（]\s*([^,،)）]+)/u', $location, $m)) {
        $location = trim($m[1]);
      }
      $out['program'] = [
        'nid' => (int) $program->id(),
        'title' => (string) $p->label(),
        'slug' => str_starts_with($alias, '/programs/') ? substr($alias, strlen('/programs/')) : (string) $program->id(),
        'type' => $term('field_program_type'),
        'duration' => $term('field_duration'),
        'intake' => $p->hasField('field_next_intake') ? trim((string) $p->get('field_next_intake')->value) : '',
        'campus' => $location,
      ];
    }
    return $out;
  }

}
