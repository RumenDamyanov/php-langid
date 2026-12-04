<?php

declare(strict_types=1);

namespace Rumenx\PhpLangid;

/**
 * One path from a directory or a list of paths.
 */
final readonly class FileDetection
{
    public function __construct(
        private string $path,
        private ?Detection $detection,
        private ?LangidException $error,
    ) {
    }

    public static function detected(string $path, Detection $detection): self
    {
        return new self($path, $detection, null);
    }

    public static function failed(string $path, LangidException $error): self
    {
        return new self($path, null, $error);
    }

    public function path(): string
    {
        return $this->path;
    }

    public function ok(): bool
    {
        return $this->detection !== null;
    }

    public function detection(): ?Detection
    {
        return $this->detection;
    }

    public function error(): ?LangidException
    {
        return $this->error;
    }
}
