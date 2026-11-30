<?php

namespace Drupal\ewa_content_api\Form;

use Drupal\Core\Controller\ControllerBase;
use Drupal\ewa_content_api\Notifications;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * /admin/config/system/ewa-notifications/preview/{key}/{lang}: one notification e-mail with
 * sample details, exactly as it is sent (administrators only).
 */
class NotificationPreviewController extends ControllerBase {

  public const SAMPLES = [
    'welcome' => 'Trainee: account created',
    'registration_complete' => 'Trainee: registration complete',
    'application_received' => 'Trainee: application received',
    'account_approved' => 'Trainee: account approved',
    'account_rejected' => 'Trainee: account not accepted',
    'application_accepted' => 'Trainee: application accepted',
    'application_rejected' => 'Trainee: application not accepted',
    'seat_confirmed' => 'Trainee: seat confirmed',
    'admin_new_registration' => 'Admin: new registration',
    'admin_ready' => 'Admin: registration ready for review',
    'admin_new_application' => 'Admin: new application',
    'admin_account_status' => 'Admin: account status changed',
    'admin_application_status' => 'Admin: application status changed',
    'admin_seat' => 'Admin: seat confirmed',
  ];

  public function preview(string $key, string $lang): Response {
    if (!isset(self::SAMPLES[$key])) {
      throw new NotFoundHttpException();
    }
    $lang = $lang === 'ar' ? 'ar' : 'en';
    $response = new Response(Notifications::render(self::sample($key, $lang), $lang));
    $response->headers->set('Content-Type', 'text/html; charset=UTF-8');
    $response->setPrivate();
    return $response;
  }

