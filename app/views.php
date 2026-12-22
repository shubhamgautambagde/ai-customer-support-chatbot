<?php
declare(strict_types=1);

function layout(string $title, string $body, ?array $user = null, ?array $ws = null): void {
    $f = take_flash();
    $flash = $f ? '<div class="flash ' . e($f['type']) . '">' . e($f['msg']) . '</div>' : '';
    $nav = '';
    if ($user) {
        $nav = '<nav class="side">'
            . '<a href="/dashboard">Dashboard</a><a href="/knowledge">Knowledge Base</a>'
            . '<a href="/inbox">Agent Inbox</a><a href="/conversations">Conversations</a>'
            . '<a href="/bot">Bot &amp; Widget</a><a href="/feedback">Feedback</a>'
            . '<a href="/billing">Plan &amp; Usage</a><a href="/team">Team</a><a href="/settings">Settings</a>'
            . '<form method="post" action="/logout">' . csrf_field() . '<button class="linklike">Logout (' . e($user['email']) . ')</button></form></nav>';
    }
    $wsName = $ws ? '<div class="wsname">' . e($ws['name']) . ' · ' . e($ws['role']) . '</div>' : '';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . e($title) . ' · ' . e(cfg('site_name', 'SupportBot')) . '</title>'
        . '<meta name="description" content="AI customer support chatbot that answers from your approved knowledge base and hands off uncertain cases to agents.">'
        . '<link rel="stylesheet" href="/assets/css/app.css"></head><body>'
        . '<header class="top"><a class="brand" href="/">' . e(cfg('site_name', 'SupportBot')) . '</a>' . $wsName
        . '<span class="topright">' . ($user ? '<a href="/dashboard">App</a>' : '<a href="/pricing">Pricing</a> <a href="/faq">FAQ</a> <a href="/login">Login</a> <a class="btn small" href="/register">Start free</a>') . '</span></header>'
        . '<div class="shell">' . $nav . '<main>' . $flash . $body . '</main></div>'
        . '<footer><a href="/privacy">Privacy</a> · <a href="/terms">Terms</a> · <a href="/contact">Contact</a></footer>'
        . '<script src="/assets/js/app.js" defer></script></body></html>';
}
function h1(string $t): string { return '<h1>' . e($t) . '</h1>'; }
function badge(string $s): string { return '<span class="badge b-' . e($s) . '">' . e($s) . '</span>'; }
function empty_state(string $msg): string { return '<div class="empty">' . e($msg) . '</div>'; }
function field(string $label, string $name, string $value = '', string $type = 'text', string $extra = ''): string {
    return '<label>' . e($label) . '<input type="' . e($type) . '" name="' . e($name) . '" value="' . e($value) . '" ' . $extra . '></label>';
}
function textarea_field(string $label, string $name, string $value = '', int $rows = 4): string {
    return '<label>' . e($label) . '<textarea name="' . e($name) . '" rows="' . $rows . '">' . e($value) . '</textarea></label>';
}
