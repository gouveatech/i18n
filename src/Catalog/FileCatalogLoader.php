<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Catalog;

use GouveaTech\I18n\Exception\InvalidCatalogException;
use GouveaTech\I18n\Locale\LocaleNormalizer;
use JsonException;
use Throwable;

/**
 * Loads trusted PHP or JSON catalogs from root/<locale>/<domain>.{json,php}.
 *
 * Each instance parses a catalog file once and reuses the immutable result; only catalogs that
 * exist are kept, so memory stays bounded by the files under the root. Create a new loader to
 * pick up edited files in a long-running worker.
 */
final class FileCatalogLoader implements CatalogLoaderInterface
{
    private readonly string $root;

    /** @var array<string, Catalog> */
    private array $loaded = [];

    public function __construct(string $root, private readonly int $maxBytes = 1048576)
    {
        $canonicalRoot = realpath($root);
        if ($canonicalRoot === false || !is_dir($canonicalRoot)) {
            throw new InvalidCatalogException('The catalog root must be an existing directory.');
        }
        if ($maxBytes < 1 || $maxBytes > Catalog::MAX_TOTAL_BYTES) {
            throw new InvalidCatalogException('The catalog byte limit must be between 1 and 4194304.');
        }
        $this->root = rtrim($canonicalRoot, DIRECTORY_SEPARATOR);
    }

    public function load(string $locale, string $domain): ?Catalog
    {
        $locale = LocaleNormalizer::normalize($locale);
        Catalog::assertDomain($domain);
        $cacheKey = $locale . '/' . $domain;
        if (isset($this->loaded[$cacheKey])) {
            return $this->loaded[$cacheKey];
        }
        $catalog = $this->read($locale, $domain);
        if ($catalog !== null) {
            $this->loaded[$cacheKey] = $catalog;
        }
        return $catalog;
    }

    private function read(string $locale, string $domain): ?Catalog
    {
        $localeDirectory = $this->root . DIRECTORY_SEPARATOR . $locale;
        if (is_link($localeDirectory)) {
            throw new InvalidCatalogException('Catalog locale directories cannot be symbolic links.');
        }
        if (!is_dir($localeDirectory)) {
            return null;
        }

        $candidates = [];
        foreach (['json', 'php'] as $extension) {
            $candidate = $localeDirectory . DIRECTORY_SEPARATOR . $domain . '.' . $extension;
            if (file_exists($candidate) || is_link($candidate)) {
                $candidates[] = [$candidate, $extension];
            }
        }
        if (count($candidates) > 1) {
            throw new InvalidCatalogException('A locale/domain pair cannot have both JSON and PHP catalogs.');
        }
        if ($candidates === []) {
            return null;
        }

        [$path, $extension] = $candidates[0];
        if (is_link($path)) {
            throw new InvalidCatalogException('Catalog files cannot be symbolic links.');
        }
        $canonicalPath = realpath($path);
        $rootPrefix = $this->root . DIRECTORY_SEPARATOR;
        if ($canonicalPath === false || !str_starts_with($canonicalPath, $rootPrefix) || !is_file($canonicalPath)) {
            throw new InvalidCatalogException('The catalog path escapes its configured root.');
        }
        $size = filesize($canonicalPath);
        if ($size === false || $size > $this->maxBytes) {
            throw new InvalidCatalogException('The catalog exceeds the configured size limit.');
        }

        try {
            if ($extension === 'php') {
                /** @var mixed $messages Trusted PHP catalog return value. */
                $messages = require $canonicalPath;
            } else {
                $contents = self::readBounded($canonicalPath, $this->maxBytes);
                $messages = json_decode($contents, true, 64, JSON_THROW_ON_ERROR);
                self::assertUnambiguousJson($contents);
            }
        } catch (JsonException $exception) {
            throw new InvalidCatalogException('The JSON catalog is invalid.', 0, $exception);
        } catch (Throwable $exception) {
            if ($exception instanceof InvalidCatalogException) {
                throw $exception;
            }
            throw new InvalidCatalogException('The catalog could not be loaded.', 0, $exception);
        }
        if (!is_array($messages)) {
            throw new InvalidCatalogException('A catalog file must return a JSON object or PHP array.');
        }

        return new Catalog($locale, $domain, $messages);
    }

    /**
     * json_decode() keeps the last of duplicate member names and turns JSON arrays into maps with
     * numeric keys; both would silently change which message a key resolves to. The document has
     * already been decoded successfully, so a token scan over strings and structural characters
     * is enough to reject them.
     */
    private static function assertUnambiguousJson(string $contents): void
    {
        if (preg_match_all('/"(?:[^"\\\\]|\\\\.)*+"|[{}\[\],]/', $contents, $tokens) === false) {
            throw new InvalidCatalogException('The JSON catalog could not be scanned.');
        }
        /** @var list<array{keys: array<string, true>, expectKey: bool}> $objects */
        $objects = [];
        foreach ($tokens[0] as $position => $token) {
            if ($position === 0 && $token !== '{') {
                throw new InvalidCatalogException('A JSON catalog must be an object.');
            }
            if ($token === '[') {
                throw new InvalidCatalogException('JSON catalogs cannot contain arrays; use objects with named keys.');
            }
            if ($token === '{') {
                $objects[] = ['keys' => [], 'expectKey' => true];
            } elseif ($token === '}') {
                array_pop($objects);
            } elseif ($token === ',') {
                if ($objects !== []) {
                    $objects[array_key_last($objects)]['expectKey'] = true;
                }
            } elseif ($objects !== [] && $objects[array_key_last($objects)]['expectKey']) {
                $top = array_key_last($objects);
                $name = json_decode($token, false, 1, JSON_THROW_ON_ERROR);
                if (!is_string($name)) {
                    throw new InvalidCatalogException('The JSON catalog could not be scanned.');
                }
                if (isset($objects[$top]['keys'][$name])) {
                    throw new InvalidCatalogException('A JSON catalog object cannot repeat a member name.');
                }
                $objects[$top]['keys'][$name] = true;
                $objects[$top]['expectKey'] = false;
            }
        }
    }

    private static function readBounded(string $path, int $maxBytes): string
    {
        $stream = @fopen($path, 'rb');
        if ($stream === false) {
            throw new InvalidCatalogException('The catalog file could not be opened.');
        }
        try {
            $contents = stream_get_contents($stream, $maxBytes + 1);
            if ($contents === false || strlen($contents) > $maxBytes) {
                throw new InvalidCatalogException('The catalog exceeds the configured size limit.');
            }
            return $contents;
        } finally {
            fclose($stream);
        }
    }
}
