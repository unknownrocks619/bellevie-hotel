<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Discourages copying data out of the admin panel. Applies to staff only; super admins are never affected.
 *
 * Copy block (setting `admin_block_copy`, default on): text selection, copy / cut, right-click, dragging
 *   and printing of admin pages are turned off, unless the user has `guests.copy_text`. Typing, selecting and
 *   pasting inside form fields still work. Not bulletproof (developer tools), it stops casual copy-paste.
 */
class Protect
{
    public const COPY_PERMISSION = ['guests', 'copy_text'];

    public static function blocksCopy(?User $user = null): bool
    {
        $user ??= auth()->user();
        if (!$user || $user->isSuperAdmin() || Setting::get('admin_block_copy', '1') !== '1') {
            return false;
        }

        return !$user->hasPermission(...self::COPY_PERMISSION);
    }

    /**
     * Screenshot blur (setting `admin_blur_screenshots`, default on): the page blurs the moment a screenshot
     * shortcut starts (Cmd+Shift on a Mac, the Windows key, PrintScreen afterwards) and stays blurred until the
     * user clicks it. The keys reach the page before the capture, so the screenshot shows the blur. A plain
     * PrintScreen, screen recorders and phone cameras can't be detected. Lifted by the same permission.
     */
    public static function blursScreenshots(?User $user = null): bool
    {
        $user ??= auth()->user();
        if (!$user || $user->isSuperAdmin() || Setting::get('admin_blur_screenshots', '1') !== '1') {
            return false;
        }

        return !$user->hasPermission(...self::COPY_PERMISSION);
    }
}
