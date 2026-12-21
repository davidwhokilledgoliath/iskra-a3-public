# Iskra — Assignment 3 delivery

This repository is a sanitised Assignment 3 source snapshot with a fresh Git history.

The original development repositories, including the complete commit history and pull requests, remain private. Access can be granted to the teaching staff upon request.

**Information Systems Architecture · MESG · FEUP · 2026/2027**

Iskra manages educational classes, teachers, students and volunteers. Assignment 3 connects its Cooking Class workflow to NutriFlow's existing nutritional analysis capabilities without merging the applications or their databases.

## Start here

| Resource | Location |
| --- | --- |
| Iskra A3 | [Hosted staging demonstration](https://iskra.alwaysdata.net/a3-staging/) |
| NutriFlow A3 | [Hosted staging demonstration](https://nutriflow-a3-staging.davi-furtado-df.workers.dev) |
| Private development and review | [Iskra draft PR #3](https://github.com/claudiacarvalhopro-cyber/iskra---ASI/pull/3) · [NutriFlow draft PR #1](https://github.com/davidwhokilledgoliath/nutriflow/pull/1) |
| Shared API contract | [OpenAPI v0.4.0 (YAML)](docs/integration/openapi.yaml) |
| Implementation and evidence | [Implementation status](docs/integration/IMPLEMENTATION_STATUS.md) · [Release preparation and rollback](docs/integration/RELEASE.md) |
| Final cross-system evidence | [A3 technical closure](docs/integration/A3-TECHNICAL-CLOSURE.md) |
| Test runner | [Integration test instructions](tests/integration/README.md) |

The demonstration source is on `codex/feat-nutriflow-integration`, targeting `main` through draft PR #3. The application revision verified in staging was `90f0bc3`; NutriFlow's verified application revision was `962b02d`. Documentation-only changes do not change these deployed revisions. The original production applications, main branch and both of Cláudia's earlier PR contributions were preserved.

## Integrated workflow

1. A coordinator creates a Cooking Class and assigns the teacher and students.
2. The teacher saves an activity and enters the recipe, ingredients, quantities and servings in Iskra.
3. **Open in NutriFlow** creates a single-use participation code that expires after five minutes. Its link hands off to NutriFlow, where the teacher must be authenticated.
4. NutriFlow establishes scoped access, imports the structured recipe and reuses its nutritional lookup and calculation. The teacher reviews and confirms the result.
5. Iskra retrieves and persists the confirmed nutritional snapshot from NutriFlow.
6. The teacher records pedagogical feedback in Iskra, which NutriFlow can retrieve and display. Educational data does not alter NutriFlow's personal diary.

Only Cooking Class teachers execute the integrated recipe workflow. Volunteers support class observations; students do not directly access the integration.

## Architecture and contract

Iskra uses PHP 8.5, Apache and PostgreSQL on Alwaysdata. NutriFlow uses React and a Hono backend on Cloudflare Workers with Supabase Auth/PostgreSQL and Hyperdrive connectivity. Independent databases communicate only through authenticated HTTPS REST and JSON. The shared OpenAPI 3.1 contract, version 0.4.0, is identical across both repositories.

| Method | Path (prefix `/api/integration/v1`) | Request direction |
| --- | --- | --- |
| POST | `/activity-grants/redeem` | NutriFlow → Iskra |
| POST | `/activities/{activityId}/analysis` | NutriFlow → Iskra |
| GET | `/analyses/{analysisId}` | Iskra → NutriFlow |
| GET | `/activities/{activityId}/review` | NutriFlow → Iskra |

Iskra provides three partner operations and consumes one NutriFlow operation. The two applications retain their independent authentication mechanisms: PHP sessions for Iskra and Supabase Auth for NutriFlow. Separate directional server credentials authenticate requests; scoped grants restrict activity access, with renewal after expiration. User sessions, server credentials and activity grants serve distinct purposes. Confirmed snapshots and feedback persist in PostgreSQL; retry, reconciliation and idempotency avoid duplicate associations. Automatic infrastructure failover and SSO are outside scope.

## Recorded verification

- The hosted reciprocal workflow was verified with fictional data, including activity creation, structured import, confirmation, result display, persistent feedback, expiry, renewal, ownership rejection and retry without duplication.
- Coordinator class creation and logistics, volunteer observation and CSRF rejection were verified in staging.
- Previous isolated validation recorded 46 native Iskra assertions and 14 reciprocal scenario groups using actual PHP/PDO and Hono routes with verified loopback HTTPS and controlled identity/external-service fixtures.
- NutriFlow recorded 184 passing full-suite automated checks and a later separate run of 15 passing focused acknowledgement-recovery checks. These counts must not be added.
- Cláudia performed independent human acceptance testing. The reported delivery discrepancy was corrected and recovery verified. Human acceptance is distinct from a formal GitHub PR approval.
- The [technical closure](docs/integration/A3-TECHNICAL-CLOSURE.md) records the final evidence, contribution boundaries and limitations. Older status snapshots in the implementation/release notes are historical.

## Scope, setup and safety

For local setup, use the [structure-only schema](schema_alwaysdata_updated.sql), [versioned migrations](data/migrations/) and [environment template](.env.example). See [submission validation](SUBMISSION.md) for fresh snapshot checks.

The A3 demonstration supports one confirmed analysis per activity and structured metric ingredients. Staging uses fictional data and independently configured infrastructure. No production deployment or production migration is claimed. Destructive legacy class cancellation, account administration and disenrolment are outside the verified staging role workflow.

For isolated development and testing, follow [the test instructions](tests/integration/README.md) and [release notes](docs/integration/RELEASE.md), using only separate development/staging credentials and the versioned schema migrations. Never deploy historical SQL exports, credentials, test fixtures or the repository wholesale. Any historical credentials must be reviewed and rotated by the owner if real. No secrets or personal data belong in the repository or submission.

## Contributors

- **Cláudia Carvalho:** Iskra Cooking Class interface and workflow, participation-code and schema contributions, independent human acceptance testing.
- **Davi Furtado:** NutriFlow, cross-repository technical integration, staging and hosted validation, with coding-agent assistance.

Both collaborators authorised technical closure; no formal GitHub review approval or merge is claimed.
