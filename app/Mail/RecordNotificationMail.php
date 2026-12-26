<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** A short message by email, for everything that has no email template of its own. */
class RecordNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    // With defaults, so that messages queued before a field was added can still be sent.
    public string $actionLabel = 'Open in InfraHub';

    /** @var array<string, string|null> */
    public array $rows = [];

    public string $footer = 'Choose which emails you get in your profile, under Notifications.';

    /** @param  list<string>  $lines */
    public function __construct(
        public string $heading,
        public array $lines,
        public ?string $recipientName = null,
        public ?string $actionUrl = null,
    ) {}

    /** @param  array<string, string|null>  $rows  label => value, shown as a card */
    public function details(array $rows = [], ?string $actionLabel = null, ?string $footer = null): static
    {
        $this->rows = $rows;
        $this->actionLabel = $actionLabel ?? $this->actionLabel;
        $this->footer = $footer ?? $this->footer;

        return $this;
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.record-notification');
    }
}
