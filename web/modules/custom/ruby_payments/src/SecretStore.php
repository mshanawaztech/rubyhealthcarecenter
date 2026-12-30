<?php

declare(strict_types=1);

namespace Drupal\ruby_payments;

use Drupal\Core\Site\Settings;
use Drupal\Core\State\StateInterface;

/**
 * Gateway keys, entered once by an administrator and kept encrypted.
 *
 * Values are AES-256-GCM encrypted in the site's state (never in config
 * exports), with a key derived from the hash salt in settings.php, so a
 * database copy alone does not reveal them.
 */
final class SecretStore {

  /**
   * The state key.
   */
  private const KEY = 'ruby_payments.secrets';

  /**
   * Constructs the store.
   *
   * @param \Drupal\Core\State\StateInterface $state
   *   The state store.
   */
  public function __construct(private readonly StateInterface $state) {}

  /**
   * One secret, decrypted, or '' if not set or unreadable.
   */
  public function get(string $gateway, string $name): string {
    $all = (array) $this->state->get(self::KEY, []);
    $raw = base64_decode((string) ($all[$gateway][$name] ?? ''), TRUE);
    if ($raw === FALSE || strlen($raw) < 29) {
      return '';
    }
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === FALSE ? '' : $plain;
  }

  /**
   * Whether a secret is saved.
   */
  public function has(string $gateway, string $name): bool {
    return $this->get($gateway, $name) !== '';
  }

  /**
   * Saves one secret encrypted; an empty value removes it.
   */
  public function set(string $gateway, string $name, string $value): void {
    $all = (array) $this->state->get(self::KEY, []);
    if ($value === '') {
      unset($all[$gateway][$name]);
    }
    else {
      $iv = random_bytes(12);
      $tag = '';
      $cipher = openssl_encrypt($value, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag);
      if ($cipher === FALSE) {
        throw new \RuntimeException('The key could not be encrypted.');
      }
      $all[$gateway][$name] = base64_encode($iv . $tag . $cipher);
    }
    $this->state->set(self::KEY, $all);
  }

  /**
   * Removes every saved secret for a gateway.
   */
  public function forget(string $gateway): void {
    $all = (array) $this->state->get(self::KEY, []);
    unset($all[$gateway]);
    $this->state->set(self::KEY, $all);
  }

  /**
   * The encryption key, from the site's hash salt.
   */
  private function key(): string {
    return hash_hmac('sha256', 'ruby_payments.secrets', Settings::getHashSalt(), TRUE);
  }

}
