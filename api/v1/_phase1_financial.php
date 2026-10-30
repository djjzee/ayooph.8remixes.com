<?php
declare(strict_types=1);
/** AYOO versioned production financial settings and shared commission engine. */
require_once __DIR__.'/_phase3_finance.php';

function ayooPhase1Definition(): array
{
    return [
        'commissions' => ['title'=>'Commissions & Platform Fees', 'fields'=>[
            'vendor_commission_enabled'=>['Vendor Commission Enabled','boolean','1','','Enable merchandise commission on new orders.'],
            'rider_commission_enabled'=>['Rider Commission Enabled','boolean','1','','Enable delivery-fee commission on new rider earnings.'],
            'customer_platform_fee_enabled'=>['Customer Platform Fee Enabled','boolean','1','','Enable customer platform fees on new quotes.'],
            'customer_platform_fee_scope'=>['Platform Fee Scope','select','per_checkout','', 'Charge fixed fee once per checkout or each store.', ['per_checkout'=>'Per Checkout','per_store'=>'Per Store']],
            'customer_platform_fee_min'=>['Minimum Platform Fee','money','0','PHP','Optional minimum for chargeable platform fee.'],
            'customer_platform_fee_max'=>['Maximum Platform Fee (0 = no cap)','money','0','PHP','Zero = unlimited cap.'],
            'vendor_commission_pct'=>['Vendor Commission','percent','15','%','Percentage of vendor merchandise subtotal retained by AYOO.'],
            'rider_commission_pct'=>['Rider Commission','percent','10','%','Percentage of customer delivery fee retained by AYOO.'],
            'customer_platform_fee_type'=>['Customer Platform Fee Type','select','fixed','', 'Select fixed, percentage, or both.',['fixed'=>'Fixed','percentage'=>'Percentage','both'=>'Both']],
            'customer_platform_fee_fixed'=>['Customer Platform Fee','money','10','PHP','Fixed amount charged to the customer.'],
            'customer_platform_fee_pct'=>['Customer Platform Fee Percentage','percent','0','%','Applied to merchandise subtotal.'],
        ]],
        'delivery' => ['title'=>'Delivery & Distance Pricing','fields'=>[
            'base_delivery_fee'=>['Base Delivery Fee','money','40','PHP','Includes the configured delivery distance.'],
            'included_delivery_km'=>['Included Delivery Distance','distance','2','KM','Distance included in base delivery fee.'],
            'additional_started_km_fee'=>['Additional Started KM Fee','money','10','PHP/KM','Charged per started KM beyond included distance.'],
            'rider_search_radius_km'=>['Rider Search Radius','distance','3','KM','Initial rider search distance on roads.'],
            'rider_search_max_radius_km'=>['Maximum Rider Search Radius','distance','12','KM','Maximum rider-to-vendor routed pickup distance.'],
            'rider_search_expansion_step_km'=>['Search Radius Expansion Step','distance','3','KM','Kilometers added after each offer window.'],
            'rider_search_expansion_seconds'=>['Search Radius Expansion Interval','integer','60','seconds','Expand distance when a booking remains unaccepted.'],
            'rider_max_pickup_incentive_php'=>['Maximum Pickup Incentive','money','50','PHP','Maximum AYOO-funded pickup distance pay.'],
            'max_delivery_distance_km'=>['Maximum Delivery Distance','distance','15','KM','Maximum allowed delivery route distance.'],
            'included_pickup_km'=>['Included Rider Pickup Distance','distance','2','KM','Rider-to-pickup distance before incentive starts.'],
            'extra_pickup_pay_per_started_km'=>['Extra Pickup Pay','money','10','PHP/KM','AYOO-funded pay per started KM beyond free pickup distance.'],
        ]],
        'smart_pabili' => ['title'=>'Smart Pabili Customer Approval','fields'=>[
            'smart_pabili_price_buffer_pct'=>['Default Estimated Price Approval Buffer','percent','20','%','Default maximum increase the customer may pre-approve above estimated merchandise. This is not an AYOO fee; the official receipt controls the final item cost.'],
        ]],
        'cod' => ['title'=>'COD & Rider Remittance','fields'=>[
            'cod_enabled'=>['Enable COD','boolean','1','','Allow COD bookings.'],
            'cod_max_order_amount'=>['Maximum COD Order Amount','money','10000','PHP','Maximum single COD collection.'],
            'cod_warning_threshold_pct'=>['COD Warning Threshold','percent','80','%','Warn when COD exposure reaches this portion of the limit.'],
            'cod_auto_restrict'=>['Automatic COD Restriction','boolean','1','','Restrict COD when overdue or incident open.'],
            'cod_allow_prepaid_when_restricted'=>['Allow Prepaid Deliveries While COD Restricted','boolean','1','','Rider may continue prepaid deliveries if account active.'],
            'cod_manual_review'=>['Manual Remittance Review','boolean','1','','Admin verifies actual cash receipt.'],
            'cod_automatic_collection'=>['Automatic Real-Money Collection','boolean','0','','Locked OFF; no real money collections.'],
            'rider_cod_limit'=>['Rider COD Limit','money','2000','PHP','Maximum outstanding COD liability.'],
            'remittance_deadline_hours'=>['Remittance Deadline','integer','24','hours','Hours from COD collection until remittance is due.'],
            'block_over_limit_cod'=>['Block Over-Limit COD Assignments','boolean','1','','Prevent new COD assignment if rider exposure would exceed limit.'],
            'block_overdue_cod'=>['Block Overdue COD Assignments','boolean','1','','Prevent COD assignment with overdue remittances.'],
            'automatic_earnings_offset'=>['Automatic Earnings Offset','boolean','0','','Future feature. Remains disabled in Phase 1.'],
        ]],
        'vendor' => ['title'=>'Vendor Payout Settings','fields'=>[
            'vendor_settlement_enabled'=>['Enable Vendor Settlements','boolean','1','','Enable vendor accrual and payout eligibility checks.'],
            'payout_frequency'=>['Payout Frequency','select','daily','','Vendor payout schedule.',['daily'=>'Daily','weekly'=>'Weekly','manual'=>'Manual']],
            'settlement_delay_days'=>['Eligible Settlement Delay','integer','1','days','Days between eligible delivery and payout eligibility.'],
            'vendor_min_payout_php'=>['Vendor Minimum Payout','money','500','PHP','Minimum proposed vendor withdrawal.'],
            'vendor_payout_cutoff_hour'=>['Daily Vendor Payout Hour (0–23 PHT)','integer','11','hour','Previous-day eligible orders enter this Manila-time payout run.'],
            'vendor_dispute_hold_days'=>['Dispute Hold Days','integer','1','days','Hold before payout eligibility.'],
            'vendor_protection_enabled'=>['Vendor Protection','boolean','0','','Records only; no automatic compensation.'],
            'vendor_protection_max_php'=>['Maximum Vendor Protection','money','0','PHP','Maximum approved claim, no automatic disbursement.'],
            'vendor_payout_admin_approval'=>['Require Admin Payout Approval','boolean','1','','Require an authorized administrator before payout dispatch.'],
            'automatic_real_money_payout'=>['Automatic Real-Money Payout','boolean','0','','Requires LIVE mode, Money Movement wallet and Phase 6 production settlement.'],
        ]],
        'rider' => ['title'=>'Rider Earnings & Assignment','fields'=>[
            'rider_max_active_jobs'=>['Maximum Active Rider Jobs','integer','2','jobs','Proposed assignment safety cap.'],
            'rider_offer_timeout_seconds'=>['Rider Offer Timeout','integer','30','seconds','How long rider has to accept assignment.'],
            'rider_min_payout_php'=>['Rider Minimum Payout','money','500','PHP','Minimum rider withdrawal amount.'],
        ]],
        'security' => ['title'=>'Security & Fraud Protection','fields'=>[
            'require_verified_rider_cod'=>['Require Verified Rider for COD','boolean','1','','Require completed rider verification before COD assignments.'],
            'cod_manual_review_threshold'=>['COD Manual Review Threshold','money','1500','PHP','Proposed escalation threshold.'],
            'max_failed_assignments_per_order'=>['Maximum Failed Assignment Attempts','integer','5','attempts','Proposed anti-abuse threshold for repeated assignment failures.'],
            'fraud_velocity_window_hours'=>['Fraud Review Window','integer','24','hours','Proposed rolling observation window.'],
        ]],
    ];
}

