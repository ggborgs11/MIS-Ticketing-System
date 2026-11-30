# MIS Ticketing System (PHP + MySQL)

A role-based ticket approval workflow for Department Head → Admin → Final Approval → IT, with in-app notifications, ticket history and printable reports.

## Requirements
- PHP 8.1+ (PDO MySQL extension)
- MySQL 5.7+ / MariaDB 10.4+
- Apache or Nginx with PHP support

## Installation
1. Create a MySQL database and import `database/schema.sql`.
2. Copy `config/config.example.php` to `config/config.php` and enter database credentials. Keep config.php private; it is git-ignored.
3. Upload the project to a PHP-enabled web host. Point the web root to this project folder (or preferably configure the web server to serve only this folder and deny access to config/database files).
4. Visit `/setup.php` once to create the first Superuser. Delete or rename `setup.php` immediately after successful setup.
5. Register users. All self-registered accounts are End Users. A Superuser assigns departments and privileged roles from User Management.

## Notifications
In-app notifications are generated for the next responsible role and ticket requester. Optional email notifications are sent through the configured cPanel SMTP mailbox when a notified user has a valid email address. Email delivery failure is logged and does not stop in-app notification creation.

### cPanel Email / SMTP setup
1. Create a mailbox in cPanel → Email Accounts (for example, `mis-notifications@yourdomain.com`).
2. Open cPanel → Email Accounts → Connect Devices / Set Up Mail Client and copy the recommended outgoing SMTP hostname and security settings for that mailbox. Common settings are port 465 with SSL or port 587 with STARTTLS; use the values shown by your hosting provider.
3. Install the PHPMailer dependency from the project folder using Composer: `composer install --no-dev`. This creates the `vendor/` directory. If Composer is unavailable in cPanel, run Composer on a PHP 8.1+ computer and upload the generated `vendor/` directory.
4. Copy `config/config.example.php` to `config/config.php` if you have not already done so. Preserve your existing database settings, then set `app_url` to the public URL of this installation and fill in the `smtp` settings. Set `enabled` to `true` only after checking the SMTP details. The SMTP password belongs only in the private `config/config.php`, never in GitHub.
5. Every user who should receive email must have a valid email address saved in User Management. New registrations and initial Superuser setup now request an email address. Existing users' email values remain blank until a Superuser fills them in.
6. Submit a test ticket and verify that the Department Head receives the email. Then test each approval stage. Check the hosting error log if SMTP delivery fails.

The system emails the next approval role when a ticket is created or advances, and sends status emails to the requester. Parts/replacement requests use the same notification helper. In-app notifications continue to work even if SMTP is disabled or unavailable.

## Roles
`end_user`, `department_head`, `admin`, `final_approval`, `it`, `superuser`.

## Security notes
- Passwords use PHP password_hash/password_verify.
- Database access uses PDO prepared statements.
- Session IDs are regenerated on login; forms use CSRF tokens.
- New registrations cannot self-select privileged roles.
- Configure HTTPS before production use. Back up the database and restrict access to setup.php.
- SMTP credentials must be kept in the server-only `config/config.php`; do not commit this file or the `vendor/` directory to GitHub.

## Workflow
New → Department Head → Admin → Final Approval → IT → Closed. If IT needs a part or replacement, IT submits a request linked to the original ticket. Admin reviews it, then Final Approval authorizes it. After fulfilment is recorded, the ticket returns to IT for installation, testing and closure. Rejections return the request to IT with recorded remarks.


## Parts / replacement workflow
- IT can submit a parts or equipment replacement request from an eligible ticket, including item, specification, quantity, reason, estimated costs and recommendation.
- The original ticket is put on hold and routed to Admin, then Final Approval.
- Rejections return the ticket to IT with required remarks; the ticket remains open.
- Once Final Approval approves, Admin records fulfilment / receipt details. The ticket then returns to IT for installation, testing and closure.
- For an existing installation, run `database/migrations/001_parts_replacement_workflow.sql` if it has not already been applied, then run `database/migrations/002_email_notifications.sql` once to add the nullable user email column. These migrations preserve existing users and tickets. New installations can import the updated `database/schema.sql`.

## Free browser push notifications (no email required)
Browser push alerts use the Web Push API, a service worker and VAPID. There is no per-notification provider fee. Browser/OS permission is required, and the website must be served over HTTPS. Delivery depends on the browser, operating system and network; users should allow notifications for this site.

1. Install dependencies in the project directory: `composer install --no-dev`. This installs PHPMailer (if used) and Minishlink Web Push.
2. Generate a VAPID key pair once on a trusted PHP 8.1+ computer with Composer installed: `vendor/bin/web-push generate:vapid`. Keep the private key secret and copy the public/private values into the server-only `config/config.php` under `web_push`. Set `enabled` to `true`. Set `subject` to a monitored contact URI such as `mailto:it@yourdomain.com`.
3. For an existing database, run `database/migrations/003_browser_push_notifications.sql` once. New installations get the table from `database/schema.sql`.
4. Upload `service-worker.js` and `assets/push-notifications.js` with the application files. The service worker must be reachable at the application subfolder root (for example `https://example.com/ticketing/service-worker.js`).
5. Sign in on each employee's computer using Chrome or Edge, then click **Enable desktop notifications** and allow the browser permission. Each user must enable notifications separately on each browser/device they use.
6. Test by creating a ticket. The Department Head's subscribed computer should receive the alert. Test each approval transition and the parts workflow.

Subscriptions are tied to the signed-in user. When the user signs out, the browser subscription remains registered to that user on that computer; sign out does not automatically transfer it to another user. A user can disable notifications from the browser's site settings. Push messages are sent only to subscribed users who receive the existing in-app notification event.

VAPID private keys must never be committed to GitHub. Browser push is independent of SMTP; you can leave email disabled. Delivery is best-effort and is not a substitute for users checking their ticket queues.
