<?php
/**
 * API: Patterns
 * GET    /api/patterns.php              → list patterns
 * GET    /api/patterns.php?id=X         → single pattern
 * POST   /api/patterns.php              → create (auth required)
 * PUT    /api/patterns.php?id=X         → update (auth required, owner/admin)
 * DELETE /api/patterns.php?id=X         → delete (auth required, owner/admin)
 * POST   /api/patterns.php?action=like&id=X  → toggle like
 * POST   /api/patterns.php?action=upload     → upload image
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

    $category = getParam('category');
    $search   = getParam('q');
    $featured = getParam('featured');
    $sort     = getParam('sort', 'created_at');
    $order    = strtoupper(getParam('order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

    $where  = ['p.is_active = 1'];
    $params = [];

    if ($category) {
        $where[]  = 'c.slug = ?';
        $params[] = $category;
    }

    if ($search) {
        $where[]  = '(p.title LIKE ? OR p.description LIKE ?)';
        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    if ($featured === '1') {
        $where[] = 'p.is_featured = 1';
    }

    $allowedSort = ['created_at', 'price', 'downloads', 'likes', 'views', 'title'];
    if (!in_array($sort, $allowedSort)) $sort = 'created_at';

    $whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $db->prepare(
        "SELECT COUNT(*) FROM patterns p
         LEFT JOIN categories c ON c.id = p.category_id
         $whereSQL"
    );
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $stmt = $db->prepare(
        "SELECT p.id, p.title, p.description, p.image_url, p.thumbnail_url,
                p.price, p.currency, p.tags, p.colors, p.fabric_type,
                p.downloads, p.likes, p.views, p.is_featured, p.created_at,
                c.name AS category_name, c.slug AS category_slug, c.icon AS category_icon,
                u.full_name AS designer_name, u.id AS designer_id
         FROM patterns p
         LEFT JOIN categories c ON c.id = p.category_id
         LEFT JOIN users u ON u.id = p.designer_id
         $whereSQL
         ORDER BY p.$sort $order
         LIMIT ? OFFSET ?"
    );
    $stmt->execute(array_merge($params, [$limit, $offset]));
    $patterns = $stmt->fetchAll();

    // Parse JSON fields
    foreach ($patterns as &$p) {
        $p['tags']   = $p['tags']   ? json_decode($p['tags'],   true) : [];
        $p['colors'] = $p['colors'] ? json_decode($p['colors'], true) : [];
    }

    jsonOk([
        'patterns'   => $patterns,
        'pagination' => compact('page', 'limit', 'total',
            ...['total_pages' => (int)ceil($total / $limit)])
    ]);
}

// ── SINGLE ────────────────────────────────────────────────────
if ($method === 'GET' && $id) {
    $stmt = $db->prepare(
        "SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                u.full_name AS designer_name, u.id AS designer_id, u.avatar_url AS designer_avatar
         FROM patterns p
         LEFT JOIN categories c ON c.id = p.category_id
         LEFT JOIN users u ON u.id = p.designer_id
         WHERE p.id = ? AND p.is_active = 1"
    );
    $stmt->execute([$id]);
    $pattern = $stmt->fetch();

    if (!$pattern) jsonErr('Pattern not found.', 404);

    // Increment view count
    $db->prepare('UPDATE patterns SET views = views + 1 WHERE id = ?')->execute([$id]);

    $pattern['tags']   = $pattern['tags']   ? json_decode($pattern['tags'],   true) : [];
    $pattern['colors'] = $pattern['colors'] ? json_decode($pattern['colors'], true) : [];

    jsonOk(['pattern' => $pattern]);
}

// ── LIKE TOGGLE ───────────────────────────────────────────────
if ($action === 'like' && $method === 'POST' && $id) {
    $user = requireAuth();

    // Check if already liked
    $stmt = $db->prepare('SELECT 1 FROM pattern_likes WHERE pattern_id=? AND user_id=?');
    $stmt->execute([$id, $user['id']]);
    $liked = $stmt->fetch();

    if ($liked) {
        $db->prepare('DELETE FROM pattern_likes WHERE pattern_id=? AND user_id=?')
           ->execute([$id, $user['id']]);
        $db->prepare('UPDATE patterns SET likes = GREATEST(0, likes-1) WHERE id=?')
           ->execute([$id]);
        jsonOk(['liked' => false], 'Unliked.');
    } else {
        $db->prepare('INSERT IGNORE INTO pattern_likes (pattern_id, user_id) VALUES (?,?)')
           ->execute([$id, $user['id']]);
        $db->prepare('UPDATE patterns SET likes = likes+1 WHERE id=?')
           ->execute([$id]);
        jsonOk(['liked' => true], 'Liked!');
    }
}

// ── CREATE ────────────────────────────────────────────────────
if ($method === 'POST' && !$action) {
    $user = requireAuth();
    $body = getBody();
    required($body, ['title', 'image_url', 'price']);

    $title       = clean($body['title']);
    $description = clean($body['description'] ?? '');
    $imageUrl    = clean($body['image_url']);
    $price       = max(0, (float)($body['price'] ?? 0));
    $categoryId  = isset($body['category_id']) ? (int)$body['category_id'] : null;
    $tags        = isset($body['tags'])   ? json_encode($body['tags'])   : null;
    $colors      = isset($body['colors']) ? json_encode($body['colors']) : null;
    $fabricType  = clean($body['fabric_type'] ?? '');

    $stmt = $db->prepare(
        "INSERT INTO patterns (title, description, image_url, price, category_id,
          designer_id, tags, colors, fabric_type)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->execute([$title, $description, $imageUrl, $price, $categoryId,
                    $user['id'], $tags, $colors, $fabricType]);

    $newId = $db->lastInsertId();
    jsonOk(['id' => $newId], 'Pattern created.', 201);
}

// ── UPDATE ────────────────────────────────────────────────────
if ($method === 'PUT' && $id) {
    $user = requireAuth();
    $body = getBody();

    $stmt = $db->prepare('SELECT designer_id FROM patterns WHERE id=?');
    $stmt->execute([$id]);
    $pattern = $stmt->fetch();

    if (!$pattern) jsonErr('Pattern not found.', 404);
    if ($pattern['designer_id'] != $user['id'] && $user['role'] !== 'admin')
        jsonErr('Forbidden.', 403);

    $fields = [];
    $vals   = [];

    $allowed = ['title','description','price','fabric_type','tags','colors','is_featured','is_active'];
    foreach ($allowed as $f) {
        if (isset($body[$f])) {
            if (in_array($f, ['tags','colors'])) {
                $fields[] = "$f = ?";
                $vals[]   = json_encode($body[$f]);
            } else {
                $fields[] = "$f = ?";
                $vals[]   = in_array($f, ['is_featured','is_active']) ? (int)$body[$f] : $body[$f];
            }
        }
    }

    if (!$fields) jsonErr('Nothing to update.', 422);

    $vals[] = $id;
    $db->prepare('UPDATE patterns SET ' . implode(', ', $fields) . ' WHERE id=?')
       ->execute($vals);

    jsonOk([], 'Pattern updated.');
}

// ── DELETE ────────────────────────────────────────────────────
if ($method === 'DELETE' && $id) {
    $user = requireAuth();

    $stmt = $db->prepare('SELECT designer_id FROM patterns WHERE id=?');
    $stmt->execute([$id]);
    $pattern = $stmt->fetch();

    if (!$pattern) jsonErr('Pattern not found.', 404);
    if ($pattern['designer_id'] != $user['id'] && $user['role'] !== 'admin')
        jsonErr('Forbidden.', 403);

    $db->prepare('UPDATE patterns SET is_active=0 WHERE id=?')->execute([$id]);
    jsonOk([], 'Pattern deleted.');
}

// ── UPLOAD IMAGE ──────────────────────────────────────────────
if ($action === 'upload' && $method === 'POST') {
    $user = requireAuth();

    if (!isset($_FILES['image'])) jsonErr('No file uploaded.', 422);
    $file = $_FILES['image'];

    if ($file['error'] !== UPLOAD_ERR_OK) jsonErr('Upload failed.', 500);
    if ($file['size'] > MAX_FILE_SIZE)    jsonErr('File too large. Max 10MB.', 422);

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, ALLOWED_IMAGE_TYPES))
        jsonErr('Invalid file type. Only JPG, PNG, WebP, GIF allowed.', 422);

    $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = uniqid('pattern_', true) . '.' . strtolower($ext);
    $dest     = UPLOAD_DIR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest))
        jsonErr('Could not save file.', 500);

    $url = '/uploads/patterns/' . $filename;
    jsonOk(['url' => $url], 'Image uploaded.');
}

jsonErr('Method not allowed.', 405);
