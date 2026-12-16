# Codeur, annexe : le schéma et la migration

Annexe du skill `codeur` (`SKILL.md` du même dossier), qui dit quand la lire, dans « Les annexes ».

## Toute modification d'un `.yml` se fait valider

Un schéma touché (`*/*/[a-z]*.yml` : nouvelle entité, nouveau champ, type, index, `UNIQUE`, nullabilité) **ne s'écrit jamais sans validation préalable de l'utilisateur**, même si le plan a reçu le go de l'architecte. Une table part en migration sur toutes les bases par structure et se défait mal.

**Un commentaire de `.yml` ne se fait pas valider**. Ce qui se valide est ce qui change la base : un diff dont chaque ligne modifiée ne diffère que par ce qui suit son `#` ne déclenche ni migration ni régénération, donc il s'écrit sans question, ni à l'utilisateur ni à la session qui tient le chantier à sa place. Contrôle : `git diff -- <paquet>/<paquet>.yml`, où les lignes `-` et `+` sont identiques avant le `#`.

- Poser la question avant d'éditer, **après le go de l'architecte sur ce schéma**, avec : le diff exact du `.yml` proposé, les migrations que ça déclenche, ce que ça change pour les données existantes, et le plan de reprise s'il y en a un.
- **Dire, pour chaque colonne ou table neuve, sa règle d'anonymisation** dans `internal/data/Anonymize.s.php` (`RULES`, ou `MODULES_TRUNCATE` pour une table entière), ou dans le `lib/Data.o.php` d'un package fermé hors comptabilité (`getAnonymizeRules()`, `getAnonymizeTruncate()`), avec sa raison, et l'écrire dans le même lot que le `.yml`. La copie anonymisée des sauvegardes part chez une personne qui n'a le droit de lire en clair que la structure 7 : une colonne sans règle y part en clair. La sentinelle `internal/data/test/AnonymizeSentinel.t.php` refuse une colonne de texte, d'e-mail, de json ou d'adresse sans règle, mais elle ne voit pas une donnée personnelle rangée dans un autre type : une date de naissance, un numéro dans un entier, un montant qui désigne une personne. Celle-là se déclare de soi-même.
- **Un index se pose sur une référence, pas sur une date ni un montant**. Une référence qui filtre ou joint, élément délégué, id ou colonne d'état très sélective, porte le sien (`.claude/rules/code.md`, « Schémas `.yml` »). Une date, un datetime ou un montant seuls ne s'indexent pas : peu sélectifs, filtrés par plage, ils s'appuient sur l'index de la référence qui les accompagne. Deux cas font exception, et chacun écrit sa mesure dans la question posée : un balayage de la base commune où la date est l'unique filtre (cron, purge), justifié par l'`EXPLAIN` de cette requête, et une table d'une base `structure_<id>` dont la volumétrie le demande, mesurée par la commande du cas-vu. Les index existants ne se retirent pas en passant.
- Attendre le retour de l'utilisateur. En mode équipe, la question passe par le chef de projet, qui en fait une porte.
- Une modification de `.yml` non validée découverte à la relecture est un défaut vérifié, pas un écart.

## Un schéma commité met aussi la base de dev à jour

- **Un schéma commité met aussi la base de dev à jour** : `dev/module flags=EB` (table existante) ou
  `flags=ET` (table neuve) sur chaque entité touchée, en une seule commande : `flags=B` construit la
  table d'après le `.m.php`, et `flags=E` seul refuse un modèle dont une colonne manque en base.
  Sinon, tous les tests qui lisent la table rougissent chez les autres sessions (`Unknown column`,
  `Table doesn't exist`).
  - **Et il a son fichier de `migration/`**, daté, poussé avant le `.yml` pour ce qu'il ajoute et
    après lui pour ce qu'il retire (`migration/README.md`, « Un changement se pousse en deux
    temps »). La base
    de cette machine mise à jour ne règle que le cas des sessions qui la partagent ; celui qui tire
    le code ailleurs n'a rien. Les bases de structure se migrent seules par
    les `doNN` de `MigrateLib`, la base commune n'a aucun mécanisme, et c'est là que vivent `shop`,
    `selling`, `product`, `amap`, `quotation`, `structure`, `series`, `plant`, `payment`. Format et
    contrôle dans `migration/README.md`. Vaut aussi pour une reprise de données ou un `ALTER` à la
    main, qu'aucun `.yml` ne signale.
