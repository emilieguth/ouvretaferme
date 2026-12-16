# 2026-11-27 · Des routes et des arguments qu'un shell relirait

- Chantier : exemple, lot E3
- Base : aucune
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

Chaque étape porte une route ou des arguments que le lecteur refuse : des guillemets qui se referment avant la fin, une commande entre `$(` et `)` ou entre accents graves, une tabulation, une barre oblique inverse, des apostrophes, et une heure du déroulé dite autrement que par son origine.

## Étape 1 · Des guillemets refermés au milieu

- Nature : configure
- Route : exemple/configure/relecture
- Arguments : x="a"; touch /tmp/otf-migration-format-x; ""
- Serveurs : production
- Moment : après le code
- Écrit : non

## Étape 2 · Une commande entre $( et )

- Nature : configure
- Route : exemple/configure/relecture
- Arguments : x="$(id)"
- Serveurs : production
- Moment : après le code
- Écrit : non

## Étape 3 · Une commande entre accents graves

- Nature : configure
- Route : exemple/configure/relecture
- Arguments : x="`id`"
- Serveurs : production
- Moment : après le code
- Écrit : non

## Étape 4 · Une tabulation

- Nature : configure
- Route : exemple/configure/relecture
- Arguments : x="a	b"
- Serveurs : production
- Moment : après le code
- Écrit : non

## Étape 5 · Un guillemet échappé

- Nature : configure
- Route : exemple/configure/relecture
- Arguments : x="a\" b"
- Serveurs : production
- Moment : après le code
- Écrit : non

## Étape 6 · Des guillemets jamais refermés

- Nature : configure
- Route : exemple/configure/relecture
- Arguments : x="a b
- Serveurs : production
- Moment : après le code
- Écrit : non

## Étape 7 · Une suite collée aux guillemets

- Nature : configure
- Route : exemple/configure/relecture
- Arguments : x="a b"c
- Serveurs : production
- Moment : après le code
- Écrit : non

## Étape 8 · Des apostrophes

- Nature : configure
- Route : exemple/configure/relecture
- Arguments : x='a b'
- Serveurs : production
- Moment : après le code
- Écrit : non

## Étape 9 · Deux espaces entre deux arguments

- Nature : configure
- Route : exemple/configure/relecture
- Arguments : x="a b"  y=1
- Serveurs : production
- Moment : après le code
- Écrit : non

## Étape 10 · Une route à deux actions

- Nature : configure
- Route : exemple/configure/relecture:test:autre
- Serveurs : production
- Moment : après le code
- Écrit : non

## Étape 11 · Une route à l'action vide

- Nature : configure
- Route : exemple/configure/relecture:
- Serveurs : production
- Moment : après le code
- Écrit : non

## Étape 12 · Une action qui porte un tiret

- Nature : configure
- Route : exemple/configure/relecture:a-b
- Serveurs : production
- Moment : après le code
- Écrit : non

## Étape 13 · L'heure du déroulé dite autrement

- Nature : php
- Serveurs : production
- Moment : après le code
- Écrit : non
- Valeur debut : début du déroulé, à la main

```php jouer
echo strlen('{debut}')."\n";
```
