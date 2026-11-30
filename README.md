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
