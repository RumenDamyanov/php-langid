# Directory

```php
use Rumenx\PhpLangid\LanguageDetector;

$detector = new LanguageDetector();
$batch = $detector->detectDirectory('/documents');

foreach ($batch->detected() as $file) {
    $detection = $file->detection();
    echo $file->path() . ' ' . $detection->primary()->code();
    if (!$detection->isDecisive()) {
        echo ' mixed';
    }
    echo PHP_EOL;
}

foreach ($batch->errors() as $file) {
    echo $file->path() . ' ' . $file->error()->reason() . PHP_EOL;
}
```

PDF files in that directory show up under `errors()` with reason `binary_document`. Extract their text and pass it to `detect()`.
