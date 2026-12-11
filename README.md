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

## Browser desktop notifications (no email / no SMTP)
Browser push is optional and requires HTTPS (or localhost), browser permission, Composer dependencies, a service worker and VAPID keys.

1. Run `composer install` in the project folder.
2. Run `database/migrations/002_browser_push_notifications.sql` once.
3. Generate VAPID keys with:
   ```bash
   php -r "require 'vendor/autoload.php'; print_r(\\Minishlink\\WebPush\\VAPID::createVapidKeys());"
   ```
4. In your private `config/config.php`, add a `web_push` section with `enabled` set to `true`, your generated `public_key` and `private_key`, and a real `mailto:` subject. Never commit or share the private key.
5. Log in on each browser/device and click **Enable desktop notifications**. Each user must enable it separately. Browser and OS notification permission must be allowed.

There is no SMTP or email notification code in this project. In-app notification history remains available even when desktop push is disabled.

## Notifications
In-app notifications are generated for the Department Head on new department tickets, for the requester on each approval/rejection, for the next approval role when a ticket advances, and for IT/requester when IT updates or closes a ticket. The notification bell shows unread count; notifications are stored in MySQL.

## Roles
`end_user`, `department_head`, `admin`, `final_approval`, `it`, `superuser`.

## Security notes
- Passwords use PHP password_hash/password_verify.
- Database access uses PDO prepared statements.
- Session IDs are regenerated on login; forms use CSRF tokens.
- New registrations cannot self-select privileged roles.
- Configure HTTPS before production use. Back up the database and restrict access to setup.php.
- Email delivery is not configured; notifications are in-app. SMTP can be added separately.

## Workflow
New → Department Head → Admin → Final Approval → IT → Closed. If IT needs a part or replacement, IT submits a request linked to the original ticket. Admin reviews it, then Final Approval authorizes it. After fulfilment is recorded, the ticket returns to IT for installation, testing and closure. Rejections return the request to IT with recorded remarks.


## Parts / replacement workflow
- IT can submit a parts or equipment replacement request from an eligible ticket, including item, specification, quantity, reason, estimated costs and recommendation.
- The original ticket is put on hold and routed to Admin, then Final Approval.
- Rejections return the ticket to IT with required remarks; the ticket remains open.
- Once Final Approval approves, Admin records fulfilment / receipt details. The ticket then returns to IT for installation, testing and closure.
- For an existing installation, run `database/migrations/001_parts_replacement_workflow.sql` once before using the updated application. New installations can import the updated `database/schema.sql`.

## Department management
- Superusers can add departments, rename existing departments, and view department user and ticket totals from **Departments** in the navigation.
- Superusers can assign an active End User or existing Department Head as a department's Department Head. Assigning a person moves their account to the selected department and gives them the `department_head` role.
- A department cannot be deleted while users or tickets are assigned to it. Reassign those records first.
- Existing installations need no schema migration for Department Management; it uses the existing `departments`, `users`, and `tickets` tables.
