<?php

declare(strict_types=1);

namespace Drupal\ticket_relay;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

/**
 * Attachment rules shared by receiver and sender.
 */
final class Attachments {

  public const MAX_FILES = 5;
  public const MAX_BYTES = 5242880;

  /**
   * Allowed types, by file content. SVG and HTML are left out.
   */
  public const TYPES = [
    'image/png' => 'png',
    'image/jpeg' => 'jpg',
    'image/gif' => 'gif',
    'image/webp' => 'webp',
    'application/pdf' => 'pdf',
    'text/plain' => 'txt',
  ];

  /**
   * Type by content.
   *
   * Not getMimeType(): in Drupal it guesses from the extension.
   */
  public static function mime(UploadedFile $file): string {
    return (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getPathname());
  }

  /**
   * Why a file is not accepted, or NULL if it is valid.
   */
  public static function error(UploadedFile $file): ?string {
    if (!$file->isValid()) {
      return (string) new TranslatableMarkup('The file was not uploaded correctly.');
    }
    if ($file->getSize() > self::MAX_BYTES) {
      return (string) new TranslatableMarkup('Each file allows 5 MB at most.');
    }
    if (!isset(self::TYPES[self::mime($file)])) {
      return (string) new TranslatableMarkup('Only PNG, JPG, GIF or WebP images, PDF and text are allowed.');
    }
    return NULL;
  }

  /**
   * Files sent in the "attachments" field of a form.
   *
   * @return \Symfony\Component\HttpFoundation\File\UploadedFile[]
   *   Archivos subidos.
   */
  public static function fromRequest(Request $request): array {
    $files = $request->files->all()['files']['attachments'] ?? [];
    return array_values(array_filter(is_array($files) ? $files : [$files], static fn ($file): bool => $file instanceof UploadedFile));
  }

  /**
   * Why a set of files is not accepted, or NULL.
   */
  public static function listError(array $files): ?string {
    if (count($files) > self::MAX_FILES) {
      return (string) new TranslatableMarkup('5 files at most each time.');
    }
    foreach ($files as $file) {
      if ($error = self::error($file)) {
        return $error;
      }
    }
    return NULL;
  }

  /**
   * Original name without paths or control characters, for display.
   */
  public static function cleanName(string $name): string {
    $name = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', $name) ?? '';
    return mb_substr(trim($name), -200) ?: 'adjunto';
  }

  /**
   * Whether the type can be shown inside the browser.
   */
  public static function isImage(string $mime): bool {
    return str_starts_with($mime, 'image/') && isset(self::TYPES[$mime]);
  }

}
