<?php

declare(strict_types=1);

namespace Rumenx\PhpLangid\Tests;

use JsonException;
use RuntimeException;

final class Samples
{
    /** @var array<string, mixed>|null */
    private static ?array $data = null;

    /**
     * @return array<string, string>
     */
    public static function texts(): array
    {
        $data = self::load();
        /** @var array<string, string> $paragraphs */
        $paragraphs = $data['paragraphs'];
        $quote = $paragraphs['en'] . ' ' . $data['quote_fr'];
        $half = $paragraphs['en'] . "\n" . $paragraphs['fr'];
        $four = $paragraphs['en'] . "\n" . $paragraphs['fr'] . "\n" . $paragraphs['de'] . "\n" . $paragraphs['sv'];

        return $paragraphs + [
            'quote' => $quote,
            'half' => $half,
            'four' => $four,
        ];
    }

    /**
     * @return array<string, list<array{0: string, 1: int}>>
     */
    public static function basis(): array
    {
        /** @var array<string, list<array{0: string, 1: int}>> $basis */
        $basis = self::load()['basis'];

        return $basis;
    }

    /**
     * @return array<string, bool>
     */
    public static function decisive(): array
    {
        /** @var array<string, bool> $decisive */
        $decisive = self::load()['decisive'];

        return $decisive;
    }

    /**
     * @return array<string, mixed>
     */
    private static function load(): array
    {
        if (self::$data !== null) {
            return self::$data;
        }
        try {
            $decoded = json_decode(
                (string) file_get_contents(__DIR__ . '/fixtures/samples.json'),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $exception) {
            throw new RuntimeException('Sample fixtures are unreadable.', 0, $exception);
        }
        if (!is_array($decoded)) {
            throw new RuntimeException('Sample fixtures are unreadable.');
        }
        self::$data = $decoded;

        return self::$data;
    }

    public static function removeTree(string $directory): bool
    {
        $items = scandir($directory);
        if ($items === false) {
            return false;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $directory . '/' . $item;
            if (is_link($path) || is_file($path)) {
                unlink($path);
                continue;
            }
            self::removeTree($path);
        }

        return rmdir($directory);
    }
}
