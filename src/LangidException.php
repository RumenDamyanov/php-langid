<?php

declare(strict_types=1);

namespace Rumenx\PhpLangid;

use RuntimeException;
use Throwable;

/**
 * Failure while reading text or deciding its language.
 */
class LangidException extends RuntimeException
{
    public const TEXT_TOO_SHORT = 'text_too_short';
    public const NO_CLASSIFIABLE_TEXT = 'no_classifiable_text';
    public const INVALID_ENCODING = 'invalid_encoding';
    public const BINARY_DOCUMENT = 'binary_document';
    public const FILE_NOT_FOUND = 'file_not_found';
    public const FILE_TOO_LARGE = 'file_too_large';
    public const UNREADABLE = 'unreadable';
    public const NOT_A_DIRECTORY = 'not_a_directory';
    public const NOT_A_FILE = 'not_a_file';
    public const INVALID_PATH = 'invalid_path';
    public const INVALID_CONFIG = 'invalid_config';
    public const UNKNOWN_LANGUAGE = 'unknown_language';
    public const TOO_MANY_FILES = 'too_many_files';

    public function __construct(
        string $message,
        private readonly string $reason,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Stable reason code shared with the Rust crate.
     */
    public function reason(): string
    {
        return $this->reason;
    }
}
