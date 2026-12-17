# Laravel API backend

The project follows Laravel's folder conventions and keeps authentication controller actions in one `AuthController` and authentication workflows in one `AuthService`.

```text
app/
  Http/Controllers/               AuthController, MediaController, base Controller, and health endpoint
  Http/Requests/Auth/             Registration, login, verification, and reset validation
  Models/                         User, UserSession, and ActivityLog
  Notifications/                  Account verification and password reset emails
  Providers/AppServiceProvider.php
  Services/AuthService.php         Registration, login, verification, and password reset workflows
  Services/Common/                Shared token, activity-log, and media URL services
routes/api.php                    Non-Auth API routes, including health
routes/auth.php                   Versioned authentication routes
routes/workspace.php              Versioned workspace routes
config/account.php                Account action-token and session expiry
```

`AuthService` handles registration, login, and email verification. `POST /api/v1/auth/register` validates input, creates a pending Standard User, applies default preferences, stores a hashed verification token, sends the email through SMTP, and records `REGISTERED` through the shared activity logger. Verification activates the account, clears the one-time token, and records `EMAIL_VERIFIED`.

`POST /api/v1/auth/login` accepts active, email-verified accounts, checks the stored password hash, and issues a 24-hour Laravel Sanctum personal access token. Sanctum stores only its SHA-256 hash in `personal_access_tokens`. Login attempts are limited to five per minute; protected API routes can use Laravel's `auth:sanctum` middleware.

`POST /api/v1/auth/forgot-password` sends a one-time reset token by email without revealing whether an account exists. `POST /api/v1/auth/reset-password` validates and consumes that token, updates the password hash, revokes Sanctum tokens, and ends any older `user_sessions` records.

`POST /api/v1/auth/change-password` requires a Sanctum Bearer token and the current password. It updates the password hash and revokes other tokens while keeping the current token active.

Sanctum tokens determine active API sessions. Login records a matching hash in `user_sessions`; logout ends the history record and deletes the current token. Account deactivation requires the current password, blocks active Workspace Owners until ownership is transferred, ends memberships, and revokes all tokens.

Email changes require a one-time verification link sent to the new address. The old email stays active until verification succeeds. Verification clears the action token and revokes active sessions.

`GET /api/v1/auth/get-profile` uses the Sanctum Bearer token to return only the authenticated user's profile fields and preferences, including a URL for any profile picture. The common `GET /api/v1/media?key=...` endpoint streams authorized private media. `PATCH /api/v1/auth/update-profile` updates the name, contact number, designation, or private profile picture, and starts verified email change when `email` is supplied with a different value.

`PATCH /api/v1/auth/preferences` updates account and notification preferences. Partial updates preserve preference values that were not sent.

Module 2 begins with `GET /api/v1/workspaces/my-workspaces` and `POST /api/v1/workspaces/create-workspace`. Workspace creation stores the workspace and Owner membership in one transaction, assigns the latest Free plan version, and records `WORKSPACE_CREATED` in the common activity log. The shared media endpoint also authorizes workspace logo reads for active members.

Passwords are hashed by Laravel's model cast. Raw passwords and reset tokens are excluded from API responses and audit details. Timestamps use UTC. The three Module 1 tables remain; Sanctum adds `personal_access_tokens`, with a UUID morph key for the existing UUID user IDs.
