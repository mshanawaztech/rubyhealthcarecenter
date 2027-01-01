<?php

declare(strict_types=1);

namespace Drupal\ruby_promotions\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Url;
use Drupal\ruby_promotions\Entity\Promotion;
use Drupal\ruby_promotions\PromotionManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * The staff list of offers and promo codes.
 */
final class PromotionsController extends ControllerBase {

  /**
   * Constructs the controller.
   */
  public function __construct(
    private readonly PromotionManager $promotions,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('ruby_promotions.manager'),
      $container->get('date.formatter'),
      $container->get('datetime.time'),
    );
  }

  /**
   * Current offers, then removed ones that can be restored.
   */
  public function list(): array {
    $build['add'] = [
      '#type' => 'link',
      '#title' => $this->t('Add an offer or promo code'),
      '#url' => Url::fromRoute('ruby_promotions.add'),
      '#attributes' => ['class' => ['button', 'button--primary']],
      '#prefix' => '<p>',
      '#suffix' => '</p>',
    ];
    $build['help'] = [
      '#markup' => '<p>' . $this->t('An offer without a code applies by itself to online bookings. Promo codes are typed by the patient when booking online, or by reception when recording a payment. Offers never add up: the patient gets the one that gives most off.') . '</p>',
    ];
    $build['current'] = $this->table($this->promotions->all(), FALSE);
    $referrals = $this->promotions->referralStats();
    $build['referrals'] = [
      '#markup' => '<p>' . $this->t("Friend referrals: every patient seen gets their own code in the after-visit email (₹@amount off a friend's first visit, and a ₹@amount thank-you code for them). So far @codes codes given, @friends used by friends, @thanks thank-you codes sent.", [
        '@amount' => PromotionManager::REFERRAL_AMOUNT,
        '@codes' => $referrals['codes'],
        '@friends' => $referrals['friends'],
        '@thanks' => $referrals['thanks'],
      ]) . '</p>',
    ];
    $removed = $this->promotions->all(TRUE);
    if ($removed) {
      $build['removed_title'] = ['#markup' => '<h2>' . $this->t('Removed (can be restored)') . '</h2>'];
      $build['removed'] = $this->table($removed, TRUE);
    }
    $build['#cache']['max-age'] = 0;
    return $build;
  }

  /**
   * Removes an offer; it is kept and can be restored.
   */
  public function remove(Promotion $ruby_promotion): RedirectResponse {
    $this->promotions->remove($ruby_promotion);
    $this->messenger()->addStatus($this->t('@name removed. You can restore it from the list below.', ['@name' => $ruby_promotion->label()]));
    return $this->redirect('ruby_promotions.list');
  }

  /**
   * Restores a removed offer.
   */
  public function restore(Promotion $ruby_promotion): RedirectResponse {
    $this->promotions->restore($ruby_promotion);
    $this->messenger()->addStatus($this->t('@name restored.', ['@name' => $ruby_promotion->label()]));
    return $this->redirect('ruby_promotions.list');
  }

  /**
   * A table of offers.
   *
   * @param \Drupal\ruby_promotions\Entity\Promotion[] $offers
   *   The offers.
   * @param bool $removed
   *   Whether these are removed offers.
   */
  private function table(array $offers, bool $removed): array {
    $rows = [];
    foreach ($offers as $offer) {
      $left = $this->promotions->remaining($offer);
      $used = $this->promotions->usedCount($offer);
      $links = [];
      if ($removed) {
        $links[] = $this->link($this->t('Restore'), 'ruby_promotions.restore', $offer);
      }
      else {
        $links[] = [
          '#type' => 'link',
          '#title' => $this->t('Change'),
          '#url' => Url::fromRoute('ruby_promotions.edit', ['ruby_promotion' => $offer->id()]),
        ];
        $links[] = ['#markup' => ' · '];
        $links[] = $this->link($this->t('Remove'), 'ruby_promotions.remove', $offer);
      }
      $rows[] = [
        $offer->label(),
        $offer->code() !== '' ? $offer->code() : $this->t('Applies by itself'),
        $offer->describe(),
        Promotion::CHANNELS[$offer->get('channel')->value] ?? '',
        $left === NULL ? $this->t('@used used', ['@used' => $used]) : $this->t('@used used, @left left', [
          '@used' => $used,
          '@left' => $left,
        ]),
        $this->ends($offer),
        $this->status($offer, $removed),
        ['data' => $links],
      ];
    }
    return [
      '#type' => 'table',
      '#header' => [
        $this->t('Name'),
        $this->t('Code'),
        $this->t('Discount'),
        $this->t('Where'),
        $this->t('Used'),
        $this->t('Ends'),
        $this->t('Status'),
        '',
      ],
      '#rows' => $rows,
      '#empty' => $this->t('No offers yet.'),
    ];
  }

  /**
   * When an offer ends.
   */
  private function ends(Promotion $offer): string {
    $expires = (int) $offer->get('expires')->value;
    return $expires ? $this->dateFormatter->format($expires, 'custom', 'j M Y, g:i A') : (string) $this->t('No end date');
  }

  /**
   * A short status.
   */
  private function status(Promotion $offer, bool $removed): string {
    if ($removed) {
      return (string) $this->t('Removed');
    }
    $now = $this->time->getRequestTime();
    $expires = (int) $offer->get('expires')->value;
    $starts = (int) $offer->get('starts')->value;
    return match (TRUE) {
      !$offer->get('active')->value => (string) $this->t('Off'),
      $expires && $now > $expires => (string) $this->t('Expired'),
      $starts && $now < $starts => (string) $this->t('Starts later'),
      $this->promotions->remaining($offer) === 0 => (string) $this->t('Fully used'),
      default => (string) $this->t('On'),
    };
  }

  /**
   * A protected action link.
   */
  private function link($title, string $route, Promotion $offer): array {
    return [
      '#type' => 'link',
      '#title' => $title,
      '#url' => Url::fromRoute($route, ['ruby_promotion' => $offer->id()]),
    ];
  }

}
