# Codeur, annexe : les cas rares

Annexe du skill `codeur` (`SKILL.md` du même dossier), qui dit quand la lire, dans « Les annexes ».

## Un drapeau qui dépend de l'environnement

- **Un drapeau de produit ou un droit qui dépend de l'environnement se lit par une closure ou une
  méthode qu'un test remet à la valeur de production, jamais par une constante calculée sur
  `LIME_ENV`.** Une constante se définit une fois par processus, donc aucun test n'éprouve le côté
  fermé, celui que la production sert à presque tous. Modèle : `DashboardSetting::$enabled`
  (`base/dashboard/Dashboard.s.php`), la barrière dans `isEnabled()`. Une constante existante
  (`FEATURE_INRAE`, `main/Lime.s.php`) se convertit quand un lot la touche, comme `FEATURE_AMAP` l'a été par `AmapSetting::getStructures()`
  (`commercialisation/amap/Amap.s.php`).

## Une colonne qu'une méthode d'élément se met à lire

- **Une colonne qu'une méthode d'élément se met à lire se cherche dans chaque sélection qui nourrit cet élément, pas dans celle des tests.** Une méthode `accept*`, `can*`, `assert*` ou `is*` est appelée par des écrans que le lot ne touche pas, chacun sur l'élément que sa sélection a chargé, souvent une sous-sélection écrite à la main. Les tests du lot montent leurs éléments par une sélection complète, donc ils restent verts sur la colonne qui manque ailleurs. Avant de livrer, relever les sous-sélections du module (`git grep -nE "'<propriété déléguée>' => \[" -- '*.php'`, plus les `select()` du model), et pour chacune ajouter la colonne ou établir qu'elle n'atteint pas la méthode ; le message de livraison dit combien ont été relues.

## Un nom que le lot retire ou renomme

**Un nom que le lot retire ou renomme laisse faux chaque commentaire qui le cite encore**, hors des fichiers du lot, et aucun test ne le voit. Le plan donne la liste de ces noms, chacun suivi de son `git grep -n -w <nom>` : chaque commentaire trouvé entre au plan comme un fichier à reprendre. Le diff prêt, la même recherche se rejoue sur ce qu'il retire vraiment. Elle rend chaque commentaire qui cite un identifiant que le diff enlève sans le remettre, et seulement quand plus aucune ligne de code ne le porte :

```bash
comm -23 <(git diff -U0 HEAD -- <fichiers du lot> | grep -E '^-[^-]' | grep -oE '[A-Za-z_][A-Za-z0-9_]*([a-z][A-Z]|_)[A-Za-z0-9_]*' | LC_ALL=C sort -u) <(git diff -U0 HEAD -- <fichiers du lot> | grep -E '^\+[^+]' | grep -oE '[A-Za-z_][A-Za-z0-9_]*([a-z][A-Z]|_)[A-Za-z0-9_]*' | LC_ALL=C sort -u) | xargs -I{} sh -c "git grep --untracked -n -w {} -- '*.php' '*.js' '*.css' | grep -vE '^[^:]+:[0-9]+:[[:space:]]*(//|\*|/\*|#)' | grep -q . || git grep --untracked -n -w {} -- '*.php' '*.js' '*.css'"
```

Étalon : `getOldName()` renommé dans un fichier et cité par le commentaire d'un autre, la commande rend la ligne du commentaire et rien d'autre. Elle ne lit que les identifiants (`camelCase`, `CONSTANTE_`, `snake_case`) : un mot du métier renommé dans la prose se cherche à la main.
