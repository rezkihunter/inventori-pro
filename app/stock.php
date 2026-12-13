<?php
declare(strict_types=1);

/**
 * Ubah stok secara transaksional & tercatat di kartu stok.
 * Panggil di dalam transaksi PDO bila menggabungkan beberapa perubahan.
 * Melempar Exception bila stok gudang tidak mencukupi untuk pengurangan.
 */
function move_stock(
    PDO $pdo, int $productId, int $warehouseId, float $delta, string $type,
    ?string $refType = null, ?int $refId = null, ?string $note = null,
    ?int $userId = null, string $batchNo = '', ?string $expiry = null, float $buyPrice = 0, bool $allowNegative = false
): void {
    if ($delta == 0.0) {
        return;
    }
    $st = $pdo->prepare("SELECT qty FROM stocks WHERE product_id=? AND warehouse_id=? FOR UPDATE");
    $st->execute([$productId, $warehouseId]);
    $before = (float)($st->fetchColumn() ?: 0);
    $after = $before + $delta;
    if ($after < -0.0001 && !$allowNegative) {
        $pname = $pdo->prepare("SELECT name FROM products WHERE id=?");
        $pname->execute([$productId]);
        throw new RuntimeException('Stok tidak mencukupi untuk ' . ($pname->fetchColumn() ?: ('produk #' . $productId)) . ' (tersisa ' . rtrim(rtrim(number_format($before, 3, '.', ''), '0'), '.') . ')');
    }
    if ($after < 0) { $after = 0; $delta = -$before; if ($delta == 0.0) return; }

    $up = $pdo->prepare("INSERT INTO stocks (product_id,warehouse_id,qty) VALUES (?,?,?)
                         ON DUPLICATE KEY UPDATE qty=VALUES(qty)");
    $up->execute([$productId, $warehouseId, $after]);

    $expiryVal = ($expiry !== null && $expiry !== '') ? $expiry : null;
    $pdo->prepare("INSERT INTO stock_movements (product_id,warehouse_id,type,qty_change,qty_before,qty_after,batch_no,expiry_date,reference_type,reference_id,note,user_id)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$productId, $warehouseId, $type, $delta, $before, $after, $batchNo !== '' ? $batchNo : null, $expiryVal, $refType, $refId, $note, $userId]);

    // Pelacakan batch (FEFO: yang paling dulu kedaluwarsa dikurangi lebih dulu)
    if ($delta > 0) {
        if ($batchNo !== '' || $expiryVal !== null) {
            $dup = $pdo->prepare("SELECT id FROM stock_batches WHERE product_id=? AND warehouse_id=? AND batch_no=? AND ((expiry_date IS NULL AND ? IS NULL) OR expiry_date=? ) LIMIT 1");
            $dup->execute([$productId, $warehouseId, $batchNo, $expiryVal, $expiryVal]);
            $bid = $dup->fetchColumn();
            if ($bid) {
                $pdo->prepare("UPDATE stock_batches SET qty=qty+?, buy_price=? WHERE id=?")->execute([$delta, $buyPrice, $bid]);
            } else {
                $pdo->prepare("INSERT INTO stock_batches (product_id,warehouse_id,batch_no,expiry_date,qty,buy_price) VALUES (?,?,?,?,?,?)")
                    ->execute([$productId, $warehouseId, $batchNo, $expiryVal, $delta, $buyPrice]);
            }
        }
    } else {
        $need = abs($delta);
        if ($batchNo !== '') {
            $b = $pdo->prepare("SELECT id,qty FROM stock_batches WHERE product_id=? AND warehouse_id=? AND batch_no=? ORDER BY expiry_date ASC LIMIT 1");
            $b->execute([$productId, $warehouseId, $batchNo]);
            if ($row = $b->fetch()) {
                $take = min($need, (float)$row['qty']);
                $pdo->prepare("UPDATE stock_batches SET qty=qty-? WHERE id=?")->execute([$take, $row['id']]);
                $need -= $take;
            }
        }
        if ($need > 0.0001) {
            $b = $pdo->prepare("SELECT id,qty FROM stock_batches WHERE product_id=? AND warehouse_id=? AND qty>0 ORDER BY (expiry_date IS NULL), expiry_date ASC, id ASC");
            $b->execute([$productId, $warehouseId]);
            foreach ($b->fetchAll() as $row) {
                if ($need <= 0.0001) break;
                $take = min($need, (float)$row['qty']);
                $pdo->prepare("UPDATE stock_batches SET qty=qty-? WHERE id=?")->execute([$take, $row['id']]);
                $need -= $take;
            }
        }
        $pdo->prepare("DELETE FROM stock_batches WHERE product_id=? AND warehouse_id=? AND qty<=0")->execute([$productId, $warehouseId]);
    }
}

function stock_qty(PDO $pdo, int $productId, int $warehouseId): float
{
    $st = $pdo->prepare("SELECT COALESCE(qty,0) FROM stocks WHERE product_id=? AND warehouse_id=?");
    $st->execute([$productId, $warehouseId]);
    return (float)($st->fetchColumn() ?: 0);
}

function total_stock(PDO $pdo, int $productId): float
{
    $st = $pdo->prepare("SELECT COALESCE(SUM(qty),0) FROM stocks WHERE product_id=?");
    $st->execute([$productId]);
    return (float)$st->fetchColumn();
}

/** Nomor dokumen berurutan: PREFIX/YYYYMM/0001 (dicek dari tabel, aman untuk pemakaian normal). */
function next_code(PDO $pdo, string $table, string $prefix): string
{
    $ym = date('Ym');
    $like = $prefix . '/' . $ym . '/%';
    $st = $pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE code LIKE ?");
    $st->execute([$like]);
    $n = (int)$st->fetchColumn() + 1;
    return sprintf('%s/%s/%04d', $prefix, $ym, $n);
}
