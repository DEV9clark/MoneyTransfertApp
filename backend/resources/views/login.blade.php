<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Connexion - NISI'S Transfert</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    @include('partials.brand')
    <style>
        .brand-panel { background: radial-gradient(circle at 20% 15%, #1A5CA6 0%, #074A90 40%, #04254A 100%); }
    </style>
</head>
<body class="min-h-screen bg-navy-50 flex items-center justify-center p-4 sm:p-6">

    <div class="w-full max-w-4xl bg-white rounded-3xl shadow-2xl overflow-hidden grid md:grid-cols-2">

        <!-- Panneau de marque -->
        <div class="brand-panel text-white px-8 py-10 md:p-12 flex flex-col items-center justify-center text-center">
            <img src="{{ asset('images/logo.png') }}" alt="NISI'S Transfert"
                 class="w-28 h-28 md:w-40 md:h-40 rounded-full bg-white p-1 shadow-xl ring-4 ring-white/20">
            <h1 class="mt-6 text-2xl md:text-3xl font-extrabold tracking-wide">NISI'S <span class="text-primary-400">TRANSFERT</span></h1>
            <p class="mt-3 text-navy-100 text-sm md:text-base max-w-xs">Confiance &amp; rapidité pour vos transferts d'argent.</p>
            <div class="hidden md:flex mt-10 gap-6 text-xs text-navy-100">
                <span class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-primary"></span>Envois</span>
                <span class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-primary"></span>Retraits</span>
                <span class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-primary"></span>Reçus</span>
            </div>
        </div>

        <!-- Formulaire -->
        <div class="p-8 md:p-12 flex flex-col justify-center">
            <div class="mb-8">
                <div class="w-10 h-1 rounded bg-primary mb-4"></div>
                <h2 class="text-2xl font-bold text-navy-900">{{ __('Sign In') }}</h2>
                <p class="text-gray-500 mt-1 text-sm">{{ __('Welcome back! Please enter your details.') }}</p>
            </div>

            <form id="loginForm" class="space-y-5">
                <div>
                    <label for="email" class="block text-sm font-medium text-navy-900 mb-1">{{ __('Email') }}</label>
                    <input type="email" id="email" name="email" required autocomplete="username"
                        class="w-full px-4 py-3 rounded-xl border border-gray-300 focus:ring-2 focus:ring-navy-600 focus:border-transparent outline-none transition-all"
                        placeholder="agent@nisis-transfert.com">
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-navy-900 mb-1">{{ __('Password') }}</label>
                    <input type="password" id="password" name="password" required autocomplete="current-password"
                        class="w-full px-4 py-3 rounded-xl border border-gray-300 focus:ring-2 focus:ring-navy-600 focus:border-transparent outline-none transition-all"
                        placeholder="••••••••">
                </div>

                <label class="flex items-center text-sm text-gray-500 hover:text-gray-700 cursor-pointer">
                    <input type="checkbox" class="mr-2 rounded text-primary focus:ring-primary">
                    {{ __('Remember me') }}
                </label>

                <button type="submit" id="submitBtn"
                    class="w-full bg-primary text-white font-bold py-3 px-4 rounded-xl shadow-lg shadow-primary/30 hover:bg-primary-600 focus:ring-4 focus:ring-primary-200 transition-all transform hover:-translate-y-0.5">
                    {{ __('Sign In') }}
                </button>
            </form>

            <div id="alert" class="hidden mt-4 p-3 rounded-lg text-sm text-center"></div>

            <p class="text-center mt-8 text-xs text-gray-400">Comptes créés par votre administrateur NISI'S Transfert.</p>
        </div>
    </div>

    <script>
        document.getElementById('loginForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = document.getElementById('submitBtn');
            const alert = document.getElementById('alert');
            
            // UI Loading State
            btn.innerHTML = '<svg class="animate-spin h-5 w-5 text-white mx-auto" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>';
            btn.disabled = true;
            alert.className = 'hidden';

            const email = document.getElementById('email').value;
            const password = document.getElementById('password').value;
            const token = document.querySelector('meta[name="csrf-token"]')?.content;

            try {
                const response = await fetch("{{ url('/login') }}", {
                    method: 'POST',
                    headers: { 
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token
                    },
                    body: JSON.stringify({ email, password })
                });

                const data = await response.json();

                if (response.ok) {
                    // Success
                    alert.textContent = 'Login successful! Redirecting...';
                    alert.className = 'mt-4 p-3 rounded-lg text-sm text-center bg-green-100 text-green-800 block';
                    
                    setTimeout(() => {
                        window.location.href = data.redirect || "{{ url('/dashboard') }}";
                    }, 1000);
                } else {
                    throw new Error(data.message || 'Login failed');
                }
            } catch (error) {
                alert.textContent = error.message;
                alert.className = 'mt-4 p-3 rounded-lg text-sm text-center bg-red-100 text-red-800 block';
                btn.innerHTML = 'Sign In';
                btn.disabled = false;
            }
        });
    </script>
</body>
</html>
