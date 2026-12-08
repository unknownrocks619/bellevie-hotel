<?php

return [

    'default' => env('MAIL_MAILER', 'log'),

    /*
     * Local development: every email goes to the "catch" mailer (MailHog), including emails sent
     * through a mail account. Only a mail account's Test button (Settings → Email / SMTP) uses the
     * real server. Caught emails never get a Sent-folder copy. On by default when APP_ENV=local.
     */
    'catch_all' => (bool) env('MAIL_CATCH_ALL', env('APP_ENV') === 'local'),

    'mailers' => [

        'catch' => [
            'transport' => 'smtp',
            'host' => env('MAIL_CATCH_HOST', '127.0.0.1'),
            'port' => env('MAIL_CATCH_PORT', 1025),
            'encryption' => null,
            'username' => null,
            'password' => null,
            'timeout' => 10,
        ],

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url(env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            'client' => [
                'timeout' => 5,
            ],
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
        ],

    ],

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'info@belleviehotel.com'),
        'name' => env('MAIL_FROM_NAME', 'Bellevie Hotel'),
    ],

];
