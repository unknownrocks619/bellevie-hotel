<?php

namespace App\Support;

/**
 * The Google Sheet's name column (B) often holds two people: "Mayala Banda & Simakala Mutombo", "Mr X and Mrs Y". The first person is the
 * stay's main guest, the others are people in the room (`cs_stay_people`). This is the one place that decides what counts as several
 * people, so the pull, the push and every screen that matches a stay by name agree.
 *
 * Not split (the cell stays one name): a title joined to a title ("Mr & Mrs Smith"), a part that is only a title or a single letter,
 * company-looking text ("Smith and Sons", "Bell & Co", "Mukendi Group & Partners"), the same person twice ("Johnson & Johnson"),
 * and "and" inside a word ("Anderson"). A comma splits only inside a list that ends with "and" or "&" ("Ana, Ben & Cleo"); "Smith, John"
 * is one name.
 */
class SheetNames
{
    /** Words that make a part look like a business, not a person. */
    private const COMPANY_WORDS = [
        'ltd', 'limited', 'sarl', 'sa', 'sas', 'sprl', 'inc', 'llc', 'gmbh', 'plc', 'co', 'corp', 'company', 'group', 'sons', 'brothers', 'bros',
        'associates', 'partners', 'partner', 'ngo', 'foundation', 'ministry', 'hotel', 'bank', 'university', 'church', 'school', 'services', 'enterprises', 'trading',
    ];

    private const MAX_PEOPLE = 10;

    /**
     * The people in a name cell as typed (trimmed, spaces collapsed, no case change), or null when it is one person.
     *
     * @return array<int, string>|null
     */
    public static function split(?string $raw): ?array
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $raw) ?? '');
        if ($text === '' || !preg_match('/&|\sand\s/iu', $text)) {
            return null;
        }
        $chunks = preg_split('/\s*&\s*|\s+and\s+/iu', $text) ?: [];
        if (count($chunks) < 2) {
            return null;
        }
        $parts = [];
        foreach ($chunks as $i => $chunk) {
            // a list "Ana, Ben & Cleo": the commas before the last connector separate people too
            $pieces = $i < count($chunks) - 1 ? explode(',', $chunk) : [$chunk];
            foreach ($pieces as $piece) {
                $parts[] = trim($piece, " \t,;.");
            }
        }
        if (count($parts) < 2 || count($parts) > self::MAX_PEOPLE) {
            return null;
        }
        $slugs = [];
        foreach ($parts as $part) {
            if ($part === '' || self::letters($part) < 2 || self::onlyTitles($part) || self::looksLikeACompany($part)) {
                return null;
            }
            $slugs[] = PersonName::slug($part);
        }
        if (in_array('', $slugs, true) || count(array_unique($slugs)) !== count($slugs)) {
            return null;
        }

        return $parts;
    }

    /** The person who identifies the row: its first name, whatever else follows. Compare rows and stays on this. */
    public static function key(?string $raw): string
    {
        $parts = self::split($raw);

        return PersonName::slug($parts[0] ?? (string) $raw);
    }

    /** Everyone in the cell, in any order and spelling: "A & B" = "b and Mr A". */
    public static function all(?string $raw): string
    {
        $slugs = array_map(fn ($p) => PersonName::slug($p), self::split($raw) ?? [(string) $raw]);
        sort($slugs);

        return implode('|', array_unique($slugs));
    }

    /** The main guest and the others of a cell, each as PersonName::parse gives them; null when it is one person. */
    public static function people(?string $raw): ?array
    {
        $parts = self::split($raw);
        if (!$parts) {
            return null;
        }
        $people = array_map(fn ($p) => PersonName::parse($p), $parts);

        return ['main' => $people[0], 'others' => array_slice($people, 1)];
    }

    /** "Mr Ana Paul & Mrs Ben Ray": how the names go back into the cell. The same person is written once. */
    public static function compose(string $main, array $others): string
    {
        $out = [];
        $seen = [];
        foreach (array_merge([$main], $others) as $name) {
            $name = trim(preg_replace('/\s+/u', ' ', (string) $name) ?? '');
            $key = PersonName::slug($name);
            if ($name === '' || $key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $name;
        }

        return implode(' & ', $out);
    }

    private static function letters(string $s): int
    {
        return preg_match_all('/\p{L}/u', $s);
    }

    private static function words(string $s): array
    {
        return preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($s), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    private static function onlyTitles(string $s): bool
    {
        $words = self::words($s);

        return $words && !array_diff($words, array_keys(PersonName::TITLES));
    }

    private static function looksLikeACompany(string $s): bool
    {
        return (bool) array_intersect(self::words($s), self::COMPANY_WORDS);
    }
}
