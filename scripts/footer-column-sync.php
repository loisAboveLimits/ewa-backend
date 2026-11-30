<?php

/**
 * @file
 * Make a footer column the same as the matching main-menu dropdown: same links, same order,
 * same English and Arabic titles.
 *
 *   drush php:script scripts/footer-column-sync.php -- about          footer "About EWA" ← main menu "About EWA"
 *   drush php:script scripts/footer-column-sync.php -- why            footer "Why EWA"   ← main menu "Why EWA"
 *   drush php:script scripts/footer-column-sync.php -- programs       footer "Programs"  ← main menu "Programs"
 *   drush php:script scripts/footer-column-sync.php -- about why programs   all of them
 *   add  dry-run  to only see what would change, e.g.  -- why dry-run
 *
 * Main menu = "front" (the top-level link to /about or /why and its children).
 * Footer    = "frontend-footer" (the top-level column with that name and its children).
 *
 * Existing footer links are reused (updated in place, so their UUIDs stay the same for
 * menu-export / menu-import); missing ones are created and extra ones deleted.
 * Safe to run again: a second run changes nothing.
 * Also fills the Arabic title of main-menu links that have none (see $arabicFallback).
 */

use Drupal\menu_link_content\Entity\MenuLinkContent;

$args = $extra ?? [];
$dryRun = in_array('dry-run', $args, TRUE);
$HEADER = 'front';
$FOOTER = 'frontend-footer';

/**
 * The columns this script knows:
 *   header   = link target of the main-menu parent
 *   footer   = title of the footer column (regex)
 *   synonyms = old footer titles that mean the same page as a main-menu link, by its #section
 */
$columns = [
  'about' => [
    'header' => ['internal:/about', 'entity:node/2'],
    'footer' => '/^about/i',
    'synonyms' => [
      'about' => '/about us|about ewa/i',
      'values' => '/value|vision|mission/i',
      'chairman' => '/chairman/i',
      'directors' => '/board|director/i',
      'management' => '/management/i',
      'sponsors' => '/sponsor|partner/i',
    ],
  ],
  'why' => [
    'header' => ['internal:/why'],
    'footer' => '/^why/i',
    'synonyms' => [
      'about' => '/why ewa/i',
      'accreditation' => '/accredit/i',
      'glance' => '/glance/i',
      'campus' => '/campus|facilit/i',
    ],
  ],
  'programs' => [
    'header' => ['internal:/programs'],
    'footer' => '/^programs/i',
    // links are /programs?type=N — keyed by the type id
    'synonyms' => [
      'type=9' => '/diploma/i',
      'type=11' => '/short/i',
      'type=10' => '/summer/i',
      'type=17' => '/qualif/i',
    ],
  ],
];

/** Arabic titles for main-menu links that have no Arabic translation yet. */
$arabicFallback = [
  'internal:/about#management' => 'فريق الإدارة',
];

$wanted = array_values(array_intersect($args, array_keys($columns)));
if (!$wanted) {
  echo "Which column? e.g.  drush php:script scripts/footer-column-sync.php -- about why\n";
  echo "Known columns: " . implode(', ', array_keys($columns)) . "\n";
  return;
}

$load = function (string $menu): array {
  $ids = \Drupal::entityQuery('menu_link_content')
    ->accessCheck(FALSE)
    ->condition('menu_name', $menu)
    ->sort('weight')
    ->sort('id')
    ->execute();
  return MenuLinkContent::loadMultiple($ids);
};
$childrenOf = fn (array $links, MenuLinkContent $parent) => array_values(array_filter(
  $links,
  fn (MenuLinkContent $l) => $l->getParentId() === 'menu_link_content:' . $parent->uuid()
));
$arTitle = fn (MenuLinkContent $l) => $l->hasTranslation('ar') ? $l->getTranslation('ar')->getTitle() : NULL;

