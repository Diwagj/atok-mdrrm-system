<?php
// Call inside the stock transaction after locking the good and inserting its movement.
function recordBatch($pdo, $good, $movement, $direction, $quantity, $date, $tracked, $distribution = false)
{
    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
    $link = $pdo->prepare('INSERT INTO relief_batch_movements(movement_id,batch_id,quantity) VALUES(?,?,?)');
    if ($direction === 'Stock-in') {
        $expiry = $tracked ? posted('expiry') : null;
        if ($tracked && (!validDate($expiry) || $expiry < $today)) {
            throw new DomainException('Enter a valid unexpired date for this delivery.');
        }
        $source = posted('source') ?: 'Other';
        if (!in_array($source,['Donated','Procured','Other'],true)) throw new DomainException('Choose a stock source.');
        $query = $pdo->prepare('INSERT INTO relief_batches(good_id,received_on,source,expires_on,remaining) VALUES(?,?,?,?,?)');
        $query->execute([$good,$date,$source,$expiry,$quantity]);
        $link->execute([$movement,$pdo->lastInsertId(),$quantity]);
        return;
    }
    $dispose = !$distribution && posted('dispose') === 'yes';
    $query = $pdo->prepare('SELECT * FROM relief_batches WHERE good_id=? AND remaining>0 ORDER BY expires_on IS NULL,expires_on,id FOR UPDATE');
    $query->execute([$good]);
    $deduct = $pdo->prepare('UPDATE relief_batches SET remaining=remaining-? WHERE id=?');
    foreach ($query as $batch) {
        $expired = $batch['expires_on'] && $batch['expires_on'] < $today;
        if ($expired !== $dispose || ($tracked && !$batch['expires_on'])) continue;
        $take = min($quantity,$batch['remaining']);
        $deduct->execute([$take,$batch['id']]);
        $link->execute([$movement,$batch['id'],$take]);
        $quantity -= $take;
        if (!$quantity) return;
    }
    throw new DomainException($dispose ? 'Not enough expired stock for disposal.' : 'Insufficient usable stock. Check batch expiry dates.');
}
