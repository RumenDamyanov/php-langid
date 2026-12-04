<?php

declare(strict_types=1);

namespace Rumenx\PhpLangid\Tests;

use Rumenx\PhpLangid\DetectorConfig;
use Rumenx\PhpLangid\Engine;
use Rumenx\PhpLangid\LangidException;
use Rumenx\PhpLangid\LanguageDetector;
use Rumenx\PhpLangid\Profiles;
use ReflectionMethod;

describe('coverage of scoring edges', function () {
    it('ignores a chunk that is too short to score', function () {
        $detector = new LanguageDetector((new DetectorConfig())->withMinLetters(1));

        expect(fn () => $detector->detect('abcdefg'))->toThrow(LangidException::class);
        try {
            $detector->detect('abcdefg');
        } catch (LangidException $exception) {
            expect($exception->reason())->toBe(LangidException::NO_CLASSIFIABLE_TEXT);
        }
    });

    it('apportions an empty tally and skips a zero count', function () {
        $engine = new Engine([]);

        expect($engine->apportion([], 100))->toBe([]);
        expect($engine->apportion(['en' => 0, 'fr' => 0], 100))->toBe([]);
        expect($engine->apportion(['en' => 0, 'fr' => 4], 100))->toBe([['fr', 100]]);
    });

    it('scores the remaining scripts and a tied writing-system count', function (string $code, string $text) {
        $result = (new LanguageDetector())->detect($text);

        expect($result->isDecisive())->toBeTrue();
        expect($result->outcome())->toBe($code);
    })->with([
        ['hi', 'पुस्तकालय प्रत्येक फ़ाइल को पढ़ता है और पाठ की भाषा का अनुमान लगाता है। एक छोटा उद्धरण परिणाम नहीं बदलता जब शेष दस्तावेज़ स्पष्ट हो।'],
        ['bn', 'গ্রন্থাগার প্রতিটি ফাইল পড়ে এবং পাঠ্যের ভাষা অনুমান করে। একটি ছোট উদ্ধৃতি ফলাফল বদলায় না যখন বাকি নথি স্পষ্ট থাকে।'],
        ['th', 'ห้องสมุดอ่านเนื้อหาของแต่ละไฟล์และประเมินภาษาของข้อความ ข้อความสั้นเป็นภาษาอื่นไม่ควรเปลี่ยนผลลัพธ์เมื่อเอกสารที่เหลือชัดเจน'],
        ['ka', 'ბიბლიოთეკა კითხულობს ყველა ფაილის შინაარსს და აფასებს ტექსტის ენას. მოკლე ციტატა არ უნდა ცვლიდეს შედეგს, როცა დანარჩენი ტექსტი ნათელია.'],
        ['hy', 'Գրադարանը կարդում է յուրաքանչյուր ֆայլի բովանդակությունը և գնահատում է տեքստի լեզուն։ Կարճ մեջբերումը չպետք է փոխի արդյունքը, երբ մնացած տեքստը պարզ է։'],
    ]);

    it('keeps english when a few kana letters are mixed in', function () {
        $result = (new LanguageDetector())->detect(Samples::texts()['en'] . ' あいう');

        expect($result->outcome())->toBe('en');
    });

    it('rejects a repeating two-letter pattern that has too few distinct trigrams', function () {
        try {
            (new LanguageDetector())->detect(str_repeat("a\u{0431}", 40));
            throw new \RuntimeException('The repeating pattern was classified.');
        } catch (LangidException $exception) {
            expect($exception->reason())->toBe(LangidException::NO_CLASSIFIABLE_TEXT);
        }
    });

    it('covers the guards around empty words, marks, and zero weights', function () {
        $engine = new Engine([]);
        $trigrams = new ReflectionMethod(Engine::class, 'trigramCounts');
        $script = new ReflectionMethod(Engine::class, 'majorityScript');
        $allocate = new ReflectionMethod(Engine::class, 'allocate');
        $trigrams->setAccessible(true);
        $script->setAccessible(true);
        $allocate->setAccessible(true);

        expect($trigrams->invoke($engine, [['', false]]))->toBe([]);
        expect($script->invoke($engine, [["\u{0301}", false]]))->toBeNull();
        expect($allocate->invoke($engine, 0, [1]))->toBe([0]);
        expect($allocate->invoke($engine, 5, []))->toBe([]);
        expect($allocate->invoke($engine, 5, [0]))->toBe([0]);
    });
});

