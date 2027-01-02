<?php

declare(strict_types=1);

namespace Drupal\ruby_booking;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Crypt;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\KeyValueStore\KeyValueExpirableFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueStoreExpirableInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\ruby_booking\Entity\Booking;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_queue\Entity\Visit;
use Drupal\ruby_queue\QueueManager;
use Psr\Log\LoggerInterface;

/**
 * Online booking: availability, booking, changes, email codes and check-in.
 *
 * Capacity comes from the reception queue (shift hours, patients per
 * doctor-hour, the doctor roster, approved leave and clinic holidays). Only a
 * share of each shift can be booked online, so walk-ins always have room.
 */
final class BookingManager {

  use StringTranslationTrait;

  /**
   * Bookings allowed per address per hour.
   */
  public const BOOKINGS_PER_HOUR = 5;

  /**
   * Email codes that can be requested per address or email per hour.
   */
  public const CODES_PER_HOUR = 5;

  /**
   * Wrong codes allowed per email and address in 15 minutes.
   */
  public const CODE_ATTEMPTS = 5;

  /**
   * How long an email code works, in seconds.
   */
  public const CODE_LIFETIME = 900;

  /**
   * Statuses that hold a place.
   */
  public const HOLDING = ['booked', 'checked_in'];

  /**
   * Constructs the manager.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\ruby_queue\QueueManager $queue
   *   The reception queue.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Lock\LockBackendInterface $lock
   *   The lock, so two people can't take the last place together.
   * @param \Drupal\Core\Flood\FloodInterface $flood
   *   Flood control for bookings and email codes.
   * @param \Drupal\Core\Mail\MailManagerInterface $mailManager
   *   The mail manager.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\Core\KeyValueStore\KeyValueExpirableFactoryInterface $keyValueExpirable
   *   Expiring storage for email codes.
   * @param \Psr\Log\LoggerInterface $logger
   *   The ruby_booking log channel.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The staff member checking a patient in.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   Lets other modules (payments) act on check-in and cancellation.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly QueueManager $queue,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly LockBackendInterface $lock,
    private readonly FloodInterface $flood,
    private readonly MailManagerInterface $mailManager,
    private readonly TimeInterface $time,
    private readonly KeyValueExpirableFactoryInterface $keyValueExpirable,
    private readonly LoggerInterface $logger,
    private readonly AccountProxyInterface $currentUser,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Whether patients can book online on this site.
   */
  public function isEnabled(): bool {
    return (bool) $this->settings()->get('enabled');
  }

  /**
   * Bookable slots from today, with the places left in each.
   *
   * @return array[]
   *   Each with date, shift, remaining and label, in date order.
   */
  public function slots(): array {
    $days = max(1, min(30, (int) ($this->settings()->get('days_ahead') ?: 7)));
    $today = new \DateTimeImmutable($this->queue->today(), new \DateTimeZone(QueueManager::TIMEZONE));
    $slots = [];
    for ($i = 0; $i < $days; $i++) {
      $date = $today->modify("+$i day")->format('Y-m-d');
      foreach (['morning', 'evening'] as $shift) {
        $slots[] = [
          'date' => $date,
          'shift' => $shift,
          'remaining' => $this->remaining($date, $shift),
          'label' => $this->slotLabel($date, $shift),
        ];
      }
    }
    return $slots;
  }

  /**
   * Slots with places left, as form options keyed "date|shift".
   *
   * @return string[]
   *   Option labels.
   */
  public function slotOptions(): array {
    $options = [];
    foreach ($this->slots() as $slot) {
      if ($slot['remaining'] < 1) {
        continue;
      }
      $left = $slot['remaining'] <= 5
        ? $this->formatPlural($slot['remaining'], 'only 1 left', 'only @count left')
        : $this->t('places available');
      $options[$slot['date'] . '|' . $slot['shift']] = $slot['label'] . ' · ' . $left;
    }
    return $options;
  }

  /**
   * Places left to book online for a day and shift.
   */
  public function remaining(string $date, string $shift): int {
    if (!$this->isBookable($date, $shift)) {
      return 0;
    }
    $share = max(0, min(100, (int) ($this->settings()->get('online_share') ?? 60)));
    $online = (int) floor($this->queue->capacity($shift, $date) * $share / 100);
    return max(0, $online - $this->heldPlaces($date, $shift));
  }

