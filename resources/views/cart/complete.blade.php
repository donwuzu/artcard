@extends('layouts.base')

@section('title', 'Order received | ArtCard')

@section('content')
@if($paymentAttempt && in_array($paymentAttempt->status, ['initiating', 'pending'], true))
    <meta http-equiv="refresh" content="20">
@endif
<main class="mx-auto max-w-3xl px-4 py-12 sm:px-6 lg:py-20">
    <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xl shadow-slate-200/60">
        <div class="bg-gradient-to-br from-emerald-700 to-teal-600 px-6 py-10 text-center text-white sm:px-10">
            <span class="mx-auto grid h-16 w-16 place-items-center rounded-2xl bg-white/15 text-3xl"><i class="fa-solid fa-check" aria-hidden="true"></i></span>
            <h1 class="mt-5 text-3xl font-bold">Your order is recorded</h1>
            <p class="mt-2 text-emerald-50">We’ve saved your order details. Continue to WhatsApp to coordinate payment and delivery.</p>
        </div>
        <div class="p-6 sm:p-10">
            @if($errors->any())
                <div class="mb-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800" role="alert">
                    <ul class="list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif
            <div class="space-y-4">
                @foreach($orders as $order)
                    <article class="rounded-2xl border border-slate-200 bg-slate-50 p-4 sm:p-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Order reference</p><p class="mt-1 font-mono text-lg font-bold text-slate-900">{{ $order->order_number }}</p></div>
                            <span class="rounded-full px-3 py-1 text-xs font-semibold capitalize {{ $order->payment_status === 'paid' ? 'bg-emerald-100 text-emerald-800' : ($order->payment_status === 'failed' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">{{ $order->payment_status }}</span>
                        </div>
                        <ul class="mt-4 space-y-2 border-t border-slate-200 pt-4 text-sm">
                            @foreach($order->item_snapshot ?? [] as $item)
                                <li class="flex justify-between gap-4"><span class="text-slate-600">{{ $item['title'] }} × {{ $item['quantity'] }}</span><span class="font-medium text-slate-900">{{ $item['currency'] }} {{ number_format((float) $item['line_total'], 2) }}</span></li>
                            @endforeach
                        </ul>
                        <div class="mt-4 flex justify-between border-t border-slate-200 pt-4 font-semibold"><span>Total recorded</span><span>{{ $order->currency }} {{ number_format((float) $order->total_price, 2) }}</span></div>
                    </article>
                @endforeach
            </div>
            <p class="mt-4 text-xs text-slate-500">Currency conversion was recorded at 1 KES = {{ number_format((float) $orders->first()->exchange_rate, 8) }} {{ $orders->first()->currency }} ({{ $orders->first()->rate_source }}, {{ $orders->first()->rate_date?->toDateString() ?? 'legacy order' }}).</p>
            @php
                $orderCurrency = $orders->first()->currency;
                $allPaid = $orders->every(fn ($order) => $order->payment_status === 'paid');
                $airtelCurrencies = ['KES', 'UGX', 'TZS', 'RWF'];
                $paymentAmount = (float) $orders->sum(fn ($order) => (float) $order->total_price);
            @endphp

            @if(!$allPaid)
                <section class="mt-7 rounded-2xl border border-sky-200 bg-sky-50 p-5 sm:p-6">
                    <div class="flex items-start gap-3">
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-white text-sky-700 shadow-sm"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i></span>
                        <div>
                            <h2 class="font-semibold text-slate-900">Pay this order</h2>
                            <p class="mt-1 text-sm text-slate-600">Choose a mobile money option. The saved order total is {{ $orderCurrency }} {{ number_format($paymentAmount, 2) }}.</p>
                        </div>
                    </div>
                    @if($paymentAttempt && in_array($paymentAttempt->status, ['initiating', 'pending'], true))
                        <p class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900"><i class="fa-regular fa-clock mr-1" aria-hidden="true"></i> Payment status: {{ ucfirst($paymentAttempt->status) }}. Approve the prompt on your phone. This page refreshes automatically. Amount requested: {{ $paymentAttempt->currency }} {{ number_format((float) $paymentAttempt->amount, 2) }}.</p>
                    @elseif($paymentAttempt && $paymentAttempt->status === 'failed')
                        <p class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">The previous payment attempt did not complete. You can retry below.</p>
                    @endif

                    <div class="mt-5 grid gap-3 sm:grid-cols-2">
                        @if($orderCurrency === 'KES')
                            <form method="POST" action="{{ route('payments.initiate', ['reference' => request()->route('reference')]) }}" class="rounded-xl border border-slate-200 bg-white p-4">
                                @csrf
                                <input type="hidden" name="provider" value="mpesa_stk">
                                <label class="block text-sm font-semibold text-slate-800">M-Pesa STK
                                    <input name="phone" type="tel" value="{{ old('phone', $orders->first()->phone) }}" required placeholder="07xx xxx xxx" class="mt-2 w-full rounded-lg border-slate-300 px-3 py-2.5 font-normal focus:border-emerald-500 focus:ring-emerald-500">
                                </label>
                                <button type="submit" @disabled($paymentAttempt && in_array($paymentAttempt->status, ['initiating', 'pending'], true)) class="mt-3 inline-flex w-full items-center justify-center gap-2 rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-50"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i> Send M-Pesa prompt</button>
                            </form>
                        @endif

                        @if(in_array($orderCurrency, $airtelCurrencies, true))
                            <form method="POST" action="{{ route('payments.initiate', ['reference' => request()->route('reference')]) }}" class="rounded-xl border border-slate-200 bg-white p-4">
                                @csrf
                                <input type="hidden" name="provider" value="airtel_money">
                                <label class="block text-sm font-semibold text-slate-800">Airtel Money · {{ $orderCurrency }}
                                    <input name="phone" type="tel" value="{{ old('phone', $orders->first()->phone) }}" required placeholder="Mobile number" class="mt-2 w-full rounded-lg border-slate-300 px-3 py-2.5 font-normal focus:border-rose-500 focus:ring-rose-500">
                                </label>
                                <button type="submit" @disabled($paymentAttempt && in_array($paymentAttempt->status, ['initiating', 'pending'], true)) class="mt-3 inline-flex w-full items-center justify-center gap-2 rounded-lg bg-rose-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-rose-700 disabled:cursor-not-allowed disabled:opacity-50"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i> Send Airtel prompt</button>
                            </form>
                        @endif
                    </div>
                    <p class="mt-3 text-xs text-slate-500">The page will show payment as complete only after the provider confirms settlement. Never share your mobile money PIN.</p>
                </section>
            @endif

            @if($whatsappUrl)
                <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="mt-7 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 py-3.5 font-semibold text-white transition hover:bg-emerald-800"><i class="fa-brands fa-whatsapp text-xl" aria-hidden="true"></i> Continue to WhatsApp</a>
            @endif
            <a href="{{ route('home') }}" class="mt-3 inline-flex w-full items-center justify-center gap-2 rounded-xl border border-slate-200 px-5 py-3 font-semibold text-slate-700 transition hover:bg-slate-50"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to shopping</a>
        </div>
    </section>
</main>
@endsection
