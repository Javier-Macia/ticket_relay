<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\ticket_relay\Attachments;
use Drupal\ticket_relay\TicketStatus;
use Drupal\ticket_relay_receiver\AttachmentStorage;
use Drupal\ticket_relay_receiver\Entity\Ticket;
use Drupal\ticket_relay_receiver\StaffList;
use Drupal\ticket_relay_receiver\TicketManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Status change and reply to a ticket.
 */
final class ManageTicketForm extends FormBase {

  public function __construct(
    protected TicketManager $ticketManager,
    protected AttachmentStorage $attachments,
    protected StaffList $staffList,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get(TicketManager::class),
      $container->get(AttachmentStorage::class),
      $container->get(StaffList::class),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ticket_relay_manage_ticket';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Ticket $ticket = NULL): array {
    $form_state->set('ticket', $ticket);
    $form['row'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['ticket-relay-form__row']],
    ];
    $form['row']['status'] = [
      '#type' => 'select',
      '#title' => $this->t('Status'),
      '#options' => TicketStatus::options(),
      '#default_value' => $ticket->get('status')->value,
    ];
    $staff = $this->staffList->options();
    $assignee = $ticket->get('assignee')->entity;
    if ($assignee instanceof AccountInterface) {
      // Saving must not unassign someone who is blocked or beyond the list.
      $staff += [$assignee->id() => $assignee->getDisplayName()];
    }
    // Status on screen, so a later reopening is not overwritten.
    $form['seen_status'] = [
      '#type' => 'hidden',
      '#default_value' => $ticket->get('status')->value,
    ];
    $form['row']['assignee'] = [
      '#type' => 'select',
      '#title' => $this->t('Assigned to'),
      '#options' => $staff,
      '#empty_option' => $this->t('- Nobody -'),
      '#default_value' => $assignee ? $assignee->id() : '',
    ];
    $form['body'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Reply'),
      '#description' => $this->t('The website that sent the ticket will see it, unless it is an internal note.'),
      '#maxlength' => 10000,
    ];
    $form['internal'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Internal note (only your team sees it)'),
    ];
    if ($this->attachments->isAvailable()) {
      $form['attachments'] = [
        '#type' => 'file',
        '#title' => $this->t('Attach files or screenshots'),
        '#multiple' => TRUE,
        '#attributes' => ['data-ticket-relay-attachments' => TRUE],
        '#attached' => ['library' => ['ticket_relay/attachments']],
      ];
    }
    $form['actions']['#type'] = 'actions';
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save')];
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
    if ($files && $form_state->getValue('internal')) {
      // The source website sees attachments.
      $form_state->setErrorByName('attachments', $this->t('Internal notes do not accept attachments: the source website would see them.'));
    }
    $form_state->set('files', $files);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $ticket = $form_state->get('ticket');
    $author = (string) $this->currentUser()->getDisplayName();
    $ticket->set('assignee', $form_state->getValue('assignee') ?: NULL)->save();
    foreach ($form_state->get('files') ?? [] as $file) {
      $this->attachments->add($ticket, $file, $author, 'receiver');
      $this->ticketManager->touch($ticket);
    }
    if ($form_state->getValue('status') !== $form_state->getValue('seen_status')) {
      $this->ticketManager->changeStatus($ticket, TicketStatus::from($form_state->getValue('status')), $author);
    }
    $body = trim((string) $form_state->getValue('body'));
    if ($body !== '') {
      $form_state->getValue('internal')
        ? $this->ticketManager->addNote($ticket, $body, $author)
        : $this->ticketManager->addComment($ticket, $body, $author, 'receiver');
    }
    $this->messenger()->addStatus($this->t('Ticket updated.'));
  }

}
