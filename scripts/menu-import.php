<?php

/**
 * @file
 * Import menus exported with menu-export.php (the menus.json file).
 *
 *   drush php:script scripts/menu-import.php
 *       → reads scripts/menus.json
 *   drush php:script scripts/menu-import.php -- /path/to/menus.json
 *   drush php:script scripts/menu-import.php -- menus.json prune
 *       → also deletes links of these menus that are NOT in the file
 *         (links you deleted locally disappear on this site too)
 *   drush php:script scripts/menu-import.php -- menus.json dry-run
 *       → only shows what would change
 * Then: drush cr
 *
 * - Creates a menu that doesn't exist yet.
 * - Links are matched by UUID: existing ones are updated, missing ones created, so running
 *   it again is safe. Order, parents, enabled/expanded and translations (Arabic) are copied.
 * - Links to content are pointed to the same node on this site (found by UUID, then by
 *   URL alias); if that node isn't here, the link uses the alias path and a warning is shown.
 * - Also reads the older one-menu files ({"menu": …, "links": […]}).
 */

use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\system\Entity\Menu;

/**
 * A file name given on the command line: drush runs the script from the Drupal root, so a
 * relative name is looked up in the folder you ran drush from, next to this script, and in
 * the Drupal root.
 */
$resolve = function (string $name, bool $mustExist): string {
  if ($name === '' || $name[0] === '/' || preg_match('#^[A-Za-z]:[\\\\/]#', $name)) {
    return $name;
  }
  $dirs = array_filter([getenv('PWD') ?: NULL, $_SERVER['PWD'] ?? NULL, __DIR__, getcwd()]);
  foreach ($dirs as $dir) {
    if (is_file("$dir/$name")) {
      return "$dir/$name";
    }
  }
  // a new file (export): in the folder drush was run from
  return $mustExist ? $name : (reset($dirs) . "/$name");
};

$args = $extra ?? [];
$file = __DIR__ . '/menus.json';
$prune = $dryRun = FALSE;
foreach ($args as $arg) {
  $flag = strtolower(ltrim($arg, '-'));
  if ($flag === 'prune') {
    $prune = TRUE;
  }
  elseif ($flag === 'dry-run' || $flag === 'dryrun') {
    $dryRun = TRUE;
  }
  else {
    $file = $resolve($arg, TRUE);
  }
}

if (!is_readable($file)) {
  fwrite(STDERR, "File not found: $file\nUsage: drush php:script scripts/menu-import.php -- menus.json [prune] [dry-run]\n");
  return;
}
$raw = file_get_contents($file);
// a file saved by Windows PowerShell ("> menus.json") is UTF-16: convert it
if (str_starts_with($raw, "\xFF\xFE") || str_starts_with($raw, "\xFE\xFF")) {
  $raw = mb_convert_encoding($raw, 'UTF-8', 'UTF-16');
}
$raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
$data = json_decode($raw, TRUE);
$menus = $data['menus'] ?? (isset($data['menu'], $data['links']) ? [$data] : NULL);
if (!is_array($menus)) {
  fwrite(STDERR, "Not a menu export file: $file (" . json_last_error_msg() . ")\n");
  return;
}

$etm = \Drupal::entityTypeManager();
$repository = \Drupal::service('entity.repository');
$aliases = \Drupal::service('path_alias.manager');
$languages = \Drupal::languageManager()->getLanguages();

/** "" → NULL, so an empty description or parent matches what Drupal stores (nothing). */
$orNull = fn($v) => ($v === '' || $v === NULL) ? NULL : $v;

/** The link's URI on this site (node links are pointed to this site's node ID). */
$localUri = function (array $row) use ($repository, $aliases): string {
  if (empty($row['node'])) {
    return $row['link'];
  }
  $n = $row['node'];
  $node = $repository->loadEntityByUuid('node', $n['uuid']);
  if (!$node && !empty($n['alias'])) {
    $path = $aliases->getPathByAlias($n['alias']);
    if (preg_match('#^/node/(\d+)$#', $path, $m)) {
      $node = \Drupal::entityTypeManager()->getStorage('node')->load($m[1]);
    }
  }
  if ($node) {
    return 'entity:node/' . $node->id() . ($n['suffix'] ?? '');
  }
  echo "  ! \"{$row['title']}\": the page \"{$n['title']}\" is not on this site";
  if (!empty($n['alias'])) {
    echo " — linked to {$n['alias']} instead\n";
    return 'internal:' . $n['alias'] . ($n['suffix'] ?? '');
  }
  echo " — link left as it was\n";
  return $row['link'];
};

