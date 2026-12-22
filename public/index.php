<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/views.php';
init_db();

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$site = cfg('site_name', 'SupportBot');

/* ================= Public pages ================= */
if ($path === '/' && $method === 'GET') {
    $body = '<section class="hero"><h1>Support answers from your approved knowledge. Humans for everything else.</h1>'
        . '<p>' . e($site) . ' answers routine customer questions using only knowledge your team approved, cites its source, '
        . 'says “I don’t know” instead of guessing, and hands uncertain cases to agents with full context.</p>'
        . '<p><a class="btn" href="/register">Create your bot</a> <a class="btn ghost" href="/pricing">See pricing</a></p></section>'
        . '<section class="grid3">'
        . '<div class="card"><h2>Approved knowledge only</h2><p>Upload FAQs/docs, approve entries, and the bot can only answer from those. Drafts never reach customers.</p></div>'
        . '<div class="card"><h2>Confidence + handoff</h2><p>Below your confidence threshold, the bot escalates to the agent inbox instead of inventing an answer.</p></div>'
        . '<div class="card"><h2>Embed anywhere</h2><p>One script tag adds the chat widget to your website, locked to your domains with a signed token.</p></div>'
        . '</section>';
    layout('AI Customer Support Chatbot', $body, current_user());
    exit;
}
if ($path === '/pricing') {
    $cards = '';
    foreach (all("SELECT * FROM plans ORDER BY price_monthly") as $p) {
        $cards .= '<div class="card"><h2>' . e($p['name']) . '</h2><p class="price">' . e($p['currency']) . ' '
            . number_format((float)$p['price_monthly']) . '<small>/month</small></p><ul><li>'
            . (int)$p['message_quota'] . ' bot messages/month</li><li>' . (int)$p['seat_quota'] . ' team seats</li></ul>'
            . '<a class="btn" href="/register">Start</a></div>';
    }
    layout('Pricing', h1('Pricing') . '<p class="muted">Sample configurable pricing — owner to confirm before launch.</p><section class="grid3">' . $cards . '</section>', current_user());
    exit;
}
if ($path === '/faq') {
    layout('FAQ', h1('Frequently asked questions')
        . '<h2>Does the bot make up answers?</h2><p>No. It answers only from admin-approved knowledge, cites the source, and escalates when unsure.</p>'
        . '<h2>Do I need an AI API key?</h2><p>No. The MVP retrieval works without one. An optional OpenAI-compatible LLM can rephrase grounded answers if you add a key.</p>'
        . '<h2>How do I add it to my site?</h2><p>Copy the embed snippet from Bot &amp; Widget settings and set your allowed domains.</p>', current_user());
    exit;
}
if (in_array($path, ['/privacy', '/terms', '/contact'], true)) {
    $t = ucfirst(trim($path, '/'));
    layout($t, h1($t) . '<p class="muted">Placeholder — owner/legal review required before launch. '
        . 'Support contact: ' . e(cfg('support_email', 'support@example.com')) . '</p>', current_user());
    exit;
}

