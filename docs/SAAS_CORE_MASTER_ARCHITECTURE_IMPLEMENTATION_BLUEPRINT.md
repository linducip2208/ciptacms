# MASTER ARCHITECTURE & IMPLEMENTATION BLUEPRINT — PANDUSOLUSI SAAS CORE

**Status:** Architecture baseline / implementation plan  
**Target:** Commercial SaaS platform controlling five independent business applications  
**Core repository:** https://github.com/linducip2208/ciptacms  
**Working branch:** `feat/saas-core-master-finalization`  
**Last reviewed:** 2026-12-18

> This document is the source of truth for implementation. A documented feature is not a completed feature. Every gate requires executable tests and recorded evidence. Untested items remain `NOT AUDITED`.

## 1. Product definition and non-negotiable decisions

PanduSolusi SAAS CORE is the central control plane for five independent POS products. It is not a sixth POS and it does not merge the five POS codebases into one application.

| System | Repository | Responsibility |
|---|---|---|
| SAAS CORE | `linducip2208/ciptacms` | Central identity, companies, catalog, plans, billing, licensing, provisioning, CMS, BI |
| POS Retail | `linducip2208/saaretail` | Retail operations |
| POS RestO | `linducip2208/posresto` | Restaurant operations |
| POS Bengkel | `linducip2208/bengkel` | Workshop ERP |
| POS Laundry | `linducip2208/laundrypro` | Laundry operations |
| POS Apotek | `linducip2208/apotik` | Pharmacy operations |

The five products remain independently deployable and retain their domain workflows, database schemas, and mobile/API contracts. Integration is through versioned APIs and signed events, not by importing their models or directly joining their databases.

### 1.1 Tenant and company model

- A **user** is a person with a central identity.
- A **company** is the commercial customer/account in SAAS CORE.
- A company may subscribe to one or more products.
- A **product tenant** is the isolated tenant instance for one company inside one product.
- Each product tenant owns an isolated database/schema boundary and its own operational records.
- A company may have many outlets/branches inside a product tenant.
- A company using Retail and RestO has two product-tenant bindings and two operational data boundaries, but one central company account and billing relationship.
- A platform tenant/company identifier is propagated as an immutable external reference; product-local tenant IDs may differ.

Do not assume one database for all products. Do not create a shared POS transaction database. Do not make a product's outlet equal to a SaaS company.

### 1.2 System boundary

**SAAS CORE owns:** central users, company accounts, memberships, product catalog, plans, subscriptions, invoices, payment records, license grants, product tenant registry, provisioning jobs, domain/brand configuration, platform audit trail, integration registry, consolidated reporting read model.

**Each POS owns:** its operational users/roles where product-specific, outlets, products/services, inventory, orders, sales, purchases, prescriptions, workshop jobs, laundry orders, accounting detail, operational reports and local transaction truth.

**Integration boundary:** authenticated API commands and signed, idempotent domain events. SAAS CORE must not query product databases directly in production.

## 2. Repository baseline and verified facts

Initial repository metadata and README/documentation were inspected on 2026-12-18.

| Repository | Verified README facts | Integration implications |
|---|---|---|
| CiptaCMS | Laravel 13, PHP 8.3+, Tabler 1.4, CMS/page builder, RBAC, REST API, tenant/licensing/payment seams | Use as candidate core foundation; audit/fix existing tenancy and billing before enabling commercial tenants |
| SAARetail | Laravel 13, MySQL 8, Tillora, multi-outlet, Flutter API v1 | Preserve retail workflow and API; add a product adapter |
| POS RestO | Laravel 13, MySQL 8, restaurant workflows | Preserve restaurant domain; audit actual API and tenant model |
| Bengkel | Workshop ERP with persisted booking/check-in/inspection/findings/work package/estimate/approval/task/QC/invoice/payment/release flow | Preserve workshop state machine and commercial scope |
| LaundryPro | Laravel 12, MySQL 8.4, multi-tenant, Sanctum, tenant isolation/RBAC hardening claimed in README | Cross-version API integration; do not force Laravel upgrade as prerequisite |
| Pharma POS | Laravel 13, MySQL 8, pharmacy batch/lot FEFO, prescriptions, compounding, pharmacy reports and API v1 | Preserve pharmacy controls, batch traceability and prescription workflows |

