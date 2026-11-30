<?php

namespace Drupal\ewa_content_api\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\ewa_content_api\Notifications;

/**
 * Configuration → System → EWA notifications: who gets the trainee / admin e-mails, the website
 * address for their buttons, a preview of every e-mail and a test e-mail.
 */
class NotificationSettingsForm extends ConfigFormBase {

  public function getFormId(): string {
    return 'ewa_content_api_notification_settings';
  }

  protected function getEditableConfigNames(): array {
    return [Notifications::CONFIG];
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config(Notifications::CONFIG);

    $form['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Send notification e-mails'),
      '#description' => $this->t('New registrations, course applications and every status change, to the trainee and to the administrators.'),
      '#default_value' => $config->get('enabled') ?? TRUE,
    ];
    $form['frontend_url'] = [
      '#type' => 'url',
      '#title' => $this->t('Website address'),
      '#description' => $this->t('The public address of the EWA website (Next.js), e.g. https://ewa.edu.sa. Used for the buttons in the e-mails (dashboard, sign in, Admin Dashboard). Without it the e-mails have no buttons.'),
      '#default_value' => $config->get('frontend_url') ?? '',
    ];
    $form['backend_url'] = [
      '#type' => 'url',
      '#title' => $this->t('Backend public address (optional)'),
      '#description' => $this->t('The public address of this Drupal site, for the logo in the e-mails. Leave empty to use the current address (@url).', ['@url' => \Drupal::request()->getSchemeAndHttpHost() . \Drupal::request()->getBasePath()]),
      '#default_value' => $config->get('backend_url') ?? '',
    ];
    $form['admins'] = [
      '#type' => 'details',
      '#title' => $this->t('Administrator e-mails'),
      '#open' => TRUE,
    ];
    $form['admins']['notify_admin_role'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Send to every active user with the Administrator role'),
      '#default_value' => $config->get('notify_admin_role') ?? TRUE,
    ];
    $form['admins']['admin_emails'] = [
      '#type' => 'textarea',
      '#rows' => 3,
      '#title' => $this->t('Also send to'),
      '#description' => $this->t('Extra addresses, one per line or separated by commas (e.g. admissions@ewa.edu.sa).'),
      '#default_value' => $config->get('admin_emails') ?? '',
    ];
    $recipients = array_keys(Notifications::adminRecipients());
    $form['admins']['current'] = [
      '#type' => 'item',
      '#title' => $this->t('Currently sent to'),
      '#markup' => $recipients ? implode(', ', array_map('htmlspecialchars', $recipients)) : $this->t('Nobody yet'),
    ];

    $links = [];
    foreach (NotificationPreviewController::SAMPLES as $key => $label) {
      foreach (['en' => 'English', 'ar' => 'العربية'] as $lang => $language) {
        $links[] = [
          '#type' => 'link',
          '#title' => $label . ' (' . $language . ')',
          '#url' => Url::fromRoute('ewa_content_api.notification_preview', ['key' => $key, 'lang' => $lang]),
          '#attributes' => ['target' => '_blank'],
          '#suffix' => '<br>',
        ];
      }
    }
    $form['preview'] = [
      '#type' => 'details',
      '#title' => $this->t('Preview the e-mails'),
      '#description' => $this->t('Each e-mail with sample details, as it will look in the inbox (opens in a new tab).'),
      'links' => $links,
    ];

    $form['actions']['test'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save and send me a test e-mail'),
      '#submit' => ['::submitForm', '::sendTest'],
      '#weight' => 20,
    ];
    return parent::buildForm($form, $form_state);
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    foreach (preg_split('/[\s,;]+/', (string) $form_state->getValue('admin_emails')) as $mail) {
      if (trim($mail) !== '' && !filter_var(trim($mail), FILTER_VALIDATE_EMAIL)) {
        $form_state->setErrorByName('admin_emails', $this->t('%mail is not a valid e-mail address.', ['%mail' => $mail]));
      }
    }
    parent::validateForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config(Notifications::CONFIG)
      ->set('enabled', (bool) $form_state->getValue('enabled'))
      ->set('frontend_url', rtrim((string) $form_state->getValue('frontend_url'), '/'))
      ->set('backend_url', rtrim((string) $form_state->getValue('backend_url'), '/'))
      ->set('notify_admin_role', (bool) $form_state->getValue('notify_admin_role'))
      ->set('admin_emails', trim((string) $form_state->getValue('admin_emails')))
      ->save();
    Notifications::useHtmlMailer();
    parent::submitForm($form, $form_state);
  }

  /** Sends the "account approved" sample to the signed-in administrator. */
  public function sendTest(array &$form, FormStateInterface $form_state): void {
    $mail = (string) $this->currentUser()->getEmail();
    if ($mail === '') {
      $this->messenger()->addError($this->t('Your account has no e-mail address.'));
      return;
    }
    $lang = $this->languageManager()->getCurrentLanguage()->getId() === 'ar' ? 'ar' : 'en';
    $email = NotificationPreviewController::sample('account_approved', $lang);
    $result = \Drupal::service('plugin.manager.mail')->mail('ewa_content_api', 'notification', $mail, $lang, [
      'subject' => '[Test] ' . $email['subject'],
      'html' => Notifications::render($email, $lang),
    ]);
    if (!empty($result['result'])) {
      $this->messenger()->addStatus($this->t('A test e-mail was sent to %mail.', ['%mail' => $mail]));
    }
    else {
      $this->messenger()->addError($this->t('The test e-mail could not be sent. Check the mail settings (SMTP) and Reports → Recent log messages.'));
    }
  }

}
