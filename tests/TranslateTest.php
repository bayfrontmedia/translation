<?php /** @noinspection PhpDeprecationInspection */

declare(strict_types=1);

namespace Bayfront\Translation\Tests;

use Bayfront\Translation\AdapterInterface;
use Bayfront\Translation\Adapters\DefinedArray;
use Bayfront\Translation\Translate;
use Bayfront\Translation\TranslationException;
use PHPUnit\Framework\TestCase;
use Stringable;

/**
 * Adapter which counts how many times each locale and ID is read.
 */
class CountingAdapter implements AdapterInterface
{

    /** @var array<string, int> */
    public array $reads = [];

    /** @var array<string, array<string, array<mixed>>> */
    private array $translations;

    /**
     * @param array<string, array<string, array<mixed>>> $translations
     */
    public function __construct(array $translations)
    {
        $this->translations = $translations;
    }

    public function read(string $locale, string $id): array
    {
        $this->reads[$locale . '.' . $id] = ($this->reads[$locale . '.' . $id] ?? 0) + 1;
        return $this->translations[$locale][$id] ?? [];
    }

}

class TranslateTest extends TestCase
{

    /** @var array<string, array<string, array<mixed>>> */
    private const TRANSLATIONS = [
        'en' => [
            'dashboard' => [
                'title' => 'Account dashboard',
                'greeting' => 'Welcome back, {{name}}',
                'menu' => [
                    'home' => 'Home'
                ],
                'count' => 5,
                'html' => '<b>{{name}}</b>'
            ]
        ],
        'es' => [
            'dashboard' => [
                'title' => 'Panel de cuenta'
            ]
        ]
    ];

    private function translate(bool $return_original = true): Translate
    {
        return new Translate(new DefinedArray(self::TRANSLATIONS), 'en', $return_original);
    }

    public function testLocale(): void
    {

        $translate = $this->translate();

        $this->assertSame('en', $translate->getLocale());
        $this->assertSame($translate, $translate->setLocale('es'));
        $this->assertSame('es', $translate->getLocale());
        $this->assertSame('Panel de cuenta', $translate->get('dashboard.title'));

    }

    public function testGet(): void
    {

        $translate = $this->translate();

        $this->assertSame('Account dashboard', $translate->get('dashboard.title'));
        $this->assertSame('Home', $translate->get('dashboard.menu.home'));
        $this->assertSame(['home' => 'Home'], $translate->get('dashboard.menu'));
        $this->assertSame(5, $translate->get('dashboard.count'));

    }

    public function testGetWithReplacements(): void
    {

        $name = new class implements Stringable {
            public function __toString(): string
            {
                return 'John';
            }
        };

        $translate = $this->translate();

        $this->assertSame('Welcome back, John', $translate->get('dashboard.greeting', ['name' => 'John']));
        $this->assertSame('Welcome back, 7', $translate->get('dashboard.greeting', ['name' => 7]));
        $this->assertSame('Welcome back, 1.5', $translate->get('dashboard.greeting', ['name' => 1.5]));
        $this->assertSame('Welcome back, ', $translate->get('dashboard.greeting', ['name' => null]));
        $this->assertSame('Welcome back, John', $translate->get('dashboard.greeting', ['name' => $name]));
        $this->assertSame(['home' => 'Home'], $translate->get('dashboard.menu', ['name' => 'John']));

    }

    public function testReplacementsAreNotReplacedAgain(): void
    {

        $translate = new Translate(new DefinedArray([
            'en' => ['test' => ['string' => '{{a}} {{b}}']]
        ]), 'en');

        $this->assertSame('{{b}} B', $translate->get('test.string', ['a' => '{{b}}', 'b' => 'B']));

    }

    public function testMissingReturnsOriginal(): void
    {

        $translate = $this->translate();

        $this->assertSame('dashboard.missing', $translate->get('dashboard.missing'));
        $this->assertSame('dashboard.title.missing', $translate->get('dashboard.title.missing'));
        $this->assertSame('missing.title', $translate->get('missing.title'));

    }

    public function testNullValueIsTreatedAsMissing(): void
    {

        $translate = new Translate(new DefinedArray([
            'en' => ['test' => ['null' => null, 'nested' => ['null' => null]]]
        ]), 'en');

        $this->assertSame('test.null', $translate->get('test.null'));
        $this->assertSame('test.nested.null', $translate->get('test.nested.null'));
        $this->assertSame('Default', $translate->get('test.null', [], 'Default'));

    }

    public function testMissingReturnsDefault(): void
    {

        $translate = $this->translate(false);

        $this->assertSame('Default', $translate->get('dashboard.missing', [], 'Default'));
        $this->assertSame('Hi, John', $translate->get('dashboard.missing', ['name' => 'John'], 'Hi, {{name}}'));

    }

    public function testMissingThrowsException(): void
    {
        $this->expectException(TranslationException::class);
        $this->translate(false)->get('dashboard.missing');
    }

