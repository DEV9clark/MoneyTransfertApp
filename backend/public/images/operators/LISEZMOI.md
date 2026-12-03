# Logos des opérateurs (mobile money)

Déposez ici les logos OFFICIELS, en PNG carré (idéalement 256 × 256, fond transparent ou blanc),
nommés selon le **code interne** du mode (Paramètres > Modes de transfert, colonne « Mode ») :

| Fichier            | Opérateur                  |
|--------------------|----------------------------|
| wave.png           | Wave                       |
| orange_money.png   | Orange Money               |
| free_money.png     | Free Money / Mixx by Yas   |
| mtn_money.png      | MTN Mobile Money           |
| moov_money.png     | Moov Money / Flooz         |
| tmoney.png         | Mixx by Yas (T-Money, Togo)|
| celtiis.png        | Celtiis Cash               |
| card.png           | Carte bancaire (Visa / Mastercard) |

Tant qu'un fichier manque, l'application affiche une icône générique : rien ne casse.
NISI'S Direct utilise déjà le logo NISI'S (assets/images/logo.png).

Où les trouver : kit marchand de votre agrégateur (FeexPay, Bictorys) ou kit média de l'opérateur.
Respectez leurs règles d'usage de marque (logos utilisés pour indiquer un moyen de paiement accepté).

Après ajout de logos : `flutter pub get` puis relancer l'application.
Mettez les mêmes fichiers dans backend/public/images/operators/ pour le back-office.
