<?php
namespace App\Support;

use Illuminate\Support\Facades\Request;

class LocalDevelopment
{
    /**
     * Whether this request comes from a developer on their own computer, where the admin sign-in asks for no captcha and no
     * two-factor code. That needs all of APP_ENV=local, a visitor on this same machine and a localhost address, so a live
     * server wrongly marked "local" still asks its visitors.
     */
    public static function ownComputer(): bool
    {
        return app()->environment('local')
            && in_array(Request::ip(), ['127.0.0.1', '::1'], true)
            && in_array(Request::getHost(), ['localhost', '127.0.0.1', '[::1]'], true);
    }
}
