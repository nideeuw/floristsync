{{--
    Secure area without leaving the page. A form with data-requires-password is held back until the
    logged-in user confirms their own password, then it is submitted with everything still filled in.
    The password.confirm middleware on the route stays the real guard.
--}}
@php
    $confirmedFor = (int) session('auth.password_confirmed_at', 0) + (int) config('auth.password_timeout', 10800) - now()->unix();
@endphp

<div x-data="{
        open: false,
        busy: false,
        password: '',
        error: '',
        form: null,
        submitter: null,
        // Ask again slightly before the server does.
        validUntil: Date.now() + ({{ max(0, $confirmedFor) }} - 30) * 1000,
        hold(event) {
            const form = event.target;
            if (! (form instanceof HTMLFormElement) || form.dataset.requiresPassword === undefined) return;
            if (Date.now() < this.validUntil) return;
            event.preventDefault();
            this.form = form;
            this.submitter = event.submitter;
            this.password = '';
            this.error = '';
            this.open = true;
            this.$nextTick(() => this.$refs.password.focus());
        },
        async confirm() {
            if (this.busy) return;
            this.busy = true;
            this.error = '';
            try {
                const res = await fetch(@js(route('password.confirm')), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    },
                    body: JSON.stringify({ password: this.password }),
                });
                if (res.ok) {
                    const { form, submitter } = this;
                    this.validUntil = Date.now() + {{ max(60, (int) config('auth.password_timeout', 10800) - 30) }} * 1000;
                    this.close();
                    form.requestSubmit(submitter);
                    return;
                }
                const json = await res.json().catch(() => ({}));
                this.error = res.status === 422
                    ? (json.errors?.password?.[0] ?? 'The password is incorrect.')
                    : (res.status === 429
                        ? 'Too many attempts. Wait one minute, then try again.'
                        : 'Your session has ended. Log in again in another tab, then reload this page.');
            } catch (e) {
                this.error = 'Network error. Please try again.';
            }
            this.busy = false;
            this.password = '';
            this.$nextTick(() => this.$refs.password.focus());
        },
        close() {
            this.open = false;
            this.busy = false;
            this.password = '';
            this.form = null;
            this.submitter = null;
        },
    }"
    x-on:submit.document="hold($event)"
    x-on:keydown.escape.window="if (open && ! busy) close()">

    <div x-show="open" x-cloak x-transition.opacity
        class="fixed inset-0 z-[60] flex items-end justify-center p-4 sm:items-center"
        role="dialog" aria-modal="true" aria-labelledby="password-confirm-title">

        <div x-on:click="if (! busy) close()" class="absolute inset-0 bg-ink/40 backdrop-blur-sm"></div>

        <form x-on:submit.prevent="confirm()" data-testid="password-confirm-modal"
            class="relative w-full max-w-md space-y-4 rounded-3xl bg-white p-6 shadow-xl ring-1 ring-blush">
            <div>
                <h2 id="password-confirm-title" class="font-display text-2xl font-semibold leading-tight">Confirm your password</h2>
                <p class="mt-1.5 text-sm text-ink/70">
                    This is a secure area. Enter <strong>your own password</strong> ({{ auth()->user()?->email }}), not the staff member's password. Your changes are saved right after.
                </p>
            </div>

            <div>
                <label for="own_password" class="mb-1 block text-sm font-medium">Your password</label>
                <input id="own_password" type="password" x-ref="password" x-model="password" required
                    autocomplete="current-password" class="input" data-testid="password-confirm-input"
                    :aria-invalid="error !== ''" aria-describedby="own_password_error">
                <p id="own_password_error" x-show="error" x-text="error" role="alert" data-testid="password-confirm-error" class="mt-1 text-xs text-red-700"></p>
            </div>

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button type="button" x-on:click="close()" :disabled="busy" class="btn-outline">Cancel</button>
                <button type="submit" :disabled="busy" :class="busy && 'is-loading'" class="btn-primary" data-testid="password-confirm-accept">Confirm and save</button>
            </div>
        </form>
    </div>
</div>
