<?php
/**
 * API: Karkhanas (Textile Factories)
 * GET  /api/karkhanas.php           → List karkhanas
 * GET  /api/karkhanas.php?id=X      → Single kharkhana
 * POST /api/karkhanas.php           → Create (admin only)
 * POST /api/karkhanas.php?action=inquire&id=X → Send inquiry
 */

require_once __DIR__ . '/../includes/helpers.php';

$method = $_SERVER['REQUEST_METHOD'];
$id     = isset($_GET['id']) ? (int)$_GET['id'] : null;
$action = getParam('action', '');
$db     = getDB();

// ── LIST ──────────────────────────────────────────────────────
if ($method === 'GET' && !$id) {
    ['page' => $page, 'limit' => $limit, 'offset' => $offset] = paginate(
        (int)getParam('page', 1),
        (int)getParam('limit', 20)
    );

    $state    = getParam('state');
    $category = getParam('category');
    $search   = getParam('q');

    $where  = ['is_active = 1'];
    $params = [];

    if ($state) {
        $where[]  = 'state = ?';
        $params[] = $state;
    }
    if ($category) {
        $where[]  = 'category = ?';
        $params[] = $category;
    }
    if ($search) {
        $where[]  = '(name LIKE ? OR city LIKE ? OR description LIKE ?)';
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    $whereSQL = 'WHERE ' . implode(' AND ', $where);

    $countStmt = $db->prepare("SELECT COUNT(*) FROM karkhanas $whereSQL");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $stmt = $db->prepare(
        "SELECT * FROM karkhanas $whereSQL
         ORDER BY is_verified DESC, rating DESC
         LIMIT ? OFFSET ?"
    );
    $stmt->execute(array_merge($params, [$limit, $offset]));
    $rows = $stmt->fetchAll();

    foreach ($rows as &$r) {
        $r['products'] = $r['products'] ? json_decode($r['products'], true) : [];
    }

    jsonOk([
        'karkhanas'  => $rows,
        'pagination' => [
            'page'        => $page,
            'limit'       => $limit,
            'total'       => $total,
            'total_pages' => (int)ceil($total / $limit),
        ],
    ]);
}

// ── SINGLE ────────────────────────────────────────────────────
if ($method === 'GET' && $id) {
    $stmt = $db->prepare('SELECT * FROM karkhanas WHERE id = ? AND is_active = 1');
    $stmt->execute([$id]);
    $k = $stmt->fetch();

    if (!$k) jsonErr('Kharkhana not found.', 404);
    $k['products'] = $k['products'] ? json_decode($k['products'], true) : [];

    jsonOk(['kharkhana' => $k]);
}

// ── CREATE (admin) ────────────────────────────────────────────
if ($method === 'POST' && !$action) {
    requireAdmin();
    $body = getBody();
    required($body, ['name', 'city', 'state']);

    $stmt = $db->prepare(
        'INSERT INTO karkhanas (name, description, city, state, contact, email,
          website, category, products, moq, established, rating, is_verified)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    $stmt->execute([
        clean($body['name']),
        clean($body['description'] ?? ''),
        clean($body['city']),
        clean($body['state']),
        clean($body['contact'] ?? ''),
        clean($body['email'] ?? ''),
        clean($body['website'] ?? ''),
        clean($body['category'] ?? ''),
        isset($body['products']) ? json_encode($body['products']) : null,
        clean($body['moq'] ?? ''),
        $body['established'] ?? null,
        (float)($body['rating'] ?? 4.0),
        (int)($body['is_verified'] ?? 0),
    ]);

    jsonOk(['id' => (int)$db->lastInsertId()], 'Kharkhana added.', 201);
}

// ── INQUIRY ───────────────────────────────────────────────────
if ($action === 'inquire' && $method === 'POST' && $id) {
    $body = getBody();
    required($body, ['sender_name', 'sender_email', 'message']);

    $user = getSessionUser();

    $stmt = $db->prepare(
        'INSERT INTO inquiries (kharkhana_id, user_id, sender_name, sender_email, message)
         VALUES (?,?,?,?,?)'
    );
    $stmt->execute([
        $id,
        $user['id'] ?? null,
        clean($body['sender_name']),
        clean($body['sender_email']),
        clean($body['message']),
    ]);

    jsonOk([], 'Inquiry sent successfully.', 201);
}

jsonErr('Method or action not allowed.', 405);