function ayooPhase1Fields(): array
{
    $fields = [];
    foreach (ayooPhase1Definition() as $group => $tab) {
        foreach ($tab['fields'] as $key => $spec) $fields[$key] = ['group'=>$group,'spec'=>$spec];
    }
    return $fields;
}

function ayooPhase1Validate(string $key, mixed $raw): string
{
    $fields = ayooPhase1Fields();
    if (!isset($fields[$key]) || !is_scalar($raw)) throw new InvalidArgumentException('Unknown or invalid setting.');
    $spec = $fields[$key]['spec'];
    $value = trim((string)$raw);
    $type = $spec[1];
    if ($type === 'select') {
        if (!array_key_exists($value, $spec[5])) throw new InvalidArgumentException('Invalid choice for ' . $spec[0]);
        return $value;
    }
    if ($type === 'boolean') {
        if (!in_array($value, ['0','1'], true)) throw new InvalidArgumentException('Invalid toggle for ' . $spec[0]);
        // Real payouts must never be enabled through Phase 1.
        if (in_array($key,['automatic_real_money_payout','automatic_earnings_offset'],true) && $value === '1') {
            if(ayooPaymentIsTest()||ayooEnv('AYOO_PHASE6_ENABLED','0')!=='1'||ayooEnv('AYOO_PHASE6_LIVE_ENABLED','0')!=='1')throw new InvalidArgumentException('Automatic settlement can be enabled only with payment provider LIVE after Phase 6 production activation.');
            if($key==='automatic_real_money_payout'&&!str_starts_with(ayooEnv('PAYMONGO_LIVE_WALLET_ID'),'wallet_'))throw new InvalidArgumentException('Configure the LIVE payment provider wallet ID first.');
        }
        if($key==='cod_automatic_collection' && $value==='1')throw new InvalidArgumentException('COD physical cash collection cannot be automatically marked as received.');
        return $value;
    }
    if ($value === '' || !preg_match('/^\d+(?:\.\d{1,4})?$/D', $value)) throw new InvalidArgumentException('Enter a non-negative number for ' . $spec[0]);
    $number = (float)$value;
    $limit = $type === 'percent' ? 100 : ($type === 'distance' ? 1000 : ($type === 'integer' ? 100000 : 10000000));
    if (!is_finite($number) || $number < 0 || $number > $limit) throw new InvalidArgumentException('Out of range: ' . $spec[0]);
    if($key==='vendor_payout_cutoff_hour' && $number>23)throw new InvalidArgumentException('Cutoff hour must be between 0 and 23.');
    if (in_array($key,['rider_search_radius_km','rider_search_max_radius_km','rider_search_expansion_step_km','rider_search_expansion_seconds','max_delivery_distance_km','remittance_deadline_hours','rider_max_active_jobs','rider_offer_timeout_seconds','max_failed_assignments_per_order','fraud_velocity_window_hours'],true) && $number<=0) throw new InvalidArgumentException('A positive value is required for ' . $spec[0]);
    if ($type === 'integer') {
        if (floor($number) !== $number) throw new InvalidArgumentException('Whole number required: ' . $spec[0]);
        return (string)(int)$number;
    }
    if ($type === 'money' && !preg_match('/^\d+(?:\.\d{1,2})?$/D', $value)) throw new InvalidArgumentException('Use up to two decimal places for ' . $spec[0]);
    return number_format($number, $type === 'distance' ? 3 : 2, '.', '');
}

