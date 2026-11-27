<?php

declare(strict_types=1);

namespace Drupal\ticket_relay_sender\Hook;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Url;
use Drupal\ticket_relay_sender\DestinationRepository;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Sender hooks.
 */
final class SenderHooks {

  public function __construct(
    private readonly AccountProxyInterface $currentUser,
    private readonly RouteMatchInterface $routeMatch,
    private readonly RequestStack $requestStack,
    private readonly DestinationRepository $destinations,
  ) {}

  /**
   * Implements hook_page_bottom().
   *
   * Button to report a problem on the page being viewed.
   */
  #[Hook('page_bottom')]
  public function pageBottom(array &$page_bottom): void {
    $allowed = $this->currentUser->hasPermission('use ticket relay tickets');
    $route = (string) $this->routeMatch->getRouteName();
    $build = [
      '#cache' => [
        'contexts' => ['user.permissions', 'url'],
        'tags' => [DestinationRepository::CACHE_TAG],
      ],
    ];
    if ($allowed && !str_starts_with($route, 'ticket_relay_sender.') && $this->destinations->all()) {
      $current = $this->requestStack->getCurrentRequest()->getUri();
      $build['link'] = [
        '#type' => 'link',
        '#title' => new TranslatableMarkup('Report'),
        '#url' => Url::fromRoute('ticket_relay_sender.add', [], ['query' => ['page' => $current]]),
        '#attributes' => ['class' => ['ticket-relay-report-button']],
        '#attached' => ['library' => ['ticket_relay/common']],
      ];
    }
    $page_bottom['ticket_relay_report'] = $build;
  }

}
