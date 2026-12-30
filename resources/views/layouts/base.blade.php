<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Laravel') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

    <link rel="icon" href="{{ asset('images/favicon.ico') }}" type="image/x-icon">
    <link rel="shortcut icon" href="{{ asset('images/favicon.ico') }}" type="image/x-icon">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <script>
    window.APP_PRICING = @json(config('pricing'));
    window.APP_CURRENCY = @json($detectedCurrency ?? 'KES');
    window.APP_RATES = @json(($currencyRates ?? ['rates' => ['KES' => 1]])['rates']);
    window.APP_CURRENCY_META = @json($currencySymbols ?? ['KES' => 'KSh']);
    window.APP_CURRENCY_MINOR_UNITS = @json($currencyMinorUnits ?? ['KES' => 2]);
    </script>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css" />

    <style>
        /* Smooth Mobile Menu Transition Classes */
        #mobile-menu {
            transition: opacity 0.3s ease-in-out, transform 0.3s ease-in-out, visibility 0.3s;
        }
        .menu-hidden {
            opacity: 0;
            transform: translateY(-10px);
            visibility: hidden;
            pointer-events: none; /* Prevents clicking when hidden */
        }
        .menu-visible {
            opacity: 1;
            transform: translateY(0);
            visibility: visible;
            pointer-events: auto;
        }
    </style>
