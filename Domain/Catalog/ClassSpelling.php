<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\Domain\Catalog;

/**
 * CANONICALISE A CLASS NAME — one spelling per class, decided by the catalogue.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * THE PROBLEM THIS SOLVES
 * ════════════════════════════════════════════════════════════════════════════
 *
 * The legacy stores a class name as it was typed. `"3eme année primaire"` and
 * `"3ème année primaire"` are two different values to every reader, and both
 * are accepted by the form (school-grading's CHANGELOG records it). A class
 * stored one way is invisible to a lookup made the other way, and the marks
 * filed against it live under that spelling too.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * THE RULE
 * ════════════════════════════════════════════════════════════════════════════
 *
 * A name is canonical when it is EXACTLY a catalogue value. Any other spelling
 * is canonicalised by a FOLD — lower-cased, accents removed, whitespace
 * collapsed — and the fold must land on exactly ONE catalogue value. If it
 * lands on none, the name is refused, not guessed at. If two catalogue values
 * ever fold to the same key the class refuses to build, because a guess
 * between them would be silent.
 *
 * The fold is verified injective over all 147 catalogue names by
 * `tests/Unit/ClassSpellingTest.php`.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * WHAT IT DOES NOT DO
 * ════════════════════════════════════════════════════════════════════════════
 *
 * It does not map the legacy PATTERNS (`ClassTrack::matchesLegacySpelling`).
 * Those answer "which track" and never "which class value", so a pattern hit
 * cannot name the canonical row to write. A name that only a pattern would
 * accept is refused and reported by the importer.
 */
final class ClassSpelling
{
    /** Accented letters the catalogue uses, folded to their base letter. */
    private const FOLD = [
        'à' => 'a', 'â' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i',
        'ô' => 'o', 'ö' => 'o',
        'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c',
        'œ' => 'oe', 'æ' => 'ae',
    ];

    /** @var array<string, string>|null fold key => catalogue value */
    private static ?array $index = null;

    /** The key a spelling is compared by. Pure, and ASCII-safe on every PHP version. */
    public static function fold(string $raw): string
    {
        $lower = mb_strtolower(trim($raw), 'UTF-8');
        $plain = strtr($lower, self::FOLD);

        return preg_replace('/\s+/u', ' ', $plain) ?? $plain;
    }

    /**
     * The catalogue value for this name, or null when it is not one class.
     *
     * An exact catalogue value is returned as itself, so canonicalising is the
     * identity on canonical input — the property the tests pin.
     */
    public static function canonical(string $raw): ?string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        if (ClassCatalog::isKnown($trimmed)) {
            return $trimmed;
        }

        return self::index()[self::fold($trimmed)] ?? null;
    }

    /** @return array<string, string> */
    private static function index(): array
    {
        return self::$index ??= self::indexOf(ClassCatalog::order());
    }

    /**
     * fold key => value for a list of class values. Public so the refusal to
     * build an ambiguous index can be tested with a list that is ambiguous;
     * the real catalogue never is, and {@see index()} never sees such a list.
     *
     * @param  list<string> $values
     * @return array<string, string>
     * @throws \LogicException when two values fold to one key
     */
    public static function indexOf(array $values): array
    {
        $index = [];
        foreach ($values as $value) {
            $key = self::fold($value);
            if (isset($index[$key])) {
                // A guess between two classes would be silent and wrong. Refuse
                // to build at all — this is a catalogue defect, not an input one.
                throw new \LogicException(sprintf(
                    'Catalogue values "%s" and "%s" fold to the same key "%s".',
                    $index[$key],
                    $value,
                    $key,
                ));
            }
            $index[$key] = $value;
        }

        return $index;
    }
}
