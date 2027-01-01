<?php

declare(strict_types=1);

namespace Drupal\ruby_assistant;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Serialization\Yaml;
use Drupal\ruby_assistant\Entity\Faq;

/**
 * Answers questions from clinic-approved text only.
 *
 * Order matters: emergency words first (108/112), then medicine and
 * diagnosis questions (always to the doctor), then approved answers.
 * Nothing is ever made up: no approved answer means "ask the clinic".
 */
final class Assistant {

  /**
   * Questions allowed per address per hour.
   */
  public const PER_HOUR = 60;

  /**
   * Words that never help matching.
   */
  private const STOP = [
    'the', 'and', 'for', 'you', 'your', 'are', 'can', 'how', 'what', 'when', 'where', 'who', 'does',
    'with', 'from', 'this', 'that', 'have', 'there', 'about', 'please', 'want', 'need', 'will', 'clinic',
  ];

  /**
   * Words in a self-harm question, which also get the mental health line.
   */
  private const SELF_HARM = ['suicide', 'kill myself', 'end my life', 'self harm', 'hurt myself'];

  /**
   * Constructs the assistant.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly FloodInterface $flood,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Whether Ask Ruby is switched on.
   */
  public function enabled(): bool {
    return (bool) $this->configFactory->get('ruby_assistant.settings')->get('enabled');
  }

  /**
   * Whether this address may ask another question now.
   */
  public function allowed(string $ip): bool {
    if (!$this->flood->isAllowed('ruby_assistant.ask', self::PER_HOUR, 3600, $ip)) {
      return FALSE;
    }
    $this->flood->register('ruby_assistant.ask', 3600, $ip);
    return TRUE;
  }

  /**
   * A safety word list, never empty.
   *
   * If the saved list is missing or empty, the module's built-in list is
   * used, so emergency and medicine questions are always caught.
   *
   * @return string[]
   *   The words or phrases.
   */
  public function words(string $key): array {
    $words = array_filter((array) $this->configFactory->get('ruby_assistant.settings')->get($key));
    if (!$words) {
      $defaults = Yaml::decode((string) file_get_contents(__DIR__ . '/../config/install/ruby_assistant.settings.yml'));
      $words = array_filter((array) ($defaults[$key] ?? []));
    }
    return array_values(array_map('strval', $words));
  }

  /**
   * Answers a question.
   *
   * @return array{type: string, text: string, question?: string, related?: array<int, string>}
   *   The kind of answer (emergency, self_harm, medical, answer, unknown)
   *   and its text. An approved answer also has the question it answers and
   *   up to two related questions.
   */
  public function answer(string $question): array {
    $text = $this->normalise($question);
    if ($text === '') {
      return ['type' => 'empty', 'text' => ''];
    }
    foreach (array_merge($this->words('emergency_words'), self::SELF_HARM) as $phrase) {
      if ($this->has($text, (string) $phrase)) {
        $harm = (bool) array_filter(self::SELF_HARM, fn($p) => $this->has($text, $p));
        return [
          'type' => $harm ? 'self_harm' : 'emergency',
          'text' => 'If this might be an emergency, call 108 for an ambulance or 112 now, or go to the nearest hospital emergency department. Do not wait for a reply here.'
            . ($harm ? ' You can also call Tele-MANAS on 14416 (free, any time) to talk to a trained counsellor.' : ''),
        ];
      }
    }
    foreach ($this->words('medicine_words') as $phrase) {
      if ($this->has($text, (string) $phrase)) {
        return [
          'type' => 'medical',
          'text' => "I can't advise on medicines, doses or what an illness might be. Please ask the doctor at your visit, or a pharmacist. If you feel very unwell, call 108 or 112.",
        ];
      }
    }

    $scores = [];
    foreach ($this->usable() as $id => $faq) {
      $score = $this->score($text, $faq);
      if ($score > 0) {
        $scores[$id] = $score;
      }
    }
    arsort($scores);
    $best = array_key_first($scores);
    if ($best === NULL || $scores[$best] < 3) {
      $this->remember($question);
      $email = (string) $this->configFactory->get('ruby_site.settings')->get('email');
      return [
        'type' => 'unknown',
        'text' => "I don't have an approved answer for that yet."
          . ($email !== '' ? ' Please email ' . $email . ', or' : ' Please')
          . ' use the call-back form on the Contact page, and the clinic will get back to you.',
      ];
    }
    $faqs = $this->usable();
    $related = [];
    foreach (array_slice(array_keys($scores), 1, 2) as $id) {
      if ($scores[$id] >= 2) {
        $related[$id] = (string) $faqs[$id]->get('question')->value;
      }
    }
    return [
      'type' => 'answer',
      'question' => (string) $faqs[$best]->get('question')->value,
      'text' => $this->render($faqs[$best]),
      'related' => $related,
    ];
  }

  /**
   * The approved answer to one listed question.
   */
  public function answerFaq(int $id): ?array {
    $faq = $this->usable()[$id] ?? NULL;
    return $faq ? [
      'type' => 'answer',
      'question' => (string) $faq->get('question')->value,
      'text' => $this->render($faq),
      'related' => [],
    ] : NULL;
  }

