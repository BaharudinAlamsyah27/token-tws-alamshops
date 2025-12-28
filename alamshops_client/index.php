<?php
session_start();

// ==========================================
// KONFIGURASI ALAMAT SERVER
// ==========================================
$base_api_url = 'http://localhost/token/alamshops'; 

// FUNGSI CURL (Jembatan ke Server)
function callAPI($method, $endpoint, $data = false) {
    global $base_api_url;
    $url = $base_api_url . $endpoint;
    
    $curl = curl_init();
    $headers = ['Content-Type: application/json'];
    
    // Pasang Token di Header jika ada
    if (isset($_SESSION['token'])) {
        $headers[] = "Authorization: Bearer " . $_SESSION['token'];
    }

    curl_setopt($curl, CURLOPT_URL, $url);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

    if ($method == "POST") {
        curl_setopt($curl, CURLOPT_POST, 1);
        if ($data) curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($data));
    }
    if ($method == "PUT") {
        curl_setopt($curl, CURLOPT_CUSTOMREQUEST, "PUT");
        if ($data) curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($data));
    }
    if ($method == "DELETE") {
        curl_setopt($curl, CURLOPT_CUSTOMREQUEST, "DELETE");
    }

    $result = curl_exec($curl);
    curl_close($curl);
    return json_decode($result, true);
}

// LOGIC 1: LOGOUT
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: index.php"); exit;
}

// LOGIC 2: GENERATE TOKEN (LOGIN)
if (isset($_POST['act']) && $_POST['act'] == 'generate_token') {
    $resp = callAPI('POST', '/tokens', [
        'name' => $_POST['client_name'],
        'ttl_days' => 7
    ]);
    
    if (isset($resp['token'])) {
        $_SESSION['token'] = $resp['token'];
        header("Location: index.php"); exit;
    } else {
        $error = "Gagal membuat token: " . ($resp['message'] ?? 'Error Server');
    }
}

// TAMPILAN HALAMAN LOGIN TOKEN
if (!isset($_SESSION['token'])) {
?>
<!DOCTYPE html>
<html>
<head>
    <title>Login Client - Alam Shops</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex justify-content-center align-items-center" style="height:100vh;">
    <div class="card shadow p-4" style="width:450px;">
        <h4 class="mb-3">Generate API Token</h4>
        <p class="text-muted small">Masukkan nama client untuk mendapatkan akses token.</p>
        <?php if(isset($error)): ?><div class="alert alert-danger"><?= $error ?></div><?php endif; ?>
        
        <form method="POST">
            <input type="hidden" name="act" value="generate_token">
            <div class="mb-3">
                <label class="fw-bold">Nama Client</label>
                <input type="text" name="client_name" class="form-control" placeholder="Contoh: alam-client-01" required>
            </div>
            <button class="btn btn-primary w-100">Generate Token</button>
        </form>
    </div>
</body>
</html>
<?php exit; } ?>

<?php
// LOGIC 3: CRUD ACTION (Hanya jalan jika sudah ada Token)
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $act = $_POST['act'] ?? '';
    
    $payload = [
        'name'    => $_POST['name'] ?? '',
        'address' => $_POST['address'] ?? '',
        'city'    => $_POST['city'] ?? '',
        'owner'   => $_POST['owner'] ?? ''
    ];

    if ($act == 'add') {
        callAPI('POST', '/billshop', $payload);
    } 
    elseif ($act == 'edit') {
        $id = $_POST['id'];
        callAPI('PUT', '/billshop/' . $id, $payload);
    } 
    elseif ($act == 'delete') {
        if(isset($_POST['id'])) {
            callAPI('DELETE', '/billshop/' . $_POST['id']);
        }
    }
    
    header("Location: index.php"); exit;
}

// AMBIL DATA DARI SERVER
$search = $_GET['search'] ?? '';
$endpoint = '/billshop' . ($search ? '?search='.urlencode($search) : '');
$response = callAPI('GET', $endpoint);
$data_toko = $response['data'] ?? [];
?>

