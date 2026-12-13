<?php
declare(strict_types=1);

/** Semua DDL MySQL (InnoDB, utf8mb4). Dipakai install.php & database/inventori_pro.sql */
function schema_statements(): array
{
    return [
        "CREATE TABLE IF NOT EXISTS settings (
            setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
            setting_value TEXT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS users (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            username VARCHAR(50) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            name VARCHAR(120) NOT NULL,
            email VARCHAR(160) NULL,
            phone VARCHAR(40) NULL,
            role ENUM('admin','manager','operator','viewer') NOT NULL DEFAULT 'viewer',
            aktif TINYINT(1) NOT NULL DEFAULT 1,
            last_login_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS categories (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(120) NOT NULL UNIQUE,
            description VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS units (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(60) NOT NULL,
            symbol VARCHAR(20) NOT NULL UNIQUE,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS warehouses (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            code VARCHAR(30) NOT NULL UNIQUE,
            name VARCHAR(160) NOT NULL,
            address VARCHAR(255) NULL,
            pic VARCHAR(120) NULL,
            phone VARCHAR(40) NULL,
            aktif TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS suppliers (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(160) NOT NULL,
            company VARCHAR(160) NULL,
            pic VARCHAR(120) NULL,
            phone VARCHAR(40) NULL,
            email VARCHAR(160) NULL,
            address VARCHAR(255) NULL,
            payment_term VARCHAR(60) NULL,
            aktif TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS customers (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(160) NOT NULL,
            type ENUM('customer','departemen','lainnya') NOT NULL DEFAULT 'departemen',
            pic VARCHAR(120) NULL,
            phone VARCHAR(40) NULL,
            address VARCHAR(255) NULL,
            aktif TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS products (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            sku VARCHAR(60) NOT NULL UNIQUE,
            barcode VARCHAR(80) NULL,
            name VARCHAR(200) NOT NULL,
            category_id INT UNSIGNED NULL,
            unit_id INT UNSIGNED NULL,
            description TEXT NULL,
            buy_price DECIMAL(15,2) NOT NULL DEFAULT 0,
            sell_price DECIMAL(15,2) NOT NULL DEFAULT 0,
            min_stock DECIMAL(15,3) NOT NULL DEFAULT 0,
            reorder_point DECIMAL(15,3) NOT NULL DEFAULT 0,
            max_stock DECIMAL(15,3) NOT NULL DEFAULT 0,
            track_batch TINYINT(1) NOT NULL DEFAULT 0,
            track_expiry TINYINT(1) NOT NULL DEFAULT 0,
            default_warehouse_id INT UNSIGNED NULL,
            image VARCHAR(255) NULL,
            aktif TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            INDEX idx_products_name (name),
            INDEX idx_products_barcode (barcode),
            CONSTRAINT fk_prod_cat FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
            CONSTRAINT fk_prod_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE SET NULL,
            CONSTRAINT fk_prod_wh FOREIGN KEY (default_warehouse_id) REFERENCES warehouses(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS stocks (
            product_id INT UNSIGNED NOT NULL,
            warehouse_id INT UNSIGNED NOT NULL,
            qty DECIMAL(15,3) NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (product_id, warehouse_id),
            CONSTRAINT fk_stock_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
            CONSTRAINT fk_stock_wh FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS stock_batches (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            product_id INT UNSIGNED NOT NULL,
            warehouse_id INT UNSIGNED NOT NULL,
            batch_no VARCHAR(80) NOT NULL DEFAULT '',
            expiry_date DATE NULL,
            qty DECIMAL(15,3) NOT NULL DEFAULT 0,
            buy_price DECIMAL(15,2) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            INDEX idx_batch_prod_wh (product_id, warehouse_id),
            CONSTRAINT fk_batch_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
            CONSTRAINT fk_batch_wh FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS stock_movements (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            product_id INT UNSIGNED NOT NULL,
            warehouse_id INT UNSIGNED NOT NULL,
            type ENUM('opening','in','out','transfer_in','transfer_out','adjustment','opname') NOT NULL,
            qty_change DECIMAL(15,3) NOT NULL,
            qty_before DECIMAL(15,3) NOT NULL DEFAULT 0,
            qty_after DECIMAL(15,3) NOT NULL DEFAULT 0,
            batch_no VARCHAR(80) NULL,
            expiry_date DATE NULL,
            reference_type VARCHAR(60) NULL,
            reference_id INT UNSIGNED NULL,
            note VARCHAR(255) NULL,
            user_id INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            INDEX idx_mov_prod (product_id),
            INDEX idx_mov_wh_date (warehouse_id, created_at),
            INDEX idx_mov_type_date (type, created_at),
            CONSTRAINT fk_mov_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
            CONSTRAINT fk_mov_wh FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE CASCADE,
            CONSTRAINT fk_mov_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS purchase_orders (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            code VARCHAR(40) NOT NULL UNIQUE,
            supplier_id INT UNSIGNED NOT NULL,
            order_date DATE NOT NULL,
            expected_date DATE NULL,
            status ENUM('draft','ordered','partial','received','cancelled') NOT NULL DEFAULT 'draft',
            note VARCHAR(255) NULL,
            created_by INT UNSIGNED NULL,
            received_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            INDEX idx_po_supplier (supplier_id),
            INDEX idx_po_status (status),
            CONSTRAINT fk_po_sup FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE RESTRICT,
            CONSTRAINT fk_po_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS purchase_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            purchase_id INT UNSIGNED NOT NULL,
            product_id INT UNSIGNED NOT NULL,
            qty DECIMAL(15,3) NOT NULL DEFAULT 0,
            received_qty DECIMAL(15,3) NOT NULL DEFAULT 0,
            unit_price DECIMAL(15,2) NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            INDEX idx_pi_purchase (purchase_id),
            CONSTRAINT fk_pi_po FOREIGN KEY (purchase_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
            CONSTRAINT fk_pi_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS transfers (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            code VARCHAR(40) NOT NULL UNIQUE,
            from_warehouse_id INT UNSIGNED NOT NULL,
            to_warehouse_id INT UNSIGNED NOT NULL,
            status ENUM('draft','sent','received','cancelled') NOT NULL DEFAULT 'draft',
            note VARCHAR(255) NULL,
            created_by INT UNSIGNED NULL,
            sent_by INT UNSIGNED NULL,
            received_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            sent_at DATETIME NULL,
            received_at DATETIME NULL,
            PRIMARY KEY (id),
            INDEX idx_tr_from (from_warehouse_id),
            INDEX idx_tr_to (to_warehouse_id),
            CONSTRAINT fk_tr_from FOREIGN KEY (from_warehouse_id) REFERENCES warehouses(id) ON DELETE RESTRICT,
            CONSTRAINT fk_tr_to FOREIGN KEY (to_warehouse_id) REFERENCES warehouses(id) ON DELETE RESTRICT,
            CONSTRAINT fk_tr_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS transfer_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            transfer_id INT UNSIGNED NOT NULL,
            product_id INT UNSIGNED NOT NULL,
            qty DECIMAL(15,3) NOT NULL DEFAULT 0,
            batch_no VARCHAR(80) NULL,
            expiry_date DATE NULL,
            PRIMARY KEY (id),
            INDEX idx_ti_transfer (transfer_id),
            CONSTRAINT fk_ti_tr FOREIGN KEY (transfer_id) REFERENCES transfers(id) ON DELETE CASCADE,
            CONSTRAINT fk_ti_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS opname_sessions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            code VARCHAR(40) NOT NULL UNIQUE,
            warehouse_id INT UNSIGNED NOT NULL,
            session_date DATE NOT NULL,
            status ENUM('open','reviewed','approved','cancelled') NOT NULL DEFAULT 'open',
            note VARCHAR(255) NULL,
            created_by INT UNSIGNED NULL,
            approved_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            approved_at DATETIME NULL,
            PRIMARY KEY (id),
            INDEX idx_op_wh (warehouse_id),
            CONSTRAINT fk_op_wh FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE RESTRICT,
            CONSTRAINT fk_op_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS opname_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            session_id INT UNSIGNED NOT NULL,
            product_id INT UNSIGNED NOT NULL,
            system_qty DECIMAL(15,3) NOT NULL DEFAULT 0,
            physical_qty DECIMAL(15,3) NOT NULL DEFAULT 0,
            difference DECIMAL(15,3) NOT NULL DEFAULT 0,
            note VARCHAR(255) NULL,
            PRIMARY KEY (id),
            INDEX idx_oi_session (session_id),
            CONSTRAINT fk_oi_sess FOREIGN KEY (session_id) REFERENCES opname_sessions(id) ON DELETE CASCADE,
            CONSTRAINT fk_oi_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS audit_logs (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NULL,
            username VARCHAR(80) NULL,
            action VARCHAR(80) NOT NULL,
            entity VARCHAR(80) NULL,
            entity_id VARCHAR(80) NULL,
            detail TEXT NULL,
            ip_address VARCHAR(45) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            INDEX idx_audit_date (created_at),
            CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
}

function run_schema(PDO $pdo): void
{
    foreach (schema_statements() as $sql) {
        $pdo->exec($sql);
    }
}

/** Data awal perusahaan contoh — hanya dijalankan bila tabel users masih kosong. */
function seed_if_empty(PDO $pdo): bool
{
    $count = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($count > 0) {
        return false;
    }
    require_once __DIR__ . '/stock.php';

    $settings = [
        'company_name'    => 'PT Nusantara Sejahtera',
        'company_tagline' => 'Sistem Manajemen Inventori & Gudang',
        'company_address' => 'Jl. Merdeka No. 88, Jakarta Selatan 12110',
        'company_phone'   => '(021) 5550-1234',
        'company_email'   => 'gudang@perusahaan.example',
        'currency_symbol' => 'Rp',
    ];
    $st = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
    foreach ($settings as $k => $v) {
        $st->execute([$k, $v]);
    }

    $insUser = $pdo->prepare("INSERT INTO users (username,password_hash,name,email,role) VALUES (?,?,?,?,?)");
    $insUser->execute(['admin', password_hash('admin123', PASSWORD_DEFAULT), 'Administrator', 'admin@perusahaan.example', 'admin']);
    $adminId = (int)$pdo->lastInsertId();
    $insUser->execute(['manager', password_hash('manager123', PASSWORD_DEFAULT), 'Manajer Gudang', 'manager@perusahaan.example', 'manager']);
    $insUser->execute(['operator', password_hash('operator123', PASSWORD_DEFAULT), 'Operator Gudang', 'operator@perusahaan.example', 'operator']);
    $insUser->execute(['viewer', password_hash('viewer123', PASSWORD_DEFAULT), 'Viewer (Baca Saja)', 'viewer@perusahaan.example', 'viewer']);

    $cat = [];
    $stc = $pdo->prepare("INSERT INTO categories (name,description) VALUES (?,?)");
    foreach ([['Elektronik','Perangkat elektronik & IT'],['ATK & Kantor','Alat tulis dan kebutuhan kantor'],['Furnitur','Meja, kursi, dan perabot'],['Kebersihan','Bahan kebersihan & janitorial'],['Bahan Produksi','Bahan baku produksi']] as [$n,$d]) {
        $stc->execute([$n,$d]); $cat[$n] = (int)$pdo->lastInsertId();
    }
    $unit = [];
    $stu = $pdo->prepare("INSERT INTO units (name,symbol) VALUES (?,?)");
    foreach ([['Pieces','pcs'],['Unit','unit'],['Box','box'],['Pack','pack'],['Rim','rim'],['Kilogram','kg'],['Liter','ltr'],['Meter','mtr']] as [$n,$s]) {
        $stu->execute([$n,$s]); $unit[$s] = (int)$pdo->lastInsertId();
    }
    $wh = [];
    $stw = $pdo->prepare("INSERT INTO warehouses (code,name,address,pic,phone) VALUES (?,?,?,?,?)");
    foreach ([['WH-UTAMA','Gudang Utama — Jakarta','Jl. Merdeka No. 88, Jakarta Selatan','Budi Santoso','0812-0001-0001'],['WH-CABANG','Gudang Cabang — Surabaya','Jl. Raya Menganti KM 9, Gresik','Siti Rahayu','0813-0002-0002']] as $r) {
        $stw->execute($r); $wh[$r[0]] = (int)$pdo->lastInsertId();
    }
    $sup = [];
    $sts = $pdo->prepare("INSERT INTO suppliers (name,company,pic,phone,email,address,payment_term) VALUES (?,?,?,?,?,?,?)");
    foreach ([['PT Sumber Jaya Abadi','PT Sumber Jaya Abadi','Andi Wijaya','021-5501-2233','sales@sumberjaya.example','Kawasan Industri MM2100, Bekasi','TOP 30 hari'],['CV Maju Bersama','CV Maju Bersama','Dewi Lestari','021-6688-9900','info@majubersama.example','Jl. Pluit Raya No. 12, Jakarta Utara','TOP 14 hari'],['PT Techno Distribusi Indonesia','PT Techno Distribusi Indonesia','Rizky Pratama','021-3000-7788','order@technodist.example','Jl. Gading Serpong Blok B2, Tangerang','TOP 30 hari']] as $r) {
        $sts->execute($r); $sup[$r[0]] = (int)$pdo->lastInsertId();
    }
    $cust = [];
    $stcu = $pdo->prepare("INSERT INTO customers (name,type,pic,phone,address) VALUES (?,?,?,?,?)");
    foreach ([['Departemen Produksi','departemen','Hendra Gunawan','0812-1111-0001','Internal'],['Departemen Operasional','departemen','Lina Marlina','0812-1111-0002','Internal'],['PT Ritel Berkah Cabang','customer','Agus Salim','021-7700-1122','Jl. Sudirman Kav. 5, Jakarta']] as $r) {
        $stcu->execute($r); $cust[$r[0]] = (int)$pdo->lastInsertId();
    }

    // sku, barcode, name, cat, unit, buy, sell, min, reorder, max, trackBatch, trackExpiry, stockUtama, stockCabang, batch, expiryMonths
    $products = [
        ['BRG-001','8990001000011','Kursi Kantor Ergonomis Hitam','Furnitur','unit',850000,1250000,10,15,200,0,0,42,8,'',0],
        ['BRG-002','8990001000028','Meja Kerja 120x60 cm Kayu Mahoni','Furnitur','unit',1150000,1750000,8,12,150,0,0,18,3,'',0],
        ['BRG-003','8990001000035','Kertas HVS A4 80 gsm (1 Rim)','ATK & Kantor','rim',48000,65000,50,80,2000,1,0,320,60,'BATCH-2026-001',0],
        ['BRG-004','8990001000042','Pulpen Snowman Hitam 0.7 mm','ATK & Kantor','box',36000,55000,30,50,1000,0,0,140,25,'',0],
        ['BRG-005','8990001000059','Tinta Printer Epson T664 Hitam','Elektronik','pcs',115000,150000,20,30,500,1,1,9,4,'TINTA-2601',2],
        ['BRG-006','8990001000066','Mouse Wireless Logitech M331','Elektronik','pcs',185000,275000,25,40,800,0,0,76,12,'',0],
        ['BRG-007','8990001000073','Keyboard USB Logitech K120','Elektronik','pcs',165000,245000,20,30,600,0,0,58,9,'',0],
        ['BRG-008','8990001000080','Monitor LED 24 inch Full HD','Elektronik','unit',1650000,2299000,6,10,200,0,0,14,2,'',0],
        ['BRG-009','8990001000097','Kabel HDMI 1.5 m','Elektronik','pcs',45000,75000,40,60,1000,0,0,210,35,'',0],
        ['BRG-010','8990001000103','Sabun Cuci Tangan 500 ml','Kebersihan','pcs',18000,28000,60,100,3000,1,1,420,80,'SBN-2603',18],
        ['BRG-011','8990001000110','Detergen Bubuk 1 kg','Kebersihan','kg',22000,34000,50,80,2500,1,1,12,5,'DTR-2602',1],
        ['BRG-012','8990001000127','Tisu Gulung 2 Ply (12 Roll)','Kebersihan','pack',38000,56000,40,70,2000,1,1,95,0,'TSU-2604',24],
        ['BRG-013','8990001000134','Buku Tulis Garis 58 Lembar','ATK & Kantor','pcs',7500,12000,200,300,10000,0,0,850,120,'',0],
        ['BRG-014','8990001000141','Lemari Arsip Besi 4 Laci','Furnitur','unit',2150000,3100000,4,6,80,0,0,7,1,'',0],
        ['BRG-015','8990001000158','Bahan Kemasan Kardus Box 40x30x20','Bahan Produksi','pcs',6500,0,500,800,20000,0,0,2400,300,'',0],
        ['BRG-016','8990001000165','Plastik Wrap Stretch Film 50 cm','Bahan Produksi','pack',52000,78000,30,50,1500,1,1,64,10,'WRP-2605',30],
    ];
    $stp = $pdo->prepare("INSERT INTO products (sku,barcode,name,category_id,unit_id,buy_price,sell_price,min_stock,reorder_point,max_stock,track_batch,track_expiry,default_warehouse_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $prodIds = [];
    foreach ($products as $r) {
        [$sku,$bc,$name,$c,$u,$buy,$sell,$min,$re,$max,$tb,$te,$s1,$s2,$batch,$expMo] = $r;
        $stp->execute([$sku,$bc,$name,$cat[$c],$unit[$u],$buy,$sell,$min,$re,$max,$tb,$te,$wh['WH-UTAMA']]);
        $id = (int)$pdo->lastInsertId();
        $prodIds[$sku] = $id;
        $expiry = $expMo ? date('Y-m-d', strtotime("+{$expMo} months")) : null;
        if ($s1 > 0) {
            move_stock($pdo, $id, $wh['WH-UTAMA'], (float)$s1, 'opening', 'seed', null, 'Stok awal migrasi sistem', $adminId, $batch, $expiry, $buy);
        }
        if ($s2 > 0) {
            move_stock($pdo, $id, $wh['WH-CABANG'], (float)$s2, 'opening', 'seed', null, 'Stok awal gudang cabang', $adminId, $batch, $expiry, $buy);
        }
    }

    // Riwayat mutasi contoh 14 hari terakhir (untuk grafik dashboard) — dibuat dengan move_stock lalu tanggal digeser.
    $hist = [
        ['BRG-003','WH-UTAMA','in',120,'Penerimaan supplier'],
        ['BRG-010','WH-UTAMA','out',-65,'Serah ke Departemen Operasional'],
        ['BRG-006','WH-UTAMA','out',-18,'Penjualan ritel'],
        ['BRG-015','WH-UTAMA','out',-400,'Pemakaian produksi'],
        ['BRG-009','WH-UTAMA','in',90,'Penerimaan supplier'],
        ['BRG-013','WH-UTAMA','out',-150,'Serah ke Departemen Produksi'],
        ['BRG-011','WH-UTAMA','out',-8,'Serah ke Departemen Operasional'],
    ];
    $daysList = [13,11,9,7,5,3,1];
    foreach ($hist as $i => [$sku,$whCode,$type,$qty,$note]) {
        $pid = $prodIds[$sku]; $wid = $wh[$whCode];
        $cur = (float)$pdo->query("SELECT qty FROM stocks WHERE product_id=$pid AND warehouse_id=$wid")->fetchColumn();
        if ($type === 'out' && $cur + $qty < 0) { continue; }
        move_stock($pdo, $pid, $wid, (float)$qty, $type, 'seed', null, $note, $adminId, '', null, 0);
        $lastId = (int)$pdo->lastInsertId();
        $pdo->exec("UPDATE stock_movements SET created_at = DATE_SUB(NOW(), INTERVAL {$daysList[$i]} DAY) WHERE id = $lastId");
    }

    // Contoh Purchase Order
    $code = 'PO/' . date('Ym') . '/0001';
    $pdo->prepare("INSERT INTO purchase_orders (code,supplier_id,order_date,expected_date,status,note,created_by) VALUES (?,?,?,?,?,?,?)")
        ->execute([$code, $sup['PT Sumber Jaya Abadi'], date('Y-m-d'), date('Y-m-d', strtotime('+7 days')), 'ordered', 'Pengadaan ulang stok ATK', $adminId]);
    $poId = (int)$pdo->lastInsertId();
    $item = $pdo->prepare("INSERT INTO purchase_items (purchase_id,product_id,qty,received_qty,unit_price) VALUES (?,?,?,?,?)");
    $item->execute([$poId, $prodIds['BRG-003'], 500, 0, 48000]);
    $item->execute([$poId, $prodIds['BRG-004'], 100, 0, 36000]);

    $pdo->prepare("INSERT INTO audit_logs (user_id,username,action,entity,entity_id,detail) VALUES (?,?,?,?,?,?)")
        ->execute([$adminId,'admin','install','system','inventori_pro','Instalasi awal & seed data contoh berhasil']);
    return true;
}
