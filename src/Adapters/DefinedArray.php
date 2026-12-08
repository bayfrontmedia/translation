<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

declare(strict_types=1);

namespace Bayfront\Translation\Adapters;

use Bayfront\Translation\AdapterInterface;

/**
 * Reads translations from a predefined array.
 */
class DefinedArray implements AdapterInterface
{

    /**
     * @var array<mixed>
     */
    protected array $translations;

    /**
     * @param array<mixed> $translations Translations keyed by locale, then ID
     */
    public function __construct(array $translations)
    {
        $this->translations = $translations;
    }

    /**
     * Read the translations for a single ID in a locale.
     *
     * @param string $locale
     * @param string $id
     * @return array<mixed> Translations for the ID, or an empty array if none exist
     */
    public function read(string $locale, string $id): array
    {
        return $this->readLocale($locale)[$id] ?? [];
    }

    /**
     * Read the translations for every ID in a locale.
     *
     * @param string $locale
     * @return array<string, array<mixed>> Translations keyed by ID, or an empty array if none exist
     */
    public function readLocale(string $locale): array
    {

        $translations = $this->translations[$locale] ?? [];

        if (!is_array($translations)) {
            return [];
        }

        /** @var array<string, array<mixed>> */
        return array_filter($translations, 'is_array');

    }

}
