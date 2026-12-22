@php
    $field = 'block w-full text-sm bg-background-secondary border border-neutral rounded-md px-3 py-2';
    $button = 'inline-flex h-8 shrink-0 items-center justify-center rounded-md border px-3 text-sm cursor-pointer disabled:opacity-50';
    $quiet = $button . ' border-neutral hover:bg-neutral';
    $strong = $button . ' border-primary bg-primary/15 hover:bg-primary/25';
    $icon = 'inline-flex size-8 shrink-0 items-center justify-center rounded-md text-muted hover:bg-neutral hover:text-base cursor-pointer';
@endphp
<div class="flex h-dvh flex-col">
    @if ($current === 'guest' || $current === 'verify')
        <div class="flex flex-1 flex-col justify-center gap-3 p-6" x-data x-on:visibilitychange.document="document.hidden || location.reload()">
            @if ($current === 'guest')
                <h1 class="text-xl font-semibold">Log in to talk to us</h1>
                <p class="text-sm text-muted">We link each ticket to your account, so we can see your services and answer faster.</p>
                <div class="grid grid-cols-2 gap-2">
                    <a class="{{ $strong }}" href="{{ route('login') }}" target="_blank" rel="opener">Log in</a>
                    <a class="{{ $quiet }}" href="{{ route('register') }}" target="_blank" rel="opener">Create account</a>
                </div>
                @if ($supportEmail)
                    <p class="text-sm text-muted">No account? Write to <a class="underline" href="mailto:{{ $supportEmail }}" target="_top">{{ $supportEmail }}</a></p>
                @endif
            @else
                <h1 class="text-xl font-semibold">Confirm your email first</h1>
                <p class="text-sm text-muted">Open the link we sent you, then come back to this window.</p>
                <a class="{{ $quiet }} self-start" href="{{ route('verification.notice') }}" target="_blank" rel="opener">Send the email again</a>
            @endif
        </div>
    @elseif ($current === 'list')
        <div class="flex h-12 shrink-0 items-center justify-between border-b border-neutral px-3">
            <h1 class="text-sm font-semibold">Your tickets</h1>
            <button type="button" class="{{ $strong }}" wire:click="show('create')">New ticket</button>
        </div>
        <div class="flex-1 overflow-y-auto p-3" wire:poll.15s>
            <ul class="flex flex-col gap-2">
                @forelse ($tickets as $item)
                    <li wire:key="ticket-{{ $item->id }}">
                        <button type="button" wire:click="show('ticket', {{ $item->id }})" class="w-full cursor-pointer rounded-md border border-neutral bg-background-secondary px-3 py-2 text-left hover:bg-neutral">
                            <span class="block truncate text-sm font-semibold">{{ $item->subject }}</span>
                            <span class="block text-xs text-muted">#{{ $item->id }}, {{ $item->status === 'replied' ? 'answered' : $item->status }}, {{ $item->updated_at->diffForHumans() }}</span>
                        </button>
                    </li>
                @empty
                    <li class="text-sm text-muted">You have no tickets yet.</li>
                @endforelse
            </ul>
        </div>
    @elseif ($current === 'create')
        <div class="flex h-12 shrink-0 items-center gap-2 border-b border-neutral px-2">
            <button type="button" class="{{ $icon }}" wire:click="show('list')" aria-label="Back to your tickets"><x-ri-arrow-left-s-line class="size-5" aria-hidden="true" /></button>
            <h1 class="text-sm font-semibold">New ticket</h1>
        </div>
        <form wire:submit="create" class="flex flex-1 flex-col gap-3 overflow-y-auto p-3">
            <label class="text-sm">Subject
                <input class="{{ $field }} mt-1" type="text" maxlength="255" wire:model="subject" required>
            </label>
            @error('subject') <p role="alert" class="text-sm text-error">{{ $message }}</p> @enderror
            @if ($departments)
                <label class="text-sm">Department
                    <span class="relative mt-1 block">
                        <select class="{{ $field }} appearance-none pr-10" wire:model="department" required>
                            <option value="">Choose one</option>
                            @foreach ($departments as $name)
                                <option value="{{ $name }}">{{ $name }}</option>
                            @endforeach
                        </select>
                        <x-ri-arrow-down-s-line class="pointer-events-none absolute inset-y-0 right-3 my-auto size-4 text-muted" aria-hidden="true" />
                    </span>
                </label>
                @error('department') <p role="alert" class="text-sm text-error">{{ $message }}</p> @enderror
            @endif
            <label class="flex flex-1 flex-col text-sm">What do you need help with?
                <textarea class="{{ $field }} mt-1 min-h-32 flex-1 resize-none" maxlength="16000" wire:model="message" required></textarea>
            </label>
            @error('message') <p role="alert" class="text-sm text-error">{{ $message }}</p> @enderror
            <button type="submit" class="{{ $strong }} self-end" wire:target="create" wire:loading.attr="disabled">Create ticket</button>
        </form>
    @else
        <div class="flex h-12 shrink-0 items-center gap-2 border-b border-neutral px-2">
            <button type="button" class="{{ $icon }}" wire:click="show('list')" aria-label="Back to your tickets"><x-ri-arrow-left-s-line class="size-5" aria-hidden="true" /></button>
            <div class="min-w-0 flex-1 leading-tight">
                <h1 class="truncate text-sm font-semibold">{{ $ticket->subject }}</h1>
                <p class="text-xs text-muted">#{{ $ticket->id }}, {{ $ticket->status === 'replied' ? 'answered' : $ticket->status }}</p>
            </div>
            @if ($ticket->status !== 'closed' && !config('settings.ticket_client_closing_disabled', false))
                <button type="button" class="{{ $quiet }}" wire:click="close" wire:confirm="Close this ticket?">Close ticket</button>
            @endif
        </div>
        <div class="flex-1 overflow-y-auto py-3" role="log" aria-label="Messages" wire:poll.5s>
            @php $previous = null; @endphp
            @foreach ($ticket->messages as $entry)
                @php
                    $own = $entry->user_id === $ticket->user_id;
                    $grouped = $previous?->user_id === $entry->user_id && $previous->created_at->diffInMinutes($entry->created_at) < 7;
                    $previous = $entry;
                @endphp
                <article wire:key="message-{{ $entry->id }}" @if ($loop->last) x-data x-init="$nextTick(() => $el.scrollIntoView({ block: 'end' }))" @endif
                    class="grid grid-cols-[2rem_minmax(0,1fr)] gap-x-3 px-3 py-0.5 hover:bg-background-secondary {{ $grouped || $loop->first ? '' : 'mt-3' }}">
                    @if ($grouped)
                        <span class="sr-only">{{ $entry->user->name }}</span>
                    @else
                        <span class="row-span-2 flex size-8 items-center justify-center rounded-full text-sm font-semibold {{ $own ? 'bg-neutral' : 'bg-primary/25' }}" aria-hidden="true">{{ Str::upper(Str::substr($entry->user->name, 0, 1)) }}</span>
                        <p class="flex min-w-0 items-baseline gap-2 leading-tight">
                            <span class="truncate text-sm font-semibold">{{ $entry->user->name }}</span>
                            @unless ($own)
                                <span class="rounded-sm bg-primary/25 px-1 text-xs">Staff</span>
                            @endunless
                            <time class="shrink-0 text-xs text-muted" datetime="{{ $entry->created_at->toIso8601String() }}">{{ $entry->created_at->diffForHumans() }}</time>
                        </p>
                    @endif
                    <div class="prose prose-sm prose-invert col-start-2 max-w-full break-words leading-snug">{!! Str::markdown($entry->message ?? '', ['html_input' => 'escape', 'allow_unsafe_links' => false, 'renderer' => ['soft_break' => '<br>']]) !!}</div>
                </article>
            @endforeach
        </div>
        <form wire:submit="reply" class="shrink-0 px-3 pb-3">
            @error('message') <p role="alert" class="pb-2 text-sm text-error">{{ $message }}</p> @enderror
            <div class="flex items-end gap-1 rounded-lg border border-neutral bg-background-secondary p-1 focus-within:border-primary">
                <a class="{{ $icon }}" href="{{ route('tickets.show', $ticket) }}" target="_blank" rel="opener" title="Attach files on the full page" aria-label="Attach files on the full page"><x-ri-add-circle-fill class="size-5" aria-hidden="true" /></a>
                <label class="sr-only" for="support-reply">Your message</label>
                <textarea id="support-reply" rows="1" maxlength="16000" enterkeyhint="send" autofocus required
                    class="field-sizing-content max-h-32 min-h-8 flex-1 resize-none border-0 bg-transparent px-1 py-1.5 text-sm leading-5 outline-none focus:ring-0"
                    placeholder="{{ $ticket->status === 'closed' ? 'Write here to reopen the ticket' : 'Write a message' }}"
                    wire:model="message" wire:target="reply" wire:loading.attr="readonly"
                    x-data x-on:keydown.enter="if (!$event.shiftKey && !$event.isComposing) { $event.preventDefault(); if (!$el.readOnly && $el.value.trim()) $el.form.requestSubmit() }"></textarea>
            </div>
        </form>
    @endif
</div>
