<?php

namespace Drupal\ewa_content_api\Controller;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\ewa_content_api\Faq;
use Drupal\ewa_content_api\Slug;
use Drupal\node\NodeInterface;

/**
 * FAQ (content type "faq", see \Drupal\ewa_content_api\Faq) for the Next.js page /faq.
 *
 * GET /api/faq/{langcode}   every published question, by Order (field_weigth), then node id
 *
 * Each item: nid, id (anchor, e.g. "become-sponsor"), question, answer (HTML), lang (language
 * actually returned), weight, link ({ url, label, external } or null). url is a site path such as
 * "/sponsors" for links to the website's own pages. A question without a translation in
 * {langcode} comes back in its original language.
 */
class FaqApiController extends ControllerBase {

  public function list(string $langcode): CacheableJsonResponse {
    $cache = (new CacheableMetadata())
      ->addCacheTags(['node_list:' . Faq::BUNDLE])
      ->addCacheContexts(['url.path', 'user.permissions']);

    $storage = $this->entityTypeManager()->getStorage('node');
    $nids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', Faq::BUNDLE)
      ->condition('status', 1)
      ->execute();

    $items = [];
    foreach ($storage->loadMultiple($nids) as $node) {
      /** @var \Drupal\node\NodeInterface $node */
      $cache->addCacheableDependency($node);
      if ($node->hasTranslation($langcode)) {
        $node = $node->getTranslation($langcode);
      }
      if (!$node->isPublished() || !$node->access('view')) {
        continue;
      }
      $items[] = $this->serialize($node);
    }
    usort($items, fn(array $a, array $b) => $a['weight'] <=> $b['weight'] ?: $a['nid'] <=> $b['nid']);

    return (new CacheableJsonResponse($items))->addCacheableDependency($cache);
  }

  private function serialize(NodeInterface $node): array {
    $anchor = $node->hasField('field_slug') ? trim((string) $node->getUntranslated()->get('field_slug')->value) : '';
    if ($anchor === '') {
      $anchor = Slug::make((string) $node->getUntranslated()->label()) ?: 'faq-' . $node->id();
    }

    $answer = $node->hasField('field_content') ? $node->get('field_content')->first() : NULL;
    $html = '';
    if ($answer && $answer->value !== NULL) {
      $html = (string) check_markup($answer->value, $answer->format ?: 'full_html', $node->language()->getId());
    }

    return [
      'nid' => (int) $node->id(),
      'id' => $anchor,
      'question' => (string) $node->label(),
      'answer' => trim($html),
      'lang' => $node->language()->getId(),
      'weight' => $node->hasField('field_weigth') ? (int) $node->getUntranslated()->get('field_weigth')->value : 0,
      'link' => $this->link($node),
    ];
  }

  /** The "Link under the answer": a site path for the website's own pages, else the full address. */
  private function link(NodeInterface $node): ?array {
    if (!$node->hasField('field_faq_link') || $node->get('field_faq_link')->isEmpty()) {
      return NULL;
    }
    $item = $node->get('field_faq_link')->first();
    $uri = (string) $item->uri;
    $label = trim((string) $item->title);
    $external = (bool) preg_match('#^https?://#i', $uri);

    if (str_starts_with($uri, 'internal:')) {
      $url = substr($uri, strlen('internal:'));
    }
    elseif ($external) {
      $url = $uri;
    }
    else {
      // entity:node/12 and similar: Drupal's path, without Drupal's own base path / language prefix
      try {
        $url = Url::fromUri($uri, ['language' => $node->language()])->toString();
        $base = rtrim(base_path(), '/');
        if ($base !== '' && str_starts_with($url, $base . '/')) {
          $url = substr($url, strlen($base));
        }
        $url = preg_replace('#^/(en|ar)(?=/|$)#', '', $url) ?: '/';
      }
      catch (\Throwable) {
        return NULL;
      }
    }

    if ($url === '' || $url === '<front>' || $url === 'route:<nolink>') {
      $url = '/';
    }
    return ['url' => $url, 'label' => $label !== '' ? $label : $url, 'external' => $external];
  }

}
