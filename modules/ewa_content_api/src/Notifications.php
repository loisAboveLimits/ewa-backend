<?php

namespace Drupal\ewa_content_api;

use Drupal\Component\Utility\Html;
use Drupal\node\NodeInterface;
use Drupal\user\UserInterface;

/**
 * E-mail notifications for trainees and administrators, in the site's design (English / Arabic).
 *
 * Trainee: account created, registration completed, application received, account status
 * changed, application status changed, seat confirmed.
 * Administrators (every active Administrator + the extra addresses in the settings): new
 * registration, registration completed, new application, account / application status changed,
 * seat confirmed.
 *
 * Settings: Configuration → System → EWA notifications (config ewa_content_api.notifications).
 * Sent with hook_mail key "notification" (ewa_content_api.module) and the EWA HTML mailer.
 */
class Notifications {

  public const CONFIG = 'ewa_content_api.notifications';

  /** Set while the signup creates the first application (its e-mail is the welcome e-mail). */
  public static bool $quiet = FALSE;

  // ---------------------------------------------------------------- events

  /** Create your Account: welcome e-mail + "new registration" for administrators. */
  public static function accountCreated(UserInterface $account, ?NodeInterface $program = NULL): void {
    $programTitle = fn (string $lang) => $program ? self::label($program, $lang) : '';
    self::toTrainee($account, function (string $lang) use ($account, $programTitle) {
      $t = self::t($lang);
      $facts = [[$t['email'], $account->getEmail()]];
      if ($programTitle($lang)) {
        $facts[] = [$t['program'], $programTitle($lang)];
      }
      return [
        'subject' => $t['welcome_subject'],
        'badge' => [$t['badge_created'], 'teal'],
        'title' => $t['welcome_title'],
        'paragraphs' => [$t['welcome_text']],
        'facts' => $facts,
        'button' => [$t['welcome_button'], self::front('/login', $lang)],
      ];
    });
    self::toAdmins(function (string $lang) use ($account, $programTitle) {
      $t = self::t($lang);
      $facts = self::traineeFacts($account, $lang);
      $facts[] = [$t['program'], $programTitle($lang) ?: '—'];
      $facts[] = [$t['registered'], self::date($account->getCreatedTime(), $lang)];
      return [
        'subject' => sprintf($t['a_new_subject'], $account->getEmail()),
        'badge' => [$t['badge_new_registration'], 'orange'],
        'title' => $t['a_new_title'],
        'paragraphs' => [$t['a_new_text']],
        'facts' => $facts,
        'button' => [$t['open_admin'], self::front('/portals/admin/trainees/' . $account->id(), $lang)],
      ];
    });
  }

  /** The multi-step registration was completed: ready for the admissions team. */
  public static function registrationCompleted(UserInterface $account): void {
    self::toTrainee($account, function (string $lang) use ($account) {
      $t = self::t($lang);
      return [
        'subject' => $t['complete_subject'],
        'badge' => [$t['badge_review'], 'outline'],
        'title' => $t['complete_title'],
        'paragraphs' => [sprintf($t['complete_text'], self::firstName($account, $lang))],
        'button' => [$t['open_dashboard'], self::front('/portals/dashboard', $lang)],
      ];
    });
    self::toAdmins(function (string $lang) use ($account) {
      $t = self::t($lang);
      $facts = self::traineeFacts($account, $lang);
      $programs = array_map(fn ($a) => self::label($a->get('field_program')->entity, $lang), Applications::forAccount($account));
      $facts[] = [$t['programs'], $programs ? implode(', ', array_filter($programs)) : '—'];
      return [
        'subject' => sprintf($t['a_complete_subject'], self::fullName($account)),
        'badge' => [$t['badge_ready'], 'orange'],
        'title' => $t['a_complete_title'],
        'paragraphs' => [sprintf($t['a_complete_text'], self::fullName($account))],
        'facts' => $facts,
        'button' => [$t['open_admin'], self::front('/portals/admin/trainees/' . $account->id(), $lang)],
      ];
    });
  }

  /** A signed-in trainee applied to a program. */
  public static function applicationSubmitted(NodeInterface $application): void {
    $account = $application->get('field_applicant')->entity;
    if (!$account instanceof UserInterface) {
      return;
    }
    self::toTrainee($account, function (string $lang) use ($application) {
      $t = self::t($lang);
      $program = self::programLabel($application, $lang);
      return [
        'subject' => sprintf($t['applied_subject'], $program),
        'badge' => [$t['badge_review'], 'outline'],
        'title' => $t['applied_title'],
        'paragraphs' => [sprintf($t['applied_text'], $program)],
        'facts' => self::applicationFacts($application, $lang),
        'button' => [$t['open_dashboard'], self::front('/portals/dashboard', $lang)],
      ];
    });
    self::toAdmins(function (string $lang) use ($application, $account) {
      $t = self::t($lang);
      $program = self::programLabel($application, $lang);
      return [
        'subject' => sprintf($t['a_applied_subject'], $program, self::fullName($account)),
        'badge' => [$t['badge_new_application'], 'orange'],
        'title' => $t['a_applied_title'],
        'paragraphs' => [sprintf($t['a_applied_text'], self::fullName($account), $program)],
        'facts' => array_merge(self::traineeFacts($account, $lang), self::applicationFacts($application, $lang)),
        'button' => [$t['open_admin'], self::front('/portals/admin/trainees/' . $account->id(), $lang)],
      ];
    });
  }

