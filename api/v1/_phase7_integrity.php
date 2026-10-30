<?php
declare(strict_types=1);
/** Phase 7 TEST-only regression fix: a released rider must not leave a stale pickup incentive.
 * Caller owns the open order-row-locked transaction. Never runs after handover.
 */
function ayooP7ClearUnpickedPickup(PDO $pdo, int $orderId): void {
    if ($orderId < 1 || !$pdo->inTransaction()) throw new LogicException('Pickup reset requires a locked order transaction.');
    $order = $pdo->prepare('SELECT status,rider_id FROM orders WHERE id=? FOR UPDATE');
    $order->execute([$orderId]);
    $state = $order->fetch(PDO::FETCH_ASSOC);
    if (!$state || $state['status'] !== 'rider_assigned' || empty($state['rider_id']))
        throw new RuntimeException('Pickup allocation can be reset only before rider release.');
    $handover = $pdo->prepare('SELECT 1 FROM ayoo_phase4_pickup_state WHERE order_id=? AND handed_at IS NOT NULL');
    $handover->execute([$orderId]);
    if ($handover->fetchColumn() !== false) throw new RuntimeException('A verified pickup cannot lose its rider incentive.');
    $q = $pdo->prepare('SELECT rider_base_earning FROM ayoo_phase2_order_financials WHERE order_id=? FOR UPDATE');
    $q->execute([$orderId]);
    $base = $q->fetchColumn();
    if ($base === false) return; // Pre-Phase-2 orders retain their legacy values.
    $pdo->prepare('UPDATE ayoo_phase2_order_financials SET pickup_distance_meters=NULL,pickup_eta_seconds=NULL,pickup_incentive=0 WHERE order_id=?')->execute([$orderId]);
    $pdo->prepare("UPDATE ayoo_phase2_operating_expenses SET amount=0 WHERE order_id=? AND expense_type='rider_pickup_distance'")->execute([$orderId]);
    $pdo->prepare('UPDATE orders SET rider_earning=? WHERE id=?')->execute([$base, $orderId]);
}
