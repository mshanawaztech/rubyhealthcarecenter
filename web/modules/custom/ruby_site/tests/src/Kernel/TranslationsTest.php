<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_site\Kernel;

use Drupal\Component\Gettext\PoItem;
use Drupal\Component\Gettext\PoStreamReader;
use Drupal\Component\Serialization\Yaml;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\locale\Gettext;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The Telugu, Hindi and Urdu translations are complete, safe and importable.
 *
 * These checks stand in for a line-by-line review: a new or changed English
 * string on a public page fails here until all three languages have it.
 */
#[Group('ruby_site')]
#[RunTestsInSeparateProcesses]
final class TranslationsTest extends KernelTestBase {

  /**
   * The languages of the public site.
   */
  private const LANGUAGES = ['te', 'hi', 'ur'];

  /**
   * Templates whose text visitors see.
   */
  private const TEMPLATES = [
    'modules/custom/ruby_site/templates/pages/ruby-home.html.twig',
    'modules/custom/ruby_site/templates/pages/ruby-services.html.twig',
    'modules/custom/ruby_site/templates/pages/ruby-doctors.html.twig',
    'modules/custom/ruby_site/templates/pages/ruby-health-camp.html.twig',
    'modules/custom/ruby_site/templates/pages/ruby-contact.html.twig',
    'modules/custom/ruby_site/templates/pages/ruby-privacy.html.twig',
    'modules/custom/ruby_site/templates/pages/ruby-terms.html.twig',
    'modules/custom/ruby_site/templates/pages/ruby-disclaimer.html.twig',
    'modules/custom/ruby_site/templates/pages/ruby-accessibility.html.twig',
    'modules/custom/ruby_site/templates/ruby-clinic-contact.html.twig',
    'themes/custom/ruby/templates/page.html.twig',
    'themes/custom/ruby/templates/html.html.twig',
    'themes/custom/ruby/templates/components/ruby-translate.html.twig',
    'themes/custom/ruby/templates/components/ruby-site-alerts.html.twig',
    'themes/custom/ruby/templates/components/ruby-footer.html.twig',
  ];

