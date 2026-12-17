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

Emails include links for both `FRONTEND_LOCAL_URL` and `FRONTEND_DEPLOYED_URL`. Registration and email changes open `/email-verification` with a `token` and `flow` query parameter. Password resets open `/reset-password` with `email` and `token` query parameters. The frontend must read these values and call the corresponding API to finish the action.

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

`POST /api/v1/auth/logout` revokes the current Bearer token. `GET /api/v1/auth/my-sessions` lists active tokens. New logins also create a `user_sessions` history row. `POST /api/v1/auth/deactivate-account` requires `current_password`, removes active workspace memberships, and revokes every token. Workspace Owners must transfer ownership first.

`PATCH /api/v1/auth/update-profile` accepts an optional `email` alongside the other profile fields. A changed email sends a one-time link to the new address. `GET /api/v1/auth/verify-email-change?token=...` applies that email only after verification and revokes all existing tokens.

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
  --form "email=newemail@example.com" `
  --form "profile_picture=@C:\path\to\profile.jpg"
```

The three Module 1 tables already exist in `asana_replica`. The untouched Laravel scaffold migrations still describe Laravel's default schema; do not run the full `php artisan migrate` until those migrations are replaced with the reviewed Module 1 schema. The Sanctum migration was applied by itself.

## Workspace APIs

`GET /api/v1/workspaces/my-workspaces` returns the signed-in user's active workspaces. `POST /api/v1/workspaces/create-workspace` creates a workspace on the Free plan and adds the creator as its Owner. Both require a Sanctum Bearer token. Creation accepts `workspace_name`, optional `description`, and optional image `logo` (JPG, PNG, or WebP, up to 2 MB). Workspace logos use the existing private media URL and are readable by active workspace members.

After creating the Module 2 tables, insert the agreed Free plan (five active users, including the Owner) with `C:\xampp82\php\php.exe artisan db:seed --class=FreePlanSeeder`. This seeder does not run the unrelated scaffold seeder.
