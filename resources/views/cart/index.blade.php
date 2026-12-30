@extends('layouts.base')

@section('title', 'Your Cart | ArtCard')

@section('content')
<section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:py-12">
    <div class="mb-8 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="mb-2 text-sm font-semibold uppercase tracking-[0.18em] text-emerald-700">Review and checkout</p>
            <h1 class="text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">Your cart</h1>
            <p class="mt-2 max-w-2xl text-slate-600">Check your items and delivery details. We’ll save an order receipt before opening WhatsApp to confirm delivery.</p>
        </div>
        <a href="{{ route('home') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition hover:border-emerald-300 hover:text-emerald-700">
            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Continue shopping
        </a>
    </div>

    @if($errors->any())
        <div class="mb-6 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800" role="alert">
            <p class="font-semibold">Please review the checkout details.</p>
            <ul class="mt-2 list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form id="cart-order-form" method="POST" action="{{ route('cart.store') }}" class="grid items-start gap-6 lg:grid-cols-[minmax(0,1.45fr)_minmax(320px,.8fr)]">
        @csrf
        <input type="hidden" id="currencyInput" name="currency" value="{{ $detectedCurrency ?? 'KES' }}">
        <input type="hidden" name="checkout_reference" value="{{ $checkoutReference }}">
        <input type="hidden" name="portraitSelections" id="portraitSelectionsInput">
        <input type="hidden" name="decorSelections" id="decorSelectionsInput">

        <div class="space-y-5">
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4 sm:px-6">
                    <div class="flex items-center gap-3">
                        <span class="grid h-10 w-10 place-items-center rounded-xl bg-emerald-50 text-emerald-700"><i class="fa-regular fa-image" aria-hidden="true"></i></span>
                        <div><h2 class="font-semibold text-slate-900">Portraits</h2><p class="text-xs text-slate-500">Custom portrait prints</p></div>
                    </div>
                    <span id="portrait-count" class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">0 items</span>
                </div>
                <div id="portrait-lines" class="divide-y divide-slate-100"></div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4 sm:px-6">
                    <div class="flex items-center gap-3">
                        <span class="grid h-10 w-10 place-items-center rounded-xl bg-violet-50 text-violet-700"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i></span>
                        <div><h2 class="font-semibold text-slate-900">Custom decor</h2><p class="text-xs text-slate-500">Decor and clock designs</p></div>
                    </div>
                    <span id="decor-count" class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">0 items</span>
                </div>
                <div id="decor-lines" class="divide-y divide-slate-100"></div>
            </section>

            <div id="preview-error" class="hidden rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="status"></div>
        </div>

        <aside class="space-y-5 lg:sticky lg:top-24">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="mb-5 flex items-center gap-3">
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-sky-50 text-sky-700"><i class="fa-regular fa-address-card" aria-hidden="true"></i></span>
                    <div><h2 class="font-semibold text-slate-900">Delivery details</h2><p class="text-xs text-slate-500">We’ll use these for your order</p></div>
                </div>
                <div class="space-y-4">
                    <label class="block text-sm font-medium text-slate-700">Full name <span class="text-rose-600">*</span>
                        <input name="name" value="{{ old('name', auth()->user()?->name) }}" autocomplete="name" required maxlength="255" class="mt-1.5 w-full rounded-xl border-slate-300 px-3.5 py-3 text-slate-900 shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
                    </label>
                    <label class="block text-sm font-medium text-slate-700">Phone number <span class="text-rose-600">*</span>
                        <input name="phone" value="{{ old('phone') }}" type="tel" autocomplete="tel" required maxlength="20" placeholder="+254 7xx xxx xxx" class="mt-1.5 w-full rounded-xl border-slate-300 px-3.5 py-3 text-slate-900 shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
                    </label>
                    <label class="block text-sm font-medium text-slate-700">Email for your receipt
                        <input name="email" value="{{ old('email', auth()->user()?->email) }}" type="email" autocomplete="email" maxlength="255" placeholder="you@example.com" class="mt-1.5 w-full rounded-xl border-slate-300 px-3.5 py-3 text-slate-900 shadow-sm focus:border-emerald-500 focus:ring-emerald-500">
                    </label>
                    <label class="block text-sm font-medium text-slate-700">Delivery location <span class="text-rose-600">*</span>
                        <textarea name="location" required maxlength="255" rows="2" placeholder="Town, neighbourhood, or delivery instructions" class="mt-1.5 w-full resize-y rounded-xl border-slate-300 px-3.5 py-3 text-slate-900 shadow-sm focus:border-emerald-500 focus:ring-emerald-500">{{ old('location') }}</textarea>
                    </label>
                </div>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <h2 class="mb-5 flex items-center gap-2 font-semibold text-slate-900"><i class="fa-solid fa-receipt text-emerald-700" aria-hidden="true"></i> Order summary</h2>
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between gap-4 text-slate-600"><dt>Portraits</dt><dd id="portrait-subtotal" class="font-medium text-slate-900">—</dd></div>
                    <div class="flex justify-between gap-4 text-slate-600"><dt>Custom decor</dt><dd id="decor-subtotal" class="font-medium text-slate-900">—</dd></div>
                    <div class="flex justify-between gap-4 text-slate-600"><dt>Delivery</dt><dd id="delivery-fee" class="font-medium text-slate-900">—</dd></div>
                </dl>
                <div class="my-5 border-t border-dashed border-slate-200"></div>
                <div class="flex items-end justify-between gap-4"><span class="font-semibold text-slate-900">Total due</span><span id="total" class="text-2xl font-bold tracking-tight text-emerald-700">—</span></div>
                <p class="mt-2 text-xs text-slate-500">Your total is recorded in the selected currency. Payment is confirmed with our team after checkout.</p>
                <button id="checkout-button" type="submit" class="mt-6 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 py-3.5 font-semibold text-white shadow-sm transition hover:bg-emerald-800 focus:outline-none focus:ring-4 focus:ring-emerald-200 disabled:cursor-not-allowed disabled:opacity-50">
                    <i class="fa-brands fa-whatsapp text-lg" aria-hidden="true"></i> Place order and continue
                </button>
                <p class="mt-3 flex items-center justify-center gap-1.5 text-center text-xs text-slate-500"><i class="fa-solid fa-lock text-emerald-700" aria-hidden="true"></i> Your details are used to process this order.</p>
            </section>
        </aside>
    </form>
