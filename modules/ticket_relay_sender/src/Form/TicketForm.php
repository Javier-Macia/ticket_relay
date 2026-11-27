<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_sender\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ticket_relay\Attachments;
use Drupal\ticket_relay_sender\DestinationRepository;
use Drupal\ticket_relay_sender\RelayClient;
use Drupal\ticket_relay_sender\RelayException;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * New ticket. Author and source website are filled in automatically.
 */
final class TicketForm extends FormBase {

  use TicketFieldsTrait;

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
    return 'ticket_relay_ticket';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $options = $this->destinations->options();
    if (!$options) {
      $form['empty'] = ['#markup' => $this->t('No destination is configured yet.')];
      return $form;
    }
    // With a single destination there is nothing to choose.
    $form['destination'] = count($options) === 1
      ? ['#type' => 'value', '#value' => array_key_first($options)]
      : [
        '#type' => 'select',
        '#title' => $this->t('Send to'),
        '#options' => $options,
        '#empty_option' => $this->t('- Select -'),
        '#required' => TRUE,
      ];
    $form += $this->ticketFields($this->pageFromQuery());
    $form['attachments'] = [
      '#type' => 'file',
      '#title' => $this->t('Attachments and screenshots'),
      '#description' => $this->t('Up to 5 files of 5 MB: images, PDF or text.'),
      '#multiple' => TRUE,
      '#attributes' => ['data-ticket-relay-attachments' => TRUE],
      '#attached' => ['library' => ['ticket_relay/attachments']],
    ];
    $form['actions']['#type'] = 'actions';
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Send')];
    return $form;
  }

  /**
   * Page where the report button was pressed.
   */
  private function pageFromQuery(): string {
    $page = $this->getRequest()->query->all()['page'] ?? '';
    return is_string($page) && strlen($page) <= 2048 && preg_match('#^https?://#i', $page) ? $page : '';
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $files = Attachments::fromRequest($this->getRequest());
    if ($error = Attachments::listError($files)) {
      $form_state->setErrorByName('attachments', $error);
    }
    $form_state->set('files', $files);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $id = (string) $form_state->getValue('destination');
    $account = $this->currentUser();
    $values = array_intersect_key($form_state->getValues(), array_flip([
      'title',
      'type',
      'priority',
      'description',
      'page_url',
    ]));
    try {
      $ticket = $this->client->request($this->destinations->get($id), 'POST', '', [
        'json' => $values + [
          'author_name' => $account->getDisplayName(),
          'author_email' => (string) $account->getEmail(),
        ],
      ]);
    }
    catch (RelayException $e) {
      $this->messenger()->addError($e->getMessage());
      // What was typed is kept, to retry.
      $form_state->setRebuild();
      return;
    }
    $ticket_id = (int) ($ticket['id'] ?? 0);
    if ($ticket_id <= 0) {
      $this->messenger()->addError($this->t('Invalid response.'));
      $form_state->setRebuild();
      return;
    }
    $this->messenger()->addStatus($this->t('Ticket sent.'));
    $errors = $this->client->upload($this->destinations->get($id), $ticket_id, $form_state->get('files') ?? [], (string) $account->getDisplayName());
    foreach ($errors as $error) {
      $this->messenger()->addError($error);
    }
    $form_state->setRedirect('ticket_relay_sender.view', [
      'destination' => $id,
      'ticket_id' => $ticket_id,
    ]);
  }

}
