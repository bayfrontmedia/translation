<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

declare(strict_types=1);

namespace Bayfront\Translation;

use Stringable;
use TypeError;

/**
 * Returns translations read from an adapter.
 *
 * Translations are referenced with a string in the format "id.key", where the ID
 * is the group of translations read from the adapter, and the key is in dot notation,
 * so it can be as deeply nested as needed.
 *
 * The translations for an ID are only read from the adapter the first time the ID
 * is used for each locale, and are then kept in memory for the lifetime of this object.
 */
class Translate
{

    protected AdapterInterface $storage;

    protected string $locale;

    protected bool $return_original;

    /**
     * Translations which have been read from the adapter, merged with any added translations,
     * keyed by locale, then ID.
     *
     * @var array<string, array<string, array<mixed>>>
     */
    protected array $translations = [];

    /**
     * Translations added via addTranslations(), keyed by locale, then ID.
     *
     * @var array<string, array<string, array<mixed>>>
     */
    protected array $added_translations = [];

    /**
     * @param AdapterInterface $storage
     * @param string $locale
     * @param bool $return_original When a translation is not found and $default is NULL,
     * return the original string when true, or throw a TranslationException when false.
     */
    public function __construct(AdapterInterface $storage, string $locale, bool $return_original = true)
    {

        $this->storage = $storage;

        $this->locale = $locale;

        $this->return_original = $return_original;

    }

    /**
     * Get locale.
     *
     * @return string
     */
    public function getLocale(): string
    {
        return $this->locale;
    }

    /**
     * Set locale.
     *
     * @param string $locale
     * @return self
     */
    public function setLocale(string $locale): self
    {

        $this->locale = $locale;

        return $this;

    }

    /**
     * Return array of all known translations, keyed by locale, then ID.
     *
     * Translations are only "known" once their ID has been used,
     * or they have been added via the addTranslations method.
     *
     * @return array<string, array<string, array<mixed>>>
     */
    public function getTranslations(): array
    {
        /** @var array<string, array<string, array<mixed>>> */
        return array_replace_recursive($this->translations, $this->added_translations);
    }

    /**
     * Add translations to the known translations.
     *
     * Added translations take precedence over translations read from the adapter,
     * and are not saved to the adapter.
     *
     * @param array<string, array<string, array<mixed>>> $translations Translations keyed by locale, then ID
     * @return self
     */
    public function addTranslations(array $translations): self
    {

        /** @var array<string, array<string, array<mixed>>> $added */
        $added = array_replace_recursive($this->added_translations, $translations);
        $this->added_translations = $added;

        foreach ($translations as $locale => $ids) {

            foreach ($ids as $id => $values) {

                if (isset($this->translations[$locale][$id])) { // Already read from the adapter
                    $this->translations[$locale][$id] = array_replace_recursive($this->translations[$locale][$id], $values);
                }

            }

        }

        return $this;

    }

    /**
     * Return the translation for a given string.
     *
     * The string format is: id.key
     *
     * Replacement variables should be surrounded by {{ }} in the translation,
     * and are only replaced when the translation (or $default) is a string.
     *
     * If a translation is not found and $default is NULL, either the original string
     * is returned, or a TranslationException is thrown, depending on $return_original.
     *
     * If the string does not contain an ID (no "."), $default is returned.
     *
     * @param string $string
     * @param array<string|int|float|bool|Stringable|null> $replacements
     * @param mixed $default Default value to return if translation is not found
     * @return mixed
     * @throws TranslationException
     */
    public function get(string $string, array $replacements = [], mixed $default = null): mixed
    {

        if (!str_contains($string, '.')) { // Invalid translation string
            return $default;
        }

        $translation = $this->find($string) ?? $default;

        if ($translation === null) {

            if ($this->return_original) {
                return $string;
            }

            throw new TranslationException('Translation not found for locale (' . $this->locale . '): ' . $string);

        }

        if (is_string($translation) && $replacements !== []) {

            $pairs = [];

            foreach ($replacements as $k => $v) {
                $pairs['{{' . $k . '}}'] = is_string($v) ? $v : $this->toString($v);
            }

            $translation = strtr($translation, $pairs);

        }

        return $translation;

    }

