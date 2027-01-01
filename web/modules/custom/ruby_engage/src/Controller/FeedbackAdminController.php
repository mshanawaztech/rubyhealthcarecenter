<?php

declare(strict_types=1);

namespace Drupal\ruby_engage\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Private patient feedback, newest first, with the average.
 */
final class FeedbackAdminController extends ControllerBase {

  /**
   * Constructs the controller.
   */
  public function __construct(private readonly DateFormatterInterface $dateFormatter) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('date.formatter'));
  }

  /**
   * The list.
   */
  public function list(): array {
    $storage = $this->entityTypeManager()->getStorage('ruby_feedback');
    $ids = $storage->getQuery()->accessCheck(FALSE)->sort('id', 'DESC')->range(0, 200)->execute();
    $rows = [];
    $sum = 0;
    $low = 0;
    foreach ($storage->loadMultiple($ids) as $feedback) {
      $rating = (int) $feedback->get('rating')->value;
      $sum += $rating;
      $low += $rating <= 2 ? 1 : 0;
      $visit = $feedback->get('visit')->entity;
      $rows[] = [
        $this->dateFormatter->format((int) $feedback->get('created')->value, 'custom', 'j M Y'),
        str_repeat('★', $rating) . str_repeat('☆', 5 - $rating),
        $visit?->patient()?->label() ?? '',
        $visit ? $visit->get('token')->value . ' · ' . $visit->get('visit_date')->value : '',
        (string) $feedback->get('comment')->value,
      ];
    }
    $count = count($rows);
    $build['summary'] = [
      '#markup' => '<p>' . ($count
        ? $this->t('Average @avg out of 5 from the last @count answers. @low rated 2 or lower: worth a call.', [
          '@avg' => number_format($sum / $count, 1),
          '@count' => $count,
          '@low' => $low,
        ])
        : $this->t('No feedback yet. Patients with an email get one request after each visit.')) . '</p>',
    ];
    $build['table'] = [
      '#type' => 'table',
      '#header' => [$this->t('Date'), $this->t('Rating'), $this->t('Patient'), $this->t('Visit'), $this->t('Comment')],
      '#rows' => $rows,
      '#empty' => $this->t('No feedback yet.'),
    ];
    $build['#cache']['max-age'] = 0;
    return $build;
  }

}