### 2.1 Current-source findings and audit leads

The repository's `SAAS.md` and `ARCHITECTURE.md` contain some stale descriptions. Source files and existing tests were also inspected; implementation status must follow current code, not documentation alone.

1. `TenantService::queryForHost()` currently groups domain/subdomain matching and applies the active status predicate to the whole group. It also restricts subdomain matching to `config('tenancy.base_domain')`. Existing `SecurityHardeningTest` covers suspended tenants and unrelated hosts.
2. `ResolveTenant` currently resolves on every web/API request regardless of `LINDU_TENANT_MODE`, swallows exceptions, and does not clear a prior tenant binding. A stale context is dangerous under long-lived workers and the central SAAS CORE must default to single control-plane mode.
3. `TenantIsolationTest` is only a basic record-count test; it does not prove every tenant-owned model, query, export, job and API is isolated. Many CMS/core models need a full scope inventory.
4. `FeatureFlag::enabled()` currently falls back to features configured on any plan and returns true if entitlement storage is unavailable. Tenant paid entitlements must fail closed.
5. Two quota implementations exist: `FeatureFlag/TenantUsage` and `TenantService::checkQuota()`. Consolidate them after call-site inventory.
6. Subscription table/list exists but create, renew, cancel, proration, dunning and provider reconciliation lifecycle remains incomplete.
7. Payment gateway interface/adapters exist, but checkout/callback/reconciliation/subscription linkage must be verified against routes and provider-specific signature contracts before live use.
8. The source for inbound webhooks now verifies HMAC signatures and fails closed when a secret is missing; `SecurityHardeningTest` covers unsigned, wrong, valid and stale signatures. The older `SAAS.md` description is stale.
9. Xendit callback verification and all other provider signature/amount/currency/reference checks still require a provider-by-provider source audit before production activation.
10. License activation against a genuine production license server has not been demonstrated.
11. Existing module folders for ERP/POS are stubs; they are not proof that those POS workflows are implemented in CiptaCMS.

The current branch adds an initial hardening slice: single/multi mode handling, clearing stale tenant context, and fail-closed tenant feature entitlements, with regression tests. These changes are not marked PASS until CI executes them successfully.

## 3. Architecture style

Use a **modular monolith control plane** in SAAS CORE, with independently deployed POS applications as product data planes. Avoid premature microservices.

### 3.1 Stack baseline

- Backend: Laravel 13 / PHP 8.3+ (actual CiptaCMS composer baseline).
- Database: MySQL 8 / compatible MariaDB for production.
- Cache, queues, rate limiting and locks: Redis.
- Admin and tenant UI: existing Tabler-based design system, locally bundled assets; no runtime CDN dependency.
- API: versioned REST JSON; OpenAPI contract.
- Authentication: central identity with short-lived signed access tokens / OAuth2-compatible flow; product-local authorization remains enforced by each POS.
- Background work: Laravel queues with retry, dead-letter/failure visibility and idempotency.
- File storage: private local/S3-compatible storage; temporary signed downloads for sensitive reports.
- Observability: structured logs, correlation IDs, audit events, health checks and queue metrics.
- Deployment: Nginx + PHP-FPM, queue workers, scheduler, MySQL and Redis. Keep secrets outside source control.

Do not downgrade the actual Laravel 13 baseline to Laravel 12 because one integrated product is Laravel 12. Integration is HTTP/API based.

### 3.2 Logical architecture

```text
                   PUBLIC WEBSITE / CMS
                            |
                    SAAS CORE CONTROL PLANE
   +--------------------------------------------------------+
   | Central Identity | Companies | Memberships | RBAC       |
   | Product Catalog  | Plans | Subscription | Invoices      |
   | Payments         | License / Entitlements                |
   | Tenant Registry  | Provisioning Orchestrator             |
   | White Label      | Domains | CMS | Support                |
   | Event Inbox      | Reporting Read Model | Audit           |
   +--------------------------------------------------------+
             | signed API commands / events / webhooks
      +------+------+------+------+------+
      |             |      |      |      |
    Retail        RestO  Bengkel Laundry Apotek
    API           API    API     API     API
      |             |      |      |      |
    DB tenant    DB tenant ... isolated product DBs
      |             |      |      |      |
    Outlets       Outlets / product-specific operations

       Flutter / Web POS clients connect to their product API
       SAAS CORE never reads POS databases directly.
```

