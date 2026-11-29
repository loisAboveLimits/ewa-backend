<?php

/**
 * @file
 * Gives every link of a menu its own weight (0, 1, 2 … per level), in the order the menu has
 * now in its default language (English). Links with the same weight are sorted by title, and
 * titles sort differently in each language — that is why the Arabic menu came out in another
 * order. Run this, then menu-export.php, then menu-import.php on the other site.
 *
 *   drush php:script scripts/menu-fix-order.php                      → front + frontend-footer
 *   drush php:script scripts/menu-fix-order.php -- frontend-footer   → only this menu
 */

use Drupal\menu_link_content\Entity\MenuLinkContent;

$menus = $extra ?: ['front', 'frontend-footer'];

foreach ($menus as $menuName) {
  $ids = \Drupal::entityQuery('menu_link_content')->accessCheck(FALSE)->condition('menu_name', $menuName)->execute();
  $links = MenuLinkContent::loadMultiple($ids);
  if (!$links) {
    echo "  ! menu \"$menuName\" has no links\n";
    continue;
  }
  // group by parent, keep the current (English) order: weight, then English title
  $byParent = [];
  foreach ($links as $link) {
    $byParent[(string) $link->getParentId()][] = $link;
  }
  $changed = 0;
  foreach ($byParent as $siblings) {
    usort($siblings, fn($a, $b) => [$a->getWeight(), $a->getUntranslated()->getTitle()] <=> [$b->getWeight(), $b->getUntranslated()->getTitle()]);
    foreach ($siblings as $i => $link) {
      if ((int) $link->getWeight() !== $i) {
        $link->set('weight', $i)->save();
        $changed++;
      }
    }
  }
  echo "Menu \"$menuName\": " . count($links) . " links, $changed weights changed.\n";
}
\Drupal::service('plugin.manager.menu.link')->rebuild();
echo "Done. Now run: drush cr\n";
