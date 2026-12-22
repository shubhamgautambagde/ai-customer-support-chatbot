<?php
declare(strict_types=1);
// One-time setup check. DELETE or rename this install/ folder after setup.
require dirname(__DIR__) . '/app/bootstrap.php';
$checks = [];
$checks['PHP >= 8.1 (8.3+ recommended)'] = version_compare(PHP_VERSION, '8.1', '>=');
foreach (['pdo', 'mbstring', 'openssl', 'json'] as $ext) $checks["ext-$ext"] = extension_loaded($ext);
$checks['ext-pdo_mysql (production)'] = extension_loaded('pdo_mysql');
$checks['ext-curl (optional LLM)'] = extension_loaded('curl');
$checks['storage/private writable'] = is_writable(dirname(__DIR__) . '/storage/private') || @mkdir(dirname(__DIR__) . '/storage/private', 0775, true);
$dbOk = false; $dbErr = '';
try { init_db(); $dbOk = true; } catch (Throwable $e) { $dbErr = $e->getMessage(); }
$checks['database connect + schema'] = $dbOk;
echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Install check</title></head><body style="font-family:system-ui;max-width:640px;margin:40px auto">';
echo '<h1>Install check</h1><ul>';
foreach ($checks as $k => $v) echo '<li>' . ($v ? '✅' : '❌') . ' ' . htmlspecialchars($k) . '</li>';
echo '</ul>';
if ($dbErr) echo '<p>DB error: ' . htmlspecialchars($dbErr) . '</p>';
echo '<p>Next: copy <code>config/config.example.php</code> to <code>config/config.php</code>, set MySQL credentials + a random <code>app_key</code>, '
   . 'point document root to <code>public/</code>, register the first account, then <strong>delete this install/ folder</strong>.</p></body></html>';
