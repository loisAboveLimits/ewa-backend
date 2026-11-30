<?php
use Drupal\ewa_content_api\Applications;
$u = \Drupal::entityTypeManager()->getStorage('user')->load(3);
foreach (Applications::forAccount($u) as $a) {
  echo json_encode(Applications::toArray($a, 'en'), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
  echo json_encode(Applications::toArray($a, 'ar'), JSON_UNESCAPED_UNICODE), "\n";
}
echo Applications::overallStatus($u), "\n";
$r = \Drupal::service('router.route_provider')->getRoutesByNames(['ewa_content_api.applications_list', 'ewa_content_api.applications_create', 'ewa_content_api.applications_confirm']);
echo count($r), " routes\n";
