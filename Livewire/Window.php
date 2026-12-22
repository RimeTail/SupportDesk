<?php

namespace Paymenter\Extensions\Others\SupportDesk\Livewire;

use App\Attributes\DisabledIf;
use App\Livewire\Component;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\SupportDesk\SupportDesk;

#[DisabledIf('tickets_disabled')]
class Window extends Component
{
    #[Locked]
    public ?int $ticketId = null;

    #[Locked]
    public string $screen = 'list';

    public string $subject = '';

    public string $department = '';

    public string $message = '';

    public function show(string $screen, ?int $ticketId = null): void
    {
        abort_unless(in_array($screen, ['list', 'create', 'ticket'], true), 404);
        $this->ticketId = $screen === 'ticket' ? $this->customer()->tickets()->findOrFail($ticketId)->id : null;
        $this->screen = $screen;
        $this->reset('subject', 'department', 'message');
        $this->resetValidation();
    }

    public function create(): void
    {
        $customer = $this->customer();
        $departments = $this->departments();
        $this->validate([
            'subject' => 'required|string|max:255',
            'department' => $departments ? ['required', Rule::in($departments)] : 'nullable',
            'message' => 'required|string|max:16000',
        ]);
        if (!$this->allow('create-ticket:' . $customer->id, 1, 30)) {
            return;
        }

        $ticket = $customer->tickets()->create([
            'subject' => $this->subject,
            'department' => $this->department ?: null,
            'priority' => 'medium',
        ]);
        $ticket->messages()->create(['user_id' => $customer->id, 'message' => $this->message]);
        $this->show('ticket', $ticket->id);
    }

    public function reply(): void
    {
        $ticket = $this->ticket();
        $this->validate(['message' => 'required|string|max:16000']);
        if (!$this->allow("ticket-message:{$ticket->id}:{$ticket->user_id}", 3, 10)) {
            return;
        }

        $ticket->messages()->create(['user_id' => $ticket->user_id, 'message' => $this->message]);
        $this->reset('message');
    }

    public function close(): void
    {
        abort_if((bool) config('settings.ticket_client_closing_disabled', false), 403);
        $this->ticket()->update(['status' => 'closed']);
    }

    public function render()
    {
        $customer = Auth::user();
        $unverified = $customer && config('settings.mail_must_verify') && !$customer->hasVerifiedEmail();
        $screen = match (true) {
            !$customer => 'guest',
            $unverified => 'verify',
            default => $this->screen,
        };

        return view('supportdesk::window', [
            'current' => $screen,
            'supportEmail' => $screen === 'guest' ? (new SupportDesk)->supportEmail() : null,
            'departments' => $this->departments(),
            'tickets' => $screen === 'list' ? $customer->tickets()->latest('updated_at')->limit(20)->get() : collect(),
            'ticket' => $screen === 'ticket' ? $this->ticket()->load('messages.user') : null,
        ]);
    }

    private function customer(): User
    {
        $customer = Auth::user();
        abort_unless($customer && (!config('settings.mail_must_verify') || $customer->hasVerifiedEmail()), 403);

        return $customer;
    }

    private function ticket(): Ticket
    {
        return $this->customer()->tickets()->findOrFail($this->ticketId);
    }

    private function departments(): array
    {
        return array_values((array) config('settings.ticket_departments'));
    }

    private function allow(string $key, int $attempts, int $seconds): bool
    {
        if (RateLimiter::tooManyAttempts($key, $attempts)) {
            $this->addError('message', "Please wait {$seconds} seconds before you send another message.");

            return false;
        }
        RateLimiter::increment($key, $seconds);

        return true;
    }
}
