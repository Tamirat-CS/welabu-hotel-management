-- Phase 21 — User & Role Management permissions
-- Idempotent: safe to re-run.
INSERT IGNORE INTO permissions (code, module, action, description) VALUES
  ('roles.view',   'roles', 'view',   'View roles and permission matrix'),
  ('roles.manage', 'roles', 'manage', 'Edit role permission assignments');

-- Grant to admin so the RBAC model stays consistent.
-- (admin bypasses RBAC anyway, but this makes the permission map truthful.)
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
  FROM roles r, permissions p
 WHERE r.code = 'admin'
   AND p.code IN ('roles.view', 'roles.manage');
