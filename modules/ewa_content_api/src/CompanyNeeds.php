<?php

namespace Drupal\ewa_content_api;

use Drupal\webform\Entity\Webform;

/**
 * Company Needs ("احتياج الشركات"): companies / sponsors ask for trainees in the academy's
 * specializations. Saved as submissions of the webform "ewa_company_needs" (Structure →
 * Webforms → Results), sent from the Next.js page /company-needs.
 *
 * Trainees are counted in cohorts of COHORT (15, 30, 45…), separately for men and women.
 */
class CompanyNeeds {

  public const WEBFORM = 'ewa_company_needs';
  public const COHORT = 15;

  /** key => [English, Arabic, track English, track Arabic] (keep in step with the Next.js lib/companyNeeds.ts) */
  public const SPECIALIZATIONS = [
    'desalination' => ['Desalination Plant Operation & Maintenance', 'تشغيل وصيانة محطات التحلية', 'Water track', 'مسار المياه'],
    'electrical' => ['Industrial Electricity', 'الكهرباء الصناعية', 'Electrical track', 'مسار الكهرباء'],
    'mechanical' => ['Industrial Mechanics', 'الميكانيكا الصناعية', 'Maintenance track', 'مسار الصيانة'],
    'instrumentation' => ['Instrumentation & Control', 'الأجهزة الدقيقة والتحكم', 'Automation track', 'مسار الأتمتة'],
    'solar' => ['Solar Energy Systems', 'أنظمة الطاقة الشمسية', 'Renewable energy track', 'مسار الطاقة المتجددة'],
    'safety' => ['Occupational Health & Safety', 'السلامة والصحة المهنية', 'Safety track', 'مسار السلامة'],
  ];

  /** key => [English, Arabic] */
  public const SECTORS = [
    'energy' => ['Energy & Utilities', 'الطاقة والمرافق'],
    'water' => ['Water & Desalination', 'المياه والتحلية'],
    'oil_gas' => ['Oil, Gas & Petrochemicals', 'النفط والغاز والبتروكيماويات'],
    'industry' => ['Manufacturing & Industry', 'الصناعة والتصنيع'],
    'construction' => ['Construction & Contracting', 'الإنشاءات والمقاولات'],
    'government' => ['Government & Semi-government', 'القطاع الحكومي وشبه الحكومي'],
    'other' => ['Other', 'أخرى'],
  ];

  /** Creates the webform when it doesn't exist yet (safe to run again). */
  public static function ensureWebform(): void {
    if (!\Drupal::moduleHandler()->moduleExists('webform') || Webform::load(self::WEBFORM)) {
      return;
    }
    $sectors = [];
    foreach (self::SECTORS as $key => [$en]) {
      $sectors[$key] = $en;
    }
    $elements = [
      'company' => [
        '#type' => 'webform_section', '#title' => 'Company information',
        'company_name' => ['#type' => 'textfield', '#title' => 'Company name', '#required' => TRUE, '#maxlength' => 200],
        'sector' => ['#type' => 'select', '#title' => 'Sector', '#options' => $sectors, '#required' => TRUE],
        'cr_number' => ['#type' => 'textfield', '#title' => 'Commercial registration number', '#maxlength' => 20],
        'city' => ['#type' => 'textfield', '#title' => 'City / work location', '#required' => TRUE, '#maxlength' => 120],
      ],
      'contact' => [
        '#type' => 'webform_section', '#title' => 'Contact person',
        'contact_name' => ['#type' => 'textfield', '#title' => 'Contact name', '#required' => TRUE, '#maxlength' => 150],
        'job_title' => ['#type' => 'textfield', '#title' => 'Job title', '#required' => TRUE, '#maxlength' => 150],
        'email' => ['#type' => 'email', '#title' => 'E-mail', '#required' => TRUE],
        'mobile' => ['#type' => 'tel', '#title' => 'Mobile', '#required' => TRUE],
      ],
      'needs' => [
        '#type' => 'webform_section', '#title' => 'Required specializations',
        'specializations' => ['#type' => 'textarea', '#title' => 'Specializations and trainees', '#required' => TRUE, '#rows' => 6, '#description' => 'One line per specialization: men / women.'],
        'specializations_json' => ['#type' => 'hidden', '#title' => 'Specializations (data)'],
        'total_trainees' => ['#type' => 'number', '#title' => 'Total trainees', '#min' => 0],
        'total_men' => ['#type' => 'number', '#title' => 'Men', '#min' => 0],
        'total_women' => ['#type' => 'number', '#title' => 'Women', '#min' => 0],
        'cohorts' => ['#type' => 'number', '#title' => 'Cohorts (15 trainees each)', '#min' => 0],
      ],
      'details' => [
        '#type' => 'webform_section', '#title' => 'Additional details',
        'start_date' => ['#type' => 'date', '#title' => 'Preferred start date'],
        'notes' => ['#type' => 'textarea', '#title' => 'Notes or special requirements', '#rows' => 4],
        'consent' => ['#type' => 'checkbox', '#title' => 'I agree that the academy\'s partnerships team may contact me about this request.', '#required' => TRUE],
      ],
    ];
    $webform = Webform::create([
      'id' => self::WEBFORM,
      'title' => 'EWA Company Needs',
      'description' => 'Companies and sponsors ask for trainees in the academy\'s specializations (Next.js page /company-needs).',
      'category' => 'EWA',
      'status' => 'open',
      'elements' => \Drupal\Core\Serialization\Yaml::encode($elements),
    ]);
    $settings = $webform->getSettings();
    $settings['confirmation_type'] = 'none';
    $settings['form_submit_once'] = TRUE;
    $webform->setSettings($settings);
    $webform->save();
  }

