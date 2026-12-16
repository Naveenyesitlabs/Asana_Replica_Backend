# Asana Replica Backend API

Laravel 12 REST API only. No frontend application is included.

## Local setup

1. Start MySQL from XAMPP. The API uses the `asana_replica` database.
2. Add your SMTP host, port, username, password, and sender address to the local `.env` file. Do not commit SMTP credentials.
3. Start the API from the project folder:

```powershell
C:\xampp82\php\php.exe artisan serve --host=127.0.0.1 --port=8000
```

## Registration API

`POST /api/v1/auth/register`

Registration and password reset require `.env` to select the `smtp` mailer. Email endpoints are blocked when SMTP is unavailable so verification or reset tokens are not written to logs.

```json
{
  "full_name": "Example User",
  "email": "user@example.com",
  "password": "ExamplePass123!",
  "password_confirmation": "ExamplePass123!"
}
```

Optional fields: `contact_number`, `designation`. The API creates a pending account, stores only a hash of the single-use verification token, and sends the verification link through SMTP. `GET /api/v1/auth/verify-email?token=...` verifies the email and activates the account.

`GET /api/v1/health` reports API and MySQL connection status. Registration refuses to send verification links through Laravel's `log` mailer so raw tokens are not written to application logs.

Login issues a Sanctum Bearer token; Sanctum stores its hash in `personal_access_tokens`. The Sanctum table migration uses UUID user IDs and has already been applied to `asana_replica`. Protected routes can use `auth:sanctum`.

`POST /api/v1/auth/change-password` requires the current Sanctum Bearer token, current password, and a confirmed new password. It revokes other active tokens while keeping the current token valid.

The three Module 1 tables already exist in `asana_replica`. The untouched Laravel scaffold migrations still describe Laravel's default schema; do not run the full `php artisan migrate` until those migrations are replaced with the reviewed Module 1 schema. The Sanctum migration was applied by itself.
