# 2026-11-27 · Une route à action, des arguments entre guillemets et l'heure du déroulé

- Chantier : exemple, lot E3
- Base : aucune
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

Cas du corpus de la route qui nomme son action, des valeurs d'argument qui portent une espace, et de la valeur que l'exécutant de Mycelium fournit seul, l'heure de début du déroulé.

## Étape 1 · Une relecture bornée à l'heure du déroulé

- Nature : configure
- Route : exemple/configure/relecture:test
- Arguments : write=1 before="{debut}" label="deux mots, sans guillemet" vide=""
- Valeur debut : début du déroulé
- Serveurs : production
- Moment : après le code
- Écrit : oui
- Irréversible : non
- Retour : aucun.

```php controle
echo \user\User::model()->whereId(0)->exists() ? 'DEJA JOUEE' : 'A JOUER';
echo "\n";
```

## Étape 2 · Une lecture qui reçoit l'heure du déroulé

- Nature : php
- Serveurs : production, dev
- Moment : après le code
- Écrit : non
- Valeur debut : début du déroulé

```php jouer
echo strlen('{debut}')."\n";
```

## Étape 3 · Une heure du déroulé et une valeur qu'une personne fournit

- Nature : configure
- Route : exemple/configure/relecture
- Arguments : before={debut} calls={appels}
- Valeur debut : début du déroulé
- Valeur appels : saisie, le nombre d'appels relevé la veille
- Serveurs : production
- Moment : après le code
- Écrit : oui
- Irréversible : non
- Retour : aucun.

```php controle
echo \user\User::model()->whereId(0)->exists() ? 'DEJA JOUEE' : 'A JOUER';
echo "\n";
```
