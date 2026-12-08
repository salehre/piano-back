<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

// status و شمارنده‌ها عمداً توی fillable نیستن؛ فقط کنترلر پنل و job ارسال مقدارشون رو می‌ذارن
#[Fillable(['subject', 'body'])]
class ClubCampaign extends Model
{
    public const QUEUED = 'queued';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'recipients_count' => 'integer',
            'sent_count' => 'integer',
            'failed_count' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** شکل کمپین توی پاسخ‌های پنل؛ متن ایمیل فقط توی صفحه‌ی جزئیات میاد */
    public function toAdminArray(bool $withBody = false): array
    {
        $data = [
            'id' => (int) $this->id,
            'subject' => (string) $this->subject,
            'status' => (string) $this->status,
            'recipients' => (int) $this->recipients_count,
            'sent' => (int) $this->sent_count,
            'failed' => (int) $this->failed_count,
            'createdAt' => $this->created_at?->toIso8601ZuluString(),
            'startedAt' => $this->started_at?->toIso8601ZuluString(),
            'finishedAt' => $this->finished_at?->toIso8601ZuluString(),
        ];

        return $withBody ? $data + ['body' => (string) $this->body] : $data;
    }
}
