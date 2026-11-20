<?php
declare(strict_types=1);

/**
 * Rider's physical COD cash is a job record, never a second wallet cashout.
 * This is presentation-only: payout eligibility is determined by the
 * authoritative cash-backed payout ledger and not by these display totals.
 */
function ayooRiderFinanceDeliveryIncomeView(array $delivery,float $applied):array
{
    $earned=(float)($delivery['delivery_fee']??0);
    if(!is_finite($earned)||$earned<0||!is_finite($applied)||$applied<0)
        throw new InvalidArgumentException('Invalid rider finance display amount.');
    $cod=(string)($delivery['payment_method']??'')==='cod';
    $delivery['earnings_applied_to_cod']=$applied;
    $delivery['cash_retained_earning']=$cod?$earned:0.0;
    $delivery['withdrawable_earning']=$cod?0.0:max(0.0,$earned-$applied);
    return $delivery;
}
