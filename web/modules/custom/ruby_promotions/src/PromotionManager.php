<?php

declare(strict_types=1);

namespace Drupal\ruby_promotions;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\ruby_booking\Entity\Booking;
use Drupal\ruby_payments\PaymentManager;
use Drupal\ruby_promotions\Entity\Promotion;
use Drupal\ruby_promotions\Entity\PromotionUse;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_queue\Entity\Visit;

/**
 * Finds, checks and records offers and promo codes.
 *
 * One offer per booking or visit; offers never stack with each other. A
 * cancelled booking releases its use, so the place goes back to the offer.
 */
final class PromotionManager {

  use StringTranslationTrait;

  /**
   * Rupees off for a friend's first visit, and for the referrer's thank-you.
   */
  public const REFERRAL_AMOUNT = 50;

  /**
   * Days a referral thank-you code lasts.
   */
  public const THANKS_DAYS = 90;

  /**
   * Constructs the manager.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly PaymentManager $payments,
    private readonly TimeInterface $time,
    private readonly LockBackendInterface $lock,
    private readonly AccountInterface $currentUser,
    private readonly ?MailManagerInterface $mailManager = NULL,
  ) {}

  /**
   * The consultation fee in rupees.
   */
  public function fee(): float {
    return $this->payments->fee();
  }

  /**
   * The automatic offer for a channel that can still be used, if any.
   */
  public function automatic(string $channel): ?Promotion {
    $ids = $this->storage('ruby_promotion')->getQuery()->accessCheck(FALSE)
      ->notExists('removed')
      ->condition('active', 1)
      ->sort('id')
      ->execute();
    foreach ($this->storage('ruby_promotion')->loadMultiple($ids) as $promotion) {
      if ($promotion->code() === '' && $this->problem($promotion, $channel) === NULL) {
        return $promotion;
      }
    }
    return NULL;
  }

  /**
   * An offer by its code, removed ones excluded.
   */
  public function byCode(string $code): ?Promotion {
    $code = self::normaliseCode($code);
    if ($code === '') {
      return NULL;
    }
    $ids = $this->storage('ruby_promotion')->getQuery()->accessCheck(FALSE)
      ->condition('code', $code)
      ->notExists('removed')
      ->range(0, 1)
      ->execute();
    $promotion = $ids ? $this->storage('ruby_promotion')->load(reset($ids)) : NULL;
    return $promotion instanceof Promotion ? $promotion : NULL;
  }

  /**
   * Why an offer cannot be used now, or NULL if it can.
   *
   * @param \Drupal\ruby_promotions\Entity\Promotion $promotion
   *   The offer.
   * @param string $channel
   *   Where it is used: 'online' or 'desk'.
   * @param string $mobile
   *   The patient's mobile, to check once-per-patient offers.
   */
  public function problem(Promotion $promotion, string $channel, string $mobile = ''): ?string {
    $now = $this->time->getRequestTime();
    $starts = (int) $promotion->get('starts')->value;
    $expires = (int) $promotion->get('expires')->value;
    if ($promotion->isRemoved() || !$promotion->get('active')->value) {
      return (string) $this->t('This code is not valid.');
    }
    if ($starts && $now < $starts) {
      return (string) $this->t('This code is not valid yet.');
    }
    if ($expires && $now > $expires) {
      return (string) $this->t('This code has expired.');
    }
    if (!$promotion->allows($channel)) {
      return $channel === 'online' ? (string) $this->t('This code can only be used at the clinic.') : (string) $this->t('This code is only for online bookings.');
    }
    if ($this->remaining($promotion) === 0) {
      return (string) $this->t('This offer has been fully used.');
    }
    $mobile = Patient::normaliseMobile($mobile);
    if ($mobile !== '' && $promotion->get('once_per_patient')->value && $this->usedBy($promotion, $mobile)) {
      return (string) $this->t('This offer was already used for this mobile number.');
    }
    $only = (string) $promotion->get('only_mobile')->value;
    if ($only !== '' && $mobile !== '' && $mobile !== $only) {
      return (string) $this->t('This code is for another patient.');
    }
    $referrer = (string) $promotion->get('referrer_mobile')->value;
    if ($referrer !== '' && $mobile !== '') {
      if ($mobile === $referrer) {
        return (string) $this->t('You cannot use your own referral code. Share it with a friend.');
      }
      if ($this->isKnownPatient($mobile)) {
        return (string) $this->t('Referral codes are for a first visit only.');
      }
    }
    return NULL;
  }

  /**
   * Places left, or NULL when there is no limit.
   */
  public function remaining(Promotion $promotion): ?int {
    $max = (int) $promotion->get('max_uses')->value;
    return $max > 0 ? max(0, $max - $this->usedCount($promotion)) : NULL;
  }

  /**
   * Uses that still count (not released).
   */
  public function usedCount(Promotion $promotion): int {
    return (int) $this->storage('ruby_promotion_use')->getQuery()->accessCheck(FALSE)
      ->condition('promotion', $promotion->id())
      ->notExists('released')
      ->count()
      ->execute();
  }

