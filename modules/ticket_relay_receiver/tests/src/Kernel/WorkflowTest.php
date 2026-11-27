<?php

declare(strict_types=1);

namespace Drupal\Tests\ticket_relay_receiver\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\views\Views;
use Drupal\ticket_relay\TicketStatus;
use Drupal\ticket_relay_receiver\Entity\Source;
use Drupal\ticket_relay_receiver\Entity\Ticket;
use Drupal\ticket_relay_receiver\Form\ManageTicketForm;
use Drupal\ticket_relay_receiver\TicketManager;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Internal notes, reopening and waiting for a reply.
 */
#[Group('ticket_relay')]
#[RunTestsInSeparateProcesses]
final class WorkflowTest extends KernelTestBase {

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
   * Key of the test website.
   */
  private string $key;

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
    $this->installConfig(['system', 'ticket_relay_receiver']);
    $source = Source::create(['label' => 'Website', 'url' => 'https://example.com']);
    $source->save();
    $this->key = $source->generateKey();
    $this->api('POST', '', ['title' => 'Error', 'description' => 'No carga', 'author_name' => 'Ana']);
  }

  /**
   * Internal notes are not returned by the API nor count as a reply.
   */
  public function testInternalNotesStayInternal(): void {
    $this->manager()->addNote($this->ticket(), 'SECRET internal', 'Support');

    $this->assertStringNotContainsString('SECRET', $this->api('GET', '/1'));
    $list = json_decode($this->api('GET', ''), TRUE);
    $this->assertSame(0, $list['tickets'][0]['comments']);
    $this->assertFalse($this->ticket()->get('waiting_since')->isEmpty());
  }

  /**
   * Replying clears the wait; an answer from the website restores it.
   */
  public function testWaitingFollowsTheConversation(): void {
    $this->assertFalse($this->ticket()->get('waiting_since')->isEmpty());
    $this->manager()->addComment($this->ticket(), 'We are on it', 'Support', 'receiver');
    $this->assertTrue($this->ticket()->get('waiting_since')->isEmpty());
    $this->api('POST', '/1/comments', ['body' => 'Gracias', 'author_name' => 'Ana']);
    $this->assertFalse($this->ticket()->get('waiting_since')->isEmpty());
    $this->manager()->changeStatus($this->ticket(), TicketStatus::from('resolved'), 'Support');
    $this->assertTrue($this->ticket()->get('waiting_since')->isEmpty());
  }

  /**
   * The website can only reopen, and only when it asks to.
   */
  public function testSourceCanOnlyReopen(): void {
    $comment = ['body' => 'Sigue fallando', 'author_name' => 'Ana'];
    $this->manager()->changeStatus($this->ticket(), TicketStatus::from('on_hold'), 'Support');
    $this->api('POST', '/1/comments', $comment + ['reopen' => TRUE, 'status' => 'resolved']);
    $this->assertSame('on_hold', $this->ticket()->get('status')->value);

    $this->manager()->changeStatus($this->ticket(), TicketStatus::from('resolved'), 'Support');
    $this->api('POST', '/1/comments', $comment);
    $this->assertSame('resolved', $this->ticket()->get('status')->value);

    $this->api('POST', '/1/comments', $comment + ['reopen' => TRUE]);
    $this->assertSame('new', $this->ticket()->get('status')->value);
  }

  /**
   * A comment on a resolved ticket is still pending an answer.
   */
  public function testCommentOnResolvedTicketAwaitsReply(): void {
    $this->manager()->changeStatus($this->ticket(), TicketStatus::Resolved, 'Support');
    $this->assertNull($this->ticket()->getWaitingSince());
    $this->api('POST', '/1/comments', ['body' => 'Still failing', 'author_name' => 'Ana']);
    $this->assertSame('resolved', $this->ticket()->get('status')->value);
    $this->assertNotNull($this->ticket()->getWaitingSince());
    $this->manager()->addComment($this->ticket(), 'Checked', 'Support', 'receiver');
    $this->assertNull($this->ticket()->getWaitingSince());
  }

  /**
   * Saving the form keeps an assignee who is no longer listed.
   */
  public function testBlockedAssigneeIsKept(): void {
    $storage = $this->container->get('entity_type.manager')->getStorage('user');
    $storage->create(['uid' => 7, 'name' => 'gone', 'status' => 0])->save();
    $this->ticket()->set('assignee', 7)->save();
    $form = $this->container->get('form_builder')->getForm(ManageTicketForm::class, $this->ticket());
    $this->assertArrayHasKey(7, $form['row']['assignee']['#options']);
    $this->assertEquals(7, $form['row']['assignee']['#default_value']);
  }

  /**
   * Saving the entity directly also leaves history.
   */
  public function testAnyStatusChangeIsRecorded(): void {
    $this->ticket()->setStatus(TicketStatus::Resolved)->save();
    $view = json_decode($this->api('GET', '/1'), TRUE);
    $this->assertSame(['status'], array_column($view['activity'], 'kind'));
    $this->assertSame('resolved', $view['activity'][0]['to_status']);
    $this->assertNull($this->ticket()->getWaitingSince());
  }

  /**
   * Not even administrators delete records or read the key hash.
   */
  public function testRecordCannotBeDeleted(): void {
    $this->container->get('entity_type.manager')->getStorage('user')->create(['uid' => 1, 'name' => 'admin'])->save();
    $admin = $this->container->get('entity_type.manager')->getStorage('user')->load(1);
    $this->assertFalse($this->ticket()->access('delete', $admin));
    $source = Source::load(1);
    $this->assertFalse($source->access('delete', $admin));
    $this->assertFalse($source->get('key_hash')->access('view', $admin));
  }

  /**
   * Each list view shows its own tickets.
   */
  public function testInboxViews(): void {
    $this->installEntitySchema('user');
    $this->container->get('entity_type.manager')->getStorage('user')->create(['uid' => 5, 'name' => 'staff'])->save();
    $this->container->get('current_user')->setAccount($this->container->get('entity_type.manager')->getStorage('user')->load(5));
    $this->assertCount(1, $this->rows('waiting'));
    $this->assertCount(1, $this->rows('unassigned'));
    $this->assertCount(0, $this->rows('mine'));
    $this->ticket()->set('assignee', 5)->save();
    $this->assertCount(1, $this->rows('mine'));
    $this->assertCount(0, $this->rows('unassigned'));
    $this->manager()->changeStatus($this->ticket(), TicketStatus::from('resolved'), 'Support');
    $this->assertCount(0, $this->rows('waiting'));
    $this->assertCount(1, $this->rows('all'));
  }

  /**
   * Results of one of the view pages.
   */
  private function rows(string $display): array {
    $view = Views::getView('ticket_relay_tickets');
    $view->setDisplay("page_$display");
    $view->preExecute();
    $view->execute();
    return $view->result;
  }

  /**
   * The test ticket, freshly loaded.
   */
  private function ticket(): Ticket {
    $storage = $this->container->get('entity_type.manager')->getStorage('ticket_relay_ticket');
    $storage->resetCache();
    $ticket = $storage->load(1);
    assert($ticket instanceof Ticket);
    return $ticket;
  }

  /**
   * Ticket service.
   */
  private function manager(): TicketManager {
    return $this->container->get(TicketManager::class);
  }

  /**
   * Calls the API and returns the body.
   */
  private function api(string $method, string $path, ?array $body = NULL): string {
    $request = Request::create("https://localhost/api/ticket-relay/v1/tickets$path", $method, server: [
      'CONTENT_TYPE' => 'application/json',
      'HTTP_X_TICKET_RELAY_KEY' => $this->key,
    ], content: $body === NULL ? NULL : json_encode($body));
    return (string) $this->container->get('http_kernel')->handle($request)->getContent();
  }

}
