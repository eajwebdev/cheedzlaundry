<?php

namespace App\Support;

/**
 * Full Service is not a separate product on the price board. A Regular
 * service (wash, dry & fold) becomes Full Service once the customer adds
 * both a detergent (Wings, Ariel, Calla) and a fabric conditioner (Downy,
 * Surf). With only one of the two it stays Regular.
 *
 * The price does not change: the add-ons are charged as usual. Only the name
 * on the booking, the cart and the receipt changes, e.g. "Regular Laundry"
 * becomes "Full Service Laundry".
 */
class FullService
{
    public const DETERGENT = 'detergent';

    public const FABCON = 'fabcon';

    /**
     * Does this set of report categories (one per line on the order) make
     * the Regular lines Full Service?
     *
     * @param  iterable<?string>  $reportCategories
     */
    public static function qualifies(iterable $reportCategories): bool
    {
        $categories = collect($reportCategories)->filter()->map(fn ($category) => (string) $category);

        return $categories->contains(self::DETERGENT) && $categories->contains(self::FABCON);
    }

    /** Is this a Regular service, the kind that can be upgraded? */
    public static function isRegular(?string $name): bool
    {
        return (bool) preg_match('/\bregular\b/i', (string) $name);
    }

    /**
     * "Regular Laundry" -> "Full Service Laundry",
     * "Comforter Regular Service" -> "Comforter Full Service".
     */
    public static function rename(string $name): string
    {
        return trim(preg_replace('/\bregular(\s+service)?\b/i', 'Full Service', $name));
    }

    /** The name a Regular line should carry, given whether the order qualifies. */
    public static function nameFor(string $name, bool $qualifies): string
    {
        return $qualifies && self::isRegular($name) ? self::rename($name) : $name;
    }
}
