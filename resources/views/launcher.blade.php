@unless (request()->routeIs('tickets*') || config('settings.tickets_disabled'))
<style>
    .support-open { position: fixed; right: 16px; bottom: 16px; z-index: 30; height: 40px; padding: 0 16px; border: 1px solid hsl(var(--color-primary)); border-radius: 10px; background: hsl(var(--color-background-secondary)); color: hsl(var(--color-base)); font-weight: 500; cursor: pointer; }
    .support-open svg { display: none; }
    @media (max-width: 639px) {
        .support-open { display: grid; place-items: center; width: 44px; height: 44px; padding: 0; }
        .support-open svg { display: block; }
        .support-open span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
    }
    .support-open:hover { background: hsl(var(--color-neutral)); }
    .support-panel { position: fixed; inset: auto 16px 64px auto; width: min(380px, calc(100vw - 32px)); height: min(600px, calc(100dvh - 80px)); margin: 0; padding: 0; overflow: hidden; border: 1px solid hsl(var(--color-neutral)); border-radius: 14px; background: hsl(var(--color-background)); color: hsl(var(--color-base)); box-shadow: 0 12px 32px rgb(0 0 0 / 0.45); }
    .support-panel:popover-open { display: grid; grid-template-rows: auto 1fr; }
    .support-panel header { display: flex; align-items: center; justify-content: space-between; height: 48px; padding: 0 8px 0 12px; border-bottom: 1px solid hsl(var(--color-neutral)); }
    .support-panel header button { display: grid; place-items: center; width: 32px; height: 32px; border-radius: 8px; cursor: pointer; }
    .support-panel header button:hover { background: hsl(var(--color-neutral)); }
    .support-panel iframe { width: 100%; height: 100%; border: 0; }
</style>
<button class="support-open" type="button" popovertarget="support-panel"><x-ri-question-answer-line width="20" height="20" aria-hidden="true" /><span>Support</span></button>
<dialog id="support-panel" class="support-panel" popover="manual" aria-labelledby="support-title"
    x-data x-on:beforetoggle="if ($event.newState === 'open' && !$refs.frame.src) $refs.frame.src = '{{ route('supportdesk.window') }}'">
    <header>
        <h2 id="support-title">Support</h2>
        <button type="button" popovertarget="support-panel" popovertargetaction="hide" aria-label="Close support"><x-ri-close-line width="20" height="20" aria-hidden="true" /></button>
    </header>
    <iframe x-ref="frame" title="Support tickets"></iframe>
</dialog>
@endunless
