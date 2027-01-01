<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_assistant\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ruby_assistant\Controller\AskController;
use Drupal\ruby_assistant\Entity\Faq;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Ask Ruby answers only from approved text, and puts safety first.
 */
#[Group('ruby_assistant')]
#[RunTestsInSeparateProcesses]
final class AssistantTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'ruby_assistant', 'ruby_assistant_test'];

  /**
   * The assistant.
   *
   * @var \Drupal\ruby_assistant\Assistant
   */
  private $assistant;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('ruby_faq');
    $this->installEntitySchema('ruby_faq_unanswered');
    $this->installConfig(['ruby_assistant']);
    $this->config('ruby_site.settings')
      ->set('address', '2-76/7/A, C. Anjaiah Nagar, Gachibowli')
      ->set('email', 'info@example.com')
      ->set('phone', '')
      ->set('opening_hours', '')
      ->save();
    $this->assistant = $this->container->get('ruby_assistant.manager');
    $this->assistant->seed();
  }

  /**
   * Emergencies get 108 / 112 before anything else, even with other words.
   */
  public function testEmergencyFirst(): void {
    $result = $this->assistant->answer('My father has chest pain, what are your timings?');
    $this->assertSame('emergency', $result['type']);
    $this->assertStringContainsString('108', $result['text']);
    $this->assertStringContainsString('112', $result['text']);

    $harm = $this->assistant->answer('I want to end my life');
    $this->assertSame('self_harm', $harm['type']);
    $this->assertStringContainsString('14416', $harm['text']);

    $this->assertNotSame('emergency', $this->assistant->answer('What are the benefits of a health camp?')['type'], 'Whole words only: "benefits" is not "fits".');
  }

  /**
   * Empty saved word lists fall back to the built-in lists.
   */
  public function testEmptyWordListsStillSafe(): void {
    $this->config('ruby_assistant.settings')->clear('emergency_words')->set('medicine_words', [])->save();
    $this->assertSame('emergency', $this->assistant->answer('He has chest pain')['type']);
    $this->assertSame('self_harm', $this->assistant->answer('I want to end my life')['type']);
    $this->assertSame('medical', $this->assistant->answer('What dose of paracetamol?')['type']);
  }

  /**
   * Medicine and diagnosis questions always go to the doctor.
   */
  public function testNoMedicalAdvice(): void {
    foreach ([
      'What dose of paracetamol should my son take?',
      'Can I take antibiotics for a cold?',
      'is it serious if my sugar is 200',
    ] as $question) {
      $this->assertSame('medical', $this->assistant->answer($question)['type'], $question);
    }
  }

  /**
   * Approved answers are found by their words and filled from clinic details.
   */
  public function testApprovedAnswers(): void {
    $result = $this->assistant->answer('where is your clinic located?');
    $this->assertSame('answer', $result['type']);
    $this->assertSame('Where is the clinic?', $result['question']);
    $this->assertStringContainsString('C. Anjaiah Nagar', $result['text']);

    $cancel = $this->assistant->answer('how can I cancel my booking');
    $this->assertSame('How do I change or cancel my booking?', $cancel['question']);
  }

  /**
   * An answer needing a blank clinic detail is never shown half-empty.
   */
  public function testBlankDetailsHideAnswers(): void {
    $questions = $this->assistant->suggestions(50);
    $this->assertNotContains('What is your phone number?', $questions, 'No phone yet.');
    $this->assertNotContains('What are your OPD timings?', $questions, 'No hours yet.');
    $this->assertNotContains('What is the consultation fee?', $questions, 'No fee yet.');
    $this->assertNotSame('What is the consultation fee?', $this->assistant->answer('what is the fee')['question'] ?? '');

    $this->config('ruby_site.settings')->set('phone', '+91 90000 00000')->save();
    $this->config('ruby_assistant.settings')->set('fee', '₹300')->save();
    $phone = $this->assistant->answer('what is your phone number');
    $this->assertSame('What is your phone number?', $phone['question']);
    $this->assertStringContainsString('+91 90000 00000', $phone['text']);
    $this->assertStringContainsString('₹300', $this->assistant->answer('consultation fee')['text']);
  }

  /**
   * Unknown questions are kept without identity, then purged.
   */
  public function testUnknownIsKeptBriefly(): void {
    $result = $this->assistant->answer('Do you have parking for bikes?');
    $this->assertSame('unknown', $result['type']);
    $this->assertStringContainsString('info@example.com', $result['text']);
    $storage = $this->container->get('entity_type.manager')->getStorage('ruby_faq_unanswered');
    $items = $storage->loadMultiple();
    $this->assertCount(1, $items);
    $item = reset($items);
    $this->assertSame(['id', 'uuid', 'question', 'created'], array_keys($item->getFields()));

    $item->set('created', $this->container->get('datetime.time')->getRequestTime() - 91 * 86400)->save();
    $this->assertSame(1, $this->assistant->purgeUnanswered());
    $this->assertCount(0, $storage->loadMultiple());
  }

  /**
   * Hidden answers are kept but never given.
   */
  public function testHiddenAnswer(): void {
    $faq = current(Faq::loadMultiple());
    $faq->set('published', FALSE)->save();
    $this->assertNotSame($faq->get('question')->value, $this->assistant->answer('where is the clinic address')['question'] ?? '');
    $this->assertNotNull(Faq::load($faq->id()));
  }

  /**
   * The chat button gets answers as JSON, and nothing while switched off.
   */
  public function testChatAnswers(): void {
    $ask = function (array $query): array {
      $stack = $this->container->get('request_stack');
      $request = Request::create('/ask/answer', 'GET', $query);
      $request->setSession($stack->getCurrentRequest()->getSession());
      $stack->push($request);
      try {
        return json_decode((string) AskController::create($this->container)->answer()->getContent(), TRUE);
      }
      finally {
        $stack->pop();
      }
    };

    $this->config('ruby_assistant.settings')->set('enabled', TRUE)->save();
    $this->assertSame('emergency', $ask(['q' => 'my father has chest pain'])['type']);
    $answer = $ask(['q' => 'where is the clinic address']);
    $this->assertSame('answer', $answer['type']);
    $this->assertStringContainsString('Gachibowli', $answer['text']);
    $this->assertIsArray($answer['related']);
    $this->assertSame('empty', $ask([])['type']);

    $this->config('ruby_assistant.settings')->set('enabled', FALSE)->save();
    $this->expectException(NotFoundHttpException::class);
    $ask(['q' => 'timings']);
  }

}
