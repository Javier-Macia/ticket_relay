<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_sender;

/**
 * Failure talking to a destination. The message can be shown to users.
 */
final class RelayException extends \RuntimeException {}
