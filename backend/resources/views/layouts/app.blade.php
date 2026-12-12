<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script>window.APP_BASE = @json(request()->getBaseUrl());</script>
    <title>NISI'S Transfert - @yield('title', 'Dashboard')</title>
    
    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Tailwind CSS (CDN for Prototype) -->

    <!-- Inline Edit CSS -->
    <link href="{{ asset('css/inline-edit.css') }}" rel="stylesheet">
    
    <script src="https://cdn.tailwindcss.com"></script>
    @include('partials.brand')
    
    <style>
        body { font-family: 'Inter', sans-serif; }

        /* ---------- Téléphone (< 640 px) ---------- */
        @media (max-width: 639px) {
            table th, table td { padding: .6rem .75rem !important; }

            /* Tableaux en cartes : une ligne = une carte, chaque cellule précédée de son intitulé */
            table.rt thead { display: none; }
            table.rt, table.rt tbody, table.rt tr { display: block; width: 100%; }
            table.rt tr { border-bottom: 1px solid #f3f4f6; padding: .5rem 0; }
            table.rt td { display: flex !important; justify-content: flex-end; align-items: center; gap: .75rem;
                          padding: .3rem 1rem !important; white-space: normal; text-align: right; }
            table.rt td::before { content: attr(data-label); flex-shrink: 0; margin-right: auto; text-align: left; font-size: .7rem;
                                  font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: #6b7280; }
            table.rt td[colspan] { justify-content: center; }
            table.rt td[colspan]::before { content: none; }
            .stat-value { font-size: 1.1rem !important; line-height: 1.5rem !important; }
        }
        /* Menu latéral : tiroir sur téléphone/tablette, fixe sur ordinateur */
        @media (max-width: 767px) {
            #sidebar { position: fixed; inset: 0 auto 0 0; z-index: 50; transform: translateX(-100%); transition: transform .25s ease; }
            body.sidebar-open #sidebar { transform: translateX(0); }
            body.sidebar-open #sidebar-overlay { display: block; }
            body.sidebar-open { overflow: hidden; }
        }
        .glass-effect {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
        }
    </style>
    @stack('styles')
</head>
<body class="bg-gray-50 text-gray-800">

    <div class="flex h-screen overflow-hidden">
        
        <!-- Sidebar -->
        <!-- Fond sombre derrière le menu ouvert (téléphone) -->
        <div id="sidebar-overlay" class="hidden fixed inset-0 bg-black bg-opacity-50 z-40 md:hidden" onclick="toggleSidebar(false)"></div>

        <aside id="sidebar" class="w-72 md:w-64 bg-dark text-white flex-shrink-0 flex flex-col">
            <div class="h-16 flex items-center justify-between md:justify-center px-4 border-b border-white/10">
                <a href="{{ url('/dashboard') }}" class="flex items-center gap-2.5 min-w-0">
                    <img src="{{ asset('images/logo.png') }}" alt="NISI'S Transfert" class="w-9 h-9 flex-shrink-0 rounded-full bg-white p-0.5">
                    <span class="text-base lg:text-lg font-bold tracking-wide whitespace-nowrap">NISI'S <span class="text-primary">TRANSFERT</span></span>
                </a>
                <button type="button" onclick="toggleSidebar(false)" class="md:hidden p-2 text-gray-400 hover:text-white" aria-label="Fermer le menu">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
            
            <nav class="flex-1 px-4 py-6 space-y-2 overflow-y-auto">
                <a href="{{ url('/dashboard') }}" class="flex items-center px-4 py-3 {{ request()->is('dashboard') ? 'bg-white/10 text-white border-l-4 border-primary' : 'text-navy-100/80 hover:bg-white/10 hover:text-white border-l-4 border-transparent' }} rounded-lg transition-colors">
                    <svg class="w-6 h-6 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"></path></svg>
                    {{ __('Dashboard') }}
                </a>
                <a href="{{ url('/clients') }}" class="flex items-center px-4 py-3 {{ request()->is('clients*') ? 'bg-white/10 text-white border-l-4 border-primary' : 'text-navy-100/80 hover:bg-white/10 hover:text-white border-l-4 border-transparent' }} rounded-lg transition-colors">
                    <svg class="w-6 h-6 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                    {{ __('Clients') }}
                </a>
                <a href="{{ url('/transactions') }}" class="flex items-center px-4 py-3 {{ (request()->is('transactions*') && !request()->is('transactions/history*')) ? 'bg-white/10 text-white border-l-4 border-primary' : 'text-navy-100/80 hover:bg-white/10 hover:text-white border-l-4 border-transparent' }} rounded-lg transition-colors">
                    <svg class="w-6 h-6 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                    {{ __('Transactions') }}
                </a>
                <a href="{{ route('transactions.index') }}" class="flex items-center px-4 py-3 {{ request()->is('transactions/history*') ? 'bg-white/10 text-white border-l-4 border-primary' : 'text-navy-100/80 hover:bg-white/10 hover:text-white border-l-4 border-transparent' }} rounded-lg transition-colors">
                    <svg class="w-6 h-6 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path></svg>
                    {{ __('History') }}
                </a>
                
                <!-- Settings Section (admin uniquement : tarifs, pays, utilisateurs) -->
                @if(auth()->user()->role === 'admin')
                <div class="pt-4 mt-4 border-t border-white/10">
                    <p class="px-4 text-xs font-semibold text-navy-200 uppercase tracking-wider mb-2">{{ __('Settings') }}</p>
                    <a href="{{ url('/tariffs') }}" class="flex items-center px-4 py-3 {{ request()->is('tariffs*') ? 'bg-white/10 text-white border-l-4 border-primary' : 'text-navy-100/80 hover:bg-white/10 hover:text-white border-l-4 border-transparent' }} rounded-lg transition-colors">
                        <svg class="w-6 h-6 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        {{ __('Tariffs & Fees') }}
                    </a>
                    <a href="{{ url('/settings/countries') }}" class="flex items-center px-4 py-3 {{ request()->is('settings/countries*') ? 'bg-white/10 text-white border-l-4 border-primary' : 'text-navy-100/80 hover:bg-white/10 hover:text-white border-l-4 border-transparent' }} rounded-lg transition-colors">
                        <svg class="w-6 h-6 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        {{ __('Countries') }}
                    </a>
                    <a href="{{ url('/settings/transfer-modes') }}" class="flex items-center px-4 py-3 {{ request()->is('settings/transfer-modes*') ? 'bg-white/10 text-white border-l-4 border-primary' : 'text-navy-100/80 hover:bg-white/10 hover:text-white border-l-4 border-transparent' }} rounded-lg transition-colors">
                        <svg class="w-6 h-6 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path></svg>
                        {{ __('Transfer modes') }}
                    </a>
                    <a href="{{ url('/settings/users') }}" class="flex items-center px-4 py-3 {{ request()->is('settings/users*') ? 'bg-white/10 text-white border-l-4 border-primary' : 'text-navy-100/80 hover:bg-white/10 hover:text-white border-l-4 border-transparent' }} rounded-lg transition-colors">
                        <svg class="w-6 h-6 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                        {{ __('Users') }}
                    </a>
                </div>
                @endif
            </nav>

            <div class="p-4 border-t border-white/10">
                <div class="sm:hidden flex items-center gap-2 mb-4">
                    <span class="text-xs text-gray-400 uppercase tracking-wider">Langue</span>
                    <a href="{{ route('lang.switch', 'fr') }}" class="px-3 py-1 rounded text-sm {{ app()->getLocale() == 'fr' ? 'bg-gray-700 text-white' : 'text-gray-400' }}">FR</a>
                    <a href="{{ route('lang.switch', 'en') }}" class="px-3 py-1 rounded text-sm {{ app()->getLocale() == 'en' ? 'bg-gray-700 text-white' : 'text-gray-400' }}">EN</a>
                </div>
                <div class="flex items-center">
                    <a href="{{ url('/profile') }}" title="{{ __('My profile') }}" class="bg-primary rounded-full w-10 h-10 flex-shrink-0 flex items-center justify-center text-white font-bold hover:ring-2 hover:ring-white/40">{{ strtoupper(mb_substr(auth()->user()->name ?? 'A', 0, 1)) }}</a>
                    <div class="ml-3 min-w-0">
                        <a href="{{ url('/profile') }}" class="block text-sm font-medium text-white hover:underline truncate">{{ auth()->user()->name ?? 'Admin' }}</a>
                        <a href="{{ url('/profile') }}" class="text-xs {{ request()->is('profile') ? 'text-white' : 'text-gray-400 hover:text-white' }} transition-colors mr-2">{{ __('My profile') }}</a>
                        <form action="{{ route('logout') }}" method="POST" class="inline">
                            @csrf
                            <button type="submit" class="text-xs text-gray-400 hover:text-white transition-colors">{{ __('Logout') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        </aside>

        <!-- Main Content -->
        <main class="flex-1 min-w-0 overflow-x-hidden overflow-y-auto bg-gray-50">
            <!-- Topbar -->
            <header class="bg-white shadow-sm glass-effect sticky top-0 z-30">
                <div class="max-w-7xl mx-auto py-3 sm:py-4 px-3 sm:px-6 lg:px-8 flex justify-between items-center gap-2">
                    <div class="flex items-center gap-2 min-w-0">
                        <button type="button" onclick="toggleSidebar(true)" class="md:hidden p-2 -ml-1 rounded-lg text-gray-600 hover:bg-gray-100" aria-label="Ouvrir le menu">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                        </button>
                        <h1 class="text-lg sm:text-2xl font-bold text-gray-900 truncate">@yield('header')</h1>
                    </div>
                    <div class="flex items-center gap-1 sm:gap-4 flex-shrink-0">
                        <!-- Language Switcher (dans le menu sur téléphone) -->
                        <div class="hidden sm:flex items-center space-x-1 bg-gray-100 rounded-lg p-1">
                            <a href="{{ route('lang.switch', 'en') }}" class="px-2 py-1 text-xs font-medium rounded {{ app()->getLocale() == 'en' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-900' }}">EN</a>
                            <a href="{{ route('lang.switch', 'fr') }}" class="px-2 py-1 text-xs font-medium rounded {{ app()->getLocale() == 'fr' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-900' }}">FR</a>
                        </div>

                        <!-- Currency Selector -->
                        <div class="relative">
                            <select id="currency_selector" onchange="updateCurrency(this.value)" class="block appearance-none bg-indigo-50 border border-indigo-200 text-indigo-900 py-1.5 sm:py-2 px-2 sm:px-3 pr-7 sm:pr-8 rounded-lg leading-tight focus:outline-none focus:bg-white focus:border-primary font-bold text-sm cursor-pointer">
                                <option value="USD">USD ($)</option>
                                <option value="EUR">EUR (€)</option>
                                <option value="XOF">XOF (CFA)</option>
                            </select>
                            <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-indigo-600">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path d="M9.293 12.95l.707.707L15.657 8l-1.414-1.414L10 10.828 5.757 6.586 4.343 8z"/></svg>
                            </div>
                        </div>

                        <!-- Notification Icon with Dropdown -->
                        <div class="relative" id="notification-container">
                            <button onclick="toggleNotificationDropdown()" class="relative p-2 text-gray-400 hover:text-gray-600 transition-colors">
                                <span id="notification_badge" class="hidden absolute top-1 right-1 h-5 w-5 bg-red-500 text-white text-xs font-bold rounded-full flex items-center justify-center ring-2 ring-white">0</span>
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path></svg>
                            </button>
                            
                            <!-- Notification Dropdown -->
                            <div id="notification-dropdown" class="hidden fixed sm:absolute left-3 right-3 top-16 sm:left-auto sm:top-auto sm:right-0 mt-0 sm:mt-2 sm:w-80 bg-white rounded-xl shadow-lg ring-1 ring-black ring-opacity-5 z-50">
                                <div class="px-4 py-3 border-b border-gray-100">
                                    <h3 class="text-sm font-semibold text-gray-900">{{ __('Pending Transfers') }}</h3>
                                </div>
                                <div id="notification-list" class="max-h-64 overflow-y-auto">
                                    <p class="px-4 py-3 text-sm text-gray-500">{{ __('Loading...') }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            <div class="max-w-7xl mx-auto py-4 sm:py-8 px-3 sm:px-6 lg:px-8">
                @yield('content')
            </div>
        </main>
    </div>

    <!-- Inline Edit JS (chargé avant les scripts des pages, qui l'utilisent) -->
    <script src="{{ asset('js/inline-edit.js') }}"></script>
    @stack('scripts')
    <script>
        // Menu latéral en tiroir sur téléphone
        function toggleSidebar(open) {
            document.body.classList.toggle('sidebar-open', open);
        }
        document.querySelectorAll('#sidebar nav a').forEach(a => a.addEventListener('click', () => toggleSidebar(false)));
        document.addEventListener('keydown', e => { if (e.key === 'Escape') toggleSidebar(false); });

        // Tableaux "rt" : chaque cellule reçoit l'intitulé de sa colonne (affichage en cartes sur téléphone),
        // y compris pour les lignes ajoutées ensuite en JavaScript.
        function labelResponsiveTables() {
            document.querySelectorAll('table.rt').forEach(table => {
                const labels = [...table.querySelectorAll('thead th')].map(th => th.textContent.trim());
                table.querySelectorAll('tbody tr').forEach(tr => {
                    [...tr.children].forEach((td, i) => {
                        if (!td.hasAttribute('data-label') && labels[i]) td.setAttribute('data-label', labels[i]);
                    });
                });
            });
        }
        labelResponsiveTables();
        new MutationObserver(labelResponsiveTables).observe(document.body, { childList: true, subtree: true });

        // Global Currency State Management
        const RATES = {
            'USD': 1/600,
            'EUR': 1/650, // Example rate
            'XOF': 1   // Example rate
        };
        
        const SYMBOLS = {
            'USD': '$',
            'EUR': '€',
            'XOF': 'CFA'
        };

        function updateCurrency(currency) {
            localStorage.setItem('selected_currency', currency);
            window.dispatchEvent(new CustomEvent('currencyChanged', { detail: { currency } }));
            // Optional: Reload if deep changes needed, but event based is smoother for dashboard
        }

        // Notification Badge Logic
        async function updateNotificationBadge() {
            try {
                const res = await fetch("{{ url('/bo-api/transactions/pending-count') }}");
                const data = await res.json();
                const badge = document.getElementById('notification_badge');
                
                if (data.count > 0) {
                    badge.innerText = data.count > 99 ? '99+' : data.count;
                    badge.classList.remove('hidden');
                } else {
                    badge.classList.add('hidden');
                }
            } catch (e) {
                console.error('Failed to fetch notifications', e);
            }
        }

        // Init on load
        document.addEventListener('DOMContentLoaded', () => {
            const saved = localStorage.getItem('selected_currency') || 'XOF'; // Default to XOF
            const selector = document.getElementById('currency_selector');
            if (selector) {
                selector.value = saved;
            }

            // Fetch notifications
            updateNotificationBadge();
            // Optional: Poll every 30 seconds
            setInterval(updateNotificationBadge, 30000);
        });

        // Notification Dropdown Toggle
        let notificationDropdownOpen = false;

        function toggleNotificationDropdown() {
            const dropdown = document.getElementById('notification-dropdown');
            notificationDropdownOpen = !notificationDropdownOpen;
            
            if (notificationDropdownOpen) {
                dropdown.classList.remove('hidden');
                fetchPendingList();
            } else {
                dropdown.classList.add('hidden');
            }
        }

        // Close dropdown when clicking outside
        document.addEventListener('click', (e) => {
            const container = document.getElementById('notification-container');
            if (container && !container.contains(e.target) && notificationDropdownOpen) {
                notificationDropdownOpen = false;
                document.getElementById('notification-dropdown').classList.add('hidden');
            }
        });

        // Fetch pending transactions list
        async function fetchPendingList() {
            const list = document.getElementById('notification-list');
            list.innerHTML = '<p class="px-4 py-3 text-sm text-gray-500">{{ __("Loading...") }}</p>';
            
            try {
                const res = await fetch("{{ url('/bo-api/transactions/pending-list') }}");
                const data = await res.json();
                
                if (!data.data || data.data.length === 0) {
                    list.innerHTML = '<p class="px-4 py-8 text-sm text-gray-400 text-center">{{ __("No pending transfers") }}</p>';
                    return;
                }

                list.innerHTML = data.data.map(t => `
                    <div onclick="showTransferModal('${t.reference}')" class="px-4 py-3 hover:bg-gray-50 cursor-pointer border-b border-gray-50 transition-colors">
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="text-sm font-medium text-gray-900">#${t.reference}</p>
                                <p class="text-xs text-gray-500">${t.sender}</p>
                            </div>
                            <div class="text-right">
                                <p class="text-sm font-bold text-primary">${parseFloat(t.amount).toLocaleString()} ${t.currency}</p>
                                <p class="text-xs text-gray-400">${t.created_at}</p>
                            </div>
                        </div>
                    </div>
                `).join('');
            } catch (e) {
                list.innerHTML = '<p class="px-4 py-3 text-sm text-red-500">Error loading transfers</p>';
            }
        }

        // Show Transfer Modal
        function showTransferModal(reference) {
            // Hide dropdown
            notificationDropdownOpen = false;
            document.getElementById('notification-dropdown').classList.add('hidden');
            
            // Open modal with loading state
            const modal = document.getElementById('transfer-modal');
            const content = document.getElementById('modal-content');
            modal.classList.remove('hidden');
            content.innerHTML = '<p class="text-gray-500 text-center py-8">{{ __("Loading...") }}</p>';
            
            // Fetch details via verifyCode
            fetch("{{ url('/bo-api/transactions/verify') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify({ code: reference })
            })
            .then(r => r.json())
            .then(data => {
                if (!data.data) {
                    content.innerHTML = '<p class="text-red-500 text-center py-8">{{ __("Invalid or already processed code.") }}</p>';
                    return;
                }
                const d = data.data;
                content.innerHTML = `
                    <div class="space-y-4">
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <p class="text-xs text-gray-500 uppercase">{{ __("Reference") }}</p>
                                <p class="text-lg font-bold text-gray-900">#${d.reference}</p>
                            </div>
                            <div class="text-right">
                                <p class="text-xs text-gray-500 uppercase">{{ __("Amount") }}</p>
                                <p class="text-lg font-bold text-primary">${parseFloat(d.amount).toLocaleString()} ${d.currency}</p>
                            </div>
                        </div>
                        <hr class="border-gray-200">
                        <div>
                            <p class="text-xs text-gray-500 uppercase">{{ __("Sender") }}</p>
                            <p class="text-sm font-medium text-gray-900">${d.sender}</p>
                            <p class="text-xs text-gray-500">${d.sender_phone}</p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-500 uppercase">{{ __("Recipient") }}</p>
                            <p class="text-sm font-medium text-gray-900">${d.recipient_name || '-'}</p>
                            <p class="text-xs text-gray-500">${d.recipient_phone || '-'}</p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-500 uppercase">{{ __("Created") }}</p>
                            <p class="text-sm text-gray-700">${d.created_at}</p>
                        </div>
                        <hr class="border-gray-200">
                        <div class="flex gap-3">
                            <button onclick="closeModal()" class="flex-1 py-2 px-4 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">{{ __("Close") }}</button>
                            <button onclick="confirmWithdraw('${d.reference}')" class="flex-1 py-2 px-4 bg-primary text-white rounded-lg hover:bg-primary-600 transition-colors">{{ __("Confirm Withdrawal") }}</button>
                        </div>
                    </div>
                `;
            })
            .catch(e => {
                content.innerHTML = '<p class="text-red-500 text-center py-8">Error loading details</p>';
            });
        }

        function closeModal() {
            document.getElementById('transfer-modal').classList.add('hidden');
        }

        async function confirmWithdraw(code) {
            try {
                const res = await fetch("{{ url('/bo-api/transactions/withdraw') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({ code })
                });
                const data = await res.json();
                
                if (res.ok) {
                    alert('✅ ' + data.message);
                    closeModal();
                    updateNotificationBadge();
                } else {
                    alert('❌ ' + data.message);
                }
            } catch (e) {
                alert('❌ Error processing withdrawal');
            }
        }
    </script>

    <!-- Transfer Detail Modal -->
    <div id="transfer-modal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-xl max-w-md w-full p-6">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-semibold text-gray-900">{{ __('View Details') }}</h3>
                <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
            <div id="modal-content">
                <!-- Dynamic content -->
            </div>
        </div>
    </div>

    <script>
        initInlineEdit({
            selector: '.editable-field',
            apiEndpoint: "{{ url('/bo-api/inline/transactions') }}"
        });
    </script>
</body>
</html>
