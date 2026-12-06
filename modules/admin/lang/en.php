<?php
/**
 * Admin panel strings, English.
 * Строки панели управления, английский.
 */
declare(strict_types=1);

return [
    'admin.title' => 'Site control',
    'admin.logout' => 'Sign out',
    'admin.back' => 'Back to the site',
    'admin.cancel' => 'Cancel',

    'admin.login.title' => 'Sign in',
    'admin.login.lead' => 'The panel is open to the site owner only. Modules are configured here: posting, channels, donations.',
    'admin.login.user' => 'Login',
    'admin.login.password' => 'Password',
    'admin.login.submit' => 'Sign in',
    'admin.login.locked' => 'Too many failed attempts. Wait {min} min.',
    'admin.login.unconfigured' => 'The panel is not configured',
    'admin.login.unconfigured_hint' => 'Create a settings file with a login and a password:',

    'admin.tab.overview' => 'Overview',
    'admin.tab.preview' => 'Message',
    'admin.tab.site' => 'Open site',

    'admin.over.title' => 'State',
    'admin.over.feed' => 'Feed updated',
    'admin.over.checked' => 'Checked',
    'admin.over.journal' => 'Publications in the journal',
    'admin.over.channels' => 'Channels',
    'admin.over.cache' => 'Cache on disk',
    'admin.over.engine' => 'Engine version',
    'admin.over.actions' => 'Actions',
    'admin.over.modules' => 'Modules',
    'admin.over.nofeed' => 'not fetched yet',

    'admin.act.check' => 'Check the channel connections',
    'admin.act.run' => 'Publish now',
    'admin.act.run_hint' => 'Runs exactly what cron runs: reminders and the digest. Anything already sent is not repeated.',
    'admin.act.run_confirm' => 'Publish right now? Messages will go to the connected channels.',
    'admin.act.cache_clear' => 'Clear the cache',
    'admin.act.cache_warm' => 'Clear and rebuild',
    'admin.act.cache_hint' => 'The cache holds rendered pages and the downloaded calendar. It rarely needs clearing: an edit to settings, templates or the feed refreshes it on its own. The journal of what has already been sent is not touched, so nothing is published twice.',
    'admin.act.cache_confirm' => 'Clear the cache? The next pages will be built from scratch.',

    'admin.cache.cleared' => 'Cache cleared',
    'admin.cache.pages' => 'pages: {n}',
    'admin.cache.fragments' => 'fragments: {n}',
    'admin.cache.feed' => 'the calendar will be fetched again',
    'admin.cache.warmed' => 'pages rebuilt: {n}',
    'admin.cache.warm_failed' => 'the pages could not be rebuilt; they will be built on the first visit',
    'admin.cache.warm_nocurl' => 'pages will be built on the first visit: the curl extension is unavailable',
    'admin.cache.warm_nourl' => 'pages will be built on the first visit: SITE_URL is not set',

    'admin.col.module' => 'Module',
    'admin.col.version' => 'Version',
    'admin.col.settings' => 'Settings',

    'admin.set.configured' => 'configured',
    'admin.set.defaults' => 'defaults',
    'admin.set.open' => 'Configure',
    'admin.set.save' => 'Save',
    'admin.set.willcreate' => 'the file will be created',
    'admin.saved' => 'Settings of "{module}" are saved.',

    'admin.err.auth' => 'The session has expired, sign in again.',
    'admin.err.csrf' => 'The form is out of date. Reload the page and try again.',

    'admin.check.none' => 'No module can check a connection.',
    'admin.check.ok' => 'The connection works',
    'admin.check.fail' => 'The connection is not confirmed',
    'admin.task.none' => 'There is no task to run: install the posting module.',

    'admin.prev.title' => 'Message preview',
    'admin.prev.kind' => 'What to show',
    'admin.prev.reminder' => 'Reminder about an event',
    'admin.prev.digest' => 'Digest for several days',
    'admin.prev.event' => 'Event',
    'admin.row.add' => 'Add row',
    'admin.row.del' => 'Remove row',
    'admin.prev.hours' => 'Hours before',
    'admin.prev.days' => 'Days ahead',
    'admin.prev.build' => 'Show',
    'admin.prev.plain' => 'Plain text (VK, chat)',
    'admin.prev.html' => 'With markup (Telegram)',
    'admin.prev.buttons' => 'Buttons',
    'admin.prev.link' => 'Link',
    'admin.prev.send' => 'Send',
    'admin.prev.send_confirm' => 'Send the message to the selected channels?',
    'admin.prev.noevent' => 'No events available for a preview.',
    'admin.prev.buttons_edit' => 'Buttons of this post',
    'admin.prev.url' => 'Main link',
    'admin.prev.url_label' => 'Button caption',

    'admin.send.channel' => 'Where to send',
    'admin.send.all' => 'To every configured one',
    'admin.send.target' => 'Exactly where',
    'admin.send.to_channel' => 'To the channel (wall)',
    'admin.send.to_chat' => 'To the chat',
    'admin.send.to_both' => 'To the channel and the chat',
    'admin.send.ok' => 'Message sent',
    'admin.send.partial' => 'Not sent everywhere',
    'admin.send.nochannels' => 'No channels are configured: enable Telegram, VK or RSS.',
    'admin.send.notarget' => 'No channel accepts the selected target.',

    'admin.posting.report' => 'Report',
];
