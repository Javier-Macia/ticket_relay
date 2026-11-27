/**
 * Paste images and capture the screen into an attachment field.
 */
((Drupal, once) => {
  const addFiles = (input, files, status) => {
    const list = new DataTransfer();
    [...input.files, ...files].forEach((file) => list.items.add(file));
    input.files = list.files;
    status.textContent = Drupal.t('Files ready: @names', {
      '@names': [...input.files].map((file) => file.name).join(', '),
    });
  };

  const capture = async () => {
    const stream = await navigator.mediaDevices.getDisplayMedia({
      video: true,
    });
    try {
      const video = document.createElement('video');
      video.srcObject = stream;
      await video.play();
      // Wait for the browser screen picker to close.
      await new Promise((resolve) => {
        setTimeout(resolve, 500);
      });
      const canvas = document.createElement('canvas');
      canvas.width = video.videoWidth;
      canvas.height = video.videoHeight;
      canvas.getContext('2d').drawImage(video, 0, 0);
      // JPEG keeps large screens under the size limit.
      const blob = await new Promise((resolve) => {
        canvas.toBlob(resolve, 'image/jpeg', 0.85);
      });
      return new File([blob], `captura-${Date.now()}.jpg`, {
        type: 'image/jpeg',
      });
    } finally {
      stream.getTracks().forEach((track) => track.stop());
    }
  };

  Drupal.behaviors.ticketRelayAttachments = {
    attach(context) {
      once(
        'ticket-relay-attachments',
        'input[type="file"][data-ticket-relay-attachments]',
        context,
      ).forEach((input) => {
        const tools = document.createElement('div');
        tools.className = 'ticket-relay-capture';
        const status = document.createElement('span');
        status.setAttribute('aria-live', 'polite');
        status.textContent = Drupal.t('You can also paste an image (Ctrl+V).');

        if (navigator.mediaDevices?.getDisplayMedia) {
          const button = document.createElement('button');
          button.type = 'button';
          button.className = 'button';
          button.textContent = Drupal.t('Capture screen');
          button.addEventListener('click', async () => {
            try {
              addFiles(input, [await capture()], status);
            } catch (error) {
              status.textContent = Drupal.t('The capture was not taken.');
            }
          });
          tools.appendChild(button);
        }
        tools.appendChild(status);
        input.insertAdjacentElement('afterend', tools);

        input.form.addEventListener('paste', (event) => {
          const images = [...event.clipboardData.files].filter((file) =>
            file.type.startsWith('image/'),
          );
          if (images.length) {
            event.preventDefault();
            addFiles(input, images, status);
          }
        });
      });
    },
  };
})(Drupal, once);
