<?php

/**
 * @file
 * Banner of the "Create your Account" page (/join/registration): sets the Main title and
 * Sub title of the Drupal page with slug "registration", in English and Arabic.
 *
 *   drush php:script scripts/registration-banner.php
 *   drush php:script scripts/registration-banner.php -- dry-run
 *
 * Safe to run again. Only these two fields change.
 */

use Drupal\node\Entity\Node;

$dryRun = in_array('dry-run', $extra ?? [], TRUE);
$texts = [
  'en' => ['Create your Account', 'One Quick Step to Send Your Application'],
  'ar' => ['أنشئ حسابك', 'خطوة واحدة سريعة لإرسال طلبك'],
];

$ids = \Drupal::entityQuery('node')->accessCheck(FALSE)
  ->condition('type', 'pages')
  ->condition('field_slug', 'registration')
  ->execute();
if (!$ids) {
  echo "! No page with slug \"registration\" — nothing changed (the site shows the built-in text).\n";
  return;
}
$node = Node::load(reset($ids));
echo "Page node {$node->id()}: {$node->label()}\n";

foreach ($texts as $lang => [$title, $sub]) {
  if (!$node->hasTranslation($lang)) {
    echo "  $lang: no translation — skipped\n";
    continue;
  }
  $t = $node->getTranslation($lang);
  $old = [(string) $t->get('field_main_title')->value, (string) $t->get('field_sub_title')->value];
  if ($old === [$title, $sub]) {
    echo "  $lang: unchanged\n";
    continue;
  }
  echo "  $lang: \"{$old[0]}\" / \"{$old[1]}\"  →  \"$title\" / \"$sub\"\n";
  if (!$dryRun) {
    $t->set('field_main_title', $title);
    $t->set('field_sub_title', $sub);
    $t->save();
  }
}
echo $dryRun ? "Dry run — nothing saved.\n" : "Done. Clear caches: drush cr\n";
