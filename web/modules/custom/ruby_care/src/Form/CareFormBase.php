<?php

declare(strict_types=1);

namespace Drupal\ruby_care\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\ruby_care\Care;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shared services for the care forms.
 */
abstract class CareFormBase extends FormBase {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The care service.
   *
   * @var \Drupal\ruby_care\Care
   */
  protected $care;

  /**
   * Constructs the form.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\ruby_care\Care $care
   *   The care service.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, Care $care) {
    $this->entityTypeManager = $entity_type_manager;
    $this->care = $care;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('entity_type.manager'), $container->get('ruby_care.care'));
  }

  /**
   * Whether a value is a real Y-m-d date.
   */
  protected static function isDate(string $value): bool {
    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== FALSE && $date->format('Y-m-d') === $value;
  }

}
