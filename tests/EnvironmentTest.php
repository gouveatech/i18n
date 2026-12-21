<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Formatter and plural tests branch on ext-intl. CI declares which branch a job must take with
 * GT_I18N_EXPECT_INTL, so an extension that silently failed to load cannot turn the intl matrix
 * into a second "without intl" run.
 */
final class EnvironmentTest extends TestCase
{
    public function testIntlAvailabilityMatchesTheDeclaredExpectation(): void
    {
        $expected = getenv('GT_I18N_EXPECT_INTL');
        if ($expected === false || $expected === '') {
            self::assertSame(extension_loaded('intl'), class_exists(\NumberFormatter::class));
            return;
        }
        self::assertContains($expected, ['0', '1'], 'GT_I18N_EXPECT_INTL must be 0 or 1.');
        self::assertSame($expected === '1', extension_loaded('intl'), 'ext-intl availability differs from GT_I18N_EXPECT_INTL.');
    }
}
