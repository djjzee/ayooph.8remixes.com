<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2).'/config/environment.php';

/** Numeric marker stored beside every money-bearing record. */
function ayooFinancialLivemode(): int
{
    return ayooPaymentMode() === 'live' ? 1 : 0;
}

/** Safe SQL predicate for a table or alias that owns financial_livemode. */
function ayooFinancialModePredicate(string $alias): string
{
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $alias)) {
        throw new InvalidArgumentException('Invalid financial table alias.');
    }
    return $alias.'.financial_livemode='.ayooFinancialLivemode();
}

/** Safe SQL predicate for records that use the shorter livemode column. */
function ayooLivemodePredicate(string $alias): string
{
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $alias)) {
        throw new InvalidArgumentException('Invalid payment table alias.');
    }
    return $alias.'.livemode='.ayooFinancialLivemode();
}
