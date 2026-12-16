# Figue · fiche de référence

Figuier, Ficus carica, moracées. Arbre adulte conduit bas en verger (gobelet ou cépée), en feuilles, de mai à octobre. Les figues sont posées par le socle.

## Proportions
- Hauteur et emprise : 3 à 5 m de haut et 2 à 4 m de large selon les fiches, davantage en arbre libre. En verger il est tenu bas par la taille pour cueillir à la main. Retenu : **d = 3,5 m, h = 3 m**, rapport largeur sur hauteur 1,17. Plus large que haut.
- Port : pas de tronc unique. Trois ou quatre troncs partent du sol ou d'une souche très basse (la taille de formation garde 3 à 4 charpentières), s'écartent de 25 à 40° de la verticale, coudés, et se divisent une seule fois vers 1,2 à 1,6 m. Le centre reste ouvert (puits de lumière).
- Bois : gros pour la taille de l'arbre, 12 à 18 cm au pied, encore 5 à 8 cm au départ des rameaux. Écorce gris clair, lisse, sans crevasses. Peu de ramification : six à huit bouts de rameau en tout à l'échelle du jeu.
- Feuilles : 10 à 25 cm de long et presque autant de large, palmées, 3 ou 5 lobes (le plus souvent 5) séparés par des sinus profonds qui descendent aux deux tiers du limbe, lobes élargis vers le bout et arrondis. Vert sombre mat, rêches, plus claires dessous. Elles sont groupées au bout des rameaux, alternes, peu nombreuses, tenues à plat sur de longs pétioles : le bois reste visible dessous et entre elles.
- Figues : 4 à 7 cm, en poire trapue, sessiles, à l'aisselle des feuilles du bout des rameaux.
- À l'échelle du jeu une feuille de 20 cm ferait 4 px : le modèle les grossit (70 à 90 cm) et en garde 22, pour que la feuille lobée se lise une par une.

Les proportions tiennent ensemble : des troncs de 1,5 m ouverts de 35° posent la fourche à 0,85 m de l'axe et 1,3 m de haut, les rameaux de 1 m portent les bouts à 1,3 m de l'axe et 2,1 à 2,6 m de haut, et les feuilles débordent de 0,45 m, soit 3,5 m d'emprise pour 3 m de haut.

## Traits qui font reconnaître, dans l'ordre
1. De très grandes feuilles palmées à lobes profonds, comme des mains ouvertes, lisibles une par une, vert sombre.
2. Une charpente basse et large à plusieurs troncs gris clair, épais et coudés, visible sous et entre les feuilles.
3. Pas de houppier en masse : des bouquets de feuilles séparés au bout des rameaux, du jour entre eux.

## Confusions et ce qui sépare
- **Pommier** : un tronc brun unique, une boule de feuillage dense à petites feuilles. Le figuier a plusieurs troncs gris clair, pas de boule, des feuilles géantes séparées.
- **Noyer** (`noix.js`) : tronc unique gris clair lui aussi, mais haut, sous un dôme plein de touffes. Le figuier est en cépée, ouvert, et se lit par ses feuilles et non par une couronne.
- **Vigne, kiwi** : feuilles lobées ou larges, mais lianes palissées sur fil, en rideau plat aligné sur le rang. Le figuier est un arbre libre, rond en plan, sans palissage.
- **Courge** : la même grande feuille lobée, mais couchée au sol en nappe rampante vert moyen. Le figuier porte les siennes à 2 ou 3 m sur du bois gris, et ses lobes sont séparés jusqu'aux deux tiers.
- **Sureau** : cépée de cannes aussi, mais sous une couronne pleine à feuilles composées qui retombent.

## Couleurs (quatre au plus)
- Sombre : `#2f5a2c`, la grande feuille tournée vers le dehors de chaque bouquet, vert sombre mat.
- Moyen : `#477a36`, la seconde grande feuille du bouquet : deux feuilles voisines n'ont jamais la même valeur, ce qui les détache une par une.
- Jeune : `#6b9a3e`, la feuille à trois lobes au sommet du bouquet.
- Clair : `#c9c5ba`, le bois, gris clair lisse. Le plus fort contraste est entre lui et les feuilles.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`), famille de repli `tree`.
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m).
- Fruits : posés par le socle, à l'aisselle des feuilles, contre le bout des rameaux.

## Sources
- https://ecophytopic.fr/sites/default/files/2024-11/Fiche_technique_Figuier.pdf (fiche technique de culture, taille de formation à 3 ou 4 charpentières, centre ouvert)
- https://ebben.nl/fr/treeebb/ficarica-ficus-carica/pdf (hauteur 3 à 5 m, largeur 2 à 4 m, feuilles de 10 à 25 cm à 3 ou 5 lobes)
- https://www.futura-sciences.com/planete/definitions/botanique-figuier-10378/ (limbe divisé en trois à sept lobes, le plus souvent cinq)
- Diamètre du bois, profondeur des sinus et taille des figues : ordres de grandeur horticoles courants, non mesurés sur une source ouverte pendant cette passe.

## Jugement à l'aveugle (lot 53, t5 au banc, avec ses fruits)

3/3. Figuier pour les trois juges, sûrs : troncs gris multiples et feuille palmée. Les figues sont peu nombreuses à la taille de jeu.
