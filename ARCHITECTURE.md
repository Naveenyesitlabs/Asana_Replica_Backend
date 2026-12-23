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
routes/team.php                   Versioned team routes
config/account.php                Account action-token and session expiry
```

`AuthService` handles registration, login, and email verification. `POST /api/v1/auth/register` validates input, creates a pending Standard User, applies default preferences, stores a hashed verification token, sends the email through SMTP, and records `REGISTERED` through the shared activity logger. Verification activates the account, clears the one-time token, and records `EMAIL_VERIFIED`.

`POST /api/v1/auth/login` accepts active, email-verified accounts, checks the stored password hash, and issues a 24-hour Laravel Sanctum personal access token. Sanctum stores only its SHA-256 hash in `personal_access_tokens`. Login attempts are limited to five per minute; protected API routes can use Laravel's `auth:sanctum` middleware.

`POST /api/v1/auth/forgot-password` sends a one-time reset token by email without revealing whether an account exists. `POST /api/v1/auth/reset-password` validates and consumes that token, updates the password hash, revokes Sanctum tokens, and ends any older `user_sessions` records.

`POST /api/v1/auth/change-password` requires a Sanctum Bearer token and the current password. It updates the password hash and revokes other tokens while keeping the current token active.

Sanctum tokens determine active API sessions. Login records a matching hash in `user_sessions`; logout ends the history record and deletes the current token. Account deactivation requires the current password, blocks active Workspace Owners until ownership is transferred, ends memberships, and revokes all tokens.

Email changes require a one-time verification link sent to the new address. The old email stays active until verification succeeds. Verification clears the action token and revokes active sessions.

`GET /api/v1/auth/get-profile` uses the Sanctum Bearer token to return only the authenticated user's profile fields and preferences, including a URL for any profile picture. The common `GET /api/v1/media?key=...` endpoint streams current profile pictures and workspace logos without a bearer token, so browsers can display them directly. It checks each key against its database record. `PATCH /api/v1/auth/update-profile` updates the name, contact number, designation, or profile picture, and starts verified email change when `email` is supplied with a different value.

`PATCH /api/v1/auth/preferences` updates account and notification preferences. Partial updates preserve preference values that were not sent.

Module 2 begins with `GET /api/v1/workspaces/my-workspaces` and `POST /api/v1/workspaces/create-workspace`. Workspace creation stores the workspace and Owner membership in one transaction, assigns the latest Free plan version, and records `WORKSPACE_CREATED` in the common activity log. The shared media endpoint serves its current logo by storage key.
`PATCH /api/v1/workspaces/update-workspace` accepts `workspace_id` in the request body and updates the name, description, or logo for the active Owner. The service checks ownership inside the write transaction and removes superseded logo files after commit.
`GET /api/v1/workspaces/list-workspace-members` reads active membership before returning member details. Pending invitation addresses are included only for the Workspace Owner. Its current profile picture URLs can load directly in a browser.
`GET /api/v1/workspaces/list-workspace-projects` uses the Module 4 `projects` table and checks active workspace membership plus project visibility before returning active projects. The early project migration also creates `project_members` for private access; team access is applied when Module 3's `team_members` table is present.
`GET /api/v1/workspaces/get-workspace-member-profile` checks that requester and target have active membership in the same workspace, then returns contact details for that member. `POST /api/v1/workspaces/invite-member` locks the workspace, checks ownership and the plan limit including unexpired pending invites, stores a hashed invitation token, and sends SMTP mail. The email's one-time `GET /api/v1/workspaces/invite-member` link activates a matching existing verified user; an unregistered recipient is redirected to registration, and email verification activates any still-valid invitation for that address. Both activation paths recheck the 60-minute expiry and plan limit. Older pending rows are expired during the next invite attempt so the same address can be invited again. Failed mail delivery rolls back the invite; raw tokens are never returned by the API.
`DELETE /api/v1/workspaces/remove-workspace-member` locks the Owner and target membership in one transaction, changes an active Member to `REMOVED`, records who removed them, and logs the action. The active Owner cannot be removed.
`POST /api/v1/workspaces/leave-workspace` changes the signed-in Member's active membership to `LEFT` in one transaction and logs `MEMBER_LEFT`. The Workspace Owner is blocked until ownership is transferred.

Module 3 uses `TeamController`, `TeamService`, and the `Team` model. `GET /api/v1/teams/list-teams` requires active workspace membership; `POST /api/v1/teams/create-team` requires the Workspace Owner role, enforces unique names per workspace, and logs `TEAM_CREATED` through the shared activity logger.
`GET /api/v1/teams/get-team-details` checks active membership in the team's workspace and counts active team members who still belong to that workspace.
`PATCH /api/v1/teams/update-team` locks the team and checks the active Workspace Owner before saving changed details. The unique team name constraint applies within the workspace, and material updates are recorded as `TEAM_UPDATED`.
`GET /api/v1/teams/list-team-members` reads only active team memberships whose users still have active workspace access. `POST /api/v1/teams/add-team-member` locks the team and membership rows, checks the Owner role and target account, then inserts or reactivates the composite team membership and records `TEAM_MEMBER_ADDED`.

Passwords are hashed by Laravel's model cast. Raw passwords and reset tokens are excluded from API responses and audit details. Timestamps use UTC. The three Module 1 tables remain; Sanctum adds `personal_access_tokens`, with a UUID morph key for the existing UUID user IDs.
