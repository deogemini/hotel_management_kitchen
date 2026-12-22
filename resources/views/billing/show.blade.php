@php
    $platformName = \App\Support\Branding::platformName();
    $ended = $tenant->periodEnded();
    $locked = $tenant->mustPay();
    $end = $tenant->accessEndsAt();
    $onTrial = ! $tenant->subscription_ends_at;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Subscription | {{ $platformName }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/platform-admin.css') }}">
</head>
<body>
    <header class="pa-header">
        <a class="pa-brand" href="{{ route('billing.show') }}"><img src="{{ asset('brand/logo-light.svg') }}" alt="{{ $platformName }}" width="120" height="40"><small>Subscription</small></a>
        <nav>
            @unless($locked)<a href="{{ route('dashboard') }}">← Dashboard</a>@endunless
            <span class="pa-user">{{ auth()->user()->name }}</span>
            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Log out</button></form>
        </nav>
    </header>

    <main class="pa-main pa-narrow">
        @if(session('success'))<div class="pa-flash" role="status">{{ session('success') }}</div>@endif
        @if(session('warning'))<div class="pa-flash pa-flash-error" role="alert">{{ session('warning') }}</div>@endif
        @if($errors->any())<div class="pa-flash pa-flash-error" role="alert">{{ $errors->first() }}</div>@endif

        <div class="pa-head"><div>
            <h1>@if($ended){{ $onTrial ? 'Your free trial has ended' : 'Your subscription has ended' }}@else Subscription @endif</h1>
            <p>
                @if($ended)
                    <strong>{{ $tenant->name }}</strong>: everything you entered is safe.
                    {{ $locked ? 'Pay for a plan to continue working.' : 'You can keep working until online payment opens.' }}
                @elseif($end)
                    <strong>{{ $tenant->name }}</strong>: {{ $onTrial ? 'free trial' : 'paid' }} until <strong>{{ $tenant->localDate($end) }}</strong> ({{ $tenant->daysLeft() }} {{ \Illuminate\Support\Str::plural('day', $tenant->daysLeft()) }} left).
                    If you pay early, the new period starts after that date.
                @else
                    <strong>{{ $tenant->name }}</strong> has no payment due.
                @endif
            </p>
        </div></div>

        @if(! $canPay)
            <section class="pa-card"><h2>Ask your manager</h2><p>Only the hotel owner or manager can pay. {{ $locked ? 'You can continue as soon as they have paid.' : '' }}</p></section>
        @elseif(! $configured)
            <section class="pa-card"><h2>Online payment is not open yet</h2><p>Payment by mobile money is being set up. You don’t need to do anything now.</p></section>
        @else
            @if($pending)
                <section class="pa-card pa-pending" data-status-url="{{ route('billing.status', $pending->uuid) }}" aria-live="polite">
                    <h2>Check your phone</h2>
                    <p>We sent a payment request of <strong>TZS {{ number_format($pending->amount) }}</strong> to <strong>+{{ $pending->phone }}</strong>. Enter your mobile money PIN on that phone to approve it.</p>
                    <p class="pa-wait"><span class="pa-spinner" aria-hidden="true"></span> <span data-wait>Waiting for your payment…</span></p>
                    <form method="POST" action="{{ route('billing.resend', $pending->uuid) }}">@csrf<button class="pa-btn" type="submit">Send the prompt again</button></form>
                    <p class="pa-muted">Never share your PIN. This page updates by itself.</p>
                </section>
            @endif

            <details class="pa-card" @if(! $pending || $errors->any()) open @endif>
                <summary><h2>{{ $pending ? 'Use another number or plan' : 'Pay by mobile money' }}</h2></summary>
                @if($pending)<p class="pa-muted">Approve only one of the prompts. If you approve both, both are added to your subscription.</p>@endif
                @if($selected === false)<p>No plan fits what your hotel has now. Please contact {{ $platformName }}{{ config('saas.sales_email') ? ' at '.config('saas.sales_email') : '' }}.</p>@else
                <form method="POST" action="{{ route('billing.pay') }}" data-pay-form>
                    @csrf
                    <fieldset class="pa-plans"><legend>1. Choose your plan</legend>
                        @foreach($plans as $key => $plan)
                            <label @class(['pa-plan', 'pa-plan-off' => $plan['problem']])>
                                <input type="radio" name="plan" value="{{ $key }}" data-price="{{ $plan['price'] }}" required @checked(old('plan', $selected) === $key) @disabled($plan['problem'])>
                                <span><strong>{{ $plan['name'] }}</strong><b>TZS {{ number_format($plan['price']) }}</b> / month
                                <small>{{ $plan['hotels'] ?? 'Unlimited' }} {{ ($plan['hotels'] ?? 2) === 1 ? 'hotel' : 'hotels' }} · {{ $plan['rooms'] ?? 'Unlimited' }} rooms · {{ $plan['users'] ?? 'Unlimited' }} users</small>
                                @if($plan['problem'])<em>{{ $plan['problem'] }}</em>@endif</span>
                            </label>
                        @endforeach
                    </fieldset>
                    <div class="pa-form">
                        <label>2. How long<select name="months">@foreach(\App\Services\Billing\SubscriptionBilling::MONTHS as $months)<option value="{{ $months }}" @selected((int) old('months', 1) === $months)>{{ $months }} {{ $months === 1 ? 'month' : 'months' }}</option>@endforeach</select></label>
                        <label>3. Phone number to pay from<input type="tel" name="phone" required maxlength="30" autocomplete="tel" placeholder="0712 345 678" value="{{ old('phone', auth()->user()->phone ?: $tenant->phone) }}"></label>
                    </div>
                    <p class="pa-total">Total: <strong data-total></strong></p>
                    <button class="pa-btn pa-btn-primary pa-btn-big" type="submit">Send payment request to my phone</button>
                    <p class="pa-muted">Works with M-Pesa, Airtel Money, Mixx by Yas and Halotel. You approve with your PIN on your own phone.</p>
                </form>
                @endif
            </details>
        @endif

        @if($payments->isNotEmpty())
            <section class="pa-card"><h2>Payment history</h2>
                <div class="pa-table-wrap"><table class="pa-table"><thead><tr><th>Date</th><th>Plan</th><th>Amount</th><th>Phone</th><th>Status</th><th>Paid until</th></tr></thead><tbody>
                @foreach($payments as $payment)
                    <tr><td>{{ $tenant->localDate($payment->created_at) }}</td><td>{{ $payment->planName() }}<small>{{ $payment->months }} {{ $payment->months === 1 ? 'month' : 'months' }}</small></td><td>TZS {{ number_format($payment->amount) }}</td><td>+{{ $payment->phone }}</td><td>@include('billing.payment-status')</td><td>{{ $tenant->localDate($payment->period_end) ?: '—' }}</td></tr>
                @endforeach
                </tbody></table></div>
            </section>
        @endif

        @if($support = \App\Support\Branding::supportWhatsappUrl('Hello, I need help with the subscription of '.$tenant->name.'.'))
            <p class="pa-muted">Need help paying? <a href="{{ $support }}" target="_blank" rel="noopener">WhatsApp {{ config('saas.support_whatsapp') }}</a></p>
        @endif
    </main>
    <script>
        (() => {
            const form = document.querySelector('[data-pay-form]');
            if (form) {
                const update = () => {
                    const plan = form.querySelector('[name=plan]:checked');
                    form.querySelector('[data-total]').textContent = plan ? 'TZS ' + (plan.dataset.price * form.months.value).toLocaleString('en-US') : '—';
                };
                form.addEventListener('change', update);
                form.addEventListener('submit', () => { const b = form.querySelector('[type=submit]'); b.disabled = true; b.textContent = 'Sending…'; });
                update();
            }
            const pending = document.querySelector('[data-status-url]');
            if (pending) {
                const started = Date.now();
                const check = async () => {
                    try {
                        const response = await fetch(pending.dataset.statusUrl, {headers: {Accept: 'application/json'}});
                        if (response.status === 401) return location.reload();
                        const payment = await response.json();
                        if (response.ok && payment.status !== 'pending') return location.reload();
                    } catch (error) { /* offline: try again */ }
                    if (Date.now() - started > 120000) pending.querySelector('[data-wait]').textContent = 'Still waiting. If no prompt appeared, send it again or use another number.';
                    setTimeout(check, 5000);
                };
                setTimeout(check, 5000);
            }
        })();
    </script>
</body>
</html>
