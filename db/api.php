<?php
// Agentforce results API

define('DB_HOST', 'localhost');
define('DB_NAME', 'u968795133_prompts');
define('DB_USER', 'u968795133_prompts');
define('DB_PASS', 'pe58b2WlZzt&BBMK');
define('API_KEY',  'some-secret-token');

header('Content-Type: application/json');

// ── Auth ──────────────────────────────────────────────────────────────────────
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (!API_KEY || $auth !== 'Bearer ' . API_KEY) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'DB connection failed']);
    exit;
}

// POST api.php — record a run
if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true);
    if (!$body || empty($body['prompt']) || empty($body['status'])) {
        http_response_code(400);
        echo json_encode(['error' => 'prompt and status are required']);
        exit;
    }

    $pdo->prepare('
        INSERT INTO runs (prompt_text, group_name, status, timestamp)
        VALUES (:prompt, :group, :status, :timestamp)
    ')->execute([
        ':prompt'    => trim($body['prompt']),
        ':group'     => $body['group']     ?? null,
        ':status'    => $body['status'],
        ':timestamp' => $body['timestamp'] ?? date('Y-m-d H:i:s'),
    ]);

    http_response_code(201);
    echo json_encode(['id' => $pdo->lastInsertId()]);
    exit;
}

// GET api.php?id=1 — single run
if ($method === 'GET' && !empty($_GET['id'])) {
    $stmt = $pdo->prepare('SELECT * FROM runs WHERE id = :id');
    $stmt->execute([':id' => (int)$_GET['id']]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) { http_response_code(404); echo json_encode(['error' => 'Not found']); exit; }
    echo json_encode($row);
    exit;
}

// GET api.php — list runs
if ($method === 'GET') {
    $where  = [];
    $params = [];
    if (!empty($_GET['group']))  { $where[] = 'group_name = :group';  $params[':group']  = $_GET['group']; }
    if (!empty($_GET['status'])) { $where[] = 'status = :status';     $params[':status'] = $_GET['status']; }
    $limit = min((int)($_GET['limit'] ?? 50), 200);

    $sql = 'SELECT id, group_name, status, timestamp, LEFT(prompt_text, 120) AS prompt_preview FROM runs';
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $sql .= ' ORDER BY timestamp DESC LIMIT ' . $limit;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
