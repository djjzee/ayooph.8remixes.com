<?php
/**
 * AYOO System Settings help text only.
 * No calculation, saved setting, access control or database behavior is changed.
 * Each entry is short Tagalog, with a child-friendly real-life example.
 */
declare(strict_types=1);

function ayooSettingsHelpTl(string $tab, string $key, string $label, string $type = ''): string
{
    $common = [
        'Effective time (optional)' => "Kailan magsisimula ang bagong settings?\nHalimbawa: Kung gusto mong bukas pa gamitin ang bagong presyo, piliin ang bukas na araw at oras. Kapag walang inilagay, agad itong gagamitin sa mga BAGONG transaction matapos i-save. Hindi babaguhin ang dati nang nakumpirmang order.",
        'Vendor Commission Enabled' => "Dito mo binubuksan o pinapatay ang bawas ng AYOO sa benta ng tindahan.\nHalimbawa: Kung ₱100 ang produkto at 20% ang commission, ₱20 ang AYOO at ₱80 ang matitira sa tindahan. Enabled = may commission; Disabled = wala.",
        'Rider Commission Enabled' => "Dito mo binubuksan o pinapatay ang bahagi ng AYOO mula sa delivery fee.\nHalimbawa: Kung ₱50 ang delivery fee at 20% ang commission, ₱10 ang AYOO at ₱40 ang matitira para sa rider.",
        'Customer Platform Fee Enabled' => "Ito ang dagdag na bayad ng customer para sa paggamit ng AYOO.\nHalimbawa: Kung ₱100 ang pagkain, ₱50 ang delivery at ₱10 ang platform fee, ₱160 lahat. Disabled = walang platform fee.",
        'Platform Fee Scope' => "Dito pipiliin kung ilang beses sisingilin ng platform fee.\nPer Checkout = isang fee lang para sa buong checkout. Per Store = tig-isang fee bawat tindahan. Halimbawa: Dalawang tindahan at ₱10 ang fee: ₱10 sa Per Checkout, ₱20 sa Per Store.",
        'Minimum Platform Fee' => "Ito ang pinakamaliit na platform fee na puwedeng singilin.\nHalimbawa: Kung ₱5 ang minimum, hindi bababa sa ₱5 ang fee na kinakalkula. Ang 0 ay walang nakatakdang minimum.",
        'Maximum Platform Fee (0 = no cap)' => "Ito ang pinakamataas na platform fee na puwedeng singilin.\nHalimbawa: Kapag ₱20 ang maximum, hindi lalampas sa ₱20 ang fee kahit mas mataas ang nakuha sa kuwenta. Kapag 0, walang maximum na limit.",
        'Vendor Commission' => "Ito ang porsiyento ng benta ng produkto na mapupunta sa AYOO.\nHalimbawa: Sa ₱100 na produkto at 20% commission, ₱20 sa AYOO at ₱80 sa tindahan. Hindi ibig sabihing buong ₱100 ang kita ng AYOO.",
        'Rider Commission' => "Ito ang porsiyento ng delivery fee na mapupunta sa AYOO.\nHalimbawa: Sa ₱50 na delivery at 20% commission, ₱10 sa AYOO at ₱40 ang natitirang delivery fee para sa rider.",
        'Customer Platform Fee Type' => "Dito pipiliin ang paraan ng dagdag na bayad ng customer.\nFixed = pare-parehong halaga, tulad ng ₱10. Percentage = porsiyento ng presyo, tulad ng 5% ng ₱200 = ₱10. Both = pinagsamang fixed at percentage.",
        'Customer Platform Fee' => "Ito ang nakapirming dagdag na bayad sa customer kung ginagamit ang Fixed na fee.\nHalimbawa: Kung 10 ang inilagay, may dagdag na ₱10 sa isang sakop na checkout o tindahan, depende sa Platform Fee Scope.",
        'Customer Platform Fee Percentage' => "Ito ang porsiyentong dagdag sa halaga ng mga produkto.\nHalimbawa: Kung 5% at ₱200 ang mga produkto, ₱10 ang percentage fee. Hindi ito ginagamit kung Fixed lamang ang fee type.",

        'Base Delivery Fee' => "Ito ang panimulang delivery fee ng customer. Kasama na rito ang unang delivery distance na itinakda mo.\nHalimbawa: Kung ₱40 ang base at 2 KM ang kasama, ₱40 ang delivery para sa 1 KM na biyahe.",
        'Included Delivery Distance' => "Ito ang kilometrong kasama na sa base delivery fee.\nHalimbawa: Kung 2 KM ang kasama, walang dagdag na distance fee hanggang 2 KM. Kapag lumampas, maaaring may dagdag.",
        'Additional Started KM Fee' => "Ito ang dagdag na singil sa bawat NASIMULANG kilometro na lampas sa kasamang distance.\nHalimbawa: Base ₱40 para sa 2 KM, dagdag ₱10 bawat started KM: 2.5 KM na biyahe = ₱50 delivery fee.",
        'Rider Search Radius' => "Ito ang unang layo ng paghahanap ng available na rider mula sa pickup na tindahan.\nHalimbawa: Kapag 3 KM, maghahanap muna ang AYOO ng rider sa loob ng 3 KM sa daan. Hindi ito ang layo ng customer.",
        'Maximum Rider Search Radius' => "Ito ang pinakamalayong puwedeng abutin ng paghahanap ng rider kapag wala pang tumatanggap.\nHalimbawa: Kung 12 KM ang maximum, hindi na palalawakin ang paghahanap nang lampas sa 12 KM.",
        'Search Radius Expansion Step' => "Ito ang ilang kilometro na idadagdag sa paghahanap kapag wala pang tumatanggap ng booking.\nHalimbawa: Simula sa 3 KM, dagdag na 3 KM bawat hakbang: 3, 6, 9, hanggang 12 KM.",
        'Search Radius Expansion Interval' => "Ito ang ilang segundo bago subukang palawakin ang paghahanap ng rider kapag walang tumatanggap.\nHalimbawa: Kung 60 ang value, bawat 60 segundo maaaring lumawak ang radius. Hindi ibig sabihing kailangang maghintay ng 60 segundo bago unang maghanap.",
        'Maximum Pickup Incentive' => "Ito ang pinakamataas na dagdag na bayad na sagot ng AYOO para sa rider na malayo sa tindahan.\nHalimbawa: Kung ₱50 ang limit kahit ₱80 ang nakuwentang dagdag, hanggang ₱50 lang ang pickup incentive.",
        'Maximum Delivery Distance' => "Ito ang pinakamalayong delivery na pinapayagan mula sa tindahan hanggang customer.\nHalimbawa: Kung 20 KM ang limit, pasok ang 15 KM na delivery pero hindi ang 25 KM.",
        'Included Rider Pickup Distance' => "Ito ang layo ng rider PAPUNTA sa tindahan bago magkaroon ng extra pickup pay. Iba ito sa distansya ng delivery sa customer.\nHalimbawa: Kung 2 KM ang kasama at 1.5 KM ang layo ng rider sa tindahan, wala pang dagdag na pickup pay.",
        'Extra Pickup Pay' => "Ito ang dagdag na bayad na sagot ng AYOO sa bawat nasimulang kilometro ng pickup na lampas sa kasamang distansya.\nHalimbawa: Kung 2 KM ang kasama, ₱10 bawat dagdag na KM at 4 KM ang pickup, ₱20 ang extra pay, basta pasok sa maximum.",

        'Enable COD' => "Ang COD ay 'Cash on Delivery': magbabayad ng cash ang customer kapag natanggap niya ang order.\nHalimbawa: ₱200 ang order ni Ana. Kung Enabled, puwede niyang iabot ang cash sa rider pagdating.",
        'Maximum COD Order Amount' => "Ito ang pinakamataas na halaga ng ISANG order na puwedeng bayaran gamit ang COD.\nHalimbawa: Kung ₱2,000 ang limit, puwede ang ₱1,500 na COD ngunit hindi ang ₱2,500.",
        'COD Warning Threshold' => "Ito ang porsiyento ng COD limit ng rider kung kailan babalaan siyang malapit na sa limit.\nHalimbawa: Kung ₱2,000 ang rider COD limit at 80 ang value, may babala kapag umabot sa ₱1,600 ang COD exposure niya.",
        'Automatic COD Restriction' => "Kapag Enabled, maaaring pansamantalang bawalan ang rider sa bagong COD kung late ang remittance o may hindi pa naayos na COD incident.\nHalimbawa: Hindi pa nairemit ni Juan ang dapat niyang ibalik, kaya hindi muna siya tatanggap ng bagong COD.",
        'Allow Prepaid Deliveries While COD Restricted' => "Kahit may bawal muna sa COD, puwede pa ring tumanggap ng BAYAD NA ONLINE na delivery ang rider kung aktibo ang account niya.\nHalimbawa: May pending COD remittance si Juan, pero puwede pa rin siyang maghatid ng order na bayad na sa GCash.",
        'Manual Remittance Review' => "Dito itinatakda kung kailangang suriin muna ng Admin kung talagang natanggap ang perang niremit ng rider.\nHalimbawa: Nagpadala si Juan ng ₱1,000. Titiyakin muna ng Admin na dumating ang pera bago markahang bayad.",
        'Automatic Real-Money Collection' => "Ito sana ang feature para awtomatikong mangolekta ng totoong pera sa rider.\nSa kasalukuyang Phase 1, naka-Disabled at hindi pa ginagamit. Halimbawa: Walang automatic debit mula sa GCash o bangko ng rider dahil lang may remittance siya.",
        'Rider COD Limit' => "Ito ang pinakamataas na kabuuang COD na maaari pang maging pananagutan ng isang rider habang hindi pa nase-settle.\nHalimbawa: Kung ₱2,000 ang limit at mayroon na siyang ₱1,500 na COD exposure, ₱500 pa ang natitirang allowance.",
        'Remittance Deadline' => "Ito ang ilang ORAS na ibinibigay para maibalik ng rider ang cash na kailangan niyang iremit matapos itong makolekta.\nHalimbawa: Kung 24 oras at Lunes 2 PM ang kolekta, Martes 2 PM ang deadline.",
        'Block Over-Limit COD Assignments' => "Kung Enabled, hindi makakatanggap ang rider ng bagong COD kapag malalampasan nito ang COD limit niya.\nHalimbawa: May ₱1,500 exposure na si Juan at ₱700 ang bagong COD: magiging ₱2,200, kaya bawal kung ₱2,000 lang ang limit.",
        'Block Overdue COD Assignments' => "Kung Enabled, hindi muna bibigyan ng bagong COD ang rider kung lumampas na ang oras ng kanyang remittance.\nHalimbawa: Kahapon pa dapat nagremit si Juan pero hindi pa, kaya hihinto muna ang bagong COD assignments niya.",
        'Automatic Earnings Offset' => "Ito sana ang awtomatikong pagbabawas ng kailangang iremit mula sa earnings ng rider.\nHalimbawa: Kung may ₱300 na obligasyon at ₱500 na earnings, ₱200 ang maaaring matira. Pero Disabled ito sa Phase 1 at hindi pa aktibong feature.",
    ];

    if (isset($common[$label])) {
        return $common[$label];
    }

    $business = [
        'business-delivery' => [
            'Base fee' => "Ito ang panimulang bayad para sa ordinaryong delivery.\nHalimbawa: Kung ₱18 ang base fee, ₱18 ang umpisa bago idagdag ang ibang singil, kung mayroon.",
            'Per kilometer' => "Ito ang dagdag na delivery fee sa bawat kilometrong tatahakin sa daan.\nHalimbawa: Kung ₱5 kada KM at 3 KM ang biyahe, ₱15 ang distance charge na idadagdag ayon sa paraan ng kuwenta ng serbisyo.",
            'Minimum fee' => "Ito ang pinakamaliit na pinapayagang singil sa delivery.\nHalimbawa: Kung ₱18 ang minimum, hindi bababa sa ₱18 ang final delivery fee kahit mas mababa ang nakalkula.",
        ],
        'business-pabili' => [
            'Base fee' => "Ito ang panimulang bayad sa pagpapabili ng gamit o pagkain.\nHalimbawa: Kung ₱30 ang base, ₱30 ang umpisa ng Pabili service fee bago ang iba pang maaaring singil.",
            'Per kilometer' => "Ito ang dagdag na fee ng Pabili sa bawat kilometrong lalakbayin.\nHalimbawa: Kapag ₱5 bawat KM at 2 KM ang biyahe, ₱10 ang dagdag na distance fee ayon sa pagkalkula ng serbisyo.",
            'Minimum fee' => "Ito ang pinakamababang Pabili fee na puwedeng singilin.\nHalimbawa: Kung ₱30 ang minimum, hindi puwedeng bumaba sa ₱30 ang Pabili service fee.",
        ],
        'business-pharmacy' => [
            'Base fee' => "Ito ang panimulang delivery fee ng mga produktong galing sa botika.\nHalimbawa: Kung ₱30 ang base, doon nagsisimula ang singil bago ang iba pang maaaring bayad.",
            'Per kilometer' => "Ito ang dagdag na singil sa Pharmacy delivery sa bawat kilometrong biniyahe.\nHalimbawa: Kung ₱5 kada KM at 2 KM ang layo, ₱10 ang distance charge ayon sa paraan ng kuwenta ng serbisyo.",
            'Minimum fee' => "Ito ang pinakamaliit na singil sa Pharmacy delivery.\nHalimbawa: Kung ₱30 ang minimum, hindi bababa sa ₱30 ang service fee.",
        ],
        'business-commission' => [
            'Normal order AYOO %' => "Ito ang porsiyentong bahagi ng AYOO sa ordinaryong order sa legacy na pricing.\nHalimbawa: Kung 10% sa ₱100 na base ng commission, ₱10 ang bahagi ng AYOO. Para ito sa legacy settings, hindi sa bagong TEST commission rules.",
            'Pabili AYOO %' => "Ito ang porsiyentong bahagi ng AYOO sa Pabili transaction sa legacy na patakaran.\nHalimbawa: Kung 10% ang rate at ₱100 ang base na ginagamit ng system, ₱10 ang AYOO.",
            'Pharmacy AYOO %' => "Ito ang porsiyentong bahagi ng AYOO sa Pharmacy transaction sa legacy na patakaran.\nHalimbawa: Sa ₱100 na base at 10% rate, ₱10 ang AYOO.",
            'Delivery fee credited to rider %' => "Ito ang porsiyento ng delivery fee na ibinibilang na kita ng rider sa legacy na hati.\nHalimbawa: Kung ₱50 ang fee at 100% sa rider, ₱50 ang rider share bago ang ibang posibleng adjustments.",
        ],
        'business-payout' => [
            'Vendor minimum payout' => "Ito ang pinakamaliit na halagang puwedeng i-withdraw o ipayout sa tindahan.\nHalimbawa: Kung ₱500 ang minimum, ang ₱300 na request ay hindi pa pasok, pero pasok ang ₱600.",
            'Rider minimum payout' => "Ito ang pinakamaliit na halagang puwedeng ipayout sa rider.\nSa kasalukuyang settings, ₱0 ang minimum. Halimbawa: Puwedeng humiling ang rider ng anumang positibong available balance, kung pasok sa iba pang patakaran.",
        ],
        'business-system' => [
            'Support email' => "Ito ang email address na puwedeng sulatan ng customer, tindahan, o rider kapag kailangan nila ng tulong.\nHalimbawa: Kung may maling bayad, puwede silang mag-email sa support address na ilalagay mo rito.",
            'Pause new checkout' => "Ito ang pansamantalang pagpigil sa paggawa ng bagong order habang may inaayos sa system.\nHalimbawa: Kung may maintenance, puwedeng ihinto muna ang bagong checkout at ibalik kapag ayos na. Hindi nito awtomatikong kinakansela ang dating order.",
        ],
        'password' => [
            'Current password' => "Ito ang password na ginagamit mo ngayon.\nHalimbawa: Ilagay muna ang dating password para masiguro ng system na ikaw talaga ang nagpapalit.",
            'New password' => "Ito ang bagong password na gagamitin mo sa susunod na login.\nHalimbawa: Gumamit ng mahaba at mahirap hulaan na password na ikaw lang ang nakakaalam. Hindi bababa sa 8 characters.",
        ],
    ];
    if (isset($business[$tab][$label])) {
        return $business[$tab][$label];
    }

    // Fallback for financial fields that are supplied by the separate API package
    // (not included in the uploaded admin ZIP). Keep it Tagalog, safe and factual.
    $s = strtolower($label . ' ' . str_replace('_', ' ', $key));
    if (str_contains($s, 'vendor') && (str_contains($s, 'payout') || str_contains($s, 'withdraw'))) {
        return "Ito ay patakaran sa paglabas ng kinita ng tindahan.\nHalimbawa: Kapag humiling ng payout ang tindahan, titingnan kung pasok ito sa halaga at kondisyong nakatakda rito. Basahin din ang maikling note sa ilalim ng setting para sa eksaktong rule.";
    }
    if (str_contains($s, 'rider') && (str_contains($s, 'earning') || str_contains($s, 'assignment') || str_contains($s, 'payout'))) {
        return "Ito ay patakaran na may kinalaman sa kita, bayad o pagtanggap ng booking ng rider.\nHalimbawa: Maaaring gamitin ang itinakdang halaga o limit sa pagkuwenta o pag-check ng rider. Tingnan ang note sa ilalim para sa eksaktong gamit ng setting na ito.";
    }
    if (str_contains($s, 'fraud') || str_contains($s, 'risk') || str_contains($s, 'security') || str_contains($s, 'incident')) {
        return "Ito ay isang proteksiyon para mas ligtas ang mga customer, rider at tindahan.\nHalimbawa: Kapag may kahina-hinalang order o problema, maaaring gamitin ng system ang patakarang ito para magbabala o pumigil. Tingnan ang note sa ilalim para sa eksaktong kondisyon.";
    }
    if (str_contains($s, 'hour') || str_contains($s, 'minute') || str_contains($s, 'interval') || str_contains($s, 'timeout')) {
        return "Ito ang haba ng paghihintay o takdang oras para sa gawaing ito.\nHalimbawa: Kung ang unit ay minuto at 10 ang inilagay, 10 minuto ang oras na bibilangin ng system. Tingnan ang note sa ilalim para sa eksaktong unit.";
    }
    if ($type === 'boolean') {
        return "Ito ang switch para sa patakarang “{$label}”.\nEnabled = naka-on ang patakaran. Disabled = naka-off. Halimbawa: Kapag naka-Enabled ang isang limitasyon, susundin ito ng system sa mga bagong naaangkop na gawain. Basahin din ang note sa ilalim para sa eksaktong kondisyon.";
    }
    if ($type === 'percent') {
        return "Ito ang porsiyento para sa “{$label}”.\nHalimbawa: Ang 10% ng ₱100 ay ₱10. Ang eksaktong base ng kuwenta ay nakadepende sa patakaran; tingnan ang note sa ilalim ng field.";
    }
    return "Dito itinatakda ang halaga o pagpipilian para sa “{$label}”.\nHalimbawa: Kapag binago mo ito at ini-save, gagamitin ng system ang bagong patakaran sa naaangkop na mga bagong gawain. Basahin ang note sa ilalim para sa eksaktong gamit.";
}

function ayooSettingsHelpButton(string $tab, string $key, string $label, string $type = ''): string
{
    $help = ayooSettingsHelpTl($tab, $key, $label, $type);
    return '<button type="button" class="ayoo-help-icon" data-ayoo-help'
        . ' data-help-title="' . e($label) . '"'
        . ' data-help-text="' . e($help) . '"'
        . ' aria-label="Tagalog na paliwanag: ' . e($label) . '"'
        . ' aria-expanded="false">ⓘ</button>';
}