<!DOCTYPE html>
<html>
<head>
    <title>Data Toko (Alam Shops)</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <style>
        body { background-color: #f8f9fa; }
        .table-header { background-color: #343a40; color: white; }
    </style>
</head>
<body class="container py-5">

    <div class="mb-4">
        <h2 class="fw-bold">Data Toko</h2>
        <div class="alert alert-info d-flex justify-content-between align-items-center py-2">
            <small class="text-truncate" style="max-width: 80%;">
                <strong>API Token:</strong> <?= $_SESSION['token'] ?>
            </small>
            <a href="?logout=1" class="btn btn-sm btn-outline-danger">Reset / Generate New Token</a>
        </div>
    </div>

    <div class="card p-3 mb-4 shadow-sm border-0">
        <div class="row g-2">
            <div class="col-md-8">
                <form class="d-flex gap-2">
                    <input type="text" name="search" class="form-control" placeholder="Cari Name atau Owner..." value="<?= htmlspecialchars($search) ?>">
                    <button class="btn btn-outline-primary">Cari</button>
                </form>
            </div>
            <div class="col-md-4 text-end">
                <button type="button" class="btn btn-success w-100" data-bs-toggle="modal" data-bs-target="#modalAdd">+ Tambah Data Toko</button>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body p-0">
            <table class="table table-hover table-bordered mb-0">
                <thead class="table-dark text-center">
                    <tr>
                        <th width="10%">Shops ID</th>
                        <th>Name</th>
                        <th>Address</th>
                        <th>City</th>
                        <th>Owner</th>
                        <th width="15%">Aksi</th>
                    </tr>
                </thead>
                <tbody class="align-middle">
                    <?php if(empty($data_toko)): ?>
                        <tr><td colspan="6" class="text-center py-4 text-muted">Belum ada data toko.</td></tr>
                    <?php else: ?>
                        <?php foreach($data_toko as $row): ?>
                        <tr>
                            <td class="text-center fw-bold"><?= $row['id'] ?></td>
                            <td><?= htmlspecialchars($row['name']) ?></td>
                            <td><?= htmlspecialchars($row['address']) ?></td>
                            <td><?= htmlspecialchars($row['city']) ?></td>
                            <td><?= htmlspecialchars($row['owner']) ?></td>
                            <td class="text-center">
                                <button class="btn btn-warning btn-sm" onclick='edit(<?= json_encode($row) ?>)'>Edit</button>
                                <form method="POST" class="d-inline" onsubmit="return confirm('Yakin ingin menghapus Data Toko ID: <?= $row['id'] ?>?')">
                                    <input type="hidden" name="act" value="delete">
                                    <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                    <button class="btn btn-danger btn-sm">Hapus</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="modal fade" id="modalAdd">
        <div class="modal-dialog">
            <form method="POST" class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">Tambah Data Toko</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="act" value="add">
                    <div class="mb-3"><label class="form-label fw-bold">Name</label><input name="name" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label fw-bold">Address</label><input name="address" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label fw-bold">City</label><input name="city" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label fw-bold">Owner</label><input name="owner" class="form-control" required></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button class="btn btn-success">Simpan Data</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="modalEdit">
        <div class="modal-dialog">
            <form method="POST" class="modal-content">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title">Edit Data Toko</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="act" value="edit">
                    <input type="hidden" name="id" id="e_id">
                    <div class="mb-3"><label class="form-label fw-bold">Shops ID</label><input id="display_id" class="form-control" readonly disabled></div>
                    
                    <div class="mb-3"><label class="form-label fw-bold">Name</label><input name="name" id="e_name" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label fw-bold">Address</label><input name="address" id="e_address" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label fw-bold">City</label><input name="city" id="e_city" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label fw-bold">Owner</label><input name="owner" id="e_owner" class="form-control" required></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button class="btn btn-primary">Update Data</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    function edit(data) {
        document.getElementById('e_id').value = data.id;
        document.getElementById('display_id').value = data.id; // Tampilkan ID di form
        document.getElementById('e_name').value = data.name;
        document.getElementById('e_address').value = data.address;
        document.getElementById('e_city').value = data.city;
        document.getElementById('e_owner').value = data.owner;
        new bootstrap.Modal(document.getElementById('modalEdit')).show();
    }
    </script>
</body>
</html>