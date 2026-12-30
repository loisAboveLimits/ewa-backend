<?php

namespace Drupal\ewa_content_api;

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\language\Entity\ContentLanguageSettings;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;

/**
 * FAQ (content type "faq") for the Next.js page /faq, in English and Arabic.
 *
 * One node per question:
 *   Question          node title (translatable)
 *   Answer            field_content, full HTML (translatable) — paragraphs, bullet lists, links
 *   Link              field_faq_link, a button-style link under the answer (translatable), e.g.
 *                     /sponsors "Send a sponsorship request"; leave empty for none
 *   Order             field_weigth, lower first (same in both languages)
 *   Anchor            field_slug, the id in the page address (/faq#become-sponsor); filled from
 *                     the English question when left empty
 *
 * Served by GET /api/faq/{langcode} (Controller\FaqApiController).
 */
class Faq {

  public const BUNDLE = 'faq';

  /** Seed content: the questions the website showed before the FAQ moved to Drupal. */
  public const SEED = __DIR__ . '/../content/faq.json';

  /** Creates the content type, its fields and its form / display settings (safe to run again). */
  public static function ensureContentType(): void {
    if (!NodeType::load(self::BUNDLE)) {
      NodeType::create([
        'type' => self::BUNDLE,
        'name' => 'FAQ',
        'description' => 'Frequently asked questions on the website\'s FAQ page (/faq). One question per item; translate each into Arabic.',
        'new_revision' => TRUE,
        'display_submitted' => FALSE,
        'preview_mode' => 0,
      ])->save();
    }

    // the title field is the question
    $fields = \Drupal::service('entity_field.manager')->getBaseFieldDefinitions('node');
    $title = $fields['title']->getConfig(self::BUNDLE);
    if ($title->getLabel() !== 'Question') {
      $title->setLabel('Question')->save();
    }

    // Answer (shared storage field_content: long text)
    self::ensureField('field_content', 'text_long', [], 'Answer', TRUE, TRUE, ['allowed_formats' => ['full_html']],
      'The answer. Use bullet lists where needed.');

    // Link under the answer
    if (!FieldStorageConfig::loadByName('node', 'field_faq_link')) {
      FieldStorageConfig::create([
        'field_name' => 'field_faq_link',
        'entity_type' => 'node',
        'type' => 'link',
        'cardinality' => 1,
        'translatable' => TRUE,
      ])->save();
    }
    self::ensureField('field_faq_link', 'link', [], 'Link under the answer', FALSE, TRUE,
      ['link_type' => 17, 'title' => 2],
      'Optional. A page of the website, e.g. /sponsors or /programs, and the text of the link. Leave empty for no link.');

    // Order (shared storage field_weigth: integer)
    self::ensureField('field_weigth', 'integer', [], 'Order', FALSE, FALSE, [],
      'Lower numbers come first (10, 20, 30…). The same order is used in English and Arabic.');

    // Anchor (shared storage field_slug)
    self::ensureField('field_slug', 'string', [], 'Anchor', FALSE, FALSE, [],
      'The id in the page address, e.g. become-sponsor for /faq#become-sponsor. Filled in from the English question when left empty.');

    // English + Arabic, like the other content types
    if (\Drupal::moduleHandler()->moduleExists('language')) {
      $settings = ContentLanguageSettings::loadByEntityTypeBundle('node', self::BUNDLE);
      $settings->setDefaultLangcode('site_default')->setLanguageAlterable(TRUE);
      if (\Drupal::moduleHandler()->moduleExists('content_translation')) {
        $settings->setThirdPartySetting('content_translation', 'enabled', TRUE);
      }
      $settings->save();
      if (\Drupal::moduleHandler()->moduleExists('content_translation')) {
        \Drupal::service('content_translation.manager')->setEnabled('node', self::BUNDLE, TRUE);
        \Drupal::service('router.builder')->setRebuildNeeded();
      }
    }

    // edit form
    $form = EntityFormDisplay::load('node.' . self::BUNDLE . '.default')
      ?? EntityFormDisplay::create(['targetEntityType' => 'node', 'bundle' => self::BUNDLE, 'mode' => 'default', 'status' => TRUE]);
    $form
      ->setComponent('title', ['type' => 'string_textfield', 'weight' => 0, 'settings' => ['size' => 80]])
      ->setComponent('field_content', ['type' => 'text_textarea', 'weight' => 1, 'settings' => ['rows' => 8]])
      ->setComponent('field_faq_link', ['type' => 'link_default', 'weight' => 2])
      ->setComponent('field_weigth', ['type' => 'number', 'weight' => 3])
      ->setComponent('field_slug', ['type' => 'string_textfield', 'weight' => 4, 'settings' => ['size' => 40]])
      ->setComponent('langcode', ['type' => 'language_select', 'weight' => 5])
      ->setComponent('status', ['type' => 'boolean_checkbox', 'weight' => 20, 'settings' => ['display_label' => TRUE]]);
    foreach (['uid', 'created', 'promote', 'sticky', 'path'] as $hidden) {
      $form->removeComponent($hidden);
    }
    $form->save();

    // Drupal's own node page (the website shows the FAQ from the API)
    $view = EntityViewDisplay::load('node.' . self::BUNDLE . '.default')
      ?? EntityViewDisplay::create(['targetEntityType' => 'node', 'bundle' => self::BUNDLE, 'mode' => 'default', 'status' => TRUE]);
    $view
      ->setComponent('field_content', ['type' => 'text_default', 'label' => 'hidden', 'weight' => 0])
      ->setComponent('field_faq_link', ['type' => 'link', 'label' => 'hidden', 'weight' => 1])
      ->removeComponent('field_weigth')
      ->removeComponent('field_slug')
      ->save();
  }

