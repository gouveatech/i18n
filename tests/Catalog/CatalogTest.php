<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Tests\Catalog;

use GouveaTech\I18n\Catalog\Catalog;
use GouveaTech\I18n\Catalog\FileCatalogLoader;
use GouveaTech\I18n\Exception\InvalidCatalogException;
use GouveaTech\I18n\Tests\Support\TemporaryCatalogDirectory;
use PHPUnit\Framework\TestCase;

final class CatalogTest extends TestCase
{
    private TemporaryCatalogDirectory $directory;

    protected function setUp(): void
    {
        $this->directory = new TemporaryCatalogDirectory();
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    public function testLoadsNestedJsonAndTrustedPhpCatalogs(): void
    {
        $this->directory->write('pt-BR/messages.json', '{"account":{"title":"Olá"}}');
        $this->directory->write('en-US/messages.php', "<?php return ['account' => ['title' => 'Hello']];");
        $loader = new FileCatalogLoader($this->directory->path);

        self::assertSame('Olá', $loader->load('pt-BR', 'messages')?->find('account.title'));
        self::assertSame('Hello', $loader->load('en-US', 'messages')?->find('account.title'));
    }

    public function testRejectsInvalidJsonAndUtf8(): void
    {
        $this->directory->write('pt-BR/messages.json', '{invalid');
        $loader = new FileCatalogLoader($this->directory->path);
        try {
            $loader->load('pt-BR', 'messages');
            self::fail('Invalid JSON should fail closed.');
        } catch (InvalidCatalogException) {
        }

        self::expectException(InvalidCatalogException::class);
        new Catalog('pt-BR', 'messages', ['bad' => "\xFF"]);
    }

    public function testRejectsOversizedCatalogBeforeParsing(): void
    {
        $this->directory->write('en-US/messages.json', '{"x":"123456789"}');
        $this->expectException(InvalidCatalogException::class);
        (new FileCatalogLoader($this->directory->path, 8))->load('en-US', 'messages');
    }

    public function testRejectsAmbiguousPhpAndJsonCatalogs(): void
    {
        $this->directory->write('en-US/messages.json', '{"hello":"Hello"}');
        $this->directory->write('en-US/messages.php', "<?php return ['hello' => 'Hello'];");
        $this->expectException(InvalidCatalogException::class);
        (new FileCatalogLoader($this->directory->path))->load('en-US', 'messages');
    }

    public function testRejectsPluralCatalogWithoutOtherForm(): void
    {
        $this->expectException(InvalidCatalogException::class);
        new Catalog('en-US', 'messages', ['items' => ['one' => 'one']]);
    }

    public function testRejectsCatalogsAboveTheAggregateByteLimit(): void
    {
        $message = str_repeat('x', 65536);
        $catalog = [];
        for ($index = 0; $index < 65; $index++) {
            $catalog['message' . $index] = $message;
        }
        $this->expectException(InvalidCatalogException::class);
        new Catalog('en-US', 'messages', $catalog);
    }

    public function testRejectsSymlinkEscapeWhenSupported(): void
    {
        $outside = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gti18n-outside-' . bin2hex(random_bytes(8)) . '.json';
        file_put_contents($outside, '{"secret":"outside"}');
        $localeDirectory = $this->directory->path . DIRECTORY_SEPARATOR . 'en-US';
        mkdir($localeDirectory);
        $link = $localeDirectory . DIRECTORY_SEPARATOR . 'messages.json';
        if (!function_exists('symlink') || !@symlink($outside, $link)) {
            unlink($outside);
            self::skipUnlessSymlinksAreRequired();
        }
        try {
            $this->expectException(InvalidCatalogException::class);
            (new FileCatalogLoader($this->directory->path))->load('en-US', 'messages');
        } finally {
            unlink($outside);
        }
    }

    public function testRejectsSymlinkedLocaleDirectoryWhenSupported(): void
    {
        $outside = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gti18n-outside-' . bin2hex(random_bytes(8));
        mkdir($outside);
        file_put_contents($outside . DIRECTORY_SEPARATOR . 'messages.json', '{"secret":"outside"}');
        $link = $this->directory->path . DIRECTORY_SEPARATOR . 'en-US';
        if (!function_exists('symlink') || !@symlink($outside, $link)) {
            unlink($outside . DIRECTORY_SEPARATOR . 'messages.json');
            rmdir($outside);
            self::skipUnlessSymlinksAreRequired();
        }
        try {
            $this->expectException(InvalidCatalogException::class);
            (new FileCatalogLoader($this->directory->path))->load('en-US', 'messages');
        } finally {
            unlink($outside . DIRECTORY_SEPARATOR . 'messages.json');
            rmdir($outside);
        }
    }

    /** CI sets GT_I18N_REQUIRE_SYMLINKS=1 where symlinks work, so this essential check never skips there. */
    private static function skipUnlessSymlinksAreRequired(): void
    {
        if (getenv('GT_I18N_REQUIRE_SYMLINKS') === '1') {
            self::fail('Symlink creation failed although GT_I18N_REQUIRE_SYMLINKS=1 requires this regression to run.');
        }
        self::markTestSkipped('The current platform does not allow creating a symlink for this regression.');
    }
}
