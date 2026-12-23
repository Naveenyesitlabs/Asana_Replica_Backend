-- Run in the selected database after its users table exists.
-- users.user_id must be CHAR(36) CHARACTER SET ascii COLLATE ascii_bin.

CREATE TABLE IF NOT EXISTS plan_versions (
    plan_version_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    plan_code VARCHAR(40) NOT NULL,
    version_number INT UNSIGNED NOT NULL,
    max_active_users INT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    PRIMARY KEY (plan_version_id),
    UNIQUE KEY uq_plan_code_version (plan_code, version_number),
    CONSTRAINT chk_plan_version CHECK (version_number > 0),
    CONSTRAINT chk_plan_member_limit CHECK (max_active_users > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS workspaces (
    workspace_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    workspace_name VARCHAR(150) NOT NULL,
    workspace_type VARCHAR(20) NOT NULL DEFAULT 'TEAM',
    description TEXT NULL,
    logo_storage_key TEXT NULL,
    created_by_user_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    plan_version_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME(6) NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    PRIMARY KEY (workspace_id),
    KEY idx_workspaces_creator (created_by_user_id),
    KEY idx_workspaces_plan (plan_version_id),
    CONSTRAINT fk_workspaces_creator
        FOREIGN KEY (created_by_user_id) REFERENCES users (user_id),
    CONSTRAINT fk_workspaces_plan
        FOREIGN KEY (plan_version_id) REFERENCES plan_versions (plan_version_id),
    CONSTRAINT chk_workspace_type
        CHECK (workspace_type IN ('PERSONAL', 'TEAM'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS workspace_members (
    workspace_member_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    workspace_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    invited_email VARCHAR(254) NOT NULL,
    member_status VARCHAR(20) NOT NULL,
    workspace_role VARCHAR(30) NOT NULL,
    invitation_token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    invited_by_user_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    invited_at DATETIME(6) NULL,
    invitation_expires_at DATETIME(6) NULL,
    responded_at DATETIME(6) NULL,
    joined_at DATETIME(6) NULL,
    removed_at DATETIME(6) NULL,
    removed_by_user_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    created_at DATETIME(6) NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    active_user_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin
        GENERATED ALWAYS AS (
            CASE WHEN member_status = 'ACTIVE' THEN RTRIM(user_id) ELSE NULL END
        ) STORED,
    pending_invited_email VARCHAR(254)
        GENERATED ALWAYS AS (
            CASE WHEN member_status = 'INVITED' THEN invited_email ELSE NULL END
        ) STORED,
    active_owner_workspace_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin
        GENERATED ALWAYS AS (
            CASE
                WHEN member_status = 'ACTIVE' AND workspace_role = 'WORKSPACE_OWNER'
                THEN RTRIM(workspace_id)
                ELSE NULL
            END
        ) STORED,
    PRIMARY KEY (workspace_member_id),
    UNIQUE KEY uq_active_workspace_member (workspace_id, active_user_id),
    UNIQUE KEY uq_pending_workspace_invite (workspace_id, pending_invited_email),
    UNIQUE KEY uq_active_workspace_owner (active_owner_workspace_id),
    UNIQUE KEY uq_invitation_token (invitation_token_hash),
    KEY idx_workspace_member_status (workspace_id, member_status),
    KEY idx_member_user_status (user_id, member_status),
    KEY idx_member_invited_email (invited_email, member_status),
    KEY idx_member_inviter (invited_by_user_id),
    KEY idx_member_remover (removed_by_user_id),
    CONSTRAINT fk_members_workspace
        FOREIGN KEY (workspace_id) REFERENCES workspaces (workspace_id),
    CONSTRAINT fk_members_user
        FOREIGN KEY (user_id) REFERENCES users (user_id),
    CONSTRAINT fk_members_inviter
        FOREIGN KEY (invited_by_user_id) REFERENCES users (user_id),
    CONSTRAINT fk_members_remover
        FOREIGN KEY (removed_by_user_id) REFERENCES users (user_id),
    CONSTRAINT chk_member_status
        CHECK (member_status IN (
            'INVITED', 'ACTIVE', 'REJECTED', 'EXPIRED',
            'REVOKED', 'REMOVED', 'LEFT'
        )),
    CONSTRAINT chk_workspace_role
        CHECK (workspace_role IN ('WORKSPACE_OWNER', 'WORKSPACE_MEMBER')),
    CONSTRAINT chk_active_member_user
        CHECK (
            member_status <> 'ACTIVE'
            OR (user_id IS NOT NULL AND joined_at IS NOT NULL)
        ),
    CONSTRAINT chk_pending_invite
        CHECK (
            member_status <> 'INVITED'
            OR (
                user_id IS NULL
                AND invited_by_user_id IS NOT NULL
                AND invited_at IS NOT NULL
                AND invitation_expires_at IS NOT NULL
                AND invitation_token_hash IS NOT NULL
            )
        )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO plan_versions (
    plan_version_id, plan_code, version_number,
    max_active_users, created_at, updated_at
)
SELECT UUID(), 'FREE', 1, 2, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6)
WHERE NOT EXISTS (
    SELECT 1 FROM plan_versions
    WHERE plan_code = 'FREE' AND version_number = 1
);
