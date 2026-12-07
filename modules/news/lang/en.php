<?php
/**
 * News module strings, English.
 * Строки модуля новостей, английский.
 */
declare(strict_types=1);

return [
    'news.title' => 'News',
    'news.menu' => 'News',
    'news.intro' => 'What is happening in the parish.',
    'news.teaser' => 'Parish news',
    'news.more' => 'All news',
    'news.read' => 'Read',
    'news.empty' => 'No news yet.',
    'news.back' => 'Back to all news',
    'news.prev' => 'Newer',
    'news.next' => 'Older',
    'news.page' => 'Page {n} of {total}',

    // Panel.
    'news.edit' => 'Edit',
    'news.new' => 'New item',
    'news.editor' => 'News item',
    'news.save' => 'Save',
    'news.delete' => 'Delete',
    'news.confirm' => 'Delete this item? This cannot be undone.',
    'news.col.slug' => 'Address',
    'news.col.title' => 'Title',
    'news.col.date' => 'Date',
    'news.col.published' => 'Published',
    'news.col.updated' => 'Updated',

    'news.f.title' => 'Title',
    'news.f.slug' => 'Address',
    'news.f.slug_hint' => 'Latin letters, digits, dash. Empty means the address is not saved.',
    'news.f.date' => 'Publication date',
    'news.f.date_hint' => 'An empty field means today.',
    'news.f.excerpt' => 'Short text',
    'news.f.excerpt_hint' => 'One or two sentences for the list and the link card. Empty means the start of the text is used.',
    'news.f.image' => 'Picture',
    'news.f.image_hint' => 'A path inside the site, for example data/img-posts/photo.jpg. Empty means no picture.',
    'news.f.body' => 'Text',
    'news.f.body_hint' => 'Paragraphs are separated by a blank line; **bold**, *italic*, links and lists.',
    'news.f.published' => 'Published',

    'news.ok.saved' => 'News item saved.',
    'news.ok.deleted' => 'News item deleted.',

    'news.err.slug' => 'Could not build the address: Latin letters, digits or a dash are needed.',
    'news.err.title' => 'The title cannot be empty.',
    'news.err.taken' => 'Another news item already uses this address.',
    'news.err.db' => 'The database is unavailable.',
    'news.err.id' => 'News item not found.',
    'news.err.no_db' => 'No database is configured: there is nowhere to keep news.',
];
