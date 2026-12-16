# Eucalyptus · fiche de référence

Eucalyptus gunnii ou E. cinerea, myrtacées. Cépée conduite pour le feuillage coupé : la souche est recépée chaque fin d'hiver et ne porte que des rameaux de l'année, à feuillage juvénile. Ce n'est pas l'arbre adulte de 15 m, à feuilles en faux et tronc pelé.

## Proportions
- Hauteur et emprise : le recépage annuel (RHS, de février à mars) fait repartir de la souche des pousses de l'année, qui montent à 2 à 2,5 m dans la saison. Retenu : **d = 1,5 m, h = 2,5 m**, rapport largeur sur hauteur 0,6. Plus haut que large.
- Port : pas de tronc. Une souche basse (lignotuber, 20 à 30 cm de large, au ras du sol) d'où partent 8 à 12 rameaux longs, fins et souples, presque droits, ouverts de 5 à 30° de la verticale, dont le bout s'incline vers l'extérieur. Une gerbe, étroite au pied et ouverte en haut, à claire-voie : on voit le jour entre les baguettes.
- Rameaux : rougeâtres à gris rosé, 1 à 2 cm au pied, garnis de feuilles sur toute leur longueur ou presque. Pas de ramification visible à l'échelle du jeu.
- Feuilles juvéniles : rondes comme des pièces, 3 à 6 cm de diamètre, sessiles, opposées, enfilées par paires sur le rameau, chaque paire tournée d'un quart de tour par rapport à la précédente. Bleu gris argenté, mates, pruineuses. Les jeunes paires du bout sont plus petites et plus claires.
- À l'échelle du jeu une feuille de 5 cm ne fait pas un pixel : le modèle grossit les disques (15 à 20 cm) et en réduit le nombre, pour que le motif « pièces enfilées sur une baguette » survive.

Les proportions tiennent ensemble : des rameaux de 2,2 à 2,5 m ouverts de 17° en moyenne donnent 0,75 m de rayon en tête, soit 1,5 m d'emprise pour 2,5 m de haut.

## Traits qui font reconnaître, dans l'ordre
1. Une gerbe de baguettes fines depuis une souche basse, sans tronc ni houppier.
2. Des disques ronds posés par paires le long de chaque baguette, du bas jusqu'au bout.
3. La couleur : bleu gris argenté, froid, sur un bois rougeâtre. Aucun vert franc.

## Confusions et ce qui sépare
- **Olivier** : gris argenté lui aussi, mais un tronc unique noueux et un houppier en boule de feuilles étroites. L'eucalyptus n'a ni tronc ni boule, et ses feuilles sont des disques.
- **Laurier** : buisson ou boule dense vert sombre brillant, feuilles en lance. L'eucalyptus est clair, bleuté, ajouré.
- **Saule (osier)** : gerbe de baguettes aussi, mais nues ou à feuilles étroites en lanière, vert jaune. L'eucalyptus porte des disques bleutés par paires.
- **Figuier** : charpente basse et étalée, grandes feuilles palmées vert franc.
- **Arbres fruitiers** : un tronc, une boule verte. Tout l'inverse.
- **Sureau, noisetier** : touffes de cannes, mais sous une couronne verte pleine. Ici les cannes sont garnies sur toute leur longueur et il n'y a pas de couronne.

## Couleurs (quatre au plus)
- Moyen : `#84a6ae`, les disques, bleu gris.
- Clair : `#bfd5d6`, les jeunes paires du bout et une paire sur trois, argenté.
- Sombre : `#9a5546`, les rameaux, rougeâtre.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`), famille de repli `tree`.
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m).
- Pas de fruit : la récolte est le rameau.

## Sources
- https://www.rhs.org.uk/plants/eucalyptus/pruning-guide (recépage annuel en fin d'hiver, retour du feuillage juvénile)
- https://publish.csiro.au/an/EA98053 (Wirthensohn et Sedgley, essai de 17 eucalyptus pour le feuillage coupé, rabattage d'E. gunnii)
- Diamètre des feuilles, nombre et longueur des rameaux : ordres de grandeur horticoles courants, non mesurés sur une source ouverte pendant cette passe.

## Jugement à l'aveugle (lot 51, t3)

3 juges sur 3 nomment l'eucalyptus (un sûr, deux hésitants avec la gypsophile en seconde lecture). Les feuilles rondes bleu gris par paires sur tiges rougeâtres tranchent. Reste faible : feuilles flottantes, peu attachées aux tiges en gros plan, silhouette en nuage de taches éparses, tiges qui s'effacent à la taille du jeu.
