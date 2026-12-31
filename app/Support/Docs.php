<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;
use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * "Help & docs": the admin's own user documentation. Articles are Markdown files in resources/docs/articles (format:
 * resources/docs/README.md), their pictures in resources/docs/screenshots.
 *
 * Every article, and every "::: if" block inside one, names a gate that is answered with the admin's own permission checks.
 * What a person may not do is never rendered, so it cannot be searched, and a picture is only served (DocsController::shot)
 * to someone whose rendered article contains it.
 *
 * @phpstan-type Article array{slug: string, title: string, group: string, order: int, icon: string, summary: string, access: string, pages: string[], file: string}
 */
class Docs
{
    /** The groups of the index, in order. */
    public const GROUPS = ['Getting started', 'Client Sheet', 'Reservations', 'CRM', 'Rooms', 'Report and Analytics', 'Inventory', 'Engineering', 'Content', 'System', 'Settings'];

    private static ?string $dir = null;

    /** @var array<string, Article>|null */
    private static ?array $articles = null;

    public static function directory(): string
    {
        return self::$dir ?? resource_path('docs');
    }

    /** Tests point this at their own articles; null goes back to the real ones. */
    public static function useDirectory(?string $dir): void
    {
        self::$dir = $dir;
        self::$articles = null;
    }

    public static function shotPath(string $shot): string
    {
        return self::directory() . '/screenshots/' . $shot . '.webp';
    }

    /** Every article (front matter only), in index order. @return array<string, Article> */
    public static function all(): array
    {
        if (self::$articles !== null) {
            return self::$articles;
        }
        $out = [];
        foreach (glob(self::directory() . '/articles/*.md') ?: [] as $file) {
            $head = str_replace("\r\n", "\n", (string) file_get_contents($file, false, null, 0, 4096));
            if (!preg_match('/\A---\n(.*?)\n---\n/s', $head, $m)) {
                continue;
            }
            $meta = [];
            foreach (explode("\n", $m[1]) as $line) {
                [$key, $value] = array_pad(explode(':', $line, 2), 2, '');
                $meta[trim($key)] = trim($value);
            }
            $slug = basename($file, '.md');
            $out[$slug] = [
                'slug' => $slug,
                'title' => $meta['title'] ?? Str::headline($slug),
                'group' => $meta['group'] ?? 'System',
                'order' => (int) ($meta['order'] ?? 999),
                'icon' => $meta['icon'] ?? 'bi-file-text',
                'summary' => $meta['summary'] ?? '',
                'access' => $meta['access'] ?? 'super',   // an article without a gate is for the super admin only
                'pages' => array_values(array_filter(array_map('trim', explode(',', $meta['pages'] ?? '')))),
                'file' => $file,
            ];
        }
        $rank = array_flip(self::GROUPS);
        uasort($out, fn ($a, $b) => [$rank[$a['group']] ?? 99, $a['order'], $a['title']] <=> [$rank[$b['group']] ?? 99, $b['order'], $b['title']]);

        return self::$articles = $out;
    }

    /** @return Article|null */
    public static function find(string $slug): ?array
    {
        return self::all()[$slug] ?? null;
    }

    public static function body(array $article): string
    {
        $text = str_replace("\r\n", "\n", (string) file_get_contents($article['file']));

        return (string) preg_replace('/\A---\n.*?\n---\n/s', '', $text);
    }

    /** "a | b" = either, "a & b" = both. An unknown gate is closed to everybody. */
    public static function allows(User $user, string $gate): bool
    {
        foreach (explode('|', $gate) as $either) {
            $all = array_filter(array_map('trim', explode('&', $either)));
            if ($all && collect($all)->every(fn ($one) => self::holds($user, $one))) {
                return true;
            }
        }

        return false;
    }

    private static function holds(User $user, string $gate): bool
    {
        [$kind, $value] = array_pad(explode(':', $gate, 2), 2, '');

        return match ($kind) {
            'any' => true,
            'super' => $user->isSuperAdmin(),
            'route' => $user->canRoute($value),
            'perm' => $user->hasPermission($value),
            'history' => $user->canViewHistory($value === '*' ? null : $value),
            'settings' => SettingsSections::can($user, $value),
            'card' => SettingsSections::card($user, ...array_pad(explode('.', $value, 2), 2, 'view')),
            default => false,
        };
    }

