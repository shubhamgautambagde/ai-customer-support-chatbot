<div align="center">

# SupportBot — AI Customer Support Chatbot

**Support answers from approved knowledge. Humans for everything else.**

Your bot answers routine questions using only knowledge your team approved, cites its source, says "I don't know" instead of guessing, and hands uncertain cases to agents with full context — self-hosted on your own PHP + MySQL hosting.

[![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B%20(8.3%2B%20recommended)-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![MySQL 8](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)](https://www.mysql.com/)
[![No framework](https://img.shields.io/badge/Core%20PHP-No%20framework-2ea44f)](#-tech-stack)
[![Live Demo](https://img.shields.io/badge/Live%20Demo-Try%20it%20now-ff6b35)](https://shubhamgautambagde.github.io/ai-customer-support-chatbot/demo/)

### 🚀 [Live Demo →](https://shubhamgautambagde.github.io/ai-customer-support-chatbot/demo/)

**A working interactive demo — try the tools in your browser.** Chat with the bot over sample approved FAQs, add your own FAQ and watch it answer, and ask something outside the knowledge base to see it escalate to a human instead of guessing.

</div>

---

## ✨ Features

### Grounded answers
- **Approved knowledge base** — add FAQs or upload `txt`, `md`, and `csv` files. Entries start as drafts; only approved knowledge can ever be retrieved, and uploaded text is never auto-trusted.
- **Citations + confidence** — every answer cites its source. Below your workspace confidence threshold (default 0.25) the bot sends a fallback message and escalates — never a guessed answer.
- **Optional LLM rephrasing** — an OpenAI-compatible model may rephrase retrieved chunks only; an `UNKNOWN` result still escalates. The MVP is fully functional end-to-end **without any API key**.

### Human handoff
- **Agent inbox** — escalations arrive with full conversation context; agents reply, resolve, or delete from one inbox.
- **Feedback & usage** — visitors rate each bot answer (+1/−1); dashboard, feedback views, plan quotas, data export, and an audit log close the loop.

### Embed & teams
- **Embed anywhere** — one script tag adds the chat widget to your site, locked to your allowed domains with a signed token you can rotate.
- **Teams & workspaces** — owner, admin, agent, and viewer roles per workspace, with every query scoped to the workspace for tenant isolation.
- **Public site** — landing, pricing, FAQ, privacy, terms, and contact pages (placeholders for owner/legal review), plus register/login and password-reset routes.

## 🛠 Tech Stack

| Layer | Technology |
|---|---|
| Backend | Core PHP 8.1+ (8.3+ recommended), no framework |
| Database | MySQL 8 in production (InnoDB, `utf8mb4`, PDO prepared statements, FULLTEXT index included for scale-up); SQLite driver is demo/dev only |
| Frontend | HTML5, native CSS3, vanilla JavaScript, embeddable widget script |
| Retrieval | Token-overlap scoring over approved chunks (question ×3, title ×1.5, content ×1) |
| AI (optional) | OpenAI-compatible LLM for rephrasing retrieved chunks; keys stored encrypted |

## 💰 Pricing

Sample default plans for your own deployment (configurable in the `plans` table — this is self-hosted software, not a hosted service):

| | Free | Starter | Growth |
|---|---|---|---|
| **Price** | **₹0/month** | **₹999/month** | **₹2,499/month** |
| Bot messages | 200/month | 2,000/month | 10,000/month |
| Team seats | 1 | 3 | 10 |
| Approved knowledge + citations | ✅ | ✅ | ✅ |
| Agent inbox & feedback | ✅ | ✅ | ✅ |

**No payment gateway is integrated yet** — plan changes are recorded as requests only, and nothing is faked.

## 📦 Installation

### Run locally (demo, SQLite fallback)
```bash
php -S localhost:8080 -t public
# Open http://localhost:8080 → Register → Knowledge Base: add FAQ → Approve
# → Bot & Widget: copy embed snippet / Preview widget → ask a question
php tests/run.php
```

### Production install (cPanel / shared hosting)
1. Use PHP 8.3+ with `pdo_mysql`, `mbstring`, `openssl`, and `curl`. Create a MySQL 8 database and a least-privilege user.
2. Upload the project and point the document root to `public/` (or keep the root `.htaccess` fallback).
3. `cp config/config.example.php config/config.php`, then set `db_driver=mysql`, your DB credentials, a random `app_key` (it encrypts stored LLM API keys), site name, and support email. **Never commit `config.php`.**
4. Import `database/schema.sql` (or just open the site — tables auto-create) and visit `/install/` once to verify, then **delete `install/`**.
5. Enable HTTPS. Register the first account (it creates a workspace), add and approve knowledge, set **allowed domains** in Bot & Widget, and embed the snippet on your site.
6. Back up the database and `storage/private` regularly and test a restore. Rotate the widget token if it ever leaks.

## 🧪 Demo vs. Full App — Honest Limits

| | Browser demo | Full app (self-hosted) |
|---|---|---|
| Where it runs | GitHub Pages, entirely in your browser | Your own PHP + MySQL hosting |
| Chat | Keyword matching over sample approved FAQs; no AI model, no server | Retrieval over your approved knowledge, with citations and confidence threshold |
| Add an FAQ | Saved only in your browser (localStorage) | Draft → approve workflow, plus `txt`/`md`/`csv` uploads |
| Escalations | Logged locally, like the agent inbox | Real agent inbox with conversation context |
| Embed snippet | Demo placeholder — pasting it will not load a live widget | Signed token, allowed-domain lock, rotatable |
| Payments | None | **No gateway integrated** — plan changes are requests only |

More honest limits:
- The bot answers **only from approved knowledge** — that is the point. Anything outside it escalates to a human rather than being invented.
- Password-reset email is not wired yet (token is logged; add SMTP/provider).
- Agent replies are saved in-thread; live visitor push and email notification are still TODO.
- Rate limiting is quota-based; add IP rate limits at the server/WAF for public endpoints.
- Privacy, terms, and pricing content are placeholders/samples for owner confirmation.
- One known hardening TODO: viewer reply/delete restriction (tenant isolation is enforced on every query by `workspace_id`).

## 📁 Project Structure

```
ai-customer-support-chatbot/
├── public/
│   ├── index.php            # Front controller: public pages, auth, app, widget, JSON API
│   └── assets/              # CSS, widget, embed script
├── app/
│   ├── bootstrap.php        # DB (PDO prepared statements), auth/CSRF, retrieval + confidence,
│   │                        # optional LLM, encryption
│   └── views.php            # Layout and helpers
├── config/config.example.php
├── database/schema.sql      # MySQL schema + sample plans
├── demo/index.html          # Interactive browser demo (GitHub Pages)
├── docs/SCOPE.md            # Page map, roles, data model, limitations
├── install/index.php        # Setup checker — delete after install
└── tests/run.php            # Acceptance tests
```

**Page map** — Public: `/`, `/pricing`, `/faq`, `/privacy`, `/terms`, `/contact`, `/register`, `/login`, `/forgot`, `/reset`, `/widget`, `POST /api/chat`, `POST /api/feedback`. App (login): `/dashboard`, `/knowledge`, `/bot`, `/inbox`, `/conversations`, `/feedback`, `/billing`, `/team`, `/settings`, `/workspaces/new`. Conversation states: open → escalated (low confidence) → resolved; deleting a conversation removes all related data.

## 🔐 Security Notes

- Every read/write is workspace-scoped (IDOR-safe tenant isolation).
- PDO prepared statements throughout; CSRF protection on forms; passwords hashed.
- Only approved knowledge is retrievable — drafts and uploads can never reach customers, and no instructions are executed from uploads.
- Optional LLM API keys are stored encrypted with your `app_key`; the model may only rephrase retrieved chunks.
- Widget is locked to allowed domains with a signed, rotatable token.
- Audit log, data export, and per-answer feedback for accountability.
- Secrets live only in `config/config.php`, which is never committed.

### Tests
```bash
php tests/run.php
```
Acceptance tests cover citation, unknown → escalate, draft isolation, cross-tenant isolation, and deletion.

## 🗺 Roadmap / Owner Setup Checklist

**Before going live:** confirm real pricing in the `plans` table, replace privacy/terms/contact placeholders after legal review, set a strong random `app_key`, enable HTTPS, set allowed widget domains, delete `install/`, add server/WAF IP rate limits, and set up verified backups.

**Roadmap:**
1. Payment gateway integration (plan changes are recorded requests until then).
2. Password-reset email sending via SMTP/provider.
3. Live agent-reply push and email notifications for escalations.
4. Viewer reply/delete hardening.
5. Scale-up retrieval using the included MySQL FULLTEXT index.

---

<div align="center">

Built by **Shubham Bagde** · [Live Demo](https://shubhamgautambagde.github.io/ai-customer-support-chatbot/demo/) · [GitHub](https://github.com/shubhamgautambagde/ai-customer-support-chatbot)

</div>
