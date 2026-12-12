# Mise à jour : sécurité, comptabilité et reçus PDF

## Lot du 30/11 : reçu sur une page, contact pays dans les SMS, back-office mobile

```bash
cd backend && php artisan migrate   # ajoute users.country_id (rempli à partir de la colonne texte "country")
```

- **Reçus** : l'exemplaire client et l'exemplaire agence tiennent sur **une seule feuille A4 paysage**,
  séparés par une ligne de découpe.
- **Numéro de contact dans les SMS** : après chaque opération, le SMS se termine par
  « Contact NISI'S Transfert : +221 77 … ».
  - code de retrait (bénéficiaire) : numéro de l'admin du **pays de destination** ;
  - confirmation, retrait effectué, annulation (expéditeur) : numéro de l'admin du **pays du client**
    (à défaut, celui de l'agent du guichet).
  - S'il n'y a pas d'admin actif avec un téléphone dans ce pays, on prend un agent du pays, puis `COMPANY_PHONE`.
  - Le pays et le téléphone d'un agent ou d'un admin se règlent avec `PATCH /api/admin/agents/{id}`
    (`country_id`, `phone_number`).
- **Back-office sur téléphone** : menu en tiroir (bouton ☰), tableaux affichés en cartes,
  notifications en pleine largeur, choix de la langue dans le menu.
- Nom uniformisé : **NISI'S Transfert** (web, reçus, SMS, app).

## SMS : DexNotify (20/11)

Tous les SMS (code de vérification, code de retrait, confirmations) passent désormais par **DexNotify**
(`POST /v1/sms/messages`, en-tête `x-api-key`). **L'ancienne API Dexchange reste en secours** : si DexNotify
échoue (panne, délai dépassé, clé refusée), le même SMS part automatiquement par Dexchange.

```
SMS_DRIVERS=dexnotify,dexchange        # ordre d'essai ; "dexnotify" seul pour désactiver le secours
DEXNOTIFY_URL=https://api.dexnotify.com/api
DEXNOTIFY_API_KEY=dxn_...              # clé staging = envois simulés, aucun débit
DEXNOTIFY_SENDER=DEXCHANGE
```

- Chaque SMS porte un **Idempotency-Key** (`mt-otp-…`, `mt-wcode-…`, `mt-confirm-…`, `mt-paid-…`, `mt-cancel-…`) :
  si un envoi est rejoué, DexNotify ne l'envoie pas deux fois. Un nouveau code de retrait reçoit une nouvelle clé.
- Le contenu des SMS n'est jamais écrit dans les logs : on n'y trouve que le prestataire, le numéro et l'identifiant du message.
- **OTP** : nous gardons notre propre code de vérification (chiffré, 10 min, 5 essais) envoyé en SMS simple.
  L'endpoint `/v1/sms/otp` de DexNotify n'est pas utilisé, car la documentation fournie n'indique pas comment vérifier le code.
- **WhatsApp (facultatif)** : une copie du code de retrait peut être envoyée par WhatsApp. Il faut d'abord créer et faire valider
  un modèle Meta avec 4 variables (montant, expéditeur, référence, code), puis renseigner `DEXNOTIFY_WHATSAPP_ACCOUNT_ID`
  et `DEXNOTIFY_WHATSAPP_WITHDRAWAL_TEMPLATE`. Sans ces valeurs, rien n'est envoyé sur WhatsApp.
- Pour ajouter un autre prestataire plus tard : une classe dans `app/Services/Sms/` et son nom dans `SMS_DRIVERS`.

## Lot 2 (19/11) : application client, pré-envois, Docker dans `backend/`

### Ce qui change

- **L'app mobile est désormais destinée aux clients.** Les agents travaillent sur le back-office web.
- Le client s'inscrit avec son numéro (code SMS), choisit un **code PIN à 4 chiffres** et se connecte ensuite avec ce PIN.
  Après 5 PIN faux, le compte est bloqué 15 minutes. « Code PIN oublié » renvoie un code SMS.
- Le client **prépare son envoi** dans l'app et reçoit un **code de paiement** à 6 caractères, valable 48 h.
  Il paie en espèces chez un agent, qui saisit le code dans le back-office (Transactions → « Pré-envoi client »).
  C'est à ce moment que l'argent bouge et que le bénéficiaire reçoit son code de retrait par SMS.
- Le client suit le statut de ses envois (à payer, envoyé, retiré, annulé, expiré), télécharge ses reçus PDF,
  réutilise ses bénéficiaires récents et peut annuler un envoi tant qu'il ne l'a pas payé.
- Un client déjà servi au guichet qui s'inscrit avec le même numéro retrouve son historique.
- Les jetons client et agent sont séparés : un jeton client est refusé (403) sur les routes agents, et inversement.
- **Correction d'un bug présent depuis le début du projet** : les routes JSON du back-office web (`/api/...` dans `web.php`)
  écrasaient celles de l'API mobile, et un appel avec jeton Bearer recevait 401. Elles sont maintenant sous `/bo-api/...`.

### À faire

```bash
cd backend
composer require barryvdh/laravel-dompdf:^2.0   # manque encore dans composer.json : sans lui, les reçus plantent
php artisan migrate                              # 3 nouvelles migrations
php artisan test                                 # 26 tests doivent passer

cd ../mobile
flutter pub get
flutter analyze
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api
```

Pour tester sans SMS, ajoutez `CLIENT_OTP_DEBUG=true` dans `.env` : le code s'affiche dans l'app.
**Ne jamais l'activer en production.**

### Docker

La configuration est maintenant dans `backend/` (le Docker ne concerne que le backend) :

```bash
cd backend
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan migrate --seed
```

- Le back-office est sur http://localhost:8000. Un conteneur `scheduler` lance le planificateur Laravel.
- Le port 9000 (php-fpm) n'est plus exposé. La base MySQL du compose, que le projet n'utilisait pas
  (la base est PostgreSQL sur la machine hôte), ne démarre qu'avec `docker compose --profile mysql up -d`.

### API client (`/api/client/...`)

| Méthode | Route | Rôle |
|---|---|---|
| GET | `/countries` | pays |
| POST | `/check` | ce numéro a-t-il un compte ? |
| POST | `/otp` | envoi du code SMS (`purpose` : register / reset_pin) |
| POST | `/register` · `/login` · `/pin/reset` | inscription, connexion, PIN oublié |
| GET/PATCH | `/me` · POST `/pin` · POST `/logout` | profil, changement de PIN, déconnexion |
| POST | `/quote` | frais d'un montant |
| GET | `/beneficiaries` | bénéficiaires récents |
| GET/POST | `/transfers` | mes envois / préparer un envoi |
| GET | `/transfers/{uuid}` · POST `/transfers/{uuid}/cancel` | détail, annulation |
| GET | `/transfers/{uuid}/receipt/{deposit\|withdrawal}` | reçus PDF |

Côté agent : `POST /api/preorders/lookup` et `POST /api/preorders/confirm` (`payment_code`, pièce d'identité facultative).

---

## Lot 1 : à faire une fois après récupération du code

### Backend (dossier `backend/`)

```bash
cd backend
composer require barryvdh/laravel-dompdf:^2.0 doctrine/dbal:^3.0   # PDF + modification de colonnes
php artisan migrate                                                # 6 nouvelles migrations
php artisan db:seed --class=TariffSeeder                           # seulement si la grille est vide
php artisan config:clear && php artisan route:clear && php artisan view:clear
php artisan test                                                   # 15 tests doivent passer
```

À ajouter dans `.env` (voir `.env.example`) :

```
COMPANY_NAME="Nom de votre société"
COMPANY_ADDRESS="Adresse, Ville"
COMPANY_PHONE="+221 ..."
COMPANY_LEGAL="NINEA ... - RCCM ..."
SANCTUM_TOKEN_EXPIRATION=10080
CORS_ALLOWED_ORIGINS=https://votre-domaine
TRANSFER_SHOW_CODE_TO_AGENT=false
```

En production : `APP_DEBUG=false` et `APP_ENV=production`.

Planificateur (expiration et remboursement des envois non retirés), à mettre dans la crontab du serveur :

```
* * * * * cd /chemin/backend && php artisan schedule:run >> /dev/null 2>&1
```

### ⚠️ Clé Dexchange exposée

`backend/.env.mysql` et `backend/.env.postgres` sont suivis par git et contiennent la clé API Dexchange
(et un mot de passe de base de données). Il faut :

1. **régénérer la clé** dans votre espace Dexchange, puis la mettre uniquement dans `.env` ;
2. retirer ces fichiers de git : `git rm --cached backend/.env.mysql backend/.env.postgres`
   (ils sont maintenant dans `.gitignore`).

### Mobile (dossier `mobile/`)

```bash
cd mobile
flutter pub get
flutter analyze
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api   # émulateur Android + backend local
```

Sans `--dart-define`, l'app utilise `https://findsolution.site/money_transfer_app/api`.

## Ce qui change pour les utilisateurs

| Avant | Maintenant |
|---|---|
| Le code de retrait (6 caractères) était affiché à l'agent expéditeur et stocké en clair | Code à 8 chiffres envoyé **uniquement par SMS au bénéficiaire**, stocké haché, valable 30 jours, à usage unique |
| `reference` = code secret | `reference` = numéro de suivi public (ex. `MT261021-K7Q2PX`), imprimé sur les reçus |
| Retrait avec le code seul | Retrait en 2 étapes : vérification du code, puis **pièce d'identité du bénéficiaire obligatoire** |
| N'importe qui pouvait créer un compte via `/api/register` | Les agents sont créés par l'admin : `POST /api/admin/agents` |
| Pas de moyen d'alimenter le solde d'un agent | `POST /api/admin/agents/{id}/topup` (admin) |
| Frais débités puis perdus | Frais crédités sur un compte de commissions (portefeuille `revenue` par devise) |
| Pas d'annulation | Annulation et remboursement (agent expéditeur ou admin), expiration automatique |
| Pas de reçu | **Reçu d'envoi** et **reçu de retrait** en PDF, 2 exemplaires (client et agence), DUPLICATA dès la 2e impression |

Les anciens envois « en attente » restent retirables avec leur ancien code : la migration conserve son empreinte.

## Reçus PDF

- `GET /api/transactions/{uuid}/receipt/deposit` : reçu d'envoi, à remettre à l'expéditeur
- `GET /api/transactions/{uuid}/receipt/withdrawal` : reçu de retrait, à faire signer par le bénéficiaire (disponible après paiement)
- Back-office web : même adresse sans `/api`, avec des liens dans le tableau de bord et après chaque opération
- Ils sont accessibles à l'agent expéditeur, à l'agent payeur et aux admins. Chaque impression est enregistrée dans `audit_logs`.
- Chaque reçu porte une **empreinte de contrôle** (HMAC du montant, de la référence et de la date). Elle permet de repérer un reçu falsifié.

## Nouvelles routes API (mobile)

| Méthode | Route | Rôle |
|---|---|---|
| GET | `/api/countries` | pays (destination) |
| GET | `/api/transactions/{uuid}` | détail |
| POST | `/api/transactions/{uuid}/cancel` | annuler et rembourser (`reason`) |
| POST | `/api/transactions/{uuid}/resend-code` | nouveau code au bénéficiaire (3 par heure) |
| POST | `/api/withdraw` | désormais `code` + `recipient_id_type` + `recipient_id_number` |
| GET/POST/PATCH | `/api/admin/agents…` | gestion des agents (admin) |

`POST /api/transfer` attend désormais : `client_name`, `client_phone`, `client_country_id?`,
`sender_id_type?`, `sender_id_number?`, `amount`, `destination_country_id`, `recipient_name`, `recipient_phone`.

## Limites connues (prochaines étapes)

- Pas de conversion de devises : un transfert en XOF ne peut être payé que par un agent dont le portefeuille est en XOF.
- Les commissions vont entièrement à la société : il n'y a pas de partage avec les agents.
- Pas d'écran d'administration web pour les agents et les rechargements (l'API est prête).

## Lot 6 — Tarifs : valeur fixe ou pourcentage

Chaque tranche (montant min → max) choisit son mode de frais :
- **Valeur fixe** : frais = montant saisi en XOF (comportement existant, inchangé).
- **Pourcentage** : frais = montant envoyé × % / 100 (ex. 1,5 %), arrondi à l'unité (`TRANSFER_FEE_DECIMALS`, 0 par défaut).

Pour un pourcentage unique sur tous les montants : une seule tranche de 1 à vide (∞) en mode %.
On peut aussi mélanger : fixe pour les petits montants, % au-delà.

Après mise à jour : `docker compose exec app php artisan migrate` (ajoute `fee_type` et `fee_percent` à `tariffs`, les tranches existantes restent en valeur fixe).
Tests : `tests/Feature/TariffModesTest.php`.

## Lot 7 — Paramétrage des pays

Nouveau menu **Paramètres > Pays** (`/settings/countries`) : consultation pour tous, modification réservée aux admins.
- Ajouter / modifier un pays : nom, code ISO (2 lettres), devise (3 lettres), indicatif téléphonique.
- **Activer / désactiver** : un pays inactif n'est plus proposé comme destination (back-office et app) ni à l'inscription.
  Les clients existants de ce pays peuvent toujours se connecter.
- **Contact SMS** (facultatif) : numéro communiqué aux clients du pays après une transaction.
  Vide = automatique (admin du pays, puis agent actif, puis numéro de la société).
- Suppression refusée si le pays est déjà utilisé (agents, clients, transactions) : il faut le désactiver.
- Chaque modification est tracée dans le journal d'audit.

Après mise à jour : `docker compose exec app php artisan migrate`. App mobile : relancer `flutter run` (filtre des destinations actives).
Tests : `tests/Feature/CountrySettingsTest.php` + 2 tests dans `ClientAppTest.php`.

## Lot 8 — Profil utilisateur et affectation des pays

**Mon profil** (`/profile`, lien sous le nom en bas du menu) — pour tout utilisateur :
- modifier son nom et son téléphone (unique entre utilisateurs) ;
- changer son mot de passe (mot de passe actuel exigé, 8 caractères minimum) : les autres appareils (app) sont déconnectés.
- Le rôle, le pays et l'e-mail restent gérés par l'admin.

**Paramètres > Utilisateurs** (`/settings/users`, admin uniquement) :
- liste filtrable par pays (dont « Sans pays ») et par rôle, bandeau des utilisateurs sans pays ;
- **affectation du pays directement dans la liste** (menu déroulant par ligne, enregistrement immédiat) ;
- ajouter / modifier un utilisateur : nom, e-mail, téléphone, rôle, pays, nouveau mot de passe (facultatif) ;
- recharger le portefeuille, activer / désactiver.
- Garde-fous : un admin ne peut ni se retirer le rôle admin ni se désactiver ; il reste toujours au moins un admin actif.
- Rappel : l'admin affecté à un pays fournit le numéro de contact des SMS de ce pays (sauf contact défini dans Paramètres > Pays).

Pas de migration. Tests : `tests/Feature/UserProfileTest.php`.

## Lot 9 — Paramètres réservés à l'admin + historique complet des transactions

**Droits** : Tarifs & frais, Pays et Utilisateurs (dont l'affectation des pays) sont réservés à l'admin.
La section « Paramètres » n'apparaît plus dans le menu d'un agent et ces pages lui renvoient 403.
Les agents obtiennent toujours les frais d'un envoi automatiquement (calcul côté serveur).

**Historique des transactions** (`/transactions/history`) — bouton « Voir tout » du tableau de bord + lien « Historique » dans le menu :
- recherche : référence, code de paiement, nom ou téléphone (client ou bénéficiaire) ;
- filtres : période (du / au), statut, type, pays de destination, canal (agence / app client), agent (admin) ;
- totaux de la sélection (nombre, montant, frais), pagination 25 / 50 / 100, liens vers les reçus ;
- **export CSV** (Excel) avec les mêmes filtres ;
- un agent ne voit que ses transactions ; l'admin voit tout et le nom de l'agent (envoi / paiement).
- Sur mobile, les filtres se replient derrière le bouton « Filtres ».

Pas de migration. Tests : `tests/Feature/TransactionListTest.php` (+ WebPagesTest et CountrySettingsTest mis à jour).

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

## Lot 11 — Tarifs par corridor + corrections de sécurité et de déploiement

### Tarifs par corridor (pays d'envoi → pays de destination)
- Chaque corridor a ses propres tranches (montant fixe ou %), pour **l'envoi** (payé par l'expéditeur)
  et, si on le souhaite, pour **le retrait** (déduit du montant remis au bénéficiaire).
- Une tranche peut viser un mode précis (retrait en agence / mobile money) ; sinon elle vaut pour tous les modes.
- **Corridor sans tranche d'envoi = fermé : l'envoi est refusé** (agence et app).
- Pays d'envoi = pays de l'agent (back-office) ou du client (app). **Un agent sans pays ne peut plus envoyer.**
- Paramètres > Tarifs & frais : une carte par corridor (Ouvert/Fermé), « Ajouter une tranche »,
  « Copier vers… » (propose le sens inverse), « Fermer ». La grille générale reste comme modèle à copier.
- Le guichet, l'app, les reçus, les SMS et l'historique (filtre « pays d'envoi », export CSV) affichent
  les frais de retrait et le montant que reçoit le bénéficiaire.
- Corridors ouverts au départ : SN→TD, TD→SN, TD→BF, TD→CI, GA→SN, SN→GA, CM→SN, SN→CM, CG→SN, SN→CG.

### Corrections
- Le solde de l'agent est de nouveau contrôlé avant un envoi (le `if (false)` est supprimé).
  Pour l'autoriser à passer en négatif : `TRANSFER_ALLOW_NEGATIVE_BALANCE=true` (déconseillé).
- GraphQL : la mutation `updateTransaction` est supprimée et `updateClient` est réservé à l'admin.
- Édition en ligne du tableau de bord : seuls le nom du client, le nom et le téléphone du bénéficiaire
  sont modifiables ; un agent ne touche que ses opérations ; chaque correction est tracée (route `bo-api/inline/transactions/{id}`).
- Les pages Clients et Tableau de bord fonctionnent sous `/nisistransfert` (appels en session, plus via `/api`).
- Les routes sont mises en cache (`route:cache`, désormais bloquant dans `deploy.sh`) ; `deploy.sh` vide aussi
  le cache GraphQL et redémarre les files d'attente.
- `composer update-server-test|prod` appellent maintenant `deploy/deploy.sh` (fini le `git reset --hard` sur place).
- nginx : en-tête HSTS ajouté (prod et test).
- App : `mobile/tool/build_release.sh [prod|test] [android|ios]` construit l'app pour le bon serveur.

### À faire de votre côté
1. Serveur : déployer, puis `php artisan migrate --force` et `php artisan tariffs:open-corridors`.
   Ensuite, corriger les pourcentages de chaque corridor dans Tarifs & frais. Au départ, ils sont copiés de la grille générale.
2. Donner un pays à chaque agent (Paramètres > Utilisateurs).
3. nginx : recopier `deploy/nginx/nisisbusiness.com.conf`, puis `sudo nginx -t && sudo systemctl reload nginx`.
4. Nettoyage git : ces fichiers ne doivent plus être suivis (la clé Dexchange de `.env.mysql` reste dans
   l'historique : **régénérez-la** dans votre espace Dexchange) :
   ```
   git rm --cached backend/.env.mysql backend/.env.postgres
   git rm -r --cached backend/.composer
   git rm --cached -r "Claude outputs"
   ```
5. Code mort, à supprimer quand vous voulez (plus rien ne s'en sert) :
   ```
   git rm backend/scripts/deploy.php backend/resources/views/example-inline-edit.blade.php \
          mobile/lib/screens/login_screen.dart mobile/lib/screens/dashboard_screen.dart \
          mobile/lib/screens/send_money_screen.dart mobile/lib/screens/withdraw_screen.dart \
          mobile/lib/services/api_service.dart
   ```

Tests : `CorridorTariffTest` (6) et `TransactionInlineEditTest` réécrit (6). Suite complète : 67 tests, 0 échec.
