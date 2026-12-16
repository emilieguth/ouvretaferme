# Dahlia (Dahlia hybrides, fleur coupée) · fiche de référence

Touffe en pleine floraison, de juillet aux gelées, sur une planche de fleurs coupées. C'est l'état où on la voit presque toute la saison : coupé régulièrement, le dahlia remonte jusqu'aux premières gelées.

## Proportions
- Hauteur : 0,9 à 1,3 m pour les variétés de fleur coupée (décoratifs, boules, cactus), 0,7 à 1,3 m selon KPU. On retient 1,05 m.
- Emprise réelle d'une touffe : d = 0,6 m (30 à 60 cm selon KPU, 45 à 60 cm selon Longfield). Rapport hauteur sur emprise d'environ 1,75 : une touffe plus haute que large, en buisson dressé.
- Port : quelques tiges creuses épaisses partent du tubercule, ramifiées après pincement. Le feuillage fait un buisson dense jusqu'aux deux tiers de la hauteur ; les fleurs sont portées au-dessus, sur des tiges nues de 30 à 50 cm, celles qu'on coupe.
- Feuilles : opposées, pennées, 3 à 5 folioles ovales pointues et dentées, chaque foliole de 10 à 15 cm sur 5 à 10 cm (KPU), la terminale la plus grande. Une feuille entière fait 20 à 35 cm. Vert sombre, un peu luisant.
- Capitules : 10 à 15 cm de diamètre pour un décoratif moyen, 15 à 20 cm pour un grand (pompons 5 à 10 cm, « assiettes » 20 à 30 cm). On dessine un grand décoratif, 20 cm, pour que la fleur domine en jeu. Fleur double : plusieurs couronnes de ligules larges et pointues qui se recouvrent, sans cœur visible, en coussin bombé. Le capitule regarde vers le ciel ou un peu vers l'extérieur.
- Nombre de capitules ouverts en même temps : 3 à 8, plus quelques boutons ronds. On en dessine trois et un bouton.

Recoupement : 3 capitules de 0,2 m sur une touffe de 0,6 m tiennent dans l'emprise sans se toucher ; les feuilles de 0,3 m partant du centre donnent bien 0,6 m d'envergure.

## Traits qui font reconnaître, dans l'ordre
1. De grosses fleurs pleines et bombées, abricot orangé (une teinte de fleur coupée courante, choisie pour se séparer des voisines roses), faites de couronnes de pétales pointus qui se recouvrent, sans cœur jaune.
2. Portées haut, au-dessus d'un buisson de feuillage vert sombre, sur des tiges nues.
3. Une touffe haute et dressée, plus haute que large, qui fait en rang une haie sombre piquée de grosses taches abricot.

## Confusions et ce qui sépare
- **Tournesol** : une seule énorme fleur jaune à grand cœur brun au sommet d'une tige unique. Le dahlia porte plusieurs fleurs pleines sans cœur, abricot, sur un buisson ramifié.
- **Souci (calendula)** : touffe basse aussi large que haute, petites marguerites plates orange à cœur brun. Le dahlia est deux fois plus haut, ses fleurs sont plus grosses, bombées, sans cœur.
- **Tomate** : fruits ronds rouges pendus dans le feuillage, plant tuteuré. Les fleurs du dahlia sont au-dessus du feuillage, tournées vers le ciel, abricot et non rouges, aplaties en coussin et non en boule.
- **Zinnia** (la voisine la plus proche, modélisée en parallèle) : têtes pleines en dôme magenta ou rose sur trois tiges nues, touffe étroite plus basse (60 à 90 cm), feuilles simples plaquées dans la moitié basse. Le dahlia est abricot, plus haut et plus large, ses fleurs sont deux fois plus grosses et le feuillage penné fait un buisson jusqu'aux deux tiers.
- **Cosmos** : marguerites plates roses ou blanches à cœur jaune sur un buisson de plumes vert franc. Le dahlia n'a ni cœur jaune ni plumes : fleurs pleines, feuilles larges vert sombre.
- **Topinambour, chanvre** : colonnes hautes, fleurs petites et jaunes ou absentes. Le dahlia a peu de fleurs mais grosses et abricot.
- **Pivoine** (hors catalogue) : même fleur pleine, mais touffe basse et feuillage découpé en lanières ; on ne la cultive pas sur la planche.

## Couleurs (quatre au plus)
- Clair : `#f8b878`, la couronne intérieure des pétales, pêche, qui fait bomber la fleur.
- Moyen : `#ef7f3a`, les pétales extérieurs, abricot, la couleur dominante : le plus fort contraste avec le feuillage.
- Sombre : `#a8401f`, le creux entre les couronnes, roux, qui sépare les étages de pétales.
- Feuillage : `#3e6a2c`, feuilles et tiges, vert sombre.

## Sources
- Kwantlen Polytechnic University, Dahlia × hybrida (0,7 à 1,3 m sur 0,3 à 0,6 m ; feuilles opposées, pennées, folioles ovales de 10 à 15 × 5 à 10 cm, dentées) : https://plantdatabase.kpu.ca/Plant/dacv
- Longfield Gardens, tailles de dahlias (décoratifs et boules de 90 à 120 cm, 45 à 60 cm de large ; capitules de 5 à 10 cm pour les pompons, 10 à 15 cm pour les moyens, 20 à 30 cm pour les assiettes) : https://www.longfield-gardens.com/blogs/dahlia-care/how-big-do-dahlia-plants-get-a-guide-to-dahlia-sizes
- Longfield Gardens, espacement (30 à 90 cm de large selon la variété) : https://www.longfield-gardens.com/blogs/dahlia-care/how-wide-do-dahlia-plants-get-a-spacing-guide

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Fleur en parterre : le socle pose les touffes à 0,7 × d avec un léger désordre. Le modèle est une touffe, et le rang doit se lire en haie vert sombre piquée de grosses taches abricot.

## Jugement à l'aveugle (version t4)
Lot 36, trois juges. Deux le nomment dahlia, hésitants, avec zinnia en seconde ; le juge exigeant lit un zinnia orange avec dahlia en seconde. Défaut nommé : l'étoile orange reste une fleur générique, il manque des pétales en rangs serrés et un cœur bombé ; dans le rang, une tache orange floue.
