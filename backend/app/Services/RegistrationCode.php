<?php

namespace App\Services;

use App\Notifications\RegistrationCodeMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class RegistrationCode
{
    public const RESEND_SECONDS = 60;

    private const LIFETIME_SECONDS = 600;

    public function send(string $email, string $sessionId): void
    {
        $key = $this->key($email);
        Cache::lock($key.':lock', 30)->block(3, function () use ($key, $email, $sessionId) {
            $previous = Cache::get($key);
            $remaining = ($previous['resend_at'] ?? 0) - now()->timestamp;
            if ($remaining > 0) {
                abort(429, "Réessayez dans {$remaining} s.", ['Retry-After' => $remaining]);
            }

            do {
                $code = sprintf('%06d', random_int(0, 999999));
            } while ($previous && Hash::check($code, $previous['hash']));
            $challenge = [
                'hash' => Hash::make($code),
                'session' => $sessionId,
                'resend_at' => now()->timestamp + self::RESEND_SECONDS,
                'expires_at' => now()->timestamp + self::LIFETIME_SECONDS,
                'attempts' => 5,
            ];
            Cache::put($key, $challenge, self::LIFETIME_SECONDS);

            try {
                Notification::route('mail', $email)->notify(new RegistrationCodeMail($code));
            } catch (TransportExceptionInterface $exception) {
                Cache::forget($key);
                report($exception);
                abort(503, 'Envoi impossible. Veuillez réessayer.');
            }
        });
    }

    public function verify(string $email, string $sessionId, string $code): void
    {
        $key = $this->key($email);
        $verified = Cache::lock($key.':lock', 30)->block(3, function () use ($key, $sessionId, $code): bool {
            $challenge = Cache::get($key);
            if (! $challenge || $challenge['session'] !== $sessionId || $challenge['attempts'] === 0) {
                return false;
            }

            $matches = preg_match('/\A[0-9]{6}\z/', $code) === 1 && Hash::check($code, $challenge['hash']);
            $challenge['attempts'] = $matches ? 0 : $challenge['attempts'] - 1;
            Cache::put($key, $challenge, $challenge['expires_at'] - now()->timestamp);

            return $matches;
        });

        if (! $verified) {
            throw ValidationException::withMessages(['code' => 'Code incorrect ou expiré. Vérifiez le code ou demandez-en un nouveau.']);
        }
    }

    private function key(string $email): string
    {
        return 'registration:'.hash('sha256', $email);
    }
}
