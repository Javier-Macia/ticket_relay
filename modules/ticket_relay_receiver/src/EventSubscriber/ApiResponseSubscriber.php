<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_receiver\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * JSON errors and uncached responses on the API routes.
 */
final class ApiResponseSubscriber implements EventSubscriberInterface {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      KernelEvents::EXCEPTION => ['onException', 60],
      // After FinishResponseSubscriber, which sets its own header.
      KernelEvents::RESPONSE => ['onResponse', -100],
    ];
  }

  /**
   * Turns API HTTP errors into {"error": "..."}.
   */
  public function onException(ExceptionEvent $event): void {
    $exception = $event->getThrowable();
    if ($exception instanceof HttpExceptionInterface && $this->isApi($event->getRequest())) {
      $event->setResponse(new JsonResponse(['error' => $exception->getMessage()], $exception->getStatusCode()));
    }
  }

  /**
   * Keeps API responses out of caches.
   */
  public function onResponse(ResponseEvent $event): void {
    if ($this->isApi($event->getRequest())) {
      $event->getResponse()->headers->set('Cache-Control', 'no-store, private');
    }
  }

  /**
   * Whether the request is for the ticket relay API.
   */
  private function isApi(Request $request): bool {
    return str_starts_with((string) $request->attributes->get('_route'), 'ticket_relay_receiver.api.');
  }

}
