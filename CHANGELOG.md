# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

- `Added` for new features.
- `Changed` for changes in existing functionality.
- `Deprecated` for soon-to-be removed features.
- `Removed` for now removed features.
- `Fixed` for any bug fixes.
- `Security` in case of vulnerabilities

## [3.0.0] - 2026.12.06

### Added

- Added `readLocale()` method to `AdapterInterface` and all adapters.
- Added `createTable()` method to the `PDO` adapter.
- Added `$throw_exceptions` constructor parameter to the `PDO` adapter.
- Added `sayEscaped()` method, which escapes the translation for use in HTML.
- Added PHPUnit tests, PHPStan analysis and a GitHub Actions workflow.

### Changed

- Updated minimum PHP version to `8.4`.
- `ext-pdo` is now suggested instead of required, as it is only needed by the `PDO` adapter.
- Removed dependency on `bayfrontmedia/php-array-helpers`.
- The `PDO` adapter no longer creates the table in its constructor. Use `createTable()` instead.
- The `PDO` adapter reads all translations for a locale with a single query, and keeps them in memory.
- The `PDO` adapter no longer changes the error mode of the `\PDO` instance.
- The `PDO` adapter throws an `AdapterException` when the database cannot be read or contains invalid JSON,
unless `$throw_exceptions` is `false`.
- The `PDO` adapter table is now created with a primary key and portable column types,
so it also works with SQLite and PostgreSQL.
- The `Local` adapter root path is now required, and is no longer forced to begin with `/`.
- The `Local` adapter only reads locales and IDs containing letters, numbers, underscores and hyphens.
- The `DefinedArray` and `Local` adapters are now `readonly` classes.
- Translations read from an adapter are no longer copied in memory unless translations have been added for the same ID.
- `say()` throws a `TranslationException` when the translation cannot be output as a string.
- A string without an ID (no `.`) is treated as a translation which is not found,
returning the original string or throwing a `TranslationException` instead of returning `null`.
- `setLocale()` and `addTranslations()` return `static`.

### Removed

- Removed `replace()` and `replaceAll()` methods.

### Fixed

- Fixed bug where translations were read from the adapter on every call to `get()` instead of only once per ID.
- Fixed bug where an ID with the same name as a locale was not read from the adapter.
- Fixed bug where a replacement value containing a variable could be replaced by a later replacement.

### Security

- Fixed path traversal in the `Local` adapter, where a locale or ID containing `..` or `/` could
be used to `require` a PHP file outside the root path.

## [2.0.1] - 2024.12.23

### Added

- Tested up to PHP v8.4.
- Updated GitHub issue templates.

## [2.0.0] - 2023.01.26

### Added

- Added support for PHP 8.

## [1.1.1] - 2022.10.11

### Fixed

- Fixed bug where added translations were not being read by the `get` method.

## [1.1.0] - 2020.11.03

### Added

- Added ability for translations to throw a `TranslationException` if not existing.

## [1.0.3] - 2020.09.15

### Changed

- Updated default PDO adapter table name from "languages" to "translations".

## [1.0.2] - 2020.09.14

### Fixed

- Updated requirements in `README.md` and `composer.json`.

## [1.0.1] - 2020.09.13

### Fixed

- Updated PDO adapter from referencing `$this->pdo` from within the constructor, 
as it can return `NULL` under certain circumstances.

## [1.0.0] - 2020.09.12

### Added

- Initial release.