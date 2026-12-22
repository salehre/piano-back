<?php

namespace App\Mail;

use App\Support\MessageTemplates;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ClubConfirmMail extends Mailable
{
    public function __construct(public string $confirmUrl, public string $unsubscribeUrl) {}

    public function envelope(): Envelope
    {
        // موضوع و متن ایمیل از پنل ادمین میاد (پیش‌فرضش همون متن قبلیه)
        return new Envelope(subject: MessageTemplates::get()['clubConfirm']['subject']);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.club-confirm', with: ['t' => MessageTemplates::get()['clubConfirm']]);
    }
}