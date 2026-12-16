# 2026-11-18 · Des blocs que leur nature refuse

- Chantier : exemple, lot E3
- Base : aucune
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

## Étape 1 · Une écriture sans contrôle, avec l'environnement écrit

- Nature : php
- Serveurs : production
- Moment : après le code
- Écrit : oui
- Irréversible : non
- Retour : bloc

```php jouer
passthru('php framework/lime.php -e prod data/migrate');
```

## Étape 2 · Un contrôle sans verdict, deux fois, et un attendu sur une écriture

- Nature : php
- Serveurs : production
- Moment : après le code
- Écrit : oui
- Irréversible : non
- Retour : aucun.
- Attendu : fin

```php controle
echo \user\User::model()->count(), "\n";
```

```php controle
echo 'DEJA JOUEE', 'A JOUER';
```

```bash jouer
php -v
```

```php retour
echo "défait\n";
```

## Étape 3 · Une lecture qui porte un contrôle, un retour et un bloc à jouer

- Nature : configure
- Route : exemple/configure/relecture
- Serveurs : production
- Moment : après le code
- Écrit : non
- Attendu : fin

```php controle
echo 'DEJA JOUEE', 'A JOUER';
```

```php retour
echo "défait\n";
```

```php jouer
echo "fin\n";
```

## Étape 4 · Un contrôle sql sans réponse attendue, un secret sans contrôle

- Nature : mysql
- Serveurs : dev
- Compte : root
- Moment : hors mise en production
- Écrit : oui
- Irréversible : non
- Retour : aucun.

```sql jouer
CREATE USER 'x'@'localhost';
```

```sql controle
SHOW GRANTS FOR 'x'@'localhost';
```

## Étape 5 · Un secret sans contrôle

- Nature : secret
- Serveurs : dev
- Moment : hors mise en production
- Écrit : oui
- Irréversible : non
- Retour : retirer la ligne.

```php jouer
\exemple\ExempleSetting::$password = 'x';
```
