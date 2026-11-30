<?php

namespace Drupal\ewa_content_api\Plugin\Mail;

use Drupal\Core\Mail\Attribute\Mail;
use Drupal\Core\Mail\Plugin\Mail\PhpMail;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Sends the EWA e-mails (module ewa_content_api) as designed HTML.
 *
 * HTML messages (Content-Type text/html) keep their markup; anything else is formatted as plain
 * text like Drupal's default mailer. Sending goes through the SMTP module when it is switched on
 * (Configuration → SMTP Authentication Support), otherwise through PHP's mail().
 */
#[Mail(
  id: 'ewa_html_mail',
  label: new TranslatableMarkup('EWA HTML mailer'),
  description: new TranslatableMarkup('Sends the EWA notification e-mails as HTML, through SMTP when it is enabled.'),
)]
class EwaHtmlMail extends PhpMail {

  public function format(array $message) {
    $type = (string) ($message['headers']['Content-Type'] ?? '');
    if (!str_contains($type, 'text/html')) {
      return parent::format($message);
    }
    $message['body'] = implode("\n", array_map('strval', (array) $message['body']));
    return $message;
  }

  public function mail(array $message) {
    $modules = \Drupal::moduleHandler();
    if ($modules->moduleExists('smtp') && \Drupal::config('smtp.settings')->get('smtp_on')) {
      /** @var \Drupal\Core\Mail\MailInterface $smtp */
      $smtp = \Drupal::service('plugin.manager.mail')->createInstance('SMTPMailSystem');
      return $smtp->mail($message);
    }
    return parent::mail($message);
  }

}
