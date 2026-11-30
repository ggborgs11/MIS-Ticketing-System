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
