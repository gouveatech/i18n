<?php

declare(strict_types=1);

namespace GouveaTech\I18n\Translation;

enum MissingTranslationBehavior: string
{
    case RETURN_KEY = 'return_key';
    case THROW_EXCEPTION = 'throw_exception';
}
