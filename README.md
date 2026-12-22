# AI Customer Support Chatbot (009)

Core PHP + MySQL, no framework. Answers routine questions from **admin-approved knowledge only**,
cites sources, escalates uncertain cases to an agent inbox, and tracks feedback.

## Run locally (demo, SQLite fallback)
```bash
php -S localhost:8080 -t public
# open http://localhost:8080 → Register → Knowledge Base: add FAQ → Approve
# → Bot & Widget: copy embed snippet / Preview widget → ask a question
php tests/run.php
```

## Production install (cPanel/shared hosting)
1. PHP 8.3+ with pdo_mysql, mbstring, openssl, curl. Create MySQL 8 DB + least-privilege user.
2. Upload project; point document root to `public/` (or keep root `.htaccess` fallback).
3. `cp config/config.example.php config/config.php` → set `db_driver=mysql`, DB credentials,
   random `app_key`, site name/support email. Never commit `config.php`.
4. Import `database/schema.sql` (or just open the site — tables auto-create) and visit `/install/` once to verify, then delete `install/`.
5. Enable HTTPS. Register first account (creates workspace), add + approve knowledge,
   set **allowed domains** in Bot & Widget, embed the snippet on your site.
6. Back up DB + `storage/private` regularly; test restore. Rotate widget token if leaked.

## What's inside
- `public/index.php` — front controller: public pages, auth, app, widget, JSON API
- `app/bootstrap.php` — DB (PDO prepared statements), auth/CSRF, retrieval+confidence, optional LLM, encryption
- `app/views.php` — layout/helpers · `public/assets/` — CSS, widget, embed script
- `database/schema.sql` — MySQL schema + sample plans · `docs/SCOPE.md` — page map/roles/limitations
- `tests/run.php` — acceptance tests: citation, unknown→escalate, draft isolation, cross-tenant isolation, deletion

## Honest status
MVP is functional end-to-end without any API key. Not yet production-complete: payment gateway,
reset-email sending, live agent-reply push, and legal/pricing content need owner setup
(see `docs/SCOPE.md`). Sample pricing (Free/₹999/₹2,499) is configurable in the `plans` table.

## Live demo & pricing

- Static demo: https://shubhamgautambagde.github.io/ai-customer-support-chatbot/demo/
  (preview only — the full PHP + MySQL app needs your own hosting and does not run on GitHub Pages)
- Sample pricing (INR, per month, configurable in the `plans` table):
  Free ₹0 (200 bot messages, 1 seat) · Starter ₹999 (2,000 bot messages, 3 seats) ·
  Growth ₹2,499 (10,000 bot messages, 10 seats).
  No payment gateway is integrated yet; plan changes are recorded as requests only.
