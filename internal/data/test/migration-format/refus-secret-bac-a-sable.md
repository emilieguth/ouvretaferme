# 2026-11-28 · Une clé tierce qui change de place, et celle que le bac à sable reçoit à part

- Chantier : exemple, lot E5
- Base : aucune. Des lignes de `main/secret.c.php`.
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

Cas du corpus daté du jour où une étape secret qui nomme la démo ou le bac à sable avec un autre serveur ne fait que remplacer des propriétés : une ligne ajoutée pour la production et le bac à sable, et un remplacement qui attend aussi une valeur pour la démo, sont refusés. Le remplacement seul, la valeur du bac à sable dans une étape à lui, et la valeur de la production et de la dev passent.

## Étape 1 · La clé de l'API, ajoutée partout

- Nature : secret
- Serveurs : production, bac à sable
- Moment : après le code
- Valeur apiKey : saisie, la clé que le tableau de bord du service donne
- Écrit : oui
- Irréversible : non
- Retour : retirer la ligne ajoutée.

```php jouer
\exemple\ExempleSetting::$apiKey = '{apiKey}';
```

```php controle
echo (\exemple\ExempleSetting::$apiKey !== '') ? 'DEJA JOUEE' : 'A JOUER';
echo "\n";
```

## Étape 2 · Un remplacement qui attend une valeur

- Nature : secret
- Serveurs : production, démo
- Moment : après le code
- Remplace : `\exemple\ExempleSetting::$oldKey` par `\exemple\ExempleSetting::$newKey`
- Valeur newKey : saisie, la clé que le tableau de bord du service donne
- Écrit : oui
- Irréversible : non
- Retour : la copie du secret faite par le bloc se remet.

```php controle
echo str_contains(file_get_contents(LIME_DIRECTORY.'/main/secret.c.php'), 'ExempleSetting::$oldKey') ? 'A JOUER' : 'DEJA JOUEE';
echo "\n";
```

## Étape 3 · Le remplacement seul, partout

- Nature : secret
- Serveurs : production, démo, bac à sable, dev
- Moment : après le code
- Remplace : `\exemple\ExempleSetting::$oldKey` par `\exemple\ExempleSetting::$newKey`
- Écrit : oui
- Irréversible : non
- Retour : la copie du secret faite par le bloc se remet.

```php controle
echo str_contains(file_get_contents(LIME_DIRECTORY.'/main/secret.c.php'), 'ExempleSetting::$oldKey') ? 'A JOUER' : 'DEJA JOUEE';
echo "\n";
```

## Étape 4 · La clé de test du bac à sable

- Nature : secret
- Serveurs : bac à sable
- Moment : après le code
- Valeur apiKey : saisie, la clé de test que le tableau de bord du service donne
- Écrit : oui
- Irréversible : non
- Retour : retirer la ligne ajoutée.

```php jouer
\exemple\ExempleSetting::$apiKey = '{apiKey}';
```

```php controle
echo (\exemple\ExempleSetting::$apiKey !== '') ? 'DEJA JOUEE' : 'A JOUER';
echo "\n";
```

## Étape 5 · La clé de la production et de la dev

- Nature : secret
- Serveurs : production, dev
- Moment : après le code
- Valeur apiKey : saisie, la clé que le tableau de bord du service donne
- Écrit : oui
- Irréversible : non
- Retour : retirer la ligne ajoutée.

```php jouer
\exemple\ExempleSetting::$apiKey = '{apiKey}';
```

```php controle
echo (\exemple\ExempleSetting::$apiKey !== '') ? 'DEJA JOUEE' : 'A JOUER';
echo "\n";
```
