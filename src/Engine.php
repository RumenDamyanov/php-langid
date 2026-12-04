<?php

declare(strict_types=1);

namespace Rumenx\PhpLangid;

/**
 * Cavnar & Trenkle ranked-trigram distance, summed over sentence chunks.
 *
 * The constants match langid/tools/build_profiles.py and the Rust crate.
 *
 * @internal
 */
final class Engine
{
    private const PROFILE_SIZE = 300;

    private const DISTANCE_CEILING = 300;

    private const MIN_TRIGRAMS = 8;

    private const WINNER_GAP_NUM = 5;

    private const WINNER_GAP_DEN = 100;

    private const SPLIT_BAND_NUM = 5;

    private const SPLIT_BAND_DEN = 100;

    /** @var array<string, int> */
    private const PRIORITY = [
        'Latin' => 0,
        'Cyrillic' => 1,
        'Greek' => 2,
        'Arabic' => 3,
        'Hebrew' => 4,
        'Devanagari' => 5,
        'Bengali' => 6,
        'Thai' => 7,
        'Han' => 8,
        'Japanese' => 9,
        'Hangul' => 10,
        'Georgian' => 11,
        'Armenian' => 12,
    ];

    /**
     * @param array<int, int> $casefold
     */
    public function __construct(private readonly array $casefold)
    {
    }

    /**
     * @param list<Profile> $profiles
     * @return array{decisive: bool, rows: list<array{0: string, 1: int}>}
     */
    public function analyze(string $text, DetectorConfig $config, array $profiles): array
    {
        $words = $this->tokenize($text);
        $letters = 0;
        foreach ($words as $word) {
            $letters += mb_strlen($word[0], 'UTF-8');
        }
        if ($letters < $config->minLetters()) {
            throw new LangidException(
                'The text has ' . $letters . ' letters; at least ' . $config->minLetters() . ' are required.',
                LangidException::TEXT_TOO_SHORT,
            );
        }

        $byScript = [];
        foreach ($profiles as $profile) {
            $byScript[$profile->script][] = $profile;
        }

        $counts = [];
        foreach ($this->chunkWords($words, $config) as $chunk) {
            $script = $this->majorityScript($chunk);
            if ($script === null || !isset($byScript[$script])) {
                continue;
            }
            $sample = $this->ranked($this->trigramCounts($chunk));
            if (count($sample) < self::MIN_TRIGRAMS) {
                continue;
            }
            $candidates = [];
            foreach ($byScript[$script] as $profile) {
                $candidates[] = [$this->distance($sample, $profile->ranks), $profile->code];
            }
            usort(
                $candidates,
                static function (array $left, array $right): int {
                    if ($left[0] !== $right[0]) {
                        return $left[0] <=> $right[0];
                    }

                    return $left[1] <=> $right[1];
                },
            );
            $chunkLetters = 0;
            foreach ($chunk as $word) {
                $chunkLetters += mb_strlen($word[0], 'UTF-8');
            }
            $bestDistance = $candidates[0][0];
            $bestCode = $candidates[0][1];
            $sole = count($candidates) === 1
                || ($candidates[1][0] - $bestDistance) * self::WINNER_GAP_DEN
                    >= $candidates[1][0] * self::WINNER_GAP_NUM;
            if ($sole) {
                $counts[$bestCode] = ($counts[$bestCode] ?? 0) + $chunkLetters;
                continue;
            }
            $band = [];
            foreach ($candidates as $candidate) {
                if ($candidate[0] * self::SPLIT_BAND_DEN <= $bestDistance * (self::SPLIT_BAND_DEN + self::SPLIT_BAND_NUM)) {
                    $band[] = $candidate;
                }
            }
            $weights = [];
            foreach ($band as $candidate) {
                $weights[] = intdiv(1000000, $candidate[0] + 1);
            }
            $shares = $this->allocate($chunkLetters, $weights);
            foreach ($shares as $index => $share) {
                $code = $band[$index][1];
                $counts[$code] = ($counts[$code] ?? 0) + $share;
            }
        }

        if (array_sum($counts) === 0) {
            throw new LangidException(
                'The text has no classifiable letters in the selected languages.',
                LangidException::NO_CLASSIFIABLE_TEXT,
            );
        }

        return $this->decide($this->apportion($counts, 10000), $config);
    }