  /**
   * Questions to offer as buttons, in the clinic's order.
   *
   * @return array<int, string>
   *   Questions by id.
   */
  public function suggestions(int $limit = 8): array {
    $out = [];
    foreach ($this->usable() as $id => $faq) {
      $out[$id] = (string) $faq->get('question')->value;
      if (count($out) >= $limit) {
        break;
      }
    }
    return $out;
  }

  /**
   * Published answers whose clinic details are all filled in.
   *
   * @return \Drupal\ruby_assistant\Entity\Faq[]
   *   Answers by id, in the clinic's order.
   */
  public function usable(): array {
    $ids = $this->storage('ruby_faq')->getQuery()->accessCheck(FALSE)
      ->condition('published', 1)->sort('weight')->sort('id')->execute();
    $values = $this->tokenValues();
    $out = [];
    foreach ($this->storage('ruby_faq')->loadMultiple($ids) as $id => $faq) {
      preg_match_all('/\[([a-z]+)\]/', (string) $faq->get('answer')->value, $m);
      $missing = array_filter($m[1], fn($token) => ($values[$token] ?? '') === '');
      if (!$missing) {
        $out[(int) $id] = $faq;
      }
    }
    return $out;
  }

  /**
   * An answer's text with clinic details filled in.
   */
  public function render(Faq $faq): string {
    $values = $this->tokenValues();
    return (string) preg_replace_callback('/\[([a-z]+)\]/', fn($m) => $values[$m[1]] ?? $m[0], (string) $faq->get('answer')->value);
  }

  /**
   * Clinic details an answer may use, as [token] => value.
   *
   * @return array<string, string>
   *   Values; empty when not filled in yet.
   */
  public function tokenValues(): array {
    $site = $this->configFactory->get('ruby_site.settings');
    $hours = trim((string) $site->get('opening_hours'));
    $booking = (bool) $this->configFactory->get('ruby_booking.settings')->get('enabled');
    return [
      'address' => trim((string) $site->get('address')),
      'phone' => trim((string) $site->get('phone')),
      'whatsapp' => trim((string) $site->get('whatsapp')),
      'email' => trim((string) $site->get('email')),
      'hours' => $hours === '' ? '' : str_replace("\n", '; ', $hours),
      'fee' => trim((string) $this->configFactory->get('ruby_assistant.settings')->get('fee')),
      'book' => $booking ? 'the Book online page on this website' : '',
    ];
  }

  /**
   * Deletes unanswered questions older than the setting (cron).
   */
  public function purgeUnanswered(): int {
    $days = max(1, (int) ($this->configFactory->get('ruby_assistant.settings')->get('keep_unanswered_days') ?: 90));
    $storage = $this->storage('ruby_faq_unanswered');
    $ids = $storage->getQuery()->accessCheck(FALSE)
      ->condition('created', $this->time->getRequestTime() - $days * 86400, '<')->execute();
    if ($ids) {
      $storage->delete($storage->loadMultiple($ids));
    }
    return count($ids);
  }

  /**
   * Adds the starter answers, unless answers already exist.
   */
  public function seed(): void {
    $storage = $this->storage('ruby_faq');
    if ($storage->getQuery()->accessCheck(FALSE)->count()->execute()) {
      return;
    }
    foreach (StarterAnswers::list() as $weight => [$question, $keywords, $answer]) {
      $storage->create([
        'question' => $question,
        'keywords' => $keywords,
        'answer' => $answer,
        'weight' => $weight,
        'published' => TRUE,
      ])->save();
    }
  }

  /**
   * Entity storage.
   */
  public function storage(string $type): EntityStorageInterface {
    return $this->entityTypeManager->getStorage($type);
  }

  /**
   * How well a question matches an answer.
   */
  private function score(string $text, Faq $faq): int {
    $score = 0;
    foreach (explode(',', mb_strtolower((string) $faq->get('keywords')->value)) as $phrase) {
      $phrase = trim($phrase);
      if ($phrase !== '' && $this->has($text, $phrase)) {
        $score += 3;
      }
    }
    $words = array_unique(preg_split('/\s+/u', $this->normalise((string) $faq->get('question')->value)) ?: []);
    foreach ($words as $word) {
      if (mb_strlen($word) >= 3 && !in_array($word, self::STOP, TRUE) && $this->has($text, $word)) {
        $score++;
      }
    }
    return $score;
  }

  /**
   * Keeps an unanswered question, words only, to improve the answers.
   */
  private function remember(string $question): void {
    $this->storage('ruby_faq_unanswered')->create(['question' => mb_substr(trim($question), 0, 200)])->save();
  }

  /**
   * Lower case, punctuation as spaces, single spaces.
   */
  private function normalise(string $text): string {
    $text = mb_strtolower($text);
    $text = (string) preg_replace("/[^\\p{L}\\p{N}']+/u", ' ', $text);
    return trim((string) preg_replace('/\s+/u', ' ', $text));
  }

  /**
   * Whether the text holds a word or phrase as whole words.
   */
  private function has(string $text, string $phrase): bool {
    $phrase = $this->normalise($phrase);
    return $phrase !== '' && (bool) preg_match('/(^|\s)' . preg_quote($phrase, '/') . '(\s|$)/u', $text);
  }

}
