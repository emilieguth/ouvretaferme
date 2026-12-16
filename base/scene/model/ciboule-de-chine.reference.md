# Ciboule · fiche de référence

*Allium fistulosum*. Touffe adulte au potager, pendant la plus grande partie de la saison : plusieurs pieds serrés, feuillage complet, avant la montée en graine. Pas de hampe florale (on la coupe au potager, et elle ne dure que quelques semaines au printemps).

## Proportions
- **Hauteur** de la touffe : 40 à 60 cm (Truffaut, ciboule blanche hâtive, 60 cm ; fiches de potager, 20 à 50 cm et touffes de 40 cm). Les essais polonais montent à 68 à 76 cm, sur des cultivars buttés pour le fût. On retient **45 cm**.
- **Pieds** : la plante talle et forme une touffe. Fiche de la banque de gènes japonaise, 6,9 fûts par plant pour une accession ; au potager, 3 à 6 pieds visibles par touffe à mi-saison. On retient **4 pieds**.
- **Fût** (pseudo-tige de gaines emboîtées, blanche) : 18 à 28 cm sur 12 à 17 mm chez les poireaux japonais (negi) conduits pour le fût ; au potager, sans buttage, **8 à 15 cm sur 1 à 1,5 cm**. Droit, **à peine renflé au pied, sans bulbe** (un renflement allongé, pas une tête ronde). On retient **13 cm sur 1,3 cm**, soit **30 % de la hauteur**.
- **Feuilles** : 2 à 6 par pied, **cylindriques et creuses**, 25 à 40 cm de long (Plants For A Future), de 0,8 à 1,5 cm de diamètre, effilées en pointe. On retient **3 feuilles par pied, 26 à 33 cm**. Vert foncé, légèrement bleuté, moins glauque que l'oignon.
- **Port** : feuilles **dressées**, à 5-25° de la verticale ; les pieds eux-mêmes s'écartent un peu du centre (8 à 15°), ce qui ouvre la touffe en V large, plus large en haut qu'au pied.
- **Emprise** : 15 à 25 cm en haut de la touffe. Recoupement : quatre pieds serrés sur 4 cm, plus des feuilles de 30 cm ouvertes à 20° (30 × sin 20° ≈ 10 cm de chaque côté) donnent 24 cm ; 13 cm de fût, plus 30 × cos 20° ≈ 28 cm de feuille, donnent 41 à 45 cm. Emprise sur hauteur ≈ **0,45 à 0,5**, cohérent avec `d` = 0,2 m.

Le modèle exagère, pour tenir à 20 px/m, le diamètre des fûts et des tubes (environ deux fois) : à cette échelle la touffe fait une vingtaine de pixels de haut.

## Traits qui font reconnaître, dans l'ordre
1. **Plusieurs fûts blancs, droits et fins**, séparés, qui s'écartent un peu du pied : une botte de petits poireaux, sans bulbe ni tête.
2. Sur chaque fût, des **tubes ronds vert foncé, dressés**, effilés en pointe ; l'ensemble fait une touffe en V, plus haute que large.
3. Un **passage net du blanc au vert** à un petit tiers de la hauteur, à la même hauteur sur tous les pieds.

## Confusions et ce qui sépare
- **Oignon** : un pied unique, un **gros bulbe doré** en toupie posé au sol, des tubes vert bleuté. La ciboule a plusieurs pieds, **aucun bulbe**, des fûts blancs droits et un vert plus franc.
- **Poireau** : un **seul fût épais** (4 cm), haut de 40 % du plant, et des **lames plates en éventail dans un plan**, qui retombent. La ciboule a plusieurs fûts fins, des tubes ronds dressés tout autour, rien qui retombe.
- **Ciboulette** : touffe **dense de dizaines de brins fins** (2 à 3 mm), basse (25 à 30 cm), sans fût blanc visible, souvent piquée de pompons roses. La ciboule a peu de pièces mais épaisses, et des fûts blancs nus au pied.
- **Ail** (le juge du tour 3 hésitait déjà entre ail et ciboule) : tête blanche en goutte striée de violet au pied, lames plates en éventail. La ciboule n'a pas de tête : des fûts droits, de même largeur du pied au vert.
- **Échalote** : touffe de bulbes cuivrés au sol. La ciboule n'a aucun bulbe coloré.

## Couleurs (quatre au plus)
- Clair : `#ecead8`, les fûts, blanc cassé.
- Moyen : `#5c9a42`, les tubes du cœur, vert franc.
- Sombre : `#386d31`, les tubes extérieurs, pour donner deux valeurs à la touffe.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`), `d` = **0,2 m**.
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), où la touffe fait une vingtaine de pixels de haut.

## Sources
- Plants For A Future (temperate.theferns.info), *Allium fistulosum* : 2 à 6 feuilles creuses et cylindriques de 25 à 40 cm, touffe qui se divise. https://temperate.theferns.info/plant/Allium+fistulosum
- Folia Horticulturae, 2011, quatre cultivars de ciboule (2007-2009) : hauteur moyenne 68,6 à 76 cm, déterminée par la longueur du fût. https://doaj.org/article/4cac9cfd2d344ff991afb7acfcd3d555
- NARO Genebank, accession 'Kashihara Zairai' : fût de 18 cm sur 12 mm (25 cm sur 17 mm butté), 6,9 fûts par plant. https://www.gene.affrc.go.jp/?jp=138780
- NARO Genebank, accession 'Nissato Negi' : fût de 28 cm sur 15 mm. https://www.gene.affrc.go.jp/?jp=25457
- Truffaut, *Graines de ciboule blanche hâtive* : hauteur adulte 60 cm. https://www.truffaut.com/graines-ciboule-blanche-hative-lot-200-1055345.html
- Jardiner malin, *Ciboule* : touffes de 40 cm, feuilles creuses, pas de vrai bulbe. https://www.jardiner-malin.fr/fiche/ciboule-semis-culture-cive.html
- Office québécois de la langue française, *ciboule* : longues feuilles cylindriques étroites et creuses. https://vitrinelinguistique.oqlf.gouv.qc.ca/fiche-gdt/fiche/26502990/ciboule

## Jugement à l'aveugle

Lot 21, face à l'oignon, au poireau, au persil et à d'autres feuilles. Deux juges sur trois la nomment ciboule, en hésitant. Le troisième y voit de la ciboulette ou de la cébette, et cébette est un autre nom de la ciboule. Deuxième hypothèse des juges : le jeune poireau.
