<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * One standard for people's names, wherever they come from (Excel / Google Sheet, staff typing, the website form):
 *   "Mr. NWANZIA MOSES WAMBUA"  →  initials "Mr", name "Nwanzia Moses Wambua".
 * - Initials (titles such as Mr, Mrs, Mme, Dr, also several like "Mr Mrs") are taken off the front of the name and kept apart.
 * - Words written all in capitals or all in lower case become "Title Case"; a word that already has mixed case (McDonald) is left alone.
 * - Comparing two names (sheet row vs stay) is done on the slug of the name without its initials: "mr-nwanzia-moses-wambua" never
 *   appears, only "nwanzia-moses-wambua".
 */
class PersonName
{
    /** Titles recognised in front of a name (lower case, without dots). Values are the standard written form. */
    public const TITLES = [
        'mr' => 'Mr', 'mister' => 'Mr', 'mrs' => 'Mrs', 'ms' => 'Ms', 'miss' => 'Miss', 'mx' => 'Mx', 'mme' => 'Mme', 'mlle' => 'Mlle',
        'mdm' => 'Mdm', 'madam' => 'Mme', 'madame' => 'Mme', 'monsieur' => 'M', 'm' => 'M', 'dr' => 'Dr', 'prof' => 'Prof', 'sir' => 'Sir',
        'rev' => 'Rev', 'pr' => 'Pr', 'hon' => 'Hon', 'eng' => 'Eng',
    ];

    private const CONNECTORS = ['&', 'and', 'et', '/', '+'];

    /** @return array{initials: string, name: string} */
    public static function parse(?string $raw): array
    {
        $text = preg_replace('/\s+/u', ' ', trim((string) $raw)) ?? '';
        // "Mr.John" / "Mr,John" → "Mr. John"
        $text = preg_replace('/^((?:[\p{L}]{1,8}[.,]\s*)+)(?=\p{L})/u', '$1 ', $text) ?? $text;
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = [];
        while (count($words) > 1) {
            $w = self::bare($words[0]);
            if (isset(self::TITLES[$w])) {
                $initials[] = self::TITLES[$w];
                array_shift($words);
            } elseif ($initials && in_array($w, self::CONNECTORS, true) && count($words) > 2 && isset(self::TITLES[self::bare($words[1])])) {
                array_shift($words);   // "Mr & Mrs"
            } elseif ($initials && preg_match('/^[\p{L}.]+[\/&][\p{L}.\/&]+$/u', $words[0]) && self::titlesIn($words[0])) {
                array_push($initials, ...self::titlesIn($words[0]));   // "Mr/Mrs"
                array_shift($words);
            } else {
                break;
            }
        }
        if (!$initials && count($words) > 1 && preg_match('/^[\p{L}.]+[\/&][\p{L}.\/&]+$/u', $words[0]) && self::titlesIn($words[0])) {
            $initials = self::titlesIn($words[0]);
            array_shift($words);
        }

        return ['initials' => implode(' ', array_values(array_unique($initials))), 'name' => self::titleCase(implode(' ', $words))];
    }

    /** Initials typed or picked on a form ("mr", "MR.", "Mr Mrs"): the standard form, or '' when there is none. */
    public static function initials(?string $raw): string
    {
        $words = preg_split('/[\s\/&.,]+/u', mb_strtolower(trim((string) $raw)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = [];
        foreach ($words as $w) {
            if (isset(self::TITLES[$w])) {
                $out[] = self::TITLES[$w];
            }
        }

        return implode(' ', array_values(array_unique($out)));
    }

    /** Initials and name from a form that has both fields; titles typed inside the name win over the picked ones only when the pick is empty. */
    public static function fromForm(?string $initials, ?string $name): array
    {
        $p = self::parse($name);

        return ['initials' => $p['initials'] !== '' ? $p['initials'] : self::initials($initials), 'name' => $p['name']];
    }

    /** "Nwanzia Moses Wambua" for any spelling of the same name. */
    public static function titleCase(?string $raw): string
    {
        $text = preg_replace('/\s+/u', ' ', trim((string) $raw)) ?? '';

        return preg_replace_callback('/[\p{L}\p{M}]+/u', function (array $m) {
            $w = $m[0];
            if ($w === mb_strtolower($w) || $w === mb_strtoupper($w)) {
                return mb_strtoupper(mb_substr($w, 0, 1)) . mb_strtolower(mb_substr($w, 1));
            }

            return $w;   // McDonald, DeSouza: already written with care
        }, $text) ?? $text;
    }

    /** What two spellings of a name are compared on: no initials, no case, no accents, no punctuation. */
    public static function slug(?string $raw): string
    {
        return Str::slug(self::parse($raw)['name']);
    }

    /** "Mr Nwanzia Moses Wambua". */
    public static function display(?string $initials, ?string $name): string
    {
        return trim(trim((string) $initials) . ' ' . trim((string) $name));
    }

    /** First and last name of a full name (first word, then the rest). */
    public static function split(string $name): array
    {
        $parts = explode(' ', trim($name), 2);

        return [$parts[0] ?? '', $parts[1] ?? ''];
    }

    private static function bare(string $w): string
    {
        return mb_strtolower(trim($w, ".,;: \t"));
    }

    /** @return array<int, string> titles inside "Mr/Mrs" or "Mr&Mrs", or [] unless every part is a title */
    private static function titlesIn(string $w): array
    {
        $out = [];
        foreach (preg_split('/[\/&]+/u', $w, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            $b = self::bare($part);
            if (!isset(self::TITLES[$b])) {
                return [];
            }
            $out[] = self::TITLES[$b];
        }

        return $out;
    }
}
