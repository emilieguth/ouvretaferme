<?php
/**
 * Le référentiel du calculateur des besoins en fertilisation (chantier production-finir, lot T2), figé :
 * les tableaux de ce fichier en sont la seule source. `FertilizationLib::seedReference()` vide les quatre
 * tables du référentiel et les réécrit depuis eux, appelé par `toolbox/configure/fertilizationReference`
 * en production et en dev, et par `migration/2026-12-13-toolbox-fertilisation-de-depart.php` sur une
 * installation neuve. Corriger une valeur, c'est la corriger ici et rejouer le premier. La méthode à
 * suivre pour qu'une valeur reste fiable est dans `production/toolbox/CLAUDE.md`, « Le référentiel de
 * fertilisation se met à jour depuis ses sources ».
 *
 * Les valeurs sont recopiées des relevés sourcés du chantier (`references-cultures.md` et
 * `references-matieres.md`, 2 et 3 octobre 2026), sans estimation ni conversion autre que le rendement
 * de l'Agroscope, publié en kg/a et écrit ici en t/ha. Une valeur que la source ne publie pas reste
 * NULL, jamais 0 : 0 est une valeur publiée (le pois mangetout ne mobilise pas d'azote).
 *
 * Les besoins sont ceux de la plante entière à un rendement de référence, ceux de l'Agroscope 2017
 * (tableaux 1a et 1b), et de l'Agroscope 2023 pour l'ail, que l'édition 2017 ne publie pas. Une espèce
 * dont aucune source retenue ne donne la mobilisation n'y est pas : sans rendement de référence, le
 * calcul ne rend ni dose ni exporté. C'est le cas du panais, de l'échalote et de la fève, sorties avec
 * le CFPPA de Rennes 2005, écarté le 2026-10-03 comme source peu fiable. Une ligne de l'Agroscope qui
 * donne une fourchette (« 0 à 40 ») n'est pas reprise, le calcul a besoin d'un nombre.
 *
 * Une rubrique de la source qui couvre plusieurs espèces du référentiel partagé (« chou pommé »,
 * « courgette, courge, pâtisson ») se recopie sur chacune.
 *
 * L'exporté par tonne prend l'organe vendu en frais quand la source le distingue : l'azote du
 * Ministère de l'Agriculture (2026), le phosphore et le potassium du COMIFER (2009). Là où le COMIFER
 * ne publie pas l'espèce, le phosphore et le potassium viennent de la LfL de Bavière (2024, Tabelles 1c et 1d),
 * tenus à part dans `$oxides` avec la ligne de la table qu'ils recopient (décidé le 2026-10-03). La
 * LfL publie en kg par décitonne de matière fraiche : ses valeurs s'écrivent telles quelles et se
 * multiplient par 10 à la pose, pour se relire contre le document. L'azote de la LfL n'est pas repris,
 * celui du Ministère reste la source de l'azote. La source de chaque élément se déduit donc de sa
 * présence, et ne s'écrit pas dans les tableaux.
 *
 * Les matières sont celles dont la source donne tout ce qu'elles apportent (décision du 03/10 sous
 * mandat) : une case vide y dit « n'apporte pas ». La farine d'os ou le guano, publiés pour leur seul
 * azote alors qu'ils portent du phosphore, n'y entrent pas.
 */

// La rubrique « chou pommé » de la source couvre quatre espèces du référentiel partagé.
$cabbage = [3.3, 1.30, 4.30, [
	['Précoce', 30, 160, 80, 260, 'Agroscope 2017'],
	['Garde', 50, 220, 100, 330, 'Agroscope 2017'],
	['Choucroute', 80, 300, 120, 400, 'Agroscope 2017'],
]];

