<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Locale;

use InvalidArgumentException;

final class AcceptLanguageNegotiator
{
    /** @param list<string> $supportedLocales */
    public function resolve(?string $header, array $supportedLocales, string $defaultLocale): string
    {
        $defaultLocale = LocaleNormalizer::normalize($defaultLocale);
        $supported = [];
        foreach ($supportedLocales as $locale) {
            $normalized = LocaleNormalizer::normalize($locale);
            if (!in_array($normalized, $supported, true)) {
                $supported[] = $normalized;
            }
        }
        if ($supported === [] || !in_array($defaultLocale, $supported, true)) {
            throw new InvalidArgumentException('Supported locales must be non-empty and contain the default locale.');
        }
        if ($header === null || $header === '' || strlen($header) > 8192) {
            return $defaultLocale;
        }

        $items = explode(',', $header);
        if (count($items) > 64) {
            return $defaultLocale;
        }

        $preferences = [];
        foreach ($items as $index => $item) {
            $parts = explode(';', trim($item));
            $tag = trim($parts[0]);
            if ($tag !== '*' && preg_match('/^[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$/D', $tag) !== 1) {
                continue;
            }

            $quality = 1.0;
            if (count($parts) > 2) {
                continue;
            }
            if (isset($parts[1])) {
                if (preg_match('/^\s*q\s*=\s*(0(?:\.\d{0,3})?|1(?:\.0{0,3})?)\s*$/iD', $parts[1], $match) !== 1) {
                    continue;
                }
                $quality = (float) $match[1];
            }
            if ($tag !== '*') {
                try {
                    $tag = LocaleNormalizer::normalize($tag);
                } catch (\Throwable) {
                    continue;
                }
            }
            $preferences[] = ['tag' => $tag, 'quality' => $quality, 'index' => $index];
        }

        $candidates = [];
        foreach ($supported as $supportedIndex => $candidate) {
            $matching = [];
            foreach ($preferences as $preference) {
                $tag = $preference['tag'];
                $matches = $tag === '*' || $candidate === $tag || str_starts_with($candidate, $tag . '-');
                if ($matches) {
                    $matching[] = [
                        'specificity' => $tag === '*' ? 0 : count(explode('-', $tag)),
                        'quality' => $preference['quality'],
                        'index' => $preference['index'],
                    ];
                }
            }
            if ($matching === []) {
                continue;
            }
            usort($matching, static fn (array $a, array $b): int => ($b['specificity'] <=> $a['specificity'])
                ?: ($b['quality'] <=> $a['quality'])
                ?: ($a['index'] <=> $b['index']));
            $effective = $matching[0];
            if ($effective['quality'] > 0.0) {
                $candidates[] = [
                    'locale' => $candidate,
                    'quality' => $effective['quality'],
                    'index' => $effective['index'],
                    'supportedIndex' => $supportedIndex,
                ];
            }
        }

        if ($candidates !== []) {
            usort($candidates, static fn (array $a, array $b): int => ($b['quality'] <=> $a['quality'])
                ?: ($a['index'] <=> $b['index'])
                ?: ($a['supportedIndex'] <=> $b['supportedIndex']));
            return $candidates[0]['locale'];
        }

        return $defaultLocale;
    }
}
