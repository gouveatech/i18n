<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Tests\Locale;

use Fiber;
use GouveaTech\I18n\Exception\InvalidLocaleException;
use GouveaTech\I18n\Locale\AcceptLanguageNegotiator;
use GouveaTech\I18n\Locale\LocaleContext;
use GouveaTech\I18n\Locale\LocaleNormalizer;
use PHPUnit\Framework\TestCase;

final class LocaleTest extends TestCase
{
    public function testLocaleNormalizationAndValidation(): void
    {
        self::assertSame('pt-BR', LocaleNormalizer::normalize('pt_br'));
        self::assertSame('zh-Hant-TW', LocaleNormalizer::normalize('ZH-hANT-tw'));
        $this->expectException(InvalidLocaleException::class);
        LocaleNormalizer::normalize('../pt-BR');
    }

    public function testNegotiationHonorsQualityAndHeaderOrder(): void
    {
        $negotiator = new AcceptLanguageNegotiator();
        self::assertSame('es-ES', $negotiator->resolve('fr;q=0.4, es-ES;q=0.9, pt-BR;q=0.9', ['pt-BR', 'es-ES', 'en-US'], 'en-US'));
        self::assertSame('en-US', $negotiator->resolve('pt-BR;q=0, *;q=0.2', ['pt-BR', 'en-US'], 'en-US'));
        self::assertSame('pt-BR', $negotiator->resolve('pt;q=0.8', ['pt-BR', 'en-US'], 'en-US'));
        self::assertSame('en-US', $negotiator->resolve('pt-BR;q=0, pt;q=0.9', ['pt-BR', 'en-US'], 'en-US'));
    }

    public function testMalformedOrOversizedHeadersUseTheConfiguredDefault(): void
    {
        $negotiator = new AcceptLanguageNegotiator();
        self::assertSame('en-US', $negotiator->resolve('xx;q=wat,pt-BR;z=1', ['pt-BR', 'en-US'], 'en-US'));
        self::assertSame('en-US', $negotiator->resolve(str_repeat('a', 8193), ['pt-BR', 'en-US'], 'en-US'));
    }

    public function testNestedContextRestoresPreviousLocaleOnException(): void
    {
        $context = new LocaleContext();
        $observed = [];
        $context->run('pt-BR', function () use ($context, &$observed): void {
            try {
                $context->run('es-ES', static function (): void {
                    throw new \RuntimeException('synthetic');
                });
            } catch (\RuntimeException) {
            }
            $observed[] = $context->current();
        });
        self::assertSame(['pt-BR'], $observed);
        self::assertNull($context->current());
    }

    public function testLocaleStacksAreIsolatedBetweenFibers(): void
    {
        $context = new LocaleContext();
        $first = new Fiber(static function () use ($context): mixed {
            return $context->run('pt-BR', static function () use ($context): string {
                Fiber::suspend($context->current());
                return (string) $context->current();
            });
        });
        $second = new Fiber(static function () use ($context): mixed {
            return $context->run('es-ES', static function () use ($context): string {
                Fiber::suspend($context->current());
                return (string) $context->current();
            });
        });

        self::assertSame('pt-BR', $first->start());
        self::assertSame('es-ES', $second->start());
        self::assertNull($context->current());
        $first->resume();
        $second->resume();
        self::assertSame('pt-BR', $first->getReturn());
        self::assertSame('es-ES', $second->getReturn());
        self::assertNull($context->current());
    }
}
