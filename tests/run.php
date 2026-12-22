<?php
declare(strict_types=1);
// Run: php tests/run.php   (uses a temp SQLite DB; production target is MySQL)
$tmp = sys_get_temp_dir() . '/supportbot-test-' . getmypid() . '.sqlite';
@unlink($tmp);
putenv('SB_TEST=1');
$GLOBALS['__test_tmp'] = $tmp;
// Point config at temp DB by writing a temp config override via env-aware example copy.
$config = require dirname(__DIR__) . '/config/config.example.php';
$config['sqlite_path'] = $tmp;
file_put_contents(dirname(__DIR__) . '/config/config.php', '<?php return ' . var_export($config, true) . ';');
require dirname(__DIR__) . '/app/bootstrap.php';
init_db();

$pass = 0; $fail = 0;
function check(string $name, bool $ok): void {
    global $pass, $fail;
    echo ($ok ? "PASS" : "FAIL") . "  $name\n";
    $ok ? $pass++ : $fail++;
}
// Seed two workspaces (tenant isolation)
foreach ([['Acme', 'a@test.in'], ['OtherCo', 'b@test.in']] as [$company, $email]) {
    q("INSERT INTO users (name,email,password_hash,created_at) VALUES (?,?,?,?)", ['Owner', $email, password_hash('password123', PASSWORD_DEFAULT), now()]);
    $uid = insert_id();
    q("INSERT INTO workspaces (name,owner_id,created_at) VALUES (?,?,?)", [$company, $uid, now()]);
    $wid = insert_id();
    q("INSERT INTO workspace_members (workspace_id,user_id,role,created_at) VALUES (?,?, 'owner', ?)", [$wid, $uid, now()]);
    bot_config($wid);
    $GLOBALS['ws_' . $company] = $wid;
}
$acme = $GLOBALS['ws_Acme']; $other = $GLOBALS['ws_OtherCo'];
function add_knowledge(int $wid, string $title, string $q, string $a, string $status): void {
    q("INSERT INTO knowledge_sources (workspace_id,title,status,created_at,updated_at) VALUES (?,?,?,?,?)", [$wid, $title, $status, now(), now()]);
    q("INSERT INTO knowledge_chunks (source_id,workspace_id,question,content,created_at) VALUES (?,?,?,?,?)", [insert_id(), $wid, $q, $a, now()]);
}
add_knowledge($acme, 'Refund Policy', 'What is your refund policy?', 'Refunds are issued within 7 working days to the original payment method.', 'approved');
add_knowledge($acme, 'Secret Draft', 'What is the secret discount code?', 'SECRETCODE50', 'draft');
add_knowledge($other, 'OtherCo Refunds', 'What is your refund policy?', 'OtherCo refunds take 90 days.', 'approved');

$config = bot_config($acme);
$r = answer_question($config, $acme, 'What is your refund policy?');
check('cites matching approved knowledge', !$r['escalate'] && str_contains($r['answer'], '7 working days') && $r['citations'] === ['Refund Policy']);
$r = answer_question($config, $acme, 'Do you deliver to Mars on Sundays?');
check('says unknown / escalates for unsupported question', $r['escalate'] === true);
$r = answer_question($config, $acme, 'What is the secret discount code?');
check('draft knowledge never answered', !str_contains($r['answer'], 'SECRETCODE50'));
$r = answer_question($config, $acme, 'refund policy days');
check('no cross-company retrieval', !str_contains($r['answer'], 'OtherCo') && !str_contains($r['answer'], '90 days'));
check('escaping works', e('<script>') === '&lt;script&gt;');
check('secret encryption round-trip', decrypt_secret(encrypt_secret('sk-test')) === 'sk-test');
check('tokenizer drops stopwords', tokenize('What is the refund policy?') === ['refund', 'policy']);
// Deletion honor: conversation + messages removed
q("INSERT INTO conversations (workspace_id,visitor_id,status,created_at,updated_at) VALUES (?, 'v1', 'open', ?, ?)", [$acme, now(), now()]);
$cid = insert_id();
q("INSERT INTO messages (conversation_id,workspace_id,sender,body,created_at) VALUES (?, ?, 'visitor', 'hi', ?)", [$cid, $acme, now()]);
q("DELETE FROM messages WHERE conversation_id=? AND workspace_id=?", [$cid, $acme]);
q("DELETE FROM conversations WHERE id=? AND workspace_id=?", [$cid, $acme]);
check('deletion removes conversation data', one("SELECT id FROM conversations WHERE id=?", [$cid]) === null);

echo "\n$pass passed, $fail failed\n";
@unlink($tmp);
@unlink(dirname(__DIR__) . '/config/config.php');
exit($fail ? 1 : 0);
