# Basic usage

```php
use Rumenx\PhpLangid\DetectorConfig;
use Rumenx\PhpLangid\IndexMode;
use Rumenx\PhpLangid\LanguageDetector;

$detector = new LanguageDetector(
    (new DetectorConfig())->withIndexMode(IndexMode::Language)
);

$result = $detector->detect(file_get_contents('article.txt'));

if ($result->isDecisive()) {
    printf("%s (%s) %d%%\n", $result->language()->name(), $result->language()->code(), $result->language()->share());
} else {
    foreach ($result->languages() as $language) {
        printf("%s %d%%\n", $language->code(), $language->share());
    }
}
```

`outcome()` is the code string or the indexed array, depending on `isDecisive()`.
