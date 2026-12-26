<?php

return [
    'path' => env('BACKUP_PATH', storage_path('app/private/backups')),
    'key' => env('BACKUP_KEY'),
    'bin' => env('BACKUP_PG_BIN', 'C:/Program Files/PostgreSQL/18/bin'),
];