### 3.3 Main modules

1. Identity & Access: central accounts, verified email, MFA, sessions, company memberships, invitation, role mapping.
2. Company Registry: company profile, billing contact, legal/tax metadata, status, owners.
3. Product Catalog: product definitions, versions, API endpoints, capability registry, lifecycle status.
4. Plan & Pricing: plan versioning, monthly/yearly terms, trial policy, quotas, feature entitlements, tax settings.
5. Subscription: checkout, activation, renewal, upgrade/downgrade, cancellation, grace period, suspension, refund/credit note.
6. Invoice & Payment: immutable invoice numbering, payment attempts, provider references, webhook inbox, reconciliation, refunds.
7. License & Entitlement: signed grants, product binding, tenant binding, features, limits, expiry, activation/deactivation, revocation.
8. Tenant Registry: product tenant mapping, region, database reference, provisioning status, health, schema version.
9. Provisioning: create tenant, run migrations/seed, create first owner, register callback, retry/rollback/compensate.
10. White Label & Domains: logo, brand colors, sender identity, product domain, domain verification, TLS readiness.
11. CMS: marketing pages, product landing pages, plans, FAQ, blog, SEO, forms, page builder.
12. Integration Hub: API keys, signed webhook endpoints, event delivery logs, retry, replay protection.
13. Reporting & BI: platform metrics, consolidated company summaries, product performance, exports and print jobs.
14. Audit & Security: immutable audit trail, admin actions, permission decisions, sensitive-data access, export history.
15. Support & Operations: support tickets, maintenance status, system health, backups, restore drills.

## 4. Data architecture

### 4.1 Core database — proposed logical entities

Names below are logical targets. During implementation, compare against existing tables and extend/rename safely; do not create duplicate concepts.

**Identity and company**
- users
- companies
- company_members
- company_invitations
- company_contacts
- company_addresses

**Product and commercial catalog**
- products
- product_versions
- product_capabilities
- plans
- plan_versions
- plan_entitlements
- pricing_rules
- tax_profiles

**Subscription and finance**
- subscriptions
- subscription_items
- subscription_events
- invoices
- invoice_lines
- payment_attempts
- payments
- refunds
- credit_notes
- payment_webhook_inbox
- reconciliation_runs

**Tenant, license and provisioning**
- product_tenants
- tenant_database_refs
- tenant_domains
- license_grants
- license_activations
- provisioning_jobs
- provisioning_steps
- tenant_health_checks

**Integration and reporting**
- integration_credentials
- webhook_endpoints
- webhook_deliveries
- integration_event_inbox
- integration_event_outbox
- report_definitions
- report_jobs
- report_exports
- report_access_logs
- product_event_facts
- consolidated_daily_facts
- audit_logs

Every table must have explicit ownership, indexes, foreign keys, unique constraints, retention policy and tenant scope decision. Use UUID/ULID public identifiers; never expose sequential internal IDs as authorization tokens.

### 4.2 Tenant database isolation

- Each product tenant receives a distinct database or an explicitly approved equivalent isolation boundary.
- The registry stores a reference/secret identifier, not plaintext DB passwords.
- Credentials are encrypted and rotated; access is restricted to provisioning/runtime service roles.
- Tenant database selection is server-side from a validated tenant binding. Never accept a database name or tenant ID from an untrusted request and connect directly.
- Every product request validates product tenant, active status, subscription entitlement and authenticated membership.
- Every write is scoped to the resolved tenant and outlet; use database constraints where possible.
- Migrations are versioned and executed per tenant with observable progress and rollback/compensation plan.
- Backup and restore must be tested per tenant, including restore to an isolated target before cutover.

### 4.3 Cross-product company reporting

Do not perform live cross-database joins. Each POS publishes domain events or report snapshots to SAAS CORE:
- sale.completed / sale.refunded
- payment.received / payment.refunded
- expense.recorded
- purchase.received
- inventory.adjusted (summary only unless detailed inventory integration is explicitly required)
- outlet.created / outlet.updated
- customer.created / customer.updated (privacy-minimized)
- period.closed / financial.summary.published

