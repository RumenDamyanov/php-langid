<?php

declare(strict_types=1);

namespace Rumenx\PhpLangid;

/**
 * One language and its share of the text.
 */
final readonly class LanguageShare
{
    public function __construct(
        private string $code,
        private string $name,
        private int $share,
    ) {
    }

    /**
     * ISO 639-1 code, for example `en`.
     */
    public function code(): string
    {
        return $this->code;
    }

    /**
     * English name of the language.
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Share in the configured scale.
     */
    public function share(): int
    {
        return $this->share;
    }
}
