# 2026-11-18 · Des lignes de crontab mal posées

- Chantier : exemple, lot E3
- Base : aucune
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

## Étape 1 · La ligne du bac à sable donnée à la production

- Nature : crontab
- Geste : poser
- Serveurs : production
- Moment : après le code
- Écrit : oui
- Irréversible : non

```crontab jouer
*/10 * * * * php /var/www/otf/framework/lime.php -e sandbox exemple/cron/releve

0 * * * php /var/www/otf/framework/lime.php -e prod exemple/cron/purge
# une ligne de commentaire
```

## Étape 2 · Une ligne modifiée en une seule étape

- Nature : crontab
- Geste : modifier
- Serveurs : production
- Moment : après le code
- Écrit : non
- Retour : reposer l'ancienne ligne.

```crontab jouer
```

```bash controle
crontab -l
```

## Étape 3 · Un retour redit

- Nature : crontab
- Geste : retirer
- Serveurs : dev
- Moment : hors mise en production
- Écrit : oui
- Irréversible : non
- Retour : reposer la ligne.

```crontab jouer
41 3 * * * php /var/www/otf/framework/lime.php -e dev exemple/cron/exportClean
```

## Étape 4 · Une ligne posée sur la démo

- Nature : crontab
- Geste : poser
- Serveurs : démo
- Moment : après le code
- Écrit : oui
- Irréversible : non

```crontab jouer
41 3 * * * php /var/www/otf/framework/lime.php -e demo exemple/cron/exportClean
```

## Étape 5 · Des lignes qui portent une commande de plus

- Nature : crontab
- Geste : poser
- Serveurs : production
- Moment : après le code
- Écrit : oui
- Irréversible : non

```crontab jouer
41 3 * * * php /var/www/otf/framework/lime.php -e prod exemple/cron/exportClean > /dev/null
41 3 * * * php /var/www/otf/framework/lime.php -e prod exemple/cron/exportClean; rm -r /var/www/otf
41 3 * * * php /var/www/otf/framework/lime.php -e prod exemple/cron/exportClean at=%Y
41 3 * * * php /var/www/otf/framework/lime.php -e prod exemple/cron/exportClean action=a b
```
