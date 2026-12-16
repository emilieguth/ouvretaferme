# Pivoine herbacée (Paeonia lactiflora) · fiche de référence

Touffe adulte en floraison, fin mai et juin, sur une planche de fleurs coupées. Hors floraison, la même touffe reste en place jusqu'à l'automne en dôme de feuillage sombre ; le modèle montre la floraison, qui porte la couleur de la planche.

## Proportions
- Hauteur : 50 à 70 cm pour l'espèce (Wikipédia), 0,4 à 0,7 m (KPU), 0,6 à 0,9 m pour les cultivars doubles de jardin (Longwood). On retient 0,7 m.
- Emprise réelle d'une touffe : d = 0,75 m (0,6 à 1 m selon KPU, 0,5 à 1 m selon la RHS). Rapport hauteur sur emprise d'environ 0,9 : un dôme un peu plus large que haut.
- Port : une vingtaine de tiges dressées partent de la souche, rougeâtres à la base, feuillées jusqu'en haut. Le feuillage fait un dôme dense et régulier ; les fleurs sont portées au sommet des tiges, à peine au-dessus du feuillage, souvent penchées sous leur poids.
- Feuilles : alternes, biternées, 15 à 40 cm de long, neuf folioles lancéolées à elliptiques, entières, pointues, vert foncé luisant. Une feuille s'ouvre en éventail au bout d'un court pétiole.
- Fleurs : 8 à 16 cm de diamètre (Wikipédia), jusqu'à 15 cm (Longwood). Les cultivars de fleur coupée (« Sarah Bernhardt ») sont doubles : une boule de pétales froissés, plus ronde qu'aplatie, entourée d'une couronne de grands pétales de garde en coupe. Rose pâle à rose moyen, le cœur plus clair. On retient un rayon de boule de 7 cm.
- Nombre de fleurs ouvertes en même temps : 5 à 10 sur une touffe adulte, avec des boutons ronds. On en dessine trois.

Recoupement : trois boules de 0,14 m de diamètre posées sur le dessus d'un dôme de 0,75 m tiennent sans se toucher ; des feuilles de 0,3 m partant de l'axe donnent bien 0,6 à 0,75 m d'envergure, et un dôme de 0,6 m de feuillage surmonté de fleurs qui en dépassent de 0,1 m donne 0,7 m.

## Traits qui font reconnaître, dans l'ordre
1. De grosses boules roses, rondes et pleines, posées sur le dessus de la touffe, à moitié enfoncées dans le feuillage.
2. Un dôme bas et large de feuillage vert très sombre, fait de feuilles en éventail à folioles étroites et pointues.
3. En rang, un tapis continu de dômes sombres piqué de boules rose pâle.

## Confusions et ce qui sépare
- **Dahlia** : touffe haute, presque deux fois plus haute que large, fleurs magenta aplaties en coussin de pétales pointus, portées haut sur des tiges nues. La pivoine est un dôme plus large que haut, ses fleurs sont des boules rondes rose pâle posées dans le feuillage, sans tige nue.
- **Rosier** : arbuste ligneux plus haut, fleurs plus petites et nombreuses, feuilles à folioles ovales dentées. La pivoine a peu de grosses boules et des folioles longues et étroites.
- **Tomate** : boules rouges pendues sous le feuillage, plant tuteuré. Les boules de la pivoine sont roses, sur le dessus du dôme, tournées vers le ciel.
- **Chou, laitue** : dôme vert sans fleur, feuilles entières et larges. La pivoine a des feuilles découpées et des boules roses au-dessus.
- **Souci, zinnia** : petites fleurs plates à cœur visible sur une touffe basse et claire. La pivoine a des fleurs pleines et rondes, sans cœur, sur un feuillage sombre.

## Couleurs (quatre au plus)
- Clair : `#fbd6e1`, le dessus de la boule, le cœur froissé plus pâle.
- Moyen : `#f19ab8`, le flanc de la boule, la couleur dominante : le plus fort contraste avec le feuillage.
- Sombre : `#a8385f`, le dessous de la fleur et les tiges rougeâtres, qui détachent la boule du feuillage.
- Feuillage : `#2c5527`, feuilles, vert très sombre luisant.

## Sources
- Wikipédia, Paeonia lactiflora (50 à 70 cm de haut et de large, feuilles à neuf lobes de 20 à 40 cm, fleurs de 8 à 16 cm en coupe) : https://en.wikipedia.org/wiki/Paeonia_lactiflora
- Kwantlen Polytechnic University, base de données des plantes (0,4 à 0,7 m de haut, 0,6 à 1 m d'emprise, feuilles de 20 à 30 cm, fleurs de 7 à 13 cm) : https://plantdatabase.kpu.ca/Plant/pala
- Longwood Gardens, fiche Paeonia lactiflora (dômes de feuillage de 0,6 à 0,9 m de haut et de large, feuilles ternées ou biternées, fleurs de 7,5 à 15 cm) : https://longwoodgardens.org/sites/default/files/wysiwyg/paeonia-lactiflora-v3.pdf
- RHS, Paeonia lactiflora (0,5 à 1 m de haut et de large, grandes feuilles vert foncé à neuf folioles) : https://www.rhs.org.uk/Plants/12123/Paeonia-lactiflora/Details
- Cornell Botanic Gardens (feuilles biternées, folioles elliptiques à lancéolées) : https://cornellbotanicgardens.org/plant/peony-66

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Fleur en parterre : le socle pose les touffes à 0,7 × d avec un léger désordre. Le modèle est une touffe, et le rang doit se lire en tapis de dômes vert sombre piqué de boules rose pâle.

## Jugement à l'aveugle (version t4)
Lot 37, trois juges. Les trois la nomment pivoine, hésitants, sur les grosses boules roses facettées et le feuillage vert sombre lobé ; seconde hypothèse rose, hibiscus ou géranium vivace. Défaut nommé : les fleurs se lisent comme des cailloux facettés ou des boutons, et les feuilles palmées font érable.
