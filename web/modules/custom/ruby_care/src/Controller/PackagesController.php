<?php

declare(strict_types=1);

namespace Drupal\ruby_care\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\ruby_care\Care;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The public packages page and the package list for staff.
 */
final class PackagesController extends ControllerBase {

  /**
   * Constructs the controller.
   */
  public function __construct(private readonly Care $care) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_care.care'));
  }

  /**
   * The packages patients can book.
   */
  public function public(): array {
    $build['#attached']['library'][] = 'ruby_care/care';
    $build['#cache'] = ['tags' => ['ruby_package_list'], 'contexts' => ['url.path']];
    $packages = $this->care->packages(FALSE, TRUE);
    if (!$packages) {
      $build['none'] = [
        '#markup' => '<p>' . $this->t('Health check-up packages are coming soon. You can <a href=":url">book a consultation</a> now.', [
          ':url' => Url::fromRoute('ruby_booking.book')->toString(),
        ]) . '</p>',
      ];
      return $build;
    }
    $build['intro'] = [
      '#markup' => '<p>' . $this->t('Fixed-price check-ups with a doctor consultation. Pay at the clinic. For tests of sugar or cholesterol please come fasting (nothing to eat for 10 to 12 hours; water is fine).') . '</p>',
    ];
    $build['list'] = ['#type' => 'container', '#attributes' => ['class' => ['rb-packages']]];
    foreach ($packages as $package) {
      $items = array_values(array_filter(array_map('trim', explode("\n", (string) $package->get('includes')->value))));
      $build['list'][$package->id()] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['rb-package']],
        'name' => ['#plain_text' => $package->label(), '#prefix' => '<h2>', '#suffix' => '</h2>'],
        'summary' => [
          '#plain_text' => (string) $package->get('summary')->value,
          '#prefix' => '<p>',
          '#suffix' => '</p>',
          '#access' => (bool) $package->get('summary')->value,
        ],
        'price' => [
          '#markup' => '<p class="rb-package__price">₹' . number_format((float) $package->get('price')->value) . '</p>',
        ],
        'includes' => ['#theme' => 'item_list', '#items' => $items],
        'book' => [
          '#type' => 'link',
          '#title' => $this->t('Book this package'),
          '#url' => Url::fromRoute('ruby_booking.book', [], ['query' => ['package' => $package->id()]]),
          '#attributes' => ['class' => ['button', 'button--primary']],
        ],
      ];
    }
    return $build;
  }

  /**
   * Packages for staff: change, remove, restore; upcoming package bookings.
   */
  public function admin(): array {
    $build['#cache']['max-age'] = 0;
    $build['add'] = [
      '#type' => 'link',
      '#title' => $this->t('Add a package'),
      '#url' => Url::fromRoute('ruby_care.package_add'),
      '#attributes' => ['class' => ['button', 'button--primary']],
      '#prefix' => '<p>',
    ];
    $build['public'] = [
      '#type' => 'link',
      '#title' => $this->t('See the public page'),
      '#url' => Url::fromRoute('ruby_care.packages'),
      '#prefix' => ' ',
      '#suffix' => '</p>',
    ];
    $build['packages'] = $this->table($this->care->packages(), 'remove');
    $removed = $this->care->packages(TRUE);
    if ($removed) {
      $build['removed_title'] = ['#markup' => '<h2>' . $this->t('Removed (can be restored)') . '</h2>'];
      $build['removed'] = $this->table($removed, 'restore');
    }
    $rows = [];
    foreach ($this->care->upcomingPackageBookings() as ['booking' => $booking, 'link' => $link]) {
      $rows[] = [
        $booking->get('booking_date')->value,
        $booking->label(),
        trim($booking->get('first_name')->value . ' ' . $booking->get('last_name')->value),
        $link->get('package')->entity?->label() ?? '',
        '₹' . number_format((float) $link->get('price')->value),
      ];
    }
    $build['bookings'] = [
      '#type' => 'table',
      '#caption' => $this->t('Upcoming package bookings'),
      '#header' => [$this->t('Day'), $this->t('Reference'), $this->t('Patient'), $this->t('Package'), $this->t('Price')],
      '#rows' => $rows,
      '#empty' => $this->t('No package bookings yet.'),
    ];
    return $build;
  }

  /**
   * A table of packages.
   *
   * @param \Drupal\ruby_care\Entity\Package[] $packages
   *   The packages.
   * @param string $action
   *   The link to show: 'remove' or 'restore'.
   */
  private function table(array $packages, string $action): array {
    $rows = [];
    foreach ($packages as $package) {
      $rows[] = [
        $package->label(),
        '₹' . number_format((float) $package->get('price')->value),
        $package->get('active')->value ? $this->t('Shown') : $this->t('Hidden'),
        [
          'data' => [
            'edit' => [
              '#type' => 'link',
              '#title' => $this->t('Change'),
              '#url' => Url::fromRoute('ruby_care.package_edit', ['ruby_package' => $package->id()]),
              '#suffix' => ' · ',
              '#access' => $action === 'remove',
            ],
            'toggle' => [
              '#type' => 'link',
              '#title' => $action === 'remove' ? $this->t('Remove') : $this->t('Restore'),
              '#url' => Url::fromRoute('ruby_care.toggle', [
                'type' => 'package',
                'id' => $package->id(),
                'action' => $action,
              ], [
                'query' => ['destination' => Url::fromRoute('ruby_care.package_admin')->toString()],
              ]),
            ],
          ],
        ],
      ];
    }
    return [
      '#type' => 'table',
      '#header' => [$this->t('Package'), $this->t('Price'), $this->t('On the website'), ''],
      '#rows' => $rows,
      '#empty' => $this->t('No packages yet. Add one with the doctor: name, what is included and the price.'),
    ];
  }

}
