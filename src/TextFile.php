<?php

declare(strict_types=1);

namespace Rumenx\PhpLangid;

use DirectoryIterator;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use UnexpectedValueException;

/**
 * Reads text files and strips markup. PDF and other binary files are rejected.
 *
 * @internal
 */
final class TextFile
{
    /** @var list<string> */
    private const TEXT_EXTENSIONS = [
        'txt', 'md', 'markdown', 'html', 'htm', 'xhtml', 'xml', 'csv', 'json', 'rst', 'log', 'text',
    ];

    /** @var list<string> */
    private const BINARY_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'rtf', 'odt', 'ppt', 'pptx', 'xls', 'xlsx',
    ];

    /** @var list<string> */
    private const MARKUP_NEEDLES = [
        '<html', '<body', '<head', '<div', '<p>', '<p ', '<br', '<span', '</p', '</div',
        '<!doctype', '<?xml', '<script', '<style',
    ];

    public function read(string $path, int $maxBytes): string
    {
        $this->assertPath($path);
        if (!file_exists($path)) {
            throw new LangidException('File not found: ' . $path, LangidException::FILE_NOT_FOUND);
        }
        if (is_dir($path)) {
            throw new LangidException('Expected a file: ' . $path, LangidException::NOT_A_FILE);
        }
        if (!is_file($path) || !is_readable($path)) {
            throw new LangidException('File cannot be read: ' . $path, LangidException::UNREADABLE);
        }
        $size = filesize($path);
        if ($size === false) {
            throw new LangidException('File cannot be read: ' . $path, LangidException::UNREADABLE);
        }
        if ($size > $maxBytes) {
            throw new LangidException(
                'File is ' . $size . ' bytes; the limit is ' . $maxBytes . '.',
                LangidException::FILE_TOO_LARGE,
            );
        }
        $bytes = file_get_contents($path);
        if ($bytes === false) {
            throw new LangidException('File cannot be read: ' . $path, LangidException::UNREADABLE);
        }
        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));

        return $this->prepareString($this->decode($bytes), $extension);
    }

    public function prepareString(string $text, ?string $extension): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw new LangidException('Text is not valid UTF-8.', LangidException::INVALID_ENCODING);
        }
        if (str_starts_with($text, '%PDF') || str_contains($text, "\0")) {
            throw new LangidException(
                'The file is binary. Extract the text before detecting its language.',
                LangidException::BINARY_DOCUMENT,
            );
        }
        if ($this->looksLikeMarkup($text, $extension)) {
            return $this->stripMarkup($text);
        }

        return $text;
    }

    /**
     * @return list<string>
     */
    public function collect(string $directory, bool $recursive, int $maxFiles): array
    {
        $this->assertPath($directory);
        if (!file_exists($directory)) {
            throw new LangidException('Directory not found: ' . $directory, LangidException::FILE_NOT_FOUND);
        }
        if (!is_dir($directory)) {
            throw new LangidException('Expected a directory: ' . $directory, LangidException::NOT_A_DIRECTORY);
        }
        if (!is_readable($directory)) {
            throw new LangidException('Directory cannot be read: ' . $directory, LangidException::UNREADABLE);
        }

        try {
            $paths = $recursive ? $this->collectRecursive($directory) : $this->collectFlat($directory);
        } catch (UnexpectedValueException $exception) {
            throw new LangidException(
                'Directory cannot be read: ' . $directory,
                LangidException::UNREADABLE,
                $exception,
            );
        }
        sort($paths, SORT_STRING);
        if (count($paths) > $maxFiles) {
            throw new LangidException(
                'The directory has more than ' . $maxFiles . ' files.',
                LangidException::TOO_MANY_FILES,
            );
        }

        return $paths;
    }

    public function extensionKind(string $path): string
    {
        $name = basename($path);
        if (str_starts_with($name, '.')) {
            return 'skip';
        }
        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        if (in_array($extension, self::BINARY_EXTENSIONS, true)) {
            return 'binary';
        }
        if (in_array($extension, self::TEXT_EXTENSIONS, true)) {
            return 'text';
        }

        return 'skip';
    }

    /**
     * @return list<string>
     */
    private function collectFlat(string $directory): array
    {
        $paths = [];
        foreach (new DirectoryIterator($directory) as $file) {
            if ($file->isDot() || !$file->isFile() || $file->isLink()) {
                continue;
            }
            $paths[] = $file->getPathname();
        }

        return $paths;
    }

    /**
     * @return list<string>
     */
    private function collectRecursive(string $directory): array
    {
        $paths = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        );
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile() || $file->isLink()) {
                continue;
            }
            $paths[] = $file->getPathname();
        }

        return $paths;
    }

    private function assertPath(string $path): void
    {
        if ($path === '' || str_contains($path, "\0")) {
            throw new LangidException('The path is empty or contains a NUL byte.', LangidException::INVALID_PATH);
        }
    }

    private function decode(string $bytes): string
    {
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        } elseif (str_starts_with($bytes, "\xFF\xFE")) {
            return $this->decodeUtf16(substr($bytes, 2), 'UTF-16LE');
        } elseif (str_starts_with($bytes, "\xFE\xFF")) {
            return $this->decodeUtf16(substr($bytes, 2), 'UTF-16BE');
        }
        if (str_starts_with($bytes, '%PDF') || str_contains($bytes, "\0")) {
            throw new LangidException(
                'The file is binary. Extract the text before detecting its language.',
                LangidException::BINARY_DOCUMENT,
            );
        }
        if (!mb_check_encoding($bytes, 'UTF-8')) {
            throw new LangidException('Text is not valid UTF-8.', LangidException::INVALID_ENCODING);
        }

        return $bytes;
    }

    private function decodeUtf16(string $bytes, string $encoding): string
    {
        $text = mb_convert_encoding($bytes, 'UTF-8', $encoding);
        if (!is_string($text) || !mb_check_encoding($text, 'UTF-8')) {
            throw new LangidException('Text is not valid UTF-8.', LangidException::INVALID_ENCODING);
        }

        return $text;
    }

    private function looksLikeMarkup(string $text, ?string $extension): bool
    {
        if ($extension !== null && in_array($extension, ['html', 'htm', 'xhtml', 'xml'], true)) {
            return true;
        }
        $limit = min(strlen($text), 20000);
        for ($index = 0; $index < $limit; $index++) {
            if ($text[$index] !== '<') {
                continue;
            }
            foreach (self::MARKUP_NEEDLES as $needle) {
                if ($this->startsWithIgnoreCase($text, $index, $needle)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function stripMarkup(string $text): string
    {
        $out = '';
        $length = strlen($text);
        $index = 0;
        while ($index < $length) {
            $char = $text[$index];
            if ($char === '<') {
                if ($this->startsWithIgnoreCase($text, $index, '<!--')) {
                    $end = strpos($text, '-->', $index);
                    if ($end === false) {
                        break;
                    }
                    $index = $end + 3;
                    $out .= ' ';
                    continue;
                }
                if ($this->startsWithIgnoreCase($text, $index, '<![CDATA[')) {
                    $end = strpos($text, ']]>', $index);
                    if ($end === false) {
                        break;
                    }
                    $out .= substr($text, $index + 9, $end - ($index + 9));
                    $index = $end + 3;
                    continue;
                }
                $end = strpos($text, '>', $index);
                if ($end === false) {
                    $out .= substr($text, $index);
                    break;
                }
                $name = $this->tagName(substr($text, $index + 1, $end - $index - 1));
                if ($name === 'script' || $name === 'style' || $name === 'noscript') {
                    $closing = $this->findClosing($text, $end + 1, $name);
                    $index = $closing ?? $length;
                    $out .= ' ';
                    continue;
                }
                $out .= ' ';
                $index = $end + 1;
                continue;
            }
            if ($char === '&') {
                $entity = $this->tryEntity($text, $index);
                if ($entity === null) {
                    $out .= '&';
                    $index++;
                    continue;
                }
                $out .= $entity[0];
                $index = $entity[1];
                continue;
            }
            $out .= $char;
            $index++;
        }

        return $out;
    }

    private function tagName(string $body): string
    {
        $index = 0;
        $length = strlen($body);
        if ($index < $length && $body[$index] === '/') {
            $index++;
        }
        while ($index < $length && ($body[$index] === ' ' || $body[$index] === "\n" || $body[$index] === "\r" || $body[$index] === "\t")) {
            $index++;
        }
        $name = '';
        while ($index < $length) {
            $code = ord($body[$index]);
            if ($code >= 65 && $code <= 90) {
                $name .= chr($code + 32);
                $index++;
                continue;
            }
            if ($code >= 97 && $code <= 122) {
                $name .= chr($code);
                $index++;
                continue;
            }
            break;
        }

        return $name;
    }

    private function findClosing(string $text, int $from, string $name): ?int
    {
        $length = strlen($text);
        $needle = '</' . $name;
        for ($index = $from; $index < $length; $index++) {
            if ($text[$index] !== '<' || !$this->startsWithIgnoreCase($text, $index, $needle)) {
                continue;
            }
            $end = strpos($text, '>', $index);
            if ($end === false) {
                return $length;
            }

            return $end + 1;
        }

        return null;
    }

    /**
     * @return array{0: string, 1: int}|null
     */
    private function tryEntity(string $text, int $start): ?array
    {
        $end = strpos($text, ';', $start);
        if ($end === false || $end - $start > 32) {
            return null;
        }
        $body = substr($text, $start + 1, $end - $start - 1);
        if ($body === '') {
            return null;
        }
        if ($body[0] === '#') {
            $codepoint = $this->numericEntity($body);
            if ($codepoint === null) {
                return null;
            }
            $char = $this->entityChar($codepoint);
            if ($char === null) {
                return null;
            }

            return [$char, $end + 1];
        }
        $named = [
            'amp' => '&',
            'lt' => '<',
            'gt' => '>',
            'quot' => '"',
            'apos' => "'",
            'nbsp' => ' ',
        ];
        if (!isset($named[$body])) {
            return null;
        }

        return [$named[$body], $end + 1];
    }

    private function numericEntity(string $body): ?int
    {
        if (strlen($body) > 1 && ($body[1] === 'x' || $body[1] === 'X')) {
            $digits = substr($body, 2);
            if ($digits === '' || !ctype_xdigit($digits)) {
                return null;
            }

            return (int) hexdec($digits);
        }
        $digits = substr($body, 1);
        if ($digits === '' || !ctype_digit($digits)) {
            return null;
        }

        return (int) $digits;
    }

    private function entityChar(int $codepoint): ?string
    {
        if ($codepoint < 0 || $codepoint > 0x10FFFF || ($codepoint >= 0xD800 && $codepoint <= 0xDFFF)) {
            return null;
        }
        if ($codepoint < 32 || $codepoint === 0x7F || $codepoint === 0xA0) {
            return ' ';
        }
        $char = mb_chr($codepoint, 'UTF-8');

        return is_string($char) ? $char : null;
    }

    private function startsWithIgnoreCase(string $text, int $offset, string $needle): bool
    {
        $length = strlen($needle);
        if ($offset + $length > strlen($text)) {
            return false;
        }
        for ($index = 0; $index < $length; $index++) {
            $left = ord($text[$offset + $index]);
            $right = ord($needle[$index]);
            if ($left >= 65 && $left <= 90) {
                $left += 32;
            }
            if ($right >= 65 && $right <= 90) {
                $right += 32;
            }
            if ($left !== $right) {
                return false;
            }
        }

        return true;
    }
}
