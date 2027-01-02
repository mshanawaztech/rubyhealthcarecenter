<?php

declare(strict_types=1);

namespace Drupal\ruby_booking;

use Drupal\Component\Utility\EmailValidatorInterface;

/**
 * Checks the contact details an online booking gives.
 *
 * Keeps made-up names, numbers and addresses (from people or bots) out of
 * the patient records. Reception's phone booking does not use these checks:
 * staff speak to the patient.
 */
final class ContactCheck {

  /**
   * Throwaway inbox services: an address there cannot reach the patient later.
   */
  public const DISPOSABLE = [
    '10minutemail.com',
    'dispostable.com',
    'emailondeck.com',
    'fakeinbox.com',
    'getnada.com',
    'guerrillamail.com',
    'mailinator.com',
    'maildrop.cc',
    'mintemail.com',
    'moakt.com',
    'sharklasers.com',
    'temp-mail.org',
    'tempmail.com',
    'throwawaymail.com',
    'trashmail.com',
    'yopmail.com',
  ];

  /**
   * Numbers people type when they don't want to give theirs.
   */
  public const FAKE_MOBILES = ['9876543210', '9123456789', '6789012345', '7890123456', '8901234567'];

  /**
   * Constructs a ContactCheck.
   *
   * @param \Drupal\Component\Utility\EmailValidatorInterface $emailValidator
   *   Core's email format check.
   * @param \Closure|null $domainExists
   *   Tells whether a mail domain exists; NULL looks it up in DNS.
   */
  public function __construct(
    private readonly EmailValidatorInterface $emailValidator,
    private readonly ?\Closure $domainExists = NULL,
  ) {}

  /**
   * Whether a name is made of letters (any script), spaces, dots and dashes.
   */
  public static function nameOk(string $name): bool {
    $name = trim($name);
    $length = mb_strlen($name);
    if ($length < 2 || $length > 60 || !preg_match('/\p{L}/u', $name)) {
      return FALSE;
    }
    return !preg_match('~[0-9@<>{}\[\]\\\\/_=+*#$%^&|`:;!?"]|https?|www\.~iu', $name);
  }

  /**
   * Whether a 10-digit mobile looks like a real one.
   *
   * @param string $mobile
   *   The number as Patient::normaliseMobile() gives it.
   */
  public static function mobileOk(string $mobile): bool {
    if (!preg_match('/^[6-9]\d{9}$/', $mobile)) {
      return FALSE;
    }
    if (count(array_unique(str_split($mobile))) <= 2) {
      // 9999999999, 9898989898 and the like.
      return FALSE;
    }
    return !in_array($mobile, self::FAKE_MOBILES, TRUE);
  }

  /**
   * What is wrong with an email address, or NULL when it is fine.
   *
   * @return string|null
   *   'format', 'disposable', 'domain' or NULL.
   */
  public function emailProblem(string $email): ?string {
    $email = strtolower(trim($email));
    if ($email === '' || !$this->emailValidator->isValid($email) || !str_contains($email, '.')) {
      return 'format';
    }
    $domain = substr($email, strrpos($email, '@') + 1);
    foreach (self::DISPOSABLE as $throwaway) {
      if ($domain === $throwaway || str_ends_with($domain, '.' . $throwaway)) {
        return 'disposable';
      }
    }
    return $this->domainExists($domain) ? NULL : 'domain';
  }

  /**
   * Whether a mail domain exists (MX or A record).
   *
   * If DNS itself doesn't answer, the address is allowed: a lookup problem on
   * the server must not stop real patients from booking.
   */
  private function domainExists(string $domain): bool {
    if ($this->domainExists) {
      return (bool) ($this->domainExists)($domain);
    }
    if (checkdnsrr($domain, 'MX') || checkdnsrr($domain, 'A')) {
      return TRUE;
    }
    return !checkdnsrr('gmail.com', 'MX');
  }

}
