# 2026-11-18 · Des postes mal dits

- Chantier : exemple, lot E3
- Base : aucune
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

## Étape 1 · Du php sur un poste

- Nature : php
- Serveurs : poste
- Postes : tous
- Moment : hors mise en production
- Écrit : non

```php jouer
echo "fin\n";
```

## Étape 2 · Un geste sur un serveur

- Nature : geste
- Serveurs : production
- Moment : après le code
- Écrit : non

## Étape 3 · Un geste sans ses postes

- Nature : geste
- Serveurs : poste
- Moment : après le code
- Écrit : non

## Étape 4 · Des postes en phrase

- Nature : geste
- Serveurs : poste
- Postes : tous les postes de l'équipe
- Moment : après le code
- Écrit : non

## Étape 5 · Des postes sans poste

- Nature : système
- Serveurs : production
- Postes : tous
- Compte : root
- Moment : après le code
- Écrit : non

```bash jouer
uptime
```

## Étape 6 · Un geste qui écrit sur chaque poste sans dire comment le constater

- Nature : geste
- Serveurs : poste
- Postes : tous
- Moment : hors mise en production
- Écrit : oui
- Irréversible : non
- Retour : retirer la ligne ajoutée.

```bash jouer
cp conf/local.exemple.json conf/local.json
```

## Étape 7 · Un contrôle de poste qui ne rend aucun verdict

- Nature : système
- Serveurs : poste
- Postes : tilleul, chene
- Compte : root
- Moment : hors mise en production
- Écrit : oui
- Irréversible : non
- Retour : aucun.

```bash jouer
apt install php8.5-yaml
```

```bash controle
php -m | grep -ix yaml
```
