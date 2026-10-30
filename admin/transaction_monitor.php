<?php
declare(strict_types=1);
/**
 * AYOO order-centric transaction record. Read-only by design.
 * Payment and COD amounts are read from their authoritative ledger tables.
 */
require_once __DIR__.'/_stage2.php';
$admin = requireAdminPermission('orders.view');
$pdo = adminDb();
$mode = ayooFinancialLivemode();
$search = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
$orderId = max(0, (int)($_GET['order_id'] ?? 0));
$page = max(1, min(10000, (int)($_GET['page'] ?? 1)));
$limit = 40;
$offset = ($page - 1) * $limit;
$like = '%'.$search.'%';

function tmEsc(mixed $value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function tmPesos(mixed $cents): string {
    return $cents === null ? 'Not recorded' : '₱'.number_format(((int)$cents)/100, 2);
}
function tmAmount(mixed $pesos): string {
    return $pesos === null ? 'Not recorded' : '₱'.number_format((float)$pesos, 2);
}
function tmDate(mixed $datetime): string {
    return $datetime ? tmEsc($datetime).' UTC' : 'Not recorded';
}

$sql = "SELECT o.id,o.order_no,o.created_at,o.status,o.payment_method,o.payment_status,
               o.financial_livemode,o.total,o.distance_km,o.rider_earning,o.customer_id,o.rider_id,
               COALESCE(u.name, CONCAT('Customer #',o.customer_id)) customer_name,
               COALESCE(v.business_name, CONCAT('Store #',o.vendor_id)) store_name,
               COALESCE(ru.name, CONCAT('Rider #',o.rider_id)) rider_name,
               s.execution_mode,s.financial_state,s.secure_state,
               s.actual_cents,s.final_total_cents,s.collected_cents,s.refunded_cents,s.settled_at_utc,
               (SELECT COUNT(*) FROM ayoo_sp_v3_proofs p WHERE p.order_id=o.id) proof_count
        FROM orders o
        LEFT JOIN users u ON u.id=o.customer_id
        LEFT JOIN vendors v ON v.id=o.vendor_id
        LEFT JOIN riders rd ON rd.id=o.rider_id
        LEFT JOIN users ru ON ru.id=rd.user_id
        LEFT JOIN ayoo_sp_orders s ON s.order_id=o.id
        WHERE o.financial_livemode=?
          AND (?='' OR CAST(o.id AS CHAR)=? OR o.order_no LIKE ?
               OR u.name LIKE ? OR v.business_name LIKE ? OR ru.name LIKE ?)
        ORDER BY o.id DESC LIMIT $limit OFFSET $offset";
$st = $pdo->prepare($sql);
$st->execute([$mode,$search,$search,$like,$like,$like,$like]);
$orders = $st->fetchAll(PDO::FETCH_ASSOC);

$selected = null;
$items = [];
$history = [];
$proofs = [];
$fund = null;
$cod = null;
$receipt = null;
$payments = [];
if ($orderId > 0) {
    // Never silently mix TEST and LIVE financial records.
    $s = $pdo->prepare("SELECT o.*,u.name customer_name,v.business_name store_name,ru.name rider_name,
                               sp.execution_mode,sp.financial_state,sp.secure_state,
                               sp.actual_cents,sp.final_total_cents,sp.collected_cents,sp.refunded_cents,
                               sp.customer_received_at_utc,sp.rider_cod_confirmed_at_utc,sp.settled_at_utc
                         FROM orders o
                         LEFT JOIN users u ON u.id=o.customer_id
                         LEFT JOIN vendors v ON v.id=o.vendor_id
                         LEFT JOIN riders rd ON rd.id=o.rider_id
                         LEFT JOIN users ru ON ru.id=rd.user_id
                         LEFT JOIN ayoo_sp_orders sp ON sp.order_id=o.id
                         WHERE o.id=? AND o.financial_livemode=? LIMIT 1");
    $s->execute([$orderId,$mode]);
    $selected = $s->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($selected) {
        $s = $pdo->prepare("SELECT oi.* FROM order_items oi WHERE oi.order_id=? ORDER BY oi.id");
        $s->execute([$orderId]); $items = $s->fetchAll(PDO::FETCH_ASSOC);
        $s = $pdo->prepare("SELECT h.status,h.created_at,h.note,COALESCE(u.name,'System') actor
                            FROM order_status_history h LEFT JOIN users u ON u.id=h.actor_user_id
                            WHERE h.order_id=? ORDER BY h.id");
        $s->execute([$orderId]); $history = $s->fetchAll(PDO::FETCH_ASSOC);
        $s = $pdo->prepare("SELECT id,kind,state,uploaded_at_utc FROM ayoo_sp_v3_proofs
                            WHERE order_id=? ORDER BY id");
        $s->execute([$orderId]); $proofs = $s->fetchAll(PDO::FETCH_ASSOC);
        $s = $pdo->prepare("SELECT budget_cents,authorized_cents,actual_cents,unused_cents,state
                            FROM ayoo_sp_purchase_funding WHERE order_id=? LIMIT 1");
        $s->execute([$orderId]); $fund = $s->fetch(PDO::FETCH_ASSOC) ?: null;
        $s = $pdo->prepare("SELECT state,approved_amount,outstanding_amount,reserved_at_utc,collected_at_utc,
                                   due_at_utc,released_at_utc
                            FROM ayoo_phase5_cod_obligations
                            WHERE service='order' AND service_id=? LIMIT 1");
        $s->execute([$orderId]); $cod = $s->fetch(PDO::FETCH_ASSOC) ?: null;
        $s = $pdo->prepare("SELECT status,responded_at,not_received_reason FROM ayoo_order_receipts WHERE order_id=? LIMIT 1");
        $s->execute([$orderId]); $receipt = $s->fetch(PDO::FETCH_ASSOC) ?: null;
        $s = $pdo->prepare("SELECT id,status,amount_cents,reference_number
                            FROM ayoo_sp_v3_attempts WHERE order_id=? ORDER BY id DESC LIMIT 10");
        $s->execute([$orderId]); $payments = $s->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="referrer" content="same-origin">
<title>AYOO · Transaction Monitor</title>
<link rel="stylesheet" href="assets/admin.css?v=27">
<style>
body{background:#141725;color:#f5f5fa;font-family:system-ui,sans-serif;margin:0}
.tm{max-width:1380px;margin:auto;padding:28px 18px}
.tm a{color:#eeb0ff}.tm h1{font-size:29px;margin:12px 0}.tm h2{font-size:20px}
.tm .panel{border:1px solid #393d55;border-radius:12px;padding:18px;margin:16px 0;background:#202436}
.tm .note{color:#c4c7d5}.tm .status{color:#ffa7dc}
.tm table{width:100%;border-collapse:collapse;white-space:nowrap}
.tm .scroll{overflow:auto}.tm th,.tm td{padding:12px;border-bottom:1px solid #41445a;text-align:left;font-size:14px}
.tm th{color:#c6c7d9}.tm input{padding:11px;background:#151827;color:white;border:1px solid #555b77;border-radius:8px}
.tm button{padding:11px 17px;background:#b100cb;border:0;border-radius:8px;color:white;font-weight:700;cursor:pointer}
.tm .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:12px}
.tm .stat{background:#191b2b;padding:14px;border-radius:9px;overflow-wrap:anywhere}
.tm .stat label{display:block;color:#b9bfcd;font-size:13px;margin-bottom:6px}
.tm .stat strong{font-size:16px}
.tm .alert{border-left:3px solid #f2ba55;padding-left:12px}
</style>
</head>
<body><main class="tm">
<a href="index.php?section=orders">← Back to AYOO Admin</a>
<h1>Transaction Monitor</h1>
<p class="note">One searchable order record with a complete timeline, payment evidence and protected photos. Read-only; no Approve or Delete required. Financial data is never modified here.</p>
<p class="status">Financial mode: <b><?= $mode ? 'LIVE' : 'TEST' ?></b> (separate ledgers)</p>
<form method="get" class="panel">
<label for="find">Search by order ID, number, customer, store or rider</label>
<input id="find" name="q" value="<?=tmEsc($search)?>" maxlength="80" placeholder="e.g. 131 or AY-261030-830AF4" style="width:min(100%,420px)">
<button type="submit">Search</button>
</form>
<section class="panel"><h2>Orders</h2><div class="scroll">
<table><thead><tr><th>Order</th><th>Date (UTC)</th><th>Customer</th><th>Store</th><th>Rider</th><th>Delivery</th><th>Purchase</th><th>Customer total</th><th>Proofs</th><th>Finance</th></tr></thead><tbody>
<?php foreach ($orders as $o): ?>
<tr>
<td><a href="?order_id=<?=(int)$o['id']?>&q=<?=urlencode($search)?>">#<?=(int)$o['id']?> · <?=tmEsc($o['order_no'])?></a></td>
<td><?=tmEsc($o['created_at'])?></td>
<td><?=tmEsc($o['customer_name'])?></td><td><?=tmEsc($o['store_name'])?></td>
<td><?=tmEsc($o['rider_id']===null?'Not assigned':$o['rider_name'])?></td>
<td><?=tmEsc($o['status'])?></td>
<td><?=tmPesos($o['actual_cents'])?></td><td><?=tmAmount($o['total'])?></td>
<td><?= (int)$o['proof_count']?></td>
<td><?=tmEsc($o['financial_state'] ?: $o['payment_status'])?></td></tr>
<?php endforeach; ?>
<?php if (!$orders): ?><tr><td colspan="10">No records for this search in the current financial mode.</td></tr><?php endif; ?>
</tbody></table></div>
<p><a href="?page=<?=max(1,$page-1)?>&q=<?=urlencode($search)?>">Previous</a> · Page <?=$page?> · <a href="?page=<?=$page+1?>&q=<?=urlencode($search)?>">Next</a></p>
</section>

<?php if ($orderId && !$selected): ?>
<section class="panel alert">Order #<?= $orderId ?> was not found in the current <?= $mode ? 'LIVE' : 'TEST' ?> financial mode, or is not accessible.</section>
<?php elseif ($selected): ?>
<section class="panel">
<h2>#<?= (int)$selected['id']?> — <?=tmEsc($selected['order_no'])?></h2>
<div class="grid">
<div class="stat"><label>Customer</label><strong><?=tmEsc($selected['customer_name'])?> (#<?=(int)$selected['customer_id']?>)</strong></div>
<div class="stat"><label>Rider</label><strong><?=tmEsc($selected['rider_name']??'Not assigned')?> (#<?=(int)$selected['rider_id']?>)</strong></div>
<div class="stat"><label>Store</label><strong><?=tmEsc($selected['store_name'])?></strong></div>
<div class="stat"><label>Delivery / payment</label><strong><?=tmEsc($selected['status'])?> / <?=tmEsc($selected['payment_method'])?> · <?=tmEsc($selected['payment_status'])?></strong></div>
<div class="stat"><label>Estimated store-to-drop-off km</label><strong><?= $selected['distance_km']===null?'Not recorded':tmEsc(number_format((float)$selected['distance_km'],2)).' km' ?></strong></div>
<div class="stat"><label>Actual road distance</label><strong>Not yet tracked by order</strong></div>
<div class="stat"><label>Created</label><strong><?=tmDate($selected['created_at'])?></strong></div>
<div class="stat"><label>Financial status</label><strong><?=tmEsc($selected['financial_state']??$selected['payment_status'])?></strong></div>
</div>
</section>
<section class="panel"><h2>Money & COD</h2><div class="grid">
<div class="stat"><label>Cashier purchase</label><strong><?=tmPesos($selected['actual_cents'])?></strong></div>
<div class="stat"><label>Customer final total</label><strong><?=tmPesos($selected['final_total_cents'])?></strong></div>
<div class="stat"><label>Collected (order record)</label><strong><?=tmPesos($selected['collected_cents'])?></strong></div>
<div class="stat"><label>Refunds</label><strong><?=tmPesos($selected['refunded_cents'])?></strong></div>
<div class="stat"><label>Rider earning estimate</label><strong><?=tmAmount($selected['rider_earning'])?></strong></div>
<div class="stat"><label>Purchase fund state</label><strong><?=tmEsc($fund['state']??'Not recorded')?></strong></div>
<div class="stat"><label>Purchase fund authorized</label><strong><?=tmPesos($fund['authorized_cents']??null)?></strong></div>
<div class="stat"><label>Unused purchase fund (if recorded)</label><strong><?=tmPesos($fund['unused_cents']??null)?></strong></div>
<div class="stat"><label>COD obligation state</label><strong><?=tmEsc($cod['state']??'Not recorded')?></strong></div>
<div class="stat"><label>COD outstanding liability</label><strong><?= $cod===null?'Not recorded':tmAmount($cod['outstanding_amount'])?></strong></div>
<div class="stat"><label>Customer receipt</label><strong><?=tmEsc($receipt['status']??'Not recorded')?></strong></div>
<div class="stat"><label>Financial settlement time</label><strong><?=tmDate($selected['settled_at_utc'])?></strong></div>
</div>
<p class="note">Purchase fund, COD liability, rider personal cash advance and earnings are distinct. A missing value is not a zero. Photo upload is evidence, not proof that money moved.</p>
</section>
<section class="panel"><h2>Shopping item record</h2><div class="scroll"><table><thead><tr><th>Product</th><th>Qty</th><th>Unit price</th><th>Subtotal</th></tr></thead><tbody>
<?php foreach($items as $item): ?>
<tr><td><?=tmEsc($item['product_name']??$item['name']??$item['product_id']??'Item')?></td>
<td><?=tmEsc($item['quantity']??'—')?></td><td><?=tmAmount($item['unit_price']??$item['price']??null)?></td>
<td><?=tmAmount($item['subtotal']??$item['total']??null)?></td></tr>
<?php endforeach; ?>
<?php if(!$items):?><tr><td colspan="4">No item rows.</td></tr><?php endif;?>
</tbody></table></div></section>
<section class="panel"><h2>Order timeline</h2><div class="scroll"><table><thead><tr><th>Time (UTC)</th><th>Milestone</th><th>Recorded by</th><th>Note</th></tr></thead><tbody>
<?php foreach($history as $h): ?>
<tr><td><?=tmEsc($h['created_at'])?></td><td><?=tmEsc($h['status'])?></td><td><?=tmEsc($h['actor'])?></td><td><?=tmEsc($h['note'])?></td></tr>
<?php endforeach; ?>
<?php if(!$history):?><tr><td colspan="4">No recorded status events.</td></tr><?php endif;?>
</tbody></table></div></section>
<section class="panel"><h2>Photo evidence — automatically recorded</h2><div class="scroll"><table><thead><tr><th>Photo</th><th>Captured/uploaded</th><th>Evidence state</th><th>Protected viewer</th></tr></thead><tbody>
<?php foreach($proofs as $p):?>
<tr><td><?=tmEsc($p['kind'])?></td><td><?=tmDate($p['uploaded_at_utc'])?></td><td><?=tmEsc($p['state'])?></td><td>
<?php if (adminHasPermission('vendors.manage', $admin)): ?>
<a href="smart_pabili_v3.php?proof_id=<?=(int)$p['id']?>" target="_blank" rel="noopener noreferrer">View photo</a>
<?php else: ?>Authorized Finance viewer only<?php endif; ?>
</td></tr>
<?php endforeach;?>
<?php if(!$proofs):?><tr><td colspan="4">No uploaded photos.</td></tr><?php endif;?>
</tbody></table></div></section>
<section class="panel"><h2>Verified purchase payment attempts</h2><div class="scroll"><table><thead><tr><th>Attempt ID</th><th>Provider state</th><th>Amount</th><th>Reference</th></tr></thead><tbody>
<?php foreach($payments as $payment):?><tr><td>#<?=(int)$payment['id']?></td><td><?=tmEsc($payment['status'])?></td><td><?=tmPesos($payment['amount_cents'])?></td><td><?=tmEsc($payment['reference_number'])?></td></tr><?php endforeach;?>
<?php if(!$payments):?><tr><td colspan="4">No V3 payment attempt here (check Purchase Float records if applicable).</td></tr><?php endif;?>
</tbody></table></div>
<p class="note">This screen never edits evidence or financial balances. Review any unresolved COD, payment or disputed drop-off through the existing verified workflow.</p></section>
<?php endif;?>
</main></body></html>
