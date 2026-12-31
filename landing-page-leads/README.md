# Landing Page Leads

All Digital Marketing page forms first save a durable record in this inbox. Storage does not depend on TeleCRM availability. The page variant, submission URL, form type, consent, verification state, answers, and attribution are retained. Qualified chatbot conversations use the same lead and sync workflow.

## Counsellor workflow

1. Open **Conversation Bridge → Landing Page Leads**.
2. Review the contact and source details, call the learner, and add a note.
3. Choose **Junk, Nurture, Warm, Hot, or Quality** and save the review. Nurture maps to `below 50 % Potential`, Warm to `50 % Potential`, Hot to `60-80 Potential`, and Quality to `Potential Lead 100`. Junk remains local. The existing landing-page TeleCRM connection syncs eligible reviews; no second credential setup is needed.
4. Later qualification or note changes update the same TeleCRM lead. Unchanged saves do not resend the same revision. **New** and **Junk lead** never send; setting an already synced lead New or Junk does not delete its existing CRM record.
5. If delivery is uncertain, check the latest attempted qualification and notes in TeleCRM before selecting the reconciliation action. The presence of an older lead is not proof that the latest update arrived. A timeout never silently retries.

The review dropdown offers only the five choices above. Existing records and CRM mappings are preserved. A new lead or a record with another legacy status shows a required “Choose qualification” placeholder until the counsellor explicitly selects one of the five choices; opening the page does not reclassify or sync it. Historical statuses remain available in reporting and filters. Existing saved keys retain their meanings:

| Existing saved key | TeleCRM `status` |
| --- | --- |
| `potential` | `50 % Potential` |
| `high_potential` | `60-80 Potential` |
| `intended_to_join` | `Potential Lead 100` |
| `enrolled` | `Enrolled` |

TeleCRM enrollment dates and payment fields remain manual. Syncing the `Enrolled` status does not create a payment record.

## Existing connection

The sole connection source is the site's existing Digital Marketing TeleCRM integration (`tlit_dm_crm_url()` and its configured server-side authentication). The duplicate Lead integrations form and credential fields have been removed. Legacy Bridge enable/reuse flags do not prevent qualified reviews from syncing. If the existing connection is unavailable, the review remains saved and the inbox reports the connection problem.

Mandatory contact and attribution fields are included on first sync. `Remarks` and `remarks` include page version, source URL, form origin, qualification, learning goal and counsellor notes; brochure leads carry the brochure-download remark. Later status updates do not overwrite enriched CRM contact and attribution fields with blank defaults. TeleCRM's unique identifier for this account is phone; changing a previously synced phone requires manual resolution rather than silently creating a second CRM lead.

## Times and date filters

Received times, sync times, date filters and CSV downloads use **IST (Asia/Kolkata)** independently of WordPress settings. A selected date includes midnight through the end of that IST day. Existing UTC database timestamps are converted for display and are not rewritten.

## Adapter API

`TLIT_LP_Leads::ingest($payload, $context)` is server-side only. The caller validates its OTP/consent policy before invoking it. A stable `request_id` is mandatory. A successful result contains `lead_id`, `receipt` and `duplicate`; a database error returns `WP_Error` and must prevent a success screen.

After a new insert, `tlit_lp_lead_created` receives the saved ID. Teams notifications only enqueue work from this hook; failures never turn a durable enquiry into an unsuccessful form response. The original receipt ID is retained even when a listener inserts its own outbox record. An enclosing chatbot transaction can still roll back the enqueue; delivery runs later, after commit.

`TLIT_LP_Leads::update_details($lead_id, $updates)` stores verified follow-up details and brochure activity without a CRM request. The calling adapter must authorize the receipt before using it.

The existing `/tlit-leads/v1/otp` and `/submit` routes preserve V2/V3 phone verification and response contracts. Existing saved V2 receipts remain replayable after the schema upgrade.

### OTP delivery

Open **Landing Page Settings → Integrations** to enable either automatic WhatsApp fallback after a confirmed VISPL rejection or the customer's WhatsApp resend option. Both switches default to off. The resend option shares the SMS cooldown and request limits. A confirmed WhatsApp send uses the approved `ads_otp` template and a 10-minute verification window. SMS codes have a five-minute window.

Configure `TLIT_WATI_API_HOST` and `TLIT_WATI_API_TOKEN` privately in the WordPress environment or `wp-config.php`. The credential needs permission to send templates from Wati workspace `10247878`. An ambiguous VISPL outcome, such as a timeout, does not trigger a second automatic send.

Run `php landing-page-leads/tests/otp-delivery-test.php` for the offline provider and OTP checks.

### Free SQL Training registrations

The five registration questions are followed by phone verification. WordPress sends OTPs through VISPL for Indian mobile numbers and uses `ads_otp` when WhatsApp fallback is enabled. International numbers use WhatsApp when either Wati setting is enabled. WordPress sends the registration to Google Sheets after validating the code. The Apps Script adds a **Verified Registration** column to deduplicate retries while keeping existing columns and rows.

For rollout, coordinate the WordPress plugin and the [SQL Apps Script](../free-sql-training-44819/google-apps-script.js). Set the same private `TLIT_SQL_SHEETS_SECRET` in the WordPress environment or `wp-config.php` and in Apps Script **Project Settings → Script Properties**. Use a randomly generated secret of at least 32 characters. Set `TLIT_SQL_SHEETS_URL` in WordPress to the updated Apps Script web app URL. The script uses the existing sheet or the tab named in the optional `SQL_SHEET_NAME` script property. Update the existing Apps Script deployment to the signed version or retire the old unsigned deployment when swapping URLs. The old version accepts direct submissions.

Use a test sheet and an authorized test phone first. Verify SMS, WhatsApp fallback, an incorrect or expired code, and one new Sheet row after a correct code. The offline Apps Script checks run with `node --test free-sql-training-44819/tests/apps-script.cjs`.

## Verification

Run against an isolated localhost WordPress database with `WP_HTTP_BLOCK_EXTERNAL` enabled:

```
php landing-page-leads/tests/workflow-test.php /path/to/isolated-wordpress/wp-load.php
```

The suite uses real database storage with every HTTP request intercepted. It checks durable capture, idempotency, existing-form OTP, filters, reuse of the existing connection, mandatory CRM fields, qualification gating, status revisions, repeated-save prevention, timeout reconciliation and failed-save handling. Test leads are deleted afterward. Mocked tests do not establish live TeleCRM authentication or legacy-endpoint acceptance of native statuses.