  /**
   * Code whose text visitors see (all of each file).
   */
  private const CODE = [
    'modules/custom/ruby_site/src/Seo.php',
    'modules/custom/ruby_booking/src/Form/BookingForm.php',
    'modules/custom/ruby_booking/src/Form/MyBookingsForm.php',
    'modules/custom/ruby_booking/src/Form/CancelBookingForm.php',
    'modules/custom/ruby_booking/src/Form/ChangeBookingForm.php',
    'modules/custom/ruby_booking/src/Controller/BookingController.php',
    'modules/custom/ruby_engage/src/Controller/TurnController.php',
    'modules/custom/ruby_engage/src/Form/FeedbackForm.php',
    'themes/custom/ruby/ruby.theme',
  ];

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'language', 'locale'];

  /**
   * Every entry is translated, keeps its placeholders and its HTML tags.
   */
  public function testFilesAreCompleteAndSafe(): void {
    foreach (self::LANGUAGES as $langcode) {
      $items = $this->items($langcode);
      $this->assertGreaterThan(200, count($items), "$langcode.po has the public strings.");
      foreach ($items as $item) {
        $source = $item->getSource();
        $label = "$langcode: " . (is_array($source) ? $source[0] : $source);
        $sources = (array) $source;
        $translations = (array) $item->getTranslation();
        $this->assertCount(count($sources), array_filter($translations, fn($t) => trim((string) $t) !== ''), "$label is translated.");
        foreach ($sources as $i => $text) {
          $translation = (string) $translations[$i];
          $this->assertSame($this->placeholders($text), $this->placeholders($translation), "$label keeps its placeholders.");
          $this->assertSame($this->tags($text), $this->tags($translation), "$label keeps its HTML tags.");
          $this->assertStringNotContainsString('{L}', $translation, "$label has no unfilled link.");
        }
      }
    }
  }

  /**
   * Every string on the public pages has all three translations.
   */
  public function testPublicStringsAreCovered(): void {
    $expected = [];
    foreach (self::TEMPLATES as $path) {
      $expected += $this->twigStrings((string) file_get_contents(DRUPAL_ROOT . '/' . $path), $path);
    }
    foreach (self::CODE as $path) {
      $expected += $this->phpStrings((string) file_get_contents(DRUPAL_ROOT . '/' . $path), $path);
    }
    $webform = Yaml::decode((string) file_get_contents(DRUPAL_ROOT . '/../config/sync/webform.webform.callback_request.yml'));
    foreach (Yaml::decode($webform['elements']) as $key => $element) {
      foreach (['#title', '#description', '#pattern_error', '#required_error', '#text', '#submit__label'] as $property) {
        // The actions' own title is never shown; their button label is.
        if (!isset($element[$property]) || ($property === '#title' && ($element['#type'] ?? '') === 'webform_actions')) {
          continue;
        }
        $expected[$element[$property]] = "call-back form: $key";
      }
      foreach ($element['#options'] ?? [] as $label) {
        $expected[$label] = "call-back form: $key";
      }
    }
    $expected[$webform['settings']['confirmation_message']] = 'call-back form: confirmation';
    $this->assertGreaterThan(150, count($expected));

    foreach (self::LANGUAGES as $langcode) {
      $known = [];
      foreach ($this->items($langcode) as $item) {
        $known[(string) ((array) $item->getSource())[0]] = TRUE;
      }
      foreach ($expected as $string => $where) {
        $this->assertArrayHasKey($string, $known, "\"$string\" ($where) is missing from $langcode.po.");
      }
    }
  }

  /**
   * Drupal imports each file, and the words come out in that language.
   */
  public function testFilesImport(): void {
    $this->installSchema('locale', ['locales_source', 'locales_target', 'locales_location', 'locale_file']);
    $samples = [
      'te' => 'అపాయింట్‌మెంట్ బుక్ చేయండి',
      'hi' => 'अपॉइंटमेंट बुक करें',
      'ur' => 'اپائنٹمنٹ بک کریں',
    ];
    foreach (self::LANGUAGES as $langcode) {
      ConfigurableLanguage::createFromLangcode($langcode)->save();
      $file = (object) [
        'uri' => DRUPAL_ROOT . '/modules/custom/ruby_site/translations/' . $langcode . '.po',
        'langcode' => $langcode,
      ];
      $report = Gettext::fileToDatabase($file, [
        'customized' => 1,
        'overwrite_options' => ['customized' => TRUE, 'not_customized' => TRUE],
      ]);
      $this->assertGreaterThan(200, $report['additions'], "$langcode.po imports.");
      $this->assertSame(0, $report['skips'], "$langcode.po: no entry refused as unsafe HTML.");
      $translator = $this->container->get('string_translation');
      $translator->reset();
      $this->assertSame($samples[$langcode], (string) $translator->translate('Book an appointment', [], ['langcode' => $langcode]));
    }
    $telugu = ['langcode' => 'te'];
    $this->assertSame('ఈరోజు, @date', (string) $translator->translate('Today, @date', [], $telugu));
    $weekday = ['langcode' => 'te', 'context' => 'Abbreviated weekday'];
    $this->assertSame('సోమ', (string) $translator->translate('Mon', [], $weekday));
  }

  /**
   * The exported language config: prefixes, Urdu right to left, no downloads.
   */
  public function testLanguageConfig(): void {
    $sync = DRUPAL_ROOT . '/../config/sync/';
    $negotiation = Yaml::decode((string) file_get_contents($sync . 'language.negotiation.yml'));
    $this->assertSame(['en' => '', 'te' => 'te', 'hi' => 'hi', 'ur' => 'ur'], $negotiation['url']['prefixes']);
    foreach (self::LANGUAGES as $langcode) {
      $language = Yaml::decode((string) file_get_contents($sync . "language.entity.$langcode.yml"));
      $this->assertSame($langcode === 'ur' ? 'rtl' : 'ltr', $language['direction'], "$langcode direction.");
    }
    $locale = Yaml::decode((string) file_get_contents($sync . 'locale.settings.yml'));
    $this->assertFalse($locale['translation']['import_enabled'], 'No downloads from localize.drupal.org.');
  }

  /**
   * Entries of one .po file.
   *
   * @return \Drupal\Component\Gettext\PoItem[]
   *   The entries.
   */
  private function items(string $langcode): array {
    $reader = new PoStreamReader();
    $reader->setURI(DRUPAL_ROOT . '/modules/custom/ruby_site/translations/' . $langcode . '.po');
    $reader->open();
    $items = [];
    while (($item = $reader->readItem()) instanceof PoItem) {
      $items[] = $item;
    }
    return $items;
  }

  /**
   * Placeholders and tokens in a string, sorted.
   */
  private function placeholders(string $text): array {
    preg_match_all('/[@%:][a-z_]+|\[webform_submission:[a-z:_]+\]/', $text, $matches);
    $found = array_values(array_unique($matches[0]));
    sort($found);
    return $found;
  }

  /**
   * HTML tag names in a string, in order.
   */
  private function tags(string $text): array {
    preg_match_all('#</?([a-z]+)#', $text, $matches);
    return $matches[1];
  }

  /**
   * Strings a template translates.
   */
  private function twigStrings(string $source, string $where): array {
    $found = [];
    preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'\\|t\\b/", $source, $matches);
    foreach ($matches[1] as $string) {
      $found[str_replace("\\'", "'", $string)] = $where;
    }
    preg_match_all('/{%\s*trans\s*%}(.*?){%\s*endtrans\s*%}/s', $source, $matches);
    foreach ($matches[1] as $string) {
      $found[trim((string) preg_replace('/\s+/', ' ', $string))] = $where;
    }
    return $found;
  }

  /**
   * Literal strings code passes to $this->t() and formatPlural().
   */
  private function phpStrings(string $source, string $where): array {
    $found = [];
    preg_match_all("/(?<![A-Za-z_>])(?:\\\$this->t|t|new TranslatableMarkup)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $source, $matches);
    foreach ($matches[1] as $string) {
      $found[str_replace("\\'", "'", $string)] = $where;
    }
    preg_match_all("/formatPlural\\([^,]+,\\s*'((?:[^'\\\\]|\\\\.)*)'/", $source, $matches);
    foreach ($matches[1] as $string) {
      $found[str_replace("\\'", "'", $string)] = $where;
    }
    return $found;
  }

}
