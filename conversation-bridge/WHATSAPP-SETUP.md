# WhatsApp registration acknowledgement

Conversation Bridge 1.6.2 queues a receipt when `tlit_lp_lead_created` fires after an OTP-verified completed form is saved. The canonical saved lead must have `otp_verified=1`; a flag claimed in the form payload does not qualify. General, popup, brochure and chatbot brochure forms are included only with saved OTP verification. `tlit_lp_form_completed` also covers an existing chat contact completing a brochure form. Unverified submissions, chat-only contacts and form drop-offs are excluded. Verification is checked again before sending, so pending unverified receipts from an earlier version are cancelled without contacting Wati. This does not wait for counsellor qualification or TeleCRM delivery.

## Message and sender

Wati workspace 10247878, sending number +91 84999 77721.

> Hi {{name}},
>
> Thank you for registering with *Tech Leads IT.*
>
> We have successfully received your registration. Our team will review your details and contact you shortly with the next steps.
>
> Thank you for your interest in Tech Leads IT.

The approved template is `registration_completion`, ID `6b1a68e2c10e1547f954bc59`, verified on 10 December 2026. It is an English utility template with footer `Tech Leads IT`. Its single body variable `{{1}}` maps to the Wati parameter `name`, which the Bridge fills with the registrant's name. The V3 payload uses `custom_params: [{"name":"name","value":"<registration name>"}]`. The integration accepts only this template to prevent a mismatched variable mapping. Sending remains disabled by default.

## Connect from Bridge settings

Open Bridge → Integrations → Registration confirmation.

1. Paste the **Wati API host** and **Wati API token** from workspace 10247878. Use the API token value without a Bearer prefix. HTTPS wati.io API subdomains are accepted. A numeric workspace ID at the end of a copied endpoint is removed automatically.
2. Keep the template set to **registration_completion** and tick **Template approved in Wati**.
3. Tick **Send registration confirmations** and click **Save WhatsApp settings**. The badge changes to **On** only after saving succeeds.

You can save the connection with sending turned off. Saving never calls Wati or sends a test message. It validates the input format, but does not prove the token has permission to send or that a recipient has received a message. New eligible registrations can send once enabled.

The API token is encrypted with AES-256-GCM using a key derived from the site's authentication salt and bound to the saved host. The encrypted value is stored in the non-autoloaded registration settings option. It is never filled back into the form or exposed in public form configuration. OpenSSL is required for saving the token.

Leave the token field blank to keep its current value. Paste a new value to replace it. Changing the API host requires re-entering the token. **Remove saved Wati connection and turn off confirmations** deletes the stored credentials, disables sending and cancels pending jobs when saved. After changing WordPress authentication salts or restoring the database on another site, re-enter the token.

Only administrators can save the settings, through a POST request with a valid WordPress nonce. Keep tokens out of Git, screenshots, logs and chat messages.

## Optional server configuration

Existing installations can continue using private **TLIT_WATI_API_HOST** and **TLIT_WATI_API_TOKEN** constants or environment variables available to PHP web requests and Cron. Constants take precedence over environment variables. A server-configured pair takes precedence over saved settings. If either server value is present, the UI explains that the connection is server-managed and hides the credential fields. An incomplete server pair cannot be combined with a saved token.

The connected Wati assistant session does not provide runtime credentials to WordPress. The integration calls **/api/ext/v3/messageTemplates/send** on the configured Wati API origin and selects sender **+91 84999 77721**. Use the credential belonging to that workspace and channel.

## Behaviour

