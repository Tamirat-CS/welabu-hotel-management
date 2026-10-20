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
 * Business logic for user management (Phase 21).
 *
 * Safety rules enforced here (not in the repository):
 *   1. Cannot disable, demote, or delete the last active admin.
 *   2. Cannot demote or disable yourself.
 *   3. Password is required on create; optional on update.
 *   4. Username and email must be unique.
 *
 * All state-changing methods return ['ok' => true, ...] on success.
 * On failure they throw UserException with a `reason` string; the
 * caller maps reason -> translation key (users.err_<reason>) for
 * the flash message.
 * =========================================================
 */
final class UserService
{
    private UserRepository $users;
    private RoleRepository $roles;
    private Database $db;

    public function __construct(
        ?UserRepository $users = null,
        ?RoleRepository $roles = null,
        ?Database $db = null
    ) {
        $this->db    = $db ?? Database::instance();
        $this->users = $users ?? new UserRepository($this->db);
        $this->roles = $roles ?? new RoleRepository($this->db);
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
     * Create a new user.
     *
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

        // Base Repository exposes insert(), not create().
        $id = $this->users->insert($data);

        return ['ok' => true, 'id' => (int) $id];
    }

    // -----------------------------------------------------------------
    // Update
    // -----------------------------------------------------------------

    /**
     * Update an existing user.
     * Password is optional — if blank, the existing hash is preserved.
     *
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

        // --- Safety rule 1: last active admin (runs FIRST) ----------
        $this->guardNotLastActiveAdmin(
            targetUserId: $id,
            existing: $existing,
            newRoleId: (int) $data['role_id'],
            newActive: (int) $data['is_active']
        );

        // --- Safety rule 2: self-demote / self-disable ---------------
        $this->guardSelfChange(
            actorId: $actorId,
            existing: $existing,
            newRoleId: (int) $data['role_id'],
            newActive: (int) $data['is_active']
        );

        // --- Safety rule 3: password optional ------------------------
        if ($data['password'] === '') {
            unset($data['password']);
        } else {
            $data['password_hash'] = $this->users->hashPassword($data['password']);
            unset($data['password']);
        }

        $this->users->update($id, $data);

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

        // Safety rule 1 runs FIRST (last-admin takes precedence).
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
            newRoleId: 0,           // sentinel: treat as "not admin"
            newActive: 0
        );

        $this->users->delete($id);

        return ['ok' => true, 'id' => $id];
    }

    // -----------------------------------------------------------------
    // Guards
    // -----------------------------------------------------------------

    /**
     * Safety rule 1 — after this change, at least one active admin
     * must remain.
     *
     * NOTE: this guard runs BEFORE guardSelfChange(), so when the
     * last active admin tries to demote or disable themselves, they
     * see 'last_admin' (not 'self_demote' / 'self_disable'). The
     * last-admin rule is the more important one: even a non-self
     * modification of the last admin is refused, so we don't want
     * to give the impression that self-modification is allowed
     * once the last-admin rule is somehow satisfied.
     */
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

    /**
     * Safety rule 2 — an actor may not demote or disable themselves.
     */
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
