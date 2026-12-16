# 2026-11-12 · Un export de nuit lit la base sous un compte MySQL en lecture seule

- Chantier : exemple, lot E1
- Base : commune et sa démonstration, plus un compte MySQL neuf
- Entités : `exemple\Export` (table neuve `exempleExport`)
- Avant : aucun. Tant que la table manque, l'export répond en erreur ; tant que le compte ou son mot de passe manquent, il s'arrête sans rien lire.
- Écrit par : codeur exemple

Chaque nuit, un export lit la base commune et les bases des structures sous un compte MySQL à part, `lecture`, qui ne porte que `SELECT`. Il dépose son fichier sous une clé propre à chaque poste qui le relève. Une tâche de nuit retire les exports de plus d'un an.

Aucun droit ne se rejoue après un déploiement : une table neuve se lit dès qu'elle existe.

Dans un nom de base de `GRANT`, le souligné est un joker : il s'échappe, sans quoi `dev_ouvretaferme` ouvrirait aussi toute base nommée `devXouvretaferme`.

## Étape 1 · Aucune base ne se fait passer pour une base de structure

- Nature : php
- Serveurs : production
- Moment : avant le code
- Écrit : non
- Attendu : fin
- Lire avant : la commande imprime les bases dont le nom commence par `structure_` sans en être une, que le droit du compte ouvrirait. Elle ne doit imprimer que `fin`, sinon la base se renomme ou se supprime d'abord.

```php jouer
foreach(\user\User::model()->pdo()->query('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME REGEXP "^structure_" AND SCHEMA_NAME NOT REGEXP "^structure_[0-9]+$"') as $base) {
	echo $base[0], "\n";
}
echo "fin\n";
```

## Étape 2 · La table des exports

- Nature : script

## Étape 3 · Une clé par poste

- Nature : geste
- Serveurs : poste
- Postes : tilleul, chene, erable, frene
- Moment : avant le code
- Écrit : oui
- Irréversible : non
- Retour : aucun, une clé de poste n'ouvre rien tant qu'elle n'est pas posée sur le serveur.
- Lire avant : dans un terminal du poste. La commande range la clé sur le poste et imprime la ligne `\exemple\ExempleSetting::setKey('<poste>', '…');` que l'étape 7 pose.

```bash jouer
php bin/exemple-cle.php --creer
```

```bash controle
test -s ~/.exemple/export.key && echo 'DEJA JOUEE' || echo 'A JOUER'
```

## Étape 4 · Le compte `lecture` en dev

- Nature : mysql
- Serveurs : dev
- Compte : root
- Moment : hors mise en production
- Valeur motDePasse : saisie, tirée par `openssl rand -hex 24` dans un terminal
- Écrit : oui
- Irréversible : non
- Retour : bloc
- Attendu : `USAGE` et les deux `SELECT` de base, rien d'autre
- Lire avant : les instructions se tapent dans `sudo MYSQL_HISTFILE=/dev/null mysql`, elles ne se collent pas d'un fichier.

```sql jouer
CREATE USER 'lecture'@'localhost' IDENTIFIED BY '{motDePasse}' WITH MAX_USER_CONNECTIONS 2;
GRANT SELECT ON `dev\_ouvretaferme`.* TO 'lecture'@'localhost';
GRANT SELECT ON `dev\_structure\_%`.* TO 'lecture'@'localhost';
```

```sql controle
SHOW GRANTS FOR 'lecture'@'localhost';
```

```sql retour
DROP USER 'lecture'@'localhost';
```

## Étape 5 · Le mot de passe du compte en dev

- Nature : secret
- Serveurs : dev
- Moment : hors mise en production
- Valeur motDePasse : comme à l'étape 4
- Écrit : oui
- Irréversible : non
- Retour : retirer la ligne ferme toute lecture.

```php jouer
\exemple\ExempleSetting::$password = '{motDePasse}';
```

```php controle
echo \exemple\ExempleSetting::$password !== '' ? 'DEJA JOUEE' : 'A JOUER';
echo "\n";
```

## Étape 6 · Le compte `lecture` en production

