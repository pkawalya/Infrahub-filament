<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Daily / weekly list of everything waiting on one person, across their projects. */
class ActionDigestMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  array<int, array{project: string, items: list<array<string, mixed>>}>  $projects
     */
    public function __construct(
        public string $recipientName,
        public string $period,
        public array $projects,
        public int $total,
        public int $overdue,
        public string $settingsUrl,
    ) {}

    public function envelope(): Envelope
    {
        $over = $this->overdue ? ", {$this->overdue} overdue" : '';

        return new Envelope(subject: "InfraHub {$this->period} summary: {$this->total} item(s) waiting on you{$over}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.action-digest');
    }
}
