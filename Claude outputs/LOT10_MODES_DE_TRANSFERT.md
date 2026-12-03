## Lot 10 — Modes de transfert : NISI'S Direct + Bictorys + FeexPay

### Principe
Chaque **pays** propose des **modes** (Paramètres > Modes de transfert, admin) :
- **Réception** : comment le bénéficiaire reçoit l'argent dans ce pays
  (retrait en agence NISI'S Direct, Wave, Orange Money, Free Money (Mixx), MTN, Moov…).
- **Paiement in-app** : comment un client de ce pays paie son envoi depuis l'application
  (mobile money ou carte), au lieu de passer en agence avec le code de paiement (toujours possible).

Chaque mode passe par un **connecteur** :
| Connecteur | Rôle | Réseaux par défaut |
|---|---|---|
| NISI'S Direct | agences (existant) : code de paiement, code de retrait | tous les pays |
| Bictorys | encaissement + versement | SN : Wave, Orange Money, carte · CI : Wave, Orange, MTN, carte · ML : Orange |
| FeexPay | encaissement + versement | SN : Free Money (Mixx) · CI : Moov · BF, TG, BJ · CG : MTN (XAF) |

### Parcours
1. **Inscription / Paramètres (app)** : le client choisit son mode de réception préféré (« Recevoir mon argent »), avec son numéro.
2. **Envoi (app ou guichet)** : selon le pays du bénéficiaire, l'app propose ses modes. Si le bénéficiaire a un compte
   NISI'S, son choix est présélectionné (« Son choix ») et son numéro de portefeuille utilisé sans être affiché.
3. **Paiement** : « Payer maintenant » (Wave, Orange Money, Free Money, carte… selon le pays de l'expéditeur) ou en agence.
4. **Versement** : mobile money → versé automatiquement, le bénéficiaire est prévenu par SMS (sans code) ;
   NISI'S Direct → code de retrait par SMS (inchangé).
5. **Échec de versement** : visible dans Paramètres > Modes de transfert (« Versements à traiter ») :
   Relancer, ou « Retrait agence » (passage en NISI'S Direct + nouveau code par SMS).

### Comptabilité
Un portefeuille par agrégateur (wallets.type = provider) joue le rôle d'un agent automatique :
débité du total à l'encaissement in-app, crédité du montant au versement ; les frais vont en commissions comme avant.

### Sécurité
- Clés uniquement dans `backend/.env` (voir `.env.example`), jamais dans git.
- Webhooks : `POST /api/webhooks/payments/bictorys` (X-Secret-Key + signature HMAC si envoyée)
  et `/api/webhooks/payments/feexpay` (statut toujours revérifié auprès de l'API FeexPay).
- Pas de double financement / double versement (verrous + clés d'idempotence) ; pas d'annulation ni de retrait
  en agence pendant un versement mobile money ; paiement reçu sur un envoi expiré → journal d'audit « remboursement à faire ».

### À faire de votre côté
1. `docker compose exec app php artisan migrate` (crée les modes par défaut des pays existants).
2. Clés sandbox dans `backend/.env` : BICTORYS_API_KEY, BICTORYS_PRIVATE_KEY (liée à l'IP du serveur),
   BICTORYS_MERCHANT_SECRET_CODE, BICTORYS_WEBHOOK_SECRET ; FEEXPAY_API_KEY, FEEXPAY_SHOP_ID.
3. Déclarer les URL de webhook dans les tableaux de bord Bictorys et FeexPay (URL publique : ngrok en test).
4. **FeexPay (API v2)** : rien à configurer pour les chemins. Le connecteur suit la doc v2 :
   production `https://api-v2.feexpay.me`, sandbox `https://sandbox-api.feexpay.me` (choisi automatiquement
   selon la clé `test_key_…` / `fp_…`) ; versement `/api/payouts/public/{réseau}` (free_sn, wave_sn, orange_sn…,
   `togo` et `transfer/global` avec champ network) ; statut des versements `/api/payouts/status/public/{ref}`.
   - Activer la **signature HMAC** du webhook dans le tableau de bord FeexPay et copier le secret `fxp_whsec_…`
     dans `FEEXPAY_WEBHOOK_SECRET`.
   - Déclarer l'**IP du serveur** dans « Liste IP » du tableau de bord FeexPay (obligatoire pour les versements).
   - Planificateur : `* * * * * php artisan schedule:run` (vérifie les versements en cours toutes les 5 min,
     obligatoire chez FeexPay qui répond toujours PENDING au lancement).
   - Sandbox : le résultat dépend des 2 derniers chiffres du numéro (00 = succès, 01 = échec, 05 = en attente puis succès) ;
     alimenter le canal par un encaissement avant de tester un versement (sinon « Low Balance »).
5. App : `flutter pub get` (nouveau paquet `url_launcher`) puis `flutter run`.

Tests : `tests/Feature/TransferModesTest.php` (10 tests, agrégateurs simulés).
