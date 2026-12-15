<?php

namespace App\Support;

/** Very small user-agent reader: enough to tell an admin "Chrome 120 on Windows 10/11, desktop". */
class UserAgent
{
    /** @return array{browser:string, os:string, kind:string} */
    public static function parse(?string $ua): array
    {
        $ua = (string) $ua;

        $browser = 'Unknown browser';
        foreach ([
            '/Edg(?:e|A|iOS)?\/([\d.]+)/'  => 'Edge',
            '/OPR\/([\d.]+)/'              => 'Opera',
            '/Firefox\/([\d.]+)/'          => 'Firefox',
            '/(?:Chrome|CriOS)\/([\d.]+)/' => 'Chrome',
            '/Version\/([\d.]+).*Safari/'  => 'Safari',
        ] as $pattern => $name) {
            if (preg_match($pattern, $ua, $m)) {
                $browser = $name . ' ' . explode('.', $m[1])[0];
                break;
            }
        }

        $os = 'Unknown system';
        foreach ([
            '/Windows NT 10\.0/'         => 'Windows 10/11',
            '/Windows NT 6\.3/'          => 'Windows 8.1',
            '/Windows NT 6\.1/'          => 'Windows 7',
            '/Windows/'                  => 'Windows',
            '/Android ([\d.]+)/'         => 'Android',
            '/(?:iPhone|iPad|iPod)/'     => 'iOS',
            '/Mac OS X/'                 => 'macOS',
            '/CrOS/'                     => 'ChromeOS',
            '/Linux/'                    => 'Linux',
        ] as $pattern => $name) {
            if (preg_match($pattern, $ua)) {
                $os = $name;
                break;
            }
        }

        $kind = preg_match('/iPad|Tablet/i', $ua) ? 'Tablet' : (preg_match('/Mobi|iPhone|Android/i', $ua) ? 'Phone' : 'Computer');

        return ['browser' => $browser, 'os' => $os, 'kind' => $kind];
    }
}
