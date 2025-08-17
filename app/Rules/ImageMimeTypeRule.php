<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

class ImageMimeTypeRule implements Rule
{
    /**
     * Разрешённые расширения.
     *
     * @var string[]
     */
    private array $allowedExtensions = [
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'tif', 'tiff',
    ];

    /**
     * Разрешённые MIME-типы (для доп.проверки).
     *
     * @var string[]
     */
    private array $allowedMimes = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'image/bmp',
        'image/tiff',
        'image/svg+xml',
    ];

    /**
     * Create a new rule instance.
     */
    public function __construct()
    {
        //
    }

    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed   $value   \Illuminate\Http\UploadedFile
     * @return bool
     */
    public function passes($attribute, $value): bool
    {
        if (!$value) {
            return false;
        }

        // 1) Проверим расширение
        $ext = strtolower($value->getClientOriginalExtension() ?? '');
        if (!in_array($ext, $this->allowedExtensions, true)) {
            return false;
        }

        // 2) Проверим реальный MIME
        // Для SVG getimagesize может вернуть false, поэтому используем finfo как fallback.
        $mime = null;

        // Попытка через getimagesize
        if (function_exists('getimagesize')) {
            $info = @getimagesize($value->getPathname());
            if (is_array($info) && !empty($info['mime'])) {
                $mime = $info['mime'];
            }
        }

        // Fallback через fileinfo
        if (!$mime && function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = @finfo_file($finfo, $value->getPathname()) ?: null;
                @finfo_close($finfo);
            }
        }

        // Если определить MIME не удалось (редкий случай), доверимся расширению
        if (!$mime) {
            return true;
        }

        return in_array($mime, $this->allowedMimes, true);
    }

    /**
     * Get the validation error message.
     */
    public function message(): string
    {
        return 'Only image files are allowed (jpg, jpeg, png, gif, webp, bmp, svg, tiff).';
    }
}