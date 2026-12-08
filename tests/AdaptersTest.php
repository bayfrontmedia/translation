<?php /** @noinspection PhpComposerExtensionStubsInspection */

declare(strict_types=1);

namespace Bayfront\Translation\Tests;

use Bayfront\Translation\AdapterException;
use Bayfront\Translation\Adapters\DefinedArray;
use Bayfront\Translation\Adapters\Local;
use Bayfront\Translation\Adapters\PDO;
use PHPUnit\Framework\TestCase;

class AdaptersTest extends TestCase
{

    private const ROOT = __DIR__ . '/fixtures/lang';

    // -------------------- DefinedArray --------------------

    public function testDefinedArray(): void
    {

        $adapter = new DefinedArray([
            'en' => [
                'dashboard' => ['title' => 'Account dashboard'],
                'errors' => ['not_found' => 'Not found'],
                'invalid' => 'Not an array'
            ]
        ]);

        $this->assertSame(['title' => 'Account dashboard'], $adapter->read('en', 'dashboard'));
        $this->assertSame([], $adapter->read('en', 'missing'));
        $this->assertSame([], $adapter->read('en', 'invalid'));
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

    public function testLocalRootWithoutLeadingSlash(): void
    {

        $adapter = new Local(ltrim(self::ROOT, '/'));

        $this->assertSame(['title' => 'Panel de cuenta'], $adapter->read('es', 'dashboard'));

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

    public function testLocalRejectsInvalidSegments(): void
    {

        $adapter = new Local(self::ROOT);

        $invalid = [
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

        foreach ($invalid as $name => [$locale, $id]) {

            $this->assertSame([], $adapter->read($locale, $id), $name);

            if ($locale !== 'en') {
                $this->assertSame([], $adapter->readLocale($locale), $name);
            }

        }

    }

    // -------------------- PDO --------------------

    private function pdo(int $error_mode = \PDO::ERRMODE_EXCEPTION): \PDO
    {

        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is not available.');
        }

        return new \PDO('sqlite::memory:', null, null, [\PDO::ATTR_ERRMODE => $error_mode]);

    }

    /**
     * @param \PDO $pdo
     * @param array<array{string, string, string}> $rows
     * @return void
     */
    private function insert(\PDO $pdo, array $rows, string $table = 'translations'): void
    {

        $stmt = $pdo->prepare('INSERT INTO ' . $table . ' (locale, id, contents) VALUES (?, ?, ?)');

        foreach ($rows as $row) {
            $stmt->execute($row);
        }

    }

    public function testPdoRead(): void
    {

        $pdo = $this->pdo();
        $adapter = new PDO($pdo); // Creates the table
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

    public function testPdoOneRowPerLocaleAndId(): void
    {

        $pdo = $this->pdo();
        new PDO($pdo);

        $this->insert($pdo, [['en', 'dashboard', '{}']]);

        $this->expectException(\PDOException::class);
        $this->insert($pdo, [['en', 'dashboard', '{}']]);

    }

    public function testPdoReadsLocaleOnce(): void
    {

        $pdo = $this->pdo();
        $adapter = new PDO($pdo);

        $this->insert($pdo, [['en', 'dashboard', '{"title":"Account dashboard"}']]);

        $before = $adapter->read('en', 'dashboard');
        $pdo->exec('DELETE FROM translations');
        $after = $adapter->read('en', 'dashboard');

        $this->assertSame(['title' => 'Account dashboard'], $before);
        $this->assertSame($before, $after);

    }

    public function testPdoCustomTableName(): void
    {

        $pdo = $this->pdo();
        $adapter = new PDO($pdo, 'custom_translations');

        $this->insert($pdo, [['en', 'dashboard', '{"title":"Custom"}']], 'custom_translations');

        $this->assertSame(['title' => 'Custom'], $adapter->read('en', 'dashboard'));

    }

    public function testPdoSetsExceptionErrorMode(): void
    {

        $pdo = $this->pdo(\PDO::ERRMODE_SILENT);
        new PDO($pdo);

        $this->assertSame(\PDO::ERRMODE_EXCEPTION, $pdo->getAttribute(\PDO::ATTR_ERRMODE));

    }

    public function testPdoConstructorThrowsExceptionWhenTableCannotBeCreated(): void
    {
        $this->expectException(AdapterException::class);
        new PDO($this->pdo(), 'invalid table name');
    }

    public function testPdoReadErrorIgnoredByDefault(): void
    {

        $pdo = $this->pdo();
        $adapter = new PDO($pdo);

        $pdo->exec('DROP TABLE translations');

        $this->assertSame([], $adapter->read('en', 'dashboard'));

        // Failures are not kept in memory
        $adapter->createTable();
        $this->insert($pdo, [['en', 'dashboard', '{"title":"Account dashboard"}']]);

        $this->assertSame(['title' => 'Account dashboard'], $adapter->read('en', 'dashboard'));

    }

    public function testPdoReadErrorThrowsException(): void
    {

        foreach ([\PDO::ERRMODE_EXCEPTION, \PDO::ERRMODE_SILENT] as $error_mode) {

            $pdo = $this->pdo();
            $adapter = new PDO($pdo, 'translations', true);

            $pdo->exec('DROP TABLE translations');
            $pdo->setAttribute(\PDO::ATTR_ERRMODE, $error_mode);

            try {
                $adapter->read('en', 'dashboard');
                $this->fail('AdapterException not thrown for error mode ' . $error_mode);
            } catch (AdapterException $e) {
                $this->assertNotSame('', $e->getMessage());
            }

        }

    }

    public function testPdoInvalidJsonIgnoredByDefault(): void
    {

        $pdo = $this->pdo();
        $adapter = new PDO($pdo);

        $this->insert($pdo, [
            ['en', 'dashboard', '{"title":"Account dashboard"}'],
            ['en', 'invalid', 'not json'],
            ['en', 'string', '"Not an array"']
        ]);

        $this->assertSame(['title' => 'Account dashboard'], $adapter->read('en', 'dashboard'));
        $this->assertSame([], $adapter->read('en', 'invalid'));
        $this->assertSame([], $adapter->read('en', 'string'));

    }

    public function testPdoInvalidJsonThrowsException(): void
    {

        $pdo = $this->pdo();
        $adapter = new PDO($pdo, 'translations', true);

        $this->insert($pdo, [['en', 'dashboard', 'not json']]);

        $this->expectException(AdapterException::class);
        $adapter->read('en', 'dashboard');

    }

}
