# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

TEM (Territorial Effectuation Monitoring) — a Laravel 12 platform for filling out a 20-block ("card") business
questionnaire, with autosave, versioned backups, a reviewer dashboard, and PDF report generation. Backend is
Laravel; the questionnaire frontend is plain modular JavaScript (no SPA framework) served from `public/assets/js/`.

## Commands

Local dev runs via Laravel Sail, exposed on **port 8090** (`APP_URL=http://localhost:8090`, `APP_PORT=8090` in `.env`).

```bash
# Start the stack (Sail/Docker: php, mysql)
./vendor/bin/sail up -d
# or, without Sail, all-in-one dev (server + queue + logs + vite):
composer dev

# Install deps
composer install
npm install

# Run PHP test suite (PHPUnit, Feature + Unit)
php artisan test
composer test                    # same, but clears config cache first
php artisan test --filter=TestName
php artisan test tests/Feature/ReportControllerTest.php

# Frontend build
npm run dev                      # vite dev server
npm run build                    # vite production build

# E2E (Playwright) — see AGENTS.md, mandatory for any UI/form/report-screen change
npx playwright test
npx playwright test tests/e2e/questionnaire.spec.js
npx playwright test --ui
E2E_BASE_URL=http://localhost:8101 npx playwright test   # app on another port
```

PHPUnit always runs on **in-memory SQLite**: `phpunit.xml` forces `DB_CONNECTION=sqlite` / `DB_DATABASE=:memory:`
(both `<env>` and `<server>`, `force="true"`), so `.env` and real environment variables never choose the test
database, and `Tests\TestCase` aborts if the active connection is anything else. Tests that touch the database
use `RefreshDatabase`. Migrations must therefore work on both SQLite and production's MySQL 5.6.

There is no `playwright.config.*` at the repo root — specs read the base URL from `E2E_BASE_URL` (default
`http://localhost:8090`), and the app must already be running there. A local-only test route,
`GET /_test_login/{userId}`, logs in as a given user id without credentials (only registered when
`app()->environment('local')`) — this is what the E2E suite uses to authenticate.

E2E data comes from `database/seeders/E2eSeeder.php` (`php artisan db:seed --class=E2eSeeder`; fictitious data,
refuses to run outside `local`/`testing`). Fixed ids the specs rely on: user 1 = entrepreneur, user 2 = reviewer,
user 3 = owner of the complete business `e64e527d-5d4d-42e4-8d91-8eb5002534e5` (all 20 cards, contacts,
timeline, partnerships) plus a second business without partnerships; user 4 = admin; business 4 is soft-deleted
(inactive). Add new data additively; never change existing ids.

## Architecture

### Questionnaire data model

A `Business` (table `business`, soft-deletes) belongs to a `User` via `id_user` and is addressed publicly by a
UUID `url_hash` (never by its numeric id, in routes). All questionnaire answers live in one column,
`business_data_json`, keyed by **card number as a string** (`"1"`..`"20"`), each value being an object of field
names to values (see `BusinessCompletionService::$requiredChecks` and `forms-schema.js` for the field map).
Every autosave also writes a full-snapshot row to `BusinessDataBackup` (business_id, business_data_json,
created_at — no `updated_at`), which is how the backup/version restore UI works
(`DashboardController::backupShow` / `backupRestore`).

`Business::is_complete` is recomputed on every save by `BusinessCompletionService::isBusinessComplete()`, a
**hardcoded** list of dotted-path required fields (e.g. `1.companySector`, `19.milestones.0.year`) checked against the
decoded JSON. The entrepreneur's CPF is optional and `1.cnpj` is only required when the company is not informal
(`1.formalizedCompany` not `false`), matching the questionnaire. `is_complete` is stored, so a rule change needs a
recalculation migration (see `2026_12_05_000009_recalculate_business_is_complete`).

