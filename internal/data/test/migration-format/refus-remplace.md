# 2026-11-28 · Des clés Remplace et des étapes migrate mal écrites

- Chantier : exemple, lot E4
- Base : aucune
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

Chaque étape porte une faute de la clé « Remplace » ou de la nature `migrate`.

## Étape 1 · Une propriété mal nommée, puis la même deux fois, une propriété changée en méthode, une méthode pour elle-même

- Nature : secret
- Serveurs : production
- Moment : après le code
- Remplace : `user\HelpSetting::$firstApiKey` par `\user\FirstSetting::$apiKey`
- Remplace : `\user\FirstSetting::$apiKey` par `\user\FirstSetting::$apiKey`
- Remplace : `\user\HelpSetting::$secondApiKey` par `\user\SecondSetting::$apiKey`
- Remplace : `\user\HelpSetting::$secondApiKey` par `\user\SecondSetting::$key`
- Remplace : `\user\HelpSetting::$thirdApiKey` par `\user\ThirdSetting::setApiKey()`
- Remplace : `\user\HelpSetting::setFourthApiKey()` par `\user\HelpSetting::setFourthApiKey()`
- Écrit : oui
- Irréversible : non
- Retour : la copie se remet.

```php controle
echo str_contains(file_get_contents(LIME_DIRECTORY.'/main/secret.c.php'), 'HelpSetting') ? 'A JOUER' : 'DEJA JOUEE';
echo "\n";
```

## Étape 2 · Un remplacement qui joue aussi, sans contrôle

- Nature : secret
- Serveurs : production
- Moment : après le code
- Remplace : `\user\HelpSetting::$firstApiKey` par `\user\FirstSetting::$apiKey`
- Écrit : oui
- Irréversible : non
- Retour : la copie se remet.

```php jouer
\user\FirstSetting::$apiKey = 'x';
```

## Étape 3 · Une clé Remplace sur une étape php

- Nature : php
- Serveurs : production
- Moment : après le code
- Remplace : `\user\HelpSetting::$firstApiKey` par `\user\FirstSetting::$apiKey`
- Écrit : non

```php jouer
echo "lu\n";
```

## Étape 4 · Une migration qui joue un bloc

- Nature : migrate
- Serveurs : production
- Moment : après le code
- Écrit : oui
- Irréversible : non
- Retour : aucun.

```php jouer
\data\MigrateLib::all();
```

```php controle
$remaining = \structure\Structure::model()->whereVersion('<', 3370)->count();
echo $remaining > 0 ? 'A JOUER, '.$remaining.' structures' : 'DEJA JOUEE';
echo "\n";
```

## Étape 5 · Une migration sans contrôle, qui dit ne rien écrire

- Nature : migrate
- Serveurs : production
- Moment : après le code
- Écrit : non
