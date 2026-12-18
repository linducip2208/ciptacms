# SAAS CORE REPORTING & PRINT SPECIFICATION

**Parent:** MASTER_ARCHITECTURE_AND_IMPLEMENTATION_BLUEPRINT.md  
**Status:** Required implementation specification

## 1. General print/export contract

Every report is generated from an authorized query and a frozen filter snapshot. A report job stores requester, company scope, product scope, filters, timezone, currency, generation time, source watermark, row count, totals, status, file checksum and expiry.

Formats:
- PDF: A4 portrait or landscape, embedded/local fonts, selectable text, repeated table headers, page numbering.
- XLSX: typed dates/numbers, formulas only where safe, totals, filter metadata sheet, no macros.
- CSV: UTF-8, documented delimiter/decimal format, formula-injection protection.
- Browser print: dedicated print stylesheet; hide navigation/actions, preserve table headers, page breaks and totals.

Do not expose cross-tenant report IDs as authorization. Every download rechecks permission and scope. Files are private, short-lived and access-logged.

## 2. Required report catalog

| ID | Report | Scope | Formats | Key measures |
|---|---|---|---|---|
| RPT-001 | Platform Executive Summary | Platform | PDF/XLSX | Active companies, active tenants, MRR, ARR, churn, trial, past due |
| RPT-002 | Company Register | Platform | PDF/XLSX/CSV | Company, owner, status, created date, products |
| RPT-003 | Product Tenant Register | Platform/product | PDF/XLSX/CSV | Product, tenant ref, company, status, DB ref status, version |
| RPT-004 | Subscription Register | Platform/company | PDF/XLSX/CSV | Plan, interval, status, start/end, renewal date |
| RPT-005 | Renewal Forecast | Platform | PDF/XLSX | Upcoming renewals, expected amount, at-risk status |
| RPT-006 | Invoice Register | Platform/company | PDF/XLSX/CSV | Invoice no, issue/due date, subtotal, tax, total, paid, balance, status |
| RPT-007 | Invoice Detail | Company | PDF | Issuer, bill-to, lines, taxes, payment instructions, status |
| RPT-008 | Payment Collection | Platform/company | PDF/XLSX/CSV | Provider, reference, invoice, amount, currency, received date, status |
| RPT-009 | Payment Reconciliation | Finance | PDF/XLSX | Expected vs provider amount, matched/unmatched, variance, resolution |
| RPT-010 | Refund & Credit Note | Finance | PDF/XLSX/CSV | Original payment, refund amount, reason, status |
| RPT-011 | Revenue by Product | Platform | PDF/XLSX | Recognized/billed/collected amounts separated; product and period |
| RPT-012 | Revenue by Company | Platform | PDF/XLSX | Company, product, billed, collected, outstanding |
| RPT-013 | License & Activation | Platform/company | PDF/XLSX/CSV | Product, license state, activation, expiry, last validation |
| RPT-014 | Provisioning Operations | Platform/ops | PDF/XLSX/CSV | Job, product, duration, retries, failed step, status |
| RPT-015 | Integration Health | Platform/ops | PDF/XLSX | Event throughput, failures, retries, dead letters, latency |
| RPT-016 | Audit Activity | Authorized admin/company | PDF/XLSX/CSV | Actor, action, target, timestamp, IP/device metadata per policy |
| RPT-017 | Consolidated Company P&L Summary | Company | PDF/XLSX | Revenue, COGS, expense, gross profit, net profit, completeness |
| RPT-018 | Sales by Product/Outlet | Company | PDF/XLSX/CSV | Sales, refunds, net sales, outlet, product |
| RPT-019 | Expense Summary | Company | PDF/XLSX/CSV | Expense categories, amount, period, source |
| RPT-020 | Product Data Completeness | Company/platform | PDF/XLSX | Product feed status, last event, missing periods, reconciliation status |

## 3. Report rules

- All report filters must be explicit: date range, company, product, outlet (where available), status, currency and timezone.
- Default date range must be visible; do not silently imply all-time totals.
- Store timestamps in UTC; render in company timezone and include timezone in report metadata.
- Money values are decimal/fixed precision, never binary floating point.
- Never combine currencies without explicit FX rate, source and effective date.
- Distinguish billed revenue, collected cash, recognized revenue and outstanding receivable.
- Consolidated P&L is unavailable or clearly marked incomplete until all subscribed products publish complete source data and account mapping is approved.
- Product-specific operational details remain in each POS report. SAAS CORE receives only the data required for consolidated analytics.
- Voids, refunds, reversals and credit notes must be represented; do not erase source transactions.
- Every report displays "Data as of" and source completeness.

## 4. PDF layout standard

Header:
- Company/platform logo and legal name
- Report title and report code
- Period and applied filters
- Generated date/time and timezone
- Currency and data-as-of timestamp

Body:
- KPI summary where relevant
- Repeating table header
- Right-aligned numeric columns
- Subtotals and grand totals
- Notes for missing feeds, pending reconciliation and excluded records

Footer:
- Page X of Y
- Generated by (authorized display name)
- Confidentiality label
- Report/job reference and checksum short form
- Signature/approval area only where relevant

A4 portrait is default for registers and invoices. A4 landscape is default for wide analytical tables. Thermal receipt output belongs to the POS application, not the SAAS CORE report engine.

## 5. Invoice and receipt requirements

Invoice PDF must include unique invoice number, issuer identity, customer/company identity, issue date, due date, line description, quantity, unit price, discount, tax basis/rate/amount, total, paid amount, balance, currency, payment status, provider reference and legal footer. Snapshot invoice content at issue time so later plan edits do not rewrite historical invoices.

Payment receipt must link to invoice and provider transaction, show amount/currency, payment date, channel, masked reference and verification status. Never display secret keys or full payment credentials.

## 6. Testing and acceptance

- Compare PDF/XLSX/CSV totals to the exact same query result.
- Test zero rows, one row, many pages, long names, Unicode, large amounts and negative/credit values.
- Test timezone boundaries, daylight-saving-safe UTC conversion, month/year boundaries and leap day.
- Test role restrictions and cross-company IDOR attempts for preview and download.
- Test formula injection in CSV/XLSX text cells.
- Test print CSS in Chromium at A4 portrait/landscape with screenshots.
- Test async job retry, duplicate request idempotency, file expiry and revoked access.
- Test incomplete source feeds and currency mismatch warnings.
- Archive evidence and keep the report status NOT AUDITED until every applicable test passes.
