<?php

namespace Drupal\ewa_content_api\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\ewa_content_api\TraineeProfile;
use Drupal\user\UserInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * The signed-in trainee updates their own registration details (Next.js My Profile page).
 *
 * POST /api/auth/profile   (send the Drupal session cookie)
 *   body: any of the editable TraineeProfile keys, e.g. { "firstName": "…", "mobile": "5…" }
 *   200 { ok: true } · 400 { error: "invalid", fields: {…} } · 401 not signed in
 *
 * Not editable here: National ID / Iqama (the username), e-mail and password (Drupal asks for
 * the current password to change those), the declarations, and the selected programs.
 */
class ProfileApiController extends ControllerBase {

  /** Keys a trainee may change, and checks the Next.js form also makes. */
  protected const EDITABLE = [
    'firstName', 'fatherName', 'grandfatherName', 'lastName', 'gender', 'dob', 'height', 'weight',
    'mobile', 'altMobile', 'relation',
    'qualification', 'major', 'graduationYear', 'englishLevel', 'stepGrade', 'gpa', 'university',
    'employed', 'socialInsurance', 'qiwa', 'commercialReg', 'hrdf', 'referral',
  ];

  public function update(Request $request): JsonResponse {
    if ($this->currentUser()->isAnonymous()) {
      return $this->json(['error' => 'signed_out'], 401);
    }
    $account = $this->entityTypeManager()->getStorage('user')->load($this->currentUser()->id());
    if (!$account instanceof UserInterface) {
      return $this->json(['error' => 'signed_out'], 401);
    }

    $body = json_decode((string) $request->getContent(), TRUE);
    if (!is_array($body)) {
      return $this->json(['error' => 'invalid'], 400);
    }
    $data = array_intersect_key($body, array_flip(self::EDITABLE));

    $errors = $this->check($data);
    if ($errors) {
      return $this->json(['error' => 'invalid', 'fields' => $errors], 400);
    }

    TraineeProfile::apply($account, $data);
    $violations = $account->validate();
    // only report problems with the fields that were sent
    $fields = [];
    foreach ($violations as $violation) {
      $field = explode('.', $violation->getPropertyPath())[0];
      foreach (TraineeProfile::FIELDS as $key => [$name]) {
        if ($name === $field && array_key_exists($key, $data)) {
          $fields[$key] = strip_tags((string) $violation->getMessage());
        }
      }
    }
    if ($fields) {
      return $this->json(['error' => 'invalid', 'fields' => $fields], 400);
    }

    $account->save();
    return $this->json(['ok' => TRUE]);
  }

  /**
   * The signed-in trainee completes the registration (Next.js /portals/complete-registration):
   * the multi-step form after "Create your Account". Sets the National ID / Iqama, names,
   * personal, academic and eligibility details and the two declarations in one go.
   *
   * POST /api/auth/complete   (send the Drupal session cookie)
   *   200 { ok: true, registration_complete: true }
   *   400 { error: "invalid", fields: {…} } · 409 { error: "nationalId_taken" } · 401 not signed in
   */
  public function complete(Request $request): JsonResponse {
    if ($this->currentUser()->isAnonymous()) {
      return $this->json(['error' => 'signed_out'], 401);
    }
    $account = $this->entityTypeManager()->getStorage('user')->load($this->currentUser()->id());
    if (!$account instanceof UserInterface) {
      return $this->json(['error' => 'signed_out'], 401);
    }
    $body = json_decode((string) $request->getContent(), TRUE);
    if (!is_array($body)) {
      return $this->json(['error' => 'invalid'], 400);
    }

    $keys = array_merge(self::EDITABLE, ['nationalId', 'healthDeclaration', 'dataConfirm']);
    $data = array_intersect_key($body, array_flip($keys));
    $data['nationalId'] = preg_replace('/\s+/', '', strtr((string) ($data['nationalId'] ?? ''), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));

    $errors = $this->check($data);
    if (!preg_match('/^[12]\d{9}$/', $data['nationalId'])) {
      $errors['nationalId'] = 'invalid';
    }
    foreach (TraineeProfile::REQUIRED_TO_COMPLETE as $key) {
      $value = $data[$key] ?? NULL;
      if ($value === NULL || $value === '' || $value === FALSE) {
        $errors[$key] = $errors[$key] ?? 'invalid';
      }
    }
    if ($errors) {
      return $this->json(['error' => 'invalid', 'fields' => $errors], 400);
    }

    // the National ID / Iqama belongs to one account only
    $storage = $this->entityTypeManager()->getStorage('user');
    $taken = array_filter(
      array_merge($storage->loadByProperties(['name' => $data['nationalId']]), $storage->loadByProperties(['field_national_id' => $data['nationalId']])),
      fn ($other) => (int) $other->id() !== (int) $account->id()
    );
    if ($taken) {
      return $this->json(['error' => 'nationalId_taken'], 409);
    }

    TraineeProfile::apply($account, $data);
    $fields = [];
    foreach ($account->validate() as $violation) {
      $field = explode('.', $violation->getPropertyPath())[0];
      foreach (TraineeProfile::FIELDS as $key => [$name]) {
        if ($name === $field) {
          $fields[$key] = strip_tags((string) $violation->getMessage());
        }
      }
    }
    if ($fields) {
      return $this->json(['error' => 'invalid', 'fields' => $fields], 400);
    }
    $account->save();
    $this->getLogger('ewa_content_api')->notice('%name completed the registration.', ['%name' => $account->getAccountName()]);

    return $this->json(['ok' => TRUE, 'registration_complete' => TraineeProfile::isComplete($account)]);
  }

