<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_sender\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ticket_relay_sender\DestinationRepository;
use Drupal\ticket_relay_sender\RelayClient;
use Drupal\ticket_relay_sender\RelayException;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Adds and edits a destination.
 */
final class DestinationForm extends FormBase {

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
    return 'ticket_relay_destination';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?string $destination = NULL): array {
    $current = $destination === NULL ? NULL : ($this->destinations->get($destination) ?? throw new NotFoundHttpException());
    $form_state->set('id', $destination);
    $form_state->set('current', $current);

    $form['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name'),
      '#default_value' => $current['name'] ?? '',
      '#required' => TRUE,
    ];
    $form['url'] = [
      '#type' => 'url',
      '#title' => $this->t('Receiver website URL'),
      '#description' => $this->t('HTTPS only. For example: https://www.example.com'),
      '#default_value' => $current['url'] ?? '',
      '#required' => TRUE,
    ];
    $form['key'] = [
      '#type' => 'password',
      '#title' => $this->t('API key'),
      '#description' => $current ? $this->t('Leave empty to keep the current one.') : '',
      '#required' => $current === NULL,
      '#maxlength' => 128,
    ];
    $form['actions']['#type'] = 'actions';
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $url = rtrim(trim((string) $form_state->getValue('url')), '/');
    $key = trim((string) $form_state->getValue('key'));
    $current = $form_state->get('current');

    if (!str_starts_with(strtolower($url), 'https://')) {
      $form_state->setErrorByName('url', $this->t('The URL must start with https://'));
      return;
    }
    // A new URL requires the key, so it is not sent to another server.
    if ($key === '' && $current && $url !== $current['url']) {
      $form_state->setErrorByName('key', $this->t('If you change the URL, enter the key again.'));
      return;
    }
    if ($form_state->getErrors()) {
      return;
    }
    $key = $key === '' ? $current['key'] : $key;
    try {
      $this->client->request(['url' => $url, 'key' => $key], 'GET');
    }
    catch (RelayException $e) {
      $form_state->setErrorByName('url', $e->getMessage());
      return;
    }
    $form_state->set('values', ['url' => $url, 'key' => $key]);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $values = $form_state->get('values');
    $this->destinations->save($form_state->get('id'), trim($form_state->getValue('name')), $values['url'], $values['key']);
    $this->messenger()->addStatus($this->t('Destination saved and connection checked.'));
    $form_state->setRedirect('ticket_relay_sender.destinations');
  }

}
