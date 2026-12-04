<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Sign-in accounts: administrators ('admin') and read-only users ('viewer'), with password + e-mail code.
 * E-mail addresses are compared without case (the column is COLLATE NOCASE).
 */
class UserModel extends Model
{
    protected $table         = 'users';
    protected $returnType    = 'array';
    protected $allowedFields = ['name', 'email', 'password_hash', 'role', 'last_login_at', 'failed_logins', 'locked_until'];
    protected $useTimestamps = true;
    protected $updatedField  = '';

    public function total(): int
    {
        return $this->countAllResults();
    }

    public function findUser(int $id): ?array
    {
        return $this->find($id);
    }

    public function findByEmail(string $email): ?array
    {
        return $this->where('email', $email)->first();
    }

    /** Is the address used by another account than $exceptId? */
    public function emailTaken(string $email, int $exceptId = 0): bool
    {
        return $this->where('email', $email)->where('id !=', $exceptId)->countAllResults() > 0;
    }

    /** All users, alphabetically. */
    public function listing(): array
    {
        return $this->select('id, name, email, role, last_login_at')->orderBy('name COLLATE ALPHA', '', false)->findAll();
    }

    public function createUser(string $name, string $email, string $passwordHash, string $role): int
    {
        return (int) $this->insert(['name' => $name, 'email' => $email, 'password_hash' => $passwordHash, 'role' => $role]);
    }

    public function setFields(int $id, array $fields): void
    {
        $this->update($id, $fields);
    }

    public function remove(int $id): void
    {
        $this->delete($id);
    }
}
