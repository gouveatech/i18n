<?php

declare(strict_types=1);

/**
 * Installs the package as a consumer would: archives the committed HEAD with `git archive` (what GitHub serves
 * as the dist ZIP of a tag, honouring export-ignore), installs it in a temporary project that requires only
 * gouveatech/i18n, checks the distributed file set, runs the example, and runs a smoke test proving that the
 * optional integrations stay optional during install and autoload, with and without an authoritative classmap.
 * Commit first: uncommitted changes are not part of the archive. Usage: php scripts/consumer-check.php
 */

$root = dirname(__DIR__);
$work = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-i18n-consumer-' . bin2hex(random_bytes(4));
if (!mkdir($work . DIRECTORY_SEPARATOR . 'app', 0700, true)) {
    fwrite(STDERR, "Could not create the consumer directory.\n");
    exit(2);
}

/**
 * @param list<string> $command
 * @return array{int, string}
 */
function runCommand(array $command, string $cwd): array
{
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
    if (!is_resource($process)) {
        fwrite(STDERR, 'Could not start: ' . $command[0] . "\n");
        exit(2);
    }
    $out = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), $out];
}

function failCheck(string $message, string $output = ''): never
{
    fwrite(STDERR, $message . "\n" . $output . "\n");
    exit(1);
}

function composerBinary(): string
{
    $names = PHP_OS_FAMILY === 'Windows' ? ['composer.bat', 'composer.cmd', 'composer.exe'] : ['composer'];
    foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
        foreach ($names as $name) {
            $candidate = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $name;
            if ($directory !== '' && is_file($candidate)) {
                return $candidate;
            }
        }
    }
    failCheck('Composer was not found on PATH.');
}

function removeTree(string $path): void
{
    if (is_link($path) || is_file($path)) {
        @unlink($path);

        return;
    }
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            removeTree($path . DIRECTORY_SEPARATOR . $entry);
        }
    }
    @rmdir($path);
}

// Child PHP processes see the same ext-intl availability as this one, even when it was enabled with -d.
$php = [PHP_BINARY];
[, $childIntl] = runCommand([PHP_BINARY, '-r', 'echo extension_loaded("intl") ? 1 : 0;'], $root);
if (extension_loaded('intl') && trim($childIntl) !== '1') {
    $php = [PHP_BINARY, '-d', 'extension=intl'];
}
echo 'ext-intl: ', extension_loaded('intl') ? 'loaded' : 'absent', PHP_EOL;

$composer = composerBinary();
$zip = $work . DIRECTORY_SEPARATOR . 'i18n.zip';
[$code, $out] = runCommand(['git', 'archive', '--format=zip', '--prefix=i18n/', '--output=' . $zip, 'HEAD'], $root);
if ($code !== 0 || !is_file($zip)) {
    failCheck('git archive failed', $out);
}

