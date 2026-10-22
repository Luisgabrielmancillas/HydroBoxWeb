<?php

namespace App\Support\Auth;

use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Shared input rules for the human API and the existing Blade forms. */
final class ProfileInput
{
    public const FIELDS = ['name', 'first_name', 'paternal_last_name', 'maternal_last_name', 'phone', 'email'];

    public static function rules(int $userId): array
    {
        $text = ['string', 'regex:/^[^\p{Cc}\p{Cf}]+$/u'];

        return [
            'name' => ['sometimes', 'required', ...$text, 'max:255'],
            'first_name' => ['sometimes', 'required', ...$text, 'max:80'],
            'paternal_last_name' => ['sometimes', 'nullable', ...$text, 'max:80'],
            'maternal_last_name' => ['sometimes', 'nullable', ...$text, 'max:80'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^[+0-9(). -]*[0-9][+0-9(). -]*$/D'],
            'email' => ['sometimes', 'required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($userId)],
        ];
    }

    public static function normalize(array $input): array
    {
        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $input) && is_string($input[$field])) {
                $input[$field] = trim($input[$field]);
                if ($field === 'email') {
                    $input[$field] = mb_strtolower($input[$field]);
                }
                if ($input[$field] === '' && in_array($field, ['phone', 'paternal_last_name', 'maternal_last_name'], true)) {
                    $input[$field] = null;
                }
            }
        }

        return $input;
    }

    public static function newPasswordRules(): array
    {
        return ['required', 'string', 'confirmed', Password::defaults(), function ($attribute, $value, $fail): void {
            if (is_string($value) && config('hashing.driver', 'bcrypt') === 'bcrypt' && str_contains($value, "\0")) {
                $fail('La contraseña no admite caracteres nulos con el hasher configurado.');
            }
            // bcrypt hashes only 72 bytes. Reject, never silently truncate Unicode.
            if (is_string($value) && config('hashing.driver', 'bcrypt') === 'bcrypt' && strlen($value) > 72) {
                $fail('La contraseña no puede superar 72 bytes con el hasher configurado.');
            }
        }];
    }
}
