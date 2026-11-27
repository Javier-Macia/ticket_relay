<?php

declare(strict_types=1);

namespace Drupal\Tests\ticket_relay_receiver\Kernel;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\StreamWrapper\PrivateStream;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\ticket_relay\TicketStatus;
use Drupal\ticket_relay_receiver\Controller\ReportController;
use Drupal\ticket_relay_receiver\Entity\Source;
use Drupal\ticket_relay_receiver\Entity\Ticket;
use Drupal\ticket_relay_receiver\TicketManager;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Attachments, report and no email.
 */
#[Group('ticket_relay')]
#[RunTestsInSeparateProcesses]
final class FeaturesTest extends KernelTestBase {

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
   * Keys of the two test websites.
   */
  private array $keys = [];

  /**
   * Ticket of the first website.
   */
  private Ticket $ticket;

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $this->setSetting('file_private_path', $this->siteDirectory . '/private');
    $container->register('stream_wrapper.private', PrivateStream::class)
      ->addTag('stream_wrapper', ['scheme' => 'private']);
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['source', 'ticket', 'activity', 'attachment'] as $type) {
      $this->installEntitySchema("ticket_relay_$type");
    }
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['system']);
    foreach (['a', 'b'] as $name) {
      $source = Source::create(['label' => $name, 'url' => "https://$name.example.com"]);
      $source->save();
      $this->keys[$name] = $source->generateKey();
    }
    $ticket = Ticket::create([
      'source' => 1,
      'title' => '=SUM(1)',
      'description' => 'Text',
      'author_name' => 'Ana',
      'author_email' => 'ana@example.com',
    ]);
    $ticket->save();
    $this->ticket = $ticket;
  }

  /**
   * Only its website uploads and downloads an attachment.
   */
  public function testAttachmentsAreIsolated(): void {
    $path = '/api/ticket-relay/v1/tickets/' . $this->ticket->id() . '/attachments';
    $this->assertSame(404, $this->upload($path, $this->keys['b'], "hola mundo\n")->getStatusCode());
    $ok = $this->upload($path, $this->keys['a'], "hola mundo\n");
    $this->assertSame(201, $ok->getStatusCode(), (string) $ok->getContent());

    $this->assertSame(404, $this->get("$path/1", $this->keys['b'])->getStatusCode());
    $this->assertSame(401, $this->get("$path/1", '')->getStatusCode());
    $response = $this->get("$path/1", $this->keys['a']);
    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    $this->assertStringStartsWith('attachment', (string) $response->headers->get('Content-Disposition'));
  }

  /**
   * The attachment is a private File, in use and closed to non staff.
   */
  public function testAttachmentIsPrivate(): void {
    $this->upload('/api/ticket-relay/v1/tickets/' . $this->ticket->id() . '/attachments', $this->keys['a'], "hola\n");
    $file = $this->container->get('entity_type.manager')->getStorage('file')->load(1);
    $this->assertStringStartsWith('private://ticket_relay/', $file->getFileUri());
    $this->assertTrue($file->isPermanent());
    $this->assertNotEmpty($this->container->get('file.usage')->listUsage($file));
    $this->assertFalse($file->access('download', new AnonymousUserSession()));
  }

  /**
   * The type is decided by content, not by name.
   */
  public function testRejectsDisallowedContent(): void {
    $path = '/api/ticket-relay/v1/tickets/' . $this->ticket->id() . '/attachments';
    $html = '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>';
    $this->assertSame(422, $this->upload($path, $this->keys['a'], $html)->getStatusCode());
  }

  /**
   * A real image is accepted and shown in the browser.
   */
  public function testAcceptsImages(): void {
    $path = '/api/ticket-relay/v1/tickets/' . $this->ticket->id() . '/attachments';
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    $this->assertSame(201, $this->upload($path, $this->keys['a'], $png)->getStatusCode());
    $response = $this->get("$path/1", $this->keys['a']);
    $this->assertSame('image/png', $response->headers->get('Content-Type'));
    $this->assertStringStartsWith('inline', (string) $response->headers->get('Content-Disposition'));
  }

  /**
   * The module sends no email.
   */
  public function testSendsNoMail(): void {
    $manager = $this->container->get(TicketManager::class);
    $manager->changeStatus($this->ticket, TicketStatus::from('in_progress'), 'Support');
    $manager->addComment($this->ticket, 'One', 'Support', 'receiver');
    $manager->addComment($this->ticket, 'Dos', 'Ana', 'source');
    $this->assertEmpty($this->container->get('state')->get('system.test_mail_collector', []));
  }

  /**
   * The report is shown and the CSV neutralises formulas.
   */
  public function testReportAndExport(): void {
    $controller = ReportController::create($this->container);
    $summary = $controller->summary();
    $this->assertSame('Ana', $summary['authors']['#rows'][0][0]);
    $this->assertSame('a', $summary['authors']['#rows'][0][1]);

    ob_start();
    $controller->export()->sendContent();
    $csv = (string) ob_get_clean();
    $this->assertStringContainsString("'=SUM(1)", $csv);
  }

  /**
   * Uploads a file named as an image.
   */
  private function upload(string $path, string $key, string $content): Response {
    $temp = tempnam(sys_get_temp_dir(), 'support');
    file_put_contents($temp, $content);
    $file = new UploadedFile($temp, 'captura.png', NULL, NULL, TRUE);
    $request = Request::create("https://localhost$path", 'POST', ['author_name' => 'Ana'], [], ['file' => $file], [
      'HTTP_X_TICKET_RELAY_KEY' => $key,
    ]);
    return $this->container->get('http_kernel')->handle($request);
  }

  /**
   * GET request to the API.
   */
  private function get(string $path, string $key): Response {
    $request = Request::create("https://localhost$path", server: $key === '' ? [] : ['HTTP_X_TICKET_RELAY_KEY' => $key]);
    return $this->container->get('http_kernel')->handle($request);
  }

}