describe('coverage of file and markup edges', function () {
    it('strips the remaining markup shapes', function () {
        $english = Samples::texts()['en'];
        $detector = new LanguageDetector();
        $samples = [
            '<html></ div><p>' . $english . '</p></html>',
            $english . '<script>secret</script',
            $english . '<script>secret',
            $english . '<?xml version="1.0"?><![CDATA[unclosed',
            '<p>' . $english . ' &#x7F; &#xA0; &#1; &#65; &; &#; &#x; &#xZZ; &#12a; &#xD800; &#x110000; &'
                . str_repeat('a', 40) . ';</p>',
        ];

        foreach ($samples as $sample) {
            expect($detector->detect($sample)->outcome())->toBe('en');
        }
    });

    it('rejects bytes that are not utf-8', function () {
        try {
            (new LanguageDetector())->detect("\xFF");
            throw new \RuntimeException('Invalid bytes were accepted.');
        } catch (LangidException $exception) {
            expect($exception->reason())->toBe(LangidException::INVALID_ENCODING);
        }
    });

    it('reports a file that cannot be opened and a directory that cannot be listed', function () {
        if (!stream_wrapper_register('langidclosed', ClosedStreamWrapper::class)) {
            throw new \RuntimeException('The stream wrapper is already registered.');
        }
        set_error_handler(static fn (): bool => true);
        try {
            (new LanguageDetector())->detectFile('langidclosed://note.txt');
            throw new \RuntimeException('A closed stream was read.');
        } catch (LangidException $exception) {
            expect($exception->reason())->toBe(LangidException::UNREADABLE);
        } finally {
            restore_error_handler();
            stream_wrapper_unregister('langidclosed');
        }

        $root = sys_get_temp_dir() . '/langid-' . bin2hex(random_bytes(4));
        $child = $root . '/child';
        mkdir($root);
        mkdir($child);
        file_put_contents($root . '/note.txt', Samples::texts()['en']);
        chmod($child, 0000);
        try {
            (new LanguageDetector())->detectDirectory($root);
            throw new \RuntimeException('An unreadable directory was listed.');
        } catch (LangidException $exception) {
            expect($exception->reason())->toBe(LangidException::UNREADABLE);
        } finally {
            chmod($child, 0755);
            Samples::removeTree($root);
        }
    });

    it('reports a file and a directory with no read permission', function () {
        $root = sys_get_temp_dir() . '/langid-' . bin2hex(random_bytes(4));
        mkdir($root);
        $file = $root . '/secret.txt';
        file_put_contents($file, Samples::texts()['en']);
        chmod($file, 0000);
        try {
            (new LanguageDetector())->detectFile($file);
            throw new \RuntimeException('An unreadable file was read.');
        } catch (LangidException $exception) {
            expect($exception->reason())->toBe(LangidException::UNREADABLE);
        } finally {
            chmod($file, 0644);
        }

        chmod($root, 0000);
        try {
            (new LanguageDetector())->detectDirectory($root);
            throw new \RuntimeException('An unreadable directory was listed.');
        } catch (LangidException $exception) {
            expect($exception->reason())->toBe(LangidException::UNREADABLE);
        } finally {
            chmod($root, 0755);
            Samples::removeTree($root);
        }
    });

    it('reports a missing profile file and skips a blank case-fold row', function () {
        $profiles = new ReflectionMethod(Profiles::class, 'readProfiles');
        $casefold = new ReflectionMethod(Profiles::class, 'readCasefold');
        $profiles->setAccessible(true);
        $casefold->setAccessible(true);
        $blank = sys_get_temp_dir() . '/langid-casefold-' . bin2hex(random_bytes(3)) . '.tsv';
        file_put_contents($blank, "\n0041\t0061\n");

        set_error_handler(static fn (): bool => true);
        try {
            $profiles->invoke(null, '/no/such/langid-profiles.txt');
            throw new \RuntimeException('A missing profile file was read.');
        } catch (LangidException $exception) {
            expect($exception->reason())->toBe(LangidException::UNREADABLE);
        }
        try {
            $casefold->invoke(null, '/no/such/langid-casefold.tsv');
            throw new \RuntimeException('A missing case-fold file was read.');
        } catch (LangidException $exception) {
            expect($exception->reason())->toBe(LangidException::UNREADABLE);
        } finally {
            restore_error_handler();
        }

        expect($casefold->invoke(null, $blank))->toBe([0x41 => 0x61]);
        unlink($blank);
    });
});
