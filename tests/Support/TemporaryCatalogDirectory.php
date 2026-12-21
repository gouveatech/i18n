<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Tests\Support;

final class TemporaryCatalogDirectory
{
    public readonly string $path;

    public function __construct()
    {
        $this->path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gti18n-' . bin2hex(random_bytes(10));
        if (!mkdir($this->path, 0700) && !is_dir($this->path)) {
            throw new \RuntimeException('The temporary catalog directory could not be created.');
        }
    }

    public function write(string $relativePath, string $contents): string
    {
        if ($relativePath === '' || str_contains($relativePath, '..') || str_starts_with($relativePath, DIRECTORY_SEPARATOR)) {
            throw new \InvalidArgumentException('The test path must remain within its temporary directory.');
        }
        $path = $this->path . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath);
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new \RuntimeException('A temporary catalog directory could not be created.');
        }
        if (file_put_contents($path, $contents) === false) {
            throw new \RuntimeException('A temporary catalog could not be written.');
        }
        return $path;
    }

    public function remove(): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $item) {
            if (!$item instanceof \SplFileInfo) {
                throw new \LogicException('Temporary directory iteration returned an unsupported value.');
            }
            if ($item->isDir() && !$item->isLink()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }
        rmdir($this->path);
    }
}