    /**
     * Echos the translation for a given string.
     *
     * The translation is output as-is. When it may contain user input (including replacements),
     * use sayEscaped() instead to protect against cross-site scripting (XSS).
     *
     * @param string $string
     * @param array<string|int|float|bool|Stringable|null> $replacements
     * @param mixed $default Default value to return if translation is not found
     * @return void
     * @throws TranslationException
     */
    public function say(string $string, array $replacements = [], mixed $default = null): void
    {
        /** @phpstan-ignore echo.nonString (Output as-is for backwards compatibility) */
        echo $this->get($string, $replacements, $default);
    }

    /**
     * Echos the translation for a given string, escaped for use in HTML.
     *
     * The entire translation is escaped after replacements are made,
     * so any HTML within the translation itself is escaped as well.
     *
     * @param string $string
     * @param array<string|int|float|bool|Stringable|null> $replacements
     * @param mixed $default Default value to return if translation is not found
     * @return void
     * @throws TranslationException If the translation is not found, or cannot be output as a string
     */
    public function sayEscaped(string $string, array $replacements = [], mixed $default = null): void
    {

        $translation = $this->get($string, $replacements, $default);

        if (!is_string($translation) && !is_int($translation) && !is_float($translation) && !$translation instanceof Stringable) {
            throw new TranslationException('Translation cannot be output as a string for locale (' . $this->locale . '): ' . $string);
        }

        echo htmlspecialchars((string)$translation, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    }

    /**
     * Replace case-sensitive values in a string.
     *
     * @param string $string (Original string)
     * @param array<string|int|float|bool|Stringable|null> $replacements (Array of values and replacements)
     * @return string
     * @deprecated Will be removed in v3.0. Use str_replace() or strtr() instead.
     */
    public function replace(string $string, array $replacements = []): string
    {

        foreach ($replacements as $k => $v) {

            $string = str_replace((string)$k, $this->toString($v), $string);

        }

        return $string;

    }

    /**
     * Replace multiple case-sensitive values in a string with a single replacement.
     *
     * @param string $string (Original string)
     * @param array<string|int|float|bool|Stringable|null> $values (Array of values to replace)
     * @param string $replacement
     * @return string
     * @deprecated Will be removed in v3.0. Use str_replace() instead.
     */
    public function replaceAll(string $string, array $values, string $replacement): string
    {
        return str_replace(array_map([$this, 'toString'], $values), $replacement, $string);
    }

    /**
     * Find a translation, reading its ID from the adapter if not already known.
     *
     * @param string $string String in the format: id.key
     * @return mixed NULL if not found
     */
    private function find(string $string): mixed
    {

        [$id, $key] = explode('.', $string, 2);

        if (!isset($this->translations[$this->locale][$id])) {

            $read = $this->storage->read($this->locale, $id);

            /*
             * Only merge when translations have been added for this ID, as array_replace_recursive()
             * always copies the array. Otherwise, the array is kept as-is, which allows an immutable
             * array cached by OPcache (such as one returned by a Local adapter file) to be used without copying.
             */

            if (isset($this->added_translations[$this->locale][$id])) {
                $read = array_replace_recursive($read, $this->added_translations[$this->locale][$id]);
            }

            $this->translations[$this->locale][$id] = $read;

        }

        $array = $this->translations[$this->locale][$id];

        if (!str_contains($key, '.')) { // Single-level key, which does not need to be split
            return array_key_exists($key, $array) ? $array[$key] : null;
        }

        foreach (explode('.', $key) as $segment) {

            if (!is_array($array) || !array_key_exists($segment, $array)) {
                return null;
            }

            $array = $array[$segment];

        }

        return $array;

    }

    /**
     * Convert a replacement value to a string, as PHP would when passed to a string parameter.
     *
     * @param mixed $value
     * @return string
     */
    private function toString(mixed $value): string
    {

        if (is_scalar($value) || $value === null || $value instanceof Stringable) {
            return (string)$value;
        }

        throw new TypeError('Replacement value must be of type string, ' . get_debug_type($value) . ' given');

    }

}
