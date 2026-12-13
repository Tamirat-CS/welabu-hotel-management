<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\UserException;
use App\Repositories\CustomerRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;

/**
 * UserService
 * =========================================================
 * Business logic for user management (Phase 21, audited in 26).
 *
 * Safety rules enforced here:
 *   1. Cannot disable, demote, or delete the last active admin.
 *   2. Cannot demote or disable yourself.
 *   3. Password is required on create; optional on update.
 *   4. Username and email must be unique.
 *
 * All state changes are audited via AuditService::log() AFTER
 * the DB write succeeds, but within the same transaction (when
 * the caller wraps one). Audit failures are best-effort and
 * never block the business operation.
 * =========================================================
 */
final class UserService
{
    private UserRepository $users;
    private RoleRepository $roles;
    private CustomerRepository $customers;
    private Database $db;
    private AuditService $audit;

    public function __construct(
        ?UserRepository $users = null,
        ?RoleRepository $roles = null,
        ?Database $db = null,
        ?AuditService $audit = null,
        ?CustomerRepository $customers = null
    ) {
        $this->db        = $db ?? Database::instance();
        $this->users     = $users ?? new UserRepository($this->db);
        $this->roles     = $roles ?? new RoleRepository($this->db);
        $this->audit     = $audit ?? new AuditService(null, $this->db);
        $this->customers = $customers ?? new CustomerRepository($this->db);
    }

    // -----------------------------------------------------------------
    // Reads
    // -----------------------------------------------------------------

