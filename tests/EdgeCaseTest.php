<?php

declare(strict_types=1);

namespace Rumenx\PhpLangid\Tests;

use Normalizer;
use Rumenx\PhpLangid\DetectorConfig;
use Rumenx\PhpLangid\LangidException;
use Rumenx\PhpLangid\LanguageDetector;
use Rumenx\PhpLangid\ShareScale;

describe('simple edges', function () {
    it('rejects empty, blank, and punctuation-only text', function () {
        $detector = new LanguageDetector();

        foreach (['', '   ', "\n\t", '12345 !!!', '---'] as $text) {
            try {
                $detector->detect($text);
                throw new \RuntimeException('Text was accepted: ' . json_encode($text));
            } catch (LangidException $exception) {
                expect($exception->reason())->toBe(LangidException::TEXT_TOO_SHORT);
            }
        }
    });

    it('reads uppercase text and a less-than sign as the same language', function () {
        $english = Samples::texts()['en'];
        $detector = new LanguageDetector();

        $upper = $detector->detect(strtoupper($english));
        expect($upper->outcome())->toBe('en');
        expect($upper->language()?->share())->toBe(100);

        $marked = $detector->detect(
            'The library reads a < b and estimates which language this paragraph is written in. '
            . 'A short mark like a < b is not markup. This paragraph talks about files, directories, and configuration.'
        );
        expect($marked->outcome())->toBe('en');

        $company = $detector->detect(
            'The library reads AT&T reports and estimates which language this paragraph is written in. '
            . 'The ampersand stays in the sentence. This paragraph talks about files, directories, and configuration.'
        );
        expect($company->outcome())->toBe('en');
    });

    it('makes percent shares add up to 100 and basis points add up to 10000', function () {
        $texts = Samples::texts();
        $percent = new LanguageDetector();
        $basis = new LanguageDetector((new DetectorConfig())->withShareScale(ShareScale::BasisPoints));

        foreach (['en', 'half', 'quote', 'four'] as $key) {
            $percentSum = 0;
            foreach ($percent->detect($texts[$key])->languages() as $language) {
                $percentSum += $language->share();
            }
            $basisSum = 0;
            foreach ($basis->detect($texts[$key])->languages() as $language) {
                $basisSum += $language->share();
            }
            expect($percentSum)->toBe(100);
            expect($basisSum)->toBe(10000);
        }
    });

    it('keeps a four-language text inconclusive', function () {
        $result = (new LanguageDetector())->detect(Samples::texts()['four']);

        expect($result->isDecisive())->toBeFalse();
        expect($result->language())->toBeNull();
        expect($result->languages())->toHaveCount(5);
        expect($result->outcome())->toBeArray();
    });
});

