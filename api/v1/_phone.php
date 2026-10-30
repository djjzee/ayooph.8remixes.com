<?php
declare(strict_types=1);

/** Match the same Philippine mobile number in legacy and +63 account formats. */
function ayooMobileLoginVariants(string $identifier): array
{
    if (!preg_match('/^[+0-9\s().-]+$/', $identifier)) return array_fill(0, 4, $identifier);
    $digits = preg_replace('/\D/', '', $identifier);
    if (strlen($digits) === 12 && str_starts_with($digits, '63')) $digits = substr($digits, 2);
    if (strlen($digits) === 11 && str_starts_with($digits, '0')) $digits = substr($digits, 1);
    if (!preg_match('/^9[0-9]{9}$/', $digits)) return array_fill(0, 4, $identifier);
    return ['+63' . $digits, '0' . $digits, $digits, '63' . $digits];
}