$crops = [
	// fqn => [exporté N, P2O5, K2O par tonne, [[libellé, t/ha, N, P2O5, K2O, source], …]]
	'asperge' => [4.0, 1.30, 3.70, [
		['Blanche', 5, 140, 30, 130, 'Agroscope 2017'],
		['Verte', 2.5, 150, 30, 110, 'Agroscope 2017'],
	]],
	'aubergine' => [1.4, NULL, NULL, [
		['Plein champ', 40, 190, 50, 200, 'Agroscope 2017'],
		['Serre', 90, 200, 100, 350, 'Agroscope 2017'],
	]],
	'betterave' => [3.7, NULL, NULL, [
		[NULL, 60, 150, 50, 220, 'Agroscope 2017'],
	]],
	'blette' => [3.3, NULL, NULL, [
		['Plein champ', 100, 160, 80, 300, 'Agroscope 2017'],
		['Serre', 90, 200, 100, 400, 'Agroscope 2017'],
	]],
	'chou-brocoli' => [4.0, 1.40, 3.95, [
		[NULL, 18, 250, 50, 170, 'Agroscope 2017'],
	]],
	'carotte' => [1.2, 1.00, 5.50, [
		['Parisienne', 25, 60, 40, 160, 'Agroscope 2017'],
		['Précoce en bottes', 35, 100, 50, 180, 'Agroscope 2017'],
		['Garde', 60, 120, 60, 380, 'Agroscope 2017'],
		['Garde', 90, 150, 70, 455, 'Agroscope 2017'],
	]],
	'celeri-branche' => [1.1, NULL, NULL, [
		[NULL, 60, 200, 80, 400, 'Agroscope 2017'],
	]],
	'celeri-couper' => [NULL, NULL, NULL, [
		['Serre', 60, 120, 70, 220, 'Agroscope 2017'],
	]],
	'celeri-rave' => [2.0, NULL, NULL, [
		[NULL, 60, 210, 90, 500, 'Agroscope 2017'],
	]],
	'chicoree-scarole' => [3.3, NULL, NULL, [
		[NULL, 35, 140, 40, 200, 'Agroscope 2017'],
		[NULL, 60, 180, 50, 250, 'Agroscope 2017'],
		['Automne, serre', 45, 140, 50, 180, 'Agroscope 2017'],
	]],
	'chou-fleur' => [2.5, 1.00, 4.00, [
		[NULL, 35, 300, 100, 420, 'Agroscope 2017'],
	]],
	'chou-blanc' => $cabbage,
	'chou-rouge' => $cabbage,
	'chou-de-milan' => $cabbage,
	'chou-pointu' => $cabbage,
	'chou-de-bruxelles' => [3.3, 2.00, 3.70, [
		[NULL, 25, 300, 110, 370, 'Agroscope 2017'],
	]],
	'chou-pe-tsai' => [NULL, NULL, NULL, [
		[NULL, 60, 180, 90, 300, 'Agroscope 2017'],
	]],
	'chou-rave' => [NULL, NULL, NULL, [
		['Plein champ', 30, 140, 60, 180, 'Agroscope 2017'],
		['Transformation', 45, 180, 80, 230, 'Agroscope 2017'],
		['Serre', 45, 140, 60, 200, 'Agroscope 2017'],
	]],
	'chou-kale' => [NULL, NULL, NULL, [
		['Léger', 30, 140, 40, 240, 'Agroscope 2017'],
		['Lourd', 40, 170, 60, 280, 'Agroscope 2017'],
	]],
	'concombre' => [1.0, NULL, NULL, [
		['Plein champ', 30, 150, 50, 250, 'Agroscope 2017'],
		['Serre, 30 pièces/m²', 150, 200, 100, 300, 'Agroscope 2017'],
		['Serre, 50 pièces/m²', 250, 300, 150, 400, 'Agroscope 2017'],
	]],
	'cornichon' => [1.2, NULL, NULL, [
		[NULL, 30, 150, 50, 250, 'Agroscope 2017'],
	]],
	'courgette' => [2.2, 0.65, 2.10, [
		['Plein champ', 50, 150, 30, 150, 'Agroscope 2017'],
		['Serre', 60, 160, 30, 150, 'Agroscope 2017'],
	]],
	'courge' => [1.1, NULL, NULL, [
		[NULL, 50, 150, 30, 150, 'Agroscope 2017'],
	]],
	'patisson' => [NULL, NULL, NULL, [
		['Plein champ', 50, 150, 30, 150, 'Agroscope 2017'],
		['Serre', 60, 160, 30, 150, 'Agroscope 2017'],
	]],
	'endive' => [2.5, NULL, NULL, [
		['Culture de racines', 40, 80, 60, 250, 'Agroscope 2017'],
	]],
	'epinard' => [3.7, 1.10, 7.05, [
		['Semis avant mi-avril', 12, 170, 25, 200, 'Agroscope 2017'],
		['Semis après mi-avril', 12, 140, 25, 200, 'Agroscope 2017'],
		['Hivernant', 12, 190, 25, 200, 'Agroscope 2017'],
		['Deux coupes', 20, 160, 60, 240, 'Agroscope 2017'],
		['Serre', 12, 100, 30, 140, 'Agroscope 2017'],
	]],
	'fenouil' => [1.8, NULL, NULL, [
		[NULL, 40, 180, 50, 280, 'Agroscope 2017'],
	]],
	'haricot' => [3.4, 1.05, 3.65, [
		['Nain, récolte manuelle', 15, 30, 60, 200, 'Agroscope 2017'],
		['Transformation', 9, 20, 40, 150, 'Agroscope 2017'],
	]],
	'laitue' => [1.8, 0.55, 3.50, [
		[NULL, 35, 100, 40, 120, 'Agroscope 2017'],
		[NULL, 60, 120, 50, 180, 'Agroscope 2017'],
		['Serre', 40, 80, 30, 140, 'Agroscope 2017'],
		['À tondre', 15, 60, 30, 100, 'Agroscope 2017'],
		['À tondre, serre', 15, 50, 10, 50, 'Agroscope 2017'],
	]],
	'mache' => [4.5, NULL, NULL, [
		['Plein champ', 10, 50, 20, 60, 'Agroscope 2017'],
		['Serre', 12, 50, 10, 60, 'Agroscope 2017'],
	]],
	'mais' => [5.1, 2.15, 3.40, [
		['Doux', 18, 150, 80, 260, 'Agroscope 2017'],
	]],
	'melon' => [1.4, 0.90, 4.45, [
		[NULL, 40, 150, 50, 250, 'Agroscope 2017'],
	]],
	'navet' => [1.5, 0.70, 3.90, [
		[NULL, 40, 150, 50, 250, 'Agroscope 2017'],
	]],
	'rutabaga' => [NULL, NULL, NULL, [
		[NULL, 40, 160, 50, 220, 'Agroscope 2017'],
	]],
	'oignon' => [2.0, NULL, NULL, [
		[NULL, 60, 130, 60, 160, 'Agroscope 2017'],
	]],
	'persil' => [4.8, NULL, NULL, [
		['Plein champ', 25, 100, 40, 160, 'Agroscope 2017'],
		['Serre', 30, 100, 50, 180, 'Agroscope 2017'],
	]],
	'poireau' => [3.3, 0.80, 4.20, [
		['Plein champ', 50, 220, 70, 280, 'Agroscope 2017'],
		['Serre', 50, 160, 60, 220, 'Agroscope 2017'],
	]],
	'pois' => [9.8, 2.95, 4.00, [
		['Transformation', 7, 20, 55, 210, 'Agroscope 2017'],
		['Frais, mangetout', 10, 0, 50, 210, 'Agroscope 2017'],
	]],
	'poivron' => [1.4, NULL, NULL, [
		['Serre', 60, 160, 50, 250, 'Agroscope 2017'],
	]],
	'radis-botte' => [1.2, NULL, NULL, [
		['10 bottes/m²', 30, 50, 20, 80, 'Agroscope 2017'],
		['20 bottes/m², serre', 40, 60, 30, 100, 'Agroscope 2017'],
	]],
	'radis-rave' => [NULL, NULL, NULL, [
		['Radis long', 40, 120, 50, 220, 'Agroscope 2017'],
		['Radis long, serre', 60, 90, 50, 200, 'Agroscope 2017'],
	]],
	'roquette-cultivee' => [NULL, NULL, NULL, [
		['Une coupe', 20, 150, 30, 150, 'Agroscope 2017'],
		['Deux coupes', 30, 210, 40, 180, 'Agroscope 2017'],
	]],
	// Le seul légume du référentiel dont le mobilisé vient de l'Agroscope 2023 (chapitre 10, p. 8,
	// tableau 1a, Liliacées, « besoins bruts »), validé le 2026-10-03 : la source publie P et
	// K en élément et l'oxyde entre parenthèses, c'est l'oxyde qui est recopié. Rendement 200 kg/a.
	'ail' => [12.6, NULL, NULL, [
		[NULL, 20, 130, 45, 200, 'Agroscope 2023'],
	]],
	'tomate' => [1.5, 0.50, 2.90, [
		['Plein champ', 80, 130, 50, 260, 'Agroscope 2017'],
		['Serre', 120, 170, 80, 340, 'Agroscope 2017'],
		['Serre', 180, 250, 100, 500, 'Agroscope 2017'],
		['Serre', 240, 330, 160, 680, 'Agroscope 2017'],
		['Serre', 300, 400, 200, 850, 'Agroscope 2017'],
	]],
	'rhubarbe' => [3.3, NULL, NULL, [
		[NULL, 45, 140, 50, 220, 'Agroscope 2017'],
	]],
	'ciboulette' => [NULL, NULL, NULL, [
		['Plein champ', 30, 180, 40, 180, 'Agroscope 2017'],
		['Serre', 30, 100, 40, 180, 'Agroscope 2017'],
	]],
	'cresson' => [2.6, NULL, NULL, [
		['Serre', 13, 20, 10, 30, 'Agroscope 2017'],
	]],
];

