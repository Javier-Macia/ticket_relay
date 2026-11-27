<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ticket_relay_receiver\Entity\Source;

/**
 * Adds and edits a source website.
 */
final class SourceForm extends ContentEntityForm {

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $result = parent::save($form, $form_state);
    $source = $this->entity;
    assert($source instanceof Source);
    if ($result === SAVED_NEW) {
      $this->messenger()->addWarning($this->t('API key (shown only now): @key', [
        '@key' => $source->generateKey(),
      ]));
    }
    else {
      $this->messenger()->addStatus($this->t('Source website saved.'));
    }
    $form_state->setRedirectUrl($source->toUrl('collection'));
    return $result;
  }

}
