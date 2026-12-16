# Pomme de terre · fiche de référence

Plant adulte en pleine végétation, de la fin du buttage à la floraison (juin à août), sur un rang butté. Les tubercules sont sous la butte et ne se voient pas.

## Proportions
- Port : touffe de 3 à 6 tiges issues du même plant, dressées puis étalées avec l'âge. 40 cm à 1 m de haut selon la variété ; au potager, 50 à 70 cm au-dessus du sol pendant la plus grande partie de la saison. Emprise 30 à 60 cm, soit une touffe en dôme à peu près aussi large que haute.
- Butte : le rang est butté deux fois quand les tiges font 20 à 25 cm. Dos d'âne continu de 15 à 20 cm de haut et 40 cm environ de large à la base, donc à peu près le tiers de la hauteur totale du plant, butte comprise, et les deux tiers de son emprise. Le socle la pose (`RIDGES` : largeur 0,68 de l'emprise, hauteur 0,31 de la hauteur), le modèle n'en dessine pas.
- Feuilles : alternes, composées imparipennées, 20 à 40 cm de long, 7 à 9 folioles principales (une terminale, trois ou quatre paires latérales), ovales et pointues, 6 à 15 cm sur 4 à 8 cm, avec de petites folioles intercalées. Vert sombre, un peu gaufrées. La terminale est la plus grande.
- Fleurs : en bouquets (cymes) de quelques fleurs au sommet des tiges, au-dessus du feuillage ; corolle en étoile à cinq pointes de 2,5 à 4 cm, blanche, mauve ou violette selon la variété, cône d'anthères jaune au cœur.
- Recoupement : une feuille de 30 cm portée par une tige qui s'ouvre à 40-60° de la verticale depuis le sommet de la butte (18 cm) donne une touffe d'environ 60 cm d'emprise et 55 à 65 cm de haut, cohérent avec les mesures ci-dessus et avec l'espacement de 70 à 75 cm entre rangs, où les touffes se touchent presque.

## Traits qui font reconnaître, dans l'ordre
1. Des bouquets de fleurs blanches à cœur jaune, portés sur des hampes au-dessus du feuillage : c'est ce qui sépare la touffe d'un chou ou d'un fraisier.
2. Une touffe vert sombre, étalée et retombante, au contour déchiqueté par les folioles, sur la butte que pose le socle.
3. Des feuilles composées de folioles ovales, larges.

## Confusions et ce qui sépare
- **Fraisier** : rosette basse et plate de feuilles trifoliées, fleurs blanches au ras du feuillage, fruits rouges. La pomme de terre est deux à trois fois plus haute, en touffe étalée, sur une butte, et ses fleurs dépassent le feuillage.
- **Poivron, aubergine** : buisson aussi dense, mais à feuilles simples et lisses, et fruits rouges ou violets bien visibles. La pomme de terre n'a aucun fruit et porte ses fleurs en bouquet au sommet.
- **Tomate** : plus haute, tuteurée, feuillage clairsemé et découpé, grappes rouges. La pomme de terre est basse, pleine et sans tuteur.
- **Haricot nain** : touffe de même taille mais vert plus clair, feuilles trifoliées en cœur, pas de butte.

## Couleurs (quatre au plus)
- Sombre : `#24491f`, les pétioles et les hampes.
- Moyen : `#376c2c`, les folioles.
- Clair : `#f4efe0`, les fleurs.
- Cœur : `#e8c440`, le cône d'anthères des fleurs.

## Sources
- KPU Plant Database, *Solanum tuberosum* : feuilles pennées, 5 à 9 grandes folioles ovales, folioles intercalées (https://plantdatabase.kpu.ca/Plant/sotu).
- HerbiGuide, Potato : tiges jusqu'à 1 m, limbe d'environ 40 cm, folioles principales de 12 à 15 cm sur 7 à 8 cm (https://www.herbiguide.com.au/Descriptions/hg_Potato.htm).
- Agence canadienne d'inspection des aliments, document de biologie *Solanum tuberosum* : plante de 0,4 à 1,4 m, port dressé à prostré, une terminale et trois ou quatre paires de folioles séparées par de plus petites (https://inspection.canada.ca/fr/varietes-vegetales/vegetaux-caracteres-nouveaux/demandeurs/directive-94-08/documents-biologie/solanum-tuberosum).
- Techno-Science, Pomme de terre : jusqu'à 1 m, étalée avec l'âge, 7 à 9 folioles (https://www.techno-science.net/glossaire-definition/Pomme-de-terre.html).
- Futura Sciences, butter les pommes de terre : premier buttage à 20-25 cm de feuillage (https://www.futura-sciences.com/maison/questions-reponses/jardinage-butter-pommes-terre-15480/).

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Ce qui doit marcher : le rang de jeu (20 px/m) sur la butte que pose le socle, où le plant fait une vingtaine de pixels.

## Jugement à l'aveugle
- Parti pris B (port étalé, hampes florales au-dessus) : pomme de terre 3 juges sur 3, dont un sûr. L'ancien dôme sur butte était lu chou-fleur ou chou, 1 sur 3.
