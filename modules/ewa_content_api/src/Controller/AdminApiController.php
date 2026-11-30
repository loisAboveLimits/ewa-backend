<?php

namespace Drupal\ewa_content_api\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\ewa_content_api\Applications;
use Drupal\ewa_content_api\CompanyNeeds;
use Drupal\webform\Entity\Webform;
use Drupal\ewa_content_api\TraineeProfile;
use Drupal\node\NodeInterface;
use Drupal\user\UserInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Admin Dashboard on the Next.js site (/portals/admin). Administrators only (send the session
 * cookie); everyone else gets 403.
 *
 * GET  /api/admin/trainees?q=&status=under_review|accepted|rejected&applications=under_review&page=0&lang=en
 *   200 { items: [trainee…], total, page, pages, per_page, counts: { all, under_review, accepted, rejected, applications_under_review } }
 * GET  /api/admin/trainees/{uid}?lang=en
 *   200 { trainee: {…, profile, applications: [full application…]} } · 404
 * POST /api/admin/trainees/{uid}/status   { status }
 *   200 { trainee } · 400 { error: "invalid" } · 404
 * POST /api/admin/applications/{id}       { status?, confirm_by?: "YYYY-MM-DD" | "" }
 *   200 { application } · 400 · 404
 * 401 { error: "signed_out" } · 403 { error: "forbidden" }
 */
class AdminApiController extends ControllerBase {

  protected const PER_PAGE = 20;

  public function trainees(Request $request): JsonResponse {
    if ($denied = $this->deny()) {
      return $denied;
    }
    $lang = $this->lang($request->query->get('lang'));
    $q = trim((string) $request->query->get('q', ''));
    $status = (string) $request->query->get('status', '');
    $page = max(0, (int) $request->query->get('page', 0));

    $query = $this->baseQuery();
    if ($q !== '') {
      $or = $query->orConditionGroup()
        ->condition('mail', $q, 'CONTAINS')
        ->condition('name', $q, 'CONTAINS');
      foreach (['field_first_name', 'field_last_name', 'field_national_id', 'field_mobile'] as $field) {
        if ($this->hasUserField($field)) {
          $or->condition($field, $q, 'CONTAINS');
        }
      }
      $query->condition($or);
    }
    $this->statusCondition($query, $status);
    // ?applications=under_review: only trainees with at least one application still to review
    if ($request->query->get('applications') === 'under_review') {
      $uids = $this->applicantsUnderReview();
      $query->condition('uid', $uids ?: [0], 'IN');
    }

    $total = (int) (clone $query)->count()->execute();
    $ids = $query->sort('created', 'DESC')->sort('uid', 'DESC')->range($page * self::PER_PAGE, self::PER_PAGE)->execute();
    $accounts = $this->entityTypeManager()->getStorage('user')->loadMultiple($ids);

    return $this->json([
      'items' => array_values(array_map(fn (UserInterface $a) => $this->summary($a, $lang), $accounts)),
      'total' => $total,
      'page' => $page,
      'per_page' => self::PER_PAGE,
      'pages' => (int) ceil($total / self::PER_PAGE),
      'counts' => $this->counts(),
    ]);
  }

  public function detail(Request $request, $uid): JsonResponse {
    if ($denied = $this->deny()) {
      return $denied;
    }
    $account = $this->loadTrainee($uid);
    if (!$account) {
      return $this->json(['error' => 'not_found'], 404);
    }
    $lang = $this->lang($request->query->get('lang'));
    $out = $this->summary($account, $lang);
    $out['profile'] = TraineeProfile::read($account, $lang);
    $out['applications'] = array_map(fn ($a) => Applications::toArray($a, $lang), Applications::forAccount($account));
    return $this->json(['trainee' => $out]);
  }

