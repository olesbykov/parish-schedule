<?php
/**
 * Pages module strings, English.
 * Строки модуля страниц, английский.
 */
declare(strict_types=1);

return [
    'pages.title' => 'Site pages',
    'pages.new' => 'New page',
    'pages.editor' => 'Editing a page',
    'pages.edit' => 'Edit',
    'pages.back' => 'Back to the list',
    'pages.save' => 'Save',
    'pages.delete' => 'Delete page',
    'pages.confirm' => 'Delete this page? This cannot be undone.',
    'pages.empty' => 'No pages yet. Create the first one — "About us", for example.',

    'pages.col.slug' => 'Address',
    'pages.col.title' => 'Title',
    'pages.col.published' => 'Published',
    'pages.col.menu' => 'In menu',
    'pages.col.updated' => 'Updated',

    'pages.f.title' => 'Title',
    'pages.f.slug' => 'Page address',
    'pages.f.slug_hint' => 'Latin letters, digits and a dash. The page opens at ?p=address',
    'pages.f.description' => 'Short description',
    'pages.f.description_hint' => 'For search engines and a link card in a social network. Optional.',
    'pages.f.position' => 'Position',
    'pages.f.position_hint' => 'A smaller number goes higher in the menu.',
    'pages.f.body' => 'Page text',
    'pages.f.body_hint' => 'An empty line separates paragraphs. ## Heading, - list, > quote, **bold**, [text](https://address).',
    'pages.f.published' => 'Published',
    'pages.f.in_menu' => 'Show in the site menu',

    'pages.ok.saved' => 'The page is saved.',
    'pages.ok.deleted' => 'The page is deleted.',

    'pages.err.slug' => 'Enter a page address: latin letters, digits and a dash.',
    'pages.err.title' => 'Enter a page title.',
    'pages.err.taken' => 'Another page already uses this address.',
    'pages.err.id' => 'Page not found.',
    'pages.err.db' => 'The page could not be saved: check the database connection.',
    'pages.err.no_db' => 'The database is not configured.',
    'pages.err.no_db_hint' => 'Pages live in the database. Put DB_DSN, DB_USER and DB_PASSWORD into config.php and the tab starts working.',
];
