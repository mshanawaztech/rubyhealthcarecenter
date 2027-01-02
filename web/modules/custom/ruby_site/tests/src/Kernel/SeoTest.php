<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_site\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ruby_site\Seo;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Search descriptions, private pages and doctor specialties.
 */
#[Group('ruby_site')]
#[RunTestsInSeparateProcesses]
final class SeoTest extends KernelTestBase {

  /**
   * Every public page and the home page have a search description.
   */
  public function testDescriptions(): void {
    $this->assertNotNull(Seo::description(NULL, TRUE), 'Home page.');
    foreach (Seo::PUBLIC_ROUTES as $route) {
      $description = Seo::description($route);
      $this->assertNotNull($description, $route);
      $length = mb_strlen((string) $description);
      $this->assertLessThanOrEqual(160, $length, "$route fits in a search result.");
      $this->assertGreaterThan(40, $length, "$route says enough.");
    }
    $this->assertNull(Seo::description('ruby_booking.manage'), 'Private pages get none.');
  }

  /**
   * Pages for one person are kept out of search; public pages are not.
   */
  public function testPrivatePages(): void {
    foreach (Seo::PRIVATE_ROUTES as $route) {
      $this->assertTrue(Seo::isPrivate($route), $route);
      $this->assertNotContains($route, Seo::PUBLIC_ROUTES, "$route is not also public.");
    }
    $this->assertTrue(Seo::isPrivate('any.route', TRUE), 'Any page with a private token.');
    $this->assertFalse(Seo::isPrivate('ruby_booking.book'));
    $this->assertFalse(Seo::isPrivate(NULL));
  }

  /**
   * Free-text specialities map to schema.org values.
   */
  public function testSpecialties(): void {
    $this->assertSame(['PrimaryCare'], Seo::specialties('General Medicine'));
    $this->assertSame(['Pediatric'], Seo::specialties('Paediatrics'));
    $this->assertSame(['PrimaryCare', 'Pediatric'], Seo::specialties('General physician and child specialist'));
    $this->assertSame([], Seo::specialties('Dermatology'));
  }

}
