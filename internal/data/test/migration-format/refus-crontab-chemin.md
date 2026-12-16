# 2026-11-24 · Des lignes de crontab qui lancent un autre Lime

- Chantier : exemple, lot E2
- Base : aucune
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

Une ligne de crontab lance le Lime de Ouvretaferme ou celui de Mycelium, chacun à son chemin. Un autre dossier, un nom qui commence comme l'un des deux, un détour par `..` ou un chemin relatif sont refusés.

## Étape 1 · Cinq chemins qui ne sont ni celui de Ouvretaferme ni celui de Mycelium

- Nature : crontab
- Geste : poser
- Serveurs : production
- Moment : après le code
- Écrit : oui
- Irréversible : non

```crontab jouer
* * * * * php /var/www/autre/framework/lime.php -e prod exemple/cron/minute
* * * * * php /var/www/mycelium-copie/framework/lime.php -e prod exemple/cron/minute
* * * * * php /var/www/otf-demo/framework/lime.php -e prod exemple/cron/minute
* * * * * php /var/www/otf/../mycelium/framework/lime.php -e prod exemple/cron/minute
* * * * * php framework/lime.php -e prod exemple/cron/minute
```