  /** An administrator changed the account Status (dashboard access). */
  public static function accountStatusChanged(UserInterface $account, string $old, string $new): void {
    self::toTrainee($account, function (string $lang) use ($account, $new) {
      $t = self::t($lang);
      $name = self::firstName($account, $lang);
      return match ($new) {
        'accepted' => [
          'subject' => $t['acc_ok_subject'],
          'badge' => [$t['status']['accepted'], 'teal'],
          'title' => sprintf($t['acc_ok_title'], $name),
          'paragraphs' => [$t['acc_ok_text']],
          'button' => [$t['open_dashboard'], self::front('/portals/dashboard', $lang)],
        ],
        'rejected' => [
          'subject' => $t['acc_no_subject'],
          'badge' => [$t['status']['rejected'], 'orange'],
          'title' => sprintf($t['acc_no_title'], $name),
          'paragraphs' => [$t['acc_no_text']],
          'button' => [$t['contact_support'], self::front('/contact', $lang)],
        ],
        default => [
          'subject' => $t['acc_review_subject'],
          'badge' => [$t['status']['under_review'], 'outline'],
          'title' => $t['acc_review_title'],
          'paragraphs' => [$t['acc_review_text']],
          'button' => [$t['open_dashboard'], self::front('/portals/dashboard', $lang)],
        ],
      };
    });
    self::toAdmins(function (string $lang) use ($account, $old, $new) {
      $t = self::t($lang);
      $facts = self::traineeFacts($account, $lang);
      $facts[] = [$t['status_label'], $t['status'][$old] . '  →  ' . $t['status'][$new]];
      $facts[] = [$t['changed_by'], self::actor()];
      return [
        'subject' => sprintf($t['a_acc_subject'], $t['status'][$new], self::fullName($account)),
        'badge' => [$t['status'][$new], self::tone($new)],
        'title' => $t['a_acc_title'],
        'paragraphs' => [sprintf($t['a_acc_text'], self::actor(), self::fullName($account), $t['status'][$new])],
        'facts' => $facts,
        'button' => [$t['open_admin'], self::front('/portals/admin/trainees/' . $account->id(), $lang)],
      ];
    });
  }

  /** An administrator changed the Status of one application. */
  public static function applicationStatusChanged(NodeInterface $application, string $old, string $new): void {
    $account = $application->get('field_applicant')->entity;
    if (!$account instanceof UserInterface) {
      return;
    }
    self::toTrainee($account, function (string $lang) use ($application, $new) {
      $t = self::t($lang);
      $program = self::programLabel($application, $lang);
      $by = $application->get('field_confirm_by')->isEmpty() ? '' : self::date(strtotime((string) $application->get('field_confirm_by')->value), $lang);
      return match ($new) {
        'accepted' => [
          'subject' => sprintf($t['app_ok_subject'], $program),
          'badge' => [$t['accepted_badge'], 'teal'],
          'title' => $t['app_ok_title'],
          'paragraphs' => [sprintf($t['app_ok_text'], $program), $by ? sprintf($t['app_ok_by'], $by) : $t['app_ok_seat']],
          'facts' => self::applicationFacts($application, $lang),
          'button' => [$t['confirm_seat'], self::front('/portals/dashboard', $lang)],
        ],
        'rejected' => [
          'subject' => sprintf($t['app_no_subject'], $program),
          'badge' => [$t['status']['rejected'], 'orange'],
          'title' => $t['app_no_title'],
          'paragraphs' => [sprintf($t['app_no_text'], $program)],
          'button' => [$t['explore_programs'], self::front('/programs', $lang)],
        ],
        default => [
          'subject' => sprintf($t['app_review_subject'], $program),
          'badge' => [$t['status']['under_review'], 'outline'],
          'title' => $t['app_review_title'],
          'paragraphs' => [sprintf($t['app_review_text'], $program)],
          'button' => [$t['open_dashboard'], self::front('/portals/dashboard', $lang)],
        ],
      };
    });
    self::toAdmins(function (string $lang) use ($application, $account, $old, $new) {
      $t = self::t($lang);
      $program = self::programLabel($application, $lang);
      $facts = array_merge(self::traineeFacts($account, $lang), self::applicationFacts($application, $lang));
      $facts[] = [$t['status_label'], $t['status'][$old] . '  →  ' . $t['status'][$new]];
      $facts[] = [$t['changed_by'], self::actor()];
      return [
        'subject' => sprintf($t['a_app_subject'], $t['status'][$new], $program, self::fullName($account)),
        'badge' => [$t['status'][$new], self::tone($new)],
        'title' => $t['a_app_title'],
        'paragraphs' => [sprintf($t['a_app_text'], self::actor(), $program, self::fullName($account), $t['status'][$new])],
        'facts' => $facts,
        'button' => [$t['open_admin'], self::front('/portals/admin/trainees/' . $account->id(), $lang)],
      ];
    });
  }

  /** The trainee clicked "Confirm my seat". */
  public static function seatConfirmed(NodeInterface $application): void {
    $account = $application->get('field_applicant')->entity;
    if (!$account instanceof UserInterface) {
      return;
    }
    self::toTrainee($account, function (string $lang) use ($application) {
      $t = self::t($lang);
      $program = self::programLabel($application, $lang);
      return [
        'subject' => sprintf($t['seat_subject'], $program),
        'badge' => [$t['badge_seat'], 'teal'],
        'title' => $t['seat_title'],
        'paragraphs' => [sprintf($t['seat_text'], $program)],
        'facts' => self::applicationFacts($application, $lang),
        'button' => [$t['open_dashboard'], self::front('/portals/dashboard', $lang)],
      ];
    });
    self::toAdmins(function (string $lang) use ($application, $account) {
      $t = self::t($lang);
      $program = self::programLabel($application, $lang);
      return [
        'subject' => sprintf($t['a_seat_subject'], $program, self::fullName($account)),
        'badge' => [$t['badge_seat'], 'teal'],
        'title' => $t['a_seat_title'],
        'paragraphs' => [sprintf($t['a_seat_text'], self::fullName($account), $program)],
        'facts' => array_merge(self::traineeFacts($account, $lang), self::applicationFacts($application, $lang)),
        'button' => [$t['open_admin'], self::front('/portals/admin/trainees/' . $account->id(), $lang)],
      ];
    });
  }

