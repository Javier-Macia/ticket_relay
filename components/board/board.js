/**
 * Drag cards to change the status of a ticket.
 */
((Drupal, once) => {
  const updateCounts = (board) => {
    board.querySelectorAll('.ticket-relay-board__column').forEach((column) => {
      column.querySelector('.ticket-relay-board__count').textContent =
        column.querySelectorAll('.ticket-relay-board__card').length;
    });
  };

  const save = async (url, status) => {
    const token = await fetch(Drupal.url('session/token'));
    const response = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': await token.text(),
      },
      body: JSON.stringify({ status }),
    });
    if (!response.ok) {
      throw new Error(response.status);
    }
  };

  const filter = (wrapper) => {
    const value = (name) =>
      wrapper.querySelector(`[data-board-filter="${name}"]`).value;
    const text = value('text').trim().toLowerCase();
    const type = value('type');
    const priority = value('priority');
    wrapper.querySelectorAll('.ticket-relay-board__card').forEach((card) => {
      card.hidden = !(
        (!text || card.textContent.toLowerCase().includes(text)) &&
        (!type || card.dataset.type === type) &&
        (!priority || card.dataset.priority === priority)
      );
    });
  };

  Drupal.behaviors.ticketRelayBoard = {
    attach(context) {
      once('ticket-relay-filters', '.ticket-relay-board__filters', context).forEach(
        (filters) => {
          filters.addEventListener('input', () =>
            filter(filters.closest('.ticket-relay-board-wrapper')),
          );
        },
      );

      once(
        'ticket-relay-board',
        '[data-ticket-relay-board="editable"] .ticket-relay-board__list',
        context,
      ).forEach((list) => {
        window.Sortable.create(list, {
          group: 'ticket-relay-board',
          sort: false,
          delay: 200,
          delayOnTouchOnly: true,
          async onAdd(event) {
            const board = list.closest('.ticket-relay-board');
            updateCounts(board);
            try {
              await save(event.item.dataset.moveUrl, list.dataset.status);
              Drupal.announce(Drupal.t('Status updated.'));
            } catch (error) {
              // If saving fails, the card goes back to its column.
              event.from.appendChild(event.item);
              updateCounts(board);
              window.alert(Drupal.t('The status could not be changed.'));
            }
          },
        });
      });
    },
  };
})(Drupal, once);
