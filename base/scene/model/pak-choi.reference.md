# Pak-choï · fiche de référence

Pak-choï à côtes blanches (type « White Stem », Joi Choi), plant adulte au potager, de la mi-croissance à la récolte, avant la montée à graines. Les types « Shanghai » à côtes vertes et les formes naines (12 à 15 cm) sont des variantes.

## Proportions
- Plant entier : 25 à 35 cm de haut, 25 à 30 cm d'emprise. Rapport emprise sur hauteur ≈ 0,8 à 0,9 : un vase un peu plus haut que large, étroit au pied et évasé en haut.
- Pied : les bases des pétioles se chevauchent en un bulbe serré, 6 à 8 cm de diamètre, 5 à 7 cm de haut, posé sur le sol. C'est la partie la plus étroite du plant après la toute base.
- Feuilles : 8 à 12 visibles, en spirale, sans pomme. Le cœur est dressé, presque vertical ; les feuilles extérieures s'ouvrent à 20-35° de la verticale et leur limbe s'écarte un peu plus (35-50°).
- Pétiole : nu, blanc, charnu, 1,5 à 4 cm de large et 0,5 à 1 cm d'épais (PROSEA), plat dessus, bombé dessous. Il fait environ la moitié de la longueur de la feuille, soit 12 à 15 cm : le blanc occupe la moitié basse du plant.
- Limbe : rond à obovale, environ 13 cm de long sur 8 cm de large (NParks), entier, lisse et luisant, vert sombre, creusé en cuillère à la base, nervure médiane blanche qui prolonge le pétiole.
- Ces valeurs tiennent ensemble : un pétiole de 13 cm ouvert à 25° monte à 12 cm et s'écarte de 5,5 cm au-delà d'un pied de 3,5 cm de rayon ; un limbe de 13 cm ouvert à 40° monte encore de 10 cm et s'écarte de 8 cm. Le plant fait ainsi 5 + 12 + 10 ≈ 27 cm de haut et 2 × (3,5 + 5,5 + 8) ≈ 34 cm d'emprise au plus large, ramenés à 28-30 cm par les feuilles du cœur, plus dressées.

## Traits qui font reconnaître, dans l'ordre
1. Le vase ouvert, blanc en bas et vert sombre en haut : une moitié basse de pétioles blancs, épais et larges, une moitié haute de limbes sombres.
2. Les pétioles serrés à la base en un bulbe blanc renflé, posé sur le sol.
3. Des limbes ronds en cuillère, lisses, qui s'évasent vers le haut, sans découpe ni cloque.

## Confusions et ce qui sépare
- **Blette** : pétioles plus fins et plus longs, souvent colorés, limbe plus grand, ovale et cloqué, sans bulbe au pied. Le pak-choï a des pétioles très larges qui se referment en bulbe et des limbes ronds et lisses.
- **Pë-tsaï** : pomme fermée, haute, en tonneau, vert pâle et froissée. Le pak-choï est ouvert en vase, sans pomme, et vert sombre en haut.
- **Laitue** : rosette basse de feuilles vert tendre ondulées, sans pétiole blanc visible. Le pak-choï est dressé, avec le blanc en bas.
- **Céleri branche** : botte serrée de côtes vertes, folioles découpées. Le pak-choï a des côtes blanches et des limbes pleins et ronds.

## Couleurs (quatre au plus)
- Clair : `#eef1df`, les pétioles et le bulbe, blanc à peine verdi.
- Moyen : `#c9d7a4`, le cœur du bulbe et le pied des pétioles, blanc verdâtre dans l'ombre.
- Sombre : `#2d5a29`, les limbes, vert sombre luisant.
- Moyen sombre : `#4a7d35`, les jeunes feuilles du cœur, plus claires que les limbes extérieurs.

## Sources
- NParks Flora & Fauna Web, [Brassica rapa Chinensis Group](https://www.nparks.gov.sg/florafaunaweb/flora/6/5/6525) : limbe d'environ 13 × 8 cm, bases creusées en cuillère et chevauchantes, 15 à 20 cm de haut pour les types locaux.
- PROSEA, [Brassica rapa cv. group Pak Choi](https://prosea.prota4u.org/view.aspx?id=2155) : pétioles de 1,5 à 4 cm de large et 0,5 à 1 cm d'épais ; types courts de 20 à 30 cm, hauts de 45 à 60 cm.
- FAO EcoCrop, [Brassica chinensis](https://ecocrop.apps.fao.org/ecocrop/srv/en/cropView?id=3878) : plant dressé de 15 à 30 cm à l'état végétatif, feuilles en spirale, sans pomme.
- Jardiner Malin, [Pak-choï](https://www.jardiner-malin.fr/fiche/pak-choi.html) : environ 30 cm de haut, 40 cm entre plants.
- True Leaf Market, [Jimao Choi](https://www.trueleafmarket.com/a/amp/products/cabbage-seeds-pak-choi-jimao-choi-hybrid) : 25 à 30 cm d'emprise, jusqu'à 45 cm de haut.
- OQLF, [pak choi](https://vitrinelinguistique.oqlf.gouv.qc.ca/fiche-gdt/fiche/2082790/pak-choi) : épaisses tiges blanches, feuilles vert foncé aux nervures marquées.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), où le plant fait une quinzaine de pixels.