  /** Company Needs request: confirmation to the company + the request to the administrators. */
  public static function companyRequest(\Drupal\webform\WebformSubmissionInterface $submission): void {
    if (!self::enabled()) {
      return;
    }
    $d = array_map(fn ($v) => is_array($v) ? implode(', ', $v) : (string) $v, $submission->getData());
    $facts = function (string $lang, bool $full) use ($d): array {
      $t = self::t($lang);
      $out = [[$t['company'], $d['company_name'] ?? '—'], [$t['sector'], CompanyNeeds::sectorLabel($d['sector'] ?? '', $lang)], [$t['city'], $d['city'] ?? '—']];
      if ($full) {
        if (!empty($d['cr_number'])) {
          $out[] = [$t['cr_number'], $d['cr_number']];
        }
        $out[] = [$t['contact'], trim(($d['contact_name'] ?? '') . ' · ' . ($d['job_title'] ?? ''), ' ·')];
        $out[] = [$t['email'], $d['email'] ?? '—'];
        $out[] = [$t['mobile'], $d['mobile'] ?? '—'];
      }
      foreach ((array) json_decode($d['specializations_json'] ?? '[]', TRUE) as $s) {
        if (is_array($s) && isset($s['key'])) {
          $out[] = [CompanyNeeds::specializationLabel((string) $s['key'], $lang), sprintf($t['men_women'], (int) ($s['men'] ?? 0), (int) ($s['women'] ?? 0))];
        }
      }
      $out[] = [$t['total_trainees'], sprintf($t['trainees_cohorts'], (int) ($d['total_trainees'] ?? 0), (int) ($d['cohorts'] ?? 0))];
      if (!empty($d['start_date'])) {
        $out[] = [$t['start_date'], self::date(strtotime($d['start_date']), $lang)];
      }
      if ($full && !empty($d['notes'])) {
        $out[] = [$t['notes'], $d['notes']];
      }
      return $out;
    };
    // the company, in the language of the page it used
    if (!empty($d['email']) && filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
      $lang = self::lang($submission->language()->getId());
      $t = self::t($lang);
      self::send($d['email'], $lang, [
        'subject' => $t['cn_subject'],
        'badge' => [$t['badge_received'], 'teal'],
        'title' => sprintf($t['cn_title'], $d['contact_name'] ?? ''),
        'paragraphs' => [sprintf($t['cn_text'], $d['company_name'] ?? '')],
        'facts' => $facts($lang, FALSE),
        'button' => [$t['explore_programs'], self::front('/programs', $lang)],
      ]);
    }
    self::toAdmins(function (string $lang) use ($d, $facts, $submission) {
      $t = self::t($lang);
      return [
        'subject' => sprintf($t['a_cn_subject'], $d['company_name'] ?? '', (int) ($d['total_trainees'] ?? 0)),
        'badge' => [$t['badge_company'], 'orange'],
        'title' => $t['a_cn_title'],
        'paragraphs' => [sprintf($t['a_cn_text'], $d['company_name'] ?? '', (int) ($d['total_trainees'] ?? 0))],
        'facts' => $facts($lang, TRUE),
        'button' => [$t['open_admin'], self::front('/portals/admin/company-needs?q=' . rawurlencode($d['company_name'] ?? ''), $lang)],
      ];
    });
  }

  /** Contact form message: forwarded to the administrators. */
  public static function contactMessage(\Drupal\webform\WebformSubmissionInterface $submission): void {
    $d = array_map(fn ($v) => is_array($v) ? implode(', ', $v) : (string) $v, $submission->getData());
    $name = trim(($d['first_name'] ?? '') . ' ' . ($d['last_name'] ?? ''));
    $topic = '';
    $element = $submission->getWebform()->getElementDecoded('sponsorship');
    if ($element && !empty($d['sponsorship'])) {
      $topic = (string) ($element['#options'][$d['sponsorship']] ?? $d['sponsorship']);
    }
    self::toAdmins(function (string $lang) use ($d, $name, $topic) {
      $t = self::t($lang);
      $facts = [[$t['name'], $name ?: '—'], [$t['email'], $d['email'] ?? '—']];
      if (!empty($d['telephone_mobile'])) {
        $facts[] = [$t['mobile'], $d['telephone_mobile']];
      }
      if ($topic !== '') {
        $facts[] = [$t['topic'], $topic];
      }
      return [
        'subject' => sprintf($t['a_contact_subject'], $name ?: ($d['email'] ?? '')),
        'badge' => [$t['badge_message'], 'orange'],
        'title' => $t['a_contact_title'],
        'paragraphs' => array_filter([$d['comments'] ?? '']),
        'facts' => $facts,
        'button' => [$t['open_admin'], self::front('/portals/admin/messages', $lang)],
      ];
    });
  }

  // ---------------------------------------------------------------- sending

