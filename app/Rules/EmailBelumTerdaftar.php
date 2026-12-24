<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Postgres membedakan huruf besar dan kecil, jadi aturan "unique" bawaan meloloskan
 * Budi@mail.com walaupun budi@mail.com sudah terdaftar.
 */
class EmailBelumTerdaftar implements ValidationRule
{
    public function __construct(private readonly ?int $kecualiUserId = null)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $dipakai = User::whereRaw('LOWER(email) = ?', [mb_strtolower((string) $value)])
            ->when($this->kecualiUserId, fn ($q) => $q->where('user_id', '!=', $this->kecualiUserId))
            ->exists();

        if ($dipakai) {
            $fail('Email ini sudah terdaftar.');
        }
    }
}
