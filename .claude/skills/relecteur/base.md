# Relecteur, le schéma et la base

Annexe du skill `relecteur`, à lire quand le diff touche un `.yml`, `Migrate.l.php` ou `base/sandbox/lib/Demo.l.php` (table en tête de `SKILL.md`). Ses commandes s'ajoutent à la passe automatique du tronc, sur les mêmes fichiers.

## Un index du diff

**Un index du diff se juge dans les deux sens.** Une référence neuve qui filtre ou joint sans index est un défaut, et un index neuf sur une date, un datetime ou un montant seuls en est un aussi, sauf la mesure écrite qui le justifie (skill `codeur`, « Toute modification d'un `.yml` se fait valider », annexe `schema.md`). Le contrôle est l'`EXPLAIN` de la requête réelle, joué sur la table qui compte, et son résultat va au verdict.

## Les commandes de la passe automatique sur le schéma

```bash
# Une migration doNN ajoutée sans que MigrationIdempotent la couvre : doit rendre 0
# (skill codeur, « Qui casse un test le répare » : sa couverture fait partie de la migration)
docker exec -w /var/www/otf php-fpm-otf php framework/lime.php -e dev \
  dev/test package=data file=MigrationIdempotent 2>&1 | grep -c "agit : c'est elle que ce test doit éprouver"
# contrôle du contrôle : une doNN livrée sans couverture fait rendre 1

# Un .yml du diff : chaque table touchée existe en dev avec les colonnes du .yml
# (la base de dev se met à jour par dev/module flags=B ou flags=T dans le même geste que le schéma)
mysql -u claude -N -e "SHOW COLUMNS FROM dev_ouvretaferme.<table>" | cut -f1
# à comparer aux champs de l'entité dans le .yml ; une base de structure se lit sur dev_structure_7.<table>
# contrôle du contrôle : une colonne du .yml absente de la sortie est une base en retard, que les tests
# de la table disent en Unknown column
```

## Le rechargement de la démonstration

`sandbox/cron/demo` (`base/sandbox/page/cron/demo.p.php`) rejoue la démonstration publique toutes les nuits à 4 h, en recopiant la structure 7 de la production dans `demo_ouvretaferme` et `demo_structure_1`. **Les règles de cette copie vivent dans un seul fichier, `base/sandbox/lib/Demo.l.php`, et rien ne le rappelle à celui qui ajoute une table dans un autre package.** Quand il échoue, il n'y a aucun témoin : la démonstration reste sur ses données de la veille, et personne ne le voit avant de lire la sortie du cron.

Deux familles :

- **La table part entière.** Ce qui borne la copie d'une table de la base commune, c'est sa colonne `structure` : sans elle, `getCopyCondition()` rend `1`, et les lignes de tout le parc partent dans une démonstration publique. Une telle table est donc déclarée dans `COPY_MODULE_WHOLE` quand c'est voulu (un référentiel commun), ou écartée (`COPY_MODULE_EXCLUDE`, `COPY_PACKAGE_EXCLUDE`). Tant qu'elle est vide, rien ne se voit : **ce sont ses premières lignes, des mois plus tard, qui partent.**
- **Une colonne non nullable part à NULL.** La copie neutralise ce qui est anonymisé (`COPY_PROPERTY_EXCLUDE`) et ce qui pointe vers un module écarté ; si le schéma refuse NULL, l'insertion tombe. Même effet retard : la colonne se remplit un jour.

Le contrôle de tous les jours est la sentinelle `base/structure/test/DemoCopySentinel.t.php` (commande dans la passe automatique) : elle dérive l'inventaire du code, donc elle voit aussi les tables encore vides, que l'exécution laisse passer. Elle contrôle aussi les déclarations périmées : une colonne renommée reste dans la liste d'anonymisation sous son ancien nom, et **celle qui l'a remplacée part alors en clair dans une démonstration publique**.

Quand le diff touche `Demo.l.php` lui-même, la sentinelle ne suffit pas : lancer la copie réelle en dev, qui reconstruit les deux bases `demo_*` (jetables, le cron les refait) depuis la structure 7, présente en dev. Elle dure de l'ordre d'un quart d'heure, donc se lance en tâche de fond.

```bash
docker exec -w /var/www/otf php-fpm-otf php framework/lime.php -e dev sandbox/cron/demo
```

**Le statut de la structure de démonstration est le témoin du rechargement** : `DemoLib::close()` la passe en `CLOSED` avant le DROP, la copie maintient ce statut, `DemoLib::open()` la remet en `ACTIVE` une fois tout en place. Après l'exécution, la requête ci-dessous doit rendre `active` : si elle rend `closed`, le rechargement s'est arrêté en route, et la démonstration reste fermée jusqu'au passage suivant.

```bash
mysql -u claude -N -e "SELECT GROUP_CONCAT(status) FROM demo_ouvretaferme.structure;"
```
