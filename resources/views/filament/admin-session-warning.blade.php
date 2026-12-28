@php
    $user = auth('web')->user();
    $deadlines = $user instanceof \App\Models\User && \App\Http\Middleware\RequirePanelSession::authorizedSession(request(), $user)
        ? \App\Http\Middleware\RequirePanelSession::deadlines(request())
        : [];
@endphp

@if ($deadlines)
    <aside
        x-data="{
            deadlines: @js($deadlines),
            warning: @js(60 * \App\Http\Middleware\RequirePanelSession::minutes('warning_minutes', 5)),
            now: @js(now()->getTimestamp()),
            timer: null,
            init() {
                let baseTime = this.now;
                let started = performance.now();
                this.timer = setInterval(() => {
                    this.now = baseTime + (performance.now() - started) / 1000;
                }, 1000);
            },
            destroy() { clearInterval(this.timer); },
            get remaining() { return Math.min(this.deadlines.idle, this.deadlines.absolute) - this.now; },
        }"
        x-on:admin-session-activity.window="deadlines = $event.detail.deadlines"
        x-show="remaining <= warning"
        x-cloak
        role="status"
        class="fi-section"
        style="position: fixed; inset-block-end: 1rem; inset-inline-start: 1rem; z-index: 40; max-width: min(28rem, calc(100vw - 2rem)); padding: 1rem;"
    >
        <p x-show="remaining > 0 && deadlines.idle < deadlines.absolute">{{ __('admin.session.idle_warning') }}</p>
        <p x-show="remaining > 0 && deadlines.absolute <= deadlines.idle">{{ __('admin.session.absolute_warning') }}</p>
        <p x-show="remaining <= 0">{{ __('admin.session.expired') }}</p>
    </aside>
@endif
