<?php

namespace App\Mail;

use App\Support\CampaignText;
use App\Support\MessageTemplates;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/** ایمیلی که ادمین از پنل برای اعضای باشگاه می‌فرسته (متن ساده + لینک لغو عضویت) */
class ClubCampaignMail extends Mailable
{
    public function __construct(
        public string $campaignSubject,
        public string $campaignBody,
        public string $unsubscribeUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->campaignSubject);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.club-campaign', with: ['bodyHtml' => CampaignText::toHtml($this->campaignBody), 't' => MessageTemplates::get()['clubCampaign']]);
    }

    /** کلاینت‌های ایمیل با این هدر دکمه‌ی «لغو اشتراک» خودشون رو نشون می‌دن (و کمتر spam می‌شه) */
    public function headers(): Headers
    {
        return new Headers(text: ['List-Unsubscribe' => '<'.$this->unsubscribeUrl.'>']);
    }
}
