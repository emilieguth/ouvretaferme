# Navet · fiche de référence

Navet blanc à collet violet, plant en pleine saison au potager, de la levée de la racine à la récolte. Le navet ne monte à fleur qu'en deuxième année : la hampe n'est pas celle du potager.

## Proportions
- Racine : ronde, un peu aplatie ou en toupie, 5 à 8 cm de diamètre à la récolte (jusqu'à 10 cm). Le haut de la racine sort de terre sur 1 à 6 cm ; c'est cette partie, frappée par le soleil, qui est violette, le reste est blanc. Vue de profil, la racine est la plus large un peu au-dessus de son milieu et se resserre vers la terre en une pointe courte.
- Feuillage : 30 à 45 cm de haut, en rosette qui part directement du sommet de la racine, sans collet ni côte nue. Les plus grandes feuilles font 25 à 35 cm, pétiole compris (4 à 9 cm) ; elles s'ouvrent à 40-60° de la verticale et retombent au bout. Ces valeurs tiennent ensemble : une feuille de 30 cm ouverte à 50° monte d'environ 20 cm au-dessus de la racine et porte à 23 cm de l'axe, d'où un plant d'environ 40 cm de haut sur 40 à 45 cm d'emprise.
- 8 à 12 feuilles par plant, nombreuses et de taille moyenne.
- Limbe : lyré. Un grand lobe terminal arrondi, qui fait la moitié de la feuille ou plus, et en dessous 1 à 3 paires de petits lobes séparés par des sinus profonds, qui descendent jusqu'au pétiole. Vert franc, gaufré, rude et velu au toucher : la surface ne fait pas de reflet lisse.
- Pour le jeu : la racine est exagérée environ deux fois, comme les autres racines du chantier (organe signature ×1,5 à ×2), et montrée hors de terre jusque sous son équateur.

## Traits qui font reconnaître, dans l'ordre
1. Une racine ronde blanche dont le dessus est violet : le violet au-dessus, le blanc en dessous, la ligne de partage nette.
2. Une rosette basse et ouverte de feuilles vert franc, larges au bout (lobe terminal rond) et découpées en petites oreilles près de la base.
3. Les feuilles partent directement du sommet de la racine, sans côtes nues.

## Confusions et ce qui sépare
- **Céleri-rave** : grosse boule beige terne et bosselée, sans violet ; gerbe haute de côtes nues terminées par des feuilles vert sombre découpées en segments. Le navet est blanc et violet, lisse, et ses feuilles vert franc partent du sommet de la racine sans côte nue, en rosette plus basse.
- **Radis rave** : longue racine conique blanche couchée, épaule rouge courte, feuillage minuscule. Le navet est rond, posé droit, le violet couvre tout le dessus.
- **Rutabaga** : racine jaune paille plus haute que large, calotte violette terne ; feuilles bleu-vert, lisses, épaisses, qui naissent autour d'un collet. Le navet est blanc et ses feuilles sont vert franc et rugueuses.
- **Panais** : épaule crème en cône, sans violet, feuillage penné à folioles. Le navet est rond, violet dessus, et son feuillage est lyré.
- **Betterave** : racine rouge sombre entière et pétioles rouges. Le navet est d'abord blanc, et le violet n'en coiffe que le dessus.

## Couleurs (quatre au plus)
- Clair : `#f4f0e8`, le corps de la racine (blanc crème).
- Moyen : `#6f9f57`, les feuilles (vert franc, la couleur `leaf` de `base/scene/model/species.json`), nettement plus clair que le limbe du céleri-rave.
- Sombre : `#8e3f86`, le dessus de la racine (violet).

## Sources
- Vascular Plants of Williamson County, [Brassica rapa](https://w3.biosci.utexas.edu/prc/K12/pdf/Brassica%20rapa) : feuilles basales lyrées, jusqu'à 350 × 30-90 mm, pétioles de 40 à 90 mm, rosette hispide.
- NC State Extension, [Brassica rapa (Rapifera Group)](https://plants.ces.ncsu.edu/plants/brassica-rapa-rapifera-group) : plant de 30 à 45 cm de haut.
- Clemson HGIC, [Rutabagas and turnips: what's the difference?](https://hgic.clemson.edu/?p=22328) : récolte à 6-7 cm de diamètre ; feuilles du navet minces et velues, celles du rutabaga bleu-vert et lisses.
- RHS, [Brassica rapa Rapifera Group](https://www.rhs.org.uk/plants/157219/brassica-rapa-rapifera-group/details) : violet en haut, blanc sous la terre.
- V3R, [Navet blanc à collet violet](https://www.v3r.net/wp-content/uploads/2026/02/Fiche_8-5x11_BS_Navet_Blanc-a-collet-violet_2026.pdf) : racine blanc crème en toupie, 5 à 8 cm.
- OQLF, [navet](https://vitrinelinguistique.oqlf.gouv.qc.ca/fiche-gdt/fiche/8870711/navet) : peau teintée de violet ou de rouge à la base des feuilles ; feuilles velues qui partent directement du sommet de la racine.
- Vilmorin-Andrieux, [Les Plantes potagères, Navet](https://fr.wikisource.org/wiki/Les_Plantes_potag%C3%A8res/Navet) : feuilles moyennes, lyrées, nombreuses.
- Jardiner malin, [Navet](https://www.jardiner-malin.fr/fiche/navet.html) : feuillage vert franc, gaufré, rude au toucher, contre celui du rutabaga, lisse et blanchâtre.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), où le plant fait une dizaine de pixels.