The admin list (`AdminController::index`) shows only active businesses by default; `?status=inativos` lists the
soft-deleted ones and `?status=todos` both (filter pills above the table). Inactive rows are read-only: no selection,
PDF or edit. The admin list explains the status: `Business::completionNote()` gives the reason for a "Não"
(`BusinessCompletionService::missingRequired()`) or, for a complete business, its registration pending items
(`pendingItems()`, today only the blank CPF), shown as a warning with a tooltip next to "Sim" and as the "Pendências"
column of the Excel. The admin edit screen (`AdminBusinessController`) fixes them: it writes CPF (`2.entrepreneurCPF`)
and CNPJ (`1.cnpj`) into `business_data_json`, snapshots the previous and the new version in `BusinessDataBackup`
and recomputes `is_complete`. If the questionnaire's required fields change, this list (and the mirrored logic in
`resume.blade.php`) must be updated together — there's no shared schema between PHP and JS for this.

### Excel export of the questionnaire (admin area)

`POST /admin/export` (`AdminExportController`, admins only) receives the selected `url_hash`es and returns one
`.xlsx` (openspout, pinned to `~4.28.5` because of the PHP `^8.2` floor) with one row per business.
`App\Exports\BusinessExportColumns` is the single ordered map of (card, field, question text) behind the header;
`BusinessExportService` turns each answer into one text cell (items joined by `"; "`, composite items as
`"label: value"`). **Whenever a question or field changes in `public/assets/js/forms/*-form.js` / `cardN-*.js`,
update this map together with the forms and the required-fields list** (`BusinessCompletionService` +
`resume.blade.php`). `BusinessExportColumnsTest` fails when a form field has no column (or no entry in
`IGNORED_FIELDS`).

### Request flow for the questionnaire

- `GET /dashboard/{url_hash}` → `DashboardController::show` renders `dashboard/business.blade.php` with the
  decoded `businessData` and the last 50 backups.
- The page boots `public/assets/js/form-renderer.js` + `forms-schema.js`, which render each of the 20 cards from
  `public/assets/js/forms/*-form.js` (HTML generation) paired with a `cardN-*.js` controller (dynamic selects,
  repeatable "other" fields, checkboxes, ordering) — see README.md's "Como Funciona a Lógica dos Formulários" for
  the per-card file naming convention (form file vs. logic file).
- `public/assets/js/app-save-later.js` is the autosave core: it mirrors state to `localStorage` on every
  interaction and POSTs to `dashboard/{url_hash}/autosave` (`DashboardController::autosave`), which is the
  single place that updates `business_name`/`business_cnpj` from card 1's answers, persists the full JSON, and
  recomputes `is_complete`.
- `public/assets/js/app-carrosel.js` (Swiper-based card carousel), `app-navigation-buttons.js`
  (prev/next/save/finish button logic + dynamic labels), and `app-card-status.js` (visual completion state per
  card) drive the UI chrome around the forms.
- `GET /dashboard/{url_hash}/resume` → `dashboard/resume.blade.php`, the read-only summary/timeline view.
  Reviewers (`users.is_reviewer = true`) can open **any** business's resume by hash; normal users only their own
  (`DashboardController::resume`). Reviewers also get a distinct `/dashboard` view (`dashboard/reviewer.blade.php`
  listing every business) instead of the normal per-user dashboard.

### PDF report generation (separate subsystem)

`routes/web.php`'s `api/report/*` prefix is a **stateless, public** JSON→PDF API, unrelated to the
`business_data_json` persistence flow above: `ReportController` validates the payload with
`GenerateReportRequest` (expects `titleDocument`, `Timeline`, `BusinessModel`, `Contacts`, `partnerships`,
`summary`) and hands it to `ReportService`, which deduplicates/cleans the data, builds HTML
(`ReportHtmlHelper` + `resources/views/pdf/styles.css`), and renders it with Dompdf. `generate`/`preview` return
inline; `download` sets a `Content-Disposition: attachment` filename. `HandleReportCors` middleware is scoped to
these endpoints since they may be called cross-origin.