    /** The permission names behind a gate, as the Staffs form words them. */
    public static function needs(string $gate): string
    {
        $either = array_map(
            fn ($group) => implode(' and ', array_unique(array_map(fn ($one) => self::name(trim($one)), explode('&', $group)))),
            explode('|', $gate)
        );

        return implode(' or ', array_unique($either));
    }

    private static function name(string $gate): string
    {
        [$kind, $value] = array_pad(explode(':', $gate, 2), 2, '');
        $of = function (string $module, string $action): string {
            $label = Permissions::modules()[$module]['label'] ?? $module;

            return Permissions::actionLabel($module, $action) . ' (' . $label . ')';
        };

        switch ($kind) {
            case 'route':
                if (Permissions::isSuperAdminOnly($value) || !($found = Permissions::forRoute($value))) {
                    return 'Super Admin';
                }

                return $of(...$found) . (Permissions::entryTicksFor($value) ? ' and its “New: …” tick (Stock entries)' : '');
            case 'perm':
                return $of(...array_pad(explode('.', $value, 2), 2, 'view'));
            case 'history':
                return $value === '*' ? 'History on any section' : $of($value, 'history');
            case 'settings':
                return 'Settings → ' . (SettingsSections::SECTIONS[$value][0] ?? $value);
            case 'card':
                [$card, $action] = array_pad(explode('.', $value, 2), 2, 'view');

                return isset(SettingsSections::CARDS[$card]) ? $of(SettingsSections::CARDS[$card], $action) : 'Super Admin';
            default:
                return $kind === 'any' ? 'Signing in' : 'Super Admin';
        }
    }

    public static function visible(User $user, array $article): bool
    {
        return self::allows($user, $article['access']);
    }

    /** The articles this person may read. @return array<string, Article> */
    public static function forUser(User $user): array
    {
        return array_filter(self::all(), fn ($a) => self::visible($user, $a));
    }

    /** The article the header's Help button opens on an admin page: the most specific "pages" entry the person may read. */
    public static function forPage(User $user, ?string $route): ?array
    {
        if (!$route) {
            return null;
        }
        $best = null;
        $bestScore = -1;
        foreach (self::all() as $article) {
            foreach ($article['pages'] as $pattern) {
                if (!Str::is($pattern, $route)) {
                    continue;
                }
                $score = str_contains($pattern, '*') ? strlen(str_replace('*', '', $pattern)) : 1000;
                if ($score > $bestScore && self::visible($user, $article)) {
                    [$best, $bestScore] = [$article, $score];
                }
            }
        }

        return $best;
    }

