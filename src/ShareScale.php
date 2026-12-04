<?php

declare(strict_types=1);

namespace Rumenx\PhpLangid;

/**
 * Integer scale used for reported shares.
 *
 * Percent values are 0 to 100 and sum to 100. Basis point values are
 * 0 to 10000 and sum to 10000. Both use the largest-remainder method.
 */
enum ShareScale: string
{
    case Percent = 'percent';
    case BasisPoints = 'basis_points';
}
