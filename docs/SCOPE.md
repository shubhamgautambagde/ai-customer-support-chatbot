# Scope, page map, roles, data model

## Product
AI customer support chatbot for businesses: admin approves knowledge → embeds widget →
bot answers only from approved knowledge with citations → low-confidence cases escalate
to agent inbox with context → feedback metrics close the loop.

## Page map
Public: `/` landing, `/pricing`, `/faq`, `/privacy`, `/terms`, `/contact` (placeholders for owner/legal),
`/register`, `/login`, `/forgot`, `/reset`, `/widget?token=` (chat UI), `POST /api/chat`, `POST /api/feedback`.
App (login): `/dashboard`, `/knowledge` (FAQ CRUD + txt/md/csv upload + approve), `/bot` (config, embed, token, LLM),
`/inbox` (escalations), `/conversations`, `/conversations/{id}` (reply/resolve/delete), `/feedback`,
`/billing` (plan + usage; gateway not configured), `/team`, `/settings` (profile, export, audit), `/workspaces/new`.

## Role matrix
| Action | owner | admin | agent | viewer |
|---|---|---|---|---|
| Knowledge create/approve/delete, bot config, team, plan request | ✅ | ✅ | – | – |
| Inbox, conversation reply/resolve/delete | ✅ | ✅ | ✅ | view* |
| Dashboard, feedback, export | ✅ | ✅ | ✅ | ✅ |
*viewer reply/delete restriction is a hardening TODO; tenant isolation is enforced on every query by workspace_id.

## Workflow states
Knowledge: draft → approved → draft/delete. Only approved is retrievable.
Conversation: open → escalated (low confidence) → resolved; delete removes all related data.
Escalation: pending → resolved (with conversation). Feedback: +1/−1 per bot message.

## Data model (see database/schema.sql)
plans, users, workspaces, workspace_members, bot_configs (1:1 workspace), knowledge_sources 1:N knowledge_chunks,
conversations 1:N messages, escalations, feedback, usage_events, audit_logs, password_reset_tokens.
All business tables carry workspace_id; every read/write is workspace-scoped (IDOR-safe).

## Retrieval & confidence
MVP: token-overlap scoring (question match ×3, title ×1.5, content ×1) over approved chunks of that workspace only;
MySQL FULLTEXT index included for scale-up. Confidence = normalized top score; below workspace threshold
(default 0.25) → fallback message + escalation, never a guessed answer. Optional OpenAI-compatible LLM may
rephrase retrieved chunks only; `UNKNOWN` still escalates. Uploaded text starts as draft (no auto-trust,
no instructions executed from uploads).

## Known limitations / before production
- Payment gateway not integrated (plan change = recorded request only, nothing faked).
- Password-reset email not wired (token logged; add SMTP/provider).
- Agent replies saved in-thread; live visitor push/email notification TODO.
- Rate limiting is quota-based; add IP rate limits at server/WAF for public endpoints.
- SQLite driver is demo/dev only; production is MySQL 8 via config.
- Privacy/terms/pricing are placeholders/samples for owner confirmation.