    /**
     * @param array<string, int> $counts
     * @return list<array{0: string, 1: int}>
     */
    public function apportion(array $counts, int $target): array
    {
        $total = array_sum($counts);
        if ($total <= 0) {
            return [];
        }
        $rows = [];
        foreach ($counts as $code => $count) {
            if ($count <= 0) {
                continue;
            }
            $exact = $count * $target;
            $rows[] = [(string) $code, intdiv($exact, $total), $exact % $total];
        }
        $shortfall = $target - array_sum(array_map(static fn (array $row): int => $row[1], $rows));
        usort(
            $rows,
            static function (array $left, array $right): int {
                if ($left[2] !== $right[2]) {
                    return $right[2] <=> $left[2];
                }

                return $left[0] <=> $right[0];
            },
        );
        $adjusted = [];
        foreach ($rows as $index => $row) {
            $points = $row[1];
            if ($index < $shortfall) {
                $points++;
            }
            $adjusted[] = [$row[0], $points, $row[2]];
        }
        usort(
            $adjusted,
            static function (array $left, array $right): int {
                if ($left[1] !== $right[1]) {
                    return $right[1] <=> $left[1];
                }

                return $left[0] <=> $right[0];
            },
        );
        $out = [];
        foreach ($adjusted as $row) {
            $out[] = [$row[0], $row[1]];
        }

        return $out;
    }

    /**
     * @param list<array{0: string, 1: int}> $rows
     * @return array{decisive: bool, rows: list<array{0: string, 1: int}>}
     */
    private function decide(array $rows, DetectorConfig $config): array
    {
        $kept = [];
        foreach ($rows as $row) {
            if ($row[1] >= $config->noiseFloor()) {
                $kept[] = $row;
            }
        }
        if ($kept === []) {
            $kept = array_slice($rows, 0, 1);
        }
        $counts = [];
        foreach ($kept as $row) {
            $counts[$row[0]] = $row[1];
        }
        $renormalized = $this->apportion($counts, 10000);
        $top = $renormalized[0][1];
        $second = $renormalized[1][1] ?? 0;
        $decisive = $top >= $config->minShare() && ($top - $second) >= $config->minMargin();

        return ['decisive' => $decisive, 'rows' => $renormalized];
    }

    /**
     * @param list<string> $sample
     * @param array<string, int> $ranks
     */
    private function distance(array $sample, array $ranks): int
    {
        $total = 0;
        foreach ($sample as $index => $trigram) {
            if (isset($ranks[$trigram])) {
                $total += abs($index - $ranks[$trigram]);
            } else {
                $total += self::DISTANCE_CEILING;
            }
        }

        return $total;
    }

    /**
     * @param array<string, int> $counts
     * @return list<string>
     */
    private function ranked(array $counts): array
    {
        $items = [];
        foreach ($counts as $trigram => $count) {
            $items[] = [(string) $trigram, $count];
        }
        usort(
            $items,
            static function (array $left, array $right): int {
                if ($left[1] !== $right[1]) {
                    return $right[1] <=> $left[1];
                }

                return $left[0] <=> $right[0];
            },
        );
        $ranked = [];
        foreach (array_slice($items, 0, self::PROFILE_SIZE) as $item) {
            $ranked[] = $item[0];
        }

        return $ranked;
    }

