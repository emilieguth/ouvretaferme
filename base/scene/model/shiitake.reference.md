# Shiitake · fiche de référence

Lentinula edodes cultivé sur bois, pendant une volée : un rondin de chêne posé incliné, d'où sortent les champignons. Ce n'est pas une plante, le modèle est le rondin et ses chapeaux.

## Proportions
- Rondin (bille de chêne) : 10 à 15 cm de diamètre, 90 à 120 cm de long en culture. La scène lui donne 0,4 m d'emprise : on modélise un tronçon court, dont le rapport longueur / diamètre tombe à 3 environ. Il est posé incliné de 15 à 25° (appuyé sur un autre ou sur une traverse) ou couché. Les deux bouts sont des coupes nettes, claires.
- Chapeau : 5 à 15 cm de diamètre, 7 à 12 cm à la récolte, soit de la moitié au diamètre entier du rondin. Convexe puis aplati en ombrelle, 3 à 4 fois plus large qu'épais, bord enroulé vers le dessous.
- Pied : 5 à 10 cm, 1 à 2 cm d'épaisseur, central ou un peu excentré, courbé. Il sort de l'écorce à l'horizontale sur les flancs et se redresse pour porter le chapeau à plat.
- 4 à 6 champignons visibles sur le tronçon, à des âges différents : deux ou trois ouverts, un moyen, un bouton. Ils sortent du dessus et des flancs, pas des bouts.
- Hauteur totale 0,3 m : le bout haut du rondin vers 0,22 m, le plus haut chapeau au-dessus.

Ces mesures tiennent ensemble : un rondin de 12 cm incliné à 20° sur 0,36 m monte de 12 cm, plus son diamètre, plus un pied de 6 cm et un chapeau, soit 0,3 m.

## Traits qui font reconnaître, dans l'ordre
1. Le couple rondin d'écorce brun gris et chapeaux bruns posés dessus. Aucune autre espèce du catalogue ne pousse sur une bille de bois.
2. Des chapeaux en ombrelle aplatie, brun chaud à brun foncé, cernés d'une marge crème (bord enroulé et écailles blanches).
3. Des tailles inégales et des pieds courts beiges qui partent du flanc du rondin.
4. Les bouts de coupe clairs, qui disent « bois scié » et non « pierre » ou « motte ».

## Confusions et ce qui sépare
- **Champignon de Paris** : chapeaux blancs en boule, serrés sur une motte sombre et basse. Le shiitake a des chapeaux bruns et plats, sur un cylindre incliné à bouts clairs.
- **Pleurote** : éventails gris étagés, sans pied, collés au flanc d'un bloc clair. Le shiitake a des chapeaux ronds vus de dessus, centrés sur un pied, bruns, et son support est sombre.
- **Souche ou buisson bas** : pas de bouts de coupe, pas de disques cernés de clair.

## Couleurs (quatre au plus)
- Sombre : `#5f3a22`, les chapeaux jeunes et le bouton.
- Moyen : `#9a5a2c`, les chapeaux ouverts (brun chaud) ; `#75614f`, l'écorce (brun gris).
- Clair : `#ecdcb8`, la marge des chapeaux, les pieds et les bouts de coupe.

## Sources
- Cornell Small Farms, « Shiitake Mushroom Basics » : chapeau de 3 à 6 pouces, pied de 2 à 4 pouces à la récolte. https://smallfarms.cornell.edu/resources/methods-of-commercial-mushroom-cultivation-in-the-northeastern-united-states/1-shiitake-mushroom-basics/
- Oregon State University Extension, EM 9162 : rondins de 2,5 à 7 pouces de diamètre. https://extension.oregonstate.edu/sites/default/files/documents/em9162.pdf
- GrowVeg, « Growing Shiitake Mushrooms on Logs » : chêne de 10 à 12 cm de diamètre, 1 m de long. https://www.growveg.com/guides/growing-shiitake-mushrooms-on-logs
- Pegler, cité par D. Moore, « Oriental edible mushrooms » : chapeau de 5 à 15 cm, pied court et trapu. https://www.davidmoore.org.uk/Assets/fungi4schools/Reprints/Mycologist_articles/Post-16/Foods/V17pp003-005oriental_edible_mushrooms.pdf

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m).

## Jugement à l aveugle (lot 56, t3)

3 juges sur 3 nomment le shiitake sur sa bûche. Deuxième hypothèse : pleurote sur bûche. Sur le rang, la bûche se confond avec la planche.
