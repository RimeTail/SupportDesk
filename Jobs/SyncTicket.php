<?php

namespace Paymenter\Extensions\Others\SupportDesk\Jobs;

use App\Admin\Resources\TicketResource;
use App\Models\Ticket;
use App\Models\TicketMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\SupportDesk\SupportDesk;

class SyncTicket implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    private const TABLE = 'ext_support_desk_threads';

    private const THREAD_ALREADY_EXISTS = 160004;

    public int $tries = 12;

    public int $timeout = 50;

    public array $backoff = [5, 15, 60, 300];

    public function __construct(public int $ticketId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping((string) $this->ticketId))->releaseAfter(5)->expireAfter(120)];
    }

    public function handle(): void
    {
        $desk = new SupportDesk;
        $ticket = Ticket::with(['user', 'service.product'])->find($this->ticketId);
        if (!$ticket || !$desk->discordReady()) {
            return;
        }

        $discord = Http::baseUrl('https://discord.com/api/v10')
            ->withHeaders([
                'Authorization' => 'Bot ' . $desk->config('bot_token'),
                'User-Agent' => 'DiscordBot (https://github.com/RimeTail/SupportDesk, 1.0.0)',
            ])
            ->timeout(10)
            ->throw();

        $thread = $this->row()->first() ?? $this->announce($discord, $desk, $ticket);
        if (!$thread->ready) {
            $this->openThread($discord, $desk, $ticket, $thread->thread_id);
        }

        $messages = $ticket->messages()
            ->with(['user', 'attachments'])
            ->where('id', '>', $thread->last_message_id)
            ->orderBy('id')
            ->get();

        foreach ($messages as $message) {
            $this->post($discord, $thread->thread_id, $this->messageEmbed($ticket, $message), $this->buttons($ticket));
            $this->row()->update(['last_message_id' => $message->id]);
        }

        $closed = $ticket->status === 'closed';
        if ($closed !== (bool) $thread->closed) {
            $this->post(
                $discord,
                $thread->thread_id,
                ['description' => $closed ? 'Ticket closed.' : 'Ticket reopened.', 'color' => 0x8EA2B9],
                $this->buttons($ticket),
            );
            $discord->patch("/channels/{$desk->config('channel_id')}/messages/{$thread->thread_id}", [
                'components' => $this->buttons($ticket),
            ]);
            $this->row()->update(['closed' => $closed]);
        }
        if ($closed) {
            $discord->patch("/channels/{$thread->thread_id}", ['archived' => true]);
        }
    }

    private function row()
    {
        return DB::table(self::TABLE)->where('ticket_id', $this->ticketId);
    }

    private function announce(PendingRequest $discord, SupportDesk $desk, Ticket $ticket): object
    {
        $role = $desk->config('role_id');
        $fields = [
            'Customer' => $ticket->user->name,
            'Priority' => ucfirst($ticket->priority),
            'Department' => $ticket->department,
            'Service' => $ticket->service?->product?->name,
        ];

        $message = $discord->post("/channels/{$desk->config('channel_id')}/messages", [
            'content' => $role ? "<@&{$role}>" : '',
            'allowed_mentions' => ['parse' => [], 'roles' => $role ? [$role] : []],
            'embeds' => [[
                'title' => Str::limit("#{$ticket->id} {$ticket->subject}", 250),
                'url' => $this->adminUrl($ticket),
                'color' => 0x4497E9,
                'fields' => collect($fields)
                    ->filter()
                    ->map(fn (string $value, string $name) => ['name' => $name, 'value' => Str::limit($value, 1000), 'inline' => true])
                    ->values()
                    ->all(),
            ]],
            'components' => $this->buttons($ticket),
        ])->json();

        $this->row()->insert(['ticket_id' => $ticket->id, 'thread_id' => $message['id']]);

        return $this->row()->first();
    }

    private function openThread(PendingRequest $discord, SupportDesk $desk, Ticket $ticket, string $messageId): void
    {
        try {
            $discord->post("/channels/{$desk->config('channel_id')}/messages/{$messageId}/threads", [
                'name' => Str::limit("#{$ticket->id} {$ticket->subject}", 90),
                'auto_archive_duration' => 10080,
            ]);
        } catch (RequestException $exception) {
            if ($exception->response->json('code') !== self::THREAD_ALREADY_EXISTS) {
                throw $exception;
            }
        }

        $this->row()->update(['ready' => true]);
    }

    private function post(PendingRequest $discord, string $threadId, array $embed, array $components): void
    {
        $discord->post("/channels/{$threadId}/messages", [
            'allowed_mentions' => ['parse' => []],
            'embeds' => [$embed],
            'components' => $components,
        ]);
    }

    private function messageEmbed(Ticket $ticket, TicketMessage $message): array
    {
        $fromCustomer = $message->user_id === $ticket->user_id;
        $files = $message->attachments->pluck('filename')->implode("\n");

        return array_filter([
            'author' => ['name' => Str::limit($message->user->name . ($fromCustomer ? '' : ' (staff)'), 250)],
            'description' => Str::limit($message->message ?? '', 3900, "…\n\nOpen the ticket in the admin area to read the rest."),
            'color' => $fromCustomer ? 0x4497E9 : 0x5CC79A,
            'timestamp' => $message->created_at->toIso8601String(),
            'fields' => $files === '' ? [] : [[
                'name' => 'Attachments (open in the admin area)',
                'value' => Str::limit($files, 1000),
            ]],
        ]);
    }

    private function buttons(Ticket $ticket): array
    {
        $state = $ticket->status === 'closed'
            ? ['type' => 2, 'style' => 2, 'label' => 'Reopen', 'custom_id' => "ticket:reopen:{$ticket->id}"]
            : ['type' => 2, 'style' => 4, 'label' => 'Close', 'custom_id' => "ticket:close:{$ticket->id}"];

        return [['type' => 1, 'components' => [
            ['type' => 2, 'style' => 1, 'label' => 'Reply', 'custom_id' => "ticket:reply:{$ticket->id}"],
            $state,
            ['type' => 2, 'style' => 5, 'label' => 'Open in admin', 'url' => $this->adminUrl($ticket)],
        ]]];
    }

    private function adminUrl(Ticket $ticket): string
    {
        return TicketResource::getUrl('edit', ['record' => $ticket], panel: 'admin');
    }
}
