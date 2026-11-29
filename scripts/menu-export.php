<?php

/**
 * @file
 * Export Drupal menus (links, order, parents, Arabic and other translations) to a JSON file,
 * to copy them to another site with menu-import.php.
 *
 *   drush php:script scripts/menu-export.php
 *       → every menu that has links  →  scripts/menus.json
 *   drush php:script scripts/menu-export.php -- front frontend-footer
 *       → only these menus           →  scripts/menus.json
 *   drush php:script scripts/menu-export.php -- front my-file.json
 *       → a name ending in .json is the file to write
 *
 * The file is written by PHP itself (UTF-8): don't use "> file.json" in Windows PowerShell,
 * which saves UTF-16 and breaks the import.
 *
 * Links to content (entity:node/12, /node/12) are saved with the node's UUID and URL alias,
 * because node IDs are different on the other site; menu-import.php finds the node again.
 */

use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\NodeInterface;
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
$names = [];
foreach ($args as $arg) {
  if (str_ends_with(strtolower($arg), '.json')) {
    $file = $resolve($arg, FALSE);
  }
  else {
    $names[] = $arg;
  }
}

$db = \Drupal::database();
if (!$names) {
  // every menu with at least one custom link
  $names = $db->query('SELECT DISTINCT menu_name FROM {menu_link_content_data} ORDER BY menu_name')->fetchCol();
}

$aliases = \Drupal::service('path_alias.manager');
$nodes = \Drupal::entityTypeManager()->getStorage('node');

/** entity:node/12, internal:/node/12 → [uuid, alias] of that node, or NULL for other links. */
$nodeTarget = function (string $uri) use ($nodes, $aliases): ?array {
  if (!preg_match('#^(?:entity:node/|internal:/node/)(\d+)(.*)$#', $uri, $m)) {
    return NULL;
  }
  $node = $nodes->load($m[1]);
  if (!$node instanceof NodeInterface) {
    return NULL;
  }
  $default = $node->getUntranslated();
  $alias = $aliases->getAliasByPath('/node/' . $node->id(), $default->language()->getId());
  return [
    'uuid' => $node->uuid(),
    'alias' => $alias !== '/node/' . $node->id() ? $alias : NULL,
    'suffix' => $m[2], // ?query or #fragment after the node ID
    'title' => $default->label(),
  ];
};

$out = ['exported' => date('c'), 'site' => \Drupal::config('system.site')->get('name'), 'menus' => []];
$total = 0;

foreach ($names as $menuName) {
  $menu = Menu::load($menuName);
  if (!$menu) {
    fwrite(STDERR, "  ! menu \"$menuName\" not found, skipped\n");
    continue;
  }
  $ids = \Drupal::entityQuery('menu_link_content')
    ->accessCheck(FALSE)
    ->condition('menu_name', $menuName)
    ->sort('weight')
    ->sort('id')
    ->execute();

  $links = [];
  foreach (MenuLinkContent::loadMultiple($ids) as $link) {
    $default = $link->getUntranslated();
    $uri = (string) $default->get('link')->uri;
    $row = [
      'uuid' => $link->uuid(),
      'langcode' => $default->language()->getId(),
      'title' => $default->getTitle(),
      'description' => (string) $default->getDescription(),
      'link' => $uri,
      'options' => $default->get('link')->options ?? [],
      // "menu_link_content:<uuid>" of the parent link, or "" at the top level
      'parent' => (string) $default->getParentId(),
      'weight' => (int) $default->getWeight(),
      'expanded' => (bool) $default->isExpanded(),
      'enabled' => (bool) $default->isEnabled(),
      'translations' => [],
    ];
    if ($target = $nodeTarget($uri)) {
      $row['node'] = $target;
    }
    foreach ($link->getTranslationLanguages(FALSE) as $langcode => $language) {
      $t = $link->getTranslation($langcode);
      $row['translations'][$langcode] = [
        'title' => $t->getTitle(),
        'description' => (string) $t->getDescription(),
      ];
    }
    $links[] = $row;
  }

  $out['menus'][] = [
    'menu' => ['id' => $menu->id(), 'label' => $menu->label(), 'description' => (string) $menu->getDescription()],
    'links' => $links,
  ];
  $total += count($links);
  echo "  $menuName: " . count($links) . " links\n";
}

if (!$out['menus']) {
  fwrite(STDERR, "Nothing to export.\n");
  return;
}
$json = json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
if (file_put_contents($file, $json) === FALSE) {
  fwrite(STDERR, "Could not write $file\n");
  return;
}
echo "Exported $total links from " . count($out['menus']) . " menu(s) to $file\n";
