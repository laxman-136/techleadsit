# Conversation Bridge 1.6.0 validation

Validated locally on 10 December 2026, then repeated successfully on codex/bridge-whatsapp-upstream based on laxman-136/techleadsit master (5f98d7d). The original repository was 56 commits ahead of the fork; its newer changes are preserved. Production deployment and its final form-to-WhatsApp smoke test remain outstanding; production runtime credentials and server Cron were not available in this workspace.

## Completed checks

| Check | Result |
| --- | --- |
| PHP syntax: root plugin, Bridge and Landing Page Leads | 52 files passed |
| Root plugin runtime / multi-course registry (`run_test.php`) | Passed |
| WhatsApp offline contracts | 26 assertions passed |
| WhatsApp with real WordPress/MariaDB | 46 assertions passed |
| Teams with real WordPress/MariaDB | 127 checks passed |
| Counsellor qualification with real WordPress/MariaDB | 65 checks passed |
| Landing-page workflow, OTP and CRM payload contracts | 156 checks passed |
| Storage / export / integrations / goals / qualification offline | 1,001 checks passed |
| Admin preview rendering | 35 assertions passed |
| Upstream Teams cards / private consultant view | 105 card scenarios and private-view regressions passed |
| Changed-file whitespace validation | Passed |
| Integrations UI | Desktop/mobile, light/dark; 390px viewport without page overflow |

Total counted assertions: **1,456**, plus 105 Teams card scenarios, private-view regressions, syntax and root runtime checks. The preview security fixture was updated for upstream attribution sanitization; markup is removed and remaining text is escaped. The isolated runtime used WordPress 7.2, PHP 8.6.0 and MariaDB 11.4.14. XAMPP PHP was not installed, so the portable PHP runtime was used. This is one tested runtime combination, not a compatibility matrix for every supported PHP/WordPress version.

Real database tests intercepted external HTTP and disabled outbound email. The landing-page workflow suite used its isolated SMS stub and mutable CRM endpoint fixture; its initial runs against the full-plugin bootstrap failed those fixture assumptions, then all 156 checks passed with the intended isolated bootstrap. No production data was changed.

## Behaviour verified

- Completed forms queue asynchronously with the approved sender, template and named parameter.
- Repeated submissions/workers do not duplicate a receipt; old registrations remain excluded, including same-second enable boundaries.
- An existing chat completing a brochure form queues once; chat-only contacts do not.
- Rolling back a lead transaction also rolls back its receipt; stale jobs cannot send it.
- Deleted leads and changed phone numbers cancel pending sends.
- Provider references are retained; accepted requests are not presented as delivered.
- Timeouts, server failures and missing recipient results remain uncertain without automatic resend.
- Explicit rate-limit rejections respect the bounded delay and four-attempt limit.
- Settings require administrator access, POST and a valid nonce; an unapproved or mismatched template cannot be enabled.
- Disabling cancels pending work and removes WhatsApp schedules.
- Existing Teams notification, counsellor qualification, OTP, attribution and protected CRM-field contracts pass regression checks.

## Deployment boundary

The implementation and UI changes are prepared on a dedicated pull-request branch for review and deployment by the maintainer. No production deployment was performed. Existing unrelated workspace edits were preserved. Sending is disabled by default. Follow [WHATSAPP-SETUP.md](WHATSAPP-SETUP.md) to configure the production server, enable sending, check Cron and perform the final authorised form submission. Earlier direct Wati test deliveries confirm the template, but do not replace that deployed-site check.
