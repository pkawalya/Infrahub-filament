<?php

namespace App\Mail;

use App\Models\CdeProject;
use App\Models\ProjectParty;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class WeeklyPartySummaryMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public CdeProject $project,
        public ProjectParty $party,
        public array $obligationStats,
        public Collection $openHandOffs,
        public string $projectUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[{$this->project->name}] Weekly Party Summary — {$this->party->name}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.weekly-party-summary',
        );
    }
}