  /**
   * Checks the specializations sent by the site and fills in the readable list and the totals
   * (never trusted from the visitor). Returns field errors.
   */
  public static function prepare(array &$data): array {
    $errors = [];
    $items = json_decode((string) ($data['specializations_json'] ?? ''), TRUE);
    $clean = [];
    if (is_array($items)) {
      foreach ($items as $item) {
        $key = is_array($item) ? (string) ($item['key'] ?? '') : '';
        $men = is_array($item) ? (int) ($item['men'] ?? 0) : 0;
        $women = is_array($item) ? (int) ($item['women'] ?? 0) : 0;
        if (!isset(self::SPECIALIZATIONS[$key]) || isset($clean[$key])) {
          continue;
        }
        if ($men < 0 || $women < 0 || $men % self::COHORT || $women % self::COHORT || $men + $women === 0 || $men + $women > 3000) {
          $errors['specializations'] = 'invalid_count';
          continue;
        }
        $clean[$key] = ['key' => $key, 'men' => $men, 'women' => $women];
      }
    }
    if (!$clean && !isset($errors['specializations'])) {
      $errors['specializations'] = 'required';
    }
    if (!isset(self::SECTORS[$data['sector'] ?? ''])) {
      $errors['sector'] = 'required';
    }
    if (isset($data['mobile']) && !preg_match('/^(05\d{8}|\+?9665\d{8})$/', preg_replace('/[\s-]+/', '', (string) $data['mobile']))) {
      $errors['mobile'] = 'invalid';
    }
    if (!empty($data['start_date']) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $data['start_date'])) {
      $errors['start_date'] = 'invalid';
    }
    if (empty($data['consent']) || $data['consent'] === '0') {
      $errors['consent'] = 'required';
    }
    if ($errors) {
      return $errors;
    }

    $lines = [];
    $men = $women = 0;
    foreach ($clean as $item) {
      $lines[] = sprintf('%s: %d (men %d, women %d)', self::SPECIALIZATIONS[$item['key']][0], $item['men'] + $item['women'], $item['men'], $item['women']);
      $men += $item['men'];
      $women += $item['women'];
    }
    $data['specializations'] = implode("\n", $lines);
    $data['specializations_json'] = json_encode(array_values($clean));
    $data['total_men'] = (string) $men;
    $data['total_women'] = (string) $women;
    $data['total_trainees'] = (string) ($men + $women);
    $data['cohorts'] = (string) intdiv($men + $women, self::COHORT);
    $data['consent'] = '1';
    $data['mobile'] = preg_replace('/[\s-]+/', '', (string) $data['mobile']);
    return [];
  }

  public static function specializationLabel(string $key, string $lang): string {
    return self::SPECIALIZATIONS[$key][$lang === 'ar' ? 1 : 0] ?? $key;
  }

  public static function sectorLabel(string $key, string $lang): string {
    return self::SECTORS[$key][$lang === 'ar' ? 1 : 0] ?? $key;
  }

}
