<?php

namespace App\Services\Auth;

use App\Models\User;
use PragmaRX\Google2FA\Google2FA;

final class TwoFactor
{
    public function __construct(private Google2FA $totp) {}

    public function secret(): string
    {
        return $this->totp->generateSecretKey(32);
    }

    // Called only while holding the user's row lock. Persist with the related
    // security transition (or login) before releasing the lock.
    public function consumeTotp(User $user, #[\SensitiveParameter] string $code): bool
    {
        if (!preg_match('/^[0-9]{6}$/D', $code) || !$user->two_factor_secret) {
            return false;
        }

        $step = $this->totp->verifyKeyNewer(
            $user->two_factor_secret,
            $code,
            $user->two_factor_last_step ?? 0,
            1,
            intdiv(now()->timestamp, 30),
        );

        if (!is_int($step)) {
            return false;
        }

        $user->two_factor_last_step = $step;

        return true;
    }

    public function consume(User $user, #[\SensitiveParameter] string $code): bool
    {
        if (!$user->twoFactorEnabled()) {
            return false;
        }

        if ($this->consumeTotp($user, $code)) {
            return true;
        }

        $normalized = strtolower(str_replace('-', '', $code));
        if (!preg_match('/^[a-f0-9]{32}$/D', $normalized)) {
            return false;
        }

        $digest = hash('sha256', $normalized);
        $hashes = $user->two_factor_recovery_codes ?? [];
        foreach ($hashes as $index => $hash) {
            if (hash_equals($hash, $digest)) {
                unset($hashes[$index]);
                $user->two_factor_recovery_codes = array_values($hashes);

                return true;
            }
        }

        return false;
    }

    // 128 bits per code, generated using the OS CSPRNG. Store only the
    // digests (also encrypted at rest by the model); display plaintext once.
    public function replaceRecoveryCodes(User $user): array
    {
        $plain = [];
        $digests = [];
        for ($i = 0; $i < 8; $i++) {
            $code = bin2hex(random_bytes(16));
            $plain[] = implode('-', str_split($code, 8));
            $digests[] = hash('sha256', $code);
        }

        $user->two_factor_recovery_codes = $digests;

        return $plain;
    }
}