/* ================= Auth ================= */
if ($path === '/register') {
    if ($method === 'POST') {
        csrf_check();
        $name = trim($_POST['name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? ''));
        $pass = $_POST['password'] ?? ''; $company = trim($_POST['company'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8 || $company === '') {
            flash('Fill all fields; password must be 8+ characters.', 'err'); redirect('/register');
        }
        if (one("SELECT id FROM users WHERE email=?", [$email])) { flash('Email already registered. Login instead.', 'err'); redirect('/register'); }
        db()->beginTransaction();
        q("INSERT INTO users (name,email,password_hash,created_at) VALUES (?,?,?,?)",
            [$name, $email, password_hash($pass, PASSWORD_DEFAULT), now()]);
        $uid = insert_id();
        $plan = one("SELECT id FROM plans WHERE code='free'");
        q("INSERT INTO workspaces (name,owner_id,plan_id,created_at) VALUES (?,?,?,?)", [$company, $uid, $plan['id'] ?? null, now()]);
        $wid = insert_id();
        q("INSERT INTO workspace_members (workspace_id,user_id,role,created_at) VALUES (?,?, 'owner', ?)", [$wid, $uid, now()]);
        db()->commit();
        session_regenerate_id(true);
        $_SESSION['user_id'] = $uid; $_SESSION['workspace_id'] = $wid;
        bot_config($wid);
        audit($wid, $uid, 'workspace.created', $company);
        flash('Workspace created. Add and approve knowledge, then embed the widget.');
        redirect('/knowledge');
    }
    layout('Register', h1('Create your workspace') . '<form method="post" class="form">' . csrf_field()
        . field('Your name', 'name', '', 'text', 'required') . field('Work email', 'email', '', 'email', 'required')
        . field('Password (8+ chars)', 'password', '', 'password', 'required minlength="8"')
        . field('Company / workspace name', 'company', '', 'text', 'required')
        . '<button class="btn">Create workspace</button></form>');
    exit;
}
if ($path === '/login') {
    if ($method === 'POST') {
        csrf_check();
        $u = one("SELECT * FROM users WHERE email=?", [strtolower(trim($_POST['email'] ?? ''))]);
        if ($u && password_verify($_POST['password'] ?? '', $u['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$u['id']; unset($_SESSION['workspace_id']);
            redirect('/dashboard');
        }
        flash('Invalid email or password.', 'err'); redirect('/login');
    }
    layout('Login', h1('Login') . '<form method="post" class="form">' . csrf_field()
        . field('Email', 'email', '', 'email', 'required') . field('Password', 'password', '', 'password', 'required')
        . '<button class="btn">Login</button></form><p><a href="/forgot">Forgot password?</a></p>');
    exit;
}
if ($path === '/logout' && $method === 'POST') { csrf_check(); session_destroy(); redirect('/'); }
if ($path === '/forgot') {
    if ($method === 'POST') {
        csrf_check();
        $u = one("SELECT * FROM users WHERE email=?", [strtolower(trim($_POST['email'] ?? ''))]);
        if ($u) {
            $token = bin2hex(random_bytes(32));
            q("INSERT INTO password_reset_tokens (user_id,token_hash,expires_at) VALUES (?,?,?)",
                [$u['id'], hash('sha256', $token), gmdate('Y-m-d H:i:s', time() + 3600)]);
            // No mailer configured in MVP: token is logged for owner setup; wire SMTP/provider before launch.
            error_log('Password reset link: /reset?token=' . $token);
        }
        flash('If that email exists, a reset link was generated (check server log until email is configured).');
        redirect('/login');
    }
    layout('Forgot password', h1('Forgot password') . '<form method="post" class="form">' . csrf_field()
        . field('Email', 'email', '', 'email', 'required') . '<button class="btn">Send reset link</button></form>');
    exit;
}
if ($path === '/reset') {
    if ($method === 'POST') {
        csrf_check();
        $row = one("SELECT * FROM password_reset_tokens WHERE token_hash=? AND used_at IS NULL AND expires_at>?",
            [hash('sha256', $_POST['token'] ?? ''), now()]);
        if (!$row || strlen($_POST['password'] ?? '') < 8) { flash('Invalid/expired token or short password.', 'err'); redirect('/forgot'); }
        q("UPDATE users SET password_hash=? WHERE id=?", [password_hash($_POST['password'], PASSWORD_DEFAULT), $row['user_id']]);
        q("UPDATE password_reset_tokens SET used_at=? WHERE id=?", [now(), $row['id']]);
        flash('Password updated. Login now.'); redirect('/login');
    }
    layout('Reset password', h1('Reset password') . '<form method="post" class="form">' . csrf_field()
        . '<input type="hidden" name="token" value="' . e($_GET['token'] ?? '') . '">'
        . field('New password (8+ chars)', 'password', '', 'password', 'required minlength="8"')
        . '<button class="btn">Set password</button></form>');
    exit;
}

/* ================= Widget + public chat API ================= */
if ($path === '/widget' && $method === 'GET') {
    $config = one("SELECT * FROM bot_configs WHERE widget_token=?", [$_GET['token'] ?? '']);
    if (!$config) { http_response_code(404); exit('Widget not found'); }
    $color = preg_match('/^#[0-9a-fA-F]{6}$/', $config['brand_color']) ? $config['brand_color'] : '#2563eb';
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . e($config['bot_name']) . '</title><link rel="stylesheet" href="/assets/css/app.css"></head>'
        . '<body class="widgetbody"><div class="widget" style="--brand:' . e($color) . '">'
        . '<div class="widgethead">' . e($config['bot_name']) . '</div><div id="msgs" class="msgs">'
        . '<div class="msg bot">' . e($config['welcome_message']) . '</div></div>'
        . '<form id="chatform"><input id="chatinput" placeholder="Type your question…" autocomplete="off" required>'
        . '<button class="btn">Send</button></form></div>'
        . '<script>window.WIDGET_TOKEN=' . json_encode($_GET['token']) . ';</script>'
        . '<script src="/assets/js/widget.js"></script></body></html>';
    exit;
}
if ($path === '/api/chat' && $method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $config = one("SELECT * FROM bot_configs WHERE widget_token=?", [$input['token'] ?? '']);
    if (!$config) json_out(['error' => 'invalid_token'], 404);
    if (!domain_allowed($config)) json_out(['error' => 'domain_not_allowed'], 403);
    $wid = (int)$config['workspace_id'];
    $question = trim((string)($input['message'] ?? ''));
    if ($question === '' || mb_strlen($question) > 2000) json_out(['error' => 'invalid_message'], 422);
    $ws = one("SELECT w.*, p.message_quota FROM workspaces w LEFT JOIN plans p ON p.id=w.plan_id WHERE w.id=?", [$wid]);
    if ($ws && monthly_usage($wid) >= (int)($ws['message_quota'] ?? 200)) {
        json_out(['answer' => 'Our chat limit for this month is reached. Please contact us directly.', 'escalated' => true], 200);
    }
    $visitor = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($input['visitor_id'] ?? '')) ?: bin2hex(random_bytes(8));
    $conv = one("SELECT * FROM conversations WHERE workspace_id=? AND visitor_id=? AND status='open' ORDER BY id DESC LIMIT 1", [$wid, $visitor]);
    if (!$conv) {
        q("INSERT INTO conversations (workspace_id,visitor_id,visitor_email,status,created_at,updated_at) VALUES (?,?,?,'open',?,?)",
            [$wid, $visitor, filter_var($input['email'] ?? '', FILTER_VALIDATE_EMAIL) ?: null, now(), now()]);
        $conv = one("SELECT * FROM conversations WHERE id=?", [insert_id()]);
    }
    q("INSERT INTO messages (conversation_id,workspace_id,sender,body,created_at) VALUES (?,?, 'visitor', ?, ?)",
        [$conv['id'], $wid, $question, now()]);
    $result = answer_question($config, $wid, $question);
    q("INSERT INTO messages (conversation_id,workspace_id,sender,body,confidence,citations,created_at) VALUES (?,?, 'bot', ?, ?, ?, ?)",
        [$conv['id'], $wid, $result['answer'], $result['confidence'], json_encode($result['citations']), now()]);
    $msgId = insert_id();
    q("INSERT INTO usage_events (workspace_id,event_type,created_at) VALUES (?, 'bot_message', ?)", [$wid, now()]);
    if ($result['escalate']) {
        q("INSERT INTO escalations (conversation_id,workspace_id,reason,status,created_at) VALUES (?,?,?,'pending',?)",
            [$conv['id'], $wid, $result['reason'], now()]);
        q("UPDATE conversations SET status='escalated', updated_at=? WHERE id=?", [now(), $conv['id']]);
    } else {
        q("UPDATE conversations SET updated_at=? WHERE id=?", [now(), $conv['id']]);
    }
    json_out(['answer' => $result['answer'], 'citations' => $result['citations'],
              'confidence' => $result['confidence'], 'escalated' => $result['escalate'],
              'message_id' => $msgId, 'visitor_id' => $visitor]);
}
if ($path === '/api/feedback' && $method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $config = one("SELECT * FROM bot_configs WHERE widget_token=?", [$input['token'] ?? '']);
    if (!$config) json_out(['error' => 'invalid_token'], 404);
    $msg = one("SELECT * FROM messages WHERE id=? AND workspace_id=?", [(int)($input['message_id'] ?? 0), $config['workspace_id']]);
    if (!$msg) json_out(['error' => 'not_found'], 404);
    q("INSERT INTO feedback (message_id,workspace_id,rating,comment,created_at) VALUES (?,?,?,?,?)",
        [$msg['id'], $config['workspace_id'], ((int)($input['rating'] ?? 0)) > 0 ? 1 : -1,
         mb_substr(trim((string)($input['comment'] ?? '')), 0, 500), now()]);
    json_out(['ok' => true]);
}

/* ================= Authenticated app ================= */
$user = require_login();
$ws = ($path === '/workspaces/new') ? current_workspace($user) : require_workspace($user);
$wid = $ws ? (int)$ws['id'] : 0;

if ($path === '/workspaces/new') {
    if ($method === 'POST') {
        csrf_check();
        $name = trim($_POST['name'] ?? '');
        if ($name === '') { flash('Workspace name required.', 'err'); redirect('/workspaces/new'); }
        $plan = one("SELECT id FROM plans WHERE code='free'");
        q("INSERT INTO workspaces (name,owner_id,plan_id,created_at) VALUES (?,?,?,?)", [$name, $user['id'], $plan['id'] ?? null, now()]);
        $nwid = insert_id();
        q("INSERT INTO workspace_members (workspace_id,user_id,role,created_at) VALUES (?,?, 'owner', ?)", [$nwid, $user['id'], now()]);
        $_SESSION['workspace_id'] = $nwid; bot_config($nwid);
        redirect('/dashboard');
    }
    layout('New workspace', h1('New workspace') . '<form method="post" class="form">' . csrf_field()
        . field('Workspace name', 'name', '', 'text', 'required') . '<button class="btn">Create</button></form>', $user, $ws);
    exit;
}
if ($path === '/dashboard') {
    $stats = [
        'Approved knowledge' => one("SELECT COUNT(*) c FROM knowledge_sources WHERE workspace_id=? AND status='approved'", [$wid])['c'],
        'Draft knowledge' => one("SELECT COUNT(*) c FROM knowledge_sources WHERE workspace_id=? AND status='draft'", [$wid])['c'],
        'Conversations' => one("SELECT COUNT(*) c FROM conversations WHERE workspace_id=?", [$wid])['c'],
        'Pending escalations' => one("SELECT COUNT(*) c FROM escalations WHERE workspace_id=? AND status='pending'", [$wid])['c'],
        'Bot messages this month' => monthly_usage($wid),
        'Positive feedback' => one("SELECT COUNT(*) c FROM feedback WHERE workspace_id=? AND rating=1", [$wid])['c'],
    ];
    $cards = '';
    foreach ($stats as $k => $v) $cards .= '<div class="card stat"><span>' . (int)$v . '</span>' . e($k) . '</div>';
    $recent = all("SELECT c.*, (SELECT body FROM messages m WHERE m.conversation_id=c.id ORDER BY m.id DESC LIMIT 1) last_msg
                   FROM conversations c WHERE c.workspace_id=? ORDER BY c.updated_at DESC LIMIT 5", [$wid]);
    $rows = '';
    foreach ($recent as $r) $rows .= '<tr><td><a href="/conversations/' . (int)$r['id'] . '">#' . (int)$r['id'] . '</a></td><td>'
        . badge($r['status']) . '</td><td>' . e(mb_substr((string)$r['last_msg'], 0, 90)) . '</td><td>' . e($r['updated_at']) . ' UTC</td></tr>';
    layout('Dashboard', h1('Dashboard') . '<section class="grid3">' . $cards . '</section><h2>Recent conversations</h2>'
        . ($rows ? '<table><tr><th>ID</th><th>Status</th><th>Last message</th><th>Updated</th></tr>' . $rows . '</table>'
                 : empty_state('No conversations yet. Approve knowledge, embed the widget, and chats will appear here.')), $user, $ws);
    exit;
}

/* ---------- Knowledge base ---------- */
if ($path === '/knowledge') {
    if ($method === 'POST') {
        csrf_check();
        if (!can_manage($ws)) { flash('Only owner/admin can edit knowledge.', 'err'); redirect('/knowledge'); }
        $action = $_POST['action'] ?? '';
        if ($action === 'create') {
            $title = trim($_POST['title'] ?? ''); $question = trim($_POST['question'] ?? ''); $content = trim($_POST['content'] ?? '');
            if ($title === '' || $content === '') { flash('Title and answer content are required.', 'err'); redirect('/knowledge'); }
            q("INSERT INTO knowledge_sources (workspace_id,title,source_type,status,created_by,created_at,updated_at) VALUES (?,?, 'faq', 'draft', ?, ?, ?)",
                [$wid, $title, $user['id'], now(), now()]);
            $sid = insert_id();
            q("INSERT INTO knowledge_chunks (source_id,workspace_id,question,content,created_at) VALUES (?,?,?,?,?)",
                [$sid, $wid, $question, $content, now()]);
            audit($wid, (int)$user['id'], 'knowledge.created', $title);
            flash('Draft saved. Approve it to let the bot use it.');
        } elseif ($action === 'upload' && !empty($_FILES['file']['tmp_name'])) {
            $f = $_FILES['file'];
            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['txt', 'md', 'csv'], true) || $f['size'] > 1024 * 1024) {
                flash('Only .txt/.md/.csv up to 1 MB allowed.', 'err'); redirect('/knowledge');
            }
            $text = file_get_contents($f['tmp_name']);
            if ($text === false || trim($text) === '') { flash('File is empty/unreadable.', 'err'); redirect('/knowledge'); }
            $title = trim($_POST['title'] ?? '') ?: pathinfo($f['name'], PATHINFO_FILENAME);
            q("INSERT INTO knowledge_sources (workspace_id,title,source_type,status,created_by,created_at,updated_at) VALUES (?,?, 'upload', 'draft', ?, ?, ?)",
                [$wid, $title, $user['id'], now(), now()]);
            $sid = insert_id(); $count = 0;
            if ($ext === 'csv') {
                foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
                    $cols = str_getcsv($line);
                    if (count($cols) >= 2 && trim($cols[1]) !== '') {
                        q("INSERT INTO knowledge_chunks (source_id,workspace_id,question,content,created_at) VALUES (?,?,?,?,?)",
                            [$sid, $wid, trim($cols[0]), trim($cols[1]), now()]); $count++;
                    }
                }
            } else {
                foreach (preg_split('/\n\s*\n/', $text) as $para) {
                    $para = trim($para);
                    if (mb_strlen($para) >= 20) {
                        q("INSERT INTO knowledge_chunks (source_id,workspace_id,question,content,created_at) VALUES (?,?, '', ?, ?)",
                            [$sid, $wid, mb_substr($para, 0, 4000), now()]); $count++;
                    }
                }
            }
            audit($wid, (int)$user['id'], 'knowledge.uploaded', "$title ($count chunks)");
            flash("Uploaded as draft with $count chunk(s). Review, then approve — uploaded text is never auto-trusted.");
        } elseif (in_array($action, ['approve', 'draft', 'delete'], true)) {
            $sid = (int)($_POST['id'] ?? 0);
            $src = one("SELECT * FROM knowledge_sources WHERE id=? AND workspace_id=?", [$sid, $wid]);
            if (!$src) { flash('Not found.', 'err'); redirect('/knowledge'); }
            if ($action === 'delete') {
                q("DELETE FROM knowledge_chunks WHERE source_id=? AND workspace_id=?", [$sid, $wid]);
                q("DELETE FROM knowledge_sources WHERE id=? AND workspace_id=?", [$sid, $wid]);
                flash('Knowledge entry deleted.');
            } else {
                q("UPDATE knowledge_sources SET status=?, updated_at=? WHERE id=? AND workspace_id=?",
                    [$action === 'approve' ? 'approved' : 'draft', now(), $sid, $wid]);
                flash($action === 'approve' ? 'Approved — bot can now cite this.' : 'Moved back to draft.');
            }
            audit($wid, (int)$user['id'], 'knowledge.' . $action, $src['title']);
        }
        redirect('/knowledge');
    }
    $q = trim($_GET['q'] ?? '');
    $rows = all("SELECT s.*, COUNT(c.id) chunks FROM knowledge_sources s LEFT JOIN knowledge_chunks c ON c.source_id=s.id
                 WHERE s.workspace_id=? AND s.title LIKE ? GROUP BY s.id ORDER BY s.updated_at DESC",
        [$wid, '%' . $q . '%']);
    $html = h1('Knowledge Base')
        . '<form method="get" class="inline"><input name="q" placeholder="Search title…" value="' . e($q) . '"><button class="btn small">Search</button></form>';
    if (!$rows) $html .= empty_state('No knowledge yet. Add your first FAQ below — the bot answers only from approved entries.');
    else {
        $html .= '<table><tr><th>Title</th><th>Type</th><th>Chunks</th><th>Status</th><th>Actions</th></tr>';
        foreach ($rows as $r) {
            $html .= '<tr><td>' . e($r['title']) . '</td><td>' . e($r['source_type']) . '</td><td>' . (int)$r['chunks'] . '</td><td>' . badge($r['status']) . '</td><td>'
                . '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$r['id'] . '">'
                . ($r['status'] === 'approved'
                    ? '<button name="action" value="draft" class="btn small ghost">Unapprove</button>'
                    : '<button name="action" value="approve" class="btn small">Approve</button>')
                . ' <button name="action" value="delete" class="btn small danger" onclick="return confirm(\'Delete this entry?\')">Delete</button></form></td></tr>';
        }
        $html .= '</table>';
    }
    if (can_manage($ws)) {
        $html .= '<h2>Add FAQ</h2><form method="post" class="form">' . csrf_field() . '<input type="hidden" name="action" value="create">'
            . field('Title (shown as citation)', 'title', '', 'text', 'required')
            . field('Customer question it answers', 'question')
            . textarea_field('Approved answer', 'content', '', 5)
            . '<button class="btn">Save as draft</button></form>'
            . '<h2>Upload knowledge (.txt/.md/.csv)</h2><p class="muted">CSV format: question,answer per row. Uploads start as drafts for your review.</p>'
            . '<form method="post" enctype="multipart/form-data" class="form">' . csrf_field() . '<input type="hidden" name="action" value="upload">'
            . field('Title (optional)', 'title') . '<label>File<input type="file" name="file" accept=".txt,.md,.csv" required></label>'
            . '<button class="btn">Upload as draft</button></form>';
    }
    layout('Knowledge Base', $html, $user, $ws);
    exit;
}

/* ---------- Bot config + widget ---------- */
if ($path === '/bot') {
    $config = bot_config($wid);
    if ($method === 'POST') {
        csrf_check();
        if (!can_manage($ws)) { flash('Only owner/admin can change bot settings.', 'err'); redirect('/bot'); }
        if (($_POST['action'] ?? '') === 'rotate_token') {
            q("UPDATE bot_configs SET widget_token=?, updated_at=? WHERE workspace_id=?", [bin2hex(random_bytes(24)), now(), $wid]);
            audit($wid, (int)$user['id'], 'bot.token_rotated');
            flash('Widget token rotated. Update your embed snippet.');
            redirect('/bot');
        }
        $threshold = max(0.05, min(0.95, (float)($_POST['confidence_threshold'] ?? 0.25)));
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', $_POST['brand_color'] ?? '') ? $_POST['brand_color'] : '#2563eb';
        $apiKeyEnc = $config['llm_api_key_enc'];
        if (trim($_POST['llm_api_key'] ?? '') !== '') $apiKeyEnc = encrypt_secret(trim($_POST['llm_api_key']));
        q("UPDATE bot_configs SET bot_name=?, welcome_message=?, fallback_message=?, brand_color=?, confidence_threshold=?,
           allowed_domains=?, llm_enabled=?, llm_endpoint=?, llm_model=?, llm_api_key_enc=?, updated_at=? WHERE workspace_id=?",
            [trim($_POST['bot_name'] ?? 'Support Assistant'), trim($_POST['welcome_message'] ?? ''),
             trim($_POST['fallback_message'] ?? ''), $color, $threshold, trim($_POST['allowed_domains'] ?? ''),
             !empty($_POST['llm_enabled']) ? 1 : 0, trim($_POST['llm_endpoint'] ?? ''),
             trim($_POST['llm_model'] ?? ''), $apiKeyEnc, now(), $wid]);
        audit($wid, (int)$user['id'], 'bot.config_updated');
        flash('Bot settings saved.');
        redirect('/bot');
    }
    $base = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'your-domain');
    $embed = '<script src="' . $base . '/assets/js/embed.js" data-token="' . $config['widget_token'] . '" data-base="' . $base . '" async></script>';
    $warn = trim((string)$config['allowed_domains']) === ''
        ? '<div class="flash err">Allowed domains not set — anyone with the token can embed your widget. Add your domains below before launch.</div>' : '';
    $html = h1('Bot & Widget') . $warn
        . '<h2>Embed snippet</h2><textarea readonly rows="3" onclick="this.select()">' . e($embed) . '</textarea>'
        . '<p><a class="btn ghost" target="_blank" href="/widget?token=' . e($config['widget_token']) . '">Preview widget</a></p>'
        . '<form method="post" class="inline">' . csrf_field() . '<button name="action" value="rotate_token" class="btn small danger" onclick="return confirm(\'Old snippet will stop working. Rotate?\')">Rotate token</button></form>'
        . '<h2>Configuration</h2><form method="post" class="form">' . csrf_field()
        . field('Bot name', 'bot_name', $config['bot_name'])
        . textarea_field('Welcome message', 'welcome_message', $config['welcome_message'], 2)
        . textarea_field('Fallback message (when unsure — also escalates)', 'fallback_message', $config['fallback_message'], 3)
        . field('Brand color', 'brand_color', $config['brand_color'], 'color')
        . field('Confidence threshold (0.05–0.95, higher = escalates more)', 'confidence_threshold', (string)$config['confidence_threshold'], 'number', 'step="0.01" min="0.05" max="0.95"')
        . field('Allowed domains (comma separated, e.g. example.com)', 'allowed_domains', (string)$config['allowed_domains'])
        . '<h3>Optional LLM (OpenAI-compatible)</h3><p class="muted">Off by default. When on, answers are rephrased only from retrieved approved chunks; UNKNOWN still escalates.</p>'
        . '<label class="check"><input type="checkbox" name="llm_enabled" value="1"' . ($config['llm_enabled'] ? ' checked' : '') . '> Enable LLM rephrasing</label>'
        . field('LLM endpoint (e.g. https://api.openai.com/v1/chat/completions)', 'llm_endpoint', (string)$config['llm_endpoint'])
        . field('Model', 'llm_model', (string)$config['llm_model'])
        . field('API key (leave blank to keep saved; stored encrypted)', 'llm_api_key', '', 'password', 'autocomplete="off"')
        . '<button class="btn">Save settings</button></form>';
    layout('Bot & Widget', $html, $user, $ws);
    exit;
}

/* ---------- Inbox / conversations ---------- */
if ($path === '/inbox') {
    $rows = all("SELECT e.*, c.visitor_email FROM escalations e JOIN conversations c ON c.id=e.conversation_id
                 WHERE e.workspace_id=? ORDER BY e.status='pending' DESC, e.created_at DESC LIMIT 50", [$wid]);
    $html = h1('Agent Inbox');
    if (!$rows) $html .= empty_state('No escalations. When the bot is unsure, cases land here with full context.');
    else {
        $html .= '<table><tr><th>Conversation</th><th>Reason</th><th>Visitor</th><th>Status</th><th>Created</th></tr>';
        foreach ($rows as $r) $html .= '<tr><td><a href="/conversations/' . (int)$r['conversation_id'] . '">#' . (int)$r['conversation_id']
            . '</a></td><td>' . e($r['reason']) . '</td><td>' . e($r['visitor_email'] ?: '—') . '</td><td>' . badge($r['status'])
            . '</td><td>' . e($r['created_at']) . ' UTC</td></tr>';
        $html .= '</table>';
    }
    layout('Agent Inbox', $html, $user, $ws);
    exit;
}
if ($path === '/conversations') {
    $status = $_GET['status'] ?? '';
    $rows = all("SELECT c.*, (SELECT body FROM messages m WHERE m.conversation_id=c.id ORDER BY m.id DESC LIMIT 1) last_msg
                 FROM conversations c WHERE c.workspace_id=? AND (?='' OR c.status=?) ORDER BY c.updated_at DESC LIMIT 100",
        [$wid, $status, $status]);
    $html = h1('Conversations') . '<p><a href="/conversations">All</a> · <a href="/conversations?status=open">Open</a> · '
        . '<a href="/conversations?status=escalated">Escalated</a> · <a href="/conversations?status=resolved">Resolved</a></p>';
    if (!$rows) $html .= empty_state('No conversations in this view yet.');
    else {
        $html .= '<table><tr><th>ID</th><th>Status</th><th>Visitor</th><th>Last message</th><th>Updated</th></tr>';
        foreach ($rows as $r) $html .= '<tr><td><a href="/conversations/' . (int)$r['id'] . '">#' . (int)$r['id'] . '</a></td><td>'
            . badge($r['status']) . '</td><td>' . e($r['visitor_email'] ?: $r['visitor_id']) . '</td><td>'
            . e(mb_substr((string)$r['last_msg'], 0, 90)) . '</td><td>' . e($r['updated_at']) . ' UTC</td></tr>';
        $html .= '</table>';
    }
    layout('Conversations', $html, $user, $ws);
    exit;
}
if (preg_match('#^/conversations/(\d+)$#', $path, $m)) {
    $cid = (int)$m[1];
    $conv = one("SELECT * FROM conversations WHERE id=? AND workspace_id=?", [$cid, $wid]);
    if (!$conv) { http_response_code(404); layout('Not found', h1('Conversation not found'), $user, $ws); exit; }
    if ($method === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        if ($action === 'reply' && trim($_POST['body'] ?? '') !== '') {
            q("INSERT INTO messages (conversation_id,workspace_id,sender,body,created_at) VALUES (?,?, 'agent', ?, ?)",
                [$cid, $wid, trim($_POST['body']), now()]);
            q("UPDATE conversations SET updated_at=? WHERE id=?", [now(), $cid]);
            flash('Agent reply saved to conversation (visitor sees it on next widget poll in full version; email them if urgent).');
        } elseif ($action === 'resolve') {
            q("UPDATE conversations SET status='resolved', updated_at=? WHERE id=? AND workspace_id=?", [now(), $cid, $wid]);
            q("UPDATE escalations SET status='resolved', resolved_at=? WHERE conversation_id=? AND workspace_id=? AND status='pending'", [now(), $cid, $wid]);
            flash('Conversation resolved.');
        } elseif ($action === 'delete') {
            // Honor deletion requests: remove messages, feedback, escalations, conversation.
            $msgIds = array_column(all("SELECT id FROM messages WHERE conversation_id=?", [$cid]), 'id');
            foreach ($msgIds as $mid) q("DELETE FROM feedback WHERE message_id=? AND workspace_id=?", [$mid, $wid]);
            q("DELETE FROM messages WHERE conversation_id=? AND workspace_id=?", [$cid, $wid]);
            q("DELETE FROM escalations WHERE conversation_id=? AND workspace_id=?", [$cid, $wid]);
            q("DELETE FROM conversations WHERE id=? AND workspace_id=?", [$cid, $wid]);
            audit($wid, (int)$user['id'], 'conversation.deleted', (string)$cid);
            flash('Conversation and its data deleted.');
            redirect('/conversations');
        }
        redirect('/conversations/' . $cid);
    }
    $msgs = all("SELECT * FROM messages WHERE conversation_id=? AND workspace_id=? ORDER BY id", [$cid, $wid]);
    $html = h1('Conversation #' . $cid) . '<p>Status ' . badge($conv['status']) . ' · Visitor ' . e($conv['visitor_email'] ?: $conv['visitor_id']) . '</p><div class="msgs big">';
    foreach ($msgs as $msg) {
        $cites = $msg['citations'] ? json_decode($msg['citations'], true) : [];
        $html .= '<div class="msg ' . e($msg['sender']) . '"><strong>' . e($msg['sender']) . '</strong> ' . nl2br(e($msg['body']))
            . ($cites ? '<div class="cite">Source: ' . e(implode(', ', $cites)) . ' · confidence ' . e($msg['confidence']) . '</div>' : '')
            . '<div class="cite">' . e($msg['created_at']) . ' UTC</div></div>';
    }
    $html .= '</div><form method="post" class="form">' . csrf_field() . '<input type="hidden" name="action" value="reply">'
        . textarea_field('Agent reply', 'body', '', 3) . '<button class="btn">Send reply</button></form>'
        . '<form method="post" class="inline">' . csrf_field()
        . '<button name="action" value="resolve" class="btn small ghost">Mark resolved</button> '
        . '<button name="action" value="delete" class="btn small danger" onclick="return confirm(\'Delete this conversation and all its data?\')">Delete (deletion request)</button></form>';
    layout('Conversation', $html, $user, $ws);
    exit;
}

/* ---------- Feedback / billing / team / settings ---------- */
if ($path === '/feedback') {
    $pos = (int)one("SELECT COUNT(*) c FROM feedback WHERE workspace_id=? AND rating=1", [$wid])['c'];
    $neg = (int)one("SELECT COUNT(*) c FROM feedback WHERE workspace_id=? AND rating=-1", [$wid])['c'];
    $total = $pos + $neg;
    $rate = $total ? round($pos / $total * 100) : 0;
    $rows = all("SELECT f.*, m.body FROM feedback f JOIN messages m ON m.id=f.message_id
                 WHERE f.workspace_id=? ORDER BY f.created_at DESC LIMIT 50", [$wid]);
    $html = h1('Feedback metrics') . '<section class="grid3">'
        . '<div class="card stat"><span>' . $pos . '</span>Helpful</div>'
        . '<div class="card stat"><span>' . $neg . '</span>Not helpful</div>'
        . '<div class="card stat"><span>' . $rate . '%</span>Helpful rate</div></section>';
    if (!$rows) $html .= empty_state('No feedback yet. Visitors can rate bot answers in the widget.');
    else {
        $html .= '<table><tr><th>Rating</th><th>Bot answer</th><th>Comment</th><th>When</th></tr>';
        foreach ($rows as $r) $html .= '<tr><td>' . ((int)$r['rating'] === 1 ? '👍' : '👎') . '</td><td>'
            . e(mb_substr($r['body'], 0, 120)) . '</td><td>' . e($r['comment']) . '</td><td>' . e($r['created_at']) . ' UTC</td></tr>';
        $html .= '</table>';
    }
    layout('Feedback', $html, $user, $ws);
    exit;
}
if ($path === '/billing') {
    if ($method === 'POST' && can_manage($ws)) {
        csrf_check();
        // No payment gateway configured: plan change is recorded as a request, never faked as paid.
        $plan = one("SELECT * FROM plans WHERE id=?", [(int)($_POST['plan_id'] ?? 0)]);
        if ($plan) {
            audit($wid, (int)$user['id'], 'plan.change_requested', $plan['code']);
            flash('Plan change to ' . $plan['name'] . ' recorded as a request. Payment gateway is not configured yet, so nothing was charged or activated.');
        }
        redirect('/billing');
    }
    $cur = one("SELECT p.* FROM workspaces w LEFT JOIN plans p ON p.id=w.plan_id WHERE w.id=?", [$wid]);
    $used = monthly_usage($wid);
    $html = h1('Plan & Usage') . '<p>Current plan: <strong>' . e($cur['name'] ?? 'Free') . '</strong> · '
        . $used . ' / ' . (int)($cur['message_quota'] ?? 200) . ' bot messages used this month.</p>'
        . '<div class="flash err">Payments not configured: connect an authorized gateway (e.g. Razorpay/Stripe hosted checkout + verified webhooks) before charging. Plan changes below only record a request.</div><section class="grid3">';
    foreach (all("SELECT * FROM plans ORDER BY price_monthly") as $p) {
        $html .= '<div class="card"><h2>' . e($p['name']) . '</h2><p class="price">' . e($p['currency']) . ' '
            . number_format((float)$p['price_monthly']) . '<small>/month</small></p><ul><li>' . (int)$p['message_quota']
            . ' messages</li><li>' . (int)$p['seat_quota'] . ' seats</li></ul>'
            . '<form method="post">' . csrf_field() . '<input type="hidden" name="plan_id" value="' . (int)$p['id']
            . '"><button class="btn small">Request this plan</button></form></div>';
    }
    layout('Plan & Usage', $html . '</section>', $user, $ws);
    exit;
}
if ($path === '/team') {
    if ($method === 'POST') {
        csrf_check();
        if (!can_manage($ws)) { flash('Only owner/admin can manage team.', 'err'); redirect('/team'); }
        $email = strtolower(trim($_POST['email'] ?? ''));
        $role = in_array($_POST['role'] ?? '', ['admin', 'agent', 'viewer'], true) ? $_POST['role'] : 'agent';
        $member = one("SELECT * FROM users WHERE email=?", [$email]);
        if (!$member) { flash('That person must register first with this email, then add them here.', 'err'); redirect('/team'); }
        $plan = one("SELECT p.seat_quota FROM workspaces w LEFT JOIN plans p ON p.id=w.plan_id WHERE w.id=?", [$wid]);
        $seats = (int)one("SELECT COUNT(*) c FROM workspace_members WHERE workspace_id=?", [$wid])['c'];
        if ($seats >= (int)($plan['seat_quota'] ?? 1)) { flash('Seat limit reached for your plan.', 'err'); redirect('/team'); }
        try {
            q("INSERT INTO workspace_members (workspace_id,user_id,role,created_at) VALUES (?,?,?,?)", [$wid, $member['id'], $role, now()]);
            audit($wid, (int)$user['id'], 'team.member_added', "$email as $role");
            flash('Member added.');
        } catch (PDOException $ex) { flash('Already a member.', 'err'); }
        redirect('/team');
    }
    $rows = all("SELECT u.name,u.email,m.role FROM workspace_members m JOIN users u ON u.id=m.user_id WHERE m.workspace_id=? ORDER BY m.id", [$wid]);
    $html = h1('Team') . '<table><tr><th>Name</th><th>Email</th><th>Role</th></tr>';
    foreach ($rows as $r) $html .= '<tr><td>' . e($r['name']) . '</td><td>' . e($r['email']) . '</td><td>' . badge($r['role']) . '</td></tr>';
    $html .= '</table>';
    if (can_manage($ws)) $html .= '<h2>Add member</h2><form method="post" class="form">' . csrf_field()
        . field('Registered email', 'email', '', 'email', 'required')
        . '<label>Role<select name="role"><option>agent</option><option>admin</option><option>viewer</option></select></label>'
        . '<button class="btn">Add member</button></form>';
    layout('Team', $html, $user, $ws);
    exit;
}
if ($path === '/settings') {
    if ($method === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        if ($action === 'profile') {
            q("UPDATE users SET name=? WHERE id=?", [trim($_POST['name'] ?? $user['name']), $user['id']]);
            flash('Profile updated.');
        } elseif ($action === 'export') {
            $data = [
                'workspace' => $ws,
                'knowledge' => all("SELECT * FROM knowledge_sources WHERE workspace_id=?", [$wid]),
                'conversations' => all("SELECT * FROM conversations WHERE workspace_id=?", [$wid]),
                'messages' => all("SELECT * FROM messages WHERE workspace_id=?", [$wid]),
                'feedback' => all("SELECT * FROM feedback WHERE workspace_id=?", [$wid]),
            ];
            header('Content-Type: application/json');
            header('Content-Disposition: attachment; filename="workspace-export.json"');
            echo json_encode($data, JSON_PRETTY_PRINT); exit;
        }
        redirect('/settings');
    }
    $logs = all("SELECT * FROM audit_logs WHERE workspace_id=? ORDER BY id DESC LIMIT 20", [$wid]);
    $html = h1('Settings') . '<form method="post" class="form">' . csrf_field() . '<input type="hidden" name="action" value="profile">'
        . field('Your name', 'name', $user['name']) . field('Email', 'email', $user['email'], 'email', 'disabled')
        . '<button class="btn">Save profile</button></form>'
        . '<h2>Your data</h2><form method="post">' . csrf_field()
        . '<button name="action" value="export" class="btn ghost">Export workspace data (JSON)</button></form>'
        . '<p class="muted">Delete individual conversations from their page to honor deletion requests.</p><h2>Audit log</h2>';
    if (!$logs) $html .= empty_state('No audit events yet.');
    else {
        $html .= '<table><tr><th>Action</th><th>Detail</th><th>When</th></tr>';
        foreach ($logs as $l) $html .= '<tr><td>' . e($l['action']) . '</td><td>' . e($l['detail']) . '</td><td>' . e($l['created_at']) . ' UTC</td></tr>';
        $html .= '</table>';
    }
    layout('Settings', $html, $user, $ws);
    exit;
}

http_response_code(404);
layout('Not found', h1('404 — Page not found') . '<p><a href="/">Go home</a></p>', $user, $ws);
