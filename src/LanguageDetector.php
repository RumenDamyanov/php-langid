<?php

declare(strict_types=1);

namespace Rumenx\PhpLangid;

/**
 * Identifies the language of a text.
 *
 * A clear document returns one language code. When the top languages are too
 * close, outcome() returns the distribution instead of pretending one won.
 */
final class LanguageDetector
{
    private readonly DetectorConfig $config;

    private readonly Engine $engine;

    /** @var list<Profile> */
    private readonly array $profiles;

    public function __construct(?DetectorConfig $config = null)
    {
        $this->config = $config ?? new DetectorConfig();
        $this->profiles = Profiles::all();
        $this->engine = new Engine(Profiles::casefold());
    }

    /**
     * @return list<array{code: string, name: string, script: string}>
     */
    public function languages(): array
    {
        $catalog = [];
        foreach ($this->profiles as $profile) {
            $catalog[] = [
                'code' => $profile->code,
                'name' => $profile->name,
                'script' => $profile->script,
            ];
        }

        return $catalog;
    }

    public function detect(string $text): Detection
    {
        $plain = (new TextFile())->prepareString($text, null);

        return $this->fromText($plain);
    }

    public function detectFile(string $path): Detection
    {
        $text = (new TextFile())->read($path, $this->config->maxBytes());

        return $this->fromText($text);
    }

    /**
     * @param list<string> $paths
     */
    public function detectPaths(array $paths): BatchResult
    {
        $entries = [];
        foreach ($paths as $path) {
            try {
                $entries[] = FileDetection::detected($path, $this->detectFile($path));
            } catch (LangidException $exception) {
                $entries[] = FileDetection::failed($path, $exception);
            }
        }

        return new BatchResult($entries);
    }

    public function detectDirectory(string $directory, bool $recursive = true): BatchResult
    {
        $files = new TextFile();
        $paths = $files->collect($directory, $recursive, $this->config->maxFiles());
        $entries = [];
        foreach ($paths as $path) {
            $kind = $files->extensionKind($path);
            if ($kind === 'skip') {
                continue;
            }
            if ($kind === 'binary') {
                $entries[] = FileDetection::failed(
                    $path,
                    new LangidException(
                        'The file is binary. Extract the text before detecting its language.',
                        LangidException::BINARY_DOCUMENT,
                    ),
                );
                continue;
            }
            try {
                $entries[] = FileDetection::detected($path, $this->detectFile($path));
            } catch (LangidException $exception) {
                $entries[] = FileDetection::failed($path, $exception);
            }
        }

        return new BatchResult($entries);
    }

    private function fromText(string $text): Detection
    {
        $profiles = $this->selectedProfiles();
        $result = $this->engine->analyze($text, $this->config, $profiles);
        $rows = $result['rows'];
        if ($this->config->shareScale() === ShareScale::Percent) {
            $counts = [];
            foreach ($rows as $row) {
                $counts[$row[0]] = $row[1];
            }
            $rows = $this->engine->apportion($counts, 100);
        }
        if ($this->config->maxLanguages() > 0) {
            $rows = array_slice($rows, 0, $this->config->maxLanguages());
        }
        $names = [];
        foreach ($this->profiles as $profile) {
            $names[$profile->code] = $profile->name;
        }
        $languages = [];
        foreach ($rows as $row) {
            $languages[] = new LanguageShare($row[0], $names[$row[0]] ?? $row[0], $row[1]);
        }

        return new Detection($result['decisive'], $languages, $this->config->indexMode());
    }

    /**
     * @return list<Profile>
     */
    private function selectedProfiles(): array
    {
        $only = $this->config->onlyLanguages();
        if ($only === null) {
            return $this->profiles;
        }
        $byCode = [];
        foreach ($this->profiles as $profile) {
            $byCode[$profile->code] = $profile;
        }
        $selected = [];
        foreach ($only as $code) {
            if (!isset($byCode[$code])) {
                throw new LangidException('Unknown language code: ' . $code, LangidException::UNKNOWN_LANGUAGE);
            }
            $selected[] = $byCode[$code];
        }

        return $selected;
    }
}
