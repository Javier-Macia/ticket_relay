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
 * Comment on a ticket.
 */
final class CommentForm extends FormBase {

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
    return 'ticket_relay_comment';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, string $destination = '', string $ticket_id = '', bool $resolved = FALSE): array {
    $form_state->set('destination', $destination);
    $form_state->set('ticket_id', $ticket_id);
    $form['body'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Comment'),
      '#maxlength' => 10000,
    ];
    if ($resolved) {
      $form['reopen'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Still not solved: reopen the ticket'),
        '#description' => $this->t('Explain in the comment what still fails.'),
      ];
    }
    $form['attachments'] = [
      '#type' => 'file',
      '#title' => $this->t('Attachments and screenshots'),
      '#description' => $this->t('Up to 5 files of 5 MB: images, PDF or text.'),
      '#multiple' => TRUE,
      '#attributes' => ['data-ticket-relay-attachments' => TRUE],
      '#attached' => ['library' => ['ticket_relay/attachments']],
    ];
    $form['actions']['#type'] = 'actions';
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Add comment')];
    return $form;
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
    if (!$files && trim((string) $form_state->getValue('body')) === '') {
      $form_state->setErrorByName('body', $this->t('Write a comment or attach a file.'));
    }
    if ($form_state->getValue('reopen') && trim((string) $form_state->getValue('body')) === '') {
      $form_state->setErrorByName('body', $this->t('To reopen, explain what still fails.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $account = $this->currentUser();
    $author = (string) $account->getDisplayName();
    $destination = $this->destinations->get($form_state->get('destination'));
    $ticket_id = (int) $form_state->get('ticket_id');
    $body = trim((string) $form_state->getValue('body'));
    try {
      if ($body !== '') {
        $this->client->request($destination, 'POST', "/$ticket_id/comments", [
          'json' => [
            'body' => $body,
            'author_name' => $author,
            'author_email' => (string) $account->getEmail(),
            'reopen' => (bool) $form_state->getValue('reopen'),
          ],
        ]);
      }
    }
    catch (RelayException $e) {
      $this->messenger()->addError($e->getMessage());
      $form_state->setRebuild();
      return;
    }
    foreach ($this->client->upload($destination, $ticket_id, $form_state->get('files') ?? [], $author) as $error) {
      $this->messenger()->addError($error);
    }
    $this->messenger()->addStatus($this->t('Sent.'));
  }

}
