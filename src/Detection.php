<?php

declare(strict_types=1);

namespace Rumenx\PhpLangid;

/**
 * Language decision for one text.
 *
 * A decisive result has one main language. An inconclusive result keeps
 * the distribution, indexed the way the config asked for.
 */
final readonly class Detection
{
    /**
     * @param list<LanguageShare> $languages
     */
    public function __construct(
        private bool $decisive,
        private array $languages,
        private IndexMode $indexMode,
    ) {
    }

    public function isDecisive(): bool
    {
        return $this->decisive;
    }

    /**
     * The main language when the lead is large enough, otherwise null.
     */
    public function language(): ?LanguageShare
    {
        if (!$this->decisive) {
            return null;
        }

        return $this->languages[0];
    }

    /**
     * The language with the largest share, even when the result is inconclusive.
     */
    public function primary(): LanguageShare
    {
        return $this->languages[0];
    }

    /**
     * Languages above the noise floor, highest share first.
     *
     * @return list<LanguageShare>
     */
    public function languages(): array
    {
        return $this->languages;
    }

    /**
     * Language code when the result is decisive, otherwise the indexed distribution.
     *
     * @return string|array<string, int>|list<array<int, int|string>|array<string, int|string>>
     */
    public function outcome(): string|array
    {
        if ($this->decisive) {
            return $this->languages[0]->code();
        }

        return $this->indexed();
    }

    public function shareOf(string $code): int
    {
        foreach ($this->languages as $language) {
            if ($language->code() === $code) {
                return $language->share();
            }
        }

        return 0;
    }

    /**
     * Distribution in the configured index mode.
     *
     * Language: `['en' => 90, 'fr' => 10]`
     * Share: `[[90, 'en'], [10, 'fr']]`
     * Order: `[['language' => 'en', 'name' => 'English', 'share' => 90]]`
     *
     * @return array<string, int>|list<array<int, int|string>|array<string, int|string>>
     */
    public function indexed(): array
    {
        return match ($this->indexMode) {
            IndexMode::Language => $this->byLanguage(),
            IndexMode::Share => $this->byShare(),
            IndexMode::Order => $this->byOrder(),
        };
    }

    /**
     * @return array<string, int>
     */
    private function byLanguage(): array
    {
        $indexed = [];
        foreach ($this->languages as $language) {
            $indexed[$language->code()] = $language->share();
        }

        return $indexed;
    }

    /**
     * @return list<array{int, string}>
     */
    private function byShare(): array
    {
        $indexed = [];
        foreach ($this->languages as $language) {
            $indexed[] = [$language->share(), $language->code()];
        }

        return $indexed;
    }

    /**
     * @return list<array{language: string, name: string, share: int}>
     */
    private function byOrder(): array
    {
        $indexed = [];
        foreach ($this->languages as $language) {
            $indexed[] = [
                'language' => $language->code(),
                'name' => $language->name(),
                'share' => $language->share(),
            ];
        }

        return $indexed;
    }
}