</section>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('cart-order-form');
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const currencyInput = document.getElementById('currencyInput');
    const button = document.getElementById('checkout-button');
    const selections = {
        portraits: JSON.parse(localStorage.getItem('portraitSelections') || '{}'),
        decors: JSON.parse(localStorage.getItem('decorSelections') || '{}'),
    };
    const savedCurrency = localStorage.getItem('preferredCurrency');
    let activeCurrency = savedCurrency && window.APP_RATES[savedCurrency]
        ? savedCurrency
        : (window.APP_CURRENCY || 'KES');

    const money = value => `${window.APP_CURRENCY_META[activeCurrency] || activeCurrency} ${Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: Number(window.APP_CURRENCY_MINOR_UNITS[activeCurrency] ?? 2) })}`;
    const plural = count => `${count} ${count === 1 ? 'item' : 'items'}`;

    function renderLines(elementId, items, storageKey) {
        const container = document.getElementById(elementId);
        container.replaceChildren();
        const count = items.reduce((sum, item) => sum + item.quantity, 0);
        document.getElementById(storageKey === 'portraitSelections' ? 'portrait-count' : 'decor-count').textContent = plural(count);

        if (!items.length) {
            const empty = document.createElement('div');
            empty.className = 'px-5 py-8 text-center sm:px-6';
            empty.innerHTML = '<span class="mx-auto grid h-11 w-11 place-items-center rounded-full bg-slate-100 text-slate-400"><i class="fa-solid fa-basket-shopping" aria-hidden="true"></i></span>';
            const message = document.createElement('p');
            message.className = 'mt-3 text-sm text-slate-500';
            message.textContent = 'No items in this section yet.';
            empty.append(message);
            container.append(empty);
            return;
        }

        for (const item of items) {
            const row = document.createElement('div');
            row.className = 'flex flex-wrap items-center gap-3 px-5 py-4 sm:px-6';
            const info = document.createElement('div');
            info.className = 'min-w-0 flex-1';
            const name = document.createElement('p');
            name.className = 'truncate text-sm font-semibold text-slate-900';
            name.textContent = item.title;
            const details = document.createElement('p');
            details.className = 'mt-1 text-xs text-slate-500';
            details.textContent = `${money(item.unit_price)} each`;
            info.append(name, details);

            const quantity = document.createElement('input');
            quantity.type = 'number'; quantity.min = '1'; quantity.max = '1000'; quantity.value = item.quantity;
            quantity.setAttribute('aria-label', `Quantity for ${item.title}`);
            quantity.className = 'w-20 rounded-lg border-slate-300 px-2 py-2 text-center text-sm focus:border-emerald-500 focus:ring-emerald-500';
            quantity.addEventListener('change', () => {
                const value = Math.min(1000, Math.max(1, Number.parseInt(quantity.value, 10) || 1));
                selections[storageKey === 'portraitSelections' ? 'portraits' : 'decors'][item.product_id] = value;
                localStorage.setItem(storageKey, JSON.stringify(selections[storageKey === 'portraitSelections' ? 'portraits' : 'decors']));
                refresh();
            });

            const subtotal = document.createElement('p');
            subtotal.className = 'w-24 text-right text-sm font-semibold text-slate-900';
            subtotal.textContent = money(item.line_total);
            const remove = document.createElement('button');
            remove.type = 'button'; remove.className = 'rounded-lg p-2 text-slate-400 transition hover:bg-rose-50 hover:text-rose-700';
            remove.setAttribute('aria-label', `Remove ${item.title}`);
            remove.innerHTML = '<i class="fa-regular fa-trash-can" aria-hidden="true"></i>';
            remove.addEventListener('click', () => {
                const key = storageKey === 'portraitSelections' ? 'portraits' : 'decors';
                delete selections[key][item.product_id];
                localStorage.setItem(storageKey, JSON.stringify(selections[key]));
                refresh();
            });
            row.append(info, quantity, subtotal, remove);
            container.append(row);
        }
    }

    async function refresh() {
        const preferred = localStorage.getItem('preferredCurrency');
        activeCurrency = preferred && window.APP_RATES[preferred] ? preferred : (window.APP_CURRENCY || activeCurrency);
        currencyInput.value = activeCurrency;
        document.getElementById('portraitSelectionsInput').value = JSON.stringify(selections.portraits);
        document.getElementById('decorSelectionsInput').value = JSON.stringify(selections.decors);
        button.disabled = true;

        try {
            const response = await fetch(@json(route('cart.preview')), {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token},
                body: JSON.stringify({currency: activeCurrency, portraitSelections: JSON.stringify(selections.portraits), decorSelections: JSON.stringify(selections.decors)}),
            });
            if (!response.ok) throw new Error('We could not load your current prices. Refresh and try again.');
            const quote = await response.json();
            renderLines('portrait-lines', quote.portraits, 'portraitSelections');
            renderLines('decor-lines', quote.decors, 'decorSelections');
            document.getElementById('portrait-subtotal').textContent = money(quote.portrait_subtotal);
            document.getElementById('decor-subtotal').textContent = money(quote.decor_subtotal);
            document.getElementById('delivery-fee').textContent = money(quote.delivery_fee);
            document.getElementById('total').textContent = money(quote.total);
            document.getElementById('preview-error').classList.add('hidden');
            button.disabled = quote.portraits.length + quote.decors.length === 0;
        } catch (error) {
            const alert = document.getElementById('preview-error');
            alert.textContent = error.message;
            alert.classList.remove('hidden');
        }
    }

    window.addEventListener('artcard:currency-changed', refresh);
    form.addEventListener('submit', event => {
        if (button.disabled) event.preventDefault();
    });
    refresh();
});
</script>
@endsection
