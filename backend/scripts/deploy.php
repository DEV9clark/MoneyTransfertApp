<?php

/**
 * Outils de déploiement appelés par les scripts Composer "update-server-*".
 *
 *   php scripts/deploy.php guard test|prod
 *       Refuse de continuer si le dossier courant ne correspond pas à l'environnement :
 *       un dossier contenant "test" est un serveur de test, sinon c'est la production.
 *
 *   php scripts/deploy.php env CLE=valeur [CLE=valeur ...]
 *       Écrit ces clés dans .env (remplace la ligne si elle existe, sinon l'ajoute).
 *       Les autres lignes du .env, dont les secrets, ne sont pas touchées.
 */

$action = $argv[1] ?? null;

if ($action === 'guard') {
    $target = $argv[2] ?? '';

    // Ces commandes font "git reset --hard" : jamais sur un poste de développement.
    $envFile = getcwd() . '/.env';
    $isLocalEnv = is_file($envFile) && preg_match('/^APP_ENV=local\s*$/m', file_get_contents($envFile));
    if (PHP_OS_FAMILY === 'Darwin' || $isLocalEnv) {
        fail("Commande réservée au serveur : elle fait \"git reset --hard\" et effacerait vos modifications locales.");
    }

    $isTestDir = stripos(getcwd(), 'test') !== false;

    if ($target === 'prod' && $isTestDir) {
        fail("Ce dossier est un serveur de TEST (" . getcwd() . "). Utilisez : composer update-server-test");
    }
    if ($target === 'test' && !$isTestDir) {
        fail("Ce dossier n'est PAS un serveur de test (" . getcwd() . "). Utilisez : composer update-server-prod");
    }
    if (!in_array($target, ['test', 'prod'], true)) {
        fail("Usage : php scripts/deploy.php guard test|prod");
    }
    echo "✔ Environnement vérifié : {$target}\n";
    exit(0);
}

if ($action === 'env') {
    $file = getcwd() . '/.env';
    if (!is_file($file)) {
        fail(".env introuvable dans " . getcwd() . ". Créez-le sur le serveur (secrets : base de données, SMS, paiement) avant de déployer.");
    }

    $content = file_get_contents($file);
    foreach (array_slice($argv, 2) as $pair) {
        if (!preg_match('/^([A-Z0-9_]+)=(.*)$/', $pair, $m)) {
            fail("Paire invalide : {$pair} (attendu CLE=valeur)");
        }
        [, $key, $value] = $m;
        $line = $key . '=' . $value;
        $pattern = '/^' . preg_quote($key, '/') . '=.*$/m';

        $content = preg_match($pattern, $content)
            ? preg_replace($pattern, str_replace(['\\', '$'], ['\\\\', '\\$'], $line), $content)
            : rtrim($content, "\n") . "\n" . $line . "\n";
        echo "  .env : {$line}\n";
    }
    file_put_contents($file, $content);
    exit(0);
}

fail("Usage : php scripts/deploy.php guard test|prod | env CLE=valeur ...");

function fail(string $message): void
{
    fwrite(STDERR, "\n❌ {$message}\n\n");
    exit(1);
}
