<?php

declare(strict_types=1);

namespace Drupal\ruby_engage\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\ruby_engage\Engagement;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The patient's "your turn" page: token and place in line, nothing else.
 */
final class TurnController extends ControllerBase {

  /**
   * Constructs the controller.
   */
  public function __construct(private readonly Engagement $engagement) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_engage.engagement'));
  }

  /**
   * The page. It refreshes itself every 30 seconds.
   */
  public function turn(string $token): array {
    $visit = $this->engagement->visitFor('turn', $token);
    if (!$visit) {
      throw new NotFoundHttpException();
    }
    $state = $this->engagement->turnState($visit);
    $message = match (TRUE) {
      $state['done'] => $this->t('Your visit today is finished. Thank you for coming.'),
      $state['status'] === 'called' => $this->t('It is your turn now. Please go to the doctor.'),
      $state['status'] === 'with_doctor' => $this->t('You are with the doctor.'),
      $state['ahead'] === 0 => $this->t('You are next. Please be at the clinic now.'),
      default => $this->formatPlural($state['ahead'], '1 patient is ahead of you. About @min minutes.', '@count patients are ahead of you. About @min minutes.', [
        '@min' => $state['minutes'],
      ]),
    };
    return [
      '#attached' => [
        'html_head' => [
          [['#tag' => 'meta', '#attributes' => ['http-equiv' => 'refresh', 'content' => '30']], 'ruby_engage_refresh'],
          [
            ['#tag' => 'meta', '#attributes' => ['name' => 'robots', 'content' => 'noindex, nofollow']],
            'ruby_engage_noindex',
          ],
        ],
      ],
      '#cache' => ['max-age' => 0],
      'token' => [
        '#markup' => '<p class="rb-turn-token" style="font-size:3rem;font-weight:800;margin:0">' . $state['token'] . '</p>',
      ],
      'message' => ['#markup' => '<p style="font-size:1.25rem">' . $message . '</p>'],
      'note' => [
        '#markup' => '<p><small>' . $this->t('This page updates by itself. Times are a rough guide; emergencies are seen first. In an emergency call 108 or 112.') . '</small></p>',
      ],
    ];
  }

}
