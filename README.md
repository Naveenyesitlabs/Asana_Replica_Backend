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

Auth routes are in `routes/auth.php`; `routes/api.php` contains non-Auth API routes such as health checks.

`GET /api/v1/auth/get-profile` returns the authenticated user's profile and preferences with a `profile_picture_url`. That URL uses the common, Sanctum-protected `GET /api/v1/media?key=...` endpoint. `PATCH /api/v1/auth/update-profile` updates profile fields and optionally accepts a private image upload. Email changes require verification.

`PATCH /api/v1/auth/preferences` updates account preferences (`language`, `timezone`, `date_format`) and notification preferences (`in_app` and `email` toggles for assignments, mentions, invitations, and due dates). Send only the settings being changed; omitted settings keep their existing values.

For multipart profile updates on PHP 8.2, send the form as `POST` and include `_method=PATCH`; PHP parses multipart uploads for `POST`, then Laravel applies the method override:

```powershell
curl.exe --request POST "http://127.0.0.1:8000/api/v1/auth/update-profile" `
  --header "Accept: application/json" `
  --header "Authorization: Bearer PASTE_FULL_SANCTUM_TOKEN_HERE" `
  --form "_method=PATCH" `
  --form "full_name=Updated Name" `
  --form "contact_number=9876543210" `
  --form "designation=Developer" `
  --form "profile_picture=@C:\path\to\profile.jpg"
```

The three Module 1 tables already exist in `asana_replica`. The untouched Laravel scaffold migrations still describe Laravel's default schema; do not run the full `php artisan migrate` until those migrations are replaced with the reviewed Module 1 schema. The Sanctum migration was applied by itself.