// Le phosphore et le potassium exportés des espèces que le COMIFER ne publie pas, en kg/dt de
// matière fraiche, avec la ligne de la LfL 2024 qu'ils recopient : Tabelle 1c pour les légumes,
// Tabelle 1d (« Heil- und Gewürzpflanzen ») pour l'ail, le persil, le céleri à couper et la
// ciboulette, que la 1c ne porte pas. Une espèce dont la table n'a pas la ligne, ou dont la ligne
// ne désigne pas le même produit, n'y est pas : la LfL n'a pas de concombre de table (seulement
// « Gurke, Einlege- », le cornichon), trois radis longs entre lesquels rien ne choisit, et sa
// ligne d'endive est la racine à forcer, quand l'azote du Ministère est celui du chicon.
$oxides = [
	// fqn => [P2O5, K2O en kg/dt FM, source, ligne de la table]
	'ail' => [0.17, 0.35, 'LfL 2024, condiments', 'Knoblauch (Ernteprodukt « Zwiebel ganz »)'],
	'aubergine' => [0.050, 0.30, 'LfL 2024', 'Auberginen'],
	'betterave' => [0.115, 0.48, 'LfL 2024', 'Rote Rüben (Ernteprodukt « Rübe mit Blatt »)'],
	'blette' => [0.090, 0.48, 'LfL 2024', 'Mangold'],
	'celeri-branche' => [0.115, 0.54, 'LfL 2024', 'Sellerie, Stangen-'],
	'celeri-couper' => [0.11, 0.50, 'LfL 2024, condiments', 'Sellerie, Schnitt- (Ernteprodukt « Kraut »)'],
	'celeri-rave' => [0.149, 0.54, 'LfL 2024', 'Sellerie, Knollen- (Ernteprodukt « Knolle mit Laub »)'],
	'chicoree-scarole' => [0.060, 0.55, 'LfL 2024', 'Endivie, glattblättrig'],
	'ciboulette' => [0.137, 0.52, 'LfL 2024, condiments', 'Schnittlauch, bis 1. Schnitt ; mêmes valeurs aux quatre lignes'],
	'chou-pe-tsai' => [0.092, 0.30, 'LfL 2024', 'Chinakohl'],
	'chou-rave' => [0.103, 0.42, 'LfL 2024', 'Kohlrabi'],
	'chou-kale' => [0.163, 0.59, 'LfL 2024', 'Grünkohl'],
	'cornichon' => [0.069, 0.24, 'LfL 2024', 'Gurke, Einlege-'],
	'courge' => [0.206, 0.55, 'LfL 2024', 'Kürbis, Speise- ; mêmes valeurs en Hokaido'],
	'fenouil' => [0.069, 0.48, 'LfL 2024', 'Knollenfenchel'],
	'mache' => [0.099, 0.65, 'LfL 2024', 'Feldsalat, Rapunzel ; mêmes valeurs en großblättrig'],
	'rutabaga' => [0.115, 0.36, 'LfL 2024', 'Kohlrübe'],
	'oignon' => [0.080, 0.24, 'LfL 2024', 'Zwiebel, Trocken-'],
	'persil' => [0.115, 0.53, 'LfL 2024, condiments', 'Petersilie, Blatt-, bis 1. Schnitt ; mêmes valeurs nach 1. Schnitt'],
	'poivron' => [0.060, 0.26, 'LfL 2024', 'Paprika'],
	'radis-botte' => [0.069, 0.34, 'LfL 2024', 'Radies (Ernteprodukt « Knolle mit Laub »)'],
	'roquette-cultivee' => [0.103, 0.53, 'LfL 2024', 'Rucola, Feinware ; mêmes valeurs en Grobware'],
	'rhubarbe' => [0.092, 0.48, 'LfL 2024', 'Rhabarber ab 4. Standjahr Austr. ; mêmes valeurs aux sept lignes'],
];

