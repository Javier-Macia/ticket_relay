<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\ticket_relay_receiver\Entity\Source;

/**
 * Confirmation to replace the key of a source website.
 */
final class RegenerateKeyForm extends ConfirmFormBase {

  /**
   * Website whose key is replaced.
   */
  protected Source $source;

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ticket_relay_regenerate_key';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Source $ticket_relay_source = NULL): array {
    $this->source = $ticket_relay_source;
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion(): TranslatableMarkup {
    return $this->t('Generate a new key for @name?', ['@name' => $this->source->label()]);
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): TranslatableMarkup {
    return $this->t('The current key will stop working immediately.');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    return $this->source->toUrl('collection');
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->messenger()->addWarning($this->t('API key (shown only now): @key', [
      '@key' => $this->source->generateKey(),
    ]));
    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
