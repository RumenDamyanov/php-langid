<?php

declare(strict_types=1);

namespace Rumenx\PhpLangid;

/**
 * Loads the shared trigram profiles and case-fold table.
 *
 * @internal
 */
final class Profiles
{
    /** @var list<Profile>|null */
    private static ?array $profiles = null;

    /** @var array<int, int>|null */
    private static ?array $casefold = null;

    /**
     * @return list<Profile>
     */
    public static function all(): array
    {
        if (self::$profiles === null) {
            self::$profiles = self::readProfiles(dirname(__DIR__) . '/data/profiles.txt');
        }

        return self::$profiles;
    }

    /**
     * @return array<int, int>
     */
    public static function casefold(): array
    {
        if (self::$casefold === null) {
            self::$casefold = self::readCasefold(dirname(__DIR__) . '/data/casefold.tsv');
        }

        return self::$casefold;
    }

    /**
     * @return list<Profile>
     */
    private static function readProfiles(string $path): array
    {
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new LangidException('Language profiles could not be read.', LangidException::UNREADABLE);
        }

        $profiles = [];
        foreach ($lines as $line) {
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $parts = explode('|', $line);
            $trigrams = array_slice($parts, 3);
            $ranks = [];
            foreach ($trigrams as $index => $trigram) {
                $ranks[$trigram] = $index;
            }
            $profiles[] = new Profile($parts[0], $parts[1], $parts[2], $trigrams, $ranks);
        }

        return $profiles;
    }

    /**
     * @return array<int, int>
     */
    private static function readCasefold(string $path): array
    {
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new LangidException('The case-fold table could not be read.', LangidException::UNREADABLE);
        }

        $map = [];
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            $parts = explode("\t", $line);
            $map[(int) hexdec($parts[0])] = (int) hexdec($parts[1]);
        }

        return $map;
    }
}
