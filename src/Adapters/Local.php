<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

declare(strict_types=1);

namespace Bayfront\Translation\Adapters;

use Bayfront\Translation\AdapterInterface;

/**
 * Reads translations from local PHP files which return an array.
 *
 * Files are located at: {root}/{locale}/{id}.php
 *
 * Locales and IDs may only contain letters, numbers, underscores and hyphens.
 * Any other value (such as one containing "/", "\" or "..") is treated as having
 * no translations, so a locale or ID taken from user input cannot be used to load
 * a file outside the root directory.
 */
class Local implements AdapterInterface
{

    private const VALID_SEGMENT = '/^[A-Za-z0-9_-]+$/D';

    protected string $root;

    /**
     * @param string $root Path to the root directory containing the locale directories
     */
    public function __construct(string $root = '')
    {
        $this->root = '/' . trim($root, '/'); // Trim slashes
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

        if (!$this->isValidSegment($locale) || !$this->isValidSegment($id)) {
            return [];
        }

        return $this->requireFile($this->root . '/' . $locale . '/' . $id . '.php');

    }

    /**
     * Read the translations for every ID in a locale.
     *
     * Files whose name is not a valid ID are ignored.
     *
     * @param string $locale
     * @return array<string, array<mixed>> Translations keyed by ID, or an empty array if none exist
     */
    public function readLocale(string $locale): array
    {

        if (!$this->isValidSegment($locale)) {
            return [];
        }

        $files = glob($this->root . '/' . $locale . '/*.php');

        if ($files === false) {
            return [];
        }

        $translations = [];

        foreach ($files as $file) {

            $id = basename($file, '.php');

            if ($this->isValidSegment($id)) {
                $translations[$id] = $this->requireFile($file);
            }

        }

        return $translations;

    }

    private function isValidSegment(string $segment): bool
    {
        return preg_match(self::VALID_SEGMENT, $segment) === 1;
    }

    /**
     * Require a file in an isolated scope, so it cannot access this object or its variables.
     *
     * @param string $file
     * @return array<mixed>
     */
    private function requireFile(string $file): array
    {

        if (!is_file($file)) {
            return [];
        }

        $contents = (static fn(string $__file): mixed => require $__file)($file);

        return is_array($contents) ? $contents : [];

    }

}
