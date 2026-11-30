<?php

namespace Drupal\ewa_content_api\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\ewa_content_api\Applications;
use Drupal\ewa_content_api\TraineeProfile;
use Drupal\node\NodeInterface;
use Drupal\user\UserInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * The signed-in trainee's applications (Next.js Trainee Dashboard). Send the session cookie.
 *
 * GET  /api/applications?lang=en|ar
 *   200 { applications: [{ id, status, submitted, seat_confirmed, confirm_by, program: {…} }] }
 * POST /api/applications   { program: "<program slug>", lang }
 *   201 { application: {…} } · 400 { error: "invalid" } (unknown program)
 * POST /api/applications/{id}/confirm   { lang }
 *   200 { application: {…} } · 404 not the trainee's · 409 { error: "not_accepted" }
 * 401 { error: "signed_out" } · 503 { error: "unavailable" } (no Application content type)
 */
class ApplicationsApiController extends ControllerBase {

  public function list(Request $request): JsonResponse {
    $account = $this->account();
    if (!$account) {
      return $this->json(['error' => 'signed_out'], 401);
    }
    $lang = $this->lang($request->query->get('lang'));
    $items = array_map(fn ($a) => Applications::toArray($a, $lang), Applications::forAccount($account));
    return $this->json(['applications' => $items]);
  }

  public function apply(Request $request): JsonResponse {
    $account = $this->account();
    if (!$account) {
      return $this->json(['error' => 'signed_out'], 401);
    }
    if (!Applications::available()) {
      return $this->json(['error' => 'unavailable'], 503);
    }
    $body = json_decode((string) $request->getContent(), TRUE);
    $body = is_array($body) ? $body : [];
    $program = TraineeProfile::programBySlug((string) ($body['program'] ?? ''));
    if (!$program) {
      return $this->json(['error' => 'invalid'], 400);
    }
    $application = Applications::apply($account, $program);
    $this->getLogger('ewa_content_api')->notice('%name applied to %program.', ['%name' => $account->getAccountName(), '%program' => $program->label()]);
    return $this->json(['application' => Applications::toArray($application, $this->lang($body['lang'] ?? NULL))], 201);
  }

  public function confirm(Request $request, $id): JsonResponse {
    $account = $this->account();
    if (!$account) {
      return $this->json(['error' => 'signed_out'], 401);
    }
    if (!Applications::available()) {
      return $this->json(['error' => 'unavailable'], 503);
    }
    $application = $this->entityTypeManager()->getStorage('node')->load((int) $id);
    if (!$application instanceof NodeInterface || $application->bundle() !== Applications::BUNDLE || (int) $application->get('field_applicant')->target_id !== (int) $account->id()) {
      return $this->json(['error' => 'not_found'], 404);
    }
    if (Applications::status($application) !== 'accepted') {
      return $this->json(['error' => 'not_accepted'], 409);
    }
    if (!$application->get('field_seat_confirmed')->value) {
      $application->set('field_seat_confirmed', TRUE)->save();
      $this->getLogger('ewa_content_api')->notice('%name confirmed the seat for %title.', ['%name' => $account->getAccountName(), '%title' => $application->label()]);
    }
    $body = json_decode((string) $request->getContent(), TRUE);
    return $this->json(['application' => Applications::toArray($application, $this->lang(is_array($body) ? ($body['lang'] ?? NULL) : NULL))]);
  }

  protected function account(): ?UserInterface {
    if ($this->currentUser()->isAnonymous()) {
      return NULL;
    }
    $account = $this->entityTypeManager()->getStorage('user')->load($this->currentUser()->id());
    return $account instanceof UserInterface ? $account : NULL;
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