describe('advanced language edges', function () {
    it('identifies a single script after case folding and unicode normalization', function (string $code, string $text) {
        $result = (new LanguageDetector())->detect($text);

        expect($result->isDecisive())->toBeTrue();
        expect($result->outcome())->toBe($code);
        expect($result->language()?->share())->toBeGreaterThan(50);
    })->with([
        ['en', strtoupper(Samples::texts()['en'])],
        ['bg', mb_strtoupper(Samples::texts()['bg'], 'UTF-8')],
        ['fr', Normalizer::normalize(Samples::texts()['fr'], Normalizer::FORM_D)],
        ['el', 'Η βιβλιοθήκη διαβάζει κάθε αρχείο και εκτιμά τη γλώσσα του κειμένου. Ένα σύντομο απόσπασμα σε άλλη γλώσσα δεν αλλάζει το αποτέλεσμα όταν το υπόλοιπο κείμενο είναι σαφές. Αυτή η παράγραφος μιλά για αρχεία και φακέλους και για τη ρύθμιση που επιστρέφει πολλές γλώσσες.'],
        ['zh', '这个库会读取每个文件的内容，并判断正文主要使用哪一种语言。短短的外语引文不应该改变结果，只要其余的文字保持一致。这一段讨论文件、目录，以及在比例太接近时返回多种语言的设置。'],
        ['ja', 'このライブラリは各ファイルの内容を読み、文章がどの言語で書かれているかを推定します。短い引用が別の言語でも、残りの文書が一貫していれば結果は変わりません。この段落はファイルとディレクトリについて説明しています。'],
        ['ar', 'تقرأ المكتبة محتوى كل ملف وتقدّر اللغة التي كُتب بها النص. لا ينبغي لاقتباس قصير بلغة أخرى أن يغيّر النتيجة عندما تكون بقية الوثيقة واضحة. تتحدث هذه الفقرة عن الملفات والمجلدات وعن الإعداد الذي يعيد عدة لغات.'],
        ['he', 'הספרייה קוראת את התוכן של כל קובץ ומעריכה באיזו שפה נכתב הטקסט. ציטוט קצר בשפה אחרת לא אמור לשנות את התוצאה כששאר המסמך עקבי. הפסקה הזו עוסקת בקבצים ובתיקיות ובהגדרה שמחזירה כמה שפות.'],
        ['ko', '이 라이브러리는 각 파일의 내용을 읽고 본문이 어떤 언어로 쓰였는지 추정합니다. 짧은 외국어 인용이 있어도 나머지 문서가 일관되면 결과는 바뀌지 않습니다. 이 문단은 파일과 디렉터리와 설정에 대해 설명합니다.'],
    ]);

    it('does not call a repeated word without spaces a single language', function () {
        $result = (new LanguageDetector())->detect(str_repeat('language', 80));

        expect($result->isDecisive())->toBeFalse();
        expect($result->indexed())->toBe(['id' => 50, 'ms' => 50]);
    });

    it('follows the share and margin thresholds exactly', function () {
        $texts = Samples::texts();
        $loose = new LanguageDetector((new DetectorConfig())->withMinShare(0)->withMinMargin(0));
        $strict = new LanguageDetector((new DetectorConfig())->withMinShare(10000));
        $floor = new LanguageDetector(
            (new DetectorConfig())->withNoiseFloor(10000)->withShareScale(ShareScale::BasisPoints)
        );
        $forced = new LanguageDetector((new DetectorConfig())->withOnlyLanguages(['de']));
        $short = new LanguageDetector((new DetectorConfig())->withMinLetters(200));

        expect($loose->detect($texts['half'])->isDecisive())->toBeTrue();
        expect($loose->detect($texts['half'])->outcome())->toBe('en');
        expect($strict->detect($texts['quote'])->isDecisive())->toBeFalse();
        expect($strict->detect($texts['quote'])->indexed())->toBe(['en' => 75, 'fr' => 25]);
        expect($floor->detect($texts['half'])->outcome())->toBe('en');
        expect($floor->detect($texts['half'])->shareOf('fr'))->toBe(0);
        expect($forced->detect($texts['en'])->outcome())->toBe('de');
        expect(fn () => $short->detect('The library reads each file and estimates the language today.'))
            ->toThrow(LangidException::class);
    });

    it('drops text hidden in scripts, styles, and an unclosed comment', function () {
        $english = Samples::texts()['en'];
        $french = str_repeat('Ceci est une phrase française assez longue pour dominer le document. ', 12);
        $html = '<HTML><HEAD><SCRIPT type="text/javascript">' . $french . '</SCRIPT>'
            . '<STYLE>' . $french . '</STYLE><NOSCRIPT>' . $french . '</NOSCRIPT></HEAD>'
            . '<BODY><p>' . $english . '</p><!-- ' . $french;

        $result = (new LanguageDetector())->detect($html);

        expect($result->outcome())->toBe('en');
        expect($result->shareOf('fr'))->toBe(0);
    });

    it('rejects binary strings before scoring them', function () {
        $english = Samples::texts()['en'];
        $detector = new LanguageDetector();

        foreach (['%PDF-1.7 ' . $english, $english . "\0" . $english] as $text) {
            try {
                $detector->detect($text);
                throw new \RuntimeException('Binary text was scored.');
            } catch (LangidException $exception) {
                expect($exception->reason())->toBe(LangidException::BINARY_DOCUMENT);
            }
        }
    });
});

