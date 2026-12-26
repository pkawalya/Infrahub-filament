<?php

namespace App\Mail;

use App\Models\EmailTemplate;
use App\Support\EmailBody;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Generic Mailable that renders content from an EmailTemplate record.
 *
 * Usage:
 *   $template = EmailTemplate::resolve('project-assigned', $companyId);
 *   Mail::to($user)->send(new TemplatedMail($template, [
 *       'user_name' => $user->name,
 *       'project_name' => $project->name,
 *   ]));
 */
class TemplatedMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $renderedBody;

    public string $renderedSubject;

    public function __construct(
        public EmailTemplate $template,
        public array $variables = [],
    ) {
        // Merge common variables
        $this->variables = array_merge([
            'app_name' => config('app.name', 'InfraHub'),
            'app_url' => config('app.url'),
            'current_date' => now()->format('d M Y'),
            'current_year' => now()->format('Y'),
        ], $this->variables);

        // What is not known stays a placeholder here, and is left out with its label below.
        $this->variables = array_filter($this->variables, fn ($value) => $value !== null && $value !== '');

        $this->renderedSubject = trim(EmailBody::withoutBlanks($this->template->renderSubject($this->variables)), ' —-:');
        // The body is HTML; what people typed into a record is not.
        $this->renderedBody = $this->template->render(array_map(fn ($value) => is_scalar($value) || $value === null ? e((string) $value) : $value, $this->variables));
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->renderedSubject,
        );
    }

    public function content()
    {
        // Resolve company branding for the email
        $companyId = $this->template->company_id;
        $company = $companyId ? \App\Models\Company::find($companyId) : null;

        // Also try to find company from variables
        if (! $company && isset($this->variables['company_id'])) {
            $company = \App\Models\Company::find($this->variables['company_id']);
        }

        $branding = $company ? $company->getBranding() : [];

        $simple = EmailBody::simplify($this->renderedBody);

        return new \Illuminate\Mail\Mailables\Content(
            view: 'emails.templated',
            with: [
                'body' => $simple['html'],
                'heading' => $simple['heading'],
                // The template's own button, or the record's page when that has no address.
                'actionUrl' => $simple['url'] ?? $this->variables['action_url'] ?? null,
                'actionLabel' => $simple['label'],
                'templateName' => $this->template->name,
                'logoUrl' => static::usableLogo($branding['logo_url'] ?? null),
                'logoAlt' => $branding['name'] ?? null,
            ],
        );
    }

    /** Mail programs do not show SVG or WebP pictures: InfraHub's logo is used then. */
    protected static function usableLogo(?string $url): ?string
    {
        return $url && preg_match('/\.(png|jpe?g|gif)$/i', (string) parse_url($url, PHP_URL_PATH)) ? $url : null;
    }

    public function attachments(): array
    {
        return [];
    }
}
