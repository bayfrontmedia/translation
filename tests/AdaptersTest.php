<?php

declare(strict_types=1);

namespace Bayfront\Translation\Tests;

use Bayfront\Translation\AdapterException;
use Bayfront\Translation\Adapters\DefinedArray;
use Bayfront\Translation\Adapters\Local;
use Bayfront\Translation\Adapters\PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

class AdaptersTest extends TestCase
{

    private const string ROOT = __DIR__ . '/fixtures/lang';

    // -------------------- DefinedArray --------------------

    public function testDefinedArray(): void
    {

        $adapter = new DefinedArray([
            'en' => [
                'dashboard' => ['title' => 'Account dashboard'],
                'errors' => ['not_found' => 'Not found']
            ]
        ]);

        $this->assertSame(['title' => 'Account dashboard'], $adapter->read('en', 'dashboard'));
        $this->assertSame([], $adapter->read('en', 'missing'));
        $this->assertSame([], $adapter->read('fr', 'dashboard'));
        $this->assertSame([
            'dashboard' => ['title' => 'Account dashboard'],
            'errors' => ['not_found' => 'Not found']
        ], $adapter->readLocale('en'));
        $this->assertSame([], $adapter->readLocale('fr'));

    }

    // -------------------- Local --------------------

    public function testLocalRead(): void
    {

        $adapter = new Local(self::ROOT . '/');

        $this->assertSame('Account dashboard', $adapter->read('en', 'dashboard')['title']);
        $this->assertSame(['title' => 'Panel de cuenta'], $adapter->read('es', 'dashboard'));
        $this->assertSame([], $adapter->read('en', 'missing'));
        $this->assertSame([], $adapter->read('en', 'invalid'));
        $this->assertSame([], (new Local(self::ROOT . '/missing'))->read('en', 'dashboard'));

    }