  /**
   * Records a use, checking again under a lock so a limit is never passed.
   *
   * @return \Drupal\ruby_promotions\Entity\PromotionUse|null
   *   The use, or NULL if the offer can no longer be used.
   */
  public function redeem(Promotion $promotion, string $channel, string $mobile, ?Booking $booking = NULL, ?Visit $visit = NULL): ?PromotionUse {
    $name = 'ruby_promotions.redeem.' . $promotion->id();
    if (!$this->lock->acquire($name, 10)) {
      $this->lock->wait($name, 5);
      if (!$this->lock->acquire($name, 10)) {
        return NULL;
      }
    }
    try {
      if ($this->problem($promotion, $channel, $mobile) !== NULL) {
        return NULL;
      }
      $fee = $this->fee();
      /** @var \Drupal\ruby_promotions\Entity\PromotionUse $use */
      $use = $this->storage('ruby_promotion_use')->create([
        'promotion' => $promotion->id(),
        'booking' => $booking?->id(),
        'visit' => $visit?->id(),
        'mobile' => Patient::normaliseMobile($mobile),
        'channel' => $channel,
        'fee' => $fee,
        'discount' => $promotion->discountOn($fee),
        'created_by' => $this->currentUser->id() ?: NULL,
      ]);
      $use->save();
      if ((string) $promotion->get('referrer_mobile')->value !== '') {
        $this->thankReferrer($promotion);
      }
      return $use;
    }
    finally {
      $this->lock->release($name);
    }
  }

  /**
   * The use that counts for a booking, if any.
   */
  public function forBooking(Booking $booking): ?PromotionUse {
    return $this->firstUse('booking', (int) $booking->id());
  }

  /**
   * The use that counts for a visit, if any.
   */
  public function forVisit(Visit $visit): ?PromotionUse {
    return $this->firstUse('visit', (int) $visit->id());
  }

  /**
   * Gives a cancelled booking's place back to the offer.
   */
  public function release(Booking $booking): void {
    $use = $this->forBooking($booking);
    if ($use) {
      $use->set('released', $this->time->getRequestTime())->save();
    }
  }

  /**
   * What the patient pays at the clinic for a booking.
   */
  public function dueFor(Booking $booking): float {
    $use = $this->forBooking($booking);
    return (float) max(0, $this->fee() - ($use ? (float) $use->get('discount')->value : 0));
  }

  /**
   * At check-in, puts the offer price on the visit for reception.
   *
   * Only while nothing is recorded as paid; the desk still confirms it.
   */
  public function onCheckIn(Booking $booking, Visit $visit): void {
    $use = $this->forBooking($booking);
    if (!$use) {
      return;
    }
    $use->set('visit', $visit->id())->save();
    if (!$visit->get('payment_method')->value) {
      $visit->set('fee', $this->dueFor($booking))->save();
    }
  }

  /**
   * Removes an offer. It stops working but is kept, so it can be restored.
   */
  public function remove(Promotion $promotion): void {
    $promotion->set('removed', $this->time->getRequestTime())
      ->set('removed_by', $this->currentUser->id())
      ->save();
  }

  /**
   * Restores a removed offer.
   */
  public function restore(Promotion $promotion): void {
    $promotion->set('removed', NULL)->set('removed_by', NULL)->save();
  }

  /**
   * Offers for the staff list, newest first.
   *
   * @return \Drupal\ruby_promotions\Entity\Promotion[]
   *   The offers.
   */
  public function all(bool $removed = FALSE): array {
    $query = $this->storage('ruby_promotion')->getQuery()->accessCheck(FALSE)->sort('id', 'DESC');
    $removed ? $query->exists('removed') : $query->notExists('removed');
    // Each patient's referral and thank-you codes are counted, not listed.
    $query->notExists('referrer_mobile')->notExists('only_mobile');
    return $this->storage('ruby_promotion')->loadMultiple($query->execute());
  }

  /**
   * Referral figures: codes given to patients, used by friends, thank-yous.
   *
   * @return array{codes: int, friends: int, thanks: int}
   *   The counts.
   */
  public function referralStats(): array {
    $promotions = $this->storage('ruby_promotion');
    $codes = $promotions->getQuery()->accessCheck(FALSE)->exists('referrer_mobile')->execute();
    $thanks = (int) $promotions->getQuery()->accessCheck(FALSE)->exists('only_mobile')->count()->execute();
    $friends = $codes ? (int) $this->storage('ruby_promotion_use')->getQuery()->accessCheck(FALSE)
      ->condition('promotion', array_values($codes), 'IN')
      ->notExists('released')
      ->count()
      ->execute() : 0;
    return ['codes' => count($codes), 'friends' => $friends, 'thanks' => $thanks];
  }