    public function testStringWithoutIdReturnsDefault(): void
    {

        $this->assertNull($this->translate()->get('invalid'));
        $this->assertNull($this->translate(false)->get('invalid'));
        $this->assertSame('Default', $this->translate(false)->get('invalid', [], 'Default'));

    }

    public function testIdIsOnlyReadOncePerLocale(): void
    {

        $adapter = new CountingAdapter(self::TRANSLATIONS);
        $translate = new Translate($adapter, 'en');

        $translate->get('dashboard.title');
        $translate->get('dashboard.greeting');
        $translate->get('dashboard.missing');
        $translate->setLocale('es')->get('dashboard.title');
        $translate->setLocale('en')->get('dashboard.title');

        $this->assertSame(['en.dashboard' => 1, 'es.dashboard' => 1], $adapter->reads);

    }

    public function testMissingIdIsOnlyReadOnce(): void
    {

        $adapter = new CountingAdapter(self::TRANSLATIONS);
        $translate = new Translate($adapter, 'en');

        $translate->get('missing.title');
        $translate->get('missing.title');

        $this->assertSame(['en.missing' => 1], $adapter->reads);

    }

    public function testIdMatchingLocaleIsRead(): void
    {

        $translate = new Translate(new DefinedArray([
            'en' => [
                'dashboard' => ['title' => 'Account dashboard'],
                'en' => ['title' => 'English']
            ]
        ]), 'en');

        $translate->get('dashboard.title');

        $this->assertSame('English', $translate->get('en.title'));

    }

    public function testAddTranslationsBeforeRead(): void
    {

        $translate = $this->translate();

        $translate->addTranslations([
            'en' => [
                'dashboard' => ['title' => 'New account dashboard'],
                'added' => ['key' => 'Added']
            ]
        ]);

        $this->assertSame('New account dashboard', $translate->get('dashboard.title'));
        $this->assertSame('Home', $translate->get('dashboard.menu.home'));
        $this->assertSame('Added', $translate->get('added.key'));

    }

    public function testAddTranslationsForOtherIdsDoNotChangeRead(): void
    {

        $adapter = new CountingAdapter(self::TRANSLATIONS);
        $translate = new Translate($adapter, 'en');

        $translate->addTranslations([
            'en' => ['other' => ['title' => 'Other']],
            'es' => ['dashboard' => ['title' => 'Otro']]
        ]);

        $this->assertSame('Account dashboard', $translate->get('dashboard.title'));
        $this->assertSame(self::TRANSLATIONS['en']['dashboard'], $translate->getTranslations()['en']['dashboard']);
        $this->assertSame('Other', $translate->get('other.title'));
        $this->assertSame('Otro', $translate->setLocale('es')->get('dashboard.title'));
        $this->assertSame(['en.dashboard' => 1, 'en.other' => 1, 'es.dashboard' => 1], $adapter->reads);

    }

    public function testAddTranslationsAfterRead(): void
    {

        $translate = $this->translate();

        $this->assertSame('Account dashboard', $translate->get('dashboard.title'));

        $translate->addTranslations(['en' => ['dashboard' => ['title' => 'First']]]);
        $this->assertSame('First', $translate->get('dashboard.title'));

        $translate->addTranslations(['en' => ['dashboard' => ['title' => 'Second']]]);
        $this->assertSame('Second', $translate->get('dashboard.title'));

    }

    public function testGetTranslations(): void
    {

        $translate = $this->translate();

        $this->assertSame([], $translate->getTranslations());

        $translate->get('dashboard.title');
        $translate->addTranslations(['es' => ['dashboard' => ['greeting' => 'Bienvenidos, {{name}}']]]);

        $this->assertSame([
            'en' => ['dashboard' => self::TRANSLATIONS['en']['dashboard']],
            'es' => ['dashboard' => ['greeting' => 'Bienvenidos, {{name}}']]
        ], $translate->getTranslations());

    }

    public function testSay(): void
    {

        $translate = $this->translate();

        $this->expectOutputString('Welcome back, <i>John</i>5');

        $translate->say('dashboard.greeting', ['name' => '<i>John</i>']);
        $translate->say('dashboard.count');

    }

    public function testSayEscaped(): void
    {

        $translate = $this->translate();

        $this->expectOutputString('&lt;b&gt;&lt;script&gt;&quot;&#039;&lt;/script&gt;&lt;/b&gt;5');

        $translate->sayEscaped('dashboard.html', ['name' => '<script>"\'</script>']);
        $translate->sayEscaped('dashboard.count');

    }

    public function testSayEscapedNonStringThrowsException(): void
    {
        $this->expectException(TranslationException::class);
        $this->translate()->sayEscaped('dashboard.menu');
    }

    public function testReplace(): void
    {

        $translate = $this->translate();

        $this->assertSame('Account homepage', $translate->replace('Account dashboard', ['dashboard' => 'homepage']));
        $this->assertSame('a 2 c', $translate->replace('a 1 c', [1 => 2]));

    }

    public function testReplaceAll(): void
    {

        $translate = $this->translate();

        $this->assertSame('** and **', $translate->replaceAll('bad and worse', ['bad', 'worse'], '**'));

    }

}