// Chaque libellé cité par les tableaux ci-dessous, et le document qu'il désigne.
$sources = [
	'Agroscope 2017' => 'https://www.agrarforschungschweiz.ch/wp-content/uploads/pdf_archive/2017_06_f_2303.pdf',
	'Ministère 2026' => 'https://agriculture.gouv.fr/telecharger/133334',
	'COMIFER 2009' => 'https://comifer.asso.fr/wp-content/uploads/COMIFER_Grille-Fertilisation-teneurs-P-K-Mg_2009.pdf',
	'LfL 2024' => 'https://www.lfl.bayern.de/mam/cms07/iab/dateien/bas25_tabelle_1c_20241125.pdf',
	'LfL 2024, condiments' => 'https://www.lfl.bayern.de/mam/cms07/iab/dateien/bas25_tabelle_1d_20241125.pdf',
	'Agroscope 2023' => 'https://ira.agroscope.ch/fr-CH/Page/Einzelpublikation/Download?einzelpublikationId=59197',
	'RMT 2019' => 'https://www.rmtelevagesenvironnement.org/backoffice/uploads/valorisation_agro_effluent_rmt_enviro-web.pdf',
	'IGZ 2021' => 'https://n-expert.igzev.de/wp-content/uploads/2022/11/IGZ_Organische-Duenger_Naehrstoffgehalte_N-Mineralisierung_2021.pdf',
];

