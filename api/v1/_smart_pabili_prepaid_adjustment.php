<?php
declare(strict_types=1);

/**
 * An online-paid customer may have a higher actual store receipt, but this
 * is NOT a rider COD debt. The difference is an explicit customer-approved
 * AYOO Pay charge, backed by verified PayMongo top-ups.
 *
 * Pure calculation only: it never debits wallets or authorizes payments.
 */
function ayooSpV3PrepaidShortfallCents(string $paymentMethod,int $collected,int $refunded,int $final):int
{
    if(!in_array($paymentMethod,['wallet','gcash','maya','shopeepay','qrph','card','bpi','ubp'],true))
        return 0;
    if($collected<0||$refunded<0||$refunded>$collected||$final<1)
        throw new InvalidArgumentException('Invalid prepaid order totals.');
    return max(0,$final-($collected-$refunded));
}
