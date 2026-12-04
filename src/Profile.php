<?php

declare(strict_types=1);

namespace Rumenx\PhpLangid;

/**
 * Ranked character trigrams for one language.
 *
 * @internal
 */
final readonly class Profile
{
    /**
     * @param list<string> $trigrams
     * @param array<string, int> $ranks
     */
    public function __construct(
        public string $code,
        public string $name,
        public string $script,
        public array $trigrams,
        public array $ranks,
    ) {
    }
}
