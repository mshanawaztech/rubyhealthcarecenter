<?php

declare(strict_types=1);

namespace Drupal\ruby_careers;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Crypt;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Menu\MenuLinkManagerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\file\FileUsage\FileUsageInterface;
use Drupal\ruby_careers\Entity\Application;
use Drupal\ruby_careers\Entity\JobPost;
use Drupal\ruby_careers\Entity\Offer;
use Drupal\user\NotificationHandler;
use Drupal\user\UserInterface;
use Psr\Log\LoggerInterface;

/**
 * Hiring: applications, the pipeline, interviews, offers and new logins.
 */
final class HiringManager {

  /**
   * The clinic's time zone, for dates shown to people.
   */
  public const TIMEZONE = 'Asia/Kolkata';

  /**
   * Applications allowed per address per hour.
   */
  public const APPLICATIONS_PER_HOUR = 5;

  /**
   * Staff roles a new joiner can be given.
   */
  public const LOGIN_ROLES = [
    'doctor' => 'Doctor',
    'nurse' => 'Nurse',
    'receptionist' => 'Receptionist',
  ];

  /**
   * Constructs the manager.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Mail\MailManagerInterface $mailManager
   *   The mail manager.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The manager doing the hiring.
   * @param \Psr\Log\LoggerInterface $logger
   *   The ruby_careers log channel.
   * @param \Drupal\file\FileUsage\FileUsageInterface $fileUsage
   *   File usage, so CVs are kept until deleted on purpose.
   * @param \Drupal\Core\Menu\MenuLinkManagerInterface $menuLinks
   *   Menu links, to show "Careers" only while jobs are open.
   * @param \Drupal\Core\Flood\FloodInterface $flood
   *   Flood control for applications.
   * @param \Drupal\user\NotificationHandler $userNotifications
   *   Sends the new-login email with the set-your-password link.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly MailManagerInterface $mailManager,
    private readonly TimeInterface $time,
    private readonly AccountProxyInterface $currentUser,
    private readonly LoggerInterface $logger,
    private readonly FileUsageInterface $fileUsage,
    private readonly MenuLinkManagerInterface $menuLinks,
    private readonly FloodInterface $flood,
    private readonly NotificationHandler $userNotifications,
  ) {}

  /**
   * Today's date in the clinic, Y-m-d.
   */
  public function today(): string {
    return (new \DateTimeImmutable('@' . $this->time->getRequestTime()))
      ->setTimezone(new \DateTimeZone(self::TIMEZONE))
      ->format('Y-m-d');
  }

