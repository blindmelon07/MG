<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Main (cloud) server side
    |--------------------------------------------------------------------------
    |
    | Set SYNC_SERVER_TOKEN on the main server to let kiosk PCs copy its data.
    | Leave it empty and the sync API answers "not found". Use a long random
    | value (php artisan kiosk:sync --make-token prints one) and give the same
    | value to each kiosk as SYNC_TOKEN.
    |
    */

    'server_token' => env('SYNC_SERVER_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Kiosk PC side
    |--------------------------------------------------------------------------
    |
    | On a kiosk PC, point SYNC_CLOUD_URL at the main server (e.g.
    | https://kiosk.example.edu.ph) and set SYNC_TOKEN. The kiosk then keeps
    | its own database as a full working copy: it pulls the main server's data
    | every few minutes and pushes what happened on the kiosk (student
    | password changes, subject choices, chatbot questions) back up. While
    | the internet or power is out it keeps working from its copy, and
    | catches up on its own once it's back.
    |
    */

    'cloud_url' => rtrim((string) env('SYNC_CLOUD_URL', ''), '/'),

    'token' => env('SYNC_TOKEN'),

    // Shown in the main server's logs, to tell kiosks apart.
    'kiosk_name' => env('SYNC_KIOSK_NAME', gethostname() ?: 'kiosk'),

    // Rows per download request.
    'page_size' => (int) env('SYNC_PAGE_SIZE', 1000),

    /*
    |--------------------------------------------------------------------------
    | Local database backups
    |--------------------------------------------------------------------------
    |
    | A dated, compressed copy of the whole database, written every night, so
    | data can be recovered after a crash or a bad change. On by default on
    | kiosk PCs. Needs MySQL's "mysqldump" (XAMPP: C:\xampp\mysql\bin).
    |
    */

    'backup' => [
        'enabled' => (bool) env('DB_BACKUP_ENABLED', filled(env('SYNC_CLOUD_URL'))),
        'path' => env('DB_BACKUP_PATH', storage_path('app/backups')),
        'keep' => (int) env('DB_BACKUP_KEEP', 14),
        'mysqldump' => env('DB_BACKUP_MYSQLDUMP', 'mysqldump'),
        'mysql' => env('DB_BACKUP_MYSQL', 'mysql'),
    ],

];
