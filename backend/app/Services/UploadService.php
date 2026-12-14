<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\HttpException;

/** Photo uploads: MIME whitelist (sniffed with finfo), size cap, random filename, stored outside the web root. */
final class UploadService
{
    public static function dir(): string { return BASE_PATH . '/storage/uploads'; }

    public static function storeImage(?array $file): ?string
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
        $cfg = require BASE_PATH . '/config/app.php';
        if ($file['error'] !== UPLOAD_ERR_OK) throw new HttpException('Upload failed.', 422, ['photo' => ['Upload failed.']]);
        if ($file['size'] > $cfg['upload_max_bytes']) throw new HttpException('Photo is too large (max 3 MB).', 422, ['photo' => ['Max 3 MB.']]);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset($cfg['upload_mime'][$mime]) || @getimagesize($file['tmp_name']) === false) {
            throw new HttpException('Only JPG, PNG or WEBP photos are allowed.', 422, ['photo' => ['Only JPG, PNG or WEBP.']]);
        }
        if (!is_dir(self::dir())) @mkdir(self::dir(), 0775, true);
        $name = bin2hex(random_bytes(16)) . '.' . $cfg['upload_mime'][$mime];
        if (!move_uploaded_file($file['tmp_name'], self::dir() . '/' . $name)) throw new HttpException('Could not save photo.', 500);
        return $name;
    }
}
