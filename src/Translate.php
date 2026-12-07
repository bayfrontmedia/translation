<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

declare(strict_types=1);

namespace Bayfront\Translation;

use Stringable;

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
    public function __construct(
        protected AdapterInterface $storage,
        protected string           $locale,
        protected bool             $return_original = true
    )
    {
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
     * @return static
     */
    public function setLocale(string $locale): static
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
     * @return static
     */
    public function addTranslations(array $translations): static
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
     * @param string $string
     * @param array<string, string|int|float|Stringable> $replacements
     * @param mixed $default Default value to return if translation is not found
     * @return mixed
     * @throws AdapterException
     * @throws TranslationException
     */
    public function get(string $string, array $replacements = [], mixed $default = null): mixed
    {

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
                $pairs['{{' . $k . '}}'] = (string)$v;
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
     * @param array<string, string|int|float|Stringable> $replacements
     * @param mixed $default Default value to return if translation is not found
     * @return void
     * @throws AdapterException
     * @throws TranslationException If the translation is not found, or cannot be output as a string
     */
    public function say(string $string, array $replacements = [], mixed $default = null): void
    {
        echo $this->getString($string, $replacements, $default);
    }

    /**
     * Echos the translation for a given string, escaped for use in HTML.
     *
     * The entire translation is escaped after replacements are made,
     * so any HTML within the translation itself is escaped as well.
     *
     * @param string $string
     * @param array<string, string|int|float|Stringable> $replacements
     * @param mixed $default Default value to return if translation is not found
     * @return void
     * @throws AdapterException
     * @throws TranslationException If the translation is not found, or cannot be output as a string
     */
    public function sayEscaped(string $string, array $replacements = [], mixed $default = null): void
    {
        echo htmlspecialchars($this->getString($string, $replacements, $default), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Find a translation, reading its ID from the adapter if not already known.
     *
     * @param string $string
     * @return mixed NULL if not found
     * @throws AdapterException
     */
    private function find(string $string): mixed
    {

        $exp = explode('.', $string, 2);

        if (!isset($exp[1])) { // Invalid translation string
            return null;
        }

        [$id, $key] = $exp;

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

        if (array_key_exists($key, $array)) {
            return $array[$key];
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
     * @param string $string
     * @param array<string, string|int|float|Stringable> $replacements
     * @param mixed $default
     * @return string
     * @throws AdapterException
     * @throws TranslationException
     */
    private function getString(string $string, array $replacements, mixed $default): string
    {

        $translation = $this->get($string, $replacements, $default);

        if (is_string($translation) || is_int($translation) || is_float($translation) || $translation instanceof Stringable) {
            return (string)$translation;
        }

        throw new TranslationException('Translation cannot be output as a string for locale (' . $this->locale . '): ' . $string);

    }

}
