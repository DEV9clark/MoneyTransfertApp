<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NISI'S Transfert — Paiement</title>
    <link rel="icon" href="{{ asset('images/favicon.png') }}">
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background: #04254A; color: #fff;
               min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; box-sizing: border-box; }
        .card { background: #fff; color: #04254A; border-radius: 20px; padding: 32px 24px; max-width: 380px; width: 100%; text-align: center; }
        img { width: 72px; height: 72px; }
        h1 { font-size: 22px; margin: 16px 0 8px; }
        p { color: #4b5563; line-height: 1.5; margin: 0 0 8px; }
        .ok { color: #15803d; } .ko { color: #b91c1c; }
        .ref { font-family: ui-monospace, monospace; background: #f3f4f6; padding: 4px 10px; border-radius: 8px; display: inline-block; margin-top: 8px; }
    </style>
</head>
<body>
@php $ok = request('status') === 'success'; @endphp
<div class="card">
    <img src="{{ asset('images/logo.png') }}" alt="NISI'S Transfert">
    <h1 class="{{ $ok ? 'ok' : 'ko' }}">{{ $ok ? 'Paiement envoyé' : 'Paiement non abouti' }}</h1>
    <p>{{ $ok ? "Revenez dans l'application NISI'S Transfert : le statut de votre envoi se met à jour automatiquement."
              : "Aucun montant n'a été débité. Revenez dans l'application pour réessayer ou payer en agence avec votre code." }}</p>
    @if(request('ref'))
        <span class="ref">{{ \Illuminate\Support\Str::limit(preg_replace('/[^A-Z0-9\-]/i', '', (string) request('ref')), 30, '') }}</span>
    @endif
</div>
</body>
</html>
