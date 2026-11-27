<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_sender\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\ticket_relay_sender\DestinationRepository;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Confirmation to delete a destination.
 */
final class DestinationDeleteForm extends ConfirmFormBase {

  public function __construct(protected DestinationRepository $destinations) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get(DestinationRepository::class));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ticket_relay_destination_delete';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?string $destination = NULL): array {
    $current = $this->destinations->get((string) $destination) ?? throw new NotFoundHttpException();
    $form_state->set('id', $destination);
    $form_state->set('name', $current['name']);
    $form = parent::buildForm($form, $form_state);
    $form['#title'] = $this->t('Delete the destination @name?', ['@name' => $current['name']]);
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion(): TranslatableMarkup {
    return $this->t('Delete the destination?');
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): TranslatableMarkup {
    return $this->t("This website's key is removed. Tickets stay at the receiver.");
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    return Url::fromRoute('ticket_relay_sender.destinations');
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->destinations->delete($form_state->get('id'));
    $this->messenger()->addStatus($this->t('Destination deleted.'));
    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
