<?php

return [
    /*
     * Google Sheet sync (Client Sheet → Excel Data). The service account's JSON key stays OUTSIDE the repository:
     * only its path goes in .env. Share the Google Sheet with the service account's e-mail address as Viewer.
     */
    'google_credentials' => env('GOOGLE_SHEETS_CREDENTIALS'),
];
