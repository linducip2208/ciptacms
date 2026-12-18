# SAAS CORE EXECUTION GATES & CONTINUOUS RUNBOOK

## Execution mode

Continuous execution means the agent proceeds through all safe, dependency-ready tasks without asking for approval after each file. It does not mean bypassing tests, hiding blockers, deploying without approval or claiming work continues after the execution environment ends.

## Mandatory loop

```text
DISCOVER → BASELINE → PLAN → IMPLEMENT → TEST → FIX
    ↑                                   ↓
    └──────── RE-AUDIT ← DIFF REVIEW ←──┘
```

For every task:
1. Read source and related tests.
2. State expected behaviour and negative cases.
3. Implement the smallest coherent change.
4. Run focused tests and static checks.
5. Fix regressions introduced by the change.
6. Run related full suite.
7. Inspect git diff and secrets.
8. Update architecture/API/runbook docs.
9. Save test output and screenshots as evidence.
10. Mark PASS only when evidence exists.

## Stop conditions

Stop only for:
- credentials, payment provider or production access not available;
- private product repository not accessible;
- destructive customer-data operation or production release approval required;
- conflicting product requirements that change data ownership;
- external provider/API outage that prevents validation;
- execution budget/environment termination.

On stop, write exact blocker, files changed, tests run, failed tests, current branch/commit, and next deterministic action. Do not label a blocker as success.

## Prohibited shortcuts

- No mass migration of POS code into CiptaCMS.
- No direct production DB cross-joins.
- No hard-coded API keys, passwords or tenant database credentials.
- No fail-open paid entitlements or webhook verification.
- No production deploy/DNS/payment live changes without release approval.
- No disabling or deleting existing tests to obtain green CI.
- No marking feature complete from UI presence alone.
- No claiming 100/100 without a traceable evidence matrix.

## Gate checklist

- [ ] G0 repository and data-flow inventory
- [ ] G1 identity, company, tenancy, RBAC and service authentication
- [ ] G2 plans, subscription, invoice, payments, reconciliation and licenses
- [ ] G3 provisioning adapters for all five products
- [ ] G4 Super Admin, company portal, CMS and white-label
- [ ] G5 POS API and Flutter compatibility
- [ ] G6 consolidated reporting, PDF/XLSX/CSV and print QA
- [ ] G7 security, performance, backup/restore and production readiness

Each gate requires owner, commit, test command, test result, evidence location, known gaps and approval status.
