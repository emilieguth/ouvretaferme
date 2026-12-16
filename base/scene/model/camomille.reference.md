# Camomille (Matricaria chamomilla) · fiche de référence

Camomille allemande ou matricaire, annuelle semée au potager pour ses fleurs à tisane. Touffe en pleine floraison, de juin à septembre : la cueillette répétée des capitules relance la floraison, c'est la touffe fleurie qu'on voit la plus grande partie de la saison. Pas la camomille romaine (Chamaemelum nobile), vivace basse et rampante.

## Proportions
- Hauteur en fleur : 15 à 60 cm selon les sources (Go Botany, Missouri Plants), 30 à 60 cm au jardin. On retient 0,4 m.
- Emprise d'une touffe : 20 à 30 cm (Gardenia 25 à 30 cm, pépinière québécoise 20 à 30 cm), plantation à 20 cm sur le rang. On retient d = 0,3 m. Rapport hauteur sur emprise d'environ 1,3 : une touffe un peu plus haute que large, arrondie en tête.
- Port : une tige dressée qui se ramifie très tôt et beaucoup, en nombreux rameaux grêles et ascendants. Pas de rosette au pied : le feuillage monte avec les rameaux presque jusqu'aux fleurs, et la touffe se lit comme un nuage vert léger, ajouré, d'où sortent les capitules.
- Feuilles : deux à trois fois pennées, découpées en lanières filiformes de moins d'un millimètre, vert tendre, glabres. Aucune surface pleine : le feuillage est un fouillis de fils.
- Capitules : 1,5 à 2,5 cm de diamètre, au bout de pédoncules de 2 à 6 cm, solitaires au bout des rameaux, très nombreux (des dizaines ouverts en même temps, des centaines sur la saison). 10 à 26 ligules blanches, courtes (4 à 10 mm), d'abord étalées puis rabattues vers le bas en jupe à mesure que la fleur mûrit. Disque jaune d'or, bombé puis franchement conique, creux à l'intérieur : il dépasse au-dessus des ligules et fait près de la moitié du diamètre.
- On en dessine seize, petites, en nuage sur le haut d'un buisson arrondi dont les tiges se divisent deux fois depuis le pied.

## Traits qui font reconnaître, dans l'ordre
1. Beaucoup de petites fleurs blanches à cœur jaune bombé, dont les ligules retombent en jupe sous le dôme jaune : la fleur se lit en petit bouton jaune posé sur une collerette blanche.
2. Un feuillage en fils vert tendre, ajouré, qui monte jusqu'aux fleurs : la touffe est un nuage vert clair, pas une rosette sombre.
3. Une touffe ramifiée basse, arrondie, qui fait en rang un tapis continu vert tendre semé de points blancs et jaunes.

## Confusions et ce qui sépare
- **Marguerite (`marguerite.n.js`)** : rosette sombre de feuilles pleines en spatule au pied, tiges raides et nues, quatre grands capitules plats tout blancs étalés à disque plat. La camomille n'a pas de feuille pleine ni de vert sombre, son feuillage filiforme vert tendre monte jusqu'aux fleurs, ses fleurs sont deux à trois fois plus petites et deux fois plus nombreuses, et le jaune y domine le blanc : un dôme jaune qui dépasse, des ligules rabattues.
- **Achillée (`achillee.n.js`)** : feuillage plumeux aussi, mais plateaux plats de petites fleurs fondues sans cœur distinct. La camomille a des fleurs séparées, chacune avec son bouton jaune.
- **Cosmos (`cosmos.n.js`)** : buisson de plumes d'un mètre, grandes fleurs roses à huit ligules larges. La camomille est deux fois et demie plus basse, sans rose, à fleurs minuscules et nombreuses.
- **Aneth, fenouil** : plumets filiformes aussi, mais ombelles jaunes sans blanc et port beaucoup plus haut. La camomille est basse et porte du blanc.

## Couleurs (quatre au plus)
- Clair : `#f7f5ea`, les ligules blanches.
- Accent : `#f0b81a`, le disque bombé jaune d'or, le plus fort contraste avec le blanc qui l'entoure.
- Moyen : `#9cc456`, les fils vert tendre du haut du nuage.
- Sombre : `#5f9234`, les rameaux et les fils du bas, dans l'ombre de la touffe.

## Sources
- Go Botany, Native Plant Trust (hauteur, ligules rabattues, réceptacle conique et creux) : https://gobotany.nativeplanttrust.org/species/matricaria/chamomilla/
- Missouri Plants (10 à 15 ligules de 4 à 10 mm, souvent rabattues, feuilles 2 à 3 fois pennées) : https://missouriplants.com/Matricaria_chamomilla_page.html
- Illinois Wildflowers (port ramifié, capitules et pédoncules) : https://m.illinoiswildflowers.info/weeds/plants/ger_chamomile.htm
- UK South West wildflowers (ligules d'abord étalées puis rabattues, disque conique) : https://www.uksouthwest.net/wildflowers/asteraceae/matricaria-recutita.html
- Gardenia (étalement 25 à 30 cm, espacement 30 cm) : https://www.gardenia.net/plant/matricaria-recutita
- Pépinière ancestrale, camomille allemande (étalement 20 à 30 cm) : https://pepiniere.ca/en/products/camomille-allemande-bio
- Montana State University (plants à 20 cm sur le rang) : https://agresearch.montana.edu/warc/research_current/research_past/herbsandoils/chamomile.html

Recoupement : 0,4 m de haut pour 0,3 m d'emprise, avec des capitules de 2 cm, donne une tête où une quinzaine de capitules tiennent dans la largeur : cohérent avec un dôme semé de nombreuses petites fleurs. Le modèle prend des capitules d'environ 3,5 cm, un peu plus grands que nature pour rester un point lisible à 20 px/m, et en dessine seize au lieu de plusieurs dizaines ; ils restent deux à trois fois plus petits que ceux de la marguerite modélisée (9 cm).

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Fleur en parterre : le socle pose les touffes à 0,7 × d avec un léger désordre. Le modèle est une touffe, et le rang doit se lire en tapis vert tendre semé de points blancs à cœur jaune.

## Jugement à l'aveugle (lot 43, r5)
Nommée par les trois juges, chaque fois avec hésitation (gypsophile en deuxième hypothèse). Défauts relevés : des fleurs en cornets au lieu de capitules plats, un feuillage en lames plutôt que plumeux, et un rang qui se lit comme une poussière beige et verte à taille réelle.
