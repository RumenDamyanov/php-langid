# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - 2026-12-04

### Added

- Identify the main language of a text, or return a share distribution when the lead is inside the configured margin.
- Ranked character-trigram scoring for 52 languages, shared with `rumenx-langid`.
- `IndexMode` and `ShareScale` for language-first, share-first, and rank-ordered results.
- `detect`, `detectFile`, `detectPaths`, and `detectDirectory`.
- HTML and XML stripping, UTF-8 and UTF-16 BOM input, and a binary-file error for PDF and Office documents.
