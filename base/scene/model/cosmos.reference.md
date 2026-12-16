# Cosmos (Cosmos bipinnatus) · fiche de référence

Touffe en pleine floraison, de juillet aux gelées, en bordure de planche ou en parterre au potager. C'est l'état où on la voit presque toute la saison : le cosmos fleurit sans interruption tant qu'on coupe les capitules fanés. Variétés de jardin courantes (type 'Sensation'), pas la forme sauvage de 2 m.

## Proportions
- Hauteur : 0,9 à 1,5 m au jardin pour les variétés courantes ('Sensation' annoncée à 1 m), 2,5 m au plus pour l'espèce. On retient 1,0 m.
- Emprise réelle d'une touffe : d = 0,45 m (0,45 à 0,9 m selon Mahoney's, 0,1 à 0,5 m selon la RHS et NParks pour la largeur de couronne). Rapport hauteur sur emprise d'environ 2,2 : une touffe nettement plus haute que large, en buisson évasé vers le haut.
- Port : tiges dressées, ramifiées dès le premier tiers, qui font un buisson aéré et plumeux jusqu'aux deux tiers de la hauteur. Les capitules sont portés au-dessus, chacun seul au bout d'un long pédoncule nu de 10 à 20 cm, qui oscille au vent.
- Feuilles : opposées, 6 à 12 cm, deux fois pennées en segments linéaires de 1,5 mm de large au plus (ASU, eFlora Sydney). Un feuillage en plumes ou en arêtes de poisson, vert franc, qui laisse voir à travers : aucune feuille pleine.
- Capitules : 5 à 8 cm de diamètre (RHS, jusqu'à 10 cm pour les grandes variétés). Environ 8 ligules larges (1 à 1,5 cm), en coin, plus larges au bout qu'à la base, le bout tronqué et denté. Autour d'un petit disque jaune d'or d'environ un quart du diamètre. Le capitule est plat ou en coupe très ouverte, tourné vers le ciel ou de biais.
- Couleurs des ligules : blanc, rose, rose vif ou cramoisi, mélangées dans un même semis (les mélanges 'Sensation' sont la norme au jardin).
- Nombre de capitules ouverts en même temps : une dizaine sur une touffe adulte. On en dessine quatre, à des hauteurs différentes.

## Traits qui font reconnaître, dans l'ordre
1. De grandes marguerites plates roses et blanches, à huit ligules en coin, posées seules au-dessus du feuillage sur de longues tiges nues.
2. Un buisson de feuilles fines en plumes, vert franc, aéré, sans une feuille pleine.
3. Une touffe deux fois plus haute que large, qui fait en rang une haie basse de plumes vertes piquée de rose et de blanc au sommet.

## Confusions et ce qui sépare
- **Souci (`calendula.n.js`)** : coussin bas aussi haut que large, feuilles pleines oblongues, fleurs orange. Le cosmos est deux fois plus haut, en plumes, et rose et blanc.
- **Bleuet (`bleuet.n.js`)** : colonne de tiges grises en candélabre, beaucoup de petits disques bleus. Le cosmos a moins de fleurs, deux à trois fois plus grandes, roses ou blanches, et un feuillage vert franc en plumes autour des tiges.
- **Coquelicot (`coquelicot.n.js`)** : coupes rouges à quatre pétales et cœur noir au-dessus d'une rosette basse. Le cosmos a huit ligules étalées, un cœur jaune, et un buisson feuillé jusqu'aux deux tiers.
- **Aneth (`aneth.n.js`)** : mât à feuillage en fils aussi, mais coiffé d'ombelles plates jaunes. Le cosmos porte des marguerites roses et blanches, et son feuillage fait un buisson, pas un mât.
- **Tournesol** : une seule grande fleur jaune sur une tige épaisse à grandes feuilles. Le cosmos porte plusieurs fleurs roses moyennes sur des tiges fines.

## Couleurs (quatre au plus)
- Clair : `#f5ecf0`, les ligules blanches d'un capitule sur quatre.
- Moyen : `#e8679f`, les ligules roses, la couleur dominante des fleurs : le plus fort contraste avec le feuillage.
- Accent : `#f2be2c`, le disque jaune d'or.
- Feuillage : `#6d9f3e`, plumes et tiges, vert franc.

## Sources
- RHS, *Cosmos bipinnatus* (annuelle haute et buissonnante, 1,5 à 2,5 m, étalement 0,1 à 0,5 m, fleurs de 8 cm, ligules larges autour d'un disque jaune) : https://www.rhs.org.uk/plants/30717/wd/details
- Flora of the Southeast, ASU (limbe de 6 à 11 cm divisé une ou deux fois en segments de 1,5 mm au plus, environ 8 ligules de 1 à 3 cm, blanc à rose ou pourpre) : https://biokic4.rc.asu.edu/sandbox/dev/taxa/index.php?taxon=3599
- eFlora Sydney, *Cosmos* (feuilles jusqu'à 12 cm bipennées en segments linéaires, ligules de 2 à 4 cm sur 1 à 1,5 cm) : https://eflora.sydney.edu.au/taxon/cosmos
- NParks Singapour (1,5 à 2,5 m, couronne de 0,1 à 0,5 m) : https://www.nparks.gov.sg/florafaunaweb/flora/3/6/3683
- Mahoney's Garden, 'Sensation' (largeur 45 à 90 cm, fleurs de 7 à 10 cm, blanc, rose, cramoisi, cœur jaune) : https://shop.mahoneysgarden.com/?p=67890
- Gondian, 'Sensation Varié' (hauteur adulte 100 cm) : https://www.bricomarche.com/p/cosmos-sensation-varie-gondian/3182670012631

Recoupement : 1,0 m de haut pour 0,45 m d'emprise, avec des capitules de 8 cm, donne quatre à cinq diamètres de fleur dans la largeur de la touffe et des pédoncules qui dépassent le feuillage de 15 à 25 cm : cohérent avec le port décrit (fleurs au-dessus d'un buisson aux deux tiers).

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Fleur en parterre : le socle pose les touffes à 0,7 × d avec un léger désordre. Le modèle est une touffe, et le rang doit se lire en haie de plumes vertes piquée de rose et de blanc.

## Jugement à l'aveugle (version t5)
Lot 36, trois juges. Les trois le nomment cosmos, deux sûrs, un hésitant, sur les fleurs roses et blanche à cœur jaune au bout de tiges grêles. Défaut nommé par le juge exigeant : le feuillage est en lanières lancéolées et non plumeux, et les fleurs sont petites pour le port.
