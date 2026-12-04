<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/** One-time e-mail codes of pending sign-ins (stored hashed, see App\Libraries\Auth). */
class LoginCodeModel extends Model
{
    protected $table         = 'login_codes';
    protected $returnType    = 'array';
    protected $allowedFields = ['user_id', 'code_hash', 'expires_at', 'attempts'];

    /** A new code for the user – earlier ones stop working. */
    public function replaceFor(int $userId, string $codeHash, int $expiresAt): void
    {
        $this->deleteFor($userId);
        $this->insert(['user_id' => $userId, 'code_hash' => $codeHash, 'expires_at' => $expiresAt]);
    }

    public function latestFor(int $userId): ?array
    {
        return $this->where('user_id', $userId)->orderBy('id', 'DESC')->first();
    }

    public function countAttempt(int $id): void
    {
        $this->builder()->where('id', $id)->set('attempts', 'attempts + 1', false)->update();
    }

    public function deleteFor(int $userId): void
    {
        $this->where('user_id', $userId)->delete();
    }

    public function deleteExpired(): void
    {
        $this->where('expires_at <', time())->delete();
    }
}