$materials = [
	// [nom, N, P2O5, K2O en kg/t brut, Keq N, Keq P, source]
	['Compost de fumier de bovins', 6.7, 3.6, 10.8, 0.25, 0.55, 'RMT 2019'],
	['Fumier de bovins, litière accumulée', 5.9, 2.8, 9.5, 0.25, 0.8, 'RMT 2019'],
	['Fumier compact de bovins', 4.7, 2.3, 5.6, 0.25, 0.8, 'RMT 2019'], // fiche 22
	['Fumier mou de bovins', 4.5, 2.2, 4.9, 0.25, 0.8, 'RMT 2019'], // fiche 23
	['Fumier d\'ovins', 6.7, 4, 12, 0.25, 0.8, 'RMT 2019'], // fiche 27
	['Fumier de caprins', 6.1, 5.2, 12, 0.25, 0.8, 'RMT 2019'], // fiche 28
	['Crottes de lapin', 8.1, 7.5, 10.3, 0.5, 0.85, 'RMT 2019'], // fiche 41
	['Fumier de poulet de chair avec parcours', 20.6, 18.4, 19, 0.5, 0.85, 'RMT 2019'], // fiche 31
	['Fientes de pondeuses bio', 22, 35.1, 22.2, 0.6, 0.85, 'RMT 2019'], // fiche 35
	['Compost de fientes avec litière, 37 % de matière sèche', 12.2, 14.3, 19.3, 0.6, 0.65, 'RMT 2019'], // fiche 39, la fiche publie sa matière sèche et la teneur en dépend (décidé le 2026-10-03)
	// Ligne « Hornspäne » des engrais du commerce, en kg/t de produit brut (FM), l'azote disponible
	// étant la minéralisation nette de la première année (57,5 % de Nt). Contrôle : LfL Bayern,
	// Basisdaten 2013, tableau 7, « Hornspäne », 140 kg N/t dont 98 disponibles l'année d'apport.
	['Corne broyée', 133.5, 8.1, 6.3, 0.575, NULL, 'IGZ 2021'],
	// Même table, même lecture que la corne : kg/t de produit brut, Keq N la minéralisation nette de
	// la première année (décidé le 2026-10-03). Aucune source française relevée ne les publie
	// comme fertilisants, il n'y a pas de deuxième source à opposer.
	['Tourteau d\'extraction de colza', 52.5, 24.7, 14.8, 0.514, NULL, 'IGZ 2021'], // p. 5, « Rapsextraktionsschrot »
	['Tourteau d\'extraction de soja', 68.2, 13.4, 22.8, 0.595, NULL, 'IGZ 2021'], // p. 5, « Sojaextraktionsschrot »
	['Vermicompost', 6.3, 7.5, 6.2, 0.052, NULL, 'IGZ 2021'], // p. 4, « Kompost, Wurm-/Vermi- »
];

return [
	'sources' => $sources,
	'crops' => $crops,
	'oxides' => $oxides,
	'materials' => $materials,
];
?>