    public function testLocalReadLocale(): void
    {

        $adapter = new Local(self::ROOT);

        $translations = $adapter->readLocale('en');
        ksort($translations);

        $this->assertSame(['dashboard', 'errors', 'invalid'], array_keys($translations));
        $this->assertSame(['not_found' => 'Not found'], $translations['errors']);
        $this->assertSame([], $translations['invalid']);
        $this->assertSame([], $adapter->readLocale('fr'));

    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidSegmentProvider(): array
    {
        return [
            'parent locale' => ['..', 'outside/secret'],
            'traversal locale' => ['../outside', 'secret'],
            'traversal id' => ['en', '../../outside/secret'],
            'absolute id' => ['en', '/etc/passwd'],
            'backslash' => ['en', '..\\..\\outside\\secret'],
            'dot' => ['.', 'dashboard'],
            'empty locale' => ['', 'dashboard'],
            'empty id' => ['en', ''],
            'trailing newline' => ["en\n", 'dashboard'],
            'null byte' => ["en\0", 'dashboard']
        ];
    }

    #[DataProvider('invalidSegmentProvider')]
    public function testLocalRejectsInvalidSegments(string $locale, string $id): void
    {

        $adapter = new Local(self::ROOT);

        $this->assertSame([], $adapter->read($locale, $id));

        if ($locale !== 'en') {
            $this->assertSame([], $adapter->readLocale($locale));
        }

    }

    // -------------------- PDO --------------------

    private function pdo(int $error_mode = \PDO::ERRMODE_EXCEPTION): \PDO
    {
        return new \PDO('sqlite::memory:', null, null, [\PDO::ATTR_ERRMODE => $error_mode]);
    }

    /**
     * @param \PDO $pdo
     * @param array<array{string, string, string}> $rows
     * @return void
     */
    private function insert(\PDO $pdo, array $rows): void
    {

        $stmt = $pdo->prepare('INSERT INTO translations (locale, id, contents) VALUES (?, ?, ?)');

        foreach ($rows as $row) {
            $stmt->execute($row);
        }

    }

    #[RequiresPhpExtension('pdo_sqlite')]
    public function testPdoRead(): void
    {

        $pdo = $this->pdo();
        $adapter = new PDO($pdo);
        $adapter->createTable();
        $adapter->createTable(); // Does not fail if it already exists

        $this->insert($pdo, [
            ['en', 'dashboard', '{"title":"Account dashboard","menu":{"home":"Home"}}'],
            ['en', 'errors', '{"not_found":"Not found"}'],
            ['es', 'dashboard', '{"title":"Panel de cuenta"}']
        ]);

        $this->assertSame(['title' => 'Account dashboard', 'menu' => ['home' => 'Home']], $adapter->read('en', 'dashboard'));
        $this->assertSame(['title' => 'Panel de cuenta'], $adapter->read('es', 'dashboard'));
        $this->assertSame([], $adapter->read('en', 'missing'));
        $this->assertSame(['dashboard', 'errors'], array_keys($adapter->readLocale('en')));
        $this->assertSame([], $adapter->readLocale('fr'));

    }

    #[RequiresPhpExtension('pdo_sqlite')]
    public function testPdoReadsLocaleOnce(): void
    {

        $pdo = $this->pdo();
        $adapter = new PDO($pdo);
        $adapter->createTable();

        $this->insert($pdo, [['en', 'dashboard', '{"title":"Account dashboard"}']]);

        $before = $adapter->read('en', 'dashboard');
        $pdo->exec('DELETE FROM translations');
        $after = $adapter->read('en', 'dashboard');

        $this->assertSame(['title' => 'Account dashboard'], $before);
        $this->assertSame($before, $after);

    }

    #[RequiresPhpExtension('pdo_sqlite')]
    public function testPdoCustomTableName(): void
    {

        $pdo = $this->pdo();
        $adapter = new PDO($pdo, 'custom_translations');
        $adapter->createTable();

        $pdo->exec("INSERT INTO custom_translations (locale, id, contents) VALUES ('en', 'dashboard', '{\"title\":\"Custom\"}')");

        $this->assertSame(['title' => 'Custom'], $adapter->read('en', 'dashboard'));

    }

    #[RequiresPhpExtension('pdo_sqlite')]
    public function testPdoDoesNotChangeErrorMode(): void
    {

        $pdo = $this->pdo(\PDO::ERRMODE_SILENT);
        new PDO($pdo)->createTable();

        $this->assertSame(\PDO::ERRMODE_SILENT, $pdo->getAttribute(\PDO::ATTR_ERRMODE));

    }

    /**
     * @return array<string, array{int}>
     */
    public static function errorModeProvider(): array
    {
        return [
            'exception' => [\PDO::ERRMODE_EXCEPTION],
            'silent' => [\PDO::ERRMODE_SILENT]
        ];
    }

    #[RequiresPhpExtension('pdo_sqlite')]
    #[DataProvider('errorModeProvider')]
    public function testPdoMissingTableThrowsException(int $error_mode): void
    {
        $this->expectException(AdapterException::class);
        new PDO($this->pdo($error_mode))->read('en', 'dashboard');
    }

    #[RequiresPhpExtension('pdo_sqlite')]
    public function testPdoMissingTableIgnored(): void
    {

        $pdo = $this->pdo();
        $adapter = new PDO($pdo, 'translations', false);

        $this->assertSame([], $adapter->read('en', 'dashboard'));

        // Failures are not kept in memory
        $adapter->createTable();
        $this->insert($pdo, [['en', 'dashboard', '{"title":"Account dashboard"}']]);

        $this->assertSame(['title' => 'Account dashboard'], $adapter->read('en', 'dashboard'));

    }

    #[RequiresPhpExtension('pdo_sqlite')]
    public function testPdoInvalidJsonThrowsException(): void
    {

        $pdo = $this->pdo();
        $adapter = new PDO($pdo);
        $adapter->createTable();

        $this->insert($pdo, [['en', 'dashboard', 'not json']]);

        $this->expectException(AdapterException::class);
        $adapter->read('en', 'dashboard');

    }

    #[RequiresPhpExtension('pdo_sqlite')]
    public function testPdoInvalidJsonIgnored(): void
    {

        $pdo = $this->pdo();
        $adapter = new PDO($pdo, 'translations', false);
        $adapter->createTable();

        $this->insert($pdo, [
            ['en', 'dashboard', '{"title":"Account dashboard"}'],
            ['en', 'invalid', 'not json'],
            ['en', 'string', '"Not an array"']
        ]);

        $this->assertSame(['title' => 'Account dashboard'], $adapter->read('en', 'dashboard'));
        $this->assertSame([], $adapter->read('en', 'invalid'));
        $this->assertSame([], $adapter->read('en', 'string'));

    }

}
