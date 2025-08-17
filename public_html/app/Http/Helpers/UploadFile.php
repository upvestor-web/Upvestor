<?php

namespace App\Http\Helpers;

class UploadFile
{
    // Максимальный размер по длинной стороне (px) для изображений
    private const MAX_SIZE = 1200;

    // Качество сжатия (JPEG/WebP 0..100; PNG 0..9 конвертируется автоматически)
    private const JPEG_QUALITY = 85;
    private const WEBP_QUALITY = 85;
    private const PNG_COMPRESSION = 6; // 0..9 (9 — сильнее сжатие)

    /**
     * Сохранение нового файла
     */
    public static function store($directory, $file)
    {
        // убедимся, что каталог существует
        @mkdir($directory, 0775, true);

        $extension = strtolower($file->getClientOriginalExtension() ?? '');
        $fileName  = uniqid('', true) . '.' . $extension;

        if (self::isImageExtension($extension)) {
            // это изображение — уменьшаем/сжимаем и сохраняем
            $tmpPath = $file->getRealPath();
            if (!self::resizeAndSave($tmpPath, $directory . DIRECTORY_SEPARATOR . $fileName, $extension)) {
                // если вдруг не получилось обработать — просто сохраним как есть
                $file->move($directory, $fileName);
            }
        } else {
            // не изображение — сохраняем как есть
            $file->move($directory, $fileName);
        }

        return $fileName;
    }

    /**
     * Обновление существующего файла (удаляем старый, сохраняем новый)
     */
    public static function update($directory, $newFile, $oldFile)
    {
        // удалить старый файл, если есть
        if (!empty($oldFile)) {
            @unlink($directory . DIRECTORY_SEPARATOR . $oldFile);
        }

        // убедимся, что каталог существует
        @mkdir($directory, 0775, true);

        $extension = strtolower($newFile->getClientOriginalExtension() ?? '');
        $fileName  = uniqid('', true) . '.' . $extension;

        if (self::isImageExtension($extension)) {
            $tmpPath = $newFile->getRealPath();
            if (!self::resizeAndSave($tmpPath, $directory . DIRECTORY_SEPARATOR . $fileName, $extension)) {
                $newFile->move($directory, $fileName);
            }
        } else {
            $newFile->move($directory, $fileName);
        }

        return $fileName;
    }

    /* ========================= ВСПОМОГАТЕЛЬНЫЕ МЕТОДЫ ========================= */

    private static function isImageExtension(string $ext): bool
    {
        return in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
    }

    /**
     * Уменьшение изображения и сохранение с нужным качеством
     * Возвращает true при успехе
     */
    private static function resizeAndSave(string $srcPath, string $dstPath, string $ext): bool
    {
        if (!function_exists('getimagesize')) {
            return false;
        }

        [$width, $height, $type] = @getimagesize($srcPath) ?: [0, 0, null];
        if ($width <= 0 || $height <= 0) {
            return false;
        }

        // Поворачиваем по EXIF-ориентации (если JPEG и доступна exif)
        $imageResource = self::createImageFromPath($srcPath, $ext);
        if (!$imageResource) {
            return false;
        }
        if (in_array($ext, ['jpg', 'jpeg'], true) && function_exists('exif_read_data')) {
            $imageResource = self::fixOrientation($srcPath, $imageResource);
        }

        // Если картинка уже меньше лимита, просто пересохраним с качеством
        $max = self::MAX_SIZE;
        $scale = 1.0;
        $longSide = max($width, $height);
        if ($longSide > $max) {
            $scale = $max / $longSide;
        }

        $newW = (int) round($width * $scale);
        $newH = (int) round($height * $scale);

        // Создаём целевой холст
        $dst = imagecreatetruecolor($newW, $newH);

        // Прозрачность для PNG/WebP/GIF
        if (in_array($ext, ['png', 'gif', 'webp'], true)) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);
        }

        // Масштабирование
        if (!imagecopyresampled($dst, $imageResource, 0, 0, 0, 0, $newW, $newH, $width, $height)) {
            imagedestroy($imageResource);
            imagedestroy($dst);
            return false;
        }

        // Сохраняем в нужном формате с качеством
        $saved = self::saveImage($dst, $dstPath, $ext);

        // Освобождаем память
        imagedestroy($imageResource);
        imagedestroy($dst);

        return $saved;
    }

    private static function createImageFromPath(string $path, string $ext)
    {
        switch ($ext) {
            case 'jpg':
            case 'jpeg':
                return @imagecreatefromjpeg($path);
            case 'png':
                return @imagecreatefrompng($path);
            case 'gif':
                return @imagecreatefromgif($path);
            case 'webp':
                return function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false;
            default:
                return false;
        }
    }

    private static function saveImage($img, string $path, string $ext): bool
    {
        switch ($ext) {
            case 'jpg':
            case 'jpeg':
                return @imagejpeg($img, $path, self::JPEG_QUALITY);
            case 'png':
                // у PNG «качество» — это уровень сжатия 0..9 (обратная шкала)
                return @imagepng($img, $path, self::PNG_COMPRESSION);
            case 'gif':
                return @imagegif($img, $path);
            case 'webp':
                if (function_exists('imagewebp')) {
                    return @imagewebp($img, $path, self::WEBP_QUALITY);
                }
                // если нет поддержки WebP — сохраним в JPEG как запасной вариант
                $fallback = preg_replace('/\.\w+$/', '.jpg', $path);
                return @imagejpeg($img, $fallback, self::JPEG_QUALITY);
            default:
                return false;
        }
    }

    /**
     * Поворот JPEG на основе EXIF ориентации (если есть)
     */
    private static function fixOrientation(string $path, $image)
    {
        try {
            $exif = @exif_read_data($path);
            if (!empty($exif['Orientation'])) {
                switch ($exif['Orientation']) {
                    case 3:
                        $image = imagerotate($image, 180, 0);
                        break;
                    case 6:
                        $image = imagerotate($image, -90, 0);
                        break;
                    case 8:
                        $image = imagerotate($image, 90, 0);
                        break;
                }
            }
        } catch (\Throwable $e) {
            // тихо игнорируем, если нет exif или не удалось прочитать
        }
        return $image;
    }
}
