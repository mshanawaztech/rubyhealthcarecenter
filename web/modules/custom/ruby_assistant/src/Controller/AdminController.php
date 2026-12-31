<?php

declare(strict_types=1);

namespace Drupal\ruby_assistant\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\ruby_assistant\Assistant;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Approved answers and unanswered questions, for administrators.
 */
final class AdminController extends ControllerBase {

  /**
   * Constructs the controller.
   */
  public function __construct(
    private readonly Assistant $assistant,
    private readonly DateFormatterInterface $dates,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_assistant.manager'), $container->get('date.formatter'));
  }

  /**
   * The approved answers, in display order.
   */
  public function faqs(): array {
    $storage = $this->assistant->storage('ruby_faq');
    $usable = $this->assistant->usable();
    $rows = [];
    foreach ($storage->loadMultiple($storage->getQuery()->accessCheck(FALSE)->sort('weight')->sort('id')->execute()) as $id => $faq) {
      $published = (bool) $faq->get('published')->value;
      $rows[] = [
        Link::createFromRoute((string) $faq->get('question')->value, 'ruby_assistant.faq_edit', ['ruby_faq' => $id]),
        !$published ? $this->t('Hidden') : (isset($usable[$id]) ? $this->t('Shown') : $this->t('Waiting for a clinic detail')),
        $faq->get('weight')->value,
      ];
    }
    return [
      'intro' => [
        '#markup' => '<p>' . $this->t('Ask Ruby only ever gives these answers. "Waiting for a clinic detail" means the answer uses a detail, such as the phone number or hours, that is not filled in yet under Clinic details or Ask Ruby settings.') . '</p>',
      ],
      'add' => Link::createFromRoute($this->t('Add an approved answer'), 'ruby_assistant.faq_add', [], ['attributes' => ['class' => [
        'button',
        'button--primary',
      ]]])->toRenderable(),
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Question'), $this->t('Status'), $this->t('Order')],
        '#rows' => $rows,
        '#empty' => $this->t('No answers yet.'),
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Questions Ask Ruby could not answer, newest first.
   */
  public function unanswered(): array {
    $storage = $this->assistant->storage('ruby_faq_unanswered');
    $days = (int) ($this->config('ruby_assistant.settings')->get('keep_unanswered_days') ?: 90);
    $rows = [];
    foreach ($storage->loadMultiple($storage->getQuery()->accessCheck(FALSE)->sort('id', 'DESC')->range(0, 200)->execute()) as $item) {
      $question = (string) $item->get('question')->value;
      $rows[] = [
        $this->dates->format((int) $item->get('created')->value, 'custom', 'j M Y, g:i a', 'Asia/Kolkata'),
        $question,
        Link::fromTextAndUrl($this->t('Add an answer'), Url::fromRoute('ruby_assistant.faq_add', [], ['query' => ['question' => $question]])),
      ];
    }
    return [
      'intro' => [
        '#markup' => '<p>' . $this->t('Questions Ask Ruby had no approved answer for. Only the words asked are kept, with nothing about who asked, and they are deleted after @days days.', ['@days' => $days]) . '</p>',
      ],
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Asked'), $this->t('Question'), ''],
        '#rows' => $rows,
        '#empty' => $this->t('None so far.'),
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

}