  /**
   * The signed-in trainee applies for more programs (Next.js /users/dashboard/apply).
   *
   * POST /api/auth/programs   (send the Drupal session cookie)
   *   body: { "courses": ["facilities-management", …], "lang": "en" | "ar" }
   *   200 { ok: true, added: [tid…], programs: [{tid, name, slug}…], unmatched_programs: […] }
   *   400 { error: "invalid" } (no course matched a program) · 401 not signed in
   *
   * Programs already on the account are kept; the new ones are added to field_programs.
   */
  public function programs(Request $request): JsonResponse {
    if ($this->currentUser()->isAnonymous()) {
      return $this->json(['error' => 'signed_out'], 401);
    }
    $account = $this->entityTypeManager()->getStorage('user')->load($this->currentUser()->id());
    if (!$account instanceof UserInterface) {
      return $this->json(['error' => 'signed_out'], 401);
    }
    if (!$account->hasField(TraineeProfile::PROGRAMS_FIELD)) {
      return $this->json(['error' => 'unavailable'], 503);
    }

    $body = json_decode((string) $request->getContent(), TRUE);
    $courses = is_array($body) && is_array($body['courses'] ?? NULL) ? array_filter($body['courses'], 'is_string') : [];
    $lang = in_array($body['lang'] ?? '', ['en', 'ar'], TRUE) ? $body['lang'] : 'en';
    if (!$courses) {
      return $this->json(['error' => 'invalid'], 400);
    }

    [$tids, $unmatched] = TraineeProfile::matchPrograms($courses);
    if (!$tids) {
      return $this->json(['error' => 'invalid', 'unmatched_programs' => $unmatched], 400);
    }

    $current = array_map(fn($item) => (int) $item['target_id'], $account->get(TraineeProfile::PROGRAMS_FIELD)->getValue());
    $added = array_values(array_diff($tids, $current));
    if ($added) {
      $account->set(TraineeProfile::PROGRAMS_FIELD, array_values(array_unique(array_merge($current, $added))));
      $account->save();
      $this->getLogger('ewa_content_api')->notice('%name applied for programs: @tids', [
        '%name' => $account->getAccountName(),
        '@tids' => implode(', ', $added),
      ]);
    }

    return $this->json([
      'ok' => TRUE,
      'added' => $added,
      'programs' => TraineeProfile::read($account, $lang)['programs'] ?? [],
      'unmatched_programs' => $unmatched,
    ]);
  }

  /** The same rules as the registration form. */
  protected function check(array $d): array {
    $e = [];
    $year = (int) date('Y');
    $range = fn($v, $min, $max) => is_numeric($v) && $v >= $min && $v <= $max;
    foreach (['firstName', 'fatherName', 'grandfatherName', 'lastName'] as $key) {
      if (array_key_exists($key, $d) && trim((string) $d[$key]) === '') {
        $e[$key] = 'required';
      }
    }
    if (array_key_exists('gender', $d) && !in_array($d['gender'], ['male', 'female'], TRUE)) {
      $e['gender'] = 'invalid';
    }
    if (array_key_exists('dob', $d) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d['dob'])) {
      $e['dob'] = 'invalid';
    }
    if (array_key_exists('height', $d) && !$range($d['height'], 100, 250)) {
      $e['height'] = 'invalid';
    }
    if (array_key_exists('weight', $d) && !$range($d['weight'], 30, 250)) {
      $e['weight'] = 'invalid';
    }
    if (array_key_exists('mobile', $d) && !preg_match('/^5\d{8}$/', (string) $d['mobile'])) {
      $e['mobile'] = 'invalid';
    }
    if (!empty($d['altMobile']) && !preg_match('/^5\d{8}$/', (string) $d['altMobile'])) {
      $e['altMobile'] = 'invalid';
    }
    if (array_key_exists('graduationYear', $d) && !$range($d['graduationYear'], 1970, $year + 1)) {
      $e['graduationYear'] = 'invalid';
    }
    if (isset($d['stepGrade']) && $d['stepGrade'] !== '' && !$range($d['stepGrade'], 0, 100)) {
      $e['stepGrade'] = 'invalid';
    }
    if (array_key_exists('gpa', $d) && !$range($d['gpa'], 0, 5)) {
      $e['gpa'] = 'invalid';
    }
    foreach (['employed', 'socialInsurance', 'qiwa', 'commercialReg', 'hrdf'] as $key) {
      if (array_key_exists($key, $d) && !in_array($d[$key], ['yes', 'no'], TRUE)) {
        $e[$key] = 'invalid';
      }
    }
    return $e;
  }

  protected function json(array $data, int $status = 200): JsonResponse {
    $response = new JsonResponse($data, $status);
    $response->setPrivate();
    $response->headers->addCacheControlDirective('no-store');
    return $response;
  }

}
