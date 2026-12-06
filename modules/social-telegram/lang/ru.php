<?php
/**
 * Telegram channel strings, Russian.
 * Строки канала Telegram, русский.
 *
 * Merged into the core dictionary when the module loads, so the channel never
 * keeps its texts in the core language files.
 * Подмешиваются в общий словарь при загрузке модуля, поэтому тексты канала не
 * лежат в словарях ядра.
 */
declare(strict_types=1);

return [
    // Подпись к сообщению с кнопками: альбом кнопок не принимает, поэтому они
    // уходят следом отдельным коротким сообщением.
    // The caption of the message that carries the buttons: an album takes none,
    // so they go right after it as a short separate message.
    'telegram.links' => 'Ссылки',
];