Events require: event_id, event_type, schema_version, occurred_at (UTC), product_key, company_ref, product_tenant_ref, outlet_ref, currency, source_record_ref, payload, correlation_id.

Consumer requirements: HMAC/asymmetric signature verification, timestamp/replay checks, idempotency by event_id, schema validation, retry, dead-letter queue, replay tooling and reconciliation totals. Convert to tenant/company timezone for display; store timestamps in UTC and configure timezone per company.

Financial consolidation must map product accounts to a canonical chart of accounts and preserve source references. Never sum different currencies without a recorded exchange-rate source/date. Never infer net profit from revenue alone. Mark incomplete periods and missing product feeds visibly.

## 5. API and integration contracts

### 5.1 Central APIs (initial versioned surface)

- `POST /api/v1/auth/token`
- `GET /api/v1/auth/me`
- `GET/POST /api/v1/companies`
- `GET/POST /api/v1/companies/{company}/members`
- `GET /api/v1/products`
- `GET /api/v1/plans?product={product}`
- `POST /api/v1/checkout/sessions`
- `GET /api/v1/subscriptions`
- `POST /api/v1/subscriptions/{id}/cancel`
- `GET /api/v1/invoices`
- `GET /api/v1/licenses/{product}/status`
- `POST /api/v1/product-tenants/{id}/provision` (privileged service operation)
- `POST /api/v1/integrations/events` (signed service ingestion)
- `POST /api/v1/webhooks/{provider}` (provider callback)

All writes require authorization, validation, idempotency where retryable, audit logging and stable error envelopes. Publish OpenAPI specs and contract tests.

### 5.2 Product adapter contract

Each POS implements a small adapter layer:
- health/version endpoint
- service-to-service authentication
- validate central company/product tenant binding
- provision tenant (idempotent)
- suspend/reactivate tenant
- validate license/entitlement or accept cached signed grant
- publish signed domain events
- report product capabilities and schema version
- revoke credentials on tenant deletion/offboarding

The adapter must not expose database credentials or unrestricted tenant switching.

### 5.3 Resilience

- Central outage must not corrupt an in-progress POS sale. POS uses a bounded, signed entitlement cache with a documented offline grace policy.
- Revocation/suspension propagates quickly, but fail-safe policy must distinguish payment grace, fraud/security revocation and temporary network outage.
- Commands use idempotency keys and correlation IDs.
- Outbox pattern for product events; inbox pattern in SAAS CORE.
- Circuit breakers, bounded retries and dead-letter queues for integrations.

## 6. Subscription, payment and licensing lifecycle

### 6.1 Subscription states

`draft → pending_payment → trialing/active → past_due → grace_period → suspended → cancelled/expired`

State transitions must be explicit and validated. A subscription cannot become active from an unverified browser redirect. Only a verified provider callback or reconciled provider transaction may mark an invoice paid.

### 6.2 Invoice/payment invariants

- Invoice number unique per legal issuer and fiscal numbering policy.
- Invoice lines, tax, discount, rounding and currency are snapshotted at issue time.
- Payment callback is signature-verified, replay-protected and idempotent.
- Payment amount/currency/reference must match the expected invoice.
- Payment and subscription state transitions occur in a database transaction or via a recoverable workflow.
- Refunds create linked immutable refund records; never delete paid transactions.
- Reconciliation compares local payments to provider settlement/report and records discrepancies.

### 6.3 Entitlement rules

- Entitlement is evaluated per company + product + subscription + license.
- Deny by default if product entitlement is missing, expired or revoked.
- Cache only signed grants with expiry and bounded offline policy.
- Product capabilities are explicit keys, e.g. `inventory.batch_tracking`, `reports.advanced`, `outlets.max`.
- Usage limits are atomic under concurrent requests; no dual quota systems.
- Do not confuse platform administrator privileges with tenant product permissions.

## 7. UI/UX requirements

Use Tabler design system already present in CiptaCMS. Maintain a polished, light-first enterprise interface, responsive on desktop/tablet/mobile, locally bundled assets and consistent design tokens.

