# 2026-11-18 · Des clés et des blocs mal écrits

- Chantier : exemple, lot E3
- Base : aucune
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

## Étape 1 · Une fenêtre cachée sous une phrase

- Nature : php
- Serveurs : production
- Moment : après le code
- Écrit : non
- Lire avant : une phrase qui se poursuit
  sur la ligne d'après,
  - Pas avant : 2030-01-01 08:00
  - Arrêt si : json failed > 0

```php jouer
echo "fin\n";
```

## Étape 2 · Un bloc sans code, et un bloc avec sa balise

- Nature : php
- Serveurs : production
- Moment : après le code
- Écrit : oui
- Irréversible : non
- Retour : aucun.

```php controle

```

```php jouer
<?php
echo "fin\n";
```

## Étape 3 · L'environnement écrit derrière une option

- Nature : php
- Serveurs : production
- Moment : après le code
- Écrit : non

```php jouer
passthru('php framework/lime.php -c A=1 -e prod data/migrate');
```

## Étape 4 · Une route et des arguments qu'un shell relirait

- Nature : configure
- Route : -r/configure/x
- Arguments : calls=$(id) write=1;rm
- Serveurs : production
- Moment : après le code
- Écrit : non

## Étape 5 · Un bloc sans instruction

- Nature : php
- Serveurs : production
- Moment : après le code
- Écrit : non

```php jouer
// rien que ce commentaire, puis un mot seul
0
```

## Étape 06 · Un numéro à zéro
