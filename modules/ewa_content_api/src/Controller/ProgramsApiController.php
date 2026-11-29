<?php

namespace Drupal\ewa_content_api\Controller;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\path_alias\AliasRepositoryInterface;
use Drupal\ewa_content_api\Slug;
use Drupal\media\MediaInterface;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\TermInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Programs (content type "programs") for the Next.js Programs pages.
 *
 * GET /api/programs/{langcode}
 *   {
 *     "program_types": [{ "tid", "name", "description", "image": {…} | null, "url": "" | null, "count" }, …],
 *     "filters": {
 *       "program_type": [{ "tid": 9, "name": "Diploma Programs", "count": 6 }, …],
 *       "industry": […], "duration": […], "eligibility": […]
 *     },
 *     "programs": [{
 *       "nid", "slug", "href": "/programs/{slug}", "title", "summary",
 *       "image": { "mid", "image", "alt" } | null,
 *       "program_type": { "tid", "name" }, "industry": {…}, "duration": {…}, "eligibility": {…}
 *     }, …]
 *   }
 *   Terms in each filter list follow the vocabulary order (weight, then term ID), with the number of
 *   programs using them. Programs follow their Program Type order, then title.
 *
 * GET /api/program/{slug}/{langcode}    one program (404 JSON when not found)
 *   + "content" (HTML), "modules" (HTML), "gallery": [images], and the optional fields
 *   sub_title / credits / next_intake / location / length when the content type has them, and
 *   "map_link": { url, title } | null.
 *
 * The slug is the program's English URL alias (/programs/{slug}); without an alias it is made
 * from the English title.
 */
class ProgramsApiController extends ControllerBase {

  protected const BUNDLE = 'programs';

  /** filter key => [node field, vocabulary] */
  protected const FILTERS = [
    'program_type' => ['field_program_type', 'programs'],
    'industry' => ['field_industry', 'industry'],
    'duration' => ['field_duration', 'duration'],
    'eligibility' => ['field_eligibility', 'eligibility'],
  ];