    /**
     * @param array{q?:string,role_id?:int,is_active?:?int} $filters
     * @return array<int,array<string,mixed>>
     */
    public function list(array $filters = []): array
    {
        return $this->users->listFiltered($filters);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        return $this->users->findByIdWithRole($id);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function allRoles(): array
    {
        return $this->db->fetchAll(
            'SELECT id, code, name FROM roles ORDER BY id ASC'
        );
    }

    // -----------------------------------------------------------------
    // Create
    // -----------------------------------------------------------------

    /**
     * @param array<string,mixed> $input
     * @param int                 $actorId
     * @return array{ok:bool,id:int}
     * @throws UserException
     */
    public function create(array $input, int $actorId): array
    {
        $data = $this->sanitize($input, isCreate: true);

        if ($this->isUsernameTakenAnywhere($data['username'])) {
            throw new UserException('duplicate_username');
        }
        if ($data['email'] !== '' && $data['email'] !== null
            && $this->isEmailTakenAnywhere($data['email'])) {
            throw new UserException('duplicate_email');
        }

        $role = $this->roles->findById((int) $data['role_id']);
        if ($role === null) {
            throw new UserException('invalid_role');
        }

        $data['password_hash'] = $this->users->hashPassword($data['password']);
        unset($data['password']);

        $id = (int) $this->users->insert($data);

        $this->audit->log(
            $actorId,
            'users',
            'user.create',
            $id,
            "Created user '{$data['username']}' ({$data['full_name']})"
        );

        return ['ok' => true, 'id' => $id];
    }

    // -----------------------------------------------------------------
    // Update
    // -----------------------------------------------------------------

    /**
     * @param int                 $id
     * @param array<string,mixed> $input
     * @param int                 $actorId
     * @return array{ok:bool,id:int}
     * @throws UserException
     */
    public function update(int $id, array $input, int $actorId): array
    {
        $existing = $this->users->findByIdWithRole($id);
        if ($existing === null) {
            throw new UserException('not_found', $id);
        }

        $data = $this->sanitize($input, isCreate: false);

        if ($this->isUsernameTakenAnywhere($data['username'], exceptStaffId: $id)) {
            throw new UserException('duplicate_username', $id);
        }
        if ($data['email'] !== '' && $data['email'] !== null
            && $this->isEmailTakenAnywhere($data['email'], exceptStaffId: $id)) {
            throw new UserException('duplicate_email', $id);
        }

        $role = $this->roles->findById((int) $data['role_id']);
        if ($role === null) {
            throw new UserException('invalid_role', $id);
        }

        $this->guardNotLastActiveAdmin(
            targetUserId: $id,
            existing: $existing,
            newRoleId: (int) $data['role_id'],
            newActive: (int) $data['is_active']
        );

        $this->guardSelfChange(
            actorId: $actorId,
            existing: $existing,
            newRoleId: (int) $data['role_id'],
            newActive: (int) $data['is_active']
        );

        // Detect which fields changed, for the audit description
        $changed = [];
        foreach (['username', 'full_name', 'email', 'phone', 'role_id', 'preferred_lang', 'is_active'] as $field) {
            $before = $existing[$field] ?? null;
            $after  = $data[$field]    ?? null;
            if ((string) $before !== (string) $after) {
                $changed[] = $field;
            }
        }

        if ($data['password'] === '') {
            unset($data['password']);
        } else {
            $data['password_hash'] = $this->users->hashPassword($data['password']);
            unset($data['password']);
            $changed[] = 'password';
        }

        $this->users->update($id, $data);

        if ($data['username'] !== ($existing['username'] ?? '')
            || (string) ($data['email'] ?? '') !== (string) ($existing['email'] ?? '')
            || in_array('password', $changed, true)
        ) {
            $this->users->invalidatePasswordResetOtps($id);
            $this->users->resetFailedAttempts($id);
        }

        $changedStr = $changed !== [] ? implode(', ', $changed) : 'none';
        $identityNote = ($existing['username'] ?? '') !== $data['username']
            ? "'{$existing['username']}' -> '{$data['username']}'"
            : "'{$data['username']}'";
        if (($existing['full_name'] ?? '') !== $data['full_name']) {
            $identityNote .= " [name: '{$existing['full_name']}' -> '{$data['full_name']}']";
        }
        $this->audit->log(
            $actorId,
            'users',
            'user.update',
            $id,
            "Updated user {$identityNote} (changed: {$changedStr})"
        );

        return ['ok' => true, 'id' => $id];
    }

    // -----------------------------------------------------------------
    // Staff Handover / Role Replacement (when a role taker leaves work)
    // -----------------------------------------------------------------

    /**
     * Hand over an existing role seat to a replacement staff member when
     * the previous role taker leaves work. Updates full name & username
     * (and optionally email, phone, and password), clears lockouts, and
     * invalidates any active OTPs belonging to the departing worker.
     *
     * @param array<string,mixed> $input
     * @return array{ok:bool,id:int}
     * @throws UserException
     */
    public function handover(int $id, array $input, int $actorId): array
    {
        $existing = $this->users->findByIdWithRole($id);
        if ($existing === null) {
            throw new UserException('not_found', $id);
        }

        $clean = $this->validateIdentityFields(
            $input,
            $id,
            requireEmail: false,
            requirePhone: false,
            maxPhoneLen: 20
        );
        $reason     = trim((string) ($input['reason'] ?? ''));
        $reactivate = (int) ($input['reactivate'] ?? 1) === 1;

        if ($this->isUsernameTakenAnywhere($clean['username'], exceptStaffId: $id)) {
            throw new UserException('duplicate_username', $id);
        }
        if ($clean['email'] !== null && $this->isEmailTakenAnywhere($clean['email'], exceptStaffId: $id)) {
            throw new UserException('duplicate_email', $id);
        }

        $updateData = [
            'username'  => $clean['username'],
            'full_name' => $clean['full_name'],
            'email'     => $clean['email'],
            'phone'     => $clean['phone'],
        ];
        if ($reactivate) {
            $updateData['is_active'] = 1;
        }
        if ($clean['password'] !== '') {
            $updateData['password_hash'] = $this->users->hashPassword($clean['password']);
        }

        $this->users->update($id, $updateData);
        $this->users->resetFailedAttempts($id);
        $this->users->invalidatePasswordResetOtps($id);

        $roleName = (string) ($existing['role_name'] ?? $existing['role_code'] ?? 'Staff');
        $desc = "Handover {$roleName}: {$existing['full_name']} (@{$existing['username']}) -> {$clean['full_name']} (@{$clean['username']})";
        if ($reason !== '') {
            $desc .= ' [' . mb_substr($reason, 0, 80) . ']';
        }
        $this->audit->log($actorId, 'users', 'user.handover', $id, $desc);

        return ['ok' => true, 'id' => $id];
    }

    // -----------------------------------------------------------------
    // Overview & Activity Inspection ("see necessary things")
    // -----------------------------------------------------------------

    /**
     * Collect full profile, role permissions, operational stats, audit trail,
     * and recent login attempts for a staff role taker.
     *
     * @return array<string,mixed>|null
     */
    public function overview(int $id): ?array
    {
        $user = $this->users->findByIdWithRole($id);
        if ($user === null) {
            return null;
        }

        $roleCode    = (string) ($user['role_code'] ?? '');
        $roleId      = (int) ($user['role_id'] ?? 0);
        $permissions = [];
        try {
            if ($roleCode === 'admin') {
                $permissions = $this->db->fetchAll(
                    'SELECT code, module, action, description FROM permissions ORDER BY module ASC, action ASC'
                );
            } else {
                $permissions = $this->db->fetchAll(
                    'SELECT p.code, p.module, p.action, p.description
                       FROM permissions p
                       JOIN role_permissions rp ON rp.permission_id = p.id
                      WHERE rp.role_id = ?
                      ORDER BY p.module ASC, p.action ASC',
                    [$roleId]
                );
            }
        } catch (\Throwable) {
            $permissions = [];
        }

        $safeCount = function (string $sql, array $params = []): int {
            try {
                return (int) $this->db->fetchValue($sql, $params, 0);
            } catch (\Throwable) {
                return 0;
            }
        };

        $stats = [
            'reservations_created'   => $safeCount('SELECT COUNT(*) FROM reservations WHERE created_by = ?', [$id]),
            'check_ins'              => $safeCount('SELECT COUNT(*) FROM reservations WHERE checked_in_by = ?', [$id]),
            'check_outs'             => $safeCount('SELECT COUNT(*) FROM reservations WHERE checked_out_by = ?', [$id]),
            'invoices_issued'        => $safeCount('SELECT COUNT(*) FROM invoices WHERE issued_by = ?', [$id]),
            'payments_received'      => $safeCount('SELECT COUNT(*) FROM payments WHERE received_by = ?', [$id]),
            'remote_orders_verified' => $safeCount('SELECT COUNT(*) FROM remote_orders WHERE verified_by = ?', [$id]),
            'audit_actions_total'    => $safeCount('SELECT COUNT(*) FROM audit_logs WHERE user_id = ?', [$id]),
        ];

        $accountChanges = [];
        $userActivity   = [];
        $loginAttempts  = [];
        try {
            $accountChanges = $this->db->fetchAll(
                "SELECT a.id, a.action, a.description, a.ip_address, a.created_at,
                        COALESCE(u.full_name, 'System') AS actor_name,
                        COALESCE(u.username, '')        AS actor_username
                   FROM audit_logs a
                   LEFT JOIN users u ON u.id = a.user_id
                  WHERE a.module = 'users' AND a.record_id = ?
                  ORDER BY a.id DESC
                  LIMIT 20",
                [$id]
            );
            $userActivity = $this->db->fetchAll(
                'SELECT id, action, module, record_id, description, ip_address, created_at
                   FROM audit_logs
                  WHERE user_id = ?
                  ORDER BY id DESC
                  LIMIT 25',
                [$id]
            );
            $loginAttempts = $this->db->fetchAll(
                'SELECT id, username, ip_address, succeeded, attempted_at
                   FROM login_attempts
                  WHERE username = ?
                  ORDER BY id DESC
                  LIMIT 15',
                [(string) ($user['username'] ?? '')]
            );
        } catch (\Throwable) {
            // Optional logs
        }

        return [
            'user'            => $user,
            'permissions'     => $permissions,
            'stats'           => $stats,
            'account_changes' => $accountChanges,
            'user_activity'   => $userActivity,
            'login_attempts'  => $loginAttempts,
        ];
    }

    // -----------------------------------------------------------------
    // Customer Role Taker Administration (System Admin control)
    // -----------------------------------------------------------------

    /**
     * @return array<string,mixed>|null
     */
    public function findCustomer(int $id): ?array
    {
        return $this->customers->findById($id);
    }

    /**
     * Update a registered Customer's name, username, email, phone, status, or password.
     *
     * @param array<string,mixed> $input
     * @return array{ok:bool,id:int}
     * @throws UserException
     */
    public function updateCustomerAccount(int $id, array $input, int $actorId): array
    {
        $existing = $this->customers->findById($id);
        if ($existing === null) {
            throw new UserException('not_found', $id);
        }

        $clean    = $this->validateIdentityFields($input, $id, requireEmail: true, requirePhone: true, maxPhoneLen: 25);
        $lang     = trim((string) ($input['preferred_lang'] ?? 'en'));
        $isActive = (int) ($input['is_active'] ?? 1) === 1 ? 1 : 0;
        if (!in_array($lang, ['en', 'am', 'om'], true)) {
            $lang = 'en';
        }

        if ($this->isUsernameTakenAnywhere($clean['username'], exceptCustomerId: $id)) {
            throw new UserException('duplicate_username', $id);
        }
        if ($clean['email'] !== null && $this->isEmailTakenAnywhere($clean['email'], exceptCustomerId: $id)) {
            throw new UserException('duplicate_email', $id);
        }

        $emailLower = strtolower((string) $clean['email']);
        $update = [
            'username'       => $clean['username'],
            'full_name'      => $clean['full_name'],
            'email'          => $emailLower,
            'phone'          => (string) $clean['phone'],
            'preferred_lang' => $lang,
            'is_active'      => $isActive,
        ];
        if ($clean['password'] !== '') {
            $hash = password_hash($clean['password'], PASSWORD_BCRYPT, ['cost' => 11]);
            if ($hash === false) {
                throw new \RuntimeException('Password hashing failed.');
            }
            $update['password_hash'] = $hash;
        }

        $this->customers->update($id, $update);
        if ($clean['username'] !== ($existing['username'] ?? '')
            || $emailLower !== strtolower((string) ($existing['email'] ?? ''))
            || $clean['password'] !== ''
        ) {
            try {
                $this->customers->invalidateActiveOtps($id);
            } catch (\Throwable) {
            }
        }

        $this->audit->log(
            $actorId,
            'users',
            'user.customer_update',
            $id,
            "Updated customer '{$existing['username']}' -> '{$clean['username']}' ({$clean['full_name']})"
        );

        return ['ok' => true, 'id' => $id];
    }

    /**
     * Validate common identity + optional password fields across staff handover and customer edit.
     *
     * @param array<string,mixed> $input
     * @return array{username:string,full_name:string,email:?string,phone:?string,password:string}
     * @throws UserException
     */
    private function validateIdentityFields(
        array $input,
        int $targetId,
        bool $requireEmail,
        bool $requirePhone,
        int $maxPhoneLen
    ): array {
        $username = trim((string) ($input['username'] ?? ''));
        $fullName = trim((string) ($input['full_name'] ?? ''));
        $email    = trim((string) ($input['email'] ?? ''));
        $phone    = trim((string) ($input['phone'] ?? ''));
        $password = (string) ($input['password'] ?? '');

        $badUsername = $username === '' || strlen($username) < 3 || strlen($username) > 50 || !preg_match('/^[A-Za-z0-9_.-]+$/', $username);
        $badName     = $fullName === '' || mb_strlen($fullName) > 120;
        $badEmail    = ($requireEmail && $email === '') || ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120));
        $badPhone    = ($requirePhone && ($phone === '' || mb_strlen($phone) < 7)) || ($phone !== '' && mb_strlen($phone) > $maxPhoneLen);
        $badPw       = $password !== '' && strlen($password) < 8;