### 7.1 Super Admin
- Overview: MRR, ARR, active companies, active product tenants, trial, past-due, churn, payment success, failed provisioning, integration health.
- Companies and members.
- Product catalog, versions and capabilities.
- Plans and pricing.
- Subscriptions and lifecycle timeline.
- Invoices, payment attempts, refunds and reconciliation.
- License grants and activations.
- Provisioning queue and tenant health.
- Domains and white-label settings.
- CMS and public content.
- Reports and export history.
- Audit trail, operators, permissions and system settings.

### 7.2 Company/Tenant dashboard
- Company profile and members.
- Product subscriptions and add-ons.
- Product tenant status and launch links.
- Outlets overview per product (from safe summary events).
- Billing profile, invoices, payments and receipts.
- Licenses, expiry and device/activation information.
- Consolidated business dashboard and reports.
- Brand/domain settings where included in plan.
- API integration and webhook status where permitted.

### 7.3 Navigation and authorization
Menu visibility is not authorization. Every route, controller, API and export must enforce policies. Tenant owner, billing manager, company admin, outlet manager, finance viewer and platform support have separate permissions. Support access to tenant data must be time-bound, reason-coded and audited.

## 8. Reporting, PDF and print system

See `SAAS_CORE_REPORTING_PRINT_SPEC.md` for the full report catalog and print standards.

Minimum reports:
- platform KPI / MRR / ARR / churn
- company and product tenant register
- subscription status and renewal forecast
- invoice register and aging
- payment collection and reconciliation
- revenue by product, company and period
- refunds and failed payments
- license/activation/expiry
- provisioning and integration health
- consolidated company sales/expense/profit summary (only when source data and account mapping are complete)
- audit activity and export access

Exports: PDF, XLSX, CSV. Print-ready A4 portrait/landscape with company branding, report title, selected filters, generated timestamp/timezone, page number, currency, totals, source/completeness notes and authorized signature area. Browser print must have a dedicated print stylesheet; PDF output must match filters and totals. Large reports run asynchronously and use expiring authorized download URLs.

## 9. Security, privacy and operations

- Threat model for tenant breakout, privilege escalation, IDOR, webhook spoofing, replay, SQL injection, file export leakage, SSRF, credential exposure and malicious custom domains.
- TLS everywhere; secure cookies; CSRF protection; rate limits; MFA for platform admins; password hashing; secret rotation.
- Encrypt sensitive integration credentials and DB references at rest.
- Never log passwords, tokens, payment secrets, full prescription data or unnecessary personal data.
- Strict tenant scoping and authorization on every query, job, export and download.
- Audit log is append-only from application perspective; restrict mutation access.
- Upload validation, private storage, antivirus scanning where available, signed downloads.
- Backups encrypted, retention-defined and restore-tested.
- Queue failures, payment webhook failures, provisioning failures and tenant health are monitored.
- Define RPO/RTO before production sign-off; run restore drills.
- Data export/deletion and retention comply with applicable Indonesian privacy and tax obligations; obtain legal review for production policy.

## 10. Implementation stages and quality gates

### Gate 0 — Baseline audit
Inventory routes, migrations, models, policies, middleware, jobs, queues, tests, known gaps and deployment assumptions across all six repositories. Record branch/commit, stack and evidence. No destructive edits.

**Exit:** signed-off system inventory; all unknowns labelled `NOT AUDITED`.

### Gate 1 — Core foundation
Fix tenant resolver, host validation, tenant scoping strategy, identity/company membership, RBAC, product registry, service auth, audit and API envelope. Define migration and backward-compatibility strategy.

**Exit:** tenant isolation tests, authorization matrix tests, API contract tests and clean migration on empty DB.

### Gate 2 — Commercial platform
Product catalog, plan versioning, entitlements, subscription lifecycle, invoice, payment adapters, webhook verification, reconciliation, refund and license grants.

**Exit:** end-to-end sandbox purchase → verified callback → invoice paid → subscription active → signed entitlement → product access; duplicate callback and mismatch tests pass.

### Gate 3 — Provisioning and product adapters
Provision/suspend/reactivate each of five products through adapter contract. Support retries, partial failure, compensation, schema version and audit.

**Exit:** each product tenant can be provisioned in isolated test DB, health-checked, suspended and reactivated without cross-tenant access.