    /**
     * The article as this person reads it.
     *
     * @return array{html: string, toc: array<int, array{id: string, label: string, locked: bool}>, shots: string[]}
     */
    public static function render(User $user, array $article): array
    {
        $locked = [];
        $markdown = self::assemble($user, self::blocks(self::body($article)), $locked);
        $html = (string) (new GithubFlavoredMarkdownConverter(['html_input' => 'escape', 'allow_unsafe_links' => false]))->convert($markdown);

        // Pictures: only those in text this person sees are listed, and only listed ones are served.
        $shots = [];
        $html = preg_replace_callback('~(<p>)?<img src="shot:([a-z0-9-]+)" alt="([^"]*)"\s*/?>(</p>)?~', function ($m) use ($article, &$shots) {
            $shots[] = $m[2];
            $path = self::shotPath($m[2]);
            if (!is_file($path)) {
                return '';
            }
            $url = route('admin.docs.shot', [$article['slug'], $m[2]]) . '?v=' . filemtime($path);
            $figure = '<figure><a href="' . e($url) . '" target="_blank" rel="noopener" title="Open the picture full size">'
                . '<img src="' . e($url) . '" alt="' . $m[3] . '" loading="lazy"></a><figcaption>' . $m[3] . '</figcaption></figure>';
            // An image that shares its paragraph with text keeps the paragraph tag it opened or closed.
            return ($m[1] ?? '') && !($m[4] ?? '') ? '<p>' . $figure : (!($m[1] ?? '') && ($m[4] ?? '') ? $figure . '</p>' : $figure);
        }, $html);

        $html = preg_replace_callback('~<a href="doc:([a-z0-9-]+)(#[a-z0-9-]+)?">(.*?)</a>~s', function ($m) use ($user) {
            $to = self::find($m[1]);

            return $to && self::visible($user, $to)
                ? '<a href="' . e(route('admin.docs.show', $m[1]) . ($m[2] ?? '')) . '">' . $m[3] . '</a>'
                : $m[3];
        }, $html);

        $ids = [];
        $id = function (string $label) use (&$ids): string {
            $base = Str::slug(html_entity_decode($label, ENT_QUOTES)) ?: 'part';
            $ids[$base] = ($ids[$base] ?? 0) + 1;

            return $ids[$base] > 1 ? "$base-{$ids[$base]}" : $base;
        };
        $toc = [];
        $html = preg_replace_callback('~<h2>(.*?)</h2>|<p>@@LOCKED(\d+)@@</p>~s', function ($m) use ($locked, $id, &$toc) {
            if (isset($m[2])) {
                [$label, $needs] = $locked[(int) $m[2]] ?? ['', ''];
                $anchor = $id($label);
                $toc[] = ['id' => $anchor, 'label' => $label, 'locked' => true];

                return '<div class="hd-locked" id="' . $anchor . '"><i class="bi bi-lock" aria-hidden="true"></i><div><b>' . e($label) . '</b>'
                    . '<span>Not on your account. Needs “' . e($needs) . '”. Ask the owner.</span></div></div>';
            }
            $label = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES));
            $anchor = $id($label);
            $toc[] = ['id' => $anchor, 'label' => $label, 'locked' => false];

            return '<h2 id="' . $anchor . '">' . $m[1] . '</h2>';
        }, $html);

        // "Problems and fixes": each question opens on click.
        $html = preg_replace_callback('~(<h2 id="problems-and-fixes">.*?</h2>)(.*?)(?=<h2 |\z)~s', fn ($m) => $m[1]
            . preg_replace('~<h3>(.*?)</h3>(.*?)(?=<h3>|<div class="hd-locked"|\z)~s', '<details><summary>$1</summary>$2</details>', $m[2]), $html);

        $html = str_replace(['<table>', '</table>'], ['<div class="hd-scroll"><table>', '</table></div>'], $html);

        return ['html' => $html, 'toc' => $toc, 'shots' => array_values(array_unique($shots))];
    }

    /**
     * Splits the text into plain parts and "::: if <gate> "label"" blocks (which may be nested).
     *
     * @return array<int, string|array{gate: string, label: string, parts: array}>
     */
    public static function blocks(string $body): array
    {
        $stack = [['gate' => '', 'label' => '', 'parts' => []]];
        $text = [];
        $flush = function () use (&$stack, &$text) {
            if ($text) {
                $stack[count($stack) - 1]['parts'][] = implode("\n", $text);
                $text = [];
            }
        };
        foreach (explode("\n", $body) as $line) {
            if (preg_match('/^:::\s*if\s+(.+?)\s+"(.*)"\s*$/', $line, $m)) {
                $flush();
                $stack[] = ['gate' => $m[1], 'label' => $m[2], 'parts' => []];
            } elseif (preg_match('/^:::\s*$/', $line) && count($stack) > 1) {
                $flush();
                $block = array_pop($stack);
                $stack[count($stack) - 1]['parts'][] = $block;
            } else {
                $text[] = $line;
            }
        }
        $flush();
        while (count($stack) > 1) {   // a block left open still hides what follows it
            $block = array_pop($stack);
            $stack[count($stack) - 1]['parts'][] = $block;
        }

        return $stack[0]['parts'];
    }

    /** @param array<int, array{0: string, 1: string}> $locked filled with [label, permission names] of the hidden blocks */
    private static function assemble(User $user, array $parts, array &$locked): string
    {
        $out = '';
        foreach ($parts as $part) {
            if (is_string($part)) {
                // Only the placeholder below may stand for a locked block.
                $out .= str_replace('@@LOCKED', '@@', $part) . "\n";
            } elseif (self::allows($user, $part['gate'])) {
                $out .= "\n" . self::assemble($user, $part['parts'], $locked) . "\n";
            } else {
                $locked[] = [$part['label'], self::needs($part['gate'])];
                $out .= "\n\n@@LOCKED" . (count($locked) - 1) . "@@\n\n";
            }
        }

        return $out;
    }

    /** Words too common to say anything about an article; ignored unless the query holds nothing else. */
    private const STOP_WORDS = ['a', 'an', 'and', 'are', 'as', 'at', 'be', 'by', 'can', 'cannot', 'do', 'does', 'for', 'from', 'how', 'i', 'if',
        'in', 'is', 'it', 'my', 'no', 'not', 'of', 'on', 'or', 'the', 'there', 'this', 'to', 'was', 'what', 'when', 'where', 'why', 'with', 'you', 'your'];

    /**
     * The words of an article as this person reads it, as plain lines (headings keep their "#"). Taken from the Markdown,
     * not the rendered page: search reads every article on each keystroke.
     */
    public static function text(User $user, array $article): string
    {
        $locked = [];
        $markdown = self::assemble($user, self::blocks(self::body($article)), $locked);

        return trim((string) preg_replace([
            '/!\[[^\]]*\]\([^)]*\)/', '/\[([^\]]*)\]\([^)]*\)/', '/@@LOCKED\d+@@/',
            '/^\s*\|?[\s:|-]+\|[\s:|-]*$/m', '/^\s*(?:[-*]|\d+\.)\s+/m', '/\*\*|`/', '/\|/', '/[^\S\n]+/u', '/\n\s*\n+/',
        ], ['', '$1', '', '', '', '', ' ', ' ', "\n"], $markdown));
    }

    /**
     * Articles the person may read that contain every word, best first; a heading (most are "Why ...?" questions) holding
     * all the words counts most. The snippet is safe HTML with the words marked.
     *
     * @return array<int, array{article: Article, snippet: string}>
     */
    public static function search(User $user, string $query): array
    {
        $words = preg_split('/[^\p{L}\p{N}-]+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_values(array_diff($words, self::STOP_WORDS)) ?: $words;
        // "rooms" finds "room", and "checkout" finds "check-out".
        $words = array_map(fn ($w) => str_replace('-', '', mb_strlen($w) > 3 && str_ends_with($w, 's') && !str_ends_with($w, 'ss') ? mb_substr($w, 0, -1) : $w), $words);
        $words = array_slice(array_values(array_unique(array_filter($words, fn ($w) => $w !== ''))), 0, 8);
        if (!$words) {
            return [];
        }
        $plain = fn (string $s) => str_replace('-', '', mb_strtolower($s));
        $has = fn (string $s) => collect($words)->every(fn ($w) => str_contains($s, $w));
        $found = [];
        foreach (self::forUser($user) as $article) {
            $text = self::text($user, $article);
            [$title, $summary, $body] = [$plain($article['title']), $plain($article['summary']), $plain($text)];
            $score = 0;
            foreach ($words as $w) {
                $here = (str_contains($title, $w) ? 40 : 0) + (str_contains($summary, $w) ? 10 : 0) + min(9, substr_count($body, $w));
                if (!$here) {
                    continue 2;
                }
                $score += $here;
            }
            $from = null;
            preg_match_all('/^#{2,6} .+$/m', $text, $headings, PREG_OFFSET_CAPTURE);
            foreach ($headings[0] as [$heading, $offset]) {
                if ($has($plain($heading))) {
                    $score += 30;
                    $from = substr($text, $offset);
                    break;
                }
            }
            $found[] = ['article' => $article, 'snippet' => self::snippet($from ?? $text, $words) ?: e($article['summary']), 'score' => $score];
        }
        usort($found, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_map(fn ($f) => ['article' => $f['article'], 'snippet' => $f['snippet']], $found);
    }

    private static function snippet(string $text, array $words): string
    {
        $text = trim((string) preg_replace(['/^#+ /m', '/\s+/u'], ['', ' '], $text));
        // A hyphen may stand between any two letters ("checkout" marks "check-out").
        $pattern = implode('|', array_map(fn ($w) => implode('-?', array_map(fn ($c) => preg_quote($c, '/'), mb_str_split($w))), $words));
        if (!preg_match("/$pattern/iu", $text, $m, PREG_OFFSET_CAPTURE)) {
            return '';
        }
        $from = max(0, mb_strlen(substr($text, 0, $m[0][1])) - 70);
        $pieces = preg_split("/($pattern)/iu", mb_substr($text, $from, 200), -1, PREG_SPLIT_DELIM_CAPTURE);
        $html = '';
        foreach ($pieces as $i => $piece) {
            $html .= $i % 2 ? '<mark>' . e($piece) . '</mark>' : e($piece);
        }

        return ($from > 0 ? '… ' : '') . $html . ($from + 200 < mb_strlen($text) ? ' …' : '');
    }
}
