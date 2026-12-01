<?php
// Called inside the existing stock transaction after locking the good.
function recordBatchMovement($pdo, $good, $movement, $direction, $quantity, $expiry, $adjustBatch = 0)
{
    $check = $pdo->prepare('SELECT track_expiry FROM relief_goods WHERE id=?');
    $check->execute([$good]);
    if (!$check->fetchColumn()) return;
    $log = $pdo->prepare('INSERT INTO batch_movements(batch_id,movement_id,quantity) VALUES(?,?,?)');
    if ($direction === 'Stock-in') {
        if (!validDate($expiry) || $expiry < '1000-01-01') throw new DomainException('Enter the expiry date printed on this delivery.');
        $insert = $pdo->prepare('INSERT INTO inventory_batches(good_id,expires_on,remaining) VALUES(?,?,?)');
        $insert->execute([$good,$expiry,$quantity]);
        $log->execute([$pdo->lastInsertId(),$movement,$quantity]);
        return;
    }
    // A staff adjustment may remove a specific batch (including expired stock).
    $condition = $adjustBatch ? 'id=?' : 'expires_on >= CURRENT_DATE';
    $args = $adjustBatch ? [$good,$adjustBatch] : [$good];
    $rows = $pdo->prepare("SELECT id,remaining FROM inventory_batches WHERE good_id=? AND remaining>0 AND $condition ORDER BY expires_on,id FOR UPDATE");
    $rows->execute($args);
    $update = $pdo->prepare('UPDATE inventory_batches SET remaining=remaining-? WHERE id=?');
    foreach ($rows as $row) {
        $used = min($quantity,(int)$row['remaining']);
        $update->execute([$used,$row['id']]);
        $log->execute([$row['id'],$movement,$used]);
        $quantity -= $used;
        if (!$quantity) return;
    }
    throw new DomainException('Insufficient eligible batch stock. Check expiry or the selected adjustment batch.');
}
