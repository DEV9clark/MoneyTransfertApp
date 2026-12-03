# Déploiement NISI'S Transfert

| Environnement | URL | Dossier serveur | .env |
|---|---|---|---|
| Test | https://nisisbusiness.com/nisistransfert-test | `/var/www/nisistransfert-test` | `/etc/nisistransfert/test.env` |
| Prod | https://nisisbusiness.com/nisistransfert | `/var/www/nisistransfert` | `/etc/nisistransfert/prod.env` |

## Une seule fois

```bash
sudo bash deploy/setup-server.sh   # dossiers, coffre .env, base de test, nginx, cron
# puis se reconnecter en SSH
sudo nano /etc/nisistransfert/test.env   # clés de paiement SANDBOX
```

## Au quotidien

```bash
./deploy/deploy.sh test develop     # 1. déployer une branche en test
                                     # 2. tester sur /nisistransfert-test
./deploy/deploy.sh prod             # 3. promouvoir LE MÊME commit en prod (demande confirmation)
./deploy/deploy.sh status           # ce qui tourne
./deploy/deploy.sh rollback prod    # revenir à la release précédente
```

Tant que GitHub refuse la clé du serveur :
`GIT_REMOTE=/home/deploy/MoneyTransfertApp-work ./deploy/deploy.sh test develop`

## Ce que fait le script

1. vérifie le `.env` (APP_URL, APP_KEY, prod en `production`/`debug=false`, **test ≠ base de prod**)
2. extrait le commit dans `releases/<date>-<commit>/`
3. copie le `.env` depuis `/etc/nisistransfert/`
4. relie `storage/` au dossier partagé `shared/storage`
5. `composer install --no-dev`
6. prod uniquement : sauvegarde `pg_dump` dans `backups/` (15 dernières)
7. `migrate --force`, puis les caches config, views et events
8. bascule atomique du lien `current`, puis recharge PHP-FPM
9. health check sur `/login`. En cas d'échec : retour automatique à la release précédente
10. garde les 5 dernières releases

Le rollback ne défait pas les migrations. Pour ça, il faut restaurer la sauvegarde :
`pg_restore --clean -d nisis_transfert /var/www/nisistransfert/backups/<fichier>.dump`