/** Uses versioned proposals ONLY, not legacy system_settings. $atUtc is UTC. */
function ayooPhase1Settings(PDO $pdo, ?string $atUtc = null): array
{
    $atUtc ??= (new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
    $defaults = [];
    foreach ($pdo->query('SELECT setting_key,default_value FROM ayoo_phase1_financial_settings')->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $defaults[(string)$row['setting_key']] = (string)$row['default_value'];
    }
    $st = $pdo->prepare('SELECT setting_key,setting_value FROM ayoo_phase1_financial_versions WHERE effective_at_utc <= ? ORDER BY effective_at_utc ASC, id ASC');
    $st->execute([$atUtc]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) $defaults[(string)$row['setting_key']] = (string)$row['setting_value'];
    return $defaults;
}

/** Defaults-only fallback is useful for pure unit tests; admin fails closed if migration missing. */
function ayooPhase1DefaultValues(): array
{
    $values=[];
    foreach (ayooPhase1Fields() as $key=>$f) $values[$key]=$f['spec'][2];
    return $values;
}

/** Input: merchandise_subtotal, delivery_distance_km, rider_pickup_distance_km, tip. No mutations. */
function ayooPhase1Calculate(array $settings, float $subtotal, float $deliveryKm, float $pickupKm, float $tip = 0.0): array
{
    foreach ([$subtotal,$deliveryKm,$pickupKm,$tip] as $n) if (!is_finite($n)||$n<0||$n>10000000) throw new InvalidArgumentException('Invalid simulation input.');
    // Simulation distances are supplied as verified-equivalent 3-decimal KM.
    return ayooP3Calculate($settings,number_format($subtotal,2,'.',''),ayooP3KmMeters(number_format($deliveryKm,3,'.','')),ayooP3KmMeters(number_format($pickupKm,3,'.','')),
      ['tip_cents'=>ayooP3Money(number_format($tip,2,'.',''))]);
}
