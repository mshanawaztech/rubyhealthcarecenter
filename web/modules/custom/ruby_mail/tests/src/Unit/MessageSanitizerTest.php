<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_mail\Unit;

use Drupal\ruby_mail\MessageSanitizer;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Received email is made safe before it is shown to staff.
 */
#[Group('ruby_mail')]
final class MessageSanitizerTest extends UnitTestCase {

  /**
   * Scripts, styles, images, forms and event handlers are removed.
   */
  public function testDangerousMarkupIsRemoved(): void {
    $html = '<html><head><title>T</title><style>body{display:none}</style></head><body>'
      . '<p onclick="steal()">Hello <b>there</b></p>'
      . '<script>alert(1)</script>'
      . '<img src="https://tracker.example/pixel.gif">'
      . '<form action="https://evil.example"><input name="pw"></form>'
      . '<iframe src="https://evil.example"></iframe>'
      . '</body></html>';
    $out = MessageSanitizer::html($html);
    $this->assertStringContainsString('Hello <b>there</b>', $out);
    $removed = [
      'script', 'alert(1)', 'onclick', '<img', 'tracker.example',
      '<form', '<input', '<iframe', 'display:none', '<title',
    ];
    foreach ($removed as $bad) {
      $this->assertStringNotContainsString($bad, $out);
    }
  }

  /**
   * Links open safely in a new tab; javascript links lose their target.
   */
  public function testLinks(): void {
    $out = MessageSanitizer::html('<a href="https://example.com/x">ok</a> <a href="javascript:alert(1)">bad</a>');
    $this->assertStringContainsString('href="https://example.com/x"', $out);
    $this->assertStringContainsString('rel="noopener noreferrer nofollow"', $out);
    $this->assertStringContainsString('target="_blank"', $out);
    $this->assertStringNotContainsString('javascript', $out);
  }

  /**
   * Plain text is escaped and keeps its line breaks.
   */
  public function testText(): void {
    $this->assertSame('a &lt;b&gt;<br />' . "\n" . 'c', MessageSanitizer::text("a <b>\nc"));
  }

  /**
   * Replies quote the original line by line.
   */
  public function testQuote(): void {
    $this->assertSame("\n\nOn Monday, A wrote:\n> one\n> two", MessageSanitizer::quote("one\ntwo\n", 'On Monday, A wrote:'));
  }

  /**
   * HTML-only email becomes readable text for quoting.
   */
  public function testHtmlToText(): void {
    $this->assertSame("Hi &\nthere", MessageSanitizer::htmlToText('<style>x{}</style><p>Hi &amp;</p><p>there</p>'));
  }

}
