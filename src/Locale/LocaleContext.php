<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Locale;

use Fiber;
use LogicException;
use WeakMap;

/** Locale stack scoped to this object and the current Fiber. */
final class LocaleContext implements LocaleContextInterface
{
    /** @var list<string> */
    private array $mainStack = [];

    /** @var WeakMap<object, list<string>> */
    private WeakMap $fiberStacks;

    public function __construct()
    {
        $this->fiberStacks = new WeakMap();
    }

    public function current(): ?string
    {
        $fiber = Fiber::getCurrent();
        $stack = $fiber === null ? $this->mainStack : ($this->fiberStacks[$fiber] ?? []);
        return $stack === [] ? null : $stack[array_key_last($stack)];
    }

    public function run(string $locale, callable $callback): mixed
    {
        $locale = LocaleNormalizer::normalize($locale);
        $fiber = Fiber::getCurrent();
        if ($fiber === null) {
            $this->mainStack[] = $locale;
        } else {
            $stack = isset($this->fiberStacks[$fiber]) ? $this->fiberStacks[$fiber] : [];
            $stack[] = $locale;
            $this->fiberStacks[$fiber] = $stack;
        }

        try {
            return $callback($locale);
        } finally {
            if ($fiber === null) {
                $popped = array_pop($this->mainStack);
            } else {
                $stack = $this->fiberStacks[$fiber];
                $popped = array_pop($stack);
                if ($stack === []) {
                    unset($this->fiberStacks[$fiber]);
                } else {
                    $this->fiberStacks[$fiber] = $stack;
                }
            }

            if ($popped !== $locale) {
                throw new LogicException('Locale context stack order was corrupted.');
            }
        }
    }
}