describe('advanced file edges', function () {
    it('keeps path order and accepts an empty list', function () {
        $directory = sys_get_temp_dir() . '/langid-' . bin2hex(random_bytes(4));
        mkdir($directory);
        $english = $directory . '/Note.TXT';
        file_put_contents($english, Samples::texts()['en']);
        $missing = $directory . '/missing.txt';

        $batch = (new LanguageDetector())->detectPaths([$missing, $english]);

        expect($batch->files())->toHaveCount(2);
        expect($batch->files()[0]->path())->toBe($missing);
        expect($batch->files()[0]->error()?->reason())->toBe(LangidException::FILE_NOT_FOUND);
        expect($batch->files()[1]->detection()?->outcome())->toBe('en');
        expect((new LanguageDetector())->detectPaths([])->files())->toBe([]);

        unlink($english);
        rmdir($directory);
    });

    it('reports an empty directory and a missing directory', function () {
        $directory = sys_get_temp_dir() . '/langid-' . bin2hex(random_bytes(4));
        mkdir($directory);
        $detector = new LanguageDetector();

        expect($detector->detectDirectory($directory)->files())->toBe([]);
        try {
            $detector->detectDirectory($directory . '/absent');
            throw new \RuntimeException('A missing directory was accepted.');
        } catch (LangidException $exception) {
            expect($exception->reason())->toBe(LangidException::FILE_NOT_FOUND);
        }
        rmdir($directory);
    });

    it('does not follow a directory symlink and counts skipped files toward the limit', function () {
        $root = sys_get_temp_dir() . '/langid-' . bin2hex(random_bytes(4));
        $inside = $root . '/inside';
        $outside = $root . '/outside';
        mkdir($root);
        mkdir($inside);
        mkdir($outside);
        file_put_contents($inside . '/note.txt', Samples::texts()['en']);
        file_put_contents($inside . '/photo.png', 'png');
        file_put_contents($inside . '/.hidden.txt', Samples::texts()['fr']);
        file_put_contents($inside . '/brief.docx', 'PK');
        file_put_contents($outside . '/secret.txt', Samples::texts()['de']);
        symlink($outside, $inside . '/linked');

        $detector = new LanguageDetector();
        $batch = $detector->detectDirectory($inside);
        $names = array_map(static fn ($file) => basename($file->path()), $batch->files());

        expect($names)->toContain('note.txt');
        expect($names)->toContain('brief.docx');
        expect($names)->not->toContain('secret.txt');
        expect($names)->not->toContain('photo.png');
        expect($batch->files()[array_search('brief.docx', $names, true)]->error()?->reason())
            ->toBe(LangidException::BINARY_DOCUMENT);

        $limited = new LanguageDetector((new DetectorConfig())->withMaxFiles(2));
        try {
            $limited->detectDirectory($inside, false);
            throw new \RuntimeException('Skipped files were not counted.');
        } catch (LangidException $exception) {
            expect($exception->reason())->toBe(LangidException::TOO_MANY_FILES);
        }

        Samples::removeTree($root);
    });

    it('rejects a truncated utf-16 file and a text file that contains a nul', function () {
        $directory = sys_get_temp_dir() . '/langid-' . bin2hex(random_bytes(4));
        mkdir($directory);
        $truncated = $directory . '/cut.txt';
        $nul = $directory . '/nul.txt';
        file_put_contents($truncated, "\xFF\xFE\x00");
        file_put_contents($nul, Samples::texts()['en'] . "\0");
        $detector = new LanguageDetector();

        expect(fn () => $detector->detectFile($truncated))->toThrow(LangidException::class);
        try {
            $detector->detectFile($truncated);
        } catch (LangidException $exception) {
            expect($exception->reason())->toBe(LangidException::INVALID_ENCODING);
        }
        try {
            $detector->detectFile($nul);
        } catch (LangidException $exception) {
            expect($exception->reason())->toBe(LangidException::BINARY_DOCUMENT);
        }

        unlink($truncated);
        unlink($nul);
        rmdir($directory);
    });
});
