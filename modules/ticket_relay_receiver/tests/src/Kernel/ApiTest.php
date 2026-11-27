<?php

declare(strict_types=1);

namespace Drupal\Tests\ticket_relay_receiver\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ticket_relay\TicketStatus;
use Drupal\ticket_relay_receiver\Entity\Source;
use Drupal\ticket_relay_receiver\Entity\Ticket;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API authentication, isolation between websites and validation.
 */
#[Group('ticket_relay')]
#[RunTestsInSeparateProcesses]
final class ApiTest extends KernelTestBase {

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
    'page_cache',
    'dynamic_page_cache',
    'ticket_relay',
    'ticket_relay_receiver',
  ];

  /**
   * API keys of the two test websites.
   */
  private array $keys = [];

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
    foreach (['a', 'b'] as $name) {
      $source = Source::create(['label' => $name, 'url' => "https://$name.example.com"]);
      $source->save();
      $this->keys[$name] = $source->generateKey();
    }
  }

  /**
   * No access without a valid key or with the website disabled.
   */
  public function testRejectsMissingWrongAndDisabledKeys(): void {
    $this->assertSame(401, $this->call('GET', '/api/ticket-relay/v1/tickets')->getStatusCode());
    $this->assertSame(401, $this->call('GET', '/api/ticket-relay/v1/tickets', '1.incorrecta')->getStatusCode());

    $source = Source::load(1);
    $source->set('status', FALSE)->save();
    $this->assertSame(401, $this->call('GET', '/api/ticket-relay/v1/tickets', $this->keys['a'])->getStatusCode());
  }

  /**
   * The previous key stops working.
   */
  public function testRegeneratingInvalidatesThePreviousKey(): void {
    $source = Source::load(1);
    $new = $source->generateKey();
    $this->assertSame(401, $this->call('GET', '/api/ticket-relay/v1/tickets', $this->keys['a'])->getStatusCode());
    $this->assertSame(200, $this->call('GET', '/api/ticket-relay/v1/tickets', $new)->getStatusCode());
  }

  /**
   * A website neither sees nor comments on another's tickets.
   */
  public function testSourcesOnlyReachTheirOwnTickets(): void {
    $created = $this->call('POST', '/api/ticket-relay/v1/tickets', $this->keys['a'], $this->ticket() + [
      'source' => 2,
      'status' => 'resolved',
    ]);
    $this->assertSame(201, $created->getStatusCode());
    $data = json_decode($created->getContent(), TRUE);
    // Origin and status are not taken from the request.
    $this->assertSame('new', $data['status']);
    $path = '/api/ticket-relay/v1/tickets/' . $data['id'];

    $this->assertSame(404, $this->call('GET', $path, $this->keys['b'])->getStatusCode());
    $comment = ['body' => 'Hola', 'author_name' => 'Intruso'];
    $this->assertSame(404, $this->call('POST', "$path/comments", $this->keys['b'], $comment)->getStatusCode());

    // The same URL with another key cannot come from a cache.
    $own = json_decode($this->call('GET', '/api/ticket-relay/v1/tickets', $this->keys['a'])->getContent(), TRUE);
    $this->assertSame(1, $own['total']);
    $other = json_decode($this->call('GET', '/api/ticket-relay/v1/tickets', $this->keys['b'])->getContent(), TRUE);
    $this->assertSame(0, $other['total']);
    $this->assertSame(401, $this->call('GET', '/api/ticket-relay/v1/tickets')->getStatusCode());
  }

  /**
   * The history records everything without exposing email addresses.
   */
  public function testHistoryRecordsCommentsAndStatusChanges(): void {
    $data = json_decode($this->call('POST', '/api/ticket-relay/v1/tickets', $this->keys['a'], $this->ticket())->getContent(), TRUE);
    $path = '/api/ticket-relay/v1/tickets/' . $data['id'];
    $comment = ['body' => 'Sigue fallando', 'author_name' => 'Ana', 'author_email' => 'ana@example.com'];
    $this->assertSame(201, $this->call('POST', "$path/comments", $this->keys['a'], $comment)->getStatusCode());

    $ticket = Ticket::load($data['id']);
    $this->assertInstanceOf(Ticket::class, $ticket);
    $this->container->get('Drupal\ticket_relay_receiver\TicketManager')->changeStatus($ticket, TicketStatus::from('in_progress'), 'Support');

    $response = $this->call('GET', $path, $this->keys['a']);
    $view = json_decode($response->getContent(), TRUE);
    $this->assertSame('in_progress', $view['status']);
    $this->assertSame(['comment', 'status'], array_column($view['activity'], 'kind'));
    $this->assertStringNotContainsString('ana@example.com', $response->getContent());
  }

  /**
   * Invalid data is rejected.
   */
  public function testRejectsInvalidData(): void {
    $invalid = [
      ['title' => ''],
      ['type' => 'otro'],
      ['page_url' => 'javascript:alert(1)'],
      ['author_email' => 'not-an-email'],
    ];
    foreach ($invalid as $override) {
      $response = $this->call('POST', '/api/ticket-relay/v1/tickets', $this->keys['a'], $override + $this->ticket());
      $this->assertSame(422, $response->getStatusCode(), json_encode($override));
    }
  }

  /**
   * Per website limits answer a 429 in JSON.
   */
  public function testWriteLimitPerSource(): void {
    $flood = $this->container->get('flood');
    for ($i = 0; $i < 120; $i++) {
      $flood->register('ticket_relay.write', 3600, '1');
    }
    $response = $this->call('POST', '/api/ticket-relay/v1/tickets', $this->keys['a']);
    $this->assertSame(429, $response->getStatusCode());
    $this->assertArrayHasKey('error', json_decode((string) $response->getContent(), TRUE));
    $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    $this->assertSame(200, $this->call('GET', '/api/ticket-relay/v1/tickets', $this->keys['a'])->getStatusCode());
  }

  /**
   * Minimal ticket data.
   */
  private function ticket(): array {
    return ['title' => 'Error', 'description' => 'No carga', 'author_name' => 'Ana'];
  }

  /**
   * Sends a request to the API.
   */
  private function call(string $method, string $path, string $key = '', ?array $body = NULL): Response {
    $server = ['CONTENT_TYPE' => 'application/json'] + ($key === '' ? [] : ['HTTP_X_TICKET_RELAY_KEY' => $key]);
    $request = Request::create("https://localhost$path", $method, server: $server, content: $body === NULL ? NULL : json_encode($body));
    return $this->container->get('http_kernel')->handle($request);
  }

}
