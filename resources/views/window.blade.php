@php
    $field = 'block w-full text-sm bg-background-secondary border border-neutral rounded-md px-3 py-2.5';
    $quiet = 'inline-flex items-center justify-center min-h-9 px-3 rounded-md border border-neutral text-sm hover:bg-neutral cursor-pointer';
@endphp
<div class="flex h-dvh flex-col">
    @if ($current === 'guest' || $current === 'verify')
        <div class="flex flex-1 flex-col justify-center gap-3 p-6" x-data x-on:visibilitychange.document="document.hidden || location.reload()">
            @if ($current === 'guest')
                <h1 class="text-xl font-semibold">Log in to talk to us</h1>
                <p class="text-sm text-muted">We link each ticket to your account, so we can see your services and answer faster.</p>
                <a class="{{ $quiet }} mt-2 border-primary bg-primary/15" href="{{ route('login') }}" target="_blank" rel="opener">Log in</a>
                <a class="{{ $quiet }}" href="{{ route('register') }}" target="_blank" rel="opener">Create account</a>
                @if ($supportEmail)
                    <p class="text-sm text-muted">No account? Write to <a class="underline" href="mailto:{{ $supportEmail }}" target="_top">{{ $supportEmail }}</a></p>
                @endif
            @else
                <h1 class="text-xl font-semibold">Confirm your email first</h1>
                <p class="text-sm text-muted">Open the link we sent you, then come back to this window.</p>
                <a class="{{ $quiet }}" href="{{ route('verification.notice') }}" target="_blank" rel="opener">Send the email again</a>
            @endif
        </div>
    @elseif ($current === 'list')
        <div class="flex-1 overflow-y-auto p-4" wire:poll.15s>
            <h1 class="mb-3 text-lg font-semibold">Your tickets</h1>
            <ul class="flex flex-col gap-2">
                @forelse ($tickets as $item)
                    <li wire:key="ticket-{{ $item->id }}">
                        <button type="button" wire:click="show('ticket', {{ $item->id }})" class="w-full cursor-pointer rounded-md border border-neutral bg-background-secondary px-3 py-2.5 text-left hover:bg-neutral">
                            <span class="block truncate text-sm font-semibold">{{ $item->subject }}</span>
                            <span class="block text-xs text-muted">#{{ $item->id }}, {{ $item->status === 'replied' ? 'answered' : $item->status }}, {{ $item->updated_at->diffForHumans() }}</span>
                        </button>
                    </li>
                @empty
                    <li class="text-sm text-muted">You have no tickets yet.</li>
                @endforelse
            </ul>
        </div>
        <div class="border-t border-neutral p-4">
            <x-button.primary type="button" wire:click="show('create')">New ticket</x-button.primary>
        </div>
    @elseif ($current === 'create')
        <form wire:submit="create" class="flex flex-1 flex-col gap-3 overflow-y-auto p-4">
            <div class="flex items-center gap-3">
                <button type="button" class="{{ $quiet }}" wire:click="show('list')">Back</button>
                <h1 class="text-lg font-semibold">New ticket</h1>
            </div>
            <label class="text-sm">Subject
                <input class="{{ $field }} mt-1" type="text" maxlength="255" wire:model="subject" required>
            </label>
            @error('subject') <p role="alert" class="text-sm text-error">{{ $message }}</p> @enderror
            @if ($departments)
                <label class="text-sm">Department
                    <select class="{{ $field }} mt-1" wire:model="department" required>
                        <option value="">Choose one</option>
                        @foreach ($departments as $name)
                            <option value="{{ $name }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                @error('department') <p role="alert" class="text-sm text-error">{{ $message }}</p> @enderror
            @endif
            <label class="flex flex-1 flex-col text-sm">What do you need help with?
                <textarea class="{{ $field }} mt-1 min-h-32 flex-1 resize-none" maxlength="16000" wire:model="message" required></textarea>
            </label>
            @error('message') <p role="alert" class="text-sm text-error">{{ $message }}</p> @enderror
            <x-button.primary type="submit" wire:target="create" wire:loading.attr="disabled">Send ticket</x-button.primary>
        </form>
    @else
        <div class="flex items-center gap-3 border-b border-neutral p-3">
            <button type="button" class="{{ $quiet }}" wire:click="show('list')">Back</button>
            <div class="min-w-0 flex-1">
                <h1 class="truncate text-sm font-semibold">{{ $ticket->subject }}</h1>
                <p class="text-xs text-muted">#{{ $ticket->id }}, {{ $ticket->status === 'replied' ? 'answered' : $ticket->status }}</p>
            </div>
            @if ($ticket->status !== 'closed' && !config('settings.ticket_client_closing_disabled', false))
                <button type="button" class="{{ $quiet }}" wire:click="close" wire:confirm="Close this ticket?">Close ticket</button>
            @endif
        </div>
        <div class="flex flex-1 flex-col gap-3 overflow-y-auto p-4" role="log" aria-label="Messages" wire:poll.5s>
            @foreach ($ticket->messages as $entry)
                @php $own = $entry->user_id === $ticket->user_id; @endphp
                <article wire:key="message-{{ $entry->id }}" @if ($loop->last) x-data x-init="$nextTick(() => $el.scrollIntoView({ block: 'end' }))" @endif
                    class="max-w-[85%] rounded-lg border px-3 py-2 {{ $own ? 'self-end border-primary bg-primary/15' : 'self-start border-neutral bg-background-secondary' }}">
                    <p class="text-xs text-muted">{{ $own ? 'You' : $entry->user->name }}, {{ $entry->created_at->diffForHumans() }}</p>
                    <div class="prose prose-sm prose-invert mt-1 max-w-full break-words">{!! Str::markdown($entry->message ?? '', ['html_input' => 'escape', 'allow_unsafe_links' => false, 'renderer' => ['soft_break' => '<br>']]) !!}</div>
                </article>
            @endforeach
        </div>
        <form wire:submit="reply" class="flex flex-col gap-2 border-t border-neutral p-3">
            <label class="sr-only" for="support-reply">Your message</label>
            <textarea id="support-reply" rows="2" maxlength="16000" class="{{ $field }} resize-none" placeholder="{{ $ticket->status === 'closed' ? 'Write here to reopen the ticket' : 'Write a message' }}" wire:model="message" required></textarea>
            @error('message') <p role="alert" class="text-sm text-error">{{ $message }}</p> @enderror
            <div class="flex items-center gap-3">
                <a class="flex-1 text-xs text-muted underline" href="{{ route('tickets.show', $ticket) }}" target="_blank" rel="opener">Attach files on the full page</a>
                <div><x-button.primary type="submit" wire:target="reply" wire:loading.attr="disabled">Send</x-button.primary></div>
            </div>
        </form>
    @endif
</div>
