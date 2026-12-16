# 2026-11-28 · Les bases des structures migrées, deux lignes du secret qui changent de propriété

- Chantier : exemple, lot E4
- Base : bases des structures
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

Cas du corpus daté du jour où les étapes système et mysql portent un contrôle : la routine de `data/migrate`, deux lignes du secret qui changent de propriété sans changer de valeur, puis une commande système et une requête, chacune relue par une machine.

## Étape 1 · Les bases des structures

- Nature : migrate
- Serveurs : production, démo, dev
- Moment : après le code
- Écrit : oui
- Irréversible : non
- Retour : aucun, une colonne ajoutée reste vide.

```php controle
$remaining = \structure\Structure::model()->whereVersion('<', 3370)->count();
echo $remaining > 0 ? 'A JOUER, '.$remaining.' structures' : 'DEJA JOUEE';
echo "\n";
```

## Étape 2 · Trois clés qui changent de classe

- Nature : secret
- Serveurs : production, dev
- Moment : après le code
- Remplace : `\user\HelpSetting::$firstApiKey` par `\user\FirstSetting::$apiKey`
- Remplace : `\user\HelpSetting::$secondApiKey`
  par `\user\SecondSetting::$apiKey`
- Remplace : `\user\HelpSetting::setThirdApiKey()` par `\user\ThirdSetting::setApiKey()`
- Écrit : oui
- Irréversible : non
- Retour : la copie du secret faite par le bloc se remet.

```php controle
$text = file_get_contents(LIME_DIRECTORY.'/main/secret.c.php');
echo str_contains($text, 'HelpSetting::$') ? 'A JOUER' : 'DEJA JOUEE';
echo "\n";
```

## Étape 3 · Le dossier des journaux

- Nature : système
- Serveurs : production
- Compte : root
- Moment : après le code
- Écrit : oui
- Irréversible : non
- Retour : bloc

```bash jouer
mkdir -p -m 750 /var/log/otf-exemple
```

```bash controle
[ -d /var/log/otf-exemple ] && echo "DEJA JOUEE" || echo "A JOUER"
```

```bash retour
rmdir /var/log/otf-exemple
```

## Étape 4 · La version de PHP

- Nature : système
- Serveurs : production
- Compte : www-data
- Moment : après le code
- Écrit : non
- Attendu : 8.4

```bash jouer
php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION, "\n";'
```

## Étape 5 · Le compte de lecture

- Nature : mysql
- Serveurs : production
- Compte : root
- Moment : après le code
- Écrit : oui
- Irréversible : non
- Retour : aucun.
- Attendu : 1

```sql jouer
CREATE USER IF NOT EXISTS 'exemple'@'localhost' IDENTIFIED WITH auth_socket;
```

```sql controle
SELECT COUNT(*) FROM mysql.user WHERE user = 'exemple';
```

## Étape 6 · Le droit de lecture

- Nature : mysql
- Serveurs : production
- Compte : root
- Moment : après le code
- Écrit : oui
- Irréversible : non
- Retour : aucun.

```sql jouer
GRANT SELECT ON ouvretaferme.* TO 'exemple'@'localhost';
```

```php controle
echo \user\User::model()->whereId(0)->exists() ? 'A JOUER' : 'DEJA JOUEE';
echo "\n";
```