$metadata = json_decode((string) file_get_contents($root . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
if (!is_array($metadata) || !is_array($metadata['require'] ?? null) || !is_array($metadata['autoload'] ?? null)) {
    failCheck('composer.json lacks require or autoload');
}
$consumer = [
    'name' => 'consumer/i18n-check',
    'repositories' => [
        ['type' => 'package', 'package' => [
            'name' => $metadata['name'],
            'version' => '0.1.0',
            'dist' => ['type' => 'zip', 'url' => $zip],
            'require' => $metadata['require'],
            'autoload' => $metadata['autoload'],
        ]],
    ],
    // Only the package itself: Core, Validator, MVC, Multitenant and Money stay absent.
    'require' => ['gouveatech/i18n' => '0.1.0'],
    'minimum-stability' => 'stable',
    'prefer-stable' => true,
    'config' => ['allow-plugins' => false],
];
file_put_contents($work . '/app/composer.json', json_encode($consumer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
[$code, $out] = runCommand([$composer, 'install', '--no-interaction', '--no-progress', '--prefer-dist'], $work . '/app');
if ($code !== 0) {
    failCheck('consumer install failed', $out);
}
[$code, $out] = runCommand([$composer, 'audit', '--locked', '--no-interaction'], $work . '/app');
if ($code !== 0) {
    failCheck('consumer audit failed', $out);
}
$vendorPackages = array_values(array_diff(scandir($work . '/app/vendor/gouveatech') ?: [], ['.', '..']));
if ($vendorPackages !== ['i18n']) {
    failCheck('the consumer installed more than gouveatech/i18n: ' . implode(', ', $vendorPackages));
}

$installed = $work . '/app/vendor/gouveatech/i18n';
foreach (['src/Translation/Translator.php', 'src/Catalog/FileCatalogLoader.php', 'src/Integration/Core/I18nServiceProvider.php', 'examples/basic.php', 'examples/catalogs/pt-BR/messages.json', 'ARCHITECTURE.md', 'docs/API.md', 'docs/INTEGRATION.md', 'README.md', 'LICENSE', 'SECURITY.md', 'THREAT-MODEL.md', 'CHANGELOG.md'] as $expected) {
    if (!is_file($installed . '/' . $expected)) {
        failCheck('missing from the distributed package: ' . $expected);
    }
}
foreach (['tests', 'scripts', '.github', 'composer.lock', 'phpunit.xml.dist', 'phpstan.neon.dist', 'docs/mission', 'vendor', '.gt-agentes', '.phpstan-cache', '.phpunit.cache'] as $unexpected) {
    if (file_exists($installed . '/' . $unexpected)) {
        failCheck('must not be distributed: ' . $unexpected);
    }
}

$smoke = <<<'PHP'
<?php
declare(strict_types=1);
require __DIR__ . '/vendor/autoload.php';
use GouveaTech\I18n\Catalog\FileCatalogLoader;
use GouveaTech\I18n\Exception\IntlExtensionRequiredException;
use GouveaTech\I18n\Exception\InvalidCatalogException;
use GouveaTech\I18n\Locale\AcceptLanguageNegotiator;
use GouveaTech\I18n\Locale\LocaleContext;
use GouveaTech\I18n\Translation\Translator;
use GouveaTech\I18n\Translation\TranslatorConfig;
$examples = __DIR__ . '/vendor/gouveatech/i18n/examples/catalogs';
$translator = new Translator(new FileCatalogLoader($examples), new LocaleContext(), new TranslatorConfig('en-US', 'en-US'));
$bad = sys_get_temp_dir() . '/gt-i18n-smoke-' . bin2hex(random_bytes(4));
mkdir($bad . '/en', 0700, true);
file_put_contents($bad . '/en/messages.json', '{"a":"x","a":"y"}');
$plural = static function () use ($translator): bool {
    try {
        return $translator->plural('cart.items', 2, locale: 'pt-BR') !== '';
    } catch (IntlExtensionRequiredException) {
        return !extension_loaded('intl');
    }
};
$checks = [
    'translate' => $translator->translate('greeting.welcome', ['name' => 'Ada'], locale: 'pt-BR') !== 'greeting.welcome',
    'plural follows ext-intl' => $plural(),
    'negotiation' => (new AcceptLanguageNegotiator())->resolve('pt-PT', ['en-US', 'pt-BR'], 'en-US') === 'pt-BR',
    'duplicate json refused' => (static function () use ($bad): bool { try { (new FileCatalogLoader($bad))->load('en', 'messages'); return false; } catch (InvalidCatalogException) { return true; } })(),
    'optional packages absent' => !class_exists(\GouveaTech\Core\Container\Container::class) && !class_exists(\GouveaTech\Validator\Validator::class)
        && !class_exists(\GouveaTech\Mvc\View\ViewRenderer::class) && !class_exists(\GouveaTech\Money\Money::class) && !class_exists(\GouveaTech\Multitenant\TenantId::class),
    'core integration not loaded by ordinary use' => !class_exists(\GouveaTech\I18n\Integration\Core\I18nServiceProvider::class, false),
];
unlink($bad . '/en/messages.json');
rmdir($bad . '/en');
rmdir($bad);
foreach ($checks as $name => $ok) { echo ($ok ? 'ok  ' : 'FAIL ') . $name . PHP_EOL; }
exit(in_array(false, $checks, true) ? 1 : 0);
PHP;
file_put_contents($work . '/app/smoke.php', $smoke);

foreach (['default autoloader' => null, 'authoritative classmap' => '--classmap-authoritative'] as $mode => $flag) {
    if ($flag !== null) {
        [$code, $out] = runCommand([$composer, 'dump-autoload', $flag, '--no-interaction'], $work . '/app');
        if ($code !== 0) {
            failCheck('composer dump-autoload ' . $flag . ' failed', $out);
        }
    }
    echo '-- ', $mode, PHP_EOL;
    [$code, $out] = runCommand([...$php, $installed . '/examples/basic.php'], $work . '/app');
    if ($code !== 0) {
        failCheck('example failed from the installed package', $out);
    }
    echo 'ok  examples/basic.php', PHP_EOL;
    [$code, $out] = runCommand([...$php, $work . '/app/smoke.php'], $work . '/app');
    echo $out;
    if ($code !== 0) {
        failCheck('consumer smoke test failed against the installed package (' . $mode . ')');
    }
    // The full public-API homologation, run against the installed copy (scripts/ itself is not distributed).
    [$code, $out] = runCommand([...$php, $root . '/scripts/release-homologation.php', $work . '/app/vendor/autoload.php'], $work . '/app');
    echo $out;
    if ($code !== 0) {
        failCheck('release homologation failed against the installed package (' . $mode . ')');
    }
}

removeTree($work);
echo "consumer check passed\n";
