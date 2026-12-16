# 2026-11-18 · Des clés que leur nature refuse

- Chantier : exemple, lot E3
- Base : aucune
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

## Étape 1 · Sans nature

- Serveurs : dev

## Étape 2 · Une nature inconnue

- Nature : sql
- Serveurs : dev

## Étape 3 · Un script qui redit ce que son fichier porte

- Nature : script
- Moment : avant le code

## Étape 4 · Des valeurs hors vocabulaire

- Nature : php
- Serveurs : prod
- Moment : après les scripts
- Pas avant : 2026-11-18
- Écrit : peut-être

```php jouer
echo "fin\n";
```

## Étape 5 · Une fenêtre qui se ferme avant de s'ouvrir, et des clés d'une autre nature

- Nature : php
- Route : exemple/configure/relecture
- Compte : root
- Serveurs : production
- Moment : après le code
- Pas avant : 2026-11-25 10:15
- Pas après : 2026-11-18 08:00
- Écrit : non
- Irréversible : non
- Retour : aucun.
- Sinon : rien.
- Après : étape 6

```php jouer
echo "fin\n";
```

## Étape 6 · Une étape qui écrit sans dire ce qui se perd ni comment revenir

- Nature : configure
- Serveurs : production
- Moment : après le code
- Écrit : oui
- Arguments : -e prod write=1
- Outil permanent : non
- Arrêt si : la sortie est vide

```php controle
echo 'DEJA JOUEE', 'A JOUER';
```

## Étape 7 · Une lecture qui se dit bloquante d'un mot que la clé ne connait pas

- Nature : php
- Serveurs : production
- Moment : après le code
- Écrit : non
- Attendu : RIEN A FAIRE
- Bloquant : oui

```php jouer
echo "RIEN A FAIRE\n";
```

## Étape 8 · Une lecture sans clé Attendu qui se dit non bloquante

- Nature : php
- Serveurs : production
- Moment : après le code
- Écrit : non
- Bloquant : non

```php jouer
echo "fin\n";
```

## Étape 9 · Une étape qui écrit et se dit non bloquante

- Nature : php
- Serveurs : production
- Moment : après le code
- Écrit : oui
- Irréversible : non
- Retour : aucun.
- Attendu : FAIT
- Bloquant : non

```php jouer
echo "FAIT\n";
```

```php controle
echo 'DEJA JOUEE', 'A JOUER';
```

## Étape 10 · Une lecture sql qui se dit non bloquante

- Nature : mysql
- Serveurs : production
- Compte : root
- Moment : après le code
- Écrit : non
- Attendu : 0
- Bloquant : non

```sql jouer
SELECT 0;
```
