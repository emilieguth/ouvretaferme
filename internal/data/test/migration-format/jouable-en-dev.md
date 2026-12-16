# 2026-11-18 · Un témoin que la route joue et contrôle en dev

- Chantier : exemple, lot E3
- Base : aucune
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

Cas du corpus que `data/migration` joue pour de bon : l'étape 1 pose un fichier témoin dans le dossier temporaire de la machine, son contrôle le cherche, son retour le retire. Le code porte des caractères qu'un shell relirait ($, |, ;, >, apostrophes et guillemets) : il arrive tel quel à PHP.

## Étape 1 · Le fichier témoin

- Nature : php
- Serveurs : dev
- Moment : hors mise en production
- Écrit : oui
- Irréversible : non
- Retour : bloc

```php controle
$file = sys_get_temp_dir().'/otf-migration-format-temoin';
echo is_file($file) ? 'DEJA JOUEE' : 'A JOUER';
echo "\n";
```

```php jouer
$file = sys_get_temp_dir().'/otf-migration-format-temoin';
$text = 'a | b; c > d "e" $f';
file_put_contents($file, $text);
echo strlen($text) > 0 ? "pose\n" : '';
```

```php retour
unlink(sys_get_temp_dir().'/otf-migration-format-temoin');
```

## Étape 2 · Une lecture qui n'écrit rien

- Nature : php
- Serveurs : dev, production
- Moment : avant les scripts
- Écrit : non
- Attendu : fin

```php jouer
echo "fin\n";
```

## Étape 3 · Une reprise qui ne vaut qu'en production

- Nature : configure
- Route : exemple/configure/relecture
- Arguments : write=1
- Serveurs : production
- Moment : après le code
- Écrit : oui
- Irréversible : les relectures d'avant sont remplacées.
- Retour : aucun.
- Outil permanent : oui

```php controle
echo \user\User::model()->whereId(0)->exists() ? 'DEJA JOUEE' : 'A JOUER';
echo "\n";
```
