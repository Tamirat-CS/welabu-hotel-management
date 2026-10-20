-- Phase 22 — Housekeeping inspection permission
-- Idempotent: safe to re-run.
INSERT IGNORE INTO permissions (code, module, action, description) VALUES
  ('housekeeping.inspect', 'housekeeping', 'inspect', 'Approve or reject cleaned rooms');

-- Grant to admin and manager so inspection has an owner from day one.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
  FROM roles r, permissions p
 WHERE r.code IN ('admin', 'manager')
   AND p.code = 'housekeeping.inspect';
