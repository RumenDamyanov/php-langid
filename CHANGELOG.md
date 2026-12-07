# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.2.0] - 2026-12-07

### Changed

- Require PHP 8.4 or newer. PHP 8.3 stays on the previous release while upstream still ships security fixes, until 31 December 2027.
- CI tests PHP 8.4, 8.5, and 8.6. Coverage is collected on 8.4.
- Test with Pest 5 and PHPUnit 13.

## [0.1.0] - 2026-12-04

### Added

- Identify the main language of a text, or return a share distribution when the lead is inside the configured margin.
- Ranked character-trigram scoring for 52 languages, shared with `rumenx-langid`.
- `IndexMode` and `ShareScale` for language-first, share-first, and rank-ordered results.
- `detect`, `detectFile`, `detectPaths`, and `detectDirectory`.
- HTML and XML stripping, UTF-8 and UTF-16 BOM input, and a binary-file error for PDF and Office documents.
