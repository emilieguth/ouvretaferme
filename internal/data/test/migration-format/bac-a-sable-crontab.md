# 2026-11-18 · Le bac à sable reçoit sa crontab

- Chantier : exemple, lot E6
- Base : aucune
- Entités : aucune
- Écrit par : codeur exemple
- Avant : aucun. Sans cette crontab, aucune tâche de nuit ne tourne sur le bac à sable.

Le bac à sable tourne sous le compte `www-data`, qui possède `/var/www/otf`. Sa crontab, `main/main/conf/crontab/sandbox`, porte deux lignes : le relevé des structures d'essai toutes les dix minutes, et leur purge chaque heure.

Ni la production ni la démo ne changent : leur crontab reste la leur.

## Étape 1 · Les deux tâches dans la crontab du bac à sable

- Nature : crontab
- Geste : poser
- Serveurs : bac à sable
- Compte : www-data
- Moment : hors mise en production
- Écrit : oui
- Irréversible : non
- Lire avant : ces lignes se posent à la main, en root, dans la crontab de `www-data`, la première fois que le bac à sable est installé.

```crontab jouer
*/10 * * * * php /var/www/otf/framework/lime.php -e sandbox exemple/cron/releve
0 * * * * php /var/www/otf/framework/lime.php -e sandbox exemple/cron/purge
```
