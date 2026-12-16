# 2026-11-28 · Des étapes système et mysql qu'aucune machine ne relit

- Chantier : exemple, lot E4
- Base : aucune
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

Daté du jour où le contrôle devient exigé : chaque étape manque le sien. Le même texte daté de la veille se lit sans refus.

## Étape 1 · Un dossier posé sans contrôle

- Nature : système
- Serveurs : production
- Compte : root
- Moment : après le code
- Écrit : oui
- Irréversible : non
- Retour : aucun.

```bash jouer
mkdir -p /var/log/otf-exemple
```

## Étape 2 · Une lecture sans attendu

- Nature : système
- Serveurs : production
- Compte : www-data
- Moment : après le code
- Écrit : non

```bash jouer
php -v
```

## Étape 3 · Une requête sans contrôle

- Nature : mysql
- Serveurs : production
- Compte : root
- Moment : après le code
- Écrit : oui
- Irréversible : non
- Retour : aucun.

```sql jouer
DROP USER IF EXISTS 'exemple'@'localhost';
```

## Étape 4 · Un attendu qui décrit la ligne

- Nature : système
- Serveurs : production
- Compte : www-data
- Moment : après le code
- Écrit : non
- Attendu : la version, `8.4`

```bash jouer
php -r 'echo PHP_VERSION, "\n";'
```
