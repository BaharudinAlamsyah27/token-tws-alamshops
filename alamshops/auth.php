<?php
// auth.php
function generate_token($pdo, $name = 'default', $ttl_seconds = 86400) {
    // id: 8 hex chars
    $id = bin2hex(random_bytes(8));
    // secret token (kembalikan kepada client)
    $secret = bin2hex(random_bytes(32)); // 64 hex chars
    $token_hash = password_hash($secret, PASSWORD_DEFAULT);
    $expires_at = date('Y-m-d H:i:s', time() + $ttl_seconds);

    $stmt = $pdo->prepare("INSERT INTO api_tokens (id, name, token_hash, expires_at) VALUES (?, ?, ?, ?)");
    $stmt->execute([$id, $name, $token_hash, $expires_at]);

    // return token that client will use
    return $id . '.' . $secret;
}

function get_bearer_token_from_headers() {
    $headers = null;
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $headers = trim($_SERVER["HTTP_AUTHORIZATION"]);
    } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $headers = trim($_SERVER["REDIRECT_HTTP_AUTHORIZATION"]);
    } elseif (function_exists('apache_request_headers')) {
        $requestHeaders = apache_request_headers();
        if (isset($requestHeaders['Authorization'])) {
            $headers = trim($requestHeaders['Authorization']);
        }
    }
    if ($headers) {
        if (stripos($headers, 'Bearer ') === 0) {
            return substr($headers, 7);
        }
        // sometimes token is sent raw in header (x-api-key)
    }
    // also check x-api-key
    if (!empty($_SERVER['HTTP_X_API_KEY'])) {
        return trim($_SERVER['HTTP_X_API_KEY']);
    }
    return null;
}

function validate_token($pdo, $token_full) {
    // token_full = id.secret
    if (!$token_full || strpos($token_full, '.') === false) return false;
    list($id, $secret) = explode('.', $token_full, 2);
    if (!$id || !$secret) return false;

    $stmt = $pdo->prepare("SELECT token_hash, expires_at FROM api_tokens WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return false;

    // check expiry
    if (strtotime($row['expires_at']) < time()) {
        return false;
    }

    // verify secret against stored hash
    if (password_verify($secret, $row['token_hash'])) {
        return true;
    }

    return false;
}

function require_api_token($pdo) {
    // Allow OPTIONS preflight for CORS
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') return true;

    $token = get_bearer_token_from_headers();
    if (!$token) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['status'=>'error','message'=>'API token required']);
        exit;
    }
    if (!validate_token($pdo, $token)) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['status'=>'error','message'=>'Invalid or expired API token']);
        exit;
    }
    return true;
}
?>
