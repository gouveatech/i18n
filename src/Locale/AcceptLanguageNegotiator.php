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

        // Each supported locale takes its quality from, in order: the most specific range that
        // matches it (exact tag or prefix, RFC 4647 basic filtering, where q=0 excludes); failing
        // that, the best positive range in the same primary language ("pt-PT" can select "pt-BR",
        // "pt-BR" can select "pt"); failing that, "*".
        $candidates = [];
        foreach ($supported as $supportedIndex => $candidate) {
            $language = explode('-', $candidate, 2)[0];
            $specific = [];
            $sameLanguage = [];
            $wildcard = [];
            foreach ($preferences as $preference) {
                $tag = $preference['tag'];
                $match = ['specificity' => count(explode('-', $tag)), 'quality' => $preference['quality'], 'index' => $preference['index']];
                if ($tag === '*') {
                    $wildcard[] = $match;
                } elseif ($candidate === $tag || str_starts_with($candidate, $tag . '-')) {
                    $specific[] = $match;
                } elseif ($preference['quality'] > 0.0 && explode('-', $tag, 2)[0] === $language) {
                    $sameLanguage[] = $match;
                }
            }
            if ($specific !== []) {
                usort($specific, static fn (array $a, array $b): int => ($b['specificity'] <=> $a['specificity'])
                    ?: ($b['quality'] <=> $a['quality'])
                    ?: ($a['index'] <=> $b['index']));
                $effective = $specific[0];
                $tier = 0;
            } elseif ($sameLanguage !== []) {
                usort($sameLanguage, static fn (array $a, array $b): int => ($b['quality'] <=> $a['quality'])
                    ?: ($a['index'] <=> $b['index']));
                $effective = $sameLanguage[0];
                $tier = 1;
            } elseif ($wildcard !== []) {
                $effective = $wildcard[0];
                $tier = 2;
            } else {
                continue;
            }
            if ($effective['quality'] > 0.0) {
                $candidates[] = [
                    'locale' => $candidate,
                    'quality' => $effective['quality'],
                    'index' => $effective['index'],
                    'tier' => $tier,
                    'supportedIndex' => $supportedIndex,
                ];
            }
        }

        if ($candidates !== []) {
            usort($candidates, static fn (array $a, array $b): int => ($b['quality'] <=> $a['quality'])
                ?: ($a['index'] <=> $b['index'])
                ?: ($a['tier'] <=> $b['tier'])
                ?: ($a['supportedIndex'] <=> $b['supportedIndex']));
            return $candidates[0]['locale'];
        }

        return $defaultLocale;
    }
}