        if ($badUsername || $badName || $badEmail || $badPhone || $badPw) {
            throw new UserException('invalid_input', $targetId);
        }

        return [
            'username'  => $username,
            'full_name' => $fullName,
            'email'     => $email !== '' ? $email : null,
            'phone'     => $phone !== '' ? $phone : null,
            'password'  => $password,
        ];
    }

    /**
     * Enable or disable a customer portal account.
     *
     * @return array{ok:bool,is_active:int}
     * @throws UserException
     */
    public function toggleCustomerActive(int $id, int $actorId): array
    {
        $existing = $this->customers->findById($id);
        if ($existing === null) {
            throw new UserException('not_found', $id);
        }

        $newActive = ((int) ($existing['is_active'] ?? 1) === 1) ? 0 : 1;
        $this->customers->update($id, ['is_active' => $newActive]);

        $verb = $newActive === 1 ? 'Enabled' : 'Disabled';
        $this->audit->log($actorId, 'users', 'user.customer_toggle', $id, "{$verb} customer '{$existing['username']}'");

        return ['ok' => true, 'is_active' => $newActive];
    }

    private function isUsernameTakenAnywhere(string $username, ?int $exceptStaffId = null, ?int $exceptCustomerId = null): bool
    {
        if ($this->users->usernameExists($username, $exceptStaffId)) {
            return true;
        }
        try {
            return $this->customers->usernameExists($username, $exceptCustomerId);
        } catch (\Throwable) {
            return false;
        }
    }

    private function isEmailTakenAnywhere(string $email, ?int $exceptStaffId = null, ?int $exceptCustomerId = null): bool
    {
        if ($this->users->emailExists($email, $exceptStaffId)) {
            return true;
        }
        try {
            return $this->customers->emailExists($email, $exceptCustomerId);
        } catch (\Throwable) {
            return false;
        }
    }

    // -----------------------------------------------------------------
    // Toggle active
    // -----------------------------------------------------------------

    /**
     * @return array{ok:bool,is_active:int}
     * @throws UserException
     */
    public function toggleActive(int $id, int $actorId): array
    {
        $existing = $this->users->findByIdWithRole($id);
        if ($existing === null) {
            throw new UserException('not_found', $id);
        }

        $newActive = ((int) $existing['is_active'] === 1) ? 0 : 1;

        $this->guardNotLastActiveAdmin(
            targetUserId: $id,
            existing: $existing,
            newRoleId: (int) $existing['role_id'],
            newActive: $newActive
        );

        $this->guardSelfChange(
            actorId: $actorId,
            existing: $existing,
            newRoleId: (int) $existing['role_id'],
            newActive: $newActive
        );

        $this->users->update($id, ['is_active' => $newActive]);

        $verb = $newActive === 1 ? 'Enabled' : 'Disabled';
        $this->audit->log(
            $actorId,
            'users',
            'user.toggle',
            $id,
            "{$verb} user '{$existing['username']}'"
        );

        return ['ok' => true, 'is_active' => $newActive];
    }

    // -----------------------------------------------------------------
    // Delete (soft)
    // -----------------------------------------------------------------

    /**
     * @throws UserException
     */
    public function delete(int $id, int $actorId): array
    {
        $existing = $this->users->findByIdWithRole($id);
        if ($existing === null) {
            throw new UserException('not_found', $id);
        }

        $this->guardNotLastActiveAdmin(
            targetUserId: $id,
            existing: $existing,
            newRoleId: 0,
            newActive: 0
        );

        $this->users->delete($id);

        $this->audit->log(
            $actorId,
            'users',
            'user.delete',
            $id,
            "Deleted user '{$existing['username']}' ({$existing['full_name']})"
        );

        return ['ok' => true, 'id' => $id];
    }

    // -----------------------------------------------------------------
    // Guards
    // -----------------------------------------------------------------

    private function guardNotLastActiveAdmin(
        int $targetUserId,
        array $existing,
        int $newRoleId,
        int $newActive
    ): void {
        $wasActiveAdmin = ((string) ($existing['role_code'] ?? '') === 'admin')
                       && ((int) $existing['is_active'] === 1);

        if (!$wasActiveAdmin) {
            return;
        }

        $newRoleCode = 'admin';
        if ($newRoleId > 0) {
            $role = $this->roles->findById($newRoleId);
            $newRoleCode = (string) ($role['code'] ?? '');
        }
        $willBeActiveAdmin = ($newRoleCode === 'admin') && ($newActive === 1);

        if ($willBeActiveAdmin) {
            return;
        }

        if ($this->users->isLastActiveAdmin($targetUserId)) {
            throw new UserException('last_admin', $targetUserId);
        }
    }

    private function guardSelfChange(
        int $actorId,
        array $existing,
        int $newRoleId,
        int $newActive
    ): void {
        if ($actorId <= 0 || $actorId !== (int) $existing['id']) {
            return;
        }

        if ($newActive === 0) {
            throw new UserException('self_disable', $actorId);
        }

        if ($newRoleId > 0 && $newRoleId !== (int) $existing['role_id']) {
            throw new UserException('self_demote', $actorId);
        }
    }

    // -----------------------------------------------------------------
    // Input sanitization
    // -----------------------------------------------------------------

    /**
     * @return array<string,mixed>
     */
    private function sanitize(array $input, bool $isCreate): array
    {
        $username = trim((string) ($input['username'] ?? ''));
        $fullName = trim((string) ($input['full_name'] ?? ''));
        $email    = trim((string) ($input['email'] ?? ''));
        $phone    = trim((string) ($input['phone'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $roleId   = (int) ($input['role_id'] ?? 0);
        $lang     = trim((string) ($input['preferred_lang'] ?? 'en'));
        $isActive = (int) ($input['is_active'] ?? 1) === 1 ? 1 : 0;

        $errors = [];

        if ($username === '' || strlen($username) < 3 || strlen($username) > 50 || !preg_match('/^[A-Za-z0-9_.-]+$/', $username)) {
            $errors['username'] = true;
        }
        if ($fullName === '' || strlen($fullName) > 120) {
            $errors['full_name'] = true;
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = true;
        }
        if ($phone !== '' && strlen($phone) > 20) {
            $errors['phone'] = true;
        }
        if ($roleId <= 0) {
            $errors['role_id'] = true;
        }
        if (!in_array($lang, ['en', 'am', 'om'], true)) {
            $lang = 'en';
        }

        if ($isCreate) {
            if (strlen($password) < 8) {
                $errors['password'] = true;
            }
        } else {
            if ($password !== '' && strlen($password) < 8) {
                $errors['password'] = true;
            }
        }

        if ($errors !== []) {
            $reason = isset($errors['role_id']) ? 'invalid_role' : 'invalid_input';
            throw new UserException($reason);
        }

        return [
            'username'       => $username,
            'full_name'      => $fullName,
            'email'          => $email !== '' ? $email : null,
            'phone'          => $phone !== '' ? $phone : null,
            'password'       => $password,
            'role_id'        => $roleId,
            'preferred_lang' => $lang,
            'is_active'      => $isActive,
        ];
    }
}
