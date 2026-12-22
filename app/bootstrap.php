<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

$configFile = APP_ROOT . '/config/config.php';
$CONFIG = file_exists($configFile) ? require $configFile : require APP_ROOT . '/config/config.example.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}

function cfg(string $key, $default = null) {
    global $CONFIG;
    return $CONFIG[$key] ?? $default;
}
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function now(): string { return gmdate('Y-m-d H:i:s'); }
function redirect(string $path): void { header('Location: ' . $path); exit; }
function flash(string $msg, string $type = 'ok'): void { $_SESSION['flash'] = ['msg' => $msg, 'type' => $type]; }
function take_flash(): ?array { $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['_csrf'] ?? '')) {
        http_response_code(419); exit('Invalid CSRF token. Go back and retry.');
    }
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $driver = cfg('db_driver', 'sqlite');
    if ($driver === 'mysql') {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            cfg('db_host', '127.0.0.1'), (int)cfg('db_port', 3306), cfg('db_name', 'supportbot'));
        $pdo = new PDO($dsn, cfg('db_user', 'root'), cfg('db_pass', ''));
    } else {
        // SQLite is a local demo/dev fallback only. Production target is MySQL 8 (database/schema.sql).
        $path = cfg('sqlite_path', APP_ROOT . '/storage/private/app.sqlite');
        if (!is_dir(dirname($path))) mkdir(dirname($path), 0775, true);
        $pdo = new PDO('sqlite:' . $path);
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement {
    $st = db()->prepare($sql); $st->execute($params); return $st;
}
function one(string $sql, array $params = []): ?array { $r = q($sql, $params)->fetch(); return $r ?: null; }
function all(string $sql, array $params = []): array { return q($sql, $params)->fetchAll(); }
function insert_id(): int { return (int)db()->lastInsertId(); }

function init_db(): void {
    $mysql = cfg('db_driver', 'sqlite') === 'mysql';
    $id = $mysql ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $engine = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $stmts = [
        "CREATE TABLE IF NOT EXISTS plans (id $id, code VARCHAR(40) UNIQUE NOT NULL, name VARCHAR(80) NOT NULL,
            price_monthly DECIMAL(10,2) NOT NULL DEFAULT 0, currency VARCHAR(3) NOT NULL DEFAULT 'INR',
            message_quota INT NOT NULL DEFAULT 500, seat_quota INT NOT NULL DEFAULT 2, created_at DATETIME NOT NULL)$engine",
        "CREATE TABLE IF NOT EXISTS users (id $id, name VARCHAR(120) NOT NULL, email VARCHAR(190) UNIQUE NOT NULL,
            password_hash VARCHAR(255) NOT NULL, is_admin INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL)$engine",
        "CREATE TABLE IF NOT EXISTS workspaces (id $id, name VARCHAR(160) NOT NULL, owner_id BIGINT NOT NULL,
            plan_id BIGINT NULL, created_at DATETIME NOT NULL)$engine",
        "CREATE TABLE IF NOT EXISTS workspace_members (id $id, workspace_id BIGINT NOT NULL, user_id BIGINT NOT NULL,
            role VARCHAR(20) NOT NULL DEFAULT 'agent', created_at DATETIME NOT NULL, UNIQUE(workspace_id, user_id))$engine",
        "CREATE TABLE IF NOT EXISTS bot_configs (id $id, workspace_id BIGINT UNIQUE NOT NULL, bot_name VARCHAR(80) NOT NULL DEFAULT 'Support Assistant',
            welcome_message TEXT NOT NULL, fallback_message TEXT NOT NULL, brand_color VARCHAR(9) NOT NULL DEFAULT '#2563eb',
            confidence_threshold DECIMAL(4,3) NOT NULL DEFAULT 0.250, allowed_domains TEXT NULL,
            widget_token VARCHAR(64) UNIQUE NOT NULL, llm_enabled INT NOT NULL DEFAULT 0,
            llm_endpoint VARCHAR(255) NULL, llm_model VARCHAR(120) NULL, llm_api_key_enc TEXT NULL,
            updated_at DATETIME NOT NULL)$engine",
        "CREATE TABLE IF NOT EXISTS knowledge_sources (id $id, workspace_id BIGINT NOT NULL, title VARCHAR(200) NOT NULL,
            source_type VARCHAR(20) NOT NULL DEFAULT 'faq', status VARCHAR(20) NOT NULL DEFAULT 'draft',
            created_by BIGINT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)$engine",
        "CREATE TABLE IF NOT EXISTS knowledge_chunks (id $id, source_id BIGINT NOT NULL, workspace_id BIGINT NOT NULL,
            question TEXT NULL, content TEXT NOT NULL, created_at DATETIME NOT NULL)$engine",
        "CREATE TABLE IF NOT EXISTS conversations (id $id, workspace_id BIGINT NOT NULL, visitor_id VARCHAR(64) NOT NULL,
            visitor_name VARCHAR(120) NULL, visitor_email VARCHAR(190) NULL, status VARCHAR(20) NOT NULL DEFAULT 'open',
            channel VARCHAR(20) NOT NULL DEFAULT 'widget', created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)$engine",
        "CREATE TABLE IF NOT EXISTS messages (id $id, conversation_id BIGINT NOT NULL, workspace_id BIGINT NOT NULL,
            sender VARCHAR(20) NOT NULL, body TEXT NOT NULL, confidence DECIMAL(4,3) NULL, citations TEXT NULL,
            created_at DATETIME NOT NULL)$engine",
        "CREATE TABLE IF NOT EXISTS escalations (id $id, conversation_id BIGINT NOT NULL, workspace_id BIGINT NOT NULL,
            reason VARCHAR(200) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'pending',
            assigned_to BIGINT NULL, created_at DATETIME NOT NULL, resolved_at DATETIME NULL)$engine",
        "CREATE TABLE IF NOT EXISTS feedback (id $id, message_id BIGINT NOT NULL, workspace_id BIGINT NOT NULL,
            rating INT NOT NULL, comment TEXT NULL, created_at DATETIME NOT NULL)$engine",
        "CREATE TABLE IF NOT EXISTS usage_events (id $id, workspace_id BIGINT NOT NULL, event_type VARCHAR(40) NOT NULL,
            created_at DATETIME NOT NULL)$engine",
        "CREATE TABLE IF NOT EXISTS audit_logs (id $id, workspace_id BIGINT NULL, user_id BIGINT NULL,
            action VARCHAR(80) NOT NULL, detail TEXT NULL, created_at DATETIME NOT NULL)$engine",
        "CREATE TABLE IF NOT EXISTS password_reset_tokens (id $id, user_id BIGINT NOT NULL, token_hash VARCHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL, used_at DATETIME NULL)$engine",
    ];
    foreach ($stmts as $s) db()->exec($s);
    if (!one("SELECT id FROM plans WHERE code='free'")) {
        // Sample/configurable pricing — edit in DB or admin; not real business pricing.
        $plans = [
            ['free', 'Free', 0, 200, 1], ['starter', 'Starter', 999, 2000, 3], ['growth', 'Growth', 2499, 10000, 10],
        ];
        foreach ($plans as $p) q("INSERT INTO plans (code,name,price_monthly,message_quota,seat_quota,created_at) VALUES (?,?,?,?,?,?)",
            [$p[0], $p[1], $p[2], $p[3], $p[4], now()]);
    }
}

