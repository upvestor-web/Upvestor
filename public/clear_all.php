<?php
// Очистка всех типов кеша Laravel
exec('php artisan optimize:clear');

// Сообщение пользователю
echo "✅ Все кэши Laravel очищены<br>";

// Путь к этому файлу
$file = __FILE__;

// Попытка удалить файл
if (unlink($file)) {
    echo "🗑️ Файл clear_cache.php успешно удалён";
} else {
    echo "⚠️ Не удалось удалить файл clear_cache.php, удалите его вручную";
}