<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** "Something is waiting on you", with a one-click response link. */
class ActionRequiredMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $projectName,
        public string $reference,
        public string $typeLabel,
        public string $title,
        public string $summary,
        public ?string $due,
        public ?string $actionLabel,
        public ?string $actionUrl,
        public string $openUrl,
        public string $recipientName,
    ) {}

    public function envelope(): Envelope
    {
        $due = $this->due ? ' (due '.\Carbon\Carbon::parse($this->due)->format('d M').')' : '';

        return new Envelope(subject: "[{$this->projectName}] Action needed: {$this->reference} — {$this->title}{$due}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.action-required');
    }
}
