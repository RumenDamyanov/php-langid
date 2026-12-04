<?php

declare(strict_types=1);

namespace Rumenx\PhpLangid;

/**
 * Per-file results. One unreadable file does not discard the rest.
 */
final readonly class BatchResult
{
    /**
     * @param list<FileDetection> $files
     */
    public function __construct(private array $files)
    {
    }

    /**
     * @return list<FileDetection>
     */
    public function files(): array
    {
        return $this->files;
    }

    /**
     * @return list<FileDetection>
     */
    public function detected(): array
    {
        return array_values(array_filter(
            $this->files,
            static fn (FileDetection $file): bool => $file->ok(),
        ));
    }

    /**
     * @return list<FileDetection>
     */
    public function errors(): array
    {
        return array_values(array_filter(
            $this->files,
            static fn (FileDetection $file): bool => !$file->ok(),
        ));
    }
}
