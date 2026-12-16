# 2026-11-18 · Des valeurs mal déclarées

- Chantier : exemple, lot E3
- Base : aucune
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

## Étape 1 · Un passage à blanc

- Nature : configure
- Route : exemple/configure/relecture
- Arguments : calls={appels}
- Valeur inutile : saisie, de nulle part
- Valeur origine : lue quelque part
- Serveurs : production
- Moment : après le code
- Écrit : non

## Étape 2 · Un passage qui écrit

- Nature : configure
- Route : exemple/configure/relecture
- Arguments : calls={appels} token={jeton} write=1
- Valeur appels : sortie de l'étape 2, json toCall
- Valeur jeton : comme à l'étape 1
- Si : total > 0
- Serveurs : production
- Moment : après le code
- Écrit : oui
- Irréversible : non
- Retour : aucun.

```php controle
echo '{appels}' === '' ? 'DEJA JOUEE' : 'A JOUER';
```

## Étape 3 · Une condition sans suite

- Nature : configure
- Route : exemple/configure/relecture
- Arguments : calls={appels}
- Valeur appels : sortie de l'étape 1, motif « toCall (\d+) »
- Si : appels >> 0
- Serveurs : production
- Moment : après le code
- Écrit : non

## Étape 4 · Une valeur écrite nue dans le code

- Nature : php
- Valeur seuil : saisie, lue dans le tableau de bord
- Serveurs : production
- Moment : après le code
- Écrit : non

```php jouer
if(\user\User::model()->count() > {seuil}) {
	echo 'au-dessus de '.{seuil}.'.', "\n";
}
```

## Étape 5 · Une valeur entre guillemets doubles

- Nature : php
- Valeur nom : saisie, lue dans le tableau de bord
- Serveurs : production
- Moment : après le code
- Écrit : non

```php jouer
echo "bonjour {nom}\n";
echo '{nom}', "\n";
```

## Étape 6 · Un compte à mot de passe

- Nature : mysql
- Serveurs : production
- Compte : root
- Moment : après le code
- Valeur motDePasse : saisie, tirée par `openssl rand -hex 24`
- Écrit : oui
- Irréversible : non
- Retour : aucun.

```sql jouer
CREATE USER IF NOT EXISTS 'exemple'@'localhost' IDENTIFIED BY '{motDePasse}';
```

## Étape 7 · La connexion éprouvée par ce mot de passe

- Nature : php
- Valeur motDePasse : comme à l'étape 6
- Serveurs : production
- Moment : après le code
- Écrit : non

```php jouer
new \PDO('mysql:host=localhost', 'exemple', '{motDePasse}');
echo "connecté\n";
```
