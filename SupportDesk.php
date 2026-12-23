<?php

namespace Paymenter\Extensions\Others\SupportDesk;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Events\Ticket\Updated as TicketUpdated;
use App\Events\TicketMessage\Created as MessageCreated;
use App\Helpers\ExtensionHelper;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Paymenter\Extensions\Others\SupportDesk\Jobs\SyncTicket;
use Paymenter\Extensions\Others\SupportDesk\Livewire\Window;

#[ExtensionMeta(
    name: 'Support Desk',
    description: 'Support window for customers and two-way ticket sync with Discord.',
    version: '1.0.0',
    author: 'infectedwarelol',
    url: 'https://github.com/RimeTail/SupportDesk',
)]
class SupportDesk extends Extension
{
    private const MIGRATIONS = 'extensions/Others/SupportDesk/database/migrations';

    public function getConfig($values = [])
    {
        return [
            [
                'name' => 'bot_token',
                'label' => 'Discord bot token',
                'type' => 'password',
                'description' => 'Leave the Discord fields empty to use only the support window.',
                'required' => false,
                'encrypted' => true,
            ],
            [
                'name' => 'public_key',
                'label' => 'Discord application public key',
                'type' => 'text',
                'required' => false,
            ],
            [
                'name' => 'channel_id',
                'label' => 'Private staff channel ID',
                'type' => 'text',
                'description' => 'Everyone who can read this channel can read the tickets.',
                'required' => false,
            ],
            [
                'name' => 'transcript_channel_id',
                'label' => 'Transcript channel ID',
                'type' => 'text',
                'description' => 'A text file with the whole conversation is posted here when a ticket closes. Leave empty to skip it.',
                'required' => false,
            ],
            [
                'name' => 'role_id',
                'label' => 'Role ID to mention for new tickets',
                'type' => 'text',
                'required' => false,
            ],
            [
                'name' => 'staff',
                'label' => 'Staff',
                'type' => 'textarea',
                'description' => 'One person per line: Discord user ID, a space, then the email of their admin account.',
                'required' => false,
            ],
            [
                'name' => 'support_email',
                'label' => 'Support email',
                'type' => 'text',
                'description' => 'Shown to visitors who have no account. Leave empty to hide it.',
                'required' => false,
            ],
            [
                'name' => 'allowed_sites',
                'label' => 'Websites that can embed the support window',
                'type' => 'textarea',
                'description' => 'One address per line, like https://example.com. Leave empty to allow only this site.',
                'required' => false,
            ],
        ];
    }

    public function installed()
    {
        ExtensionHelper::runMigrations(self::MIGRATIONS);
    }

    public function uninstalled()
    {
        ExtensionHelper::rollbackMigrations(self::MIGRATIONS);
    }

    public function boot()
    {
        require __DIR__ . '/routes/web.php';
        View::addNamespace('supportdesk', __DIR__ . '/resources/views');
        Livewire::component('support-window', Window::class);

        Event::listen('footer', fn () => ['view' => view('supportdesk::launcher')->render()]);
        Event::listen(MessageCreated::class, fn (MessageCreated $event) => $this->sync($event->ticketMessage->ticket_id));
        Event::listen(TicketUpdated::class, function (TicketUpdated $event): void {
            if ($event->ticket->wasChanged('status')) {
                $this->sync($event->ticket->id);
            }
        });
    }

    public function discordReady(): bool
    {
        return filled($this->config('bot_token')) && filled($this->config('channel_id'));
    }

    public function supportEmail(): ?string
    {
        return filter_var(trim((string) $this->config('support_email')), FILTER_VALIDATE_EMAIL) ?: null;
    }

    public function framePolicy(): string
    {
        $sites = preg_grep(
            '~^https://[a-z0-9-]+(\.[a-z0-9-]+)+(:\d{1,5})?$~iD',
            array_map(fn (string $site) => rtrim(trim($site), '/'), preg_split('/\R/', (string) $this->config('allowed_sites'))),
        );

        return implode(' ', ["frame-ancestors 'self'", ...$sites]);
    }

    public function staffMember(string $discordId): ?User
    {
        foreach (preg_split('/\R/', (string) $this->config('staff')) as $line) {
            [$id, $email] = array_pad(preg_split('/\s+/', trim($line), 2), 2, '');
            if ($id === '' || $email === '' || !hash_equals($id, $discordId)) {
                continue;
            }
            $user = User::where('email', $email)->first();

            return $user?->hasPermission('admin.tickets.update') ? $user : null;
        }

        return null;
    }

    private function sync(int $ticketId): void
    {
        if ($this->discordReady()) {
            SyncTicket::dispatch($ticketId)->delay(now()->addSeconds(3))->afterCommit();
        }
    }
}