foreach ($wanted as $key) {
  $cfg = $columns[$key];
  echo "=== $key ===\n";

  // main menu: the parent and its links
  $header = $load($HEADER);
  $headerParent = NULL;
  foreach ($header as $l) {
    if (!$l->getParentId() && in_array($l->link->uri, $cfg['header'], TRUE)) {
      $headerParent = $l;
      break;
    }
  }
  if (!$headerParent) {
    echo "! Main menu ($HEADER) has no top-level link to " . $cfg['header'][0] . " — skipped.\n\n";
    continue;
  }
  $source = $childrenOf($header, $headerParent);
  echo "Main menu \"{$headerParent->getTitle()}\": " . count($source) . " links\n";

  // footer: the column
  $footer = $load($FOOTER);
  $footerParent = NULL;
  foreach ($footer as $l) {
    if (!$l->getParentId() && preg_match($cfg['footer'], $l->getTitle())) {
      $footerParent = $l;
      break;
    }
  }
  if (!$footerParent) {
    echo "! Footer menu ($FOOTER) has no top-level column matching {$cfg['footer']} — skipped.\n\n";
    continue;
  }
  $pool = $childrenOf($footer, $footerParent);
  echo "Footer column \"{$footerParent->getTitle()}\": " . count($pool) . " links before\n";

  // match every main-menu link to a footer link: 1) same target 2) same title 3) synonym
  $plan = [];
  foreach ($source as $i => $src) {
    $uri = $src->link->uri;
    // the page section a link points to: its #fragment, else its ?query (programs?type=9)
    $path = str_replace('internal:', '', $uri);
    $section = parse_url($path, PHP_URL_FRAGMENT) ?: (parse_url($path, PHP_URL_QUERY) ?: 'about');
    $syn = $cfg['synonyms'][$section] ?? NULL;
    $match = NULL;
    foreach ([
      fn ($f) => $f->link->uri === $uri,
      fn ($f) => strcasecmp(trim($f->getTitle()), trim($src->getTitle())) === 0,
      fn ($f) => $syn && preg_match($syn, $f->getTitle()),
    ] as $test) {
      foreach ($pool as $k => $f) {
        if ($test($f)) {
          $match = $f;
          unset($pool[$k]);
          break 2;
        }
      }
    }
    $plan[] = [$src, $match, $i];
  }
  // 4) main-menu links still without a partner reuse a leftover footer link instead of a new
  //    one, so menu-import on another site updates it in place (no "prune" needed)
  foreach ($plan as &$step) {
    if (!$step[1] && $pool) {
      $step[1] = array_shift($pool);
    }
  }
  unset($step);

  foreach ($plan as [$src, $link, $weight]) {
    $title = $src->getTitle();
    $uri = $src->link->uri;
    $ar = $arTitle($src) ?? ($arabicFallback[$uri] ?? NULL);

    if (!$arTitle($src) && $ar) {
      echo "  main menu  \"$title\": Arabic title → $ar\n";
      if (!$dryRun) {
        $src->addTranslation('ar', ['title' => $ar] + $src->toArray())->save();
      }
    }

    if ($link) {
      $changes = [];
      if ($link->getTitle() !== $title) $changes[] = "title \"{$link->getTitle()}\" → \"$title\"";
      if ($link->link->uri !== $uri) $changes[] = "link {$link->link->uri} → $uri";
      if ((int) $link->getWeight() !== $weight) $changes[] = "position → " . ($weight + 1);
      if ($ar && $arTitle($link) !== $ar) $changes[] = "Arabic → $ar";
      if (!$link->isEnabled()) $changes[] = "enabled";
      echo $changes ? "  update     \"$title\": " . implode(', ', $changes) . "\n" : "  unchanged  \"$title\"\n";
      if ($changes && !$dryRun) {
        $link->set('title', $title);
        $link->set('link', ['uri' => $uri]);
        $link->set('weight', $weight);
        $link->set('enabled', TRUE);
        $link->save();
        if ($ar) {
          $tr = $link->hasTranslation('ar') ? $link->getTranslation('ar') : $link->addTranslation('ar', $link->toArray());
          $tr->set('title', $ar);
          $tr->save();
        }
      }
    }
    else {
      echo "  create     \"$title\" ($uri)" . ($ar ? " / $ar" : '') . "\n";
      if (!$dryRun) {
        $new = MenuLinkContent::create([
          'title' => $title,
          'link' => ['uri' => $uri],
          'menu_name' => $FOOTER,
          'parent' => 'menu_link_content:' . $footerParent->uuid(),
          'weight' => $weight,
          'enabled' => TRUE,
          'langcode' => 'en',
        ]);
        $new->save();
        if ($ar) {
          $new->addTranslation('ar', ['title' => $ar] + $new->toArray())->save();
        }
      }
    }
  }

  foreach ($pool as $left) {
    echo "  delete     \"{$left->getTitle()}\" ({$left->link->uri}) — not in the main menu\n";
    if (!$dryRun) {
      $left->delete();
    }
  }
  echo "\n";
}

echo $dryRun ? "Dry run — nothing was saved.\n" : "Done. Clear caches: drush cr\n";