- Nature : mysql
- Serveurs : production
- Compte : root
- Moment : après le code
- Valeur motDePasse : saisie, propre à la production, tirée par `openssl rand -hex 24` dans un terminal du serveur
- Écrit : oui
- Irréversible : non
- Retour : bloc
- Attendu : `USAGE` et les deux `SELECT` de base, rien d'autre
- Lire avant : les instructions se tapent dans `sudo MYSQL_HISTFILE=/dev/null mysql`, elles ne se collent pas d'un fichier.

```sql jouer
CREATE USER 'lecture'@'localhost' IDENTIFIED BY '{motDePasse}' WITH MAX_USER_CONNECTIONS 2;
GRANT SELECT ON `ouvretaferme`.* TO 'lecture'@'localhost';
GRANT SELECT ON `structure\_%`.* TO 'lecture'@'localhost';
```

```sql controle
SHOW GRANTS FOR 'lecture'@'localhost';
```

```sql retour
DROP USER 'lecture'@'localhost';
```

## Étape 7 · Les clés et le mot de passe sur le serveur

- Nature : secret
- Serveurs : production
- Moment : après le code
- Valeur cleTilleul : saisie, la ligne imprimée par l'étape 3 sur tilleul
- Valeur cleChene : saisie, la ligne imprimée par l'étape 3 sur chene
- Valeur cleErable : saisie, la ligne imprimée par l'étape 3 sur erable
- Valeur cleFrene : saisie, la ligne imprimée par l'étape 3 sur frene
- Valeur motDePasse : comme à l'étape 6
- Valeur cleSignature : saisie, tirée par `openssl rand -hex 32` dans un terminal du serveur, jamais sur un poste
- Écrit : oui
- Irréversible : non
- Retour : retirer la ligne de la clé de signature ferme tout dépôt.

```php jouer
\exemple\ExempleSetting::setKey('tilleul', '{cleTilleul}');
\exemple\ExempleSetting::setKey('chene', '{cleChene}');
\exemple\ExempleSetting::setKey('erable', '{cleErable}');
\exemple\ExempleSetting::setKey('frene', '{cleFrene}');
\exemple\ExempleSetting::$password = '{motDePasse}';
\exemple\ExempleSetting::setKey('signature', '{cleSignature}');
```

```php controle
$keys = ['tilleul', 'chene', 'erable', 'frene', 'signature'];
$ready = (array_filter($keys, fn($key) => \exemple\ExempleSetting::hasKey($key) === FALSE) === [] and \exemple\ExempleSetting::$password !== '');
echo $ready ? 'DEJA JOUEE' : 'A JOUER';
echo "\n";
```

## Étape 8 · La purge de nuit en production

- Nature : crontab
- Geste : poser
- Serveurs : production
- Moment : après le code
- Écrit : oui
- Irréversible : non

```crontab jouer
41 3 * * * php /var/www/otf/framework/lime.php -e prod exemple/cron/exportClean
```

## Étape 9 · La purge de nuit en dev

- Nature : crontab
- Geste : poser
- Serveurs : dev
- Moment : hors mise en production
- Écrit : oui
- Irréversible : non
- Lire avant : seulement pour qui installe sa crontab depuis `main/main/conf/crontab/dev`.

```crontab jouer
41 3 * * * php /var/www/otf/framework/lime.php -e dev exemple/cron/exportClean
```

## Étape 10 · Un export d'essai

- Nature : geste
- Serveurs : poste
- Postes : un seul, qui porte sa clé
- Moment : après le code
- Après : étape 7
- Écrit : non
- Lire avant : la sortie attendue est `waiting` et un id. Rien ne reste sur le poste, et l'export d'essai expire seul au bout de trente minutes.

```bash jouer
php bin/exemple-export.php --essai
```

## Étape 11 · Le relevé de l'export d'essai

- Nature : geste
- Serveurs : poste
- Postes : un seul, celui de l'étape 10
- Moment : après le code
- Valeur id : saisie, l'id imprimé par l'étape 10
- Écrit : non
- Lire avant : le fichier se lit sur la sortie standard.

```bash jouer
php bin/exemple-export.php --relever {id}
```
