<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_sender\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\ticket_relay_sender\DestinationRepository;
use Drupal\ticket_relay_sender\RelayClient;
use Drupal\ticket_relay_sender\RelayException;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Destination list with connection check. Keys are not shown.
 */
final class DestinationsForm extends FormBase {

  public function __construct(
    protected DestinationRepository $destinations,
    protected RelayClient $client,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get(DestinationRepository::class), $container->get(RelayClient::class));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ticket_relay_destinations';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['table'] = [
      '#type' => 'table',
      '#header' => [$this->t('Name'), 'URL', $this->t('Connection'), $this->t('Operations')],
      '#empty' => $this->t('No destinations yet.'),
    ];
    foreach ($this->destinations->all() as $id => $destination) {
      $form['table'][$id]['name'] = ['#plain_text' => $destination['name']];
      $form['table'][$id]['url'] = ['#plain_text' => $destination['url']];
      $form['table'][$id]['check'] = [
        '#type' => 'submit',
        '#value' => $this->t('Check connection'),
        '#name' => 'check-' . $id,
        '#destination' => $id,
      ];
      $form['table'][$id]['operations'] = [
        '#type' => 'operations',
        '#links' => [
          'edit' => [
            'title' => $this->t('Edit'),
            'url' => Url::fromRoute('ticket_relay_sender.destination_edit', ['destination' => $id]),
          ],
          'delete' => [
            'title' => $this->t('Delete'),
            'url' => Url::fromRoute('ticket_relay_sender.destination_delete', ['destination' => $id]),
          ],
        ],
      ];
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $destination = $this->destinations->get((string) ($form_state->getTriggeringElement()['#destination'] ?? ''));
    if (!$destination) {
      return;
    }
    try {
      $this->client->request($destination, 'GET');
      $this->messenger()->addStatus($this->t('Connected to @name.', ['@name' => $destination['name']]));
    }
    catch (RelayException $e) {
      $this->messenger()->addError($this->t('No connection to @name. @error', [
        '@name' => $destination['name'],
        '@error' => $e->getMessage(),
      ]));
    }
  }

}