### Gate 4 — Admin, tenant portal and CMS
Super Admin, company portal, CMS, plan pages, white-label, custom domain verification, support operations.

**Exit:** route/policy coverage, responsive browser QA and critical workflows pass.

### Gate 5 — Five product integrations
Integrate Retail, RestO, Bengkel, Laundry and Apotek separately. Preserve domain workflows, Flutter API contracts and existing data. Add adapters and contract tests.

**Exit:** per-product smoke/regression tests; no forced database consolidation; no undocumented API breaking changes.

### Gate 6 — BI, reports and print
Event ingestion, canonical account mapping, consolidated read models, report builder, PDF/XLSX/CSV, print stylesheet and access audit.

**Exit:** source-to-report reconciliation, duplicate-event tests, currency/timezone tests and print/PDF visual QA.

### Gate 7 — Commercial hardening
Security review, load/performance, queue resilience, backup/restore, migration rehearsal, production deployment, monitoring and runbooks.

**Exit:** release checklist fully evidenced; no open P0/P1 issues; all critical workflows pass.

## 11. Mandatory acceptance criteria (100/100 evidence-based)

1. 100% of existing relevant product features inventoried and classified: preserve, integrate, replace with approved reason, or out of scope.
2. 100% critical workflows have automated tests.
3. No cross-company or cross-product data leakage in negative tests.
4. No module/product access without entitlement.
5. No payment activation from unverified callback or client redirect.
6. Duplicate callbacks/events cannot duplicate invoices, payments, sales or report facts.
7. Invoice/payment totals reconcile exactly under documented rounding/tax rules.
8. No negative stock caused by concurrent requests where product stock rules prohibit it.
9. No breaking Flutter/API regression without explicit versioned migration.
10. Tenant provisioning, suspension, reactivation and offboarding are retry-safe.
11. Database migration and restore tested on isolated copies.
12. Reports reconcile to source totals and disclose incomplete feeds.
13. PDF, XLSX, CSV and browser print tested for filters, totals, pagination and permissions.
14. Desktop, tablet and mobile critical paths pass browser QA.
15. Security, performance, backup, monitoring and deployment docs complete.
16. No unresolved P0/P1 defect at commercial release.
17. All claims backed by CI logs, test output, screenshots, reconciliation artifacts or deployment evidence.

Score is not an estimate. Calculate it from weighted criteria only after evidence is attached. If evidence is absent, status is `NOT AUDITED`, not PASS.

## 12. Execution protocol for Command Code / OpenCode

Use continuous execution, not a one-shot code dump:

1. Read this blueprint and all linked docs.
2. Inspect actual code and current git state.
3. Create/continue a feature branch; never overwrite uncommitted work.
4. Write a task inventory with acceptance criteria and dependencies.
5. Implement one coherent vertical slice at a time.
6. Run focused tests, then full relevant suite.
7. Fix every failure caused by the change.
8. Re-run tests and inspect the diff.
9. Update docs, evidence and status.
10. Continue to the next task until the current tool/session budget is reached or a genuine external blocker occurs.
11. Never mark unfinished work complete. Record exact blocker, next command and next file/task.

Do not deploy to production, run destructive migrations against customer data, rotate production secrets or change DNS/payment live settings without explicit release approval.

## 13. First execution backlog

- [ ] Record exact baseline commit and clean/dirty worktree for each repo.
- [ ] Produce route/model/migration/API inventory for CiptaCMS.
- [ ] Audit existing tenancy resolver and every tenant-owned model/query.
- [ ] Audit RBAC and admin bypass semantics.
- [ ] Audit current plans/subscriptions/payment/license implementation against this blueprint.
- [ ] Define company ↔ product tenant mapping and migration plan.
- [ ] Define adapter OpenAPI contract and event schemas.
- [ ] Build test harness with isolated MySQL databases and Redis.
- [ ] Fix foundation P0 gaps before adding new commercial UI.
- [ ] Build billing and provisioning vertical slice.
- [ ] Integrate each POS one at a time.
- [ ] Build reporting, print and export.
- [ ] Complete security and release gates.

**Current status at document creation:** architecture baseline drafted; repository README/docs inspected; no implementation gate has yet been certified PASS by this document.
