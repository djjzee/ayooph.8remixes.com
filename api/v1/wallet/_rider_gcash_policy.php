<?php
declare(strict_types=1);

/** Rider withdrawals are GCash/InstaPay only; no assumed provider BIC. */
function ayooRiderGcashInstitutions(array $institutions):array {
    return array_values(array_filter($institutions, static function($row):bool {
        if(!is_array($row))return false;
        $name=trim((string)($row['name']??''));
        return (string)($row['provider']??'')==='instapay'
          &&trim((string)($row['code']??''))!==''
          &&preg_match('/(?:GCash|G[ -]?Xchange)/i',$name)===1;
    }));
}
/** Must match the GCash number in the rider profile. */
function ayooRiderGcashNumber(string $value):string {
    $digits=preg_replace('/\D+/','',$value)??'';
    if(preg_match('/^639\d{9}$/D',$digits))$digits='0'.substr($digits,2);
    return preg_match('/^09\d{9}$/D',$digits)?$digits:'';
}
function ayooRiderGcashMatchesProfile(string $savedNumber,string $requestedNumber):bool {
    $saved=ayooRiderGcashNumber($savedNumber);
    $requested=ayooRiderGcashNumber($requestedNumber);
    return $saved!==''&&$requested!==''&&hash_equals($saved,$requested);
}
/** Build a strict fail-closed policy; provider must separately support transfers. */
function ayooRiderGcashWithdrawalAllowed(string $provider,array $institution,string $savedNumber,string $number):bool {
    return $provider==='instapay'
      &&count(ayooRiderGcashInstitutions([$institution]))===1
      &&ayooRiderGcashMatchesProfile($savedNumber,$number);
}
