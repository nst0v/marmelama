<?php

namespace App\Services;

use App\Models\ContactRequest;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class ContactRequestSubmission
{
    public function create(array $data, array $attribution): ?ContactRequest
    {
        $fingerprint = $this->fingerprint($data);

        try {
            // All web workers must share the cache, including its lock store.
            return Cache::lock('contact-submission:'.$fingerprint, 10)->block(3, function () use ($data, $attribution, $fingerprint): ?ContactRequest {
                if (ContactRequest::query()
                    ->where('submission_fingerprint', $fingerprint)
                    ->where('created_at', '>=', now()->subMinutes(config('contact.duplicate_minutes')))
                    ->exists()) {
                    return null;
                }

                $reasons = app(ContactSpamFilter::class)->reasons($data);

                return ContactRequest::query()->create([
                    'kitten_id' => $data['kitten_id'] ?? null,
                    'name' => $data['name'],
                    'phone' => $data['phone'],
                    'email' => $data['email'] ?? null,
                    'message' => $data['message'],
                    'privacy_consented_at' => now(),
                    'privacy_consent_version' => config('legal.documents.personal_data_consent.version'),
                    'utm_source' => $attribution['utm_source'] ?? null,
                    'utm_medium' => $attribution['utm_medium'] ?? null,
                    'utm_campaign' => $attribution['utm_campaign'] ?? null,
                    'utm_content' => $attribution['utm_content'] ?? null,
                    'utm_term' => $attribution['utm_term'] ?? null,
                    'yclid' => $attribution['yclid'] ?? null,
                    'landing_url' => $attribution['landing_url'] ?? null,
                    'referrer_url' => $attribution['referrer_url'] ?? null,
                    'status' => $reasons === [] ? 'new' : 'spam',
                    'mail_status' => $reasons === [] ? 'pending' : 'suppressed',
                    'spam_reasons' => $reasons === [] ? null : $reasons,
                    'submission_fingerprint' => $fingerprint,
                ]);
            });
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([
                'message' => 'Заявка ещё обрабатывается. Подождите несколько секунд и повторите отправку.',
            ]);
        }
    }

    private function fingerprint(array $data): string
    {
        $normalize = fn (string $value): string => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)));
        $values = [
            (string) ($data['kitten_id'] ?? ''),
            $normalize($data['name']),
            preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower($data['phone'])),
            $normalize($data['email'] ?? ''),
            $normalize($data['message']),
        ];

        // Keep personal data out of cache keys and make hashes non-enumerable.
        return hash_hmac('sha256', json_encode($values, JSON_THROW_ON_ERROR), (string) config('app.key'));
    }
}
