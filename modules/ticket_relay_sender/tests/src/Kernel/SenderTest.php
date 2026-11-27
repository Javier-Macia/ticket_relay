<?php

declare(strict_types=1);

namespace Drupal\Tests\ticket_relay_sender\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\ticket_relay_sender\Controller\TicketController;
use Drupal\ticket_relay_sender\DestinationRepository;
use Drupal\ticket_relay_sender\Form\DestinationForm;
use Drupal\ticket_relay_sender\Form\TicketForm;
use Drupal\ticket_relay_sender\RelayClient;
use Drupal\ticket_relay_sender\RelayException;
use Drupal\ticket_relay_sender\RemoteTicket;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\NullLogger;

/**
 * Key sending, errors and destination select.
 */
#[Group('ticket_relay')]
#[RunTestsInSeparateProcesses]
final class SenderTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'ticket_relay', 'ticket_relay_sender'];

  /**
   * The key travels in the header and redirects are not followed.
   */
  public function testClientSendsKeyAndRejectsRedirects(): void {
    $mock = new MockHandler([
      new Response(200, [], '{"total":0}'),
      new Response(302, ['Location' => 'https://otro.example.com']),
    ]);
    $client = new RelayClient(new Client(['handler' => HandlerStack::create($mock)]), new NullLogger());
    $destination = ['url' => 'https://example.com', 'key' => '1.secret'];

    $this->assertSame(['total' => 0], $client->request($destination, 'GET'));
    $this->assertSame('1.secret', $mock->getLastRequest()->getHeaderLine('X-Ticket-Relay-Key'));
    $this->assertSame('https://example.com/api/ticket-relay/v1/tickets', (string) $mock->getLastRequest()->getUri());

    $this->expectException(RelayException::class);
    $client->request($destination, 'GET');
  }

  /**
   * The destination select only shows with more than one.
   */
  public function testDestinationSelectorOnlyWithSeveral(): void {
    $repository = $this->container->get(DestinationRepository::class);
    $builder = $this->container->get('form_builder');
    $id = $repository->save(NULL, 'Uno', 'https://uno.example.com/', 'a');

    $form = $builder->getForm(TicketForm::class);
    $this->assertSame('value', $form['destination']['#type']);
    $this->assertSame($id, $form['destination']['#value']);
    $this->assertSame('https://uno.example.com', $repository->get($id)['url']);

    $repository->save(NULL, 'Dos', 'https://dos.example.com', 'b');
    $this->assertSame('select', $builder->getForm(TicketForm::class)['destination']['#type']);
  }

  /**
   * No http, and no URL change keeping the key.
   */
  public function testDestinationFormProtectsTheKey(): void {
    $repository = $this->container->get(DestinationRepository::class);
    $id = $repository->save(NULL, 'Uno', 'https://uno.example.com', 'a');
    $cases = [
      'url' => ['name' => 'Uno', 'url' => 'http://uno.example.com', 'key' => 'a'],
      'key' => ['name' => 'Uno', 'url' => 'https://otro.example.com', 'key' => ''],
    ];
    foreach ($cases as $field => $values) {
      $state = (new FormState())->setValues($values)->addBuildInfo('args', [$id]);
      $this->container->get('form_builder')->submitForm(DestinationForm::class, $state);
      $this->assertArrayHasKey($field, $state->getErrors());
    }
    $this->assertSame('https://uno.example.com', $repository->get($id)['url']);
  }

  /**
   * An attachment with a type that is not allowed is not served as such.
   */
  public function testAttachmentProxyRestrictsContentType(): void {
    $mock = new MockHandler([
      new Response(200, ['Content-Type' => 'text/html; charset=UTF-8'], '<script></script>'),
    ]);
    $this->container->set('http_client', new Client(['handler' => HandlerStack::create($mock)]));
    $id = $this->container->get(DestinationRepository::class)->save(NULL, 'Uno', 'https://uno.example.com', 'a');

    $response = TicketController::create($this->container)->attachment($id, '1', '2');
    $this->assertSame('application/octet-stream', $response->headers->get('Content-Type'));
    $this->assertStringStartsWith('attachment', (string) $response->headers->get('Content-Disposition'));
    $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
  }

  /**
   * Incomplete or malformed responses get a safe shape.
   */
  public function testRemoteDataIsNormalized(): void {
    $ticket = RemoteTicket::normalize(['id' => '3', 'title' => ['x'], 'activity' => ['bad', ['kind' => 'comment']]]);
    $this->assertSame(3, $ticket['id']);
    $this->assertSame('', $ticket['title']);
    $this->assertSame(['', 'comment'], array_column($ticket['activity'], 'kind'));
    $this->assertSame([], $ticket['attachments']);
  }

  /**
   * Uninstalling removes the stored keys.
   */
  public function testUninstallRemovesKeys(): void {
    $this->container->get(DestinationRepository::class)->save(NULL, 'One', 'https://one.example.com', 'a');
    $this->container->get('module_handler')->loadInclude('ticket_relay_sender', 'install');
    ticket_relay_sender_uninstall();
    $this->assertNull($this->container->get('state')->get('ticket_relay.destinations'));
  }

}
