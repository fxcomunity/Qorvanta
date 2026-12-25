-- Hermes Laravel: Create Admin User (Muhammad Rizki Sumantri) in PostgreSQL schema "hermes"
-- Password plaintext: 140306 (bcrypt cost 12)
SET search_path TO hermes;

WITH inserted_user AS (
    INSERT INTO hermes.users (
        name,
        email,
        email_verified_at,
        password,
        role,
        is_active,
        timezone,
        created_at,
        updated_at
    )
    VALUES (
        'Muhammad Rizki Sumantri',
        '19250779@bsi.ac.id',
        NOW(),
        '$2y$12$qq/r.fIC6wroM6qS2zZS8.DHRuOj9LUxMsm8trQQCnKM0lwsEZvBq',
        'admin',
        TRUE,
        'Asia/Jakarta',
        NOW(),
        NOW()
    )
    ON CONFLICT (email) DO UPDATE
        SET name = EXCLUDED.name,
            role = 'admin',
            is_active = TRUE,
            password = EXCLUDED.password,
            updated_at = NOW()
    RETURNING id, name
),
inserted_workspace AS (
    INSERT INTO hermes.workspaces (
        owner_id,
        name,
        slug,
        description,
        settings,
        is_personal,
        is_active,
        created_at,
        updated_at
    )
    SELECT
        u.id,
        u.name || '''s Workspace',
        'admin-muhammad-rizki-sumantri',
        'Admin personal AI Agent workspace.',
        '{"default_max_iterations": 12}'::json,
        TRUE,
        TRUE,
        NOW(),
        NOW()
    FROM inserted_user u
    ON CONFLICT (slug) DO UPDATE
        SET updated_at = NOW()
    RETURNING id, owner_id
)
INSERT INTO hermes.workspace_members (
    workspace_id,
    user_id,
    role,
    created_at,
    updated_at
)
SELECT
    w.id,
    w.owner_id,
    'owner',
    NOW(),
    NOW()
FROM inserted_workspace w
ON CONFLICT (workspace_id, user_id) DO NOTHING;