</head>
<body class="font-sans antialiased bg-slate-50">

     

    <nav class="fixed top-0 left-0 right-0 z-50 bg-white backdrop-blur-md border-b border-slate-200 shadow-sm">
        <div class="max-w-7xl mx-auto px-4 sm:px-6">
            <div class="flex items-center justify-between h-16 md:h-20 transition-all duration-300">
                
                <div class="flex items-center gap-2 flex-shrink-0">
                    <a href="{{ route('home') }}"
                       class="flex items-center gap-2 px-3 py-1 rounded-lg
                              text-xl font-bold tracking-tight text-green-700
                              hover:bg-green-50 transition transform hover:scale-105">
                        <span>ARTCARD</span>
                    </a>
                </div>

                <div class="hidden md:flex items-center space-x-2">
                   @php
                        $navLinks = [
                            [
                                'label' => 'Portraits',
                                'icon' => 'fa-images',
                                'route' => 'home',
                                'active' => ['home']
                            ],
                            [
                                'label' => 'Decor',
                                'icon' => 'fa-wand-magic-sparkles',
                                'route' => 'decor.index',
                                'active' => ['decor.*']
                            ],
                            [
                                'label' => 'Samples',
                                'icon' => 'fa-clone',
                                'route' => 'sample-images.index',
                                'active' => ['sample-images.*', 'sample-decor.*']
                            ],
                        ];
                        @endphp

                  
                        

                        @foreach($navLinks as $link)
                            <a href="{{ route($link['route']) }}"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-sm font-semibold transition-all duration-200
                            {{ request()->routeIs(...$link['active'])
                                    ? 'bg-green-600 text-white shadow-md shadow-green-200'
                                    : 'text-slate-600 hover:bg-green-50 hover:text-green-700' }}">
                                <i class="fa-solid {{ $link['icon'] }} text-xs" aria-hidden="true"></i>{{ $link['label'] }}
                            </a>
                        @endforeach

                </div>

                <div class="flex items-center gap-3 md:gap-5">
                    <form method="POST" action="{{ route('currency.update') }}" class="hidden md:block">
                        @csrf
                        <label for="site-currency-select" class="sr-only">Display currency</label>
                        <select id="site-currency-select" name="currency" class="rounded-xl border-slate-200 bg-slate-50 py-2 pl-3 pr-8 text-sm font-semibold text-slate-700 focus:border-green-500 focus:ring-green-500" aria-label="Display currency">
                            <option value="AUTO">Auto · {{ $detectedCurrency ?? 'KES' }}</option>
                            @foreach($supportedCurrencies ?? [] as $code => $label)
                                <option value="{{ $code }}" @selected(($detectedCurrency ?? 'KES') === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </form>
                    @if(!auth()->check() || auth()->user()->hasRole('client', 'web'))
                        <a href="{{ auth()->check() ? route('client.cart.index') : route('cart.index') }}"
                           class="group relative inline-flex items-center gap-2 rounded-xl px-3 py-2 text-slate-600 transition hover:bg-green-50 hover:text-green-700" aria-label="Open cart">
                            <i class="fas fa-shopping-bag text-lg group-hover:scale-105 transition-transform"></i>
                            <span class="text-sm font-semibold">Cart</span>
                            <span id="site-cart-count" class="hidden min-w-5 rounded-full bg-emerald-700 px-1.5 text-center text-[11px] font-bold leading-5 text-white">0</span>
                        </a>
                    @endif

                    <button type="button" 
                            id="mobile-menu-button"
                            class="md:hidden inline-flex items-center justify-center p-2 rounded-lg 
                                   text-slate-600 hover:text-green-600 hover:bg-green-50 
                                   focus:outline-none transition-colors duration-200"
                            aria-controls="mobile-menu" 
                            aria-expanded="false">
                        <span class="sr-only">Open main menu</span>
                        <svg class="block h-6 w-6 transition-transform duration-300" id="menu-icon-hamburger" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                        </svg>
                        <svg class="hidden h-6 w-6 transition-transform duration-300 rotate-90" id="menu-icon-close" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        <div id="mobile-menu" 
             class="md:hidden absolute top-[64px] md:top-[80px] left-0 w-full 
                    bg-white border-b border-slate-100 shadow-xl 
                    menu-hidden">
            
            <div class="px-4 pt-2 pb-6 space-y-2">
            <form method="POST" action="{{ route('currency.update') }}" class="px-2 pb-2 md:hidden">
                @csrf
                <label for="mobile-currency-select" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">Display currency</label>
                <select id="mobile-currency-select" name="currency" class="w-full rounded-xl border-slate-200 bg-slate-50 py-2 text-sm font-semibold text-slate-700">
                    <option value="AUTO">Auto · {{ $detectedCurrency ?? 'KES' }}</option>
                    @foreach($supportedCurrencies ?? [] as $code => $label)
                        <option value="{{ $code }}" @selected(($detectedCurrency ?? 'KES') === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </form>
            @foreach($navLinks as $link)
                <a href="{{ route($link['route']) }}"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-sm font-semibold transition-all duration-200
                {{ request()->routeIs(...$link['active'])
                        ? 'bg-green-600 text-white shadow-md shadow-green-200'
                        : 'text-slate-600 hover:bg-green-50 hover:text-green-700' }}">
                    <i class="fa-solid {{ $link['icon'] }} text-xs" aria-hidden="true"></i>{{ $link['label'] }}
                </a>
            @endforeach

            </div>
        </div>
    </nav>

    <main class="pt-[70px] md:pt-[90px] min-h-screen">
        @yield('content')
    </main>

    <footer class="border-t border-slate-200 bg-white px-4 py-3 text-center text-[11px] text-slate-500">
        Currency reference rates by <a href="https://www.exchangerate-api.com" target="_blank" rel="noopener" class="font-medium text-slate-600 underline">ExchangeRate-API</a>. Checkout prices are locked to the rate date shown on the order receipt.
    </footer>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const button = document.getElementById('mobile-menu-button');
            const menu = document.getElementById('mobile-menu');
            const hamburgerIcon = document.getElementById('menu-icon-hamburger');
            const closeIcon = document.getElementById('menu-icon-close');
            let isMenuOpen = false;

            const currencySelects = [
                document.getElementById('site-currency-select'),
                document.getElementById('mobile-currency-select'),
                document.getElementById('currency-select'),
            ].filter(Boolean);
            const storedCurrency = localStorage.getItem('preferredCurrency');
            const currency = storedCurrency && window.APP_RATES[storedCurrency]
                ? storedCurrency
                : (window.APP_CURRENCY || 'KES');
            currencySelects.forEach(select => {
                if ([...select.options].some(option => option.value === currency)) select.value = currency;
                select.addEventListener('change', () => {
                    const selected = select.value;
                    if (selected === 'AUTO') localStorage.removeItem('preferredCurrency');
                    else localStorage.setItem('preferredCurrency', selected);
                    currencySelects.forEach(other => {
                        if ([...other.options].some(option => option.value === selected)) other.value = selected;
                    });
                    window.dispatchEvent(new CustomEvent('artcard:currency-changed', { detail: { currency: selected === 'AUTO' ? window.APP_CURRENCY : selected } }));
                    if (select.form?.action.includes('/currency')) select.form.requestSubmit();
                });
            });

            const cartCount = document.getElementById('site-cart-count');
            if (cartCount) {
                const count = ['portraitSelections', 'decorSelections'].reduce((total, key) => {
                    try {
                        return total + Object.values(JSON.parse(localStorage.getItem(key) || '{}'))
                            .reduce((sum, qty) => sum + Number(qty || 0), 0);
                    } catch (_) { return total; }
                }, 0);
                cartCount.textContent = count > 99 ? '99+' : String(count);
                cartCount.classList.toggle('hidden', count === 0);
            }

            button.addEventListener('click', function (e) {
                e.stopPropagation(); // Prevent immediate closing when clicking button
                toggleMenu();
            });

            // Close menu when clicking outside
            document.addEventListener('click', function(e) {
                if (isMenuOpen && !menu.contains(e.target) && !button.contains(e.target)) {
                    closeMenu();
                }
            });

            function toggleMenu() {
                isMenuOpen = !isMenuOpen;
                updateMenuState();
            }

            function closeMenu() {
                isMenuOpen = false;
                updateMenuState();
            }

            function updateMenuState() {
                if (isMenuOpen) {
                    // Open State
                    menu.classList.remove('menu-hidden');
                    menu.classList.add('menu-visible');
                    
                    // Icon Swap
                    hamburgerIcon.classList.add('hidden');
                    closeIcon.classList.remove('hidden');
                    closeIcon.classList.add('block');
                    
                    button.setAttribute('aria-expanded', 'true');
                } else {
                    // Closed State
                    menu.classList.remove('menu-visible');
                    menu.classList.add('menu-hidden');
                    
                    // Icon Swap
                    hamburgerIcon.classList.remove('hidden');
                    closeIcon.classList.add('hidden');
                    closeIcon.classList.remove('block');
                    
                    button.setAttribute('aria-expanded', 'false');
                }
            }
        });
    </script>
</body>
</html>
