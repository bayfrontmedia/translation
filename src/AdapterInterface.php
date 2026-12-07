<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

declare(strict_types=1);

namespace Bayfront\Translation;

/**
 * Reads translations from a storage source.
 *
 * Translations are grouped by locale, then by ID. Each ID holds an array of
 * translations which may be nested to any depth.
 */
interface AdapterInterface
{

    /**
     * Read the translations for a single ID in a locale.
     *
     * @param string $locale
     * @param string $id
     * @return array<mixed> Translations for the ID, or an empty array if none exist
     * @throws AdapterException
     */
    public function read(string $locale, string $id): array;

    /**
     * Read the translations for every ID in a locale.
     *
     * @param string $locale
     * @return array<string, array<mixed>> Translations keyed by ID, or an empty array if none exist
     * @throws AdapterException
     */
    public function readLocale(string $locale): array;

}