  public function setStatus(Request $request, $uid): JsonResponse {
    if ($denied = $this->deny()) {
      return $denied;
    }
    $account = $this->loadTrainee($uid);
    if (!$account) {
      return $this->json(['error' => 'not_found'], 404);
    }
    $body = $this->body($request);
    $status = (string) ($body['status'] ?? '');
    if (!in_array($status, Applications::STATUSES, TRUE) || !$account->hasField(TraineeProfile::STATUS_FIELD)) {
      return $this->json(['error' => 'invalid'], 400);
    }
    $account->set(TraineeProfile::STATUS_FIELD, $status)->save();
    $this->getLogger('ewa_content_api')->notice('%admin set the account status of %name to @status.', [
      '%admin' => $this->currentUser()->getAccountName(),
      '%name' => $account->getAccountName(),
      '@status' => $status,
    ]);
    return $this->json(['trainee' => $this->summary($account, $this->lang($body['lang'] ?? NULL))]);
  }

  public function updateApplication(Request $request, $id): JsonResponse {
    if ($denied = $this->deny()) {
      return $denied;
    }
    $application = $this->entityTypeManager()->getStorage('node')->load((int) $id);
    if (!$application instanceof NodeInterface || $application->bundle() !== Applications::BUNDLE) {
      return $this->json(['error' => 'not_found'], 404);
    }
    $body = $this->body($request);
    if (array_key_exists('status', $body)) {
      if (!in_array($body['status'], Applications::STATUSES, TRUE)) {
        return $this->json(['error' => 'invalid', 'field' => 'status'], 400);
      }
      $application->set('field_application_status', $body['status']);
    }
    if (array_key_exists('confirm_by', $body)) {
      $date = (string) $body['confirm_by'];
      if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return $this->json(['error' => 'invalid', 'field' => 'confirm_by'], 400);
      }
      $application->set('field_confirm_by', $date === '' ? NULL : $date);
    }
    $application->save();
    $this->getLogger('ewa_content_api')->notice('%admin updated the application %title (status: @status).', [
      '%admin' => $this->currentUser()->getAccountName(),
      '%title' => $application->label(),
      '@status' => Applications::status($application),
    ]);
    return $this->json(['application' => Applications::toArray($application, $this->lang($body['lang'] ?? NULL))]);
  }

  /** Webforms whose messages the Admin Dashboard lists. */
  protected const SUBMISSION_WEBFORMS = [CompanyNeeds::WEBFORM, 'ewa_contact_us'];

  /**
   * GET /api/admin/submissions/{webform_id}?q=&page=&lang=  Company Needs requests or Contact
   * messages, newest first, 20 per page: { items: [{ sid, created, data, labels, specializations }], total, page, pages, counts }
   */
  public function submissions(Request $request, string $webform_id): JsonResponse {
    if ($denied = $this->deny()) {
      return $denied;
    }
    if (!in_array($webform_id, self::SUBMISSION_WEBFORMS, TRUE) || !\Drupal::moduleHandler()->moduleExists('webform')) {
      return $this->json(['error' => 'not_found'], 404);
    }
    $webform = Webform::load($webform_id);
    $lang = $this->lang($request->query->get('lang'));
    $q = trim((string) $request->query->get('q', ''));
    $page = max(0, (int) $request->query->get('page', 0));
    $storage = $this->entityTypeManager()->getStorage('webform_submission');

    $query = $storage->getQuery()->accessCheck(FALSE)->condition('webform_id', $webform_id);
    if ($q !== '') {
      $db = \Drupal::database();
      $sids = $db->select('webform_submission_data', 'd')
        ->fields('d', ['sid'])
        ->condition('d.webform_id', $webform_id)
        ->condition('d.value', '%' . $db->escapeLike($q) . '%', 'LIKE')
        ->distinct()
        ->execute()
        ->fetchCol();
      $query->condition('sid', $sids ?: [0], 'IN');
    }
    $total = (int) (clone $query)->count()->execute();
    $ids = $query->sort('created', 'DESC')->sort('sid', 'DESC')->range($page * self::PER_PAGE, self::PER_PAGE)->execute();

    // option labels of the select elements (sector, sponsorship…)
    $options = [];
    if ($webform) {
      foreach ($webform->getElementsDecodedAndFlattened() as $key => $element) {
        if (!empty($element['#options']) && is_array($element['#options'])) {
          $options[$key] = $element['#options'];
        }
      }
    }

    $items = [];
    foreach ($storage->loadMultiple($ids) as $submission) {
      /** @var \Drupal\webform\WebformSubmissionInterface $submission */
      $data = array_map(fn ($v) => is_array($v) ? implode(', ', $v) : (string) $v, $submission->getData());
      $labels = [];
      foreach ($options as $key => $list) {
        if (isset($data[$key]) && $data[$key] !== '') {
          $labels[$key] = (string) ($list[$data[$key]] ?? $data[$key]);
        }
      }
      $item = [
        'sid' => (int) $submission->id(),
        'created' => gmdate('Y-m-d\TH:i:s\Z', (int) $submission->getCreatedTime()),
        'langcode' => $submission->language()->getId(),
        'data' => $data,
        'labels' => $labels,
      ];
      if ($webform_id === CompanyNeeds::WEBFORM) {
        $item['labels']['sector'] = CompanyNeeds::sectorLabel($data['sector'] ?? '', $lang);
        $item['specializations'] = [];
        foreach ((array) json_decode($data['specializations_json'] ?? '[]', TRUE) as $s) {
          if (is_array($s) && isset($s['key'])) {
            $item['specializations'][] = [
              'key' => $s['key'],
              'name' => CompanyNeeds::specializationLabel((string) $s['key'], $lang),
              'men' => (int) ($s['men'] ?? 0),
              'women' => (int) ($s['women'] ?? 0),
            ];
          }
        }
      }
      $items[] = $item;
    }

    $counts = [];
    foreach (self::SUBMISSION_WEBFORMS as $id) {
      $counts[$id] = (int) $storage->getQuery()->accessCheck(FALSE)->condition('webform_id', $id)->count()->execute();
    }

    return $this->json([
      'items' => $items,
      'total' => $total,
      'page' => $page,
      'per_page' => self::PER_PAGE,
      'pages' => (int) ceil($total / self::PER_PAGE),
      'counts' => $counts,
    ]);
  }

  /** Trainee row: identity, account Status, registration state and applications. */
  protected function summary(UserInterface $account, string $lang): array {
    $value = fn (string $field) => $account->hasField($field) ? trim((string) $account->get($field)->value) : '';
    $name = trim($value('field_first_name') . ' ' . $value('field_last_name'));
    return [
      'uid' => (int) $account->id(),
      'name' => $name !== '' ? $name : (string) $account->getDisplayName(),
      'email' => (string) $account->getEmail(),
      'mobile' => $value('field_mobile'),
      'national_id' => $value('field_national_id'),
      'created' => gmdate('Y-m-d\TH:i:s\Z', (int) $account->getCreatedTime()),
      'last_login' => $account->getLastLoginTime() ? gmdate('Y-m-d\TH:i:s\Z', (int) $account->getLastLoginTime()) : NULL,
      'active' => $account->isActive(),
      'registration_complete' => TraineeProfile::isComplete($account),
      'status' => TraineeProfile::applicationStatus($account),
      'applications' => array_map(function (NodeInterface $a) use ($lang) {
        $full = Applications::toArray($a, $lang);
        return [
          'id' => $full['id'],
          'status' => $full['status'],
          'submitted' => $full['submitted'],
          'seat_confirmed' => $full['seat_confirmed'],
          'program' => $full['program']['title'] ?? '',
        ];
      }, Applications::forAccount($account)),
    ];
  }

  /** Every account except administrators and the anonymous user. */
  protected function baseQuery() {
    $query = $this->entityTypeManager()->getStorage('user')->getQuery()->accessCheck(FALSE)->condition('uid', 0, '>');
    $admins = $this->adminIds();
    if ($admins) {
      $query->condition('uid', $admins, 'NOT IN');
    }
    return $query;
  }

  protected function adminIds(): array {
    $ids = $this->entityTypeManager()->getStorage('user')->getQuery()->accessCheck(FALSE)->condition('roles', 'administrator')->execute();
    return array_values(array_map('intval', $ids + [1 => 1]));
  }

  /** Accounts without a Status count as "Under Review". */
  protected function statusCondition($query, string $status): void {
    if (!in_array($status, Applications::STATUSES, TRUE) || !$this->hasUserField(TraineeProfile::STATUS_FIELD)) {
      return;
    }
    if ($status === 'under_review') {
      $group = $query->orConditionGroup()
        ->condition(TraineeProfile::STATUS_FIELD, 'under_review')
        ->notExists(TraineeProfile::STATUS_FIELD);
      $query->condition($group);
    }
    else {
      $query->condition(TraineeProfile::STATUS_FIELD, $status);
    }
  }

  protected function counts(): array {
    $all = (int) $this->baseQuery()->count()->execute();
    $out = ['all' => $all];
    foreach (Applications::STATUSES as $status) {
      $query = $this->baseQuery();
      $this->statusCondition($query, $status);
      $out[$status] = (int) $query->count()->execute();
    }
    $out['applications_under_review'] = 0;
    if (Applications::available()) {
      $query = $this->entityTypeManager()->getStorage('node')->getQuery()->accessCheck(FALSE)->condition('type', Applications::BUNDLE);
      $group = $query->orConditionGroup()->condition('field_application_status', 'under_review')->notExists('field_application_status');
      $out['applications_under_review'] = (int) $query->condition($group)->count()->execute();
    }
    return $out;
  }

  /** User IDs of trainees with an application whose Status is Under Review (or not set). */
  protected function applicantsUnderReview(): array {
    if (!Applications::available()) {
      return [];
    }
    $storage = $this->entityTypeManager()->getStorage('node');
    $query = $storage->getQuery()->accessCheck(FALSE)->condition('type', Applications::BUNDLE);
    $group = $query->orConditionGroup()->condition('field_application_status', 'under_review')->notExists('field_application_status');
    $uids = [];
    foreach ($storage->loadMultiple($query->condition($group)->execute()) as $application) {
      $uids[] = (int) $application->get('field_applicant')->target_id;
    }
    return array_values(array_unique(array_filter($uids)));
  }

  protected function loadTrainee($uid): ?UserInterface {
    $uid = (int) $uid;
    if ($uid <= 0 || in_array($uid, $this->adminIds(), TRUE)) {
      return NULL;
    }
    $account = $this->entityTypeManager()->getStorage('user')->load($uid);
    return $account instanceof UserInterface ? $account : NULL;
  }

  protected function hasUserField(string $field): bool {
    return isset(\Drupal::service('entity_field.manager')->getFieldStorageDefinitions('user')[$field]);
  }

  /** NULL when the signed-in user is an administrator, otherwise the error response. */
  protected function deny(): ?JsonResponse {
    if ($this->currentUser()->isAnonymous()) {
      return $this->json(['error' => 'signed_out'], 401);
    }
    $account = $this->entityTypeManager()->getStorage('user')->load($this->currentUser()->id());
    if (!$account instanceof UserInterface || !TraineeProfile::isAdmin($account)) {
      return $this->json(['error' => 'forbidden'], 403);
    }
    return NULL;
  }

  protected function body(Request $request): array {
    $body = json_decode((string) $request->getContent(), TRUE);
    return is_array($body) ? $body : [];
  }

  protected function lang($value): string {
    return in_array($value, ['en', 'ar'], TRUE) ? $value : 'en';
  }

  protected function json(array $data, int $status = 200): JsonResponse {
    $response = new JsonResponse($data, $status);
    $response->setPrivate();
    $response->headers->addCacheControlDirective('no-store');
    return $response;
  }

}
