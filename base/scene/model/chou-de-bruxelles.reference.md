# Chou de Bruxelles · fiche de référence

Plant adulte en pleine saison au potager, de la formation des pommes (fin d'été) à la récolte qui s'étale tout l'hiver. Variété haute de plein champ, pas les variétés naines de 45 cm.

## Proportions
- Plant : 60 à 120 cm de haut, le plus souvent 70 à 90 cm ; emprise du feuillage 45 à 60 cm. Rapport hauteur sur emprise ≈ 1,5 à 1,8 : le plus haut et le plus étroit des choux, une colonne.
- Tige : une seule, droite, épaisse (4 à 5 cm de diamètre), vert grisé, rigide. Elle porte les pommes sur presque toute sa hauteur, d'une dizaine de centimètres au-dessus du sol jusqu'à une quinzaine sous le sommet.
- Pommes : 2,5 à 4 cm de diamètre, à l'aisselle de chaque feuille, 50 à 100 par plant, serrées en spirale le long de la tige, les plus grosses en bas (elles mûrissent du bas vers le haut). Leur diamètre vaut environ les trois quarts de celui de la tige : de face, la colonne fait deux à trois fois la largeur de la tige nue.
- Feuilles : grandes (25 à 40 cm), limbe arrondi à bord ondulé, pétiole long, vert bleuté glauque. Pendant la formation des pommes, le jardinier effeuille le bas pour aérer et les feuilles basses jaunissent et tombent : le feuillage se resserre en un bouquet au sommet, 6 à 10 feuilles ouvertes à 40-70° de la verticale qui retombent un peu au bout. Ces valeurs tiennent ensemble : des feuilles de 30 cm ouvertes à 55° depuis le sommet portent à 25 cm de l'axe (emprise 50 cm) et ajoutent une quinzaine de centimètres au-dessus d'une tige de 70 cm.
- Pour le jeu : les pommes sont exagérées d'environ 1,4 fois et ramenées à une vingtaine de billes, pour qu'à 20 px/m la colonne se lise bosselée et pâle sur la tige plus sombre ; à leur taille réelle, elles ne feraient qu'un pixel.

## Traits qui font reconnaître, dans l'ordre
1. Une haute tige droite et épaisse, couverte du bas jusqu'en haut de petites pommes vert pâle serrées comme des billes.
2. Un bouquet de feuilles larges vert bleuté en parasol au sommet, au-dessus de la colonne.
3. La hauteur : nettement plus haut que large, au-dessus des autres choux du potager.

## Confusions et ce qui sépare
- **Brocoli** : tige épaisse aussi, mais nue, et une tête en dôme sombre tout en haut, au-dessus du feuillage. Le chou de Bruxelles n'a pas de tête : ses pommes sont petites, pâles et réparties sur toute la tige, et le sommet ne porte que des feuilles.
- **Chou blanc, chou rouge, chou de Milan** : une seule grosse pomme posée au sol dans une collerette, plant plus large que haut. Le chou de Bruxelles a une colonne de petites pommes en l'air et une grande hauteur.
- **Chou kale, chou cavalier** : tige haute à bouquet de feuilles, mais la tige est nue (cicatrices de feuilles). Seule la colonne de billes l'en sépare.

## Couleurs (quatre au plus)
- Clair : `#c3da8a`, les pommes (vert pâle, jaunâtre).
- Moyen : `#6f9174`, la tige (vert grisé).
- Sombre : `#476f68`, les feuilles (vert bleuté, glauque).

## Sources
- Tige de 60 à 120 cm, feuilles qui s'étendent de 45 à 60 cm, pommes de 2,5 à 4 cm, les plus grosses en bas : [biologyinsights.com](https://biologyinsights.com/how-big-do-brussels-sprouts-get-plant-sprout-size/).
- 60 à 100 pommes par plant, cueillies à 2,5 à 5 cm : [canr.msu.edu](https://www.canr.msu.edu/resources/how_to_grow_brussels_sprout).
- Jusqu'à 50 pommes par plant, plantation à 60 cm : [gardeners.com](https://www.gardeners.com/how-to/brussels-sprouts/7159.html), [deepgreenpermaculture.com](https://deepgreenpermaculture.com/2024/07/24/brussels-sprouts-growing-guide/).
- Variété naine écartée (45 à 60 cm) : [gurneys.com](https://gurneys.com/product/silvia-hybrid-brussels-sprouts). Port général, pommes aux aisselles, tige jusqu'à 1 m : [wikipedia](https://en.wikipedia.org/wiki/Brussels_sprout).

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), où le plant fait une quarantaine de pixels de haut.
