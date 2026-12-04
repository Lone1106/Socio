<?php

declare(strict_types=1);

namespace App\Libraries;

use Collator;

/**
 * Text helpers without dependencies: alphabetical order and search patterns.
 */
final class Text
{
    private static Collator|false|null $collator = null;

    /** @var array<string, string>|null */
    private static ?array $alphaMap = null;

    /**
     * Compare two texts the way people sort names: case-insensitive, letters with umlauts or accents next to their base
     * letter ("Özdemir" with O, not after Z; ß as ss). Registered as SQLite collation ALPHA (App\Database\SQLite3\Connection):
     * ORDER BY last_name COLLATE ALPHA. Uses the intl extension (required by CodeIgniter), with alphaKey() as fallback.
     */
    public static function compareAlphabetically(string $a, string $b): int
    {
        self::$collator ??= class_exists(Collator::class) ? new Collator('root') : false;
        $result = self::$collator ? self::$collator->compare($a, $b) : false;

        return $result !== false ? $result : [self::alphaKey($a), $a] <=> [self::alphaKey($b), $b];
    }

    /** Sort key without intl: lower case, letters with diacritics replaced by their base letters. */
    public static function alphaKey(string $s): string
    {
        self::$alphaMap ??= array_combine(
            mb_str_split('àáâãäåāąăçćčďđèéêëēęěğìíîïīıłľĺñńňòóôõöøōőŕřśšşșťțùúûüūůűýÿźżž'),
            ['a', 'a', 'a', 'a', 'a', 'a', 'a', 'a', 'a', 'c', 'c', 'c', 'd', 'd', 'e', 'e', 'e', 'e', 'e', 'e', 'e', 'g',
                'i', 'i', 'i', 'i', 'i', 'i', 'l', 'l', 'l', 'n', 'n', 'n', 'o', 'o', 'o', 'o', 'o', 'o', 'o', 'o', 'r', 'r',
                's', 's', 's', 's', 't', 't', 'u', 'u', 'u', 'u', 'u', 'u', 'u', 'y', 'y', 'z', 'z', 'z'],
        ) + ['ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe', 'þ' => 'th'];

        return strtr(mb_strtolower($s), self::$alphaMap);
    }

    /**
     * LIKE pattern for a case-insensitive "contains" search: use it as `fold(column) LIKE :q: ESCAPE '\'` (fold() is
     * registered in App\Database\SQLite3\Connection). % and _ typed by the user are matched literally.
     */
    public static function likeContains(string $search): string
    {
        return '%' . addcslashes(mb_strtolower($search), '%_\\') . '%';
    }
}
