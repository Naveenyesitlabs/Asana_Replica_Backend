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

Optional fields: `contact_number`, `designation`. The API creates a pending account, stores only a hash of the single-use verification token, and sends the verification link through SMTP. `GET /api/v1/auth/verify-email?email_verification_token=...` verifies the email, activates the account, and returns a Sanctum `accessToken`, `user`, and `isProfileVerified: true`. Older `token` query links remain accepted.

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

`GET /api/v1/workspaces/my-workspaces` returns the signed-in user's active workspaces. `POST /api/v1/workspaces/create-workspace` creates a workspace on the Free plan and adds the creator as its Owner. Both require a Sanctum Bearer token. Creation requires `workspace_name` and `workspace_type` (`PERSONAL` or `TEAM`); `description` and image `logo` (JPG, PNG, or WebP, up to 2 MB) are optional. Workspace logos use the existing private media URL and are readable by active workspace members.

`PATCH /api/v1/workspaces/update-workspace` requires `workspace_id` in the request body and lets the active Owner update `workspace_name`, `workspace_type`, `description`, and/or `logo`. Omit unchanged fields; an empty `description` clears it. For a logo upload on PHP 8.2, send multipart `POST` with `_method=PATCH` as shown for profile pictures above.

`GET /api/v1/workspaces/list-workspace-members?workspace_id=...` returns a summary of active members (member ID, name, designation, role, picture) and pending invites. Active members can use it; only the Workspace Owner sees unexpired pending invitation emails. The response includes `can_view_pending_invites` so clients can show the correct view.

`GET /api/v1/workspaces/list-workspace-projects?workspace_id=...` lists active projects in a workspace for an active member. The Workspace Owner sees all active projects; a Workspace Member sees workspace-visible projects, projects they own or explicitly belong to, and team-visible projects for teams they actively belong to once the Teams module tables exist. Archived and deleted projects are excluded. It requires a Sanctum Bearer token. The `projects` and `project_members` tables can be installed with `C:\xampp82\php\php.exe artisan migrate --path=database/migrations/2026_12_18_000001_create_projects_and_project_members_tables.php --force`.

`GET /api/v1/workspaces/get-workspace-member-profile?workspace_member_id=...` returns one active member's full workspace profile, including email, contact number, and join date, only to active members of the same workspace. `POST /api/v1/workspaces/invite-member` accepts `workspace_id` and `email`; only the Workspace Owner can invite. It emails a one-time token and records a pending invitation. Invitations expire after 60 minutes; expired invitations can be sent again. Clicking the email link uses `GET` on the same `/invite-member` path: an existing verified account joins immediately, while an unregistered recipient is sent to the frontend registration page and joins after verifying that email within the invitation's lifetime. Acceptance checks the plan limit and consumes the token.

`DELETE /api/v1/workspaces/remove-workspace-member` takes `workspace_id` and `workspace_member_id` as JSON. Only the Workspace Owner can remove an active Member. The Owner cannot remove their own membership; ownership must be transferred first. Removed members lose workspace access, and the removal is recorded in the activity log.

`POST /api/v1/workspaces/leave-workspace` takes `workspace_id` as JSON. An active Member can leave their own workspace; their membership becomes `LEFT` and workspace access ends. The Owner must transfer ownership before leaving.

API validation errors return a flat `success: false` and `message` response with HTTP 422.

After creating the Module 2 tables, insert or update the Free plan (two active users, including the Owner) with `C:\xampp82\php\php.exe artisan db:seed --class=FreePlanSeeder`. This seeder does not run the unrelated scaffold seeder.