  /** @param callable(string $lang): array $build */
  protected static function toTrainee(UserInterface $account, callable $build): void {
    if (!self::enabled() || !$account->getEmail() || !$account->isActive() && $account->id()) {
      return;
    }
    $lang = self::lang($account->getPreferredLangcode());
    self::send($account->getEmail(), $lang, $build($lang));
  }

  /** @param callable(string $lang): array $build */
  protected static function toAdmins(callable $build): void {
    if (!self::enabled()) {
      return;
    }
    foreach (self::adminRecipients() as $mail => $lang) {
      self::send($mail, $lang, $build($lang));
    }
  }

  /** E-mail address => language: active administrators (when enabled) + the extra addresses. */
  public static function adminRecipients(): array {
    $config = \Drupal::config(self::CONFIG);
    $out = [];
    if ($config->get('notify_admin_role') ?? TRUE) {
      $users = \Drupal::entityTypeManager()->getStorage('user');
      $ids = $users->getQuery()->accessCheck(FALSE)->condition('status', 1)->condition('roles', 'administrator')->execute();
      foreach ($users->loadMultiple($ids) as $admin) {
        if ($admin->getEmail()) {
          $out[strtolower($admin->getEmail())] = self::lang($admin->getPreferredLangcode());
        }
      }
    }
    foreach (preg_split('/[\s,;]+/', (string) $config->get('admin_emails')) as $mail) {
      $mail = strtolower(trim($mail));
      if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL) && !isset($out[$mail])) {
        $out[$mail] = 'en';
      }
    }
    return $out;
  }

  protected static function send(string $to, string $lang, array $email): void {
    try {
      \Drupal::service('plugin.manager.mail')->mail('ewa_content_api', 'notification', $to, $lang, [
        'subject' => $email['subject'],
        'html' => self::render($email, $lang),
      ]);
    }
    catch (\Throwable $e) {
      // an e-mail problem must never stop a registration, an application or a status change
      \Drupal::logger('ewa_content_api')->error('Notification e-mail to @to failed: @message', ['@to' => $to, '@message' => $e->getMessage()]);
    }
  }

  /** Sends this module's e-mails with the EWA HTML mailer (system.mail interface). */
  public static function useHtmlMailer(): void {
    $config = \Drupal::configFactory()->getEditable('system.mail');
    if ($config->get('interface.ewa_content_api') !== 'ewa_html_mail') {
      $config->set('interface.ewa_content_api', 'ewa_html_mail')->save();
    }
  }

  public static function enabled(): bool {
    return (bool) (\Drupal::config(self::CONFIG)->get('enabled') ?? TRUE);
  }

  // ---------------------------------------------------------------- template

  /**
   * The e-mail in the site's design: teal header with the EWA logo, a status pill, title,
   * text, a light-teal details card, an orange button and the academy's contact details.
   * $email: subject, badge [text, teal|orange|outline], title, paragraphs[], facts[[label, value]], button [label, url].
   */
  public static function render(array $email, string $lang): string {
    $t = self::t($lang);
    $rtl = $lang === 'ar';
    $dir = $rtl ? 'rtl' : 'ltr';
    $align = $rtl ? 'right' : 'left';
    $font = $rtl ? "Tahoma, 'Segoe UI', Arial, sans-serif" : "'Century Gothic', 'Segoe UI', Arial, sans-serif";
    $e = fn ($v) => Html::escape((string) $v);
    $teal = '#14989A';
    $orange = '#EE7A52';

    // status pill
    $badge = '';
    if (!empty($email['badge'])) {
      [$text, $tone] = $email['badge'];
      $style = match ($tone) {
        'orange' => "background:$orange;color:#ffffff;border:2px solid $orange;",
        'outline' => "background:#ffffff;color:$teal;border:2px solid $teal;",
        default => "background:$teal;color:#ffffff;border:2px solid $teal;",
      };
      $badge = '<tr><td style="padding:0 0 18px 0;" align="' . $align . '"><span style="display:inline-block;' . $style . 'border-radius:999px;padding:7px 16px;font-size:13px;font-weight:bold;line-height:1;">' . $e($text) . '</span></td></tr>';
    }

    $paragraphs = '';
    foreach ($email['paragraphs'] ?? [] as $p) {
      $paragraphs .= '<p style="margin:0 0 14px 0;font-size:16px;line-height:1.65;color:' . $teal . ';">' . $e($p) . '</p>';
    }

    // details card: square top-start / bottom-end corners like the site's cards
    $facts = '';
    if (!empty($email['facts'])) {
      $rows = '';
      foreach ($email['facts'] as [$label, $value]) {
        $rows .= '<tr>'
          . '<td style="padding:7px 0;font-size:13px;color:#3D8E90;vertical-align:top;width:38%;" align="' . $align . '">' . $e($label) . '</td>'
          . '<td style="padding:7px 0;font-size:14px;font-weight:bold;color:' . $teal . ';vertical-align:top;word-break:break-word;" align="' . $align . '">' . $e($value) . '</td>'
          . '</tr>';
      }
      $radius = $rtl ? 'border-radius:28px 0 28px 0;' : 'border-radius:0 28px 0 28px;';
      $facts = '<tr><td style="padding:8px 0 6px 0;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#C8ECEA;' . $radius . '"><tr><td style="padding:18px 22px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rows . '</table></td></tr></table></td></tr>';
    }

    $button = '';
    if (!empty($email['button'][1])) {
      [$label, $url] = $email['button'];
      $button = '<tr><td style="padding:26px 0 6px 0;" align="' . $align . '"><a href="' . $e($url) . '" style="display:inline-block;background:' . $orange . ';color:#ffffff;text-decoration:none;font-weight:bold;font-size:16px;line-height:1;padding:15px 30px;border-radius:999px;">' . $e($label) . '</a></td></tr>';
    }

    $logo = self::logoUrl();
    $home = self::front('/', $lang);
    $logoImg = '<img src="' . $e($logo) . '" width="200" height="44" alt="' . $e($t['academy']) . '" style="display:block;border:0;width:200px;height:auto;max-width:200px;">';
    $logoBlock = $home ? '<a href="' . $e($home) . '" style="text-decoration:none;">' . $logoImg . '</a>' : $logoImg;
    $headerRadius = $rtl ? 'border-radius:0 0 0 48px;' : 'border-radius:0 0 48px 0;';

    return '<!DOCTYPE html><html lang="' . $lang . '" dir="' . $dir . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light only"><meta name="supported-color-schemes" content="light"><title>' . $e($email['subject']) . '</title></head>'
      . '<body style="margin:0;padding:0;background:#EEF7F6;font-family:' . $font . ';" dir="' . $dir . '">'
      . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;">' . $e($email['title'] ?? '') . '</div>'
      . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#EEF7F6;"><tr><td align="center" style="padding:28px 12px;">'
      . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:24px;overflow:hidden;" dir="' . $dir . '">'
      // header
      . '<tr><td style="background:' . $teal . ';padding:26px 32px 30px 32px;' . $headerRadius . '" align="' . $align . '">' . $logoBlock . '</td></tr>'
      // body
      . '<tr><td style="padding:34px 32px 30px 32px;" align="' . $align . '"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="' . $dir . '">'
      . $badge
      . '<tr><td style="padding:0 0 16px 0;font-size:26px;line-height:1.3;font-weight:bold;color:' . $teal . ';" align="' . $align . '">' . $e($email['title'] ?? '') . '</td></tr>'
      . '<tr><td align="' . $align . '">' . $paragraphs . '</td></tr>'
      . $facts
      . $button
      . '</table></td></tr>'
      // footer
      . '<tr><td style="background:#E7F5F4;padding:22px 32px;" align="' . $align . '">'
      . '<p style="margin:0 0 6px 0;font-size:14px;font-weight:bold;color:' . $teal . ';">' . $e($t['academy']) . '</p>'
      . '<p style="margin:0 0 10px 0;font-size:12px;line-height:1.6;color:#3D8E90;">' . $e($t['address']) . '<br><span dir="ltr">+966 12 422 2322</span> · <a href="mailto:info@ewa.edu.sa" style="color:#3D8E90;">info@ewa.edu.sa</a></p>'
      . '<p style="margin:0;font-size:11px;line-height:1.5;color:#6BAFB1;">' . $e($t['automatic']) . '</p>'
      . '</td></tr>'
      . '</table></td></tr></table></body></html>';
  }

  // ---------------------------------------------------------------- helpers

  /** A page of the Next.js site, in the e-mail's language ("" when the website address isn't set). */
  public static function front(string $path, string $lang): string {
    $base = rtrim((string) \Drupal::config(self::CONFIG)->get('frontend_url'), '/');
    if ($base === '') {
      return '';
    }
    $prefix = $lang === 'ar' ? '/ar' : '';
    return $base . $prefix . ($path === '/' ? ($prefix ? '' : '/') : $path);
  }

  public static function logoUrl(): string {
    $path = \Drupal::service('extension.list.module')->getPath('ewa_content_api') . '/images/email-logo.png';
    $base = rtrim((string) \Drupal::config(self::CONFIG)->get('backend_url'), '/');
    if ($base !== '') {
      return $base . '/' . $path;
    }
    return \Drupal::service('file_url_generator')->generateAbsoluteString($path);
  }

  protected static function lang(?string $lang): string {
    return $lang === 'ar' ? 'ar' : 'en';
  }

  protected static function tone(string $status): string {
    return $status === 'accepted' ? 'teal' : ($status === 'rejected' ? 'orange' : 'outline');
  }

  /** The administrator making the change (empty in drush / automatic changes). */
  protected static function actor(): string {
    $user = \Drupal::currentUser();
    return $user->isAuthenticated() ? (string) $user->getDisplayName() : 'Drupal';
  }

  protected static function value(UserInterface $account, string $field): string {
    return $account->hasField($field) ? trim((string) $account->get($field)->value) : '';
  }

  public static function fullName(UserInterface $account): string {
    $name = trim(self::value($account, 'field_first_name') . ' ' . self::value($account, 'field_last_name'));
    return $name !== '' ? $name : (string) $account->getEmail();
  }

  protected static function firstName(UserInterface $account, string $lang): string {
    $name = self::value($account, 'field_first_name');
    return $name !== '' ? $name : self::t($lang)['trainee'];
  }

  protected static function traineeFacts(UserInterface $account, string $lang): array {
    $t = self::t($lang);
    $facts = [[$t['name'], self::fullName($account)], [$t['email'], (string) $account->getEmail()]];
    if ($mobile = self::value($account, 'field_mobile')) {
      $facts[] = [$t['mobile'], '+966 ' . $mobile];
    }
    if ($id = self::value($account, 'field_national_id')) {
      $facts[] = [$t['national_id'], $id];
    }
    return $facts;
  }

  protected static function applicationFacts(NodeInterface $application, string $lang): array {
    $t = self::t($lang);
    $a = Applications::toArray($application, $lang);
    $facts = [[$t['program'], $a['program']['title'] ?? '—']];
    $meta = array_filter([$a['program']['type'] ?? '', $a['program']['duration'] ?? '']);
    if ($meta) {
      $facts[] = [$t['details'], implode(' - ', $meta)];
    }
    if (!empty($a['program']['intake'])) {
      $facts[] = [$t['intake'], $a['program']['intake']];
    }
    if (!empty($a['program']['campus'])) {
      $facts[] = [$t['campus'], $a['program']['campus']];
    }
    $facts[] = [$t['applied_on'], self::date($application->getCreatedTime(), $lang)];
    return $facts;
  }

  protected static function programLabel(NodeInterface $application, string $lang): string {
    $program = $application->get('field_program')->entity;
    return $program instanceof NodeInterface ? self::label($program, $lang) : '—';
  }

  protected static function label($entity, string $lang): string {
    if (!$entity instanceof NodeInterface) {
      return '';
    }
    return (string) ($entity->hasTranslation($lang) ? $entity->getTranslation($lang) : $entity)->label();
  }

  protected static function date(int|false|null $timestamp, string $lang): string {
    if (!$timestamp) {
      return '—';
    }
    if (class_exists(\IntlDateFormatter::class)) {
      $formatter = new \IntlDateFormatter($lang === 'ar' ? 'ar-SA-u-ca-gregory-nu-latn' : 'en-GB', \IntlDateFormatter::LONG, \IntlDateFormatter::NONE, 'Asia/Riyadh', \IntlDateFormatter::GREGORIAN);
      $out = $formatter->format($timestamp);
      if ($out) {
        return $out;
      }
    }
    return date('j F Y', $timestamp);
  }

  // ---------------------------------------------------------------- texts

  public static function t(string $lang): array {
    $en = [
      'academy' => 'Energy & Water Academy',
      'address' => '303, Al-Naeem, Rabigh 25754, Saudi Arabia',
      'automatic' => 'This is an automatic message from the EWA website. Please don\'t reply to it; for questions, write to info@ewa.edu.sa.',
      'trainee' => 'trainee',
      'name' => 'Name', 'email' => 'E-mail', 'mobile' => 'Mobile', 'national_id' => 'National ID / Iqama',
      'program' => 'Program', 'programs' => 'Applied programs', 'details' => 'Details', 'intake' => 'Next intake', 'campus' => 'Campus',
      'applied_on' => 'Applied on', 'registered' => 'Registered', 'status_label' => 'Status', 'changed_by' => 'Changed by',
      'status' => ['under_review' => 'Under Review', 'accepted' => 'Approved', 'rejected' => 'Not Accepted'],
      'accepted_badge' => 'Accepted',
      'badge_created' => 'Account created', 'badge_review' => 'Under Review', 'badge_new_registration' => 'New registration',
      'badge_ready' => 'Ready for review', 'badge_new_application' => 'New application', 'badge_seat' => 'Seat confirmed',
      'open_dashboard' => 'Go to my dashboard', 'open_admin' => 'Open in the Admin Dashboard', 'contact_support' => 'Contact support',
      'confirm_seat' => 'Confirm my seat', 'explore_programs' => 'Explore our programs',
      // trainee
      'welcome_subject' => 'Welcome to EWA, your account is ready',
      'welcome_title' => 'Welcome to the Energy & Water Academy',
      'welcome_text' => 'Thank you for creating your account. The next step is to sign in and complete your registration with your personal and academic details. Once it\'s complete, our admissions team will review it.',
      'welcome_button' => 'Sign in and complete my registration',
      'complete_subject' => 'We\'ve received your registration',
      'complete_title' => 'Your registration is complete',
      'complete_text' => 'Thank you, %s. Our admissions team is now reviewing your details. We\'ll e-mail you as soon as there\'s a decision, and you can always follow it on your dashboard.',
      'applied_subject' => 'Application received: %s',
      'applied_title' => 'We\'ve received your application',
      'applied_text' => 'Thank you for applying to %s. Our admissions team will review your application and we\'ll e-mail you the decision.',
      'acc_ok_subject' => 'Your EWA account has been approved',
      'acc_ok_title' => 'Welcome aboard, %s!',
      'acc_ok_text' => 'Great news: your account has been approved. Your dashboard is now open, where you can follow your applications, confirm your seats and find everything you need for your training.',
      'acc_no_subject' => 'An update on your EWA account',
      'acc_no_title' => 'We\'re sorry, %s',
      'acc_no_text' => 'After careful review, we\'re unable to approve your account at this time. This doesn\'t have to be the end of your journey with us: our support team will be happy to explain the decision and help you with your next steps.',
      'acc_review_subject' => 'Your EWA account is under review',
      'acc_review_title' => 'Your account is under review',
      'acc_review_text' => 'Your account is being reviewed by our admissions team. We\'ll e-mail you as soon as there\'s a decision.',
      'app_ok_subject' => 'Congratulations! You\'ve been accepted: %s',
      'app_ok_title' => 'Congratulations, you\'ve been accepted!',
      'app_ok_text' => 'We\'re delighted to tell you that your application to %s has been accepted.',
      'app_ok_by' => 'Please confirm your seat on your dashboard before %s.',
      'app_ok_seat' => 'Please confirm your seat on your dashboard.',
      'app_no_subject' => 'An update on your application: %s',
      'app_no_title' => 'Thank you for your interest',
      'app_no_text' => 'Thank you for applying to %s. This time we could not offer you a place. You\'re very welcome to apply to our other programs.',
      'app_review_subject' => 'Your application is under review: %s',
      'app_review_title' => 'Your application is under review',
      'app_review_text' => 'Your application to %s is being reviewed by our admissions team. We\'ll e-mail you as soon as there\'s a decision.',
      'seat_subject' => 'Seat confirmed: %s',
      'seat_title' => 'Your seat is confirmed',
      'seat_text' => 'Thank you for confirming your seat in %s. We look forward to welcoming you at the academy!',
      // administrators
      'a_new_subject' => 'New registration: %s',
      'a_new_title' => 'A new trainee created an account',
      'a_new_text' => 'They still need to sign in and complete their registration before you can review it. You\'ll get another e-mail when it\'s ready.',
      'a_complete_subject' => 'Ready for review: %s',
      'a_complete_title' => 'A registration is ready for review',
      'a_complete_text' => '%s has completed their registration. Please review their details and set their account status.',
      'a_applied_subject' => 'New application: %s (%s)',
      'a_applied_title' => 'A new course application',
      'a_applied_text' => '%s applied to %s. The application is Under Review until you approve or reject it.',
      'a_acc_subject' => 'Account %s: %s',
      'a_acc_title' => 'An account status was changed',
      'a_acc_text' => '%s set the account status of %s to %s.',
      'a_app_subject' => 'Application %s: %s (%s)',
      'a_app_title' => 'An application status was changed',
      'a_app_text' => 'Changed by %1$s: the application of %3$s to %2$s is now %4$s.',
      'a_seat_subject' => 'Seat confirmed: %s (%s)',
      'a_seat_title' => 'A trainee confirmed their seat',
      'a_seat_text' => '%s confirmed their seat in %s.',
      // company needs + contact form
      'company' => 'Company', 'sector' => 'Sector', 'city' => 'City', 'cr_number' => 'Commercial registration', 'contact' => 'Contact person',
      'total_trainees' => 'Total trainees', 'start_date' => 'Preferred start', 'notes' => 'Notes', 'topic' => 'Topic',
      'men_women' => 'Men %d · Women %d', 'trainees_cohorts' => '%d trainees (%d cohorts)',
      'badge_received' => 'Request received', 'badge_company' => 'Company needs', 'badge_message' => 'New message',
      'cn_subject' => 'We\'ve received your request: Energy & Water Academy',
      'cn_title' => 'Thank you, %s',
      'cn_text' => 'We\'ve received the training needs of %s. Our partnerships team will review them and contact you soon to design the right program for your company.',
      'a_cn_subject' => 'Company needs: %s (%d trainees)',
      'a_cn_title' => 'A new company needs request',
      'a_cn_text' => '%s asked for %d trainees. Please contact them to plan the program.',
      'a_contact_subject' => 'New contact message: %s',
      'a_contact_title' => 'A new message from the contact form',
    ];
    if ($lang !== 'ar') {
      return $en;
    }
    return [
      'academy' => 'أكاديمية الطاقة والمياه',
      'address' => '303، حي النعيم، رابغ 25754، المملكة العربية السعودية',
      'automatic' => 'هذه رسالة تلقائية من موقع الأكاديمية، يرجى عدم الرد عليها. للاستفسارات راسلنا على info@ewa.edu.sa.',
      'trainee' => 'عزيزنا المتدرب',
      'name' => 'الاسم', 'email' => 'البريد الإلكتروني', 'mobile' => 'الجوال', 'national_id' => 'رقم الهوية / الإقامة',
      'program' => 'البرنامج', 'programs' => 'البرامج المتقدَّم إليها', 'details' => 'التفاصيل', 'intake' => 'الدفعة القادمة', 'campus' => 'الحرم',
      'applied_on' => 'تاريخ التقديم', 'registered' => 'تاريخ التسجيل', 'status_label' => 'الحالة', 'changed_by' => 'بواسطة',
      'status' => ['under_review' => 'قيد المراجعة', 'accepted' => 'مقبول', 'rejected' => 'غير مقبول'],
      'accepted_badge' => 'مقبول',
      'badge_created' => 'تم إنشاء الحساب', 'badge_review' => 'قيد المراجعة', 'badge_new_registration' => 'تسجيل جديد',
      'badge_ready' => 'جاهز للمراجعة', 'badge_new_application' => 'طلب جديد', 'badge_seat' => 'تم تأكيد المقعد',
      'open_dashboard' => 'الذهاب إلى لوحتي', 'open_admin' => 'فتح في لوحة تحكم المشرف', 'contact_support' => 'تواصل مع الدعم',
      'confirm_seat' => 'تأكيد مقعدي', 'explore_programs' => 'تصفّح برامجنا',
      'welcome_subject' => 'مرحبًا بك في الأكاديمية، حسابك جاهز',
      'welcome_title' => 'مرحبًا بك في أكاديمية الطاقة والمياه',
      'welcome_text' => 'شكرًا لإنشاء حسابك. الخطوة التالية هي تسجيل الدخول وإكمال تسجيلك ببياناتك الشخصية والأكاديمية، وبعد اكتماله سيراجعه فريق القبول.',
      'welcome_button' => 'تسجيل الدخول وإكمال التسجيل',
      'complete_subject' => 'استلمنا تسجيلك',
      'complete_title' => 'اكتمل تسجيلك',
      'complete_text' => 'شكرًا لك يا %s. يراجع فريق القبول بياناتك الآن، وسنراسلك فور صدور القرار، ويمكنك متابعته دائمًا من لوحتك.',
      'applied_subject' => 'استلمنا طلبك: %s',
      'applied_title' => 'استلمنا طلبك',
      'applied_text' => 'شكرًا لتقديمك على برنامج %s. سيراجع فريق القبول طلبك وسنراسلك بالقرار.',
      'acc_ok_subject' => 'تمت الموافقة على حسابك في الأكاديمية',
      'acc_ok_title' => 'أهلًا بك معنا يا %s!',
      'acc_ok_text' => 'خبر سار: تمت الموافقة على حسابك، ولوحتك مفتوحة الآن لمتابعة طلباتك وتأكيد مقاعدك والعثور على كل ما تحتاجه لتدريبك.',
      'acc_no_subject' => 'تحديث بخصوص حسابك في الأكاديمية',
      'acc_no_title' => 'نأسف يا %s',
      'acc_no_text' => 'بعد المراجعة الدقيقة، لا يمكننا الموافقة على حسابك في الوقت الحالي. ولا يعني ذلك نهاية رحلتك معنا؛ فريق الدعم سيسعده توضيح القرار ومساعدتك في خطواتك القادمة.',
      'acc_review_subject' => 'حسابك في الأكاديمية قيد المراجعة',
      'acc_review_title' => 'حسابك قيد المراجعة',
      'acc_review_text' => 'يراجع فريق القبول حسابك الآن، وسنراسلك فور صدور القرار.',
      'app_ok_subject' => 'تهانينا! تم قبولك في %s',
      'app_ok_title' => 'تهانينا، تم قبولك!',
      'app_ok_text' => 'يسعدنا إبلاغك بقبول طلبك في برنامج %s.',
      'app_ok_by' => 'يرجى تأكيد مقعدك من لوحتك قبل %s.',
      'app_ok_seat' => 'يرجى تأكيد مقعدك من لوحتك.',
      'app_no_subject' => 'تحديث بخصوص طلبك: %s',
      'app_no_title' => 'شكرًا لاهتمامك',
      'app_no_text' => 'شكرًا لتقديمك على برنامج %s. لم نتمكن هذه المرة من تقديم مقعد لك، ونرحب بتقديمك على برامجنا الأخرى.',
      'app_review_subject' => 'طلبك قيد المراجعة: %s',
      'app_review_title' => 'طلبك قيد المراجعة',
      'app_review_text' => 'يراجع فريق القبول طلبك في برنامج %s، وسنراسلك فور صدور القرار.',
      'seat_subject' => 'تم تأكيد مقعدك: %s',
      'seat_title' => 'تم تأكيد مقعدك',
      'seat_text' => 'شكرًا لتأكيد مقعدك في برنامج %s. نتطلع لاستقبالك في الأكاديمية!',
      'a_new_subject' => 'تسجيل جديد: %s',
      'a_new_title' => 'أنشأ متدرب جديد حسابًا',
      'a_new_text' => 'لا يزال عليه تسجيل الدخول وإكمال تسجيله قبل أن تتمكن من مراجعته، وستصلك رسالة أخرى عندما يصبح جاهزًا.',
      'a_complete_subject' => 'جاهز للمراجعة: %s',
      'a_complete_title' => 'تسجيل جاهز للمراجعة',
      'a_complete_text' => 'أكمل %s تسجيله. يرجى مراجعة بياناته وتحديد حالة حسابه.',
      'a_applied_subject' => 'طلب جديد: %s (%s)',
      'a_applied_title' => 'طلب تقديم جديد على برنامج',
      'a_applied_text' => 'تقدّم %s على برنامج %s، ويبقى الطلب قيد المراجعة حتى تقبله أو ترفضه.',
      'a_acc_subject' => 'حساب %s: %s',
      'a_acc_title' => 'تم تغيير حالة حساب',
      'a_acc_text' => 'غيّر %s حالة حساب %s إلى %s.',
      'a_app_subject' => 'طلب %s: %s (%s)',
      'a_app_title' => 'تم تغيير حالة طلب',
      'a_app_text' => 'غيّر %1$s حالة طلب %3$s في برنامج %2$s إلى %4$s.',
      'a_seat_subject' => 'تم تأكيد مقعد: %s (%s)',
      'a_seat_title' => 'أكّد متدرب مقعده',
      'a_seat_text' => 'أكّد %s مقعده في برنامج %s.',
      'company' => 'الشركة', 'sector' => 'القطاع', 'city' => 'المدينة', 'cr_number' => 'السجل التجاري', 'contact' => 'المسؤول',
      'total_trainees' => 'إجمالي المتدربين', 'start_date' => 'موعد البدء المفضّل', 'notes' => 'ملاحظات', 'topic' => 'الموضوع',
      'men_women' => 'ذكور %d · إناث %d', 'trainees_cohorts' => '%d متدربًا (%d دفعات)',
      'badge_received' => 'تم استلام الطلب', 'badge_company' => 'احتياج شركة', 'badge_message' => 'رسالة جديدة',
      'cn_subject' => 'استلمنا طلبكم - أكاديمية الطاقة والمياه',
      'cn_title' => 'شكرًا لك يا %s',
      'cn_text' => 'استلمنا احتياج %s من الكوادر الفنية، وسيراجعه فريق الشراكات ويتواصل معكم قريبًا لتصميم البرنامج المناسب لشركتكم.',
      'a_cn_subject' => 'احتياج شركة: %s (%d متدربًا)',
      'a_cn_title' => 'طلب احتياج جديد من شركة',
      'a_cn_text' => 'طلبت %s عدد %d متدربًا. يرجى التواصل معهم لتخطيط البرنامج.',
      'a_contact_subject' => 'رسالة تواصل جديدة: %s',
      'a_contact_title' => 'رسالة جديدة من نموذج التواصل',
    ] + $en;
  }

}
