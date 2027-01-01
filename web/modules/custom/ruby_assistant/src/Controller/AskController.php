<?php

declare(strict_types=1);

namespace Drupal\ruby_assistant\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\ruby_assistant\Assistant;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The public Ask Ruby page. Works without JavaScript.
 */
final class AskController extends ControllerBase {

  /**
   * Constructs the controller.
   */
  public function __construct(
    private readonly Assistant $assistant,
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_assistant.manager'), $container->get('request_stack'));
  }

  /**
   * The page: a question box, the answer, and common questions.
   */
  public function page(): array {
    $admin = $this->currentUser()->hasPermission('administer ask ruby');
    if (!$this->assistant->enabled() && !$admin) {
      throw new NotFoundHttpException();
    }
    $request = $this->requestStack->getCurrentRequest();
    $question = trim(mb_substr((string) $request?->query->get('q', ''), 0, 300));
    $faq_id = (int) $request?->query->get('faq', 0);
    $here = Url::fromRoute('ruby_assistant.ask')->toString();

    $build = [
      '#attached' => [
        'library' => ['ruby_assistant/ask'],
        'html_head' => [[
          ['#tag' => 'meta', '#attributes' => ['name' => 'robots', 'content' => 'noindex']],
          'ruby_assistant_noindex',
        ]],
      ],
      '#cache' => ['max-age' => 0],
    ];
    if (!$this->assistant->enabled()) {
      $build['off'] = [
        '#markup' => '<p class="ask-off">' . $this->t('Preview for administrators: Ask Ruby is switched off, so patients cannot see this page yet.') . '</p>',
      ];
    }
    $build['notice'] = [
      '#markup' => '<p class="ask-notice">' . $this->t('Ask Ruby is an automated assistant. It answers common questions about the clinic from text the clinic has approved. It is not medical advice and does not know your health details.') . '</p>',
    ];
    $build['form'] = [
      '#type' => 'html_tag',
      '#tag' => 'form',
      '#attributes' => ['method' => 'get', 'action' => $here, 'class' => ['ask-form']],
      'label' => [
        '#type' => 'html_tag',
        '#tag' => 'label',
        '#value' => $this->t('Your question'),
        '#attributes' => ['for' => 'ask-q'],
      ],
      'q' => [
        '#type' => 'html_tag',
        '#tag' => 'input',
        '#attributes' => [
          'type' => 'text',
          'id' => 'ask-q',
          'name' => 'q',
          'value' => $question,
          'maxlength' => 300,
          'placeholder' => (string) $this->t('For example: what are your timings?'),
          'autocomplete' => 'off',
        ],
      ],
      'go' => [
        '#type' => 'html_tag',
        '#tag' => 'button',
        '#value' => $this->t('Ask'),
        '#attributes' => ['type' => 'submit', 'class' => ['button']],
      ],
    ];

    $result = NULL;
    if ($question !== '' || $faq_id) {
      if (!$this->assistant->allowed((string) $request?->getClientIp())) {
        $result = [
          'type' => 'limit',
          'text' => (string) $this->t('Too many questions for now. Please try again in an hour, or contact the clinic.'),
        ];
      }
      else {
        $result = $faq_id ? $this->assistant->answerFaq($faq_id) : $this->assistant->answer($question);
      }
    }
    if ($result && $result['type'] !== 'empty') {
      $build['answer'] = [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['ask-answer', 'ask-' . $result['type']],
          'role' => in_array($result['type'], ['emergency', 'self_harm'], TRUE) ? 'alert' : 'status',
        ],
        'q' => isset($result['question']) ? ['#markup' => '<p class="ask-q"><strong>' . Html::escape($result['question']) . '</strong></p>'] : [],
        'a' => ['#markup' => '<p>' . Html::escape($result['text']) . '</p>'],
      ];
      if (!empty($result['related'])) {
        $build['answer']['related'] = $this->questionLinks($result['related'], (string) $this->t('Related'));
      }
    }
    $build['common'] = $this->questionLinks($this->assistant->suggestions(), (string) $this->t('Common questions'));
    return $build;
  }

  /**
   * One answer for the chat button, as JSON.
   *
   * Same rules as the page: off means not found, and questions are
   * limited per address.
   */
  public function answer(): JsonResponse {
    if (!$this->assistant->enabled()) {
      throw new NotFoundHttpException();
    }
    $request = $this->requestStack->getCurrentRequest();
    $question = trim(mb_substr((string) $request?->query->get('q', ''), 0, 300));
    $faq_id = (int) $request?->query->get('faq', 0);
    if ($question === '' && !$faq_id) {
      $result = ['type' => 'empty', 'text' => ''];
    }
    elseif (!$this->assistant->allowed((string) $request?->getClientIp())) {
      $result = [
        'type' => 'limit',
        'text' => (string) $this->t('Too many questions for now. Please try again in an hour, or contact the clinic.'),
      ];
    }
    else {
      $result = ($faq_id ? $this->assistant->answerFaq($faq_id) : $this->assistant->answer($question))
        ?? ['type' => 'unknown', 'text' => (string) $this->t('That answer is no longer available.')];
    }
    $related = [];
    foreach ($result['related'] ?? [] as $id => $text) {
      $related[] = ['id' => $id, 'text' => $text];
    }
    $result['related'] = $related;
    $response = new JsonResponse($result);
    $response->headers->set('Cache-Control', 'no-store');
    $response->headers->set('X-Robots-Tag', 'noindex');
    return $response;
  }

  /**
   * A list of questions as links that show their approved answers.
   *
   * @param array<int, string> $questions
   *   Questions by answer id.
   * @param string $title
   *   The list title.
   */
  private function questionLinks(array $questions, string $title): array {
    $items = [];
    foreach ($questions as $id => $text) {
      $items[] = [
        '#type' => 'link',
        '#title' => $text,
        '#url' => Url::fromRoute('ruby_assistant.ask', [], ['query' => ['faq' => $id]]),
      ];
    }
    return $items ? [
      '#theme' => 'item_list',
      '#title' => $title,
      '#items' => $items,
      '#attributes' => ['class' => ['ask-links']],
    ] : [];
  }

}
