<?php
/**
 * API: Authentication
 * Routes:
 *   POST /api/auth.php?action=signup
 *   POST /api/auth.php?action=login
 *   POST /api/auth.php?action=logout
 *   GET  /api/auth.php?action=me
 */

require_once __DIR__ . '/../includes/helpers.php';

$action = getParam('action', '');
$method = $_SERVER['REQUEST_METHOD'];

// ── SIGNUP ───────────────────────────────────────────────────
if ($action === 'signup' && $method === 'POST') {
    $body = getBody();
    required($body, ['full_name', 'email', 'password']);

    $fullName = clean($body['full_name']);
    $email    = strtolower(trim($body['email']));
    $password = $body['password'];

    if (!validateEmail($email))
        jsonErr('Invalid email address.', 422);

    if (strlen($password) < 8)
        jsonErr('Password must be at least 8 characters.', 422);

    if (strlen($fullName) < 2)
        jsonErr('Full name must be at least 2 characters.', 422);

    $db   = getDB();
    $stmt = $db->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetch()) jsonErr('Email is already registered.', 409);

    $hash  = hashPassword($password);
    $token = generateToken(32);

    $stmt = $db->prepare(
        'INSERT INTO users (full_name, email, password_hash, verify_token, is_verified)
         VALUES (?, ?, ?, ?, 1)'   // is_verified=1 for demo; set 0 + send email in production
    );
    $stmt->execute([$fullName, $email, $hash, $token]);
    $userId = (int) $db->lastInsertId();

    $sessionToken = createSession($userId,
        $_SERVER['REMOTE_ADDR'] ?? '',
        $_SERVER['HTTP_USER_AGENT'] ?? ''
    );

    jsonOk([
        'token' => $sessionToken,
        'user'  => [
            'id'        => $userId,
            'full_name' => $fullName,
            'email'     => $email,
            'role'      => 'user',
        ],
    ], 'Account created successfully.', 201);
}

// ── LOGIN ────────────────────────────────────────────────────
if ($action === 'login' && $method === 'POST') {
    $body = getBody();
    required($body, ['email', 'password']);

    $email    = strtolower(trim($body['email']));
    $password = $body['password'];

    $db   = getDB();
    $stmt = $db->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !verifyPassword($password, $user['password_hash']))
        jsonErr('Invalid email or password.', 401);

    $sessionToken = createSession(
        $user['id'],
        $_SERVER['REMOTE_ADDR'] ?? '',
        $_SERVER['HTTP_USER_AGENT'] ?? ''
    );

    jsonOk([
        'token' => $sessionToken,
        'user'  => [
            'id'         => $user['id'],
            'full_name'  => $user['full_name'],
            'email'      => $user['email'],
            'role'       => $user['role'],
            'avatar_url' => $user['avatar_url'],
        ],
    ], 'Login successful.');
}

// ── LOGOUT ───────────────────────────────────────────────────
if ($action === 'logout' && $method === 'POST') {
    $token = $_SERVER['HTTP_X_SESSION_TOKEN']
          ?? str_replace('Bearer ', '', $_SERVER['HTTP_AUTHORIZATION'] ?? '')
          ?: null;

    if ($token) {
        $db = getDB();
        $db->prepare('DELETE FROM sessions WHERE id = ?')->execute([$token]);
    }

    jsonOk([], 'Logged out successfully.');
}

// ── ME (get current user) ─────────────────────────────────────
if ($action === 'me' && $method === 'GET') {
    $user = requireAuth();
    jsonOk(['user' => $user]);
}

// ── FORGOT PASSWORD ───────────────────────────────────────────
if ($action === 'forgot' && $method === 'POST') {
    $body  = getBody();
    required($body, ['email']);
    $email = strtolower(trim($body['email']));

    $db   = getDB();
    $stmt = $db->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user) {
        $token   = generateToken(32);
        $expires = date('Y-m-d H:i:s', time() + 3600); // 1 hour
        $db->prepare('UPDATE users SET reset_token=?, reset_expires=? WHERE id=?')
           ->execute([$token, $expires, $user['id']]);
        // In production: send email with reset link
    }

    // Always return success to avoid email enumeration
    jsonOk([], 'If that email exists, a reset link has been sent.');
}

// ── RESET PASSWORD ────────────────────────────────────────────
if ($action === 'reset' && $method === 'POST') {
    $body = getBody();
    required($body, ['token', 'password']);

    $token    = $body['token'];
    $password = $body['password'];

    if (strlen($password) < 8)
        jsonErr('Password must be at least 8 characters.', 422);

    $db   = getDB();
    $stmt = $db->prepare(
        'SELECT id FROM users WHERE reset_token=? AND reset_expires > NOW()'
    );
    $stmt->execute([$token]);
    $user = $stmt->fetch();

    if (!$user) jsonErr('Invalid or expired reset token.', 400);

    $hash = hashPassword($password);
    $db->prepare(
        'UPDATE users SET password_hash=?, reset_token=NULL, reset_expires=NULL WHERE id=?'
    )->execute([$hash, $user['id']]);

    jsonOk([], 'Password reset successfully.');
}

jsonErr('Unknown action.', 404);
