<?php

declare(strict_types=1);

namespace Rumenx\PhpLangid;

/**
 * Thresholds and presentation options for a detector.
 *
 * Shares are basis points (0 to 10000) until they are formatted.
 * A result is decisive when the top language reaches minShare and leads
 * the second language by at least minMargin. Otherwise the distribution
 * is returned.
 */
final class DetectorConfig
{
    private int $minShare = 5500;

    private int $minMargin = 1500;

    private int $noiseFloor = 200;

    private int $maxLanguages = 0;

    private IndexMode $indexMode = IndexMode::Language;

    private ShareScale $shareScale = ShareScale::Percent;

    private int $chunkChars = 280;

    private int $minChunkLetters = 50;

    private int $minLetters = 40;

    private int $maxBytes = 5242880;

    private int $maxFiles = 5000;

    /** @var list<string>|null */
    private ?array $onlyLanguages = null;

    public function minShare(): int
    {
        return $this->minShare;
    }

    public function minMargin(): int
    {
        return $this->minMargin;
    }

    public function noiseFloor(): int
    {
        return $this->noiseFloor;
    }

    public function maxLanguages(): int
    {
        return $this->maxLanguages;
    }

    public function indexMode(): IndexMode
    {
        return $this->indexMode;
    }

    public function shareScale(): ShareScale
    {
        return $this->shareScale;
    }

    public function chunkChars(): int
    {
        return $this->chunkChars;
    }

    public function minChunkLetters(): int
    {
        return $this->minChunkLetters;
    }

    public function minLetters(): int
    {
        return $this->minLetters;
    }

    public function maxBytes(): int
    {
        return $this->maxBytes;
    }

    public function maxFiles(): int
    {
        return $this->maxFiles;
    }

    /**
     * @return list<string>|null
     */
    public function onlyLanguages(): ?array
    {
        return $this->onlyLanguages;
    }

    /**
     * Minimum share, in basis points, required to return one language.
     */
    public function withMinShare(int $basisPoints): self
    {
        $this->assertRange($basisPoints, 0, 10000, 'minShare');
        $this->minShare = $basisPoints;

        return $this;
    }

    /**
     * Minimum lead over the second language, in basis points.
     */
    public function withMinMargin(int $basisPoints): self
    {
        $this->assertRange($basisPoints, 0, 10000, 'minMargin');
        $this->minMargin = $basisPoints;

        return $this;
    }

    /**
     * Drop languages below this share before the decisive check.
     */
    public function withNoiseFloor(int $basisPoints): self
    {
        $this->assertRange($basisPoints, 0, 10000, 'noiseFloor');
        $this->noiseFloor = $basisPoints;

        return $this;
    }

    /**
     * Cap how many languages are returned. Zero keeps every language above the noise floor.
     */
    public function withMaxLanguages(int $limit): self
    {
        if ($limit < 0) {
            throw new LangidException('maxLanguages cannot be negative.', LangidException::INVALID_CONFIG);
        }
        $this->maxLanguages = $limit;

        return $this;
    }

    public function withIndexMode(IndexMode $indexMode): self
    {
        $this->indexMode = $indexMode;

        return $this;
    }

    public function withShareScale(ShareScale $shareScale): self
    {
        $this->shareScale = $shareScale;

        return $this;
    }

    /**
     * Target number of letters in a classified chunk.
     */
    public function withChunkChars(int $chars): self
    {
        if ($chars < 20) {
            throw new LangidException('chunkChars must be at least 20.', LangidException::INVALID_CONFIG);
        }
        if ($this->minChunkLetters > $chars) {
            throw new LangidException(
                'chunkChars must be greater than or equal to minChunkLetters.',
                LangidException::INVALID_CONFIG,
            );
        }
        $this->chunkChars = $chars;

        return $this;
    }

    /**
     * Small trailing chunks are merged into the previous chunk.
     */
    public function withMinChunkLetters(int $letters): self
    {
        if ($letters < 1) {
            throw new LangidException('minChunkLetters must be at least 1.', LangidException::INVALID_CONFIG);
        }
        if ($letters > $this->chunkChars) {
            throw new LangidException(
                'minChunkLetters must be less than or equal to chunkChars.',
                LangidException::INVALID_CONFIG,
            );
        }
        $this->minChunkLetters = $letters;

        return $this;
    }

    /**
     * Reject text with fewer letters than this.
     */
    public function withMinLetters(int $letters): self
    {
        if ($letters < 1) {
            throw new LangidException('minLetters must be at least 1.', LangidException::INVALID_CONFIG);
        }
        $this->minLetters = $letters;

        return $this;
    }

    /**
     * Largest file, in bytes, that detectFile() will read.
     */
    public function withMaxBytes(int $bytes): self
    {
        if ($bytes < 1) {
            throw new LangidException('maxBytes must be at least 1.', LangidException::INVALID_CONFIG);
        }
        $this->maxBytes = $bytes;

        return $this;
    }

    /**
     * Largest directory listing detectDirectory() will accept.
     */
    public function withMaxFiles(int $files): self
    {
        if ($files < 1) {
            throw new LangidException('maxFiles must be at least 1.', LangidException::INVALID_CONFIG);
        }
        $this->maxFiles = $files;

        return $this;
    }

    /**
     * Consider only these language codes. An unknown code fails when detection runs.
     *
     * @param list<string> $codes
     */
    public function withOnlyLanguages(array $codes): self
    {
        if ($codes === []) {
            throw new LangidException('onlyLanguages needs at least one code.', LangidException::INVALID_CONFIG);
        }
        $normalized = [];
        foreach ($codes as $code) {
            if ($code === '') {
                throw new LangidException('Language codes cannot be empty.', LangidException::INVALID_CONFIG);
            }
            $normalized[] = strtolower($code);
        }
        $this->onlyLanguages = array_values(array_unique($normalized));

        return $this;
    }

    private function assertRange(int $value, int $min, int $max, string $name): void
    {
        if ($value < $min || $value > $max) {
            throw new LangidException(
                $name . ' must be between ' . $min . ' and ' . $max . '.',
                LangidException::INVALID_CONFIG,
            );
        }
    }
}
