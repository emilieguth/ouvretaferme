# 2026-11-18 · Une colonne posée par son script, puis reprise

- Chantier : exemple, lot E3
- Base : commune et sa démonstration
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

Un script, puis une reprise jouable sans personne, puis une ligne de crontab retirée de deux serveurs.

## Étape 1 · La colonne

- Nature : script

## Étape 2 · La reprise des lignes d'avant

- Nature : php
- Serveurs : production, démo, dev
- Moment : après le code
- Écrit : oui
- Irréversible : non
- Retour : aucun, la reprise ne pose une valeur que là où il n'y en a pas.

```php controle
echo \user\User::model()->whereId(0)->exists() ? 'A JOUER' : 'DEJA JOUEE';
echo "\n";
```

```php jouer
echo "rien à reprendre\n";
```

## Étape 3 · La tâche de nuit retirée

- Nature : crontab
- Geste : retirer
- Serveurs : production, bac à sable
- Moment : après le code
- Écrit : oui
- Irréversible : non

```crontab jouer
41 3 * * * php /var/www/otf/framework/lime.php -e prod exemple/cron/exportClean
41 3 * * * php /var/www/otf/framework/lime.php -e sandbox exemple/cron/exportClean
```

## Étape 4 · Une lecture, sans contrôle

- Nature : php
- Serveurs : production, démo, dev
- Moment : après le code
- Après : étape 2
- Écrit : non

```php jouer
echo "lu\n";
```

## Étape 5 · Une écriture qui suit la lecture

- Nature : php
- Serveurs : production, démo, dev
- Moment : après le code
- Après : étape 4
- Écrit : oui
- Irréversible : non
- Retour : aucun.

```php controle
echo \user\User::model()->whereId(0)->exists() ? 'A JOUER' : 'DEJA JOUEE';
echo "\n";
```

```php jouer
echo "rien à écrire\n";
```
