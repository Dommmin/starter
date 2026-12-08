# Newsletter Module Implementation Plan

**Goal:** Local subscriber list with double opt-in, article broadcast and optional MailerLite sync.
**Spec:** [design](../specs/2026-12-08-newsletter-module-design.md). Executed in one session.

## Global Constraints

- Schema and permissions exactly as the spec lists them; no new dependency (Http client).
- Signed URLs instead of stored tokens; GET never changes state.
- Public paths under `/newsletter-subscriptions/`, so a CMS page may be called "newsletter".
- Logs, audit entries and queued payloads of broadcasts carry no e-mail address.

## Review Focus

1. Repeated sign-up: one row, no mail flood, same answer.
2. Old confirm link after unsubscribing: stays unsubscribed.
3. Double click on "send": one broadcast.
4. Article unpublished or reader unsubscribed before the worker runs: no mail.
5. Webhook with a wrong or missing signature: nothing changes.

## Tasks

1. Data, permissions, public flow — `tests/Feature/Newsletter/SubscriptionTest.php`.
2. MailerLite sync, webhook, broadcast — `tests/Feature/Newsletter/DeliveryTest.php`.
3. Panel — `tests/Feature/Admin/NewsletterTest.php`.
4. UI, i18n, docs, full checks.
