<?php

namespace App\Http\Helpers;

class UploadFile
{
    // Итоговый размер "featured image"
    private const TARGET_W = 600;
    private const TARGET_H = 400;

    // Качество сохранения
    private const WEBP_QUALITY = 85;   // 0..100
    private const JPEG_QUALITY = 85;   // 0..100

    /**
     * Сохранение нового файла (универсально)
     */
    public static function store($directory, $file)
    {
        @mkdir($directory, 0775, true);

        $ext       = strtolower($file->getClientOriginalExtension() ?? '');
        $tmpPath   = $file->getRealPath();
        $mimeType  = @mime_content_type($tmpPath) ?: '';

        if (self::isImageMime($mimeType)) {
            // Всегда делаем итоговый 600x400 webp (или jpg)
            $finalName = uniqid('', true) . (self::canSaveWebp() ? '.webp' : '.jpg');
            $finalPath = $directory . DIRECTORY_SEPARATOR . $finalName;

            if (!self::processToFixedSize($tmpPath, $finalPath, self::TARGET_W, self::TARGET_H)) {
                // Фолбэк — просто сохранить оригинал
                $finalName = uniqid('', true) . '.' . ($ext ?: 'bin');
                $file->move($directory, $finalName);
            }

            return $finalName;
        }

        // Не изображение — сохраняем как есть
        $finalName = uniqid('', true) . '.' . ($ext ?: 'bin');
        $file->move($directory, $finalName);
        return $finalName;
    }

    /**
     * Обновление существующего файла
     */
    public static function update($directory, $newFile, $oldFile)
    {
        if (!empty($oldFile)) {
            @unlink($directory . DIRECTORY_SEPARATOR . $oldFile);
        }
        return self::store($directory, $newFile);
    }

    /* ==================== ВСПОМОГАТЕЛЬНОЕ ==================== */

    private static function isImageMime(string $mime): bool
    {
        // Разрешённые MIME изображений
        return in_array($mime, [
            'image/jpeg',
            'image/png',
            'image/gif',
            'image/webp'
        ], true);
    }

    private static function canSaveWebp(): bool
    {
        return function_exists('imagewebp');
    }

    /**
     * Приводим любое изображение к фиксированному размеру WxH (cover + центрирование)
     */
    private static function processToFixedSize(string $srcPath, string $dstPath, int $targetW, int $targetH): bool
    {
        if (!function_exists('getimagesize')) return false;

        [$w, $h, $type] = @getimagesize($srcPath) ?: [0, 0, null];
        if ($w <= 0 || $h <= 0) return false;

        $src = self::imageCreateFromAny($srcPath, $type);
        if (!$src) return false;

        // Фикс ориентации для JPEG по EXIF
        $src = self::maybeFixExifOrientation($srcPath, $src, $type);

        // Расчёт кропа «cover»: заполняем целиком 600x400, лишнее обрезаем
        $srcAspect = $w / $h;
        $dstAspect = $targetW / $targetH;

        if ($srcAspect > $dstAspect) {
            // Источник шире — режем по ширине
            $newH = $h;
            $newW = (int) round($h * $dstAspect);
            $srcX = (int) floor(($w - $newW) / 2);
            $srcY = 0;
        } else {
            // Источник выше — режем по высоте
            $newW = $w;
            $newH = (int) round($w / $dstAspect);
            $srcX = 0;
            $srcY = (int) floor(($h - $newH) / 2);
        }

        // Канва итогового размера
        $dst = imagecreatetruecolor($targetW, $targetH);

        // Прозрачность поддержим для png/webp/gif (на выходе всё равно webp/jpg)
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $targetW, $targetH, $transparent);

        // Ресэмплинг в целевой размер
        $ok = imagecopyresampled(
            $dst, $src,
            0, 0,           // dst x,y
            $srcX, $srcY,   // src x,y (с кропом)
            $targetW, $targetH,
            $newW, $newH
        );

        if (!$ok) {
            imagedestroy($src);
            imagedestroy($dst);
            return false;
        }

        // Сохранение: webp если доступно, иначе jpeg
        $saved = false;
        if (self::canSaveWebp() && str_ends_with($dstPath, '.webp')) {
            $saved = @imagewebp($dst, $dstPath, self::WEBP_QUALITY);
        } else {
            // запасной вариант — jpg
            $dstPath = preg_replace('/\.\w+$/', '.jpg', $dstPath);
            $saved = @imagejpeg($dst, $dstPath, self::JPEG_QUALITY);
        }

        imagedestroy($src);
        imagedestroy($dst);
        return (bool) $saved;
    }

    /**
     * Открытие изображения из файла по типу
     */
    private static function imageCreateFromAny(string $path, int $type)
    {
        switch ($type) {
            case IMAGETYPE_JPEG: return @imagecreatefromjpeg($path);
            case IMAGETYPE_PNG:  return @imagecreatefrompng($path);
            case IMAGETYPE_GIF:  return @imagecreatefromgif($path);
            case IMAGETYPE_WEBP:
                return function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false;
            default:
                // Универсальный fallback
                $blob = @file_get_contents($path);
                return $blob ? @imagecreatefromstring($blob) : false;
        }
    }

    /**
     * Поворот JPEG по EXIF-ориентации (если есть)
     */
    private static function maybeFixExifOrientation(string $path, $img, int $type)
    {
        if ($type !== IMAGETYPE_JPEG || !function_exists('exif_read_data')) {
            return $img;
        }
        try {
            $exif = @exif_read_data($path);
            if (!empty($exif['Orientation'])) {
                switch ((int)$exif['Orientation']) {
                    case 3: $img = imagerotate($img, 180, 0); break;
                    case 6: $img = imagerotate($img, -90, 0); break;
                    case 8: $img = imagerotate($img, 90, 0); break;
                }
            }
        } catch (\Throwable $e) {
            // тихо игнорируем
        }
        return $img;
    }
}