  /**
   * Whether a day and shift is open for booking at all right now.
   */
  public function isBookable(string $date, string $shift): bool {
    if (!in_array($shift, ['morning', 'evening'], TRUE) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
      return FALSE;
    }
    $today = $this->queue->today();
    if ($date < $today) {
      return FALSE;
    }
    $days = max(1, (int) ($this->settings()->get('days_ahead') ?: 7));
    $last = (new \DateTimeImmutable($today))->modify('+' . ($days - 1) . ' day');
    if ($date > $last->format('Y-m-d')) {
      return FALSE;
    }
    if ($date === $today) {
      [, $end] = $this->queue->shiftWindow($shift);
      $cutoff = max(0, (int) ($this->settings()->get('cutoff_minutes') ?? 30));
      if ($this->queue->clinicMinutes() >= $end - $cutoff) {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * Bookings holding a place on a day and shift.
   */
  public function heldPlaces(string $date, string $shift): int {
    return (int) $this->storage()->getQuery()
      ->accessCheck(FALSE)
      ->condition('booking_date', $date)
      ->condition('shift', $shift)
      ->condition('status', self::HOLDING, 'IN')
      ->count()
      ->execute();
  }

  /**
   * Today's date at the clinic.
   */
  public function today(): string {
    return $this->queue->today();
  }

  /**
   * Books a place.
   *
   * @param array $values
   *   Keys first_name, last_name, mobile, email, visit_type, date, shift.
   * @param string $ip
   *   The visitor's address, for flood control.
   * @param string $channel
   *   'online', or 'phone' when reception books for a caller. Phone
   *   bookings are not limited per address and record who booked them.
   *
   * @throws \RuntimeException
   *   With a message safe to show the patient.
   */
  public function book(array $values, string $ip, string $channel = 'online'): Booking {
    $phone = $channel === 'phone';
    if (!$phone && !$this->flood->isAllowed('ruby_booking.book', self::BOOKINGS_PER_HOUR, 3600, $ip)) {
      throw new \RuntimeException('Too many bookings from this connection. Please call the clinic to book.');
    }
    $mobile = Patient::normaliseMobile((string) $values['mobile']);
    $date = (string) $values['date'];
    $shift = (string) $values['shift'];
    $booking = $this->withLock($date, $shift, function () use ($values, $mobile, $date, $shift, $phone): Booking {
      if ($this->remaining($date, $shift) < 1) {
        throw new \RuntimeException('Sorry, that shift has just filled up. Please choose another time.');
      }
      if ($this->activeBookingFor($mobile, $date)) {
        throw new \RuntimeException('This mobile number already has a booking that day. Use the link in your confirmation to change it.');
      }
      /** @var \Drupal\ruby_booking\Entity\Booking $booking */
      $booking = $this->storage()->create([
        'ref' => $this->newRef(),
        'token' => Crypt::randomBytesBase64(32),
        'first_name' => trim((string) $values['first_name']),
        'last_name' => trim((string) ($values['last_name'] ?? '')),
        'mobile' => $mobile,
        'email' => strtolower(trim((string) ($values['email'] ?? ''))),
        'visit_type' => $values['visit_type'] ?? 'general',
        'booking_date' => $date,
        'shift' => $shift,
        'status' => 'booked',
        'privacy_consent' => $this->time->getRequestTime(),
        'channel' => $phone ? 'phone' : 'online',
        'booked_by' => $phone ? $this->currentUser->id() : NULL,
      ]);
      $booking->save();
      return $booking;
    });
    if (!$phone) {
      $this->flood->register('ruby_booking.book', 3600, $ip);
    }
    $this->logger->notice('@how booking @ref for @date @shift.', [
      '@how' => $phone ? 'Phone' : 'Online',
      '@ref' => $booking->label(),
      '@date' => $date,
      '@shift' => $shift,
    ]);
    $this->notify($booking, 'booking_confirmed');
    return $booking;
  }

  /**
   * Moves a booking to another day or shift.
   *
   * @throws \RuntimeException
   *   With a message safe to show the patient.
   */
  public function change(Booking $booking, string $date, string $shift): void {
    if (!$booking->isOpen()) {
      throw new \RuntimeException('This booking can no longer be changed.');
    }
    $same = $booking->get('booking_date')->value === $date && $booking->get('shift')->value === $shift;
    if ($same) {
      return;
    }
    $this->withLock($date, $shift, function () use ($booking, $date, $shift): void {
      if ($this->remaining($date, $shift) < 1) {
        throw new \RuntimeException('Sorry, that shift is full. Please choose another time.');
      }
      $other = $this->activeBookingFor((string) $booking->get('mobile')->value, $date);
      if ($other && $other->id() !== $booking->id()) {
        throw new \RuntimeException('This mobile number already has another booking that day.');
      }
      $booking->set('booking_date', $date)->set('shift', $shift)->save();
    });
    $this->logger->notice('Booking @ref moved to @date @shift.', [
      '@ref' => $booking->label(),
      '@date' => $date,
      '@shift' => $shift,
    ]);
    $this->notify($booking, 'booking_changed');
  }

  /**
   * Cancels a booking and frees its place.
   */
  public function cancel(Booking $booking): void {
    if (!$booking->isOpen()) {
      return;
    }
    $booking->set('status', 'cancelled')->save();
    $this->logger->notice('Booking @ref cancelled.', ['@ref' => $booking->label()]);
    $this->notify($booking, 'booking_cancelled');
    $this->moduleHandler->invokeAll('ruby_booking_cancelled', [$booking]);
  }

  /**
   * Checks a booking in: finds or registers the patient and adds a token.
   *
   * @throws \RuntimeException
   *   With a message safe to show reception staff.
   */
  public function checkIn(Booking $booking): Visit {
    if ($booking->status() !== 'booked') {
      $status = strtolower(Booking::STATUSES[$booking->status()] ?? $booking->status());
      throw new \RuntimeException(sprintf('Booking %s is %s.', $booking->label(), $status));
    }
    if ($booking->get('booking_date')->value !== $this->queue->today()) {
      throw new \RuntimeException(sprintf('Booking %s is for another day.', $booking->label()));
    }
    $patient = $this->patientFor($booking);
    $visit = $this->queue->addToQueue($patient, [
      'shift' => $booking->get('shift')->value,
      'visit_type' => $booking->get('visit_type')->value,
      'source' => $booking->isPhone() ? 'phone' : 'online',
    ]);
    $booking->set('status', 'checked_in')
      ->set('visit', $visit->id())
      ->set('checked_in_by', $this->currentUser->id())
      ->save();
    $this->moduleHandler->invokeAll('ruby_booking_checked_in', [$booking, $visit]);
    return $visit;
  }

  /**
   * Marks bookings from past days that never came as "did not come".
   *
   * @return int
   *   How many were marked.
   */
  public function markNoShows(): int {
    $ids = $this->storage()->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 'booked')
      ->condition('booking_date', $this->queue->today(), '<')
      ->range(0, 200)
      ->execute();
    foreach ($this->storage()->loadMultiple($ids) as $booking) {
      $booking->set('status', 'no_show')->save();
    }
    return count($ids);
  }

  /**
   * A booking by its private link key.
   */
  public function loadByToken(string $token): ?Booking {
    if ($token === '') {
      return NULL;
    }
    $found = $this->storage()->loadByProperties(['token' => $token]);
    $booking = reset($found);
    // Compare in constant time as well, in case the database ignores case.
    return $booking instanceof Booking && hash_equals((string) $booking->get('token')->value, $token) ? $booking : NULL;
  }

  /**
   * Bookings for one clinic day, by shift and time booked.
   *
   * @return \Drupal\ruby_booking\Entity\Booking[]
   *   The bookings.
   */
  public function forDate(string $date): array {
    $ids = $this->storage()->getQuery()
      ->accessCheck(FALSE)
      ->condition('booking_date', $date)
      ->sort('shift')
      ->sort('created')
      ->execute();
    return $this->storage()->loadMultiple($ids);
  }

  /**
   * Bookings made with an email address, newest day first.
   *
   * @return \Drupal\ruby_booking\Entity\Booking[]
   *   Up to 20 bookings.
   */
  public function forEmail(string $email): array {
    $ids = $this->storage()->getQuery()
      ->accessCheck(FALSE)
      ->condition('email', strtolower(trim($email)))
      ->sort('booking_date', 'DESC')
      ->range(0, 20)
      ->execute();
    return $this->storage()->loadMultiple($ids);
  }

  /**
   * Emails a sign-in code if the address has bookings.
   *
   * The answer is the same either way, so nobody can test which emails have
   * bookings.
   *
   * @throws \RuntimeException
   *   When too many codes were asked for.
   */
  public function sendCode(string $email, string $ip): void {
    $email = strtolower(trim($email));
    $allowed = $this->flood->isAllowed('ruby_booking.code_request', self::CODES_PER_HOUR, 3600, $ip)
      && $this->flood->isAllowed('ruby_booking.code_request', self::CODES_PER_HOUR, 3600, 'mail:' . $email);
    if (!$allowed) {
      throw new \RuntimeException('Too many codes asked for. Please wait an hour or call the clinic.');
    }
    $this->flood->register('ruby_booking.code_request', 3600, $ip);
    $this->flood->register('ruby_booking.code_request', 3600, 'mail:' . $email);
    if (!$this->forEmail($email)) {
      return;
    }
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $this->codes()->setWithExpire($this->codeKey($email), $this->codeHash($email, $code), self::CODE_LIFETIME);
    $this->send('booking_code', $email, ['code' => $code, 'minutes' => (int) (self::CODE_LIFETIME / 60)]);
  }

  /**
   * Checks an email code; it works once, and wrong codes are limited.
   */
  public function verifyCode(string $email, string $code, string $ip): bool {
    return $this->checkCode($email, $code, $ip, 'signin');
  }

  /**
   * Emails a code that proves a new booking's address is the patient's.
   *
   * @throws \RuntimeException
   *   When too many codes were asked for.
   */
  public function sendBookingCode(string $email, string $ip): void {
    $email = strtolower(trim($email));
    $allowed = $this->flood->isAllowed('ruby_booking.code_request', self::CODES_PER_HOUR, 3600, $ip)
      && $this->flood->isAllowed('ruby_booking.code_request', self::CODES_PER_HOUR, 3600, 'mail:' . $email);
    if (!$allowed) {
      throw new \RuntimeException('Too many codes asked for. Please wait an hour or call the clinic.');
    }
    $this->flood->register('ruby_booking.code_request', 3600, $ip);
    $this->flood->register('ruby_booking.code_request', 3600, 'mail:' . $email);
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $this->codes()->setWithExpire($this->codeKey($email, 'book'), $this->codeHash($email, $code), self::CODE_LIFETIME);
    $this->send('booking_verify', $email, ['code' => $code, 'minutes' => (int) (self::CODE_LIFETIME / 60)]);
  }

  /**
   * Checks a new booking's email code; it works once.
   */
  public function verifyBookingCode(string $email, string $code, string $ip): bool {
    return $this->checkCode($email, $code, $ip, 'book');
  }

  /**
   * Checks an email code for a purpose; wrong codes are limited.
   */
  private function checkCode(string $email, string $code, string $ip, string $purpose): bool {
    $email = strtolower(trim($email));
    $id = 'mail:' . $email . ':' . $ip;
    if (!$this->flood->isAllowed('ruby_booking.code_check', self::CODE_ATTEMPTS, 900, $id)) {
      return FALSE;
    }
    $key = $this->codeKey($email, $purpose);
    $stored = (string) $this->codes()->get($key, '');
    $given = preg_replace('/\D/', '', $code) ?? '';
    if ($stored === '' || strlen($given) !== 6 || !hash_equals($stored, $this->codeHash($email, $given))) {
      $this->flood->register('ruby_booking.code_check', 900, $id);
      return FALSE;
    }
    $this->codes()->delete($key);
    return TRUE;
  }

  /**
   * Whether more wrong codes are allowed for this email and address.
   */
  public function codeAttemptsLeft(string $email, string $ip): bool {
    $id = 'mail:' . strtolower(trim($email)) . ':' . $ip;
    return $this->flood->isAllowed('ruby_booking.code_check', self::CODE_ATTEMPTS, 900, $id);
  }

  /**
   * A booking problem in the page's language, for showing to the patient.
   *
   * Exceptions carry English for the logs; this gives the words to show.
   */
  public function problemText(\RuntimeException $problem): string {
    $message = $problem->getMessage();
    return (string) match ($message) {
      'Too many bookings from this connection. Please call the clinic to book.' => $this->t('Too many bookings from this connection. Please call the clinic to book.'),
      'Sorry, that shift has just filled up. Please choose another time.' => $this->t('Sorry, that shift has just filled up. Please choose another time.'),
      'This mobile number already has a booking that day. Use the link in your confirmation to change it.' => $this->t('This mobile number already has a booking that day. Use the link in your confirmation to change it.'),
      'This booking can no longer be changed.' => $this->t('This booking can no longer be changed.'),
      'Sorry, that shift is full. Please choose another time.' => $this->t('Sorry, that shift is full. Please choose another time.'),
      'This mobile number already has another booking that day.' => $this->t('This mobile number already has another booking that day.'),
      'Too many codes asked for. Please wait an hour or call the clinic.' => $this->t('Too many codes asked for. Please wait an hour or call the clinic.'),
      'Booking is busy just now. Please try again.' => $this->t('Booking is busy just now. Please try again.'),
      default => $message,
    };
  }

  /**
   * A slot as "Wed 31 Dec, Morning OPD (9:00 AM to 1:00 PM)".
   */
  public function slotLabel(string $date, string $shift): string {
    [$start, $end] = $this->queue->shiftWindow($shift);
    return (string) $this->t('@day, @shift (@start to @end)', [
      '@day' => $this->dayLabel($date),
      '@shift' => $shift === 'evening' ? $this->t('Evening OPD') : $this->t('Morning OPD'),
      '@start' => self::clock($start),
      '@end' => self::clock($end),
    ]);
  }

  /**
   * A day as "Wed 31 Dec", with "Today" or "Tomorrow" in front.
   */
  public function dayLabel(string $date): string {
    $today = $this->queue->today();
    $day = new \DateTimeImmutable($date, new \DateTimeZone(QueueManager::TIMEZONE));
    $label = (string) $this->t('@weekday @day @month', [
      '@weekday' => $this->weekdays()[$day->format('D')],
      '@day' => $day->format('j'),
      '@month' => $this->months()[$day->format('M')],
    ]);
    if ($date === $today) {
      return (string) $this->t('Today, @date', ['@date' => $label]);
    }
    if ($date === (new \DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d')) {
      return (string) $this->t('Tomorrow, @date', ['@date' => $label]);
    }
    return $label;
  }

  /**
   * Short weekday names in the page's language.
   */
  private function weekdays(): array {
    $context = ['context' => 'Abbreviated weekday'];
    return [
      'Mon' => $this->t('Mon', [], $context),
      'Tue' => $this->t('Tue', [], $context),
      'Wed' => $this->t('Wed', [], $context),
      'Thu' => $this->t('Thu', [], $context),
      'Fri' => $this->t('Fri', [], $context),
      'Sat' => $this->t('Sat', [], $context),
      'Sun' => $this->t('Sun', [], $context),
    ];
  }

  /**
   * Short month names in the page's language.
   */
  private function months(): array {
    $context = ['context' => 'Abbreviated month name'];
    return [
      'Jan' => $this->t('Jan', [], $context),
      'Feb' => $this->t('Feb', [], $context),
      'Mar' => $this->t('Mar', [], $context),
      'Apr' => $this->t('Apr', [], $context),
      'May' => $this->t('May', [], $context),
      'Jun' => $this->t('Jun', [], $context),
      'Jul' => $this->t('Jul', [], $context),
      'Aug' => $this->t('Aug', [], $context),
      'Sep' => $this->t('Sep', [], $context),
      'Oct' => $this->t('Oct', [], $context),
      'Nov' => $this->t('Nov', [], $context),
      'Dec' => $this->t('Dec', [], $context),
    ];
  }

  /**
   * Minutes after midnight as "9:00 AM".
   */
  public static function clock(int $minutes): string {
    $h = intdiv($minutes, 60);
    return sprintf('%d:%02d %s', ($h % 12) ?: 12, $minutes % 60, $h < 12 ? 'AM' : 'PM');
  }

  /**
   * The private link to a booking.
   */
  public function manageUrl(Booking $booking): Url {
    return Url::fromRoute('ruby_booking.manage', ['token' => $booking->get('token')->value], ['absolute' => TRUE]);
  }

  /**
   * Finds the patient by mobile and first name, or registers them.
   */
  private function patientFor(Booking $booking): Patient {
    $storage = $this->entityTypeManager->getStorage('ruby_patient');
    $first = mb_strtolower(trim((string) $booking->get('first_name')->value));
    $patient = NULL;
    foreach ($storage->loadByProperties(['mobile' => $booking->get('mobile')->value]) as $candidate) {
      if (mb_strtolower(trim((string) $candidate->get('first_name')->value)) === $first) {
        $patient = $candidate;
        break;
      }
    }
    if (!$patient instanceof Patient) {
      /** @var \Drupal\ruby_queue\Entity\Patient $patient */
      $patient = $storage->create([
        'first_name' => $booking->get('first_name')->value,
        'last_name' => $booking->get('last_name')->value,
        'mobile' => $booking->get('mobile')->value,
      ]);
    }
    if (!$patient->get('privacy_consent')->value && $booking->get('privacy_consent')->value) {
      $patient->set('privacy_consent', $booking->get('privacy_consent')->value);
    }
    if (!$patient->get('email')->value && $booking->get('email')->value) {
      $patient->set('email', $booking->get('email')->value);
    }
    if (!$patient->isNew()) {
      $patient->save();
    }
    return $patient;
  }

  /**
   * The open booking a mobile number has on a day, if any.
   */
  private function activeBookingFor(string $mobile, string $date): ?Booking {
    $ids = $this->storage()->getQuery()
      ->accessCheck(FALSE)
      ->condition('mobile', $mobile)
      ->condition('booking_date', $date)
      ->condition('status', self::HOLDING, 'IN')
      ->range(0, 1)
      ->execute();
    $booking = $ids ? $this->storage()->load(reset($ids)) : NULL;
    return $booking instanceof Booking ? $booking : NULL;
  }

  /**
   * Runs a step while holding the lock for a day and shift.
   */
  private function withLock(string $date, string $shift, callable $step): mixed {
    $name = 'ruby_booking:' . $date . ':' . $shift;
    if (!$this->lock->acquire($name, 10.0)) {
      $this->lock->wait($name, 5);
      if (!$this->lock->acquire($name, 10.0)) {
        throw new \RuntimeException('Booking is busy just now. Please try again.');
      }
    }
    try {
      return $step();
    }
    finally {
      $this->lock->release($name);
    }
  }

  /**
   * A short unique reference such as RB7K3M9Q, easy to read out on the phone.
   */
  private function newRef(): string {
    // No 0/O or 1/I, which are easy to confuse.
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
      $ref = 'RB';
      for ($i = 0; $i < 6; $i++) {
        $ref .= $alphabet[random_int(0, strlen($alphabet) - 1)];
      }
    } while ($this->storage()->loadByProperties(['ref' => $ref]));
    return $ref;
  }

  /**
   * Sends a booking email, if the patient gave an address.
   */
  private function notify(Booking $booking, string $key): void {
    $email = (string) $booking->get('email')->value;
    if ($email === '') {
      return;
    }
    $this->send($key, $email, [
      'name' => (string) $booking->get('first_name')->value,
      'ref' => $booking->label(),
      'when' => $this->slotLabel((string) $booking->get('booking_date')->value, (string) $booking->get('shift')->value),
      'url' => $this->manageUrl($booking)->toString(),
    ]);
  }

  /**
   * Sends one email from the booking address.
   */
  private function send(string $key, string $to, array $params): void {
    $params['from'] = (string) ($this->settings()->get('mail_from') ?: 'appointments@rubyhealthcarecenter.com');
    $result = $this->mailManager->mail('ruby_booking', $key, $to, 'en', $params);
    if (empty($result['result'])) {
      $this->logger->warning('Booking email @key could not be sent.', ['@key' => $key]);
    }
  }

  /**
   * Storage key for an email's code: a hash, not the address.
   */
  private function codeKey(string $email, string $purpose = 'signin'): string {
    // Sign-in codes keep their old key, so codes already sent still work.
    return hash('sha256', $purpose === 'signin' ? $email : $purpose . ':' . $email);
  }

  /**
   * A code as stored: keyed to the email and the site.
   */
  private function codeHash(string $email, string $code): string {
    return hash_hmac('sha256', $email . '|' . $code, Settings::getHashSalt());
  }

  /**
   * The expiring store for email codes.
   */
  private function codes(): KeyValueStoreExpirableInterface {
    return $this->keyValueExpirable->get('ruby_booking_codes');
  }

  /**
   * Booking settings.
   */
  private function settings(): ImmutableConfig {
    return $this->configFactory->get('ruby_booking.settings');
  }

  /**
   * Booking storage.
   */
  private function storage(): EntityStorageInterface {
    return $this->entityTypeManager->getStorage('ruby_booking');
  }

}
