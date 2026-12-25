<?php
// Wajib: Header JSON & CORS agar fetch() dari index.html selalu terbaca dengan benar
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Konfigurasi Koneksi MySQL (Hosting)
$db_host = 'localhost';
$db_port = '3306';
$db_name = 'u876476966_snack2027';
$db_user = 'u876476966_snack2027';
$db_pass = '#Ines1234567890';

try {
    $pdo = new PDO(
        "mysql:host={$db_host};port={$db_port};dbname={$db_name};charset=utf8mb4",
        $db_user,
        $db_pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    // Fallback otomatis ke 127.0.0.1 jika socket 'localhost' bermasalah di hosting
    try {
        $pdo = new PDO(
            "mysql:host=127.0.0.1;port={$db_port};dbname={$db_name};charset=utf8mb4",
            $db_user,
            $db_pass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
    } catch (PDOException $e2) {
        http_response_code(500);
        echo json_encode([
            'ok' => false,
            'error' => 'Koneksi database gagal: ' . $e2->getMessage()
        ]);
        exit;
    }
}

$action = $_GET['action'] ?? 'bootstrap';
$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true) ?? [];

function respond($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

// =========================================================================
// ROUTER ENDPOINT API
// =========================================================================
try {
    // 1. Ambil seluruh data awal untuk Dashboard & semua modul
    if ($action === 'bootstrap' && $method === 'GET') {
        $settings = $pdo->query("SELECT * FROM settings WHERE id = 1")->fetch() ?: [
            'business_name' => 'SnackImportSubb',
            'tagline' => 'Personal Shopper & Jastip Impor',
            'city' => 'Surabaya',
            'fx_json' => '[]'
        ];
        respond([
            'ok' => true,
            'settings' => $settings,
            'batches' => $pdo->query("SELECT * FROM batches ORDER BY start_date DESC")->fetchAll(),
            'customers' => $pdo->query("SELECT * FROM customers ORDER BY created_at DESC")->fetchAll(),
            'products' => $pdo->query("SELECT * FROM products ORDER BY id DESC")->fetchAll(),
            'orders' => $pdo->query("SELECT * FROM orders ORDER BY order_date DESC")->fetchAll(),
            'packings' => $pdo->query("SELECT * FROM packings ORDER BY updated_at DESC")->fetchAll(),
            'shippings' => $pdo->query("SELECT * FROM shippings ORDER BY id DESC")->fetchAll(),
            'hpp_history' => $pdo->query("SELECT * FROM hpp_history ORDER BY saved_at DESC")->fetchAll(),
        ]);
    }

    // 2. Tambah Customer Baru
    if ($action === 'add_customer' && $method === 'POST') {
        $id = 'CUST-' . strtoupper(substr(uniqid(), -6));
        $stmt = $pdo->prepare("INSERT INTO customers (id, name, whatsapp, city, addresses_json, note, active, created_at) VALUES (?,?,?,?,?,?,1,CURDATE())");
        $addresses = json_encode([[
            'id' => 'ADR-' . rand(100, 999),
            'recipient' => $input['name'] ?? '',
            'phone' => $input['whatsapp'] ?? '',
            'fullAddress' => $input['address'] ?? ''
        ]]);
        $stmt->execute([
            $id,
            trim($input['name'] ?? ''),
            preg_replace('/\D/', '', $input['whatsapp'] ?? ''),
            trim($input['city'] ?? ''),
            $addresses,
            trim($input['note'] ?? '')
        ]);
        respond(['ok' => true, 'id' => $id, 'message' => 'Customer berhasil ditambahkan.']);
    }

    // 3. Tambah Produk Baru
    if ($action === 'add_product' && $method === 'POST') {
        $id = 'PRD-' . strtoupper(substr(uniqid(), -5));
        $sku = 'SKU-' . strtoupper(substr(uniqid(), -5));
        $costOrig = floatval($input['cost_original'] ?? 0);
        $fx = floatval($input['fx_rate'] ?? 1);
        $costIdr = $costOrig * $fx;
        $stmt = $pdo->prepare("INSERT INTO products (id, sku, name, category, variant, cost_original, currency, fx_rate, cost_idr, sell_price_idr, weight_gram, active) VALUES (?,?,?,?,?,?,?,?,?,?,?,1)");
        $stmt->execute([
            $id, $sku,
            trim($input['name'] ?? ''),
            trim($input['category'] ?? 'Snack'),
            trim($input['variant'] ?? ''),
            $costOrig,
            trim($input['currency'] ?? 'CNY'),
            $fx,
            $costIdr,
            floatval($input['sell_price_idr'] ?? 0),
            intval($input['weight_gram'] ?? 0)
        ]);
        respond(['ok' => true, 'id' => $id, 'message' => 'Produk berhasil ditambahkan.']);
    }

    // 4. Tambah Order Baru
    if ($action === 'add_order' && $method === 'POST') {
        $id = 'ORD-' . strtoupper(substr(uniqid(), -5));
        $count = intval($pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn()) + 1;
        $orderNo = 'SIS-2027-' . str_pad($count, 3, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare("INSERT INTO orders (id, order_no, customer_id, customer_name, address_snapshot, batch_id, order_date, product_id, product_name, variant, qty, unit_price_idr, status, note) VALUES (?,?,?,?,?,?,CURDATE(),?,?,?,?,?,'Order Aktif',?)");
        $stmt->execute([
            $id, $orderNo,
            $input['customer_id'] ?? '',
            $input['customer_name'] ?? '',
            $input['address_snapshot'] ?? '',
            $input['batch_id'] ?? null,
            $input['product_id'] ?? null,
            $input['product_name'] ?? '',
            $input['variant'] ?? '',
            intval($input['qty'] ?? 1),
            floatval($input['unit_price_idr'] ?? 0),
            trim($input['note'] ?? '')
        ]);
        respond(['ok' => true, 'id' => $id, 'order_no' => $orderNo, 'message' => "Order $orderNo berhasil disimpan."]);
    }

    // 5. Ubah Status Order (Order Aktif <-> Sudah Dikirim)
    if ($action === 'toggle_order_status' && $method === 'POST') {
        $next = ($input['current_status'] === 'Order Aktif') ? 'Sudah Dikirim' : 'Order Aktif';
        $stmt = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
        $stmt->execute([$next, $input['id']]);
        respond(['ok' => true, 'status' => $next]);
    }

    // 6. Tambah Data Packing
    if ($action === 'add_packing' && $method === 'POST') {
        $id = 'PCK-' . strtoupper(substr(uniqid(), -5));
        $stmt = $pdo->prepare("INSERT INTO packings (id, order_no, customer_name, product_name, variant, ordered_qty, available_qty, packed_qty, shortage_note, refund_idr, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,CURDATE())");
        $stmt->execute([
            $id,
            $input['order_no'] ?? '',
            $input['customer_name'] ?? '',
            $input['product_name'] ?? '',
            $input['variant'] ?? '',
            intval($input['ordered_qty'] ?? 0),
            intval($input['available_qty'] ?? 0),
            intval($input['packed_qty'] ?? 0),
            $input['shortage_note'] ?? '',
            floatval($input['refund_idr'] ?? 0)
        ]);
        respond(['ok' => true, 'id' => $id, 'message' => 'Data packing berhasil disimpan.']);
    }

    // 7. Simpan Riwayat HPP per KG
    if ($action === 'save_hpp' && $method === 'POST') {
        $id = 'HPP-' . strtoupper(substr(uniqid(), -5));
        $totalCost = floatval($input['total_cost_idr'] ?? 0);
        $weight = max(0.1, floatval($input['total_weight_kg'] ?? 1));
        $hpp = $totalCost / $weight;
        $stmt = $pdo->prepare("INSERT INTO hpp_history (id, batch_id, batch_name, total_cost_idr, total_weight_kg, hpp_per_kg, saved_at) VALUES (?,?,?,?,?,?,CURDATE())");
        $stmt->execute([
            $id,
            $input['batch_id'] ?? 'UMUM',
            $input['batch_name'] ?? 'Batch Umum',
            $totalCost,
            $weight,
            $hpp
        ]);
        respond(['ok' => true, 'id' => $id, 'hpp_per_kg' => $hpp, 'message' => 'Riwayat HPP/kg disimpan.']);
    }

    respond(['ok' => false, 'error' => 'Endpoint tidak ditemukan.'], 404);
} catch (Exception $e) {
    respond(['ok' => false, 'error' => $e->getMessage()], 500);
}