  /**
   * Creates the online launch offer once: 10% off for the first 100.
   */
  public function seedLaunchOffer(): void {
    $existing = $this->storage('ruby_promotion')->getQuery()->accessCheck(FALSE)
      ->condition('label', 'Online launch offer')
      ->count()
      ->execute();
    if ($existing) {
      return;
    }
    $this->storage('ruby_promotion')->create([
      'label' => 'Online launch offer',
      'code' => '',
      'kind' => 'percent',
      'value' => 10,
      'channel' => 'online',
      'max_uses' => 100,
      'once_per_patient' => TRUE,
      'active' => TRUE,
    ])->save();
  }

  /**
   * A patient's own referral code, made the first time it is needed.
   */
  public function referralCodeFor(string $mobile): ?Promotion {
    $mobile = Patient::normaliseMobile($mobile);
    if (!preg_match('/^[6-9]\d{9}$/', $mobile)) {
      return NULL;
    }
    $found = $this->storage('ruby_promotion')->loadByProperties(['referrer_mobile' => $mobile]);
    foreach ($found as $promotion) {
      if ($promotion instanceof Promotion && !$promotion->isRemoved()) {
        return $promotion;
      }
    }
    /** @var \Drupal\ruby_promotions\Entity\Promotion $promotion */
    $promotion = $this->storage('ruby_promotion')->create([
      'label' => 'Friend referral',
      'code' => $this->newCode('RUBY'),
      'kind' => 'amount',
      'value' => self::REFERRAL_AMOUNT,
      'channel' => 'both',
      'max_uses' => 0,
      'once_per_patient' => TRUE,
      'referrer_mobile' => $mobile,
      'active' => TRUE,
    ]);
    $promotion->save();
    return $promotion;
  }

  /**
   * A one-time thank-you code for the patient whose referral was used.
   */
  private function thankReferrer(Promotion $referral): void {
    $mobile = (string) $referral->get('referrer_mobile')->value;
    /** @var \Drupal\ruby_promotions\Entity\Promotion $thanks */
    $thanks = $this->storage('ruby_promotion')->create([
      'label' => 'Referral thank-you',
      'code' => $this->newCode('THANKS'),
      'kind' => 'amount',
      'value' => self::REFERRAL_AMOUNT,
      'channel' => 'both',
      'max_uses' => 1,
      'once_per_patient' => TRUE,
      'only_mobile' => $mobile,
      'expires' => $this->time->getRequestTime() + self::THANKS_DAYS * 86400,
      'active' => TRUE,
    ]);
    $thanks->save();
    $email = '';
    foreach ($this->storage('ruby_patient')->loadByProperties(['mobile' => $mobile]) as $patient) {
      $email = (string) $patient->get('email')->value ?: $email;
    }
    if ($email !== '' && $this->mailManager) {
      $this->mailManager->mail('ruby_promotions', 'referral_thanks', $email, 'en', [
        'code' => $thanks->code(),
        'amount' => self::REFERRAL_AMOUNT,
        'days' => self::THANKS_DAYS,
      ]);
    }
  }

  /**
   * Whether this mobile has already been seen at the clinic.
   */
  private function isKnownPatient(string $mobile): bool {
    $patients = $this->storage('ruby_patient')->getQuery()->accessCheck(FALSE)->condition('mobile', $mobile)->execute();
    if (!$patients) {
      return FALSE;
    }
    return (bool) $this->storage('ruby_visit')->getQuery()->accessCheck(FALSE)
      ->condition('patient', array_values($patients), 'IN')
      ->condition('status', 'completed')
      ->count()
      ->execute();
  }

  /**
   * A new unused code such as RUBY7KQ2.
   */
  private function newCode(string $prefix): string {
    do {
      $code = $prefix . substr(str_replace(['0', 'O', '1', 'I', 'L'], '', strtoupper(bin2hex(random_bytes(6)))), 0, 5);
    } while (strlen($code) < strlen($prefix) + 4 || $this->byCode($code));
    return $code;
  }

  /**
   * A code as stored: capitals, letters, digits and dashes only.
   */
  public static function normaliseCode(string $code): string {
    return (string) preg_replace('/[^A-Z0-9-]/', '', strtoupper(trim($code)));
  }

  /**
   * Whether a mobile number already used an offer (released uses excluded).
   */
  private function usedBy(Promotion $promotion, string $mobile): bool {
    return (bool) $this->storage('ruby_promotion_use')->getQuery()->accessCheck(FALSE)
      ->condition('promotion', $promotion->id())
      ->condition('mobile', $mobile)
      ->notExists('released')
      ->count()
      ->execute();
  }

  /**
   * The first counting use for a booking or visit.
   */
  private function firstUse(string $field, int $id): ?PromotionUse {
    $ids = $this->storage('ruby_promotion_use')->getQuery()->accessCheck(FALSE)
      ->condition($field, $id)
      ->notExists('released')
      ->sort('id')
      ->range(0, 1)
      ->execute();
    $use = $ids ? $this->storage('ruby_promotion_use')->load(reset($ids)) : NULL;
    return $use instanceof PromotionUse ? $use : NULL;
  }

  /**
   * Entity storage.
   */
  private function storage(string $type): EntityStorageInterface {
    return $this->entityTypeManager->getStorage($type);
  }

}
