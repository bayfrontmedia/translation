<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

declare(strict_types=1);

namespace Bayfront\Translation\Adapters;

use Bayfront\Translation\AdapterInterface;

/**
 * Reads translations from a predefined array.
 */
readonly class DefinedArray implements AdapterInterface
{

    /**
     * @param array<string, array<string, array<mixed>>> $translations Translations keyed by locale, then ID
     */
    public function __construct(protected array $translations)
    {
    }

    /**
     * @inheritDoc
     */
    public function read(string $locale, string $id): array
    {
        return $this->readLocale($locale)[$id] ?? [];
    }

    /**
     * @inheritDoc
     */
    public function readLocale(string $locale): array
    {
        return array_filter($this->translations[$locale] ?? [], is_array(...));
    }

}
