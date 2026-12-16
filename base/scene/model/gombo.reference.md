# Gombo · fiche de référence

Plant adulte en pleine saison (juillet à septembre), au potager, en fleurs et en gousses. Les gousses sont posées par le socle (ligne `FRUITS` du compte rendu) : dressées contre la tige, à l'aisselle des feuilles, sous la couronne. Le modèle laisse donc la tige visible entre 0,5 et 0,85 de la hauteur, avec des pétioles longs qui écartent les limbes de l'axe.

## Proportions
- Hauteur : 1,2 à 1,5 m pour la variété courante des jardins français, 'Clemson Spineless' (fiches Vilmorin) ; la RHS donne 1 à 1,5 m, Wikipédia jusqu'à 2 m en climat chaud, les variétés naines 0,9 m. Retenir **1,2 m**.
- Emprise : espacement conseillé de 40 × 50 cm à 70 cm entre plants (fiches de semences). La RHS donne un étalement de 1 à 1,5 m, valable pour une plante pérenne en climat chaud, pas pour un rang de potager. Les limbes de 20 cm au bout de pétioles de 15 cm, en spirale, débordent l'espacement d'un rang serré : retenir **0,7 m** d'une pointe de feuille à l'autre, donc rapport largeur / hauteur ≈ **0,6** : un plant nettement plus haut que large, en colonne.
- Tige : unique, dressée, grosse (2 à 3 cm à la base), peu ramifiée ; le bas se dégarnit en cours de saison, les feuilles et les gousses se concentrent dans la moitié haute.
- Feuilles : alternes, en spirale, sur **de longs pétioles** (aussi longs que le limbe), limbe de **10 à 20 cm** de long et de large, **palmé, 5 à 7 lobes**, plus profondément découpé en haut du plant qu'en bas, bord denté. Portées à l'oblique, le limbe à peu près horizontal. Huit à quinze feuilles visibles à la fois.
- Recoupement : un pétiole de 12 à 15 cm levé à 40° avance de 10 cm, un limbe de 18 à 20 cm en ajoute autant, soit 28 à 35 cm de rayon, ce qui tient avec 0,7 m d'emprise. Les feuilles du sommet, jeunes et petites, se dressent en couronne à 1,1 à 1,2 m.
- Fleurs : solitaires à l'aisselle des feuilles du haut, en coupe d'hibiscus, 4 à 8 cm, cinq pétales **jaune pâle** au **cœur pourpre**. Une ou deux ouvertes à la fois, un jour chacune.
- Gousses : dressées vers le ciel, 8 à 15 cm, vert moyen, à cinq côtes, effilées, une par aisselle sous la couronne.

## Traits qui font reconnaître, dans l'ordre
1. **Une tige unique et dressée, haute**, plus haute que large, couronnée de feuilles : la silhouette d'un petit arbre plus que d'un buisson.
2. **De grandes feuilles palmées, profondément lobées**, au bout de longs pétioles, en étages alternes autour de la tige.
3. **Les fleurs jaune pâle à cœur pourpre** près du sommet et **les gousses vertes dressées** le long de la tige (socle).

## Confusions et ce qui sépare
- **Aubergine** : buisson en vase, aussi large que haut, charpente pourpre, feuilles ovales entières gris vert, fruits violets pendants. Le gombo est une colonne verte bien plus haute que large, à feuilles découpées en main, et ses gousses se dressent.
- **Poivron** : buisson bas (0,45 m), feuilles entières pointues vert brillant, cloches rouges pendantes. Le gombo est deux fois plus haut, sur une seule tige, à feuilles lobées.
- **Cotonnier** : buisson ramifié dès le bas, feuilles plus petites à 3 ou 5 lobes peu profonds, capsules blanches de coton. Le gombo garde une tige unique dégarnie du bas et des feuilles plus grandes et plus découpées.
- **Tournesol** : tige unique aussi, mais feuilles en cœur entières et un gros capitule jaune. Le gombo n'a pas de capitule ; ses fleurs sont petites, pâles et latérales.

## Couleurs (quatre au plus)
- Sombre : `#3d7a2e`, les limbes, vert franc mat.
- Moyen : `#86a84a`, tige et pétioles, vert clair qui répond aux gousses.
- Clair : `#f2e69a`, les pétales jaune pâle.
- Accent : `#6e1f45`, le cœur pourpre des fleurs.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`). Famille de repli `tall`.
- Ce qui doit marcher : le rang à 20 px/m, où le plant fait une soixantaine de pixels de haut avec l'exagération ×2,5.
- Les gousses du socle se dressent entre 0,5 et 0,85 de la hauteur, à 0,08 de l'emprise : aucune feuille dans cette colonne, seulement les pétioles qui la traversent.

## Sources
- Wikipédia, « Okra » : plante dressée jusqu'à 2 m, feuilles de 10 à 20 cm à 5 à 7 lobes, fleurs de 4 à 8 cm, blanches à jaunes à tache pourpre à la base ([lien](https://en.wikipedia.org/wiki/Okra)).
- RHS, *Abelmoschus esculentus* : hauteur 1 à 1,5 m, fleurs jaune pâle à cœur sombre jusqu'à 7 cm ([lien](https://www.rhs.org.uk/plants/71839/wd/details)).
- NC State Extension, *Abelmoschus esculentus* : feuilles palmées lobées, fleurs jaunes à cœur pourpre ([lien](https://plants.ces.ncsu.edu/plants/abelmoschus-esculentus/common-name/common-ivy/)).
- Vilmorin, 'Clemson Spineless' : hauteur 1,2 à 1,5 m, espacement 70 cm ([lien](https://www.bricomarche.com/p/gombo-clemson-spineless-vilmorin/3182670275999)).
- Futura-Sciences, « Gombo » : feuilles du haut plus découpées que celles du bas, variétés naines sous 0,9 m ([lien](https://www.futura-sciences.com/planete/definitions/botanique-gombo-7659/)).

## Jugement à l'aveugle

Lot 16, contre l'artichaut, le chou-fleur, le tournesol et le fenouil : 3 sur 3, dont deux sûrs. Deuxième hypothèse : mauve ou cotonnier, faute de gousse visible sur la planche.
