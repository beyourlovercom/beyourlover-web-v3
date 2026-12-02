# Andy Staging Guard V1 — BYL Local R2 release gates

Only local.beyourlover.com is in scope. WWW and legacy Dev must not be changed. This is a locked candidate, not a complete security boundary.

## Independent safeguards
- Keep origin access denied until a private, authenticated access gate is verified for all routes, static assets and backups. Confirm origin and edge, uncached and cached responses. Prevent public archive and customer data access.
- Keep WP_HOME/WP_SITEURL local, environment staging, WP_CACHE false, DISABLE_WP_CRON true and WP_HTTP_BLOCK_EXTERNAL true. Preserve original config privately. Ensure database and cache namespaces are independent.
- A MU plugin alone cannot block direct cURL, SDK, sockets, PHP mail or shell jobs. Verify server-side egress isolation and production credential exclusion independently, including other MU plugins, theme and allowed plugin code. Shared hosting capability is not assumed; if unavailable keep locked and escalate to hosting support.
- Preserve public R2 object URLs where verified, do not grant write/delete credentials to staging. Verify browser media allowlist with exact public hosts only; no wildcard. Do not enable media offload provider until its read-only behavior is verified. Existing uploads can be used locally, but no copying or remote modifications in this work package.
- Keep the default runtime plugin allowlist restrictive; restored plugin settings are retained, but excluded plugins do not run. Expand only after source and runtime review. This is not yet full WWW functional parity.
- Review cron/Action Scheduler, ERP/AfterShip, SMTP, payment SDKs and tracking paths. Do not run real network transactions as a test.
- The three release flags (RELEASED, EGRESS_VERIFIED, ACCESS_VERIFIED) default to false/unset. They are evidence attestations, not technical enforcement. Never set them merely because isolated tests pass.

## Candidate checks
- PHP lint, isolated policy harness, locked and non-local behavior on PHP 8.2/8.3.
- Record exact source commit/blob before deployment; verify server checksum and lint. Retain private backup and rollback. If a tool blocks deployment, stop; do not bypass or assert installed.
- Simulated payment: classic checkout only, new explicitly tagged local test orders, never copied historical orders. Blocks checkout is locked pending native integration and real UAT.
- Only after independent isolation gates pass, perform authenticated browser functional and visual UAT on Local. No real charge, refund, mail, fulfillment, data export, or R2 write.
- Verify all gates again after full-site restore, including server configuration and MU files.

Current status: RC2 passed 20 isolated policy assertions on China Mac PHP 8.3.32, locked 503 and production inertness. Not deployed; R2 not passed. Local temporary HTTP 403 verified. No real transaction or customer-data mutation performed.
