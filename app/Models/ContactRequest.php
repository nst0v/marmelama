<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'kitten_id',
    'name',
    'phone',
    'email',
    'message',
    'privacy_consented_at',
    'privacy_consent_version',
    'utm_source',
    'utm_medium',
    'utm_campaign',
    'utm_content',
    'utm_term',
    'yclid',
    'landing_url',
    'referrer_url',
    'status',
    'internal_notes',
    'mail_status',
    'mail_sent_at',
    'mail_error',
    'spam_reasons',
    'submission_fingerprint',
])]
class ContactRequest extends Model
{
    public const STATUSES = [
        'new' => 'Новая',
        'read' => 'Просмотрена',
        'in_progress' => 'В работе',
        'closed' => 'Закрыта',
        'spam' => 'Спам',
    ];

    public const MAIL_STATUSES = [
        'pending' => 'Ожидает отправки',
        'sending' => 'Отправляется',
        'sent' => 'Письмо отправлено',
        'failed' => 'Ошибка отправки',
        'suppressed' => 'Не отправляется (спам)',
    ];

    protected function casts(): array
    {
        return [
            'mail_sent_at' => 'datetime',
            'privacy_consented_at' => 'datetime',
            'spam_reasons' => 'array',
        ];
    }

    public function kitten(): BelongsTo
    {
        return $this->belongsTo(Kitten::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function getMailStatusLabelAttribute(): string
    {
        return self::MAIL_STATUSES[$this->mail_status] ?? $this->mail_status;
    }

    public function getSpamReasonLabelsAttribute(): array
    {
        return array_map(fn (string $reason): string => match ($reason) {
            'promotional_link' => 'Ссылка вместе с рекламой выигрышей или казино.',
            'generic_enquiry_template' => 'Текст совпадает с подтверждённым шаблоном спам-заявки.',
            'manual' => 'Отмечено как спам вручную.',
            default => 'Подозрительное содержимое.',
        }, $this->spam_reasons ?? []);
    }

    public function getSourceLabelAttribute(): string
    {
        $source = mb_strtolower(trim((string) $this->utm_source));

        if (filled($this->yclid) || in_array($source, ['ya', 'yandex', 'yandex-direct', 'yandex_direct'], true)) {
            return 'Яндекс Директ';
        }

        if ($source !== '') {
            return $this->utm_source;
        }

        if (filled($this->referrer_url)) {
            return 'Переход с другого сайта';
        }

        return 'Прямой заход';
    }
}