$totals = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'deleted' => 0];
if ($dryRun) {
  echo "DRY RUN — nothing is saved.\n";
}

foreach ($menus as $entry) {
  $menuName = $entry['menu']['id'];
  $links = $entry['links'];

  if (!Menu::load($menuName)) {
    echo "  + menu \"$menuName\"\n";
    if (!$dryRun) {
      Menu::create([
        'id' => $menuName,
        'label' => $entry['menu']['label'],
        'description' => $entry['menu']['description'] ?? '',
      ])->save();
    }
  }

  // parents before children, so every parent exists when its child is saved
  $byUuid = array_column($links, NULL, 'uuid');
  $depth = function (array $row, int $guard = 0) use (&$depth, $byUuid): int {
    $parent = $row['parent'] ? substr($row['parent'], strlen('menu_link_content:')) : '';
    return $parent && isset($byUuid[$parent]) && $guard < 20 ? 1 + $depth($byUuid[$parent], $guard + 1) : 0;
  };
  usort($links, fn($a, $b) => $depth($a) <=> $depth($b));

  $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'deleted' => 0];
  foreach ($links as $row) {
    $link = $repository->loadEntityByUuid('menu_link_content', $row['uuid']);
    $values = [
      'menu_name' => $menuName,
      'title' => $row['title'],
      'description' => $orNull($row['description'] ?? NULL),
      'link' => ['uri' => $localUri($row), 'options' => $row['options'] ?? []],
      'parent' => $orNull($row['parent'] ?? NULL),
      'weight' => (int) $row['weight'],
      'expanded' => (bool) $row['expanded'],
      'enabled' => (bool) $row['enabled'],
    ];

    $isNew = !$link instanceof MenuLinkContent;
    if ($isNew) {
      $link = MenuLinkContent::create($values + ['uuid' => $row['uuid'], 'langcode' => $row['langcode'] ?? 'en']);
    }
    else {
      foreach ($values as $field => $value) {
        $link->set($field, $value);
      }
    }

    foreach ($row['translations'] ?? [] as $langcode => $t) {
      if (!isset($languages[$langcode]) || $langcode === $link->language()->getId()) {
        continue; // language not enabled here, or it is the link's own language
      }
      if ($link->hasTranslation($langcode)) {
        $link->getTranslation($langcode)->set('title', $t['title'])->set('description', $orNull($t['description'] ?? NULL));
      }
      else {
        $link->addTranslation($langcode, ['title' => $t['title'], 'description' => $orNull($t['description'] ?? NULL)]);
      }
    }

    // only save what really changed (keeps the revision log and cache clean)
    $changed = $isNew;
    if (!$isNew) {
      foreach ($link->getTranslationLanguages() as $langcode => $language) {
        if ($link->getTranslation($langcode)->hasTranslationChanges()) {
          $changed = TRUE;
          break;
        }
      }
    }
    if (!$changed) {
      $counts['unchanged']++;
      continue;
    }
    echo ($isNew ? '  + ' : '  ~ ') . "$menuName: {$row['title']}\n";
    $counts[$isNew ? 'created' : 'updated']++;
    if (!$dryRun) {
      $link->save();
    }
  }

  if ($prune) {
    $keep = array_flip(array_column($links, 'uuid'));
    $ids = \Drupal::entityQuery('menu_link_content')->accessCheck(FALSE)->condition('menu_name', $menuName)->execute();
    foreach (MenuLinkContent::loadMultiple($ids) as $link) {
      if (!isset($keep[$link->uuid()])) {
        echo "  - $menuName: {$link->getTitle()}\n";
        $counts['deleted']++;
        if (!$dryRun) {
          $link->delete();
        }
      }
    }
  }

  echo "Menu \"$menuName\": {$counts['created']} created, {$counts['updated']} updated, {$counts['unchanged']} unchanged"
    . ($prune ? ", {$counts['deleted']} deleted" : '') . ".\n";
  foreach ($counts as $k => $v) {
    $totals[$k] += $v;
  }
}

if (!$dryRun) {
  \Drupal::service('plugin.manager.menu.link')->rebuild();
  echo "Done. Now run: drush cr\n";
}
