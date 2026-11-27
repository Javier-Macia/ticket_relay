<?php

declare(strict_types=1);

namespace Drupal\Tests\ticket_relay_receiver\Kernel;

use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\Url;
use Drupal\KernelTests\KernelTestBase;
use Drupal\ticket_relay_receiver\Controller\InboxController;
use Drupal\ticket_relay_receiver\Entity\Source;
use Drupal\ticket_relay_receiver\Entity\Ticket;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Receiver inbox: access, escaping and status change.
 */
#[Group('ticket_relay')]
#[RunTestsInSeparateProcesses]
final class InboxTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'options',
    'field',
    'file',
    'views',
    'ticket_relay',
    'ticket_relay_receiver',
  ];

  /**
   * Test ticket.
   */
  private Ticket $ticket;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('ticket_relay_source');
    $this->installEntitySchema('ticket_relay_ticket');
    $this->installEntitySchema('ticket_relay_activity');
    $this->installEntitySchema('ticket_relay_attachment');
    $this->installEntitySchema('file');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['system']);
    $source = Source::create(['label' => 'Website', 'url' => 'https://example.com']);
    $source->save();
    $ticket = Ticket::create([
      'source' => $source->id(),
      'title' => '<script>alert(1)</script>',
      'description' => 'Text',
      'author_name' => 'Ana',
    ]);
    $ticket->save();
    $this->ticket = $ticket;
  }

  /**
   * No access or status changes without permission.
   */
  public function testRoutesRequirePermission(): void {
    $params = ['ticket_relay_ticket' => $this->ticket->id()];
    $routes = [
      'ticket_relay_receiver.board' => [],
      'entity.ticket_relay_ticket.canonical' => $params,
      'ticket_relay_receiver.status' => $params,
    ];
    foreach ($routes as $route => $arguments) {
      $url = Url::fromRoute($route, $arguments);
      $this->assertFalse($url->access(new AnonymousUserSession()), $route);
    }
    $route = $this->container->get('router.route_provider')->getRouteByName('ticket_relay_receiver.status');
    $this->assertSame('TRUE', $route->getRequirement('_csrf_request_header_token'));
  }

  /**
   * The board escapes received titles.
   */
  public function testBoardEscapesTitles(): void {
    $build = InboxController::create($this->container)->board(Request::create('/'));
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('&lt;script&gt;', $html);
    $this->assertStringNotContainsString('<script>alert', $html);
  }

  /**
   * Dragging changes the status; an unknown value is rejected.
   */
  public function testStatusEndpoint(): void {
    $controller = InboxController::create($this->container);
    $invalid = Request::create('/', 'POST', content: '{"status":"otro"}');
    $this->assertSame(422, $controller->status($invalid, $this->ticket)->getStatusCode());

    $valid = Request::create('/', 'POST', content: '{"status":"resolved"}');
    $this->assertSame(200, $controller->status($valid, $this->ticket)->getStatusCode());
    $this->assertSame('resolved', Ticket::load($this->ticket->id())->get('status')->value);
  }

}
