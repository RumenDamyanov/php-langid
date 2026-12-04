<?php

declare(strict_types=1);

namespace Rumenx\PhpLangid\Tests;

use Rumenx\PhpLangid\DetectorConfig;
use Rumenx\PhpLangid\IndexMode;
use Rumenx\PhpLangid\LangidException;
use Rumenx\PhpLangid\LanguageDetector;
use Rumenx\PhpLangid\ShareScale;

describe('language detection', function () {
    it('matches the shared basis-point results', function () {
        $detector = new LanguageDetector(
            (new DetectorConfig())->withShareScale(ShareScale::BasisPoints),
        );
        $texts = Samples::texts();
        $expected = Samples::basis();
        $decisive = Samples::decisive();

        foreach ($expected as $key => $rows) {
            $result = $detector->detect($texts[$key]);
            $actual = [];
            foreach ($result->languages() as $language) {
                $actual[] = [$language->code(), $language->share()];
            }
            expect($actual)->toBe($rows);
            expect($result->isDecisive())->toBe($decisive[$key]);
        }
    });

    it('returns one language when the lead is clear', function () {
        $result = (new LanguageDetector())->detect(Samples::texts()['en']);

        expect($result->isDecisive())->toBeTrue();
        expect($result->outcome())->toBe('en');
        expect($result->language()?->code())->toBe('en');
        expect($result->language()?->name())->toBe('English');
        expect($result->language()?->share())->toBe(100);
        expect($result->primary()->code())->toBe('en');
    });

    it('returns both languages when the split is close', function () {
        $result = (new LanguageDetector())->detect(Samples::texts()['half']);

        expect($result->isDecisive())->toBeFalse();
        expect($result->language())->toBeNull();
        expect($result->primary()->code())->toBe('en');
        expect($result->outcome())->toBe(['en' => 52, 'fr' => 48]);
        expect($result->indexed())->toBe(['en' => 52, 'fr' => 48]);
        expect($result->shareOf('en'))->toBe(52);
        expect($result->shareOf('de'))->toBe(0);
    });

    it('keeps a french quotation inside an english document as english', function () {
        $result = (new LanguageDetector())->detect(Samples::texts()['quote']);

        expect($result->outcome())->toBe('en');
        expect($result->indexed())->toBe(['en' => 75, 'fr' => 25]);
    });

    it('can index by share or by rank order', function () {
        $text = Samples::texts()['half'];
        $byShare = new LanguageDetector((new DetectorConfig())->withIndexMode(IndexMode::Share));
        $byOrder = new LanguageDetector((new DetectorConfig())->withIndexMode(IndexMode::Order));

        expect($byShare->detect($text)->indexed())->toBe([[52, 'en'], [48, 'fr']]);
        expect($byOrder->detect($text)->indexed())->toBe([
            ['language' => 'en', 'name' => 'English', 'share' => 52],
            ['language' => 'fr', 'name' => 'French', 'share' => 48],
        ]);
    });

    it('drops a small second language when the noise floor is raised', function () {
        $detector = new LanguageDetector(
            (new DetectorConfig())
                ->withShareScale(ShareScale::BasisPoints)
                ->withNoiseFloor(2000),
        );
        $result = $detector->detect(Samples::texts()['sv']);

        expect($result->shareOf('sv'))->toBe(10000);
        expect($result->shareOf('nb'))->toBe(0);
        expect($result->isDecisive())->toBeTrue();
    });

    it('stays inconclusive when the required margin is wider than the lead', function () {
        $detector = new LanguageDetector((new DetectorConfig())->withMinMargin(9000));
        $result = $detector->detect(Samples::texts()['quote']);

        expect($result->isDecisive())->toBeFalse();
        expect($result->primary()->code())->toBe('en');
    });

    it('caps the reported languages without changing the decisive flag', function () {
        $detector = new LanguageDetector((new DetectorConfig())->withMaxLanguages(1));
        $result = $detector->detect(Samples::texts()['half']);

        expect($result->isDecisive())->toBeFalse();
        expect($result->indexed())->toBe(['en' => 52]);
    });

    it('lists the supported languages', function () {
        $catalog = (new LanguageDetector())->languages();
        $codes = array_column($catalog, 'code');

        expect($catalog)->toHaveCount(52);
        expect($codes)->toContain('en', 'bg', 'fr', 'sv');
        expect($catalog[1])->toBe(['code' => 'bg', 'name' => 'Bulgarian', 'script' => 'Cyrillic']);
    });

    it('rejects unknown codes and text that cannot be classified in the selected set', function () {
        $unknown = new LanguageDetector((new DetectorConfig())->withOnlyLanguages(['zz']));
        $cyrillicOnly = new LanguageDetector((new DetectorConfig())->withOnlyLanguages(['bg']));

        expect(fn () => $unknown->detect(Samples::texts()['en']))
            ->toThrow(LangidException::class);
        try {
            $cyrillicOnly->detect(Samples::texts()['en']);
            throw new \RuntimeException('English text was classified as Bulgarian.');
        } catch (LangidException $exception) {
            expect($exception->reason())->toBe(LangidException::NO_CLASSIFIABLE_TEXT);
        }
    });

    it('rejects text that is too short', function () {
        try {
            (new LanguageDetector())->detect('Hello');
            throw new \RuntimeException('Short text was accepted.');
        } catch (LangidException $exception) {
            expect($exception->reason())->toBe(LangidException::TEXT_TOO_SHORT);
        }
    });

    it('rejects invalid configuration', function () {
        expect(fn () => (new DetectorConfig())->withMinShare(10001))->toThrow(LangidException::class);
        expect(fn () => (new DetectorConfig())->withMinMargin(-1))->toThrow(LangidException::class);
        expect(fn () => (new DetectorConfig())->withNoiseFloor(10001))->toThrow(LangidException::class);
        expect(fn () => (new DetectorConfig())->withMaxLanguages(-1))->toThrow(LangidException::class);
        expect(fn () => (new DetectorConfig())->withChunkChars(19))->toThrow(LangidException::class);
        expect(fn () => (new DetectorConfig())->withMinChunkLetters(0))->toThrow(LangidException::class);
        expect(fn () => (new DetectorConfig())->withMinChunkLetters(281))->toThrow(LangidException::class);
        expect(fn () => (new DetectorConfig())->withChunkChars(40))->toThrow(LangidException::class);
        expect(fn () => (new DetectorConfig())->withMinLetters(0))->toThrow(LangidException::class);
        expect(fn () => (new DetectorConfig())->withMaxBytes(0))->toThrow(LangidException::class);
        expect(fn () => (new DetectorConfig())->withMaxFiles(0))->toThrow(LangidException::class);
        expect(fn () => (new DetectorConfig())->withOnlyLanguages([]))->toThrow(LangidException::class);
        expect(fn () => (new DetectorConfig())->withOnlyLanguages(['']))->toThrow(LangidException::class);
    });

    it('rejects a smaller chunk size after the minimum chunk was raised', function () {
        expect(fn () => (new DetectorConfig())->withMinChunkLetters(100)->withChunkChars(80))
            ->toThrow(LangidException::class);
    });

    it('reads text, html, and utf-16 files and skips binary documents', function () {
        $directory = sys_get_temp_dir() . '/langid-' . bin2hex(random_bytes(4));
        mkdir($directory);
        $nested = $directory . '/nested';
        mkdir($nested);
        $english = Samples::texts()['en'];
        file_put_contents($directory . '/note.txt', $english);
        $french = str_repeat('Ceci est une phrase française assez longue pour dominer le document. ', 12);
        file_put_contents($directory . '/page.html', '<html><head><script>' . $french . '</script><style>.x{color:red}</style></head><body><p>' . $english . '</p></body></html>');
        file_put_contents($directory . '/utf8.txt', "\xEF\xBB\xBF" . $english);
        file_put_contents($directory . '/utf16.txt', "\xFF\xFE" . mb_convert_encoding($english, 'UTF-16LE', 'UTF-8'));
        file_put_contents($directory . '/report.pdf', "%PDF-1.7\nbinary");
        file_put_contents($directory . '/short.txt', 'Hi');
        file_put_contents($directory . '/broken.txt', "\xFF");
        file_put_contents($directory . '/.hidden.txt', $english);
        file_put_contents($directory . '/photo.png', 'not text');
        file_put_contents($nested . '/deep.txt', Samples::texts()['fr']);
        symlink($directory . '/note.txt', $directory . '/link.txt');

        $detector = new LanguageDetector();
        $batch = $detector->detectDirectory($directory);

        $byName = [];
        foreach ($batch->files() as $file) {
            $byName[basename($file->path())] = $file;
        }
        expect($byName['note.txt']->detection()?->outcome())->toBe('en');
        expect($byName['page.html']->detection()?->outcome())->toBe('en');
        expect($byName['utf8.txt']->detection()?->outcome())->toBe('en');
        expect($byName['utf16.txt']->detection()?->outcome())->toBe('en');
        expect($byName['deep.txt']->detection()?->outcome())->toBe('fr');
        expect($byName['report.pdf']->error()?->reason())->toBe(LangidException::BINARY_DOCUMENT);
        expect($byName['short.txt']->error()?->reason())->toBe(LangidException::TEXT_TOO_SHORT);
        expect($byName['broken.txt']->error()?->reason())->toBe(LangidException::INVALID_ENCODING);
        expect($byName)->not->toHaveKey('link.txt');
        expect($byName)->not->toHaveKey('hidden.txt');
        expect($byName)->not->toHaveKey('photo.png');
        expect($batch->errors())->not->toBeEmpty();
        expect($batch->detected())->not->toBeEmpty();

        $flat = $detector->detectDirectory($directory, false);
        $flatNames = array_map(static fn ($file) => basename($file->path()), $flat->files());
        expect($flatNames)->not->toContain('deep.txt');

        expect(Samples::removeTree($directory))->toBeTrue();
    });

    it('records a missing path and rejects a directory passed as a file', function () {
        $directory = sys_get_temp_dir() . '/langid-' . bin2hex(random_bytes(4));
        mkdir($directory);
        $batch = (new LanguageDetector())->detectPaths([$directory . '/missing.txt', $directory]);

        expect($batch->files()[0]->error()?->reason())->toBe(LangidException::FILE_NOT_FOUND);
        expect($batch->files()[1]->error()?->reason())->toBe(LangidException::NOT_A_FILE);
        rmdir($directory);
    });

    it('rejects empty paths, files that are too large, and directories used as files', function () {
        $path = sys_get_temp_dir() . '/langid-' . bin2hex(random_bytes(4)) . '.txt';
        file_put_contents($path, Samples::texts()['de']);
        $detector = new LanguageDetector((new DetectorConfig())->withMaxBytes(32));

        expect(fn () => (new LanguageDetector())->detectFile(''))
            ->toThrow(LangidException::class);
        expect(fn () => (new LanguageDetector())->detectFile("bad\0path"))
            ->toThrow(LangidException::class);
        expect(fn () => $detector->detectFile($path))
            ->toThrow(LangidException::class);
        expect(fn () => (new LanguageDetector())->detectDirectory($path))
            ->toThrow(LangidException::class);
        unlink($path);
    });

    it('stops when a directory contains more files than the limit', function () {
        $directory = sys_get_temp_dir() . '/langid-' . bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents($directory . '/a.txt', Samples::texts()['en']);
        file_put_contents($directory . '/b.txt', Samples::texts()['fr']);
        $detector = new LanguageDetector((new DetectorConfig())->withMaxFiles(1));

        try {
            $detector->detectDirectory($directory);
            throw new \RuntimeException('The file limit was ignored.');
        } catch (LangidException $exception) {
            expect($exception->reason())->toBe(LangidException::TOO_MANY_FILES);
        }
        unlink($directory . '/a.txt');
        unlink($directory . '/b.txt');
        rmdir($directory);
    });

    it('strips comments, entities, and unclosed markup before detecting', function () {
        $english = Samples::texts()['en'];
        $french = str_repeat('Ceci est une phrase française assez longue pour dominer le document. ', 12);
        $html = '<!-- ' . $french . ' -->'
            . '<div>' . $english . ' &amp; &#66; &#x41; &nbsp; &unknown; <span';
        $result = (new LanguageDetector())->detect($html);

        expect($result->outcome())->toBe('en');
    });

    it('keeps cdata text and reads utf-16 be', function () {
        $english = Samples::texts()['en'];
        $xml = '<?xml version="1.0"?><note><![CDATA[' . $english . ']]></note>';
        expect((new LanguageDetector())->detect($xml)->outcome())->toBe('en');

        $path = sys_get_temp_dir() . '/langid-' . bin2hex(random_bytes(4)) . '.txt';
        file_put_contents($path, "\xFE\xFF" . mb_convert_encoding($english, 'UTF-16BE', 'UTF-8'));
        expect((new LanguageDetector())->detectFile($path)->outcome())->toBe('en');
        unlink($path);
    });

    it('exposes the config that was set', function () {
        $config = (new DetectorConfig())
            ->withMinShare(6000)
            ->withMinMargin(2000)
            ->withNoiseFloor(500)
            ->withMaxLanguages(3)
            ->withIndexMode(IndexMode::Order)
            ->withShareScale(ShareScale::BasisPoints)
            ->withChunkChars(200)
            ->withMinChunkLetters(40)
            ->withMinLetters(30)
            ->withMaxBytes(1000)
            ->withMaxFiles(10)
            ->withOnlyLanguages(['EN', 'fr', 'fr']);

        expect($config->minShare())->toBe(6000);
        expect($config->minMargin())->toBe(2000);
        expect($config->noiseFloor())->toBe(500);
        expect($config->maxLanguages())->toBe(3);
        expect($config->indexMode())->toBe(IndexMode::Order);
        expect($config->shareScale())->toBe(ShareScale::BasisPoints);
        expect($config->chunkChars())->toBe(200);
        expect($config->minChunkLetters())->toBe(40);
        expect($config->minLetters())->toBe(30);
        expect($config->maxBytes())->toBe(1000);
        expect($config->maxFiles())->toBe(10);
        expect($config->onlyLanguages())->toBe(['en', 'fr']);
    });
});
