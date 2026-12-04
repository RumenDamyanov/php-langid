# Contributing to php-langid

Thanks for helping with php-langid.

## Setup

1. Fork the repository.
2. Clone your fork.
3. Install dependencies with `composer install`.
4. Create a branch for the change.

## Tests and checks

```bash
composer test
composer analyze
composer style
composer quality
```

`composer quality` runs the tests, PHPStan, and the coding-standard check. The Rust crate in the same family must keep the same default thresholds and the same results on `tests/fixtures/samples.json`.

## Profiles

The files in `data/` are ranked trigram profiles built from public-domain UDHR translations. In the packages workspace, regenerate them with `langid/tools/build_profiles.py` and copy the result into both the PHP package and the Rust crate.

## Pull requests

- Add tests for new behavior.
- Update the README and the wiki pages when the public API changes.
- Use a conventional commit such as `feat:`, `fix:`, `test:`, or `docs:`.

## Issues

Use the [GitHub issue tracker](https://github.com/RumenDamyanov/php-langid/issues). Include the PHP version and a short sample that shows the result you expected.

## Code of Conduct

Be respectful and inclusive. See [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md).
