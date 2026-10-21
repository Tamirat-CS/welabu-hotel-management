<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\UserException;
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
    private Database $db;
    private AuditService $audit;

    public function __construct(
        ?UserRepository $users = null,
        ?RoleRepository $roles = null,
        ?Database $db = null,
        ?AuditService $audit = null
    ) {
        $this->db    = $db ?? Database::instance();
        $this->users = $users ?? new UserRepository($this->db);
        $this->roles = $roles ?? new RoleRepository($this->db);
        $this->audit = $audit ?? new AuditService(null, $this->db);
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

        if ($this->users->usernameExists($data['username'])) {
            throw new UserException('duplicate_username');
        }
        if ($data['email'] !== '' && $data['email'] !== null
            && $this->users->emailExists($data['email'])) {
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

        if ($this->users->usernameExists($data['username'], $id)) {
            throw new UserException('duplicate_username', $id);
        }
        if ($data['email'] !== '' && $data['email'] !== null
            && $this->users->emailExists($data['email'], $id)) {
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

        $changedStr = $changed !== [] ? implode(', ', $changed) : 'none';
        $this->audit->log(
            $actorId,
            'users',
            'user.update',
            $id,
            "Updated user '{$data['username']}' (changed: {$changedStr})"
        );

        return ['ok' => true, 'id' => $id];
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

        if ($username === '' || strlen($username) < 3 || strlen($username) > 50) {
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