  /** The e-mail for $key with sample trainee and program details. */
  public static function sample(string $key, string $lang): array {
    $t = Notifications::t($lang);
    $ar = $lang === 'ar';
    $name = $ar ? 'سارة أحمد' : 'Sara Ahmed';
    $first = $ar ? 'سارة' : 'Sara';
    $program = $ar ? 'إدارة المرافق' : 'Facilities Management';
    $date = $ar ? '30 نوفمبر 2026' : '30 November 2026';
    $trainee = [[$t['name'], $name], [$t['email'], 'sara@example.com'], [$t['mobile'], '+966 512345678'], [$t['national_id'], '1234567890']];
    $app = [
      [$t['program'], $program],
      [$t['details'], $ar ? 'برامج الدبلوم - أكثر من 6 أشهر' : 'Diploma Programs - More than 6 months'],
      [$t['intake'], $ar ? '23 سبتمبر' : '23 September'],
      [$t['campus'], $ar ? 'الحرم الرئيسي' : 'Main Campus'],
      [$t['applied_on'], $date],
    ];
    $dashboard = [$t['open_dashboard'], Notifications::front('/portals/dashboard', $lang)];
    $admin = [$t['open_admin'], Notifications::front('/portals/admin/trainees/7', $lang)];
    $by = 'admin';

    return match ($key) {
      'welcome' => ['subject' => $t['welcome_subject'], 'badge' => [$t['badge_created'], 'teal'], 'title' => $t['welcome_title'], 'paragraphs' => [$t['welcome_text']], 'facts' => [[$t['email'], 'sara@example.com'], [$t['program'], $program]], 'button' => [$t['welcome_button'], Notifications::front('/login', $lang)]],
      'registration_complete' => ['subject' => $t['complete_subject'], 'badge' => [$t['badge_review'], 'outline'], 'title' => $t['complete_title'], 'paragraphs' => [sprintf($t['complete_text'], $first)], 'button' => $dashboard],
      'application_received' => ['subject' => sprintf($t['applied_subject'], $program), 'badge' => [$t['badge_review'], 'outline'], 'title' => $t['applied_title'], 'paragraphs' => [sprintf($t['applied_text'], $program)], 'facts' => $app, 'button' => $dashboard],
      'account_approved' => ['subject' => $t['acc_ok_subject'], 'badge' => [$t['status']['accepted'], 'teal'], 'title' => sprintf($t['acc_ok_title'], $first), 'paragraphs' => [$t['acc_ok_text']], 'button' => $dashboard],
      'account_rejected' => ['subject' => $t['acc_no_subject'], 'badge' => [$t['status']['rejected'], 'orange'], 'title' => sprintf($t['acc_no_title'], $first), 'paragraphs' => [$t['acc_no_text']], 'button' => [$t['contact_support'], Notifications::front('/contact', $lang)]],
      'application_accepted' => ['subject' => sprintf($t['app_ok_subject'], $program), 'badge' => [$t['accepted_badge'], 'teal'], 'title' => $t['app_ok_title'], 'paragraphs' => [sprintf($t['app_ok_text'], $program), sprintf($t['app_ok_by'], $ar ? '15 ديسمبر 2026' : '15 December 2026')], 'facts' => $app, 'button' => [$t['confirm_seat'], Notifications::front('/portals/dashboard', $lang)]],
      'application_rejected' => ['subject' => sprintf($t['app_no_subject'], $program), 'badge' => [$t['status']['rejected'], 'orange'], 'title' => $t['app_no_title'], 'paragraphs' => [sprintf($t['app_no_text'], $program)], 'button' => [$t['explore_programs'], Notifications::front('/programs', $lang)]],
      'seat_confirmed' => ['subject' => sprintf($t['seat_subject'], $program), 'badge' => [$t['badge_seat'], 'teal'], 'title' => $t['seat_title'], 'paragraphs' => [sprintf($t['seat_text'], $program)], 'facts' => $app, 'button' => $dashboard],
      'admin_new_registration' => ['subject' => sprintf($t['a_new_subject'], 'sara@example.com'), 'badge' => [$t['badge_new_registration'], 'orange'], 'title' => $t['a_new_title'], 'paragraphs' => [$t['a_new_text']], 'facts' => array_merge($trainee, [[$t['program'], $program], [$t['registered'], $date]]), 'button' => $admin],
      'admin_ready' => ['subject' => sprintf($t['a_complete_subject'], $name), 'badge' => [$t['badge_ready'], 'orange'], 'title' => $t['a_complete_title'], 'paragraphs' => [sprintf($t['a_complete_text'], $name)], 'facts' => array_merge($trainee, [[$t['programs'], $program]]), 'button' => $admin],
      'admin_new_application' => ['subject' => sprintf($t['a_applied_subject'], $program, $name), 'badge' => [$t['badge_new_application'], 'orange'], 'title' => $t['a_applied_title'], 'paragraphs' => [sprintf($t['a_applied_text'], $name, $program)], 'facts' => array_merge($trainee, $app), 'button' => $admin],
      'admin_account_status' => ['subject' => sprintf($t['a_acc_subject'], $t['status']['accepted'], $name), 'badge' => [$t['status']['accepted'], 'teal'], 'title' => $t['a_acc_title'], 'paragraphs' => [sprintf($t['a_acc_text'], $by, $name, $t['status']['accepted'])], 'facts' => array_merge($trainee, [[$t['status_label'], $t['status']['under_review'] . '  →  ' . $t['status']['accepted']], [$t['changed_by'], $by]]), 'button' => $admin],
      'admin_application_status' => ['subject' => sprintf($t['a_app_subject'], $t['status']['accepted'], $program, $name), 'badge' => [$t['status']['accepted'], 'teal'], 'title' => $t['a_app_title'], 'paragraphs' => [sprintf($t['a_app_text'], $by, $program, $name, $t['status']['accepted'])], 'facts' => array_merge($trainee, $app, [[$t['status_label'], $t['status']['under_review'] . '  →  ' . $t['status']['accepted']], [$t['changed_by'], $by]]), 'button' => $admin],
      'admin_seat' => ['subject' => sprintf($t['a_seat_subject'], $program, $name), 'badge' => [$t['badge_seat'], 'teal'], 'title' => $t['a_seat_title'], 'paragraphs' => [sprintf($t['a_seat_text'], $name, $program)], 'facts' => array_merge($trainee, $app), 'button' => $admin],
    };
  }

}
