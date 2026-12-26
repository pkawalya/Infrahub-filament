<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class CompanyWebhook extends Model
{
    use BelongsToCompany;

    public const EVENTS = [
        'boq.variance_alert' => 'BOQ Variance Alert',
        'sheq.incident_reported' => 'SHEQ Incident Reported',
        'document.approved' => 'Document Approved',
        'invoice.issued' => 'Invoice Issued',
        'rfi.created' => 'RFI Created',
        'change_order.approved' => 'Change Order Approved',
    ];

    protected $fillable = [
        'company_id',
        'name',
        'url',
        'secret',
        'events',
        'is_active',
        'last_triggered_at',
        'last_status_code',
        'last_error',
    ];

    protected $hidden = [
        'secret',
    ];

    protected $casts = [
        'events' => 'array',
        'is_active' => 'boolean',
        'last_triggered_at' => 'datetime',
        'last_status_code' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (CompanyWebhook $webhook): void {
            if (blank($webhook->secret)) {
                $webhook->secret = bin2hex(random_bytes(32));
            }
        });
    }

    public function subscribesTo(string $event): bool
    {
        $events = $this->events ?? [];

        return in_array('*', $events, true) || in_array($event, $events, true);
    }
}
