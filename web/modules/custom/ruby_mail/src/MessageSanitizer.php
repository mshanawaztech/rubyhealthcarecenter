<?php

declare(strict_types=1);

namespace Drupal\ruby_mail;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Xss;

/**
 * Makes received email safe to show inside the admin area.
 *
 * Scripts, styles, forms, frames and images are removed, so a message cannot
 * run code, restyle the page or report back that it was opened (remote
 * images are how senders track that). Links open in a new tab and do not
 * tell the other site which admin page they came from.
 */
final class MessageSanitizer {

  /**
   * Tags kept in HTML email. No img, style, form, iframe or script.
   */
  private const ALLOWED_TAGS = [
    'a', 'abbr', 'b', 'blockquote', 'br', 'caption', 'cite', 'code', 'dd',
    'del', 'div', 'dl', 'dt', 'em', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr',
    'i', 'li', 'ol', 'p', 'pre', 'q', 's', 'small', 'span', 'strong', 'sub',
    'sup', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul',
  ];

  /**
   * HTML email as safe markup.
   */
  public static function html(string $html): string {
    // Drop whole blocks whose text would otherwise be left behind.
    $html = preg_replace('#<(head|style|script|title|noscript|template)\b[^>]*>.*?</\1\s*>#is', '', $html) ?? '';
    $html = Xss::filter($html, self::ALLOWED_TAGS);
    $dom = Html::load($html);
    foreach ($dom->getElementsByTagName('a') as $link) {
      $href = trim($link->getAttribute('href'));
      if ($href === '' || !preg_match('#^(https?:|mailto:|tel:)#i', $href)) {
        $link->removeAttribute('href');
        continue;
      }
      $link->setAttribute('target', '_blank');
      $link->setAttribute('rel', 'noopener noreferrer nofollow');
    }
    return Html::serialize($dom);
  }

  /**
   * Plain-text email as safe markup with line breaks kept.
   */
  public static function text(string $text): string {
    return nl2br(Html::escape($text));
  }

  /**
   * The text of a message for quoting in a reply.
   */
  public static function quote(string $text, string $intro): string {
    $lines = preg_split('/\R/', rtrim($text)) ?: [];
    return "\n\n" . $intro . "\n" . implode("\n", array_map(fn($line) => '> ' . $line, $lines));
  }

  /**
   * Plain text from HTML, for quoting replies to HTML-only email.
   */
  public static function htmlToText(string $html): string {
    $html = preg_replace('#<(head|style|script|title)\b[^>]*>.*?</\1\s*>#is', '', $html) ?? '';
    $html = preg_replace('#<(br|/p|/div|/tr|/li|/h[1-6])\b[^>]*>#i', "\n", $html) ?? '';
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $text) ?? '') ?? '');
  }

}
