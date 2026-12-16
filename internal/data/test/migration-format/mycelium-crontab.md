# 2026-11-24 · Deux tâches dans la crontab du second Lime

- Chantier : exemple, lot E2
- Base : aucune
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

Le lecteur admet le Lime de Mycelium, à son propre chemin, `/var/www/mycelium`, à côté de celui de Ouvretaferme : ses lignes de crontab se lisent comme les autres.

## Étape 1 · Deux tâches du second Lime

- Nature : crontab
- Geste : poser
- Serveurs : production
- Compte : www-data
- Moment : après le code
- Écrit : oui
- Irréversible : non

```crontab jouer
* * * * * php /var/www/mycelium/framework/lime.php -e prod exemple/cron/minute
37 4 * * * php /var/www/mycelium/framework/lime.php -e prod exemple/cron/nuit
```
