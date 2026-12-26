<?php

namespace App\Http\Controllers;

use App\Mail\RecordNotificationMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AppointmentController extends Controller
{
    public function create()
    {
        return view('schedule-call');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:30',
            'company' => 'nullable|string|max:255',
            'team_size' => 'nullable|string|max:50',
            'preferred_date' => 'required|date|after_or_equal:today',
            'preferred_time' => 'required|string',
            'message' => 'nullable|string|max:2000',
        ]);

        // Persist appointment to database for Admin Panel access (let DB errors fail loudly)
        \App\Models\Appointment::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'company' => $validated['company'] ?? null,
            'company_size' => $validated['team_size'] ?? null,
            'preferred_date' => $validated['preferred_date'],
            'preferred_time' => $validated['preferred_time'],
            'timezone' => 'EAT',
            'message' => $validated['message'] ?? null,
            'status' => 'pending',
        ]);

        try {
            Mail::to('info@infrahub.click')->cc('appcellon@gmail.com')->send(
                (new RecordNotificationMail('New call request: '.$validated['name'], ['Someone wants to schedule a call with the team.'], null, 'mailto:'.$validated['email']))
                    ->details([
                        'Date' => \Carbon\Carbon::parse($validated['preferred_date'])->format('l, d F Y'),
                        'Time' => $validated['preferred_time'],
                        'Name' => $validated['name'],
                        'Email' => $validated['email'],
                        'Phone' => $validated['phone'] ?? null,
                        'Company' => $validated['company'] ?? null,
                        'Team size' => $validated['team_size'] ?? null,
                        'Message' => $validated['message'] ?? null,
                    ], 'Reply', 'Sent from the "Schedule a call" form.')
                    ->replyTo($validated['email'], $validated['name'])
            );

            Log::info('Schedule call request submitted and saved to DB', [
                'name' => $validated['name'],
                'email' => $validated['email'],
            ]);
        } catch (\Throwable $e) {
            Log::error('Appointment saved to DB, but failed to send notification email: '.$e->getMessage());
        }

        return back()->with('success', 'Your call has been scheduled! We\'ll send a confirmation to your email shortly.');
    }
}