  /** Adds a field to the FAQ content type when it isn't there yet (creating its storage if needed). */
  private static function ensureField(string $name, string $type, array $storageSettings, string $label, bool $required, bool $translatable, array $settings, string $description): void {
    if (!FieldStorageConfig::loadByName('node', $name)) {
      FieldStorageConfig::create([
        'field_name' => $name,
        'entity_type' => 'node',
        'type' => $type,
        'settings' => $storageSettings,
        'cardinality' => 1,
      ])->save();
    }
    if (FieldConfig::loadByName('node', self::BUNDLE, $name)) {
      return;
    }
    FieldConfig::create([
      'field_name' => $name,
      'entity_type' => 'node',
      'bundle' => self::BUNDLE,
      'label' => $label,
      'description' => $description,
      'required' => $required,
      'translatable' => $translatable,
      'settings' => $settings,
    ])->save();
  }

  /**
   * Adds the seed questions (content/faq.json), English with the Arabic translation, when the site
   * has no FAQ yet. Returns how many were added (0 when FAQs already exist).
   */
  public static function seed(): int {
    $existing = \Drupal::entityQuery('node')->accessCheck(FALSE)->condition('type', self::BUNDLE)->count()->execute();
    if ($existing || !is_file(self::SEED)) {
      return 0;
    }
    $items = json_decode((string) file_get_contents(self::SEED), TRUE) ?: [];
    $arabic = \Drupal::languageManager()->getLanguage('ar') !== NULL;
    $added = 0;

    foreach ($items as $item) {
      $node = Node::create([
        'type' => self::BUNDLE,
        'langcode' => 'en',
        'uid' => 1,
        'status' => 1,
        'title' => $item['en']['question'],
        'field_content' => ['value' => $item['en']['answer'], 'format' => 'full_html'],
        'field_faq_link' => self::link($item['en']['link'] ?? NULL),
        'field_weigth' => (int) $item['weight'],
        'field_slug' => $item['id'],
      ]);
      if ($arabic && !empty($item['ar'])) {
        $node->addTranslation('ar', [
          'title' => $item['ar']['question'],
          'status' => 1,
          'uid' => 1,
          'field_content' => ['value' => $item['ar']['answer'], 'format' => 'full_html'],
          'field_faq_link' => self::link($item['ar']['link'] ?? NULL),
        ]);
      }
      $node->save();
      $added++;
    }
    return $added;
  }

  private static function link(?array $link): array {
    return $link ? [['uri' => $link['uri'], 'title' => $link['title']]] : [];
  }

}