    /**
     * @param list<array{0: string, 1: bool}> $words
     * @return array<string, int>
     */
    private function trigramCounts(array $words): array
    {
        $counts = [];
        foreach ($words as $word) {
            if ($word[0] === '') {
                continue;
            }
            $padded = '_' . $word[0] . '_';
            $length = mb_strlen($padded, 'UTF-8');
            for ($index = 0; $index <= $length - 3; $index++) {
                $trigram = mb_substr($padded, $index, 3, 'UTF-8');
                $counts[$trigram] = ($counts[$trigram] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * @param list<array{0: string, 1: bool}> $words
     * @return list<list<array{0: string, 1: bool}>>
     */
    private function chunkWords(array $words, DetectorConfig $config): array
    {
        $words = $this->splitLongWords($words, $config->chunkChars());
        $chunks = [];
        $current = [];
        $letters = 0;
        foreach ($words as $word) {
            $current[] = $word;
            $letters += mb_strlen($word[0], 'UTF-8');
            if (($word[1] && $letters >= $config->minChunkLetters()) || $letters >= $config->chunkChars()) {
                $chunks[] = $current;
                $current = [];
                $letters = 0;
            }
        }
        if ($current !== []) {
            $extra = 0;
            foreach ($current as $word) {
                $extra += mb_strlen($word[0], 'UTF-8');
            }
            if ($chunks !== [] && $extra < $config->minChunkLetters()) {
                $last = count($chunks) - 1;
                foreach ($current as $word) {
                    $chunks[$last][] = $word;
                }
            } else {
                $chunks[] = $current;
            }
        }

        return $chunks;
    }

    /**
     * @param list<array{0: string, 1: bool}> $words
     * @return list<array{0: string, 1: bool}>
     */
    private function splitLongWords(array $words, int $chunkChars): array
    {
        $pieces = [];
        foreach ($words as $word) {
            $length = mb_strlen($word[0], 'UTF-8');
            if ($length <= $chunkChars) {
                $pieces[] = $word;
                continue;
            }
            $start = 0;
            while ($start < $length) {
                $piece = mb_substr($word[0], $start, $chunkChars, 'UTF-8');
                $start += $chunkChars;
                $pieces[] = [$piece, $word[1] && $start >= $length];
            }
        }

        return $pieces;
    }

    /**
     * @param list<array{0: string, 1: bool}> $words
     */
    private function majorityScript(array $words): ?string
    {
        $counts = [];
        foreach ($words as $word) {
            $length = mb_strlen($word[0], 'UTF-8');
            for ($index = 0; $index < $length; $index++) {
                $cp = mb_ord(mb_substr($word[0], $index, 1, 'UTF-8'), 'UTF-8');
                if (!is_int($cp)) {
                    continue;
                }
                $script = $this->scriptOf($cp);
                if ($script === null) {
                    continue;
                }
                if ($script === 'Hiragana' || $script === 'Katakana') {
                    $key = 'Kana';
                } elseif ($script === 'Hangul') {
                    $key = 'Hangul';
                } elseif ($script === 'Han') {
                    $key = 'Han';
                } else {
                    $key = $script;
                }
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }
        if ($counts === []) {
            return null;
        }
        $hangul = $counts['Hangul'] ?? 0;
        $han = $counts['Han'] ?? 0;
        $kana = $counts['Kana'] ?? 0;
        $latin = $counts['Latin'] ?? 0;
        if ($hangul && $hangul >= $han && $hangul >= $kana) {
            return 'Hangul';
        }
        if ($kana && $kana + $han >= $latin) {
            return 'Japanese';
        }
        if ($han && $han >= $latin && $kana === 0 && $hangul === 0) {
            return 'Han';
        }
        $plain = $counts;
        unset($plain['Kana']);
        if ($kana) {
            $plain['Japanese'] = ($plain['Japanese'] ?? 0) + $kana;
        }
        $items = [];
        foreach ($plain as $script => $count) {
            $items[] = [(string) $script, $count];
        }
        usort(
            $items,
            function (array $left, array $right): int {
                if ($left[1] !== $right[1]) {
                    return $right[1] <=> $left[1];
                }

                return $this->priority($left[0]) <=> $this->priority($right[0]);
            },
        );

        return $items[0][0];
    }

    private function priority(string $script): int
    {
        return self::PRIORITY[$script] ?? 99;
    }

    /**
     * @param list<int> $weights
     * @return list<int>
     */
    private function allocate(int $total, array $weights): array
    {
        $zeros = array_fill(0, count($weights), 0);
        if ($total <= 0 || $weights === []) {
            return $zeros;
        }
        $weightSum = array_sum($weights);
        if ($weightSum <= 0) {
            return $zeros;
        }
        $points = [];
        $raw = [];
        foreach ($weights as $weight) {
            $exact = $total * $weight;
            $points[] = intdiv($exact, $weightSum);
            $raw[] = $exact % $weightSum;
        }
        $shortfall = $total - array_sum($points);
        $order = array_keys($weights);
        usort(
            $order,
            static function (int $left, int $right) use ($raw): int {
                if ($raw[$left] !== $raw[$right]) {
                    return $raw[$right] <=> $raw[$left];
                }

                return $left <=> $right;
            },
        );
        for ($index = 0; $index < $shortfall; $index++) {
            $points[$order[$index]]++;
        }

        return array_values($points);
    }

    /**
     * @return list<array{0: string, 1: bool}>
     */
    private function tokenize(string $text): array
    {
        $folded = $this->fold($text);
        $words = [];
        $current = '';
        $sentence = false;
        foreach (mb_str_split($folded, 1, 'UTF-8') as $ch) {
            $cp = mb_ord($ch, 'UTF-8');
            if (!is_int($cp)) {
                continue;
            }
            if ($this->scriptOf($cp) !== null || ($current !== '' && $this->isMark($cp))) {
                $current .= $ch;
                continue;
            }
            if ($current !== '') {
                if ($this->isSentenceEnd($ch)) {
                    $sentence = true;
                }
                $words[] = [$current, $sentence];
                $current = '';
                $sentence = false;
                continue;
            }
            $sentence = $this->isSentenceEnd($ch);
        }
        if ($current !== '') {
            $words[] = [$current, $sentence];
        }

        return $words;
    }

    private function fold(string $text): string
    {
        $normalized = \Normalizer::normalize($text, \Normalizer::FORM_C);
        if (!is_string($normalized)) {
            throw new LangidException('Text is not valid UTF-8.', LangidException::INVALID_ENCODING);
        }
        $out = '';
        foreach (mb_str_split($normalized, 1, 'UTF-8') as $ch) {
            $cp = mb_ord($ch, 'UTF-8');
            if (!is_int($cp)) {
                continue;
            }
            $mapped = $this->casefold[$cp] ?? $cp;
            if ($mapped === $cp) {
                $out .= $ch;
                continue;
            }
            $folded = mb_chr($mapped, 'UTF-8');
            $out .= is_string($folded) ? $folded : $ch;
        }

        return $out;
    }

    private function isSentenceEnd(string $ch): bool
    {
        return $ch === '.' || $ch === '!' || $ch === '?' || $ch === '。' || $ch === '！' || $ch === '？' || $ch === '…';
    }

    private function isMark(int $cp): bool
    {
        return ($cp >= 0x0300 && $cp <= 0x036F)
            || ($cp >= 0x1AB0 && $cp <= 0x1AFF)
            || ($cp >= 0x1DC0 && $cp <= 0x1DFF)
            || ($cp >= 0x20D0 && $cp <= 0x20FF)
            || ($cp >= 0xFE20 && $cp <= 0xFE2F);
    }

    private function scriptOf(int $cp): ?string
    {
        if (
            ($cp >= 0x0041 && $cp <= 0x005A)
            || ($cp >= 0x0061 && $cp <= 0x007A)
            || ($cp >= 0x00C0 && $cp <= 0x00D6)
            || ($cp >= 0x00D8 && $cp <= 0x00F6)
            || ($cp >= 0x00F8 && $cp <= 0x024F)
            || ($cp >= 0x1E00 && $cp <= 0x1EFF)
            || ($cp >= 0x2C60 && $cp <= 0x2C7F)
            || ($cp >= 0xA720 && $cp <= 0xA7FF)
            || ($cp >= 0xAB30 && $cp <= 0xAB6F)
        ) {
            return 'Latin';
        }
        if (
            ($cp >= 0x0400 && $cp <= 0x04FF)
            || ($cp >= 0x0500 && $cp <= 0x052F)
            || ($cp >= 0x2DE0 && $cp <= 0x2DFF)
            || ($cp >= 0xA640 && $cp <= 0xA69F)
        ) {
            return 'Cyrillic';
        }
        if (($cp >= 0x0370 && $cp <= 0x03FF) || ($cp >= 0x1F00 && $cp <= 0x1FFF)) {
            return 'Greek';
        }
        if (
            ($cp >= 0x0600 && $cp <= 0x06FF)
            || ($cp >= 0x0750 && $cp <= 0x077F)
            || ($cp >= 0x08A0 && $cp <= 0x08FF)
            || ($cp >= 0xFB50 && $cp <= 0xFDFF)
            || ($cp >= 0xFE70 && $cp <= 0xFEFF)
        ) {
            return 'Arabic';
        }
        if ($cp >= 0x0590 && $cp <= 0x05FF) {
            return 'Hebrew';
        }
        if (($cp >= 0x0900 && $cp <= 0x097F) || ($cp >= 0xA8E0 && $cp <= 0xA8FF)) {
            return 'Devanagari';
        }
        if ($cp >= 0x0980 && $cp <= 0x09FF) {
            return 'Bengali';
        }
        if ($cp >= 0x0E00 && $cp <= 0x0E7F) {
            return 'Thai';
        }
        if (
            ($cp >= 0x1100 && $cp <= 0x11FF)
            || ($cp >= 0x3130 && $cp <= 0x318F)
            || ($cp >= 0xA960 && $cp <= 0xA97F)
            || ($cp >= 0xAC00 && $cp <= 0xD7AF)
            || ($cp >= 0xD7B0 && $cp <= 0xD7FF)
        ) {
            return 'Hangul';
        }
        if ($cp >= 0x3040 && $cp <= 0x309F) {
            return 'Hiragana';
        }
        if (($cp >= 0x30A0 && $cp <= 0x30FF) || ($cp >= 0x31F0 && $cp <= 0x31FF)) {
            return 'Katakana';
        }
        if (($cp >= 0x3400 && $cp <= 0x4DBF) || ($cp >= 0x4E00 && $cp <= 0x9FFF) || ($cp >= 0xF900 && $cp <= 0xFAFF)) {
            return 'Han';
        }
        if (($cp >= 0x10A0 && $cp <= 0x10FF) || ($cp >= 0x2D00 && $cp <= 0x2D2F)) {
            return 'Georgian';
        }
        if ($cp >= 0x0530 && $cp <= 0x058F) {
            return 'Armenian';
        }

        return null;
    }
}
