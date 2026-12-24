<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\RangeValidator;

/** Fängt vertippte Jahre ab. Aus "26" macht der Browser sonst das Jahr 0026, und die Rechnung fehlt in 2026. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class Datum extends Range
{
    public function __construct(?array $groups = null)
    {
        parent::__construct(notInRangeMessage: 'Bitte das Jahr prüfen und vierstellig eingeben.', min: '1950-01-01', max: '2100-12-31', groups: $groups);
    }

    public function validatedBy(): string
    {
        return RangeValidator::class;
    }
}
