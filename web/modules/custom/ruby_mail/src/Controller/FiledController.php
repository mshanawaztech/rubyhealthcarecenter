<?php

declare(strict_types=1);

namespace Drupal\ruby_mail\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Url;
use Drupal\ruby_mail\Entity\MailLink;
use Drupal\ruby_mail\MailFiler;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Recently filed emails: who sent them and which record they belong to.
 */
final class FiledController extends ControllerBase {

  /**
   * Constructs the controller.
   */
  public function __construct(
    private readonly MailFiler $filer,
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_mail.filer'), $container->get('date.formatter'));
  }

  /**
   * The list.
   */
  public function list(): array {
    $build['help'] = [
      '#markup' => '<p>' . $this->t("New inbox emails are matched by the sender's address to a patient, a booking or a job applicant, every hour. Only a pointer is kept: the email itself stays in Zoho and opens here in Clinic mail.") . '</p>',
    ];
    $rows = [];
    foreach ($this->filer->recent() as $link) {
      $type = (string) $link->get('target_type')->value;
      $id = (int) $link->get('target_id')->value;
      $entity = $this->entityTypeManager()->hasDefinition($type) ? $this->entityTypeManager()->getStorage($type)->load($id) : NULL;
      $target = $this->filer->targetUrl($type, $id);
      $rows[] = [
        $this->dateFormatter->format((int) $link->get('received')->value, 'custom', 'j M Y, g:i A'),
        $link->get('from_email')->value,
        MailLink::TARGETS[$type] ?? $type,
        $entity && $target ? [
          'data' => [
            '#type' => 'link',
            '#title' => $entity->label(),
            '#url' => $target,
          ],
        ] : $this->t('(removed)'),
        [
          'data' => [
            '#type' => 'link',
            '#title' => $this->t('Open'),
            '#url' => Url::fromRoute('ruby_mail.message', ['box' => 'inbox', 'uid' => $link->get('uid_in_box')->value]),
          ],
        ],
      ];
    }
    $build['table'] = [
      '#type' => 'table',
      '#header' => [$this->t('Received'), $this->t('From'), $this->t('Filed against'), $this->t('Who'), ''],
      '#rows' => $rows,
      '#empty' => $this->t('No emails filed yet. New emails are checked every hour.'),
    ];
    $build['#cache']['max-age'] = 0;
    return $build;
  }

}