  /**
   * Job posts taking applications, newest first.
   *
   * @return \Drupal\ruby_careers\Entity\JobPost[]
   *   The posts.
   */
  public function openJobs(): array {
    $ids = $this->storage('ruby_job')->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 'open')
      ->sort('created', 'DESC')
      ->execute();
    $today = $this->today();
    return array_filter($this->storage('ruby_job')->loadMultiple($ids), fn(JobPost $job) => $job->isOpen($today));
  }

  /**
   * Shows or hides "Careers" in the main menu after a job post changes.
   */
  public function refreshMenu(): void {
    $this->menuLinks->rebuild();
  }

  /**
   * Saves a new application with its CV.
   *
   * @throws \RuntimeException
   *   With a message safe to show the applicant.
   */
  public function apply(JobPost $job, array $values, ?FileInterface $cv, string $ip): Application {
    if (!$job->isOpen($this->today())) {
      throw new \RuntimeException('This job is no longer taking applications.');
    }
    if (!$this->flood->isAllowed('ruby_careers.apply', self::APPLICATIONS_PER_HOUR, 3600, $ip)) {
      throw new \RuntimeException('Too many applications from this connection. Please try again later or email us.');
    }
    /** @var \Drupal\ruby_careers\Entity\Application $application */
    $application = $this->storage('ruby_job_application')->create([
      'job' => $job->id(),
      'first_name' => trim((string) $values['first_name']),
      'last_name' => trim((string) ($values['last_name'] ?? '')),
      'mobile' => substr(preg_replace('/\D+/', '', (string) $values['mobile']) ?? '', -10),
      'email' => strtolower(trim((string) $values['email'])),
      'qualifications' => trim((string) ($values['qualifications'] ?? '')),
      'council' => trim((string) ($values['council'] ?? '')),
      'registration_number' => trim((string) ($values['registration_number'] ?? '')),
      'experience_years' => (int) ($values['experience_years'] ?? 0),
      'cover_note' => trim((string) ($values['cover_note'] ?? '')),
      'consent' => $this->time->getRequestTime(),
      'stage' => 'new',
    ]);
    $application->save();
    if ($cv) {
      $cv->setPermanent();
      $cv->save();
      $this->fileUsage->add($cv, 'ruby_careers', 'ruby_job_application', (string) $application->id());
      $application->set('cv', $cv->id())->save();
    }
    $this->flood->register('ruby_careers.apply', 3600, $ip);
    $this->logger->notice('New application for @job.', ['@job' => $job->label()]);
    $params = ['name' => $application->get('first_name')->value, 'job' => $job->label()];
    $this->send('application_received', (string) $application->get('email')->value, $params);
    $notify = (string) $this->settings()->get('notify_email');
    if ($notify !== '') {
      $this->send('application_alert', $notify, $params + [
        'url' => Url::fromRoute('ruby_careers.application', ['ruby_job_application' => $application->id()], ['absolute' => TRUE])->toString(),
      ]);
    }
    return $application;
  }

  /**
   * Moves an application to a stage, with a dated note.
   */
  public function setStage(Application $application, string $stage, string $note = '', ?string $who = NULL): void {
    if (!isset(Application::STAGES[$stage]) || $application->stage() === $stage) {
      if ($note !== '') {
        $this->addNote($application, $note, $who);
      }
      return;
    }
    $line = 'Stage: ' . Application::STAGES[$application->stage()] . ' → ' . Application::STAGES[$stage];
    $application->set('stage', $stage);
    $this->addNote($application, $note !== '' ? $line . '. ' . $note : $line, $who);
  }

  /**
   * Adds a dated, signed note and saves.
   *
   * @param \Drupal\ruby_careers\Entity\Application $application
   *   The application.
   * @param string $note
   *   The note.
   * @param string|null $who
   *   Who to sign it as; the signed-in user by default.
   */
  public function addNote(Application $application, string $note, ?string $who = NULL): void {
    $note = trim($note);
    if ($note === '') {
      return;
    }
    $stamp = $this->format($this->time->getRequestTime(), 'j M Y, H:i');
    $who ??= $this->currentUser->isAuthenticated() ? $this->currentUser->getAccountName() : 'website';
    $existing = trim((string) $application->get('notes')->value);
    $application->set('notes', ($existing !== '' ? $existing . "\n" : '') . '[' . $stamp . ', ' . $who . '] ' . $note);
    $application->save();
  }

  /**
   * Records that the council registration was checked.
   */
  public function markRegistrationChecked(Application $application, string $how): void {
    $application->set('registration_checked', $this->time->getRequestTime())
      ->set('registration_checked_by', $this->currentUser->id());
    $this->addNote($application, 'Registration checked' . ($how !== '' ? ': ' . $how : '.'));
  }

  /**
   * Invites the applicant to an interview by email.
   */
  public function inviteToInterview(Application $application, int $when, string $place, string $message): void {
    $application->set('interview_at', $when)->set('interview_place', $place);
    $this->setStage($application, 'interview', 'Interview: ' . $this->format($when, 'D j M Y, g:i A') . ', ' . $place);
    $this->send('interview_invite', (string) $application->get('email')->value, [
      'name' => $application->get('first_name')->value,
      'job' => $application->job()?->label() ?? '',
      'when' => $this->format($when, 'l j F Y, g:i A'),
      'place' => $place,
      'message' => $message,
    ]);
  }

  /**
   * The applicant's latest offer, if any.
   */
  public function latestOffer(Application $application): ?Offer {
    $ids = $this->storage('ruby_job_offer')->getQuery()
      ->accessCheck(FALSE)
      ->condition('application', $application->id())
      ->sort('id', 'DESC')
      ->range(0, 1)
      ->execute();
    $offer = $ids ? $this->storage('ruby_job_offer')->load(reset($ids)) : NULL;
    return $offer instanceof Offer ? $offer : NULL;
  }

  /**
   * Saves offer terms as a draft (a new one, or the open draft).
   */
  public function saveDraft(Application $application, array $terms, ?Offer $offer = NULL): Offer {
    if (!$offer || $offer->status() !== 'draft') {
      $offer = $this->storage('ruby_job_offer')->create([
        'application' => $application->id(),
        'status' => 'draft',
        'created_by' => $this->currentUser->id(),
      ]);
    }
    foreach (['position', 'start_date', 'pay', 'hours', 'probation', 'notice', 'respond_by', 'extra_terms'] as $key) {
      $offer->set($key, trim((string) ($terms[$key] ?? '')));
    }
    $offer->set('letter', $this->letterText($offer, $application));
    $offer->save();
    return $offer;
  }

  /**
   * The letter text from the template and the offer terms.
   */
  public function letterText(Offer $offer, Application $application): string {
    $replace = [
      '[name]' => $application->label(),
      '[position]' => (string) $offer->get('position')->value,
      '[start_date]' => $this->longDate((string) $offer->get('start_date')->value),
      '[pay]' => (string) $offer->get('pay')->value,
      '[hours]' => (string) $offer->get('hours')->value,
      '[probation]' => (string) $offer->get('probation')->value,
      '[notice]' => (string) $offer->get('notice')->value,
      '[respond_by]' => $this->longDate((string) $offer->get('respond_by')->value),
      '[extra_terms]' => (string) $offer->get('extra_terms')->value,
      '[date]' => $this->format($this->time->getRequestTime(), 'j F Y'),
    ];
    $text = strtr((string) $this->settings()->get('offer_template'), $replace);
    // Collapse the gap left by empty terms.
    return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
  }

  /**
   * Sends the offer: fixes the letter text and emails a private link.
   */
  public function sendOffer(Offer $offer): void {
    $application = $offer->application();
    if (!$application || $offer->status() !== 'draft') {
      throw new \RuntimeException('Only a draft offer can be sent.');
    }
    $offer->set('letter', $this->letterText($offer, $application))
      ->set('token', Crypt::randomBytesBase64(32))
      ->set('status', 'sent')
      ->set('sent_at', $this->time->getRequestTime())
      ->save();
    $this->setStage($application, 'offered', 'Offer sent for ' . $offer->get('position')->value . '.');
    $this->send('offer_ready', (string) $application->get('email')->value, [
      'name' => $application->get('first_name')->value,
      'job' => (string) $offer->get('position')->value,
      'url' => $this->offerUrl($offer)->toString(),
      'by' => $this->longDate((string) $offer->get('respond_by')->value),
    ]);
  }

  /**
   * Withdraws a sent offer; its link stops working.
   */
  public function withdrawOffer(Offer $offer): void {
    if (!in_array($offer->status(), ['draft', 'sent'], TRUE)) {
      return;
    }
    $offer->set('status', 'withdrawn')->save();
    if ($application = $offer->application()) {
      $this->addNote($application, 'Offer withdrawn.');
    }
  }

  /**
   * Records the applicant's reply to an offer.
   *
   * @throws \RuntimeException
   *   When the offer can no longer be answered.
   */
  public function respond(Offer $offer, bool $accept, string $name, string $ip): void {
    if ($offer->status() !== 'sent') {
      throw new \RuntimeException('This offer can no longer be answered online. Please contact the clinic.');
    }
    $offer->set('status', $accept ? 'accepted' : 'declined')
      ->set('responded_at', $this->time->getRequestTime())
      ->set('response_name', trim($name))
      ->set('response_ip', $ip)
      ->save();
    $application = $offer->application();
    if ($application) {
      $answer = ($accept ? 'Accepted' : 'Declined') . ' the offer online, signed "' . trim($name) . '".';
      $this->setStage($application, $accept ? 'hired' : 'withdrawn', $answer, 'applicant');
    }
    $notify = (string) $this->settings()->get('notify_email');
    if ($notify !== '' && $application) {
      $this->send('offer_reply', $notify, [
        'name' => $application->label(),
        'job' => (string) $offer->get('position')->value,
        'answer' => $accept ? 'accepted' : 'declined',
        'url' => Url::fromRoute('ruby_careers.application', ['ruby_job_application' => $application->id()], ['absolute' => TRUE])->toString(),
      ]);
    }
  }

  /**
   * An offer by its link key.
   */
  public function offerByToken(string $token): ?Offer {
    if ($token === '') {
      return NULL;
    }
    $found = $this->storage('ruby_job_offer')->loadByProperties(['token' => $token]);
    $offer = reset($found);
    return $offer instanceof Offer && hash_equals((string) $offer->get('token')->value, $token) ? $offer : NULL;
  }

  /**
   * The applicant's private link to an offer.
   */
  public function offerUrl(Offer $offer): Url {
    return Url::fromRoute('ruby_careers.offer_reply', ['token' => $offer->get('token')->value], ['absolute' => TRUE]);
  }

  /**
   * Creates an active staff login for a new joiner and emails them.
   *
   * Drupal emails a one-time link so they set their own password.
   *
   * @throws \RuntimeException
   *   When the email already has a login, or the role is not allowed.
   */
  public function createStaffAccount(Application $application, string $role): UserInterface {
    if (!isset(self::LOGIN_ROLES[$role])) {
      throw new \RuntimeException('Choose doctor, nurse or receptionist.');
    }
    $email = (string) $application->get('email')->value;
    $users = $this->storage('user');
    if ($users->loadByProperties(['mail' => $email])) {
      throw new \RuntimeException(sprintf('%s already has a login on this site.', $email));
    }
    $base = strtolower(preg_replace('/[^a-z0-9]+/i', '.', $application->label()) ?? 'staff');
    $base = trim($base, '.') ?: 'staff';
    $name = $base;
    for ($i = 2; $users->loadByProperties(['name' => $name]); $i++) {
      $name = $base . $i;
    }
    /** @var \Drupal\user\UserInterface $account */
    $account = $users->create(['name' => $name, 'mail' => $email, 'init' => $email, 'status' => 1]);
    $account->addRole($role);
    $account->save();
    $application->set('staff_account', $account->id());
    $this->addNote($application, sprintf('Staff login "%s" created with the %s role; sign-in email sent.', $name, self::LOGIN_ROLES[$role]));
    $this->userNotifications->sendRegisterAdminCreated($account);
    $this->logger->notice('@user created a @role login for a new joiner.', [
      '@user' => $this->currentUser->getAccountName(),
      '@role' => $role,
    ]);
    return $account;
  }

  /**
   * Deletes CVs older than the keep period.
   *
   * @return int
   *   How many CVs were deleted.
   */
  public function purgeOldCvs(): int {
    $days = max(30, (int) ($this->settings()->get('cv_keep_days') ?: 180));
    $ids = $this->storage('ruby_job_application')->getQuery()
      ->accessCheck(FALSE)
      ->exists('cv')
      ->condition('created', $this->time->getRequestTime() - $days * 86400, '<')
      ->range(0, 100)
      ->execute();
    $count = 0;
    foreach ($this->storage('ruby_job_application')->loadMultiple($ids) as $application) {
      $file = $application->get('cv')->entity;
      if ($file instanceof FileInterface) {
        $this->fileUsage->delete($file, 'ruby_careers', 'ruby_job_application', (string) $application->id(), 0);
        $file->delete();
      }
      $application->set('cv', NULL);
      $this->addNote($application, sprintf('CV deleted after %d days, as the privacy notice says.', $days));
      $count++;
    }
    return $count;
  }

  /**
   * A timestamp in the clinic's time zone.
   */
  public function format(int $timestamp, string $pattern): string {
    return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone(self::TIMEZONE))->format($pattern);
  }

  /**
   * A "Y-m-d" date as "1 February 2027"; anything else unchanged.
   */
  public function longDate(string $date): string {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
      return $date;
    }
    return (new \DateTimeImmutable($date, new \DateTimeZone(self::TIMEZONE)))->format('j F Y');
  }

  /**
   * Sends one hiring email from the hiring address.
   */
  private function send(string $key, string $to, array $params): void {
    $params['from'] = (string) ($this->settings()->get('mail_from') ?: 'accounts@rubyhealthcarecenter.com');
    $result = $this->mailManager->mail('ruby_careers', $key, $to, 'en', $params);
    if (empty($result['result'])) {
      $this->logger->warning('Hiring email @key could not be sent.', ['@key' => $key]);
    }
  }

  /**
   * Careers settings.
   */
  private function settings(): ImmutableConfig {
    return $this->configFactory->get('ruby_careers.settings');
  }

  /**
   * Entity storage, for the hiring forms.
   */
  public function storage(string $type): EntityStorageInterface {
    return $this->entityTypeManager->getStorage($type);
  }

}
