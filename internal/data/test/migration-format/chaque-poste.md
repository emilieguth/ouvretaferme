# 2026-11-18 · Chaque poste de l'équipe règle un fichier que git ne suit pas

- Chantier : exemple, lot E3
- Base : aucune
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

Un geste à refaire sur chaque poste, parce qu'il porte sur un fichier que git ne suit pas : le dépôt ne peut pas l'apporter, et chaque personne le fait une fois chez elle. L'étape 2 montre la même chose pour un poste nommé, l'étape 3 pour un seul poste au choix.

## Étape 1 · Le réglage local de chaque poste

- Nature : geste
- Serveurs : poste
- Postes : tous
- Moment : hors mise en production
- Écrit : oui
- Irréversible : non
- Retour : retirer la ligne ajoutée.
- Lire avant : dans un terminal du poste, à la racine du dépôt. Le fichier n'est pas suivi par git, chacun le règle une fois chez soi.

```bash jouer
cp conf/local.exemple.json conf/local.json
```

```bash controle
test -f /var/www/otf/conf/local.json && echo 'DEJA JOUEE' || echo 'A JOUER'
```

## Étape 2 · Le paquet qui manque à deux postes

- Nature : système
- Serveurs : poste
- Postes : tilleul, chene
- Compte : root
- Moment : hors mise en production
- Écrit : oui
- Irréversible : non
- Retour : bloc

```bash jouer
apt install php8.5-yaml
```

```bash controle
php -m | grep -qix yaml && echo 'DEJA JOUEE' || echo 'A JOUER'
```

```bash retour
apt remove php8.5-yaml
```

## Étape 3 · L'essai depuis un poste

- Nature : geste
- Serveurs : poste
- Postes : un seul, n'importe lequel
- Moment : après le code
- Après : étape 1
- Écrit : non