- A unique database key permits one queue record per saved registration. Duplicate retries of the same form do not send again. Separate new registrations may receive separate receipts.
- The initial event schedules an immediate WordPress Cron job and wakes Cron after the request. A recovery job checks up to ten due pending entries every minute. Delivery timing depends on the site's Cron execution; queueing is immediate, delivery is asynchronous.
- Pending entries are cancelled when disabled and before re-enabling. Historical registrations are never backfilled. An enable-time lead ID boundary also excludes retries of older registrations created in the same second. A valid retry of a new form can recover its missing queue record.
- Registration storage remains successful even if acknowledgement queueing fails.
- The InnoDB queue stores registration references, a keyed phone hash and delivery metadata without duplicating contact details or credentials. A deleted or invalid lead, or a changed phone number, cancels the pending receipt. Lead and queue inserts participate in the same transaction.
- A worker claims the record atomically before sending. Timeouts, ambiguous responses and server failures become `unknown`; a worker left in `sending` for ten minutes becomes `unknown` on recovery. Check Wati before any manual send. These outcomes are never automatically resent.
- HTTP 429 rate-limit rejections are the only automatic retry case: at most four attempts, with a delay derived from Retry-After and bounded between one minute and one day. Other definite rejections become `failed`.
- `submitted` means Wati returned success and the matching recipient had no reported errors. It does not confirm that the recipient received the message. Missing recipient results remain uncertain. Check Wati's delivery history. Delivery webhook processing is not included.
- Ensure the registration form's contact permission covers the requested WhatsApp acknowledgement before enabling it. This acknowledgement contains no promotions.

## Release and rollback

1. Back up the current plugin and database. Deploy the Conversation Bridge changes together with the `landing-page-leads/landing-page-leads.php` completion/replay hooks. Preserve the site's other changes. The Bridge creates/upgrades its receipt table automatically; no lead backfill runs.
2. Save the Wati host and token in Bridge settings, or configure private server credentials for workspace 10247878. Verify the template and sender are available to that credential. The local preview cannot save settings or send form-triggered messages.
3. Ensure a server scheduler invokes WordPress Cron every minute, for example `wp cron event run --due-now --path=/absolute/wordpress/path` under the site account. If `DISABLE_WP_CRON` is true, this external runner is essential. Verify `tlit_cb_whatsapp_sweep` is scheduled after enabling. A shutdown wake does not guarantee immediate delivery on every host.
4. In Bridge → Integrations, confirm the approved template, enable confirmations and save. Use an authorised test number to complete one OTP-verified registration on the deployed WordPress site. Verify one receipt, the substituted name, Wati acceptance and actual recipient delivery. Retry the same form and confirm no second message. No automatic historical sends should occur.
5. Monitor Recent confirmations and Wati delivery history. If the queue warning appears, check database writes and Cron first; check Wati before manually resending unknown requests. After resolving the recorded issue, an administrator can clear the warning with `wp option delete tlit_cb_whatsapp_queue_error`.

To roll back, turn off confirmations first and save; this cancels pending messages and clears WhatsApp schedules. A request already in flight may still complete. Restore the previous plugin files if needed, retaining the receipt table to preserve send history. Do not delete receipt rows to force retries.

## Validation

See [PRODUCTION-VALIDATION.md](PRODUCTION-VALIDATION.md) for the checks completed on 10 December 2026. Offline tests use mocked HTTP and send no messages:

```sh
php conversation-bridge/tests/whatsapp-settings-test.php
php conversation-bridge/tests/whatsapp-registration-test.php
php conversation-bridge/tests/admin-preview.php --test
php conversation-bridge/tests/whatsapp-wordpress-test.php /isolated/wordpress/wp-load.php
```

The WordPress test must use a disposable localhost database, the current plugin loaded, `WP_HTTP_BLOCK_EXTERNAL=true`, and a synthetic Wati connection configuration. All provider HTTP is intercepted. Never run it against production. Two earlier direct Wati connector tests reached DELIVERED; they verified the approved template and name mapping, not the WordPress runtime credential or production Cron. No additional real messages were sent during this validation.

Reference contracts are in [Wati's template payload guide](https://docs.wati.io/reference/template-message-payload-guide) and [authentication documentation](https://docs.wati.io/reference/authentication).
