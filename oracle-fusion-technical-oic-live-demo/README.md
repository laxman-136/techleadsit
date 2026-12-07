# Technical + OIC event

The existing `/oracle-fusion-technical-oic-live-demo/` URL is served from this repository starting with landing pages version 1.7.45. Its exact-match route runs at priority -2, before the legacy independent event plugin at -1. All other routes return untouched. Reverting the include in `techleadsit.php` restores the legacy handler.

The December event is 9 December 2026, 20:00 Asia/Kolkata, with Nageshwar (20+ years). The separate regular batch begins 10 December at 20:00. Zoom meeting: 8125334466, passcode: techleads. No unconfirmed demo end time is supplied.

The owner's explicit scope retains the original brochure and existing Google Sheets registration flow. Keep the standalone `techleadsit-technical-oic-event` plugin installed: its PDF URL remains the download destination, with no replacement or modification. PDF SHA256 before migration: `6bb92c9f4928885a684e6c430e2e39a5da2d8a3006638dff3f772c86f008940b`.

Registration continues through the existing Technical + OIC n8n webhook with receipt validation and the original fields. Shared attribution is collected and included in the payload; no new CRM/Teams handoff or production test lead is introduced by this content update. Existing HCM and other course routes are unchanged. Schedule changes must update HTML (including schema), JavaScript confirmation/countdown and the supplied poster together.

Validation: PHP lint, main mock runtime, offline attribution tests, isolated exact-route GET/HEAD tests, desktop/mobile preview, registration popup and empty-field validation. No fabricated testimonials, review links, placement guarantee or three-day demo promise is added.

Update: brochure buttons now open the owner-provided Google Drive viewer in a new tab directly. The PDF is not modified; registration no longer automatically downloads a brochure. Existing demo registration and Sheets endpoint remain unchanged.

7 December update: both View Brochure buttons require the existing demo registration form again. A valid submission reserves a blank tab, which navigates to the Drive viewer only after a matching successful registration response. Failed submissions close the reserved tab; confirmed registrations receive a fallback link. The n8n endpoint and lead fields are unchanged. Offline tests cover validation, success, failure, mismatched receipts, blocked popups and duplicate submissions.

7 December tracking fix: after the endpoint confirms the matching registration ID, all forms push `form_submitted` for the published GTM `generate_lead` trigger. The payload includes form/intent/course metadata and a receipt-based event ID, without personal answers. Receipt deduplication survives navigation within the session when storage is available; tracking failure cannot block registration or brochure access. Validation and failed/mismatched responses do not emit leads.
