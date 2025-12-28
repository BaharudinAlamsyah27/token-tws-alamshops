<?php
// api.php - SERVER UTAMA (FULL VERSION)
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-API-KEY");

// Handle Preflight Request (CORS)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit(0); }

// Load Dependencies
require_once 'db.php';
require_once 'auth.php';
require_once 'log.php';

// =============================================================
// 1. ROUTING & PARSING URL (LOGIKA BARU - ANTI ERROR 401)
// =============================================================
$script_name = $_SERVER['SCRIPT_NAME']; // contoh: /token/alamshops/api.php
$request_uri = $_SERVER['REQUEST_URI']; // contoh: /token/alamshops/api.php/tokens?search=abc

// A. Hapus Query String (segala sesuatu setelah tanda ?)
if (strpos($request_uri, '?') !== false) {
    $request_uri = explode('?', $request_uri)[0];
}

// B. Hapus Folder Dasar (Base Directory) agar sisa endpoint-nya saja
$base_dir = dirname($script_name);
// Pastikan hanya me-replace bagian depan URL
if (strpos($request_uri, $base_dir) === 0) {
    $path = substr($request_uri, strlen($base_dir));
} else {
    $path = $request_uri;
}

// C. PENTING: Hapus string "/api.php" jika URL dipanggil langsung
$path = str_replace('/api.php', '', $path);

// D. Bersihkan Slash di depan/belakang dan pecah menjadi array
$path = trim($path, '/');
$segments = explode('/', $path);

$endpoint = $segments[0] ?? ''; // tokens, shops, atau billshop
$id = $segments[1] ?? null;     // ID data (jika ada)

// E. Ambil Input JSON dari Body
$input = json_decode(file_get_contents('php://input'), true) ?? [];


// =============================================================
// 2. ENDPOINT PUBLIC: /tokens (Login / Buat Token)
// =============================================================
if ($endpoint === 'tokens' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $name = $input['name'] ?? 'client';
        // Buat token (berlaku 7 hari)
        $token = generate_token($pdo, $name, 7 * 86400); 
        echo json_encode(['status' => 'success', 'token' => $token]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

// =============================================================
// 3. PROTEKSI & LOGGING (Middleware)
// Semua kode di bawah ini butuh Token Bearer
// =============================================================
require_api_token($pdo);

// Catat Log ke tabel api_logs
$token_full = get_bearer_token_from_headers();
$token_id = explode('.', $token_full)[0] ?? 'unknown';
logActivity($pdo, $token_id, $endpoint, $_SERVER['REQUEST_METHOD'], $input);


// =============================================================
// 4. ENDPOINT DATA: /billshop (CRUD Data Toko)
// =============================================================
if ($endpoint === 'shops' || $endpoint === 'billshop') {
    
    // --- READ (GET) ---
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if ($id) {
            // Ambil 1 Data berdasarkan ID
            $stmt = $pdo->prepare("SELECT * FROM billshop WHERE id = ?");
            $stmt->execute([$id]);
            $data = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if($data) {
                echo json_encode(['status'=>'success', 'data'=>$data]);
            } else { 
                http_response_code(404); 
                echo json_encode(['status'=>'error', 'message'=>'Data not found']); 
            }
        } else {
            // Ambil Semua Data (Dengan fitur Search Search)
            $sql = "SELECT * FROM billshop";
            if (!empty($_GET['search'])) {
                $sql .= " WHERE name LIKE :s OR owner LIKE :s";
                $stmt = $pdo->prepare($sql);
                $stmt->execute(['s' => "%{$_GET['search']}%"]);
            } else {
                $stmt = $pdo->query($sql . " ORDER BY id DESC");
            }
            echo json_encode(['status'=>'success', 'data'=>$stmt->fetchAll(PDO::FETCH_ASSOC)]);
        }
    }

    // --- CREATE (POST) ---
    elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            // Validasi sederhana
            if (empty($input['name']) || empty($input['address'])) {
                throw new Exception("Nama dan Alamat wajib diisi");
            }

            $stmt = $pdo->prepare("INSERT INTO billshop (name, address, city, owner) VALUES (?, ?, ?, ?)");
            $stmt->execute([
                $input['name'] ?? '', 
                $input['address'] ?? '', 
                $input['city'] ?? '', 
                $input['owner'] ?? ''
            ]);
            echo json_encode(['status'=>'success', 'message'=>'Data toko berhasil disimpan']);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status'=>'error', 'message'=>$e->getMessage()]);
        }
    }

    // --- UPDATE (PUT) ---
    elseif ($_SERVER['REQUEST_METHOD'] === 'PUT') {
        if (!$id) { 
            http_response_code(400);
            echo json_encode(['status'=>'error', 'message'=>'ID required']); 
            exit; 
        }

        try {
            $stmt = $pdo->prepare("UPDATE billshop SET name=?, address=?, city=?, owner=? WHERE id=?");
            $stmt->execute([
                $input['name'], $input['address'], $input['city'], $input['owner'], $id
            ]);
            echo json_encode(['status'=>'success', 'message'=>'Data toko berhasil diupdate']);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status'=>'error', 'message'=>$e->getMessage()]);
        }
    }

    // --- DELETE (DELETE) ---
    elseif ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        if (!$id) { 
            http_response_code(400);
            echo json_encode(['status'=>'error', 'message'=>'ID required']); 
            exit; 
        }
        
        try {
            $stmt = $pdo->prepare("DELETE FROM billshop WHERE id=?");
            $stmt->execute([$id]);
            echo json_encode(['status'=>'success', 'message'=>'Data toko berhasil dihapus']);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status'=>'error', 'message'=>$e->getMessage()]);
        }
    }

} else {
    // Jika endpoint tidak dikenali (misal: /salah-alamat)
    http_response_code(404);
    echo json_encode(['status'=>'error', 'message'=>'Endpoint not found']);
}
?>