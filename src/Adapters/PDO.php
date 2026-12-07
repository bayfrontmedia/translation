<?php /** @noinspection PhpComposerExtensionStubsInspection */
/** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

declare(strict_types=1);

namespace Bayfront\Translation\Adapters;

use Bayfront\Translation\AdapterException;
use Bayfront\Translation\AdapterInterface;
use JsonException;
use PDOException;
use PDOStatement;

/**
 * Reads translations from a database table using PDO.
 *
 * Each row holds the translations for one locale and ID, with the translations
 * stored as a JSON encoded array in the "contents" column.
 *
 * All translations for a locale are read with a single query the first time any
 * ID in that locale is requested, and are then kept in memory for the lifetime
 * of this object.
 *
 * WARNING: The table name is inserted into SQL queries as-is, and is not escaped
 * or validated. Never use a table name which comes from user input or any other
 * untrusted source, as this would allow SQL injection.
 *
 * This adapter does not change any attributes of the PDO instance. It works with
 * any PDO error mode.
 */
class PDO implements AdapterInterface
{

    /**
     * Translations which have been read, keyed by locale, then ID.
     *
     * @var array<string, array<string, array<mixed>>>
     */
    private array $locales = [];

    /**
     * @param \PDO $pdo
     * @param string $table Name of the table containing the translations.
     * WARNING: This value is used in SQL queries as-is. Never use an untrusted value.
     * @param bool $throw_exceptions When true, an AdapterException is thrown if the database cannot be read
     * or a row does not contain a valid JSON encoded array. When false, these errors are ignored
     * and the affected translations are treated as not existing.
     */
    public function __construct(
        protected readonly \PDO $pdo,
        protected readonly string $table = 'translations',
        protected readonly bool $throw_exceptions = true
    )
    {
    }

    /**
     * Create the translations table, if it does not already exist.
     *
     * Only one row may exist for each locale and ID.
     * Requires the database user to have permission to create tables.
     *
     * @return void
     * @throws AdapterException
     */
    public function createTable(): void
    {

        $type = $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'LONGTEXT' : 'TEXT';

        $this->query('CREATE TABLE IF NOT EXISTS ' . $this->table . ' ('
            . 'locale VARCHAR(80) NOT NULL, '
            . 'id VARCHAR(255) NOT NULL, '
            . 'contents ' . $type . ' NOT NULL, '
            . 'PRIMARY KEY (locale, id))');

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

        if (isset($this->locales[$locale])) {
            return $this->locales[$locale];
        }

        try {

            $rows = $this->query('SELECT id, contents FROM ' . $this->table . ' WHERE locale = :locale', [
                ':locale' => $locale
            ])->fetchAll(\PDO::FETCH_KEY_PAIR);

            $translations = [];

            foreach ($rows as $id => $contents) {
                $translations[(string)$id] = $this->decode($locale, (string)$id, $contents);
            }

        } catch (AdapterException $e) {

            if ($this->throw_exceptions) {
                throw $e;
            }

            return []; // Not kept in memory, so the next read will try again

        }

        return $this->locales[$locale] = $translations;

    }

    /**
     * Prepare and execute a query, regardless of the PDO error mode.
     *
     * @param string $sql
     * @param array<string, string> $params
     * @return PDOStatement
     * @throws AdapterException
     */
    private function query(string $sql, array $params = []): PDOStatement
    {

        try {

            $stmt = $this->pdo->prepare($sql);

            if ($stmt === false) {
                throw new AdapterException('Unable to prepare query: ' . $this->errorMessage($this->pdo->errorInfo()));
            }

            if (!$stmt->execute($params)) {
                throw new AdapterException('Unable to execute query: ' . $this->errorMessage($stmt->errorInfo()));
            }

        } catch (PDOException $e) {
            throw new AdapterException($e->getMessage(), 0, $e);
        }

        return $stmt;

    }

    /**
     * @param array<mixed> $error_info
     * @return string
     */
    private function errorMessage(array $error_info): string
    {
        return is_string($error_info[2] ?? null) ? $error_info[2] : 'Unknown error';
    }

    /**
     * @param string $locale
     * @param string $id
     * @param mixed $contents
     * @return array<mixed>
     * @throws AdapterException
     */
    private function decode(string $locale, string $id, mixed $contents): array
    {

        try {
            $decoded = is_string($contents) ? json_decode($contents, true, 512, JSON_THROW_ON_ERROR) : null;
        } catch (JsonException) {
            $decoded = null;
        }

        if (is_array($decoded)) {
            return $decoded;
        }

        if ($this->throw_exceptions) {
            throw new AdapterException('Invalid JSON array for locale (' . $locale . ') and ID (' . $id . ')');
        }

        return [];

    }

}
