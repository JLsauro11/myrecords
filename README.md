# MyRecords — RS8 Employee Records Request Portal

Version 1.0.0 (initial implementation, staging / acceptance testing).

PHP 8.2+ and MySQL 8 / MariaDB 10.4+, no framework or Composer install required. Responsive employee portal, registered Google email matching, HR employee masterlist, manual quarterly records, HR verification/approval, SMTP notification with authenticated release link, request history and audit log.

## Hostinger setup

1. Set up the PHP website at https://myrecords.rs8cert.com; enable SSL and Force HTTPS. Select PHP 8.2+ with PDO MySQL, cURL, OpenSSL and sessions. Deploy main to the website's public_html (the screenshot shows the Git checkout already exists). Use the Hostinger Git deployment control to pull the latest commit if auto-deploy is not enabled.
2. In hPanel Databases / phpMyAdmin, choose the dedicated empty MyRecords database and import database/schema.sql. The SQL creates six application tables and the initial reporting periods. Do not import into an unrelated production database. Q1–Q3 2026 are initially open; Q4 is closed until HR opens it.
3. Copy config.example.php to a NEW file named myrecords-config.php ONE LEVEL ABOVE the website's public_html, not inside it. Edit only this private file, using the exact hPanel database name, user and password (including account prefixes). Set file permissions to 600 if the PHP process can read it. Do not commit, share or expose this file. The app reads dirname(public_html) / myrecords-config.php; check the website-specific home directory, not another site's root.
4. Set the base_url to the actual HTTPS domain (no trailing slash), and set bootstrap_admin_email to the first HR admin's verified Gmail/Workspace address. The initial HR administrator is created on the first authorized staff Google sign-in only while the staff table is empty. Once established, use User Management.
5. In Google Cloud Console create a Web application OAuth client and configure the consent screen. Authorized JavaScript origin: https://myrecords.rs8cert.com. Authorized redirect URI: https://myrecords.rs8cert.com/oauth-callback.php. Put the client ID and secret in the private file. Use openid/email/profile scopes; if the app is in Testing, allow the intended test users. Use authorized published access before employee rollout. Google sign-in is server-side, with state, PKCE, verified email and Google subject binding. Gmail and Google Workspace addresses are accepted; other third-party email addresses are not enabled in v1.
6. Set smtp_host, smtp_port (465 implicit TLS or 587 STARTTLS), smtp_user, smtp_password and mail_from to a real authorized sending mailbox. The default SMTP host is a placeholder for Hostinger email; verify the correct settings for your mailbox. Do not use a personal Google password. Test acceptance and mailbox receipt. No record values are included in email; recipients must sign in with their registered Google account.
7. Open the portal and use HR Administration sign-in with the bootstrap admin Google account. Register a fictional test employee under Manage Employees. Use the matching employee Google account to submit a request, then verify and approve using HR accounts. Verify the email arrives and opens only for the matching employee.
8. Confirm that /.git/config, /database/schema.sql, /app/bootstrap.php, /config.example.php and /docs/requirements.md are denied (403 or 404). If any is accessible, stop deployment and correct web server access rules. Keep the repository private if possible. Never put actual employee records, exports, secrets or configuration into GitHub.

## Workflow
- Employee name and department are pulled from the masterlist. No Employee ID or editable email field. Select year, quarter, six possible requested records, and consent.
- HR processor checks identity and encodes selected values, optionally prefilled from Quarterly Records. HR approver reviews the immutable snapshot and approves and sends. Admin can perform both actions; separate processor/approver accounts are recommended.
- Email change or employee access changes revoke sessions on subsequent requests, return open requests to Processing and clear old verification. The latest email is rechecked before sending. Completed history is preserved under a permanent employee ID. Only Active employees with enabled access and registered email can sign in.
- SMTP acceptance marks Completed, not guaranteed final inbox delivery. A failed or ambiguous SMTP attempt is marked Email Failed; an authorized approver may retry. The email contains only a link and reference number. The release page requires ownership and current verified account; Print / Save as PDF uses the browser, not a server-generated PDF.
- CSV import adds records, with duplicate email rejection and transaction rollback. Export is admin-only. Edit existing employees individually; no mass email-change or hard deletion.

## Acceptance and security checklist
- Check unauthenticated and unmatched accounts cannot request, view records or access HR.
- Check different employees cannot open each other's request ID / release link.
- Test duplicate requests, invalid input, disabled accounts and expired session.
- Verify a pending or approved-but-unsent request returns to Processing when the registered email is changed, and the old account/session cannot access.
- Test roles, request cancellation/rejection, retry on failed SMTP, and successful email acceptance.
- Use test data until HTTPS, OAuth, database, email, backups, access controls and privacy retention policy have been validated. Audit records must be retained under the company's approved privacy policy.
- Take regular encrypted backups; restrict hPanel, database and mailbox access. Plan a separate production security review.

## Local checks
PHP syntax: find . -name '*.php' -not -path './.git/*' -print0 | xargs -0 -n1 php -l
Pure-function smoke checks: php tests/smoke.php

## Deferred
Live Monday.com board mapping/sync, automatic background email retries, bulk updates, separate employee submission/approval emails, configurable retention, formal downloadable PDF generation, and live deployment acceptance tests. The audit log records email attempts; dashboard serves as the request notification queue.