function current_user(): ?array {
    if (empty($_SESSION['user_id'])) return null;
    return one("SELECT * FROM users WHERE id=?", [$_SESSION['user_id']]);
}
function require_login(): array {
    $u = current_user();
    if (!$u) redirect('/login');
    return $u;
}
function current_workspace(array $user): ?array {
    $wid = $_SESSION['workspace_id'] ?? null;
    if ($wid) {
        $w = one("SELECT w.*, m.role FROM workspaces w JOIN workspace_members m ON m.workspace_id=w.id
                  WHERE w.id=? AND m.user_id=?", [$wid, $user['id']]);
        if ($w) return $w;
    }
    $w = one("SELECT w.*, m.role FROM workspaces w JOIN workspace_members m ON m.workspace_id=w.id
              WHERE m.user_id=? ORDER BY w.id LIMIT 1", [$user['id']]);
    if ($w) $_SESSION['workspace_id'] = (int)$w['id'];
    return $w;
}
function require_workspace(array $user): array {
    $w = current_workspace($user);
    if (!$w) { flash('Create a workspace first.', 'err'); redirect('/workspaces/new'); }
    return $w;
}
function can_manage(array $ws): bool { return in_array($ws['role'], ['owner', 'admin'], true); }
function audit(?int $wid, ?int $uid, string $action, string $detail = ''): void {
    q("INSERT INTO audit_logs (workspace_id,user_id,action,detail,created_at) VALUES (?,?,?,?,?)",
        [$wid, $uid, $action, $detail, now()]);
}
function bot_config(int $wid): array {
    $c = one("SELECT * FROM bot_configs WHERE workspace_id=?", [$wid]);
    if (!$c) {
        q("INSERT INTO bot_configs (workspace_id,welcome_message,fallback_message,widget_token,updated_at) VALUES (?,?,?,?,?)",
            [$wid, 'Hi! How can I help you today?',
             "I don't have an approved answer for that yet. I've passed this to our team — please leave your email and we'll get back to you.",
             bin2hex(random_bytes(24)), now()]);
        $c = one("SELECT * FROM bot_configs WHERE workspace_id=?", [$wid]);
    }
    return $c;
}

/* ---------- Retrieval (MVP: term scoring over approved chunks; MySQL FULLTEXT index in schema) ---------- */
function tokenize(string $text): array {
    $stop = ['the','a','an','is','are','do','does','how','what','when','where','why','can','i','you','my','me','to','of','for','in','on','and','or','please','hai','kya','kaise','mujhe'];
    $words = preg_split('/[^a-z0-9]+/', mb_strtolower($text)) ?: [];
    return array_values(array_unique(array_filter($words, fn($w) => strlen($w) > 2 && !in_array($w, $stop, true))));
}
function score_chunk(array $queryTokens, array $chunk): float {
    if (!$queryTokens) return 0.0;
    $qText = mb_strtolower((string)($chunk['question'] ?? ''));
    $cText = mb_strtolower((string)$chunk['content']);
    $tText = mb_strtolower((string)($chunk['title'] ?? ''));
    $score = 0.0;
    foreach ($queryTokens as $t) {
        if (str_contains($qText, $t)) $score += 3.0;
        if (str_contains($tText, $t)) $score += 1.5;
        if (str_contains($cText, $t)) $score += 1.0;
    }
    return $score / (3.0 * count($queryTokens)); // 0..~1.8, question match dominates
}
function retrieve(int $workspaceId, string $question, int $limit = 3): array {
    $tokens = tokenize($question);
    // Tenant isolation: workspace_id filter + only admin-approved sources.
    $chunks = all("SELECT c.*, s.title FROM knowledge_chunks c
                   JOIN knowledge_sources s ON s.id=c.source_id
                   WHERE c.workspace_id=? AND s.status='approved'", [$workspaceId]);
    $scored = [];
    foreach ($chunks as $c) {
        $s = score_chunk($tokens, $c);
        if ($s > 0) { $c['score'] = $s; $scored[] = $c; }
    }
    usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
    return array_slice($scored, 0, $limit);
}

/* ---------- Optional LLM (OpenAI-compatible), grounded on retrieved chunks only ---------- */
function encrypt_secret(string $plain): string {
    $key = hash('sha256', (string)cfg('app_key', 'change-me'), true);
    $iv = random_bytes(16);
    $enc = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    return base64_encode($iv . $enc);
}
function decrypt_secret(?string $stored): string {
    if (!$stored) return '';
    $raw = base64_decode($stored, true);
    if ($raw === false || strlen($raw) < 17) return '';
    $key = hash('sha256', (string)cfg('app_key', 'change-me'), true);
    $dec = openssl_decrypt(substr($raw, 16), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, substr($raw, 0, 16));
    return $dec === false ? '' : $dec;
}
function llm_answer(array $config, string $question, array $chunks): ?string {
    if (empty($config['llm_enabled']) || empty($config['llm_endpoint']) || !function_exists('curl_init')) return null;
    $context = implode("\n\n", array_map(fn($c) => '[' . $c['title'] . '] ' . $c['content'], $chunks));
    $payload = json_encode([
        'model' => $config['llm_model'] ?: 'gpt-4o-mini',
        'messages' => [
            ['role' => 'system', 'content' => "Answer ONLY from the approved knowledge below. If it does not contain the answer, reply exactly: UNKNOWN. Cite source titles in brackets.\n\n" . $context],
            ['role' => 'user', 'content' => $question],
        ],
        'temperature' => 0.1,
    ]);
    $ch = curl_init($config['llm_endpoint']);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json',
            'Authorization: Bearer ' . decrypt_secret($config['llm_api_key_enc'] ?? null)],
        CURLOPT_POSTFIELDS => $payload,
    ]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($code < 200 || $code >= 300 || !$res) return null;
    $data = json_decode($res, true);
    $text = trim((string)($data['choices'][0]['message']['content'] ?? ''));
    return ($text === '' || $text === 'UNKNOWN') ? null : $text;
}

/* ---------- Chat engine ---------- */
function monthly_usage(int $wid): int {
    $r = one("SELECT COUNT(*) c FROM usage_events WHERE workspace_id=? AND event_type='bot_message' AND created_at>=?",
        [$wid, gmdate('Y-m-01 00:00:00')]);
    return (int)$r['c'];
}
function answer_question(array $config, int $wid, string $question): array {
    $chunks = retrieve($wid, $question);
    $top = $chunks[0]['score'] ?? 0.0;
    $threshold = (float)$config['confidence_threshold'];
    if (!$chunks || $top < $threshold) {
        return ['answer' => $config['fallback_message'], 'confidence' => round(min($top, 1), 3),
                'citations' => [], 'escalate' => true, 'reason' => 'Low confidence / no approved knowledge match'];
    }
    $citations = array_values(array_unique(array_map(fn($c) => $c['title'], $chunks)));
    $llm = llm_answer($config, $question, $chunks);
    if ($llm !== null) {
        return ['answer' => $llm, 'confidence' => round(min($top, 1), 3), 'citations' => $citations, 'escalate' => false, 'reason' => ''];
    }
    // Extractive MVP answer: best approved chunk verbatim (no invented content).
    $best = $chunks[0];
    return ['answer' => $best['content'], 'confidence' => round(min($top, 1), 3),
            'citations' => [$best['title']], 'escalate' => false, 'reason' => ''];
}
function json_out(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data); exit;
}
function domain_allowed(array $config): bool {
    $list = trim((string)($config['allowed_domains'] ?? ''));
    if ($list === '') return true; // not configured yet — widget works anywhere (warned in admin)
    $origin = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';
    $host = parse_url($origin, PHP_URL_HOST) ?: '';
    if ($host === '') return false;
    foreach (preg_split('/[\s,]+/', $list) as $d) {
        $d = strtolower(trim($d));
        if ($d !== '' && (strtolower($host) === $d || str_ends_with(strtolower($host), '.' . $d))) return true;
    }
    return false;
}