### Password recovery (e-mail)

`PasswordResetController` drives the standard Laravel password broker: `GET/POST /forgot-password` (reCAPTCHA v3 via
`RecaptchaRule`, always the same on-screen response whether or not the e-mail exists, one e-mail per minute per address
through the broker `throttle` in `config/auth.php`), `GET /reset-password/{token}` and `POST /reset-password` (same
password rules as `SignupRequest`, 60-minute single-use token, redirects to login without logging in). The e-mail is
`App\Notifications\ResetPasswordNotification` + `resources/views/emails/password-reset*.blade.php` (inline CSS, table
layout, colors copied from `design-tokens.css`, logo from `APP_URL`); sender comes from `MAIL_FROM_*`. Broker messages
live in `lang/pt_BR/passwords.php`.

Local e-mails are captured by **Mailpit** (service `mailpit` in `compose.yaml`, `MAIL_HOST=mailpit`, `MAIL_PORT=1025`
in `.env.example`): open `http://localhost:8025` to read them (API: `/api/v1/messages`, `/api/v1/message/{id}`).
`tests/e2e/password-reset.spec.js` reads the e-mail from there (`E2E_MAILPIT_URL` overrides the address).

### Auth

Session auth via `auth:sanctum` guard (not API tokens) protects all `/dashboard*` routes. `is_reviewer` (boolean
on `users`) is the only role distinction in the system — checked ad hoc in controllers, not via policies/gates.

### Marcação FAPERJ (comando de console)

`php artisan tem:marcar-faperj [--empreendimentos=<ids>] [--avaliador=<id>] [--admins=<ids>] [--dry-run]`
(`app/Console/Commands/MarcarFaperj.php`) faz a classificação inicial do edital: grava `business.type = 'FAPERJ'`
nos empreendimentos informados, `users.reviewer_type = 'FAPERJ'` no avaliador (que já precisa ser `is_reviewer`)
e `users.is_admin = true` nos administradores. Listas de ids aceitam vírgula e faixa (`a-b`); cada opção é
independente, mas rodar sem nenhuma é erro. Os ids entram **só por opção**: o repositório é público e nenhum
identificador de produção pode constar em código, testes, commits ou docs.

Antes de gravar, o comando confere o `business_name` de cada id contra a lista de 12 nomes do edital (fixa na
classe), tolerando acentos, caixa, espaços, pontuação e pequena variação de grafia. Id inexistente, empreendimento
excluído, nome que não casa, dois ids para o mesmo nome esperado, usuário inexistente ou avaliador que não é
`is_reviewer`: lista todas as divergências, sai com erro e não altera nada. É idempotente.

Em produção ele **só roda manualmente**, fora do deploy, com backup (dump) feito imediatamente antes e autorização
explícita do responsável naquele momento, e sempre com `--dry-run` primeiro para conferir a tabela do que será feito.

Password recovery by e-mail (`/forgot-password`, `/reset-password*`) is behind `config('tem.password_reset_enabled')`
(env `TEM_PASSWORD_RESET_ENABLED`, default `false`): off → the four routes answer 404 and the login hides the link.
Only turn it on in production with SMTP configured and the e-mail text approved.

## Testing & PR evidence (see AGENTS.md)

Any UI/UX, form, questionnaire-flow, or report-screen change **must** ship with Playwright E2E coverage and
screenshot evidence under `tests/e2e/screenshots/`, documented in the PR description (scenario/status table +
screenshots), before opening or updating a PR. See `AGENTS.md` for the exact PR template expectations.

## Agent skills

### Issue tracker

Issues are tracked in this repo's GitHub Issues (`lucasalmeida00/tem-app-laravel`), via the `gh` CLI. See `docs/agents/issue-tracker.md`.

### Triage labels

Default vocabulary: `needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: one `GLOSSARY.md` and `docs/adr/` at the repo root, created lazily. See `docs/agents/domain.md`.
