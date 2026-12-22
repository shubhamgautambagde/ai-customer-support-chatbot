<?php
// Copy to config.php and fill real values. Never commit config.php with secrets.
return [
    'site_name' => 'SupportBot',
    'support_email' => 'support@example.com',
    'app_key' => 'change-this-to-a-long-random-secret', // encrypts stored LLM API keys
    // Production: 'mysql'. 'sqlite' is a local demo/dev fallback only.
    'db_driver' => 'sqlite',
    'sqlite_path' => dirname(__DIR__) . '/storage/private/app.sqlite',
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => 'supportbot',
    'db_user' => 'supportbot',
    'db_pass' => '',
];
