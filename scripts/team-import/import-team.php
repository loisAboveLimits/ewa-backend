<?php

/**
 * @file
 * Imports 15 sample team members (content type "Team") with English + Arabic text, a photo
 * and a random Team Type (Board Member / Management / CEO — never "Employee").
 *
 *   cd <drupal root>
 *   vendor/bin/drush php:script /path/to/team-import/import-team.php
 *   vendor/bin/drush cr
 *
 * Remove them again:
 *   IMPORT_MODE=delete vendor/bin/drush php:script /path/to/team-import/import-team.php
 *   (PowerShell: $env:IMPORT_MODE="delete"; vendor\bin\drush.bat php:script …; Remove-Item Env:IMPORT_MODE)
 *
 * Safe to run again: a member that already exists (same English title) is updated, not copied.
 * Photos go to public://team/ as Media "Image" items named "Team photo - team-NN.jpg". When a photo in
 * images/ is replaced, running the script again puts the new photo in place of the old one.
 */

use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\file\Entity\File;
use Drupal\image\Entity\ImageStyle;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;

$dir = __DIR__;
$data = json_decode(file_get_contents("$dir/team.json"), TRUE);
if (!is_array($data)) {
  throw new \RuntimeException("team.json not found or not valid JSON in $dir");
}
$mode = getenv('IMPORT_MODE') ?: 'import';
$etm = \Drupal::entityTypeManager();
$nodes = $etm->getStorage('node');

/** Existing member by English title. */
$find = function (string $title) use ($nodes): ?NodeInterface {
  $ids = $nodes->getQuery()->accessCheck(FALSE)
    ->condition('type', 'team')->condition('title', $title)->condition('langcode', 'en')
    ->range(0, 1)->execute();
  return $ids ? $nodes->load(reset($ids)) : NULL;
};

if ($mode === 'delete') {
  $count = 0;
  foreach ($data as $p) {
    if ($node = $find($p['en']['title'])) {
      $node->delete();
      $count++;
    }
  }
  echo "Deleted $count sample team members (their photos stay in the Media library).\n";
  return;
}

$fs = \Drupal::service('file_system');
$destDir = 'public://team';
if (!$fs->prepareDirectory($destDir, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS)) {
  $user = function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? '?') : get_current_user();
  echo "Cannot write to " . ($fs->realpath('public://') ?: 'sites/default/files') . "/team as user \"$user\".\n";
  echo "Fix the folder permissions, or run drush as the web server user (sudo -u www-data vendor/bin/drush …).\n";
  return;
}

/** Team Type term ID by English name (vocabulary "teams"). */
$term = function (string $name) use ($etm): ?int {
  $terms = $etm->getStorage('taxonomy_term')->loadByProperties(['vid' => 'teams', 'name' => $name]);
  if (!$terms) {
    echo "  ! Team Type \"$name\" not found — left empty\n";
    return NULL;
  }
  return (int) reset($terms)->id();
};

/** Media Image for a photo (reused when it was imported before). */
$media = function (string $filename, string $alt) use ($etm, $fs, $destDir, $dir): ?int {
  $name = "Team photo - $filename";
  $source = "$dir/images/$filename";
  $found = $etm->getStorage('media')->loadByProperties(['bundle' => 'image', 'name' => $name]);
  if ($found) {
    $existing = reset($found);
    // the photo in images/ was replaced: put the new one in place of the old file
    $file = $existing->get('field_media_image')->entity;
    if ($file && is_file($source) && @md5_file($fs->realpath($file->getFileUri()) ?: $file->getFileUri()) !== md5_file($source)) {
      $fs->copy($source, $file->getFileUri(), FileExists::Replace);
      $file->setSize(filesize($source));
      $file->save();
      foreach (ImageStyle::loadMultiple() as $style) {
        $style->flush($file->getFileUri());
      }
      echo "  ~ new photo: $filename\n";
    }
    return (int) $existing->id();
  }
  if (!is_file($source)) {
    echo "  ! image missing: $source\n";
    return NULL;
  }
  $uri = $fs->copy($source, "$destDir/$filename", FileExists::Replace);
  $file = File::create(['uri' => $uri, 'status' => 1]);
  $file->setPermanent();
  $file->save();
  $m = Media::create([
    'bundle' => 'image',
    'name' => $name,
    'status' => 1,
    'field_media_image' => ['target_id' => $file->id(), 'alt' => $alt],
  ]);
  $m->save();
  return (int) $m->id();
};

$created = $updated = 0;
foreach ($data as $p) {
  $node = $find($p['en']['title']);
  $isNew = !$node;
  if ($isNew) {
    $node = Node::create(['type' => 'team', 'langcode' => 'en', 'status' => 1, 'uid' => 1]);
  }
  $imageId = $media($p['image'], $p['en']['title']);

  // shared fields
  $node->set('field_image', $imageId ? ['target_id' => $imageId] : NULL);
  $node->set('field_team_type', ($tid = $term($p['team_type'])) ? ['target_id' => $tid] : NULL);

  // English
  $node->set('title', $p['en']['title']);
  $node->set('field_position', $p['en']['position']);
  $node->set('field_excerpt', ['value' => $p['en']['excerpt'], 'format' => 'plain_text']);
  $node->set('field_content', ['value' => $p['en']['content'], 'format' => 'full_html']);
  $node->save();

  // Arabic
  $ar = $node->hasTranslation('ar') ? $node->getTranslation('ar') : $node->addTranslation('ar', ['title' => $p['ar']['title']]);
  $ar->set('title', $p['ar']['title']);
  $ar->set('field_position', $p['ar']['position']);
  $ar->set('field_excerpt', ['value' => $p['ar']['excerpt'], 'format' => 'plain_text']);
  $ar->set('field_content', ['value' => $p['ar']['content'], 'format' => 'full_html']);
  $ar->set('status', 1);
  $ar->save();

  $isNew ? $created++ : $updated++;
  echo ($isNew ? '  + ' : '  ~ ') . "{$p['en']['title']} — {$p['en']['position']} [{$p['team_type']}] (node {$node->id()})\n";
}
echo "Done: $created created, $updated updated. Now run: drush cr\n";
