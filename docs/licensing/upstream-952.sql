-- Copyright (C) 2026 lowtower
-- SPDX-License-Identifier: AGPL-3.0-only
-- See LICENSES/AGPL-3.0-only.txt. This query is provided without warranty.
-- Run in the ClickHouse SQL Playground, independently of the application.
SELECT
    created_at,
    repo_name,
    actor_login,
    event_type,
    title,
    comment_id,
    body
FROM git.github_events
WHERE event_type IN ('IssuesEvent', 'IssueCommentEvent')
    AND repo_name IN ('Runalyze/Runalyze', 'runalyze/runalyze', 'Runalyze/runalyze', 'laufhannes/Runalyze')
    AND number = 952
ORDER BY created_at, comment_id;
