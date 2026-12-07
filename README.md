## Translation

A PHP translation library utilizing multiple language storage options.

- [License](#license)
- [Author](#author)
- [Requirements](#requirements)
- [Installation](#installation)
- [Tests](#tests)
- [Usage](#usage)

## License

This project is open source and available under the [MIT License](LICENSE).

## Author

<img src="https://cdn1.onbayfront.com/bfm/brand/bfm-logo.svg" alt="Bayfront Media" width="250" />

- [Bayfront Media homepage](https://www.bayfrontmedia.com?utm_source=github&amp;utm_medium=direct)
- [Bayfront Media GitHub](https://github.com/bayfrontmedia)

## Requirements

* PHP `^8.4` (Tested up to `8.5`)
* PDO PHP extension (only required for the [PDO adapter](#storage-adapter))

## Installation

```shell
composer require bayfrontmedia/translation
```

## Tests

```shell
composer install
composer test
composer analyse
```

## Usage

**NOTE:** It is up to you to populate the translation data, no matter where it is stored.
This library simply reads the existing data from its source.

Translations are grouped by locale, then by ID. 
Each ID holds an array of translations which may be nested to any depth.

### Storage adapter

A `Bayfront\Translation\AdapterInterface` must be passed to the `Bayfront\Translation\Translate` constructor.
There are a variety of storage adapters available, each with their own required configuration.

Each adapter has the following methods:

- `read(string $locale, string $id): array`: Read the translations for a single ID in a locale.
- `readLocale(string $locale): array`: Read the translations for every ID in a locale, keyed by ID.

Both methods return an empty array if no translations exist, and may throw a `Bayfront\Translation\AdapterException`.

**Defined array**

The defined array adapter allows you to use a predefined array containing all of your translations.

```php
use Bayfront\Translation\Adapters\DefinedArray;

$adapter = new DefinedArray([
    'en' => [ // Locale
        'dashboard' => [ // ID
            'title' => 'Account dashboard',
            'greeting' => 'Welcome back, {{name}}'
        ]
    ]
]);
```

**Local**

The local adapter allows you to use local native PHP files containing all of your translation arrays.
The root path should be an absolute path.

```php
use Bayfront\Translation\Adapters\Local;

$adapter = new Local('/root_path');
```

The file structure from the root path should be:

```
/root_path
    /locale
        /id.php
```

For example, if the locale is set as `en`, the method `say('dashboard.greeting')` will search for the file `/root_path/en/dashboard.php`, and the array key `greeting`.

Example `dashboard.php`:

```php
<?php

return [
    'title' => 'Account dashboard',
    'greeting' => 'Welcome back, {{name}}'
];
```

Locales and IDs may only contain letters, numbers, underscores (`_`) and hyphens (`-`).
Any other value (such as one containing `/`, `\` or `..`) is treated as having no translations.
This ensures a locale or ID taken from user input cannot be used to load a file outside the root path.

Each file is only read when its ID is first used, so `readLocale` is not used by `Translate` with this adapter.

**PDO**

The PDO adapter allows you to use a `\PDO` instance for language retrieval from a database.

The table should contain a `locale`, `id` and `contents` column, 
with only one row existing for each `locale` and `id`.
The `contents` column should contain a JSON encoded array.

The PDO adapter will use a table named `translations` unless otherwise specified in the constructor.

> [!WARNING]
> The table name is inserted into SQL queries as-is, and is not escaped or validated.
> Never use a table name which comes from user input or any other untrusted source, as this would allow SQL injection.

```php
use Bayfront\Translation\Adapters\PDO;

$adapter = new PDO($dbh, 'table_name');
```

The table can be created using the `createTable` method, which will create the table only if it does not already exist.
This requires the database user to have permission to create tables, so it is recommended to only call this method once,
such as during installation, rather than on every request:

```php
use Bayfront\Translation\AdapterException;

try {
    $adapter->createTable();
} catch (AdapterException $e) {
    die($e->getMessage());
}
```

All translations for a locale are read with a single query the first time any ID in that locale is used,
and are then kept in memory for the lifetime of the adapter.

By default, a `Bayfront\Translation\AdapterException` is thrown if the database cannot be read, 
or if a row does not contain a valid JSON encoded array.
To ignore these errors and treat the affected translations as not existing, pass `false` as the third constructor argument:

```php
$adapter = new PDO($dbh, 'table_name', false);
```

The adapter does not change any attributes of the `\PDO` instance, and works with any PDO error mode.

### Start using Translation

Once your adapter has been created, it can be used with Translation. 
In addition, a string defining the locale should be passed to the constructor.

The last argument is `true` by default. 
When `true`, if a translation is not found and `$default = null`, the original string is returned. 
If `false`, a `Bayfront\Translation\TranslationException` is thrown.

```php
use Bayfront\Translation\Translate;

$translate = new Translate($adapter, 'en', true);
```

The translations for an ID are only read from the adapter the first time the ID is used for each locale, 
and are then kept in memory for the lifetime of the `Translate` instance.

### Public methods

- [getLocale](#getlocale)
- [setLocale](#setlocale)
- [getTranslations](#gettranslations)
- [addTranslations](#addtranslations)
- [get](#get)
- [say](#say)
- [sayEscaped](#sayescaped)

## getLocale

**Description:**

Get locale.

**Parameters:**

- None

**Returns:**

- (string)

**Example:**

```php
echo $translate->getLocale();
```

## setLocale

**Description:**

Set locale.

**Parameters:**

- `$locale` (string)

**Returns:**

- (static)

**Example:**

```php
$translate->setLocale('es');
```

## getTranslations

**Description:**

Return array of all known translations, keyed by locale, then ID.

Translations are only "known" once their ID has been used, or they have been added via the [addTranslations](#addtranslations) method.

**Parameters:**

- None

**Returns:**

- (array)

**Example:**

```php
$translations = $translate->getTranslations();
```

## addTranslations

**Description:**

Add translations to the known translations.

Added translations take precedence over translations read from the adapter, and are not saved to the adapter.

**Parameters:**

- `$translations` (array): Translations keyed by locale, then ID

**Returns:**

- (static)

**Example:**

```php
$translate->addTranslations([
    'en' => [ // Locale
        'dashboard' => [ // ID
            'title' => 'New account dashboard'
        ]
    ],
    'es' => [
        'dashboard' => [
            'greeting' => 'Bienvenidos, {{name}}'
        ]
    ]
]);
```

## get

**Description:**

Return the translation for a given string.

The string format is: `id.key`. 
Keys are in array dot notation, so they can be as deeply nested as needed.

Replacement variables should be surrounded by `{{ }}` in the translation, 
and are only replaced when the translation (or `$default`) is a string.

If a translation is not found and `$default = null`, either the original string is returned, or a `TranslationException` is thrown, depending on the setting chosen in the constructor.

**Parameters:**

- `$string` (string)
- `$replacements = []` (array): Replacement values (string, int, float or `Stringable`), keyed by variable name
- `$default = null` (mixed): Default value to return if translation is not found

**Returns:**

- (mixed)

**Throws:**

- `Bayfront\Translation\AdapterException`
- `Bayfront\Translation\TranslationException`

**Example:**

```php
$title = $translate->get('dashboard.title');

// Example with replacements

$greeting = $translate->get('dashboard.greeting', [
    'name' => 'John'
]);
```

## say

**Description:**

Echos the translation for a given string.

The translation is output as-is. 
When it may contain user input (including replacements), use [sayEscaped](#sayescaped) instead to protect against cross-site scripting (XSS).

**Parameters:**

- `$string` (string)
- `$replacements = []` (array): Replacement values (string, int, float or `Stringable`), keyed by variable name
- `$default = null` (mixed): Default value to return if translation is not found

**Returns:**

- (void)

**Throws:**

- `Bayfront\Translation\AdapterException`
- `Bayfront\Translation\TranslationException`: If the translation is not found, or cannot be output as a string

**Example:**

```php
$translate->say('dashboard.title');
```

## sayEscaped

**Description:**

Echos the translation for a given string, escaped for use in HTML.

The entire translation is escaped after replacements are made, so any HTML within the translation itself is escaped as well.

**Parameters:**

- `$string` (string)
- `$replacements = []` (array): Replacement values (string, int, float or `Stringable`), keyed by variable name
- `$default = null` (mixed): Default value to return if translation is not found

**Returns:**

- (void)

**Throws:**

- `Bayfront\Translation\AdapterException`
- `Bayfront\Translation\TranslationException`: If the translation is not found, or cannot be output as a string

**Example:**

```php
$translate->sayEscaped('dashboard.greeting', [
    'name' => $user_input
]);
```
