<?php

declare(strict_types=1);

use GouveaTech\I18n\Catalog\FileCatalogLoader;
use GouveaTech\I18n\Locale\LocaleContext;
use GouveaTech\I18n\Translation\Translator;
use GouveaTech\I18n\Translation\TranslatorConfig;

$directory = __DIR__;
$autoload = null;
for ($attempt = 0; $attempt < 8; $attempt++) {
    $candidate = $directory . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    if (is_file($candidate)) {
        $autoload = $candidate;
        break;
    }
    $parent = dirname($directory);
    if ($parent === $directory) {
        break;
    }
    $directory = $parent;
}
if ($autoload === null) {
    throw new RuntimeException('Run this example from a Composer consumer with vendor/autoload.php.');
}
require $autoload;

$catalogs = new FileCatalogLoader(__DIR__ . '/catalogs');
$context = new LocaleContext();
$translator = new Translator(
    $catalogs,
    $context,
    new TranslatorConfig(defaultLocale: 'en-US', fallbackLocale: 'en-US'),
);

$context->run('pt-BR', static function () use ($translator): void {
    echo $translator->translate('greeting.welcome', ['name' => 'Ada']) . PHP_EOL;
    $items = extension_loaded('intl')
        ? $translator->plural('cart.items', 2)
        : $translator->translate('cart.items', ['count' => 2]);
    echo $items . PHP_EOL;
});

echo $translator->translate('greeting.welcome', ['name' => 'Grace'], locale: 'en-US') . PHP_EOL;
