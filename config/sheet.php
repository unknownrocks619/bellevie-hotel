<?php

return [
    /*
     * Google Sheet sync (Client Sheet → Excel Data). The service account's JSON key stays OUTSIDE the repository:
     * only its path goes in .env. Share the Google Sheet with the service account's e-mail address as Viewer.
     */
    'google_credentials' => env('GOOGLE_SHEETS_CREDENTIALS'),

    /*
     * Talking to the client's Google Sheet at all (pull, push, test connection). Off on a local computer by default, so a developer's
     * copy of the database never reads from or writes to the client's real sheet. SHEET_SYNC_ENABLED=true turns it on locally.
     */
    'enabled' => filter_var(env('SHEET_SYNC_ENABLED', env('APP_ENV', 'production') !== 'local'), FILTER_VALIDATE_BOOLEAN),
];
