# Tulipe (Tulipa, culture de fleur coupée) · fiche de référence

Touffe en pleine floraison, en avril et mai, dans une planche de fleurs coupées : les bulbes y sont plantés serrés (de 50 à plus de 150 au m², plus serré encore pour le bouquet), si bien qu'une touffe d'emprise 0,12 m compte deux bulbes, donc deux tiges et deux fleurs. C'est l'état qui fait reconnaître la tulipe et celui que la planche montre jusqu'à la coupe. Avant, ce ne sont que de larges feuilles glauques sortant de terre ; après la coupe, rien, puisque le bulbe se récolte avec la tige.

Botanique : famille des liliacées. La fiche OTF la range dans les amaryllidacées ; c'est sans effet sur la forme.

## Proportions
- Hauteur en fleur : 30 à 61 cm pour les tulipes de jardin (Dimensions), 0,3 à 0,5 m pour l'espèce (Pladias), environ 45 cm pour les tulipes Triomphe cultivées en fleur coupée (RHS, 'Grand Perfection', 'Flaming Flag', 'Early Glory'). On retient **0,45 m** pour la plus haute fleur, la seconde un peu plus bas (0,40 m).
- Emprise réelle de la touffe : **d = 0,12 m**, celle des feuilles basales écartées. Rapport hauteur sur emprise environ **3,7** : une colonne étroite, plus étroite encore que le coquelicot (2,5).
- Feuilles : deux à six par bulbe (Wikipédia), entières, **largement lancéolées**, glauques (vert bleuté), plus larges dans leur tiers inférieur, engainantes à la base, pliées en gouttière sur la nervure, la pointe qui s'arque vers l'extérieur. Les basales font 20 à 25 cm de long et 5 à 7 cm de large ; une plus petite embrasse la tige plus haut. On en dessine trois : deux grandes basales, une petite caulinaire.
- Tige : une par bulbe, épaisse (près de 1 cm), lisse, **raide et droite**, nue sur sa moitié supérieure.
- Fleur : solitaire, **gobelet fermé** en forme d'œuf, 6 à 7 cm de haut pour 4 à 5 cm de large (rapport hauteur sur largeur 1,4), six tépales lisses qui se recouvrent (Dimensions, RHS), les trois extérieurs à pointe un peu plus haute, le bord légèrement resserré. Dressée dans l'axe de la tige, jamais penchée, jamais ouverte à plat pendant la plus grande partie de la floraison.
- Pas de cœur sombre visible : le gobelet fermé cache étamines et pistil.

## Traits qui font reconnaître, dans l'ordre
1. Un gobelet en œuf, fermé, dressé et d'une couleur pleine, au sommet de la tige.
2. Une tige épaisse, raide et verticale, une seule fleur par tige.
3. Deux ou trois larges feuilles glauques en lame, pliées et arquées, au pied.

## Confusions et ce qui sépare
- **Coquelicot** (déjà modélisé) : coupes rouges ouvertes à plat, à cœur noir, penchées vers l'extérieur sur des tiges fines, bouton en crosse, rosette basse découpée. La tulipe a un gobelet fermé haut, dans l'axe d'une tige épaisse et droite, sans cœur sombre, des feuilles larges et entières qui montent au tiers de la tige, et une autre couleur (rose carmin et non rouge vif).
- **Ail, poireau, échalote** (lames bleutées au pied) : la tulipe porte une tête colorée au sommet, eux pas pendant la saison.
- **Bleuet** : beaucoup de petits disques plats sur des tiges ramifiées ; la tulipe a deux grosses fleurs fermées sur des tiges simples.
- **Pivoine, rose** : buissons feuillus ; la tulipe n'a de feuilles qu'au pied.

## Couleurs (quatre au plus)
- Accent clair : `#ef5b93`, les tépales, rose vif : le plus fort contraste, sur le trait qui fait reconnaître.
- Accent sombre : `#b3285f`, le fond du gobelet, qui le fait lire rond et en œuf.
- Moyen : `#6f9483`, les feuilles, vert bleuté glauque.
- Clair : `#8fb05c`, les tiges, vert franc, pour se lire droites contre les feuilles.

## Sources
- Dimensions, Garden Tulip (hauteur 30 à 61 cm, fleur en coupe ou gobelet, six tépales) : https://www.dimensions.com/element/garden-tulip-single-tulipa-gesneriana
- RHS, Tulipa gesneriana (feuilles largement lancéolées, fleur solitaire) : https://www.rhs.org.uk/plants/18512/tulipa-gesneriana/details
- Pladias, Tulipa gesneriana (0,3 à 0,5 m, feuilles entières alternes) : https://pladias.cz/factsheet/default/6400
- RHS, Tulipa 'Grand Perfection' (Triomphe, environ 45 cm) : https://www.rhs.org.uk/plants/221882/tulipa-grand-perfection-pbr-(3)/details
- Wikipédia, Tulip (deux à six feuilles, feuilles souvent bleutées, trois pétales et trois sépales) : https://en.wikipedia.com/wiki/Tulip
- Longfield Gardens, How close can I plant tulip bulbs (plantation serrée pour la fleur coupée) : https://www.longfield-gardens.com/blogs/tulip-care/how-close-can-i-plant-tulip-bulbs

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Fleur en parterre : le socle pose les touffes à 0,7 × d avec un léger désordre. Le modèle est une touffe de deux bulbes, et le rang doit se lire en semis serré de gobelets roses dressés, au-dessus d'un pied bleuté.

## Jugement à l'aveugle (version t4)
Lot 36, trois juges. Les trois la nomment tulipe, sûrs, sur le gobelet fermé dressé et les larges feuilles glauques à la base ; seconde hypothèse jacinthe ou renoncule. Défaut nommé par le juge exigeant : la coupe est anguleuse, un peu cubique, et dans le rang on lit des points roses sur des bâtons.