  public function __construct(
    protected FileUrlGeneratorInterface $fileUrlGenerator,
    protected AliasRepositoryInterface $aliasRepository,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('file_url_generator'),
      $container->get('path_alias.repository'),
    );
  }

  /**
   * GET /api/programs/{langcode}
   */
  public function list(string $langcode): CacheableJsonResponse {
    $cache = $this->baseCache();
    $programs = [];
    $counts = [];
    foreach ($this->programsWithSlugs($cache) as $slug => $node) {
      if (!$node->hasTranslation($langcode)) {
        continue;
      }
      $node = $node->getTranslation($langcode);
      if (!$node->isPublished()) {
        continue;
      }
      $item = $this->serialize($node, $slug, $langcode, FALSE, $cache);
      foreach (array_keys(self::FILTERS) as $key) {
        if ($item[$key]) {
          $counts[$key][$item[$key]['tid']] = ($counts[$key][$item[$key]['tid']] ?? 0) + 1;
        }
      }
      $programs[] = $item;
    }

    // Program Type order (term weight), then title
    $typeOrder = [];
    $filters = [];
    $types = [];
    foreach (self::FILTERS as $key => [, $vid]) {
      $filters[$key] = [];
      foreach ($this->terms($vid, $cache) as $i => $term) {
        if ($key === 'program_type') {
          $typeOrder[(int) $term->id()] = $i;
          $types[] = $this->programType($term, $langcode, $counts[$key][(int) $term->id()] ?? 0, $cache);
        }
        $filters[$key][] = [
          'tid' => (int) $term->id(),
          'name' => $this->termName($term, $langcode),
          'count' => $counts[$key][(int) $term->id()] ?? 0,
        ];
      }
    }
    usort($programs, function (array $a, array $b) use ($typeOrder) {
      $ta = $typeOrder[$a['program_type']['tid'] ?? 0] ?? 999;
      $tb = $typeOrder[$b['program_type']['tid'] ?? 0] ?? 999;
      return $ta <=> $tb ?: strnatcasecmp($a['title'], $b['title']);
    });

    return (new CacheableJsonResponse(['filters' => $filters, 'program_types' => $types, 'programs' => $programs]))
      ->addCacheableDependency($cache);
  }

  /**
   * GET /api/program/{slug}/{langcode}
   */
  public function program(string $slug, string $langcode): CacheableJsonResponse {
    $cache = $this->baseCache();
    $node = $this->programsWithSlugs($cache)[$slug] ?? NULL;
    if (!$node || !$node->hasTranslation($langcode) || !$node->getTranslation($langcode)->isPublished()) {
      return (new CacheableJsonResponse(['message' => "No program \"$slug\" ($langcode)"], 404))->addCacheableDependency($cache);
    }
    return (new CacheableJsonResponse($this->serialize($node->getTranslation($langcode), $slug, $langcode, TRUE, $cache)))
      ->addCacheableDependency($cache);
  }

  protected function baseCache(): CacheableMetadata {
    return (new CacheableMetadata())
      ->addCacheTags(['node_list:' . self::BUNDLE, 'taxonomy_term_list', 'media_list'])
      ->addCacheContexts(['url.path', 'user.permissions']);
  }

  /**
   * Published programs keyed by slug.
   *
   * @return \Drupal\node\NodeInterface[]
   */
  protected function programsWithSlugs(CacheableMetadata $cache): array {
    $storage = $this->entityTypeManager()->getStorage('node');
    $nids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', self::BUNDLE)
      ->condition('status', 1)
      ->sort('nid', 'ASC')
      ->execute();

    $bySlug = [];
    foreach ($storage->loadMultiple($nids) as $node) {
      if (!$node instanceof NodeInterface) {
        continue;
      }
      $cache->addCacheableDependency($node);
      $base = $this->slugOf($node);
      $slug = $base;
      for ($n = 2; isset($bySlug[$slug]); $n++) {
        $slug = "$base-$n";
      }
      $bySlug[$slug] = $node;
    }
    return $bySlug;
  }

  /** "/programs/facilities-management" alias → "facilities-management"; else from the title. */
  protected function slugOf(NodeInterface $node): string {
    $original = $node->getUntranslated();
    $alias = $this->aliasRepository->lookupBySystemPath('/node/' . $node->id(), $original->language()->getId());
    if ($alias && preg_match('#/([^/]+)$#', $alias['alias'], $m)) {
      return $m[1];
    }
    return Slug::make((string) $original->label()) ?: 'program-' . $node->id();
  }

  /** @return \Drupal\taxonomy\TermInterface[] in vocabulary order */
  protected function terms(string $vid, CacheableMetadata $cache): array {
    $storage = $this->entityTypeManager()->getStorage('taxonomy_term');
    $tids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('vid', $vid)
      ->condition('status', 1)
      ->sort('weight')
      ->sort('tid')
      ->execute();
    $terms = array_values(array_filter($storage->loadMultiple($tids), fn($t) => $t instanceof TermInterface));
    foreach ($terms as $term) {
      $cache->addCacheableDependency($term);
    }
    return $terms;
  }

  /** A Program Type term (vocabulary "programs") with its text, image and link, for the home page tabs. */
  protected function programType(TermInterface $term, string $langcode, int $count, CacheableMetadata $cache): array {
    $t = $term->hasTranslation($langcode) ? $term->getTranslation($langcode) : $term;
    $description = html_entity_decode(strip_tags((string) $t->getDescription()), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $url = $t->hasField('field_url') && !$t->get('field_url')->isEmpty() ? trim((string) $t->get('field_url')->value) : '';
    return [
      'tid' => (int) $term->id(),
      'name' => (string) $t->label(),
      'description' => trim(preg_replace('/\s+/u', ' ', $description)),
      'image' => $this->mediaImages($t, 'field_image', $langcode, $cache)[0] ?? NULL,
      'url' => $url ?: NULL,
      'count' => $count,
    ];
  }

  protected function termName(TermInterface $term, string $langcode): string {
    return (string) ($term->hasTranslation($langcode) ? $term->getTranslation($langcode)->label() : $term->label());
  }

  protected function termRef(NodeInterface $node, string $field, string $langcode, CacheableMetadata $cache): ?array {
    if (!$node->hasField($field) || $node->get($field)->isEmpty()) {
      return NULL;
    }
    $term = $node->get($field)->entity;
    if (!$term instanceof TermInterface) {
      return NULL;
    }
    $cache->addCacheableDependency($term);
    return ['tid' => (int) $term->id(), 'name' => $this->termName($term, $langcode)];
  }

  /** First paragraph of the Content field, as plain text. */
  protected function summary(NodeInterface $node): string {
    if (!$node->hasField('field_content') || $node->get('field_content')->isEmpty()) {
      return '';
    }
    $html = (string) $node->get('field_content')->value;
    if (preg_match('#<p[^>]*>(.*?)</p>#si', $html, $m)) {
      $html = $m[1];
    }
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', $text));
  }

  protected function text(NodeInterface $node, string $field): ?string {
    if (!$node->hasField($field) || $node->get($field)->isEmpty()) {
      return NULL;
    }
    return Slug::fieldText($node, $field) ?: NULL;
  }

  protected function html(NodeInterface $node, string $field): string {
    if (!$node->hasField($field) || $node->get($field)->isEmpty()) {
      return '';
    }
    $item = $node->get($field)->first();
    return (string) ($item->processed ?? $item->value ?? '');
  }

  protected function serialize(NodeInterface $node, string $slug, string $langcode, bool $full, CacheableMetadata $cache): array {
    $data = [
      'nid' => (int) $node->id(),
      'slug' => $slug,
      'href' => "/programs/$slug",
      'title' => $node->label(),
      'summary' => $this->summary($node),
      'image' => $this->mediaImages($node, 'field_image', $langcode, $cache)[0] ?? NULL,
    ];
    foreach (self::FILTERS as $key => [$field]) {
      $data[$key] = $this->termRef($node, $field, $langcode, $cache);
    }
    if ($full) {
      $data['content'] = $this->html($node, 'field_content');
      $data['modules'] = $this->html($node, 'field_modules');
      $data['gallery'] = $this->mediaImages($node, 'field_gallery', $langcode, $cache);
      foreach (['sub_title', 'credits', 'next_intake', 'location', 'length'] as $f) {
        $data[$f] = $this->text($node, "field_$f");
      }
      $data['map_link'] = NULL;
      if ($node->hasField('field_map_link') && !$node->get('field_map_link')->isEmpty()) {
        $link = $node->get('field_map_link')->first();
        $data['map_link'] = ['url' => $link->getUrl()->toString(), 'title' => (string) $link->title];
      }
    }
    return $data;
  }

  protected function mediaImages(FieldableEntityInterface $node, string $field, string $langcode, CacheableMetadata $cache): array {
    if (!$node->hasField($field)) {
      return [];
    }
    $out = [];
    foreach ($node->get($field) as $item) {
      $media = $item->entity;
      if (!$media instanceof MediaInterface) {
        continue;
      }
      if ($media->hasTranslation($langcode)) {
        $media = $media->getTranslation($langcode);
      }
      if (!$media->access('view')) {
        continue;
      }
      $cache->addCacheableDependency($media);
      $source = $media->getSource()->getConfiguration()['source_field'] ?? 'field_media_image';
      $file = $media->hasField($source) ? $media->get($source)->entity : NULL;
      if (!$file) {
        continue;
      }
      $cache->addCacheableDependency($file);
      $out[] = [
        'mid' => (int) $media->id(),
        'image' => $this->fileUrlGenerator->generateString($file->getFileUri()),
        'alt' => (string) ($media->get($source)->alt ?? ''),
      ];
    }
    return $out;
  }

}
