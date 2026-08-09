<?php
/**
 * Common helpers, response utilities, auth middleware
 */

require_once __DIR__ . '/../config/database.php';

// ── CORS ────────────────────────────────────────────────────
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Session-Token');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ── JSON helpers ────────────────────────────────────────────
function jsonOk(array $data = [], string $message = 'OK', int $code = 200): void {
    http_response_code($code);
    echo json_encode(['success' => true, 'message' => $message] + $data);
    exit;
}

function jsonErr(string $message = 'Error', int $code = 400, array $extra = []): void {
    http_response_code($code);
    echo json_encode(['success' => false, 'message' => $message] + $extra);
    exit;
}

// ── Input helpers ────────────────────────────────────────────
function getBody(): array {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function getParam(string $key, $default = null) {
    return $_GET[$key] ?? $_POST[$key] ?? $default;
}

function required(array $body, array $fields): void {
    foreach ($fields as $f) {
        if (!isset($body[$f]) || trim((string)$body[$f]) === '') {
            jsonErr("Field '$f' is required.", 422);
        }
    }
}

// ── Password helpers ─────────────────────────────────────────
function hashPassword(string $pw): string {
    return password_hash($pw, PASSWORD_BCRYPT, ['cost' => 12]);
}

function verifyPassword(string $pw, string $hash): bool {
    return password_verify($pw, $hash);
}

// ── Session token helpers ─────────────────────────────────────
function generateToken(int $bytes = 32): string {
    return bin2hex(random_bytes($bytes));
}

function createSession(int $userId, string $ip = '', string $ua = ''): string {
    $db      = getDB();
    $token   = generateToken(32);
    $expires = date('Y-m-d H:i:s', time() + SESSION_LIFETIME);

    $stmt = $db->prepare(
        'INSERT INTO sessions (id, user_id, ip_address, user_agent, expires_at)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$token, $userId, $ip, $ua, $expires]);
    return $token;
}

function getSessionUser(): ?array {
    $token = $_SERVER['HTTP_X_SESSION_TOKEN']
          ?? ($_SERVER['HTTP_AUTHORIZATION'] ? str_replace('Bearer ', '', $_SERVER['HTTP_AUTHORIZATION']) : null)
          ?? null;

    if (!$token) return null;

    $db   = getDB();
    $stmt = $db->prepare(
        'SELECT u.id, u.full_name, u.email, u.role, u.avatar_url
         FROM sessions s
         JOIN users u ON u.id = s.user_id
         WHERE s.id = ? AND s.expires_at > NOW()'
    );
    $stmt->execute([$token]);
    return $stmt->fetch() ?: null;
}

function requireAuth(): array {
    $user = getSessionUser();
    if (!$user) jsonErr('Unauthorized. Please log in.', 401);
    return $user;
}

function requireAdmin(): array {
    $user = requireAuth();
    if ($user['role'] !== 'admin') jsonErr('Forbidden. Admin only.', 403);
    return $user;
}

// ── Sanitize ──────────────────────────────────────────────────
function clean(string $str): string {
    return htmlspecialchars(trim($str), ENT_QUOTES, 'UTF-8');
}

function validateEmail(string $email): bool {
    return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
}

// ── Pagination helper ─────────────────────────────────────────
function paginate(int $page = 1, int $limit = 20): array {
    $page   = max(1, $page);
    $limit  = min(100, max(1, $limit));
    $offset = ($page - 1) * $limit;
    return compact('page', 'limit', 'offset');
}
