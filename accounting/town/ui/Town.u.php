<?php
namespace town;

class TownUi {

	public function __construct() {

		\Asset::css('town', 'town.css');
		\Asset::js('town', 'town.js');
		// Après `town.js`, dont il lit `TownRoads.SOUTH` à son chargement
		\Asset::js('town', 'townVehicles.js');
		\Asset::js('town', 'townCurves.js');
		\Asset::js('town', 'townLedger.js');
		\Asset::js('town', 'townMotion.js');
		\Asset::js('town', 'townPeople.js');
		// La frise des mois défile par le socle des scènes, que seule cette scène charge ici
		\Asset::js('scene', 'scroll.js');
		\Asset::js('scene', 'swap.js');
		\Asset::js('scene', 'fullscreen.js');
		\Asset::js('scene', 'dropdown.js');
		\Asset::js('scene', 'speed.js');

		// Le décor du bourg emprunte celui du plan 3D (`MapSceneDecor`), et le champ, réel ou dessiné, se dessine comme le plan
		// 3D (`MapSceneField`), qui appelle l'équipe et son décor à son chargement. Ses cultures rangent leurs récoltes et leurs
		// interventions par la fiche d'une série (`SeriesSheet.group()`)
		\Asset::js('scene', 'plan.js');
		\Asset::js('scene', 'crew.js');
		\Asset::js('series', 'seriesSheet.js');
		\Asset::js('map', 'scene.js');
		\Asset::js('map', 'sceneLayer.js');
		\Asset::js('map', 'sceneDecor.js');
		\Asset::js('map', 'sceneDecorDefault.js');
		// Les oiseaux du plan, que les arbres du bourg empruntent (`TownTrees`)
		\Asset::js('map', 'sceneFauna.js');
		\Asset::js('town', 'townField.js');
		// La saison du bourg lit les tables de celle du plan (`MapSceneSeason`)
		\Asset::js('town', 'townSeason.js');
		\Asset::js('town', 'townAnimals.js');
		\Asset::js('town', 'townSky.js');
		// Après `townAnimals.js`, dont il emprunte le montage d'un modèle à os (`TownAnimals.assemble()`)
		\Asset::js('town', 'townDecor.js');
		\Asset::js('town', 'townPhoto.js');
		\Asset::js('town', 'townTrees.js');
		\Asset::js('town', 'townConvoys.js');
		\Asset::js('town', 'townBubbles.js');
		\Asset::js('town', 'townSheet.js');

	}

	/**
	 * L'exercice comparé ne sert pas au bourg : il le porte pour que les onglets des analyses le retrouvent au retour, à 0
	 * quand il n'y en a pas, comme `AnalysisUi::url()`.
	 */
	public static function url(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison): string {
		return \structure\StructureUi::urlBase($eStructure).'/analyses/comptabilite-3d?financialYear='.$eFinancialYear['id'].'&financialYearComparison='.($eFinancialYearComparison['id'] ?? 0);
	}

	/**
	 * L'attente du bourg jusqu'à sa première image : le logo, en ligne pour que ses quatre feuilles battent l'une après
	 * l'autre. L'aperçu de la Synthèse montre la même dès le clic sur son bouton (`PreviewUi::get()`).
	 */
	public static function getWait(): string {
		return '<div class="town-scene-wait">'.\Asset::svg('main', 'svg/logo-otf.svg').'</div>';
	}

	/**
	 * L'onglet du bourg ne nomme pas d'exercice : la page choisit celui qui a un bourg (`TownLib::getSceneFinancialYear()`),
	 * et un exercice nommé dans l'adresse deviendrait celui de toutes les analyses (`FinancialYearLib::loadFinancialYear()`).
	 */
	public static function urlTab(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYearComparison): string {
		return \structure\StructureUi::urlBase($eStructure).'/analyses/comptabilite-3d?financialYearComparison='.($eFinancialYearComparison['id'] ?? 0);
	}

	/**
	 * La charge descend entière, au format de `TownLib::getPayload()`, et les textes de la scène à
	 * côté : la scène compose ses étiquettes et sa fiche, la traduction reste ici.
	 *
	 * `$bake` porte la paire cuite du bourg et la paire commune, d'où viennent les véhicules
	 * (`\scene\BakeLib::getPair()`), et le catalogue des espèces dont le champ et l'étalage tirent leurs plants
	 * (`\scene\BakeLib::getCatalogAndVersions()`), passés tels quels au conteneur du socle.
	 *
	 * Le nom de la structure, planté sur l'enseigne du bourg, descend avec les textes et non dans la charge : elle ne dit que
	 * des chiffres, et le décor n'entre pas dans l'API.
	 *
	 * `$cUnit` porte les unités des lignes de l'étalage qui n'en ont qu'une, dont les fiches des piles disent la quantité
	 * (`TownLib::getScene()`).
	 *
	 * `$eUserEditor` est l'utilisateur connecté quand il a accès à l'éditeur d'avatar (`avatar.p.php`), dont le bourg
	 * pose alors le bouton, celui du plan 3D ; vide sinon.
	 */
	public function get(\structure\Structure $eStructure, array $payload, array $bake, \Collection $cUnit, \user\User $eUserEditor = new \user\User()): string {

		// Le binaire d'un modèle téléversé se lit par la route qui contrôle les droits, comme au plan 3D (`\map\SceneUi::get()`)
		if(array_key_exists('team', $payload)) {

			$payload['team'] = array_map(fn(?array $member) => ($member === NULL) ? NULL : [
				'fiche' => $member['fiche'],
				'upload' => $member['eUserAvatarUpload']->notEmpty() ? [
					'url' => \user\UserAvatarUploadUi::url($member['eUserAvatarUpload'], $eStructure),
					'index' => $member['eUserAvatarUpload']['bakedIndex']
				] : NULL
			], $payload['team']);

		}

		$h = '<div id="town-scene" class="scene-frame" data-town="'.encode(json_encode($payload, JSON_UNESCAPED_UNICODE)).'" data-texts="'.encode(json_encode($this->getTexts($eStructure, $payload, $cUnit), JSON_UNESCAPED_UNICODE)).'" data-error="'.encode(s("La vue en 3D n'a pas pu s'ouvrir. Rechargez la page pour réessayer.")).'" onrender="'.encode('TownScene.start(this)').'">';

			$h .= self::getWait();

			$h .= new \scene\SceneUi()->getContainer('town-scene-canvas', $bake);

			// Le voile crème qui se lève sur le premier jour, au-dessus du bourg et sous ses commandes
			$h .= '<div class="town-scene-veil"></div>';

			// L'en-tête, que la scène remplit : l'exercice, le mois montré, puis la saison du plan quand le champ en montre un
			$h .= '<div class="town-scene-head">';
				$h .= '<div class="town-scene-head-year" data-town-head="year"></div>';
				$h .= '<div class="town-scene-head-month" data-town-head="month"></div>';
				$h .= '<div class="town-scene-head-season" data-town-head="season"></div>';
			$h .= '</div>';

			// La carte du dernier jour d'un exercice clos, montrée au bout de sa clôture, dont la scène écrit les chiffres
			if(array_key_exists('closing', $payload)) {

				$h .= '<div class="util-card town-scene-lastday hide">';
					$h .= '<h4>'.s("Le {value}", \util\DateUi::textual($payload['closing']['date'], \util\DateUi::DATE)).'</h4>';
					// town.js remplit la valeur et la variation de chaque chiffre par leur data-town-lastday
					$h .= \main\DesignUi::getFiguresLine([
						\main\DesignUi::getFiguresLineItem('', s("En banque et en caisse"), more: '<div class="util-figure-variation" data-town-lastday="opening"></div>', labelTop: TRUE, attributes: ['data-town-lastday' => 'balance']),
						\main\DesignUi::getFiguresLineItem('', s("Résultat de l'exercice"), more: '<div class="util-figure-variation" data-town-lastday="before"></div>', labelTop: TRUE, attributes: ['data-town-lastday' => 'result']),
					]);
					$h .= '<p class="util-annotation util-annotation-long" data-town-lastday="note"></p>';
				$h .= '</div>';

			}

			// La fiche de ce qu'on clique, que la scène remplit (`TownSheet.render()`)
			$h .= '<div class="util-card town-scene-sheet hide" data-town-sheet="place">';
				$h .= '<div class="town-scene-sheet-title">';
					$h .= '<h4 data-town-sheet-title="true"></h4>';
					$h .= '<a class="btn btn-only-icon btn-form" data-town-sheet-close="true">'.\Asset::icon('x-lg').'</a>';
				$h .= '</div>';
				$h .= '<div class="util-annotation util-annotation-long" data-town-sheet-subtitle="true"></div>';

				$h .= '<div class="town-scene-sheet-rows" data-town-sheet-body="true"></div>';
			$h .= '</div>';

			$h .= $this->getPlayer($payload);

			$h .= '<div class="town-scene-screen">'.new \scene\SceneUi()->getFullscreen().'</div>';

			$h .= $this->getTools($eUserEditor);

		$h .= '</div>';

		return $h;

	}

	/**
	 * La barre de lecture : la lecture, les mois de l'exercice, que la scène remplit jusqu'au jour montré (`--p`), et la
	 * vitesse. Un mois se clique pour s'y arrêter. La frise s'ouvre sur une borne au premier jour de l'exercice, qui mène à ses
	 * montants de départ, et un exercice clos la finit sur une borne à la date de sa clôture, qui mène à son résultat.
	 */
	protected function getPlayer(array $payload): string {

		$h = '<div class="town-scene-bar">';
			$h .= new \scene\SceneUi()->getPlay(FALSE);
			$h .= '<div class="town-scene-months">';
				$h .= '<a class="town-scene-start" data-town-start="true">'.\util\DateUi::dayMonthShort($payload['financialYear']['start']).'</a>';
				foreach($payload['financialYear']['months'] as $index => $month) {
					$h .= '<a class="town-scene-month" data-town-month="'.$index.'">'.\util\DateUi::getMonthName((int)mb_substr($month, 5, 2), 'short').'</a>';
				}
				if(array_key_exists('closing', $payload)) {
					$h .= '<a class="town-scene-end" data-town-end="true">'.\util\DateUi::dayMonthShort($payload['closing']['date']).'</a>';
				}
			$h .= '</div>';
			$h .= '<a class="scene-scroll hide" data-scene-scroll="months" data-direction="-1">'.\Asset::icon('chevron-left').'</a>';
			$h .= '<a class="scene-scroll hide" data-scene-scroll="months" data-direction="1">'.\Asset::icon('chevron-right').'</a>';
			$h .= new \scene\SceneUi()->getSpeed(['1' => s("×1"), '1.5' => s("×1,5"), '2' => s("×2")], '1', icon: NULL);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le retour à la vue d'ouverture, que la scène montre dès que la caméra a bougé, le compteur d'images que l'adresse
	 * demande par `?mesure`, et l'éditeur d'avatar. Celui-ci s'ouvre en panneau par-dessus la page, sans la quitter : le
	 * retour au bourg n'a pas d'adresse à suivre. L'enregistrement recharge la page sous le panneau (`avatar.p.php`), donc
	 * la Synthèse avec son aperçu fermé quand le bourg y avait été ouvert.
	 */
	protected function getTools(\user\User $eUserEditor): string {

		$h = '<div class="town-scene-tools">';
			$h .= '<span class="util-annotation hide" data-town-measure="true"></span>';
			if($eUserEditor->notEmpty()) {
				$h .= \user\UserAvatarUi::getSceneButton($eUserEditor);
			}
			$h .= '<a class="btn btn-form hide" data-town-overview="true">'.s("Vue d'ensemble").'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que la scène écrit elle-même, dans les étiquettes qu'elle pose sur ses objets et dans la fiche.
	 */
	protected function getTexts(\structure\Structure $eStructure, array $payload, \Collection $cUnit): array {

		$monthsShort = [];

		foreach($payload['financialYear']['months'] as $month) {
			$monthsShort[] = \util\DateUi::getMonthName((int)mb_substr($month, 5, 2), 'short');
		}

		$start = \util\DateUi::textual($payload['financialYear']['start'], \util\DateUi::DAY_MONTH);

		// L'exercice se nomme comme dans le reste de la compta (`getYear()`), dont le nom se déduit de ses deux dates seules
		$eFinancialYear = new \financialYear\FinancialYear(['startDate' => $payload['financialYear']['start'], 'endDate' => $payload['financialYear']['end']]);

		$head = [
			'year' => s("L'exercice {year}, du {start} au {end}", [
				'year' => \financialYear\FinancialYearUi::getYear($eFinancialYear),
				'start' => $start,
				'end' => \util\DateUi::textual($payload['financialYear']['end'], \util\DateUi::DAY_MONTH),
			]),
			'months' => array_map(fn(string $month) => \util\DateUi::getMonthName((int)mb_substr($month, 5, 2)), $payload['financialYear']['months']),
			'season' => s("Le plan est celui de la saison {value}.", ['value' => '{value}']),
		];

		$result = [
			'title' => s("Résultat"),
			'since' => s("Résultat depuis le {value}", $start),
		];

		$stock = ['name' => s("de stock")];

		// La charge d'un exercice ouvert ne porte ni clôture ni dernier jour (`TownLib::getPayload()`), et la page n'en reçoit
		// alors aucun mot
		if(array_key_exists('closing', $payload)) {

			$closing = \util\DateUi::textual($payload['closing']['date'], \util\DateUi::DAY_MONTH);

			// Le tas ne dit ce que l'exercice a ajouté au stock qu'à la clôture, à la date de l'inventaire
			$stock['change'] = s("de stock, {value} au {date}", ['value' => '{value}', 'date' => $closing]);
			// Le stock parti de zéro, dont l'ajout est le montant même, ne dit que la date de l'inventaire
			$stock['dated'] = s("de stock au {date}", ['date' => $closing]);

			// Pendant la clôture, l'en-tête dit sa date au lieu du mois
			$head['closing'] = $closing;

			$result['year'] = s("Résultat de l'exercice");
			$result['classes'] = [];

			// Une classe se dit par son nom court, qui tient dans la carte des écritures, puis par le libellé que lui donne le plan
			// de la structure, puis par son numéro
			$names = $this->getClassNames();

			foreach($payload['result']['lastDay'] as $line) {
				$result['classes'][$line['class']] = $names[$line['class']] ?? (($line['label'] !== '') ? $line['label'] : s("Comptes {value}", $line['class']));
			}

			// La carte des écritures du dernier jour, la fiche d'une de ses lignes et la carte du dernier jour, dont la scène écrit
			// les montants à la place de `{value}`
			$result['card'] = [
				'title' => s("Écritures du {value}", $closing),
				// Les classes trop petites pour avoir leur ligne, ensemble
				'others' => s("Autres écritures"),
				// La ligne de la forme courte, quand ses lignes ne tiennent pas : les mots du bloc des fiches de ses classes
				'total' => s("Effet sur le résultat"),
			];
			$result['entry'] = s("Une écriture du {value}, qui ne déplace pas d'argent.", $closing);
			// Le nom court de la ligne du 64 dans la carte, quand ses écritures rémunèrent les associés
			$result['remunerations'] = s("Rémunérations des associés");
			$result['effect'] = s("Son effet sur le résultat");
			$result['lastDayCard'] = [
				'opening' => s("{value} au {date}", ['value' => '{value}', 'date' => $start]),
				'before' => s("{value} avant les écritures du {date}", ['value' => '{value}', 'date' => $closing]),
				'note' => s("Les écritures du {date} changent le résultat de {value} sans déplacer d'argent. L'exercice compte {income} de produits et {expense} de charges.", ['date' => $closing, 'value' => '{value}', 'income' => '{income}', 'expense' => '{expense}']),
			];

		}

		$texts = [
			// Un nom propre, écrit tel que la structure l'a saisi
			'structure' => $eStructure['name'],
			'head' => $head,
			// Les plaques des mois sur les deux frises, comme dans la barre de lecture
			'monthsShort' => $monthsShort,
			'balance' => s("En banque et en caisse"),
			'pig' => s("La trésorerie"),
			// La trésorerie se lit sur sa frise : son titre, la date de l'ouverture au-dessus de son solde, et le jour du plus bas,
			// dont la scène écrit le solde à la place de `{value}`
			'treasury' => [
				'title' => s("Trésorerie"),
				'opening' => $start,
				'lowest' => s("Au plus bas"),
				'lowestOn' => s("{value} le {date}", ['value' => '{value}', 'date' => \util\DateUi::textual($payload['treasury']['lowest']['date'], \util\DateUi::DAY_MONTH)]),
			],
			// Le solde du compte courant des associés, que la scène écrit à la place de `{value}`, sans signe : son sens est dans
			// le verbe
			'associates' => [
				'owed' => s("dû {value}", ['value' => '{value}']),
				'owing' => s("doivent {value}", ['value' => '{value}']),
			],
			// Le solde des emprunts, écrit comme celui des associés
			'bank' => [
				'owed' => s("dû {value}", ['value' => '{value}']),
				'owing' => s("doit {value}", ['value' => '{value}']),
			],
			// Ce qu'un lieu porte sous son montant sans que la trésorerie le montre (`TownScene.COMPLEMENTS`)
			'complements' => [
				TownSetting::PLACE_STAFF => s("{value} dû aux salariés", ['value' => '{value}']),
				TownSetting::PLACE_ASSOCIATES => s("{value} de capital", ['value' => '{value}']),
			],
			'stock' => $stock,
			// Ce qu'un convoi porte à côté de son montant, par racine de `TownConvoys.ROOTS`
			'convoys' => [
				'68' => s("d'usure, amortissements"),
				'747' => s("de quote-part de subvention"),
			],
			// La seconde ligne d'une bulle, sous son montant, par clé de flux de `TownFlows.FLOWS`, puis par sens et lieu pour la
			// fenêtre commune d'un lieu qui n'a pas de flux dans ce sens
			'bubbles' => [
				'sales' => s("de ventes"),
				'purchases' => s("aux fournisseurs"),
				'investments' => s("d'investissement"),
				'contributions' => s("d'apport des associés"),
				'capital' => s("de capital"),
				'refunds' => s("rendus aux associés"),
				'vatRefund' => s("de TVA remboursée"),
				'grants' => s("de subvention"),
				'taxes' => s("de taxes"),
				'vat' => s("de TVA versée"),
				'tax' => s("d'impôt"),
				'wages' => s("de salaires"),
				'loan' => s("d'emprunt"),
				'repayments' => s("à la banque"),
				'otherIn' => s("d'autres comptes"),
				'otherOut' => s("vers d'autres comptes"),
				'in-'.TownSetting::PLACE_SUPPLIERS => s("des fournisseurs"),
				'in-'.TownSetting::PLACE_INVESTMENTS => s("de cession"),
				'in-'.TownSetting::PLACE_STATE => s("de l'État"),
				'in-'.TownSetting::PLACE_STAFF => s("des salariés"),
				'out-'.TownSetting::PLACE_CUSTOMERS => s("rendus aux clients"),
			],
			'places' => [
				TownSetting::PLACE_CUSTOMERS => s("Les ventes"),
				TownSetting::PLACE_SUPPLIERS => s("Les charges"),
				TownSetting::PLACE_STAFF => s("Les salaires"),
				TownSetting::PLACE_INVESTMENTS => s("Les investissements"),
				TownSetting::PLACE_STATE => s("L'État"),
				TownSetting::PLACE_ASSOCIATES => s("Les associés"),
				TownSetting::PLACE_BANK => s("La banque"),
				TownSetting::PLACE_OTHER => s("Les autres"),
			],
			'result' => $result,
			'families' => [
				TownSetting::FAMILY_PLANTS => s("Semences et plants"),
				TownSetting::FAMILY_LIVESTOCK => s("Animaux, aliment du bétail"),
				TownSetting::FAMILY_ENERGY => s("Carburant, électricité, eau"),
				TownSetting::FAMILY_SUPPLIES => s("Fournitures, petit équipement"),
				TownSetting::FAMILY_MAINTENANCE => s("Entretien, réparations"),
				TownSetting::FAMILY_GOODS => s("Marchandises, emballages"),
				TownSetting::FAMILY_SERVICES => s("Services"),
				TownSetting::FAMILY_OTHER => s("Autres achats"),
			],
			'purchases' => [
				'title' => s("Les achats et les services"),
			],
		];

		// La photo de l'équipe, que prend l'appareil de la table : le nom du fichier enregistré dit qui et quel exercice
		$texts['photo'] = [
			'take' => s("Prendre la photo de l'équipe"),
			'alt' => s("L'équipe de {structure} autour de la table", ['structure' => $eStructure['name']]),
			'save' => s("Enregistrer l'image"),
			'close' => s("Fermer"),
			'file' => s("Équipe {structure} {year}.png", ['structure' => $eStructure['name'], 'year' => \financialYear\FinancialYearUi::getYear($eFinancialYear)]),
		];

		$texts['measure'] = s("{frames} i/s, {triangles} triangles, {calls} appels", ['frames' => '{frames}', 'triangles' => '{triangles}', 'calls' => '{calls}']);

		// De même sans les ventes livrées : aucun mot de l'étalage ne descend à qui n'a pas le droit de les analyser
		if(array_key_exists('sales', $payload)) {

			$texts['sales'] = [
				'title' => s("Les ventes livrées"),
				'sets' => [
					'products' => s("Produits"),
					'plants' => s("Espèces"),
				],
				'by' => [
					'products' => s("Par produit, hors taxes, sur l'exercice"),
					'plants' => s("Par espèce, hors taxes, sur l'exercice"),
				],
				'others' => [
					'products' => p("L'autre produit", "Les {value} autres produits", $payload['sales']['products']['others']['count']),
					'plants' => p("L'autre espèce", "Les {value} autres espèces", $payload['sales']['plants']['others']['count']),
				],
				'none' => [
					'products' => s("Sans produit"),
					'plants' => s("Sans espèce"),
				],
				'total' => s("Total livré"),
				'note' => s("Ces ventes sont datées de leur livraison. Le lieu « Les ventes » suit les règlements reçus."),
				'quantities' => $this->getQuantities($payload['sales'], $cUnit),
				'pictures' => $this->getPictures($payload['sales']['products']),
			];

		}

		$texts['sheet'] = $this->getSheetTexts($payload);

		return $texts;

	}

	/**
	 * La quantité vendue de chaque ligne de l'étalage, par jeu et par rang, mise en mots avec son unité, ou null quand la
	 * ligne en mêle plusieurs, que son unité n'est pas lisible ici (`TownLib::getSalesUnits()`) ou qu'elle s'écrirait zéro
	 * à l'unité près : « 0 kg » démentirait la vente que la pile montre.
	 */
	protected function getQuantities(array $sales, \Collection $cUnit): array {

		$quantities = [];

		foreach(['plants', 'products'] as $set) {

			$quantities[$set] = [];

			foreach($sales[$set]['top'] as $line) {
				$quantity = ($line['unit'] !== NULL and $cUnit->offsetExists($line['unit'])) ? round($line['quantity']) : 0.0;
				$quantities[$set][] = ($quantity !== 0.0) ? \product\UnitUi::getValue($quantity, $cUnit[$line['unit']]) : NULL;
			}

		}

		return $quantities;

	}

	/**
	 * La photo du catalogue de chaque produit de l'étalage, par rang, que la scène pose sur sa pile, ou null sans vignette.
	 *
	 * La scène la charge en `crossOrigin` pour en faire une texture, et le serveur des médias ne lui ouvre ses pixels que
	 * depuis le site. Le catalogue affiche la même vignette sans cet en-tête, et le navigateur la garde trente jours : à la
	 * même adresse, la scène reprendrait cette copie et se la verrait refuser. Son adresse porte donc un argument que le
	 * catalogue n'emploie pas.
	 */
	protected function getPictures(array $products): array {

		$ui = new \media\ProductVignetteUi();

		return array_map(function(array $line) use($ui) {

			if($line['vignette'] === NULL) {
				return NULL;
			}

			$url = $ui->getUrlByElement(new \product\Product(['vignette' => $line['vignette']]), 'm');

			return $url.(str_contains($url, '?') ? '&' : '?').'scene';

		}, $products['top']);

	}

	/**
	 * Les mots des fiches (`TownSheet`), qui y écrit les montants à la place de `{value}`. Un titre qui nomme un mois est
	 * écrit ici pour chacun, avec l'élision que le mois demande.
	 */
	protected function getSheetTexts(array $payload): array {

		$start = \util\DateUi::textual($payload['financialYear']['start'], \util\DateUi::DAY_MONTH);
		$last = \util\DateUi::textual($payload['financialYear']['last'], \util\DateUi::DAY_MONTH);

		$titles = ['treasury' => [], 'income' => [], 'expense' => [], 'result' => []];

		// Une période de mouvements, « en mars » sur un mois, « de janvier à mai » sur plusieurs, comme à la maquette
		$periods = ['one' => [], 'from' => [], 'to' => [], 'span' => s("{from} à {to}", ['from' => '{from}', 'to' => '{to}'])];

		foreach($payload['financialYear']['months'] as $month) {

			$number = (int)mb_substr($month, 5, 2);
			$name = \util\DateUi::getMonthName($number);

			$of = match($number) {
				4, 8, 10 => s("d'{value}", $name),
				1, 2, 3, 5, 6, 7, 9, 11, 12 => s("de {value}", $name),
			};

			$titles['treasury'][] = s("La trésorerie {value}", $of);
			$titles['income'][] = s("Les produits {value}", $of);
			$titles['expense'][] = s("Les charges {value}", $of);
			$titles['result'][] = s("Le résultat à la fin {value}", $of);

			$periods['one'][] = s("en {value}", $name);
			$periods['from'][] = $of;
			$periods['to'][] = $name;

		}

		$eFinancialYear = new \financialYear\FinancialYear(['startDate' => $payload['financialYear']['start'], 'endDate' => $payload['financialYear']['end']]);

		$year = \financialYear\FinancialYearUi::getYear($eFinancialYear);

		$texts = [
			'titles' => $titles,
			'periods' => $periods,
			'from' => s("Ce qui en vient"),
			'to' => s("Ce qui y part"),
			'month' => s("Le mois"),
			'since' => s("Depuis le début de l'exercice"),
			'start' => s("Au {value}", $start),
			'end' => s("Au {value}", $last),
			'before' => s("À la fin du mois précédent"),
			'after' => s("À la fin du mois"),
			'monthStart' => s("Au début du mois"),
			'in' => s("Entrées"),
			'out' => s("Sorties"),
			'quiet' => s("Aucun mouvement"),
			'with' => s("Avec qui"),
			'placeMonth' => s("{place} en {month}", ['place' => '{place}', 'month' => '{month}']),
			'byAccount' => s("Par compte de contrepartie"),
			'monthByAccount' => s("Dans le mois, par compte de contrepartie"),
			// La suite d'une liste de comptes repliée, au singulier puis au pluriel, et son total
			'more' => [
				p("{value} autre compte, {amount}", "{value} autres comptes, {amount}", 1, ['value' => '{value}', 'amount' => '{amount}']),
				p("{value} autre compte, {amount}", "{value} autres comptes, {amount}", 2, ['value' => '{value}', 'amount' => '{amount}']),
			],
			'count' => s("{value} comptes", ['value' => '{value}']),
			'pig' => [
				'title' => s("La trésorerie"),
				'entries' => s("Entrées de l'exercice"),
				'exits' => s("Sorties de l'exercice"),
				'lowest' => s("Au plus bas, {value} le {date}.", ['value' => '{value}', 'date' => \util\DateUi::textual($payload['treasury']['lowest']['date'], \util\DateUi::DAY_MONTH)]),
				'accounts' => s("Au {value}, par compte", $last),
				'monthAccounts' => s("À la fin du mois, par compte"),
			],
			'places' => [
				'entered' => s("Entré dans l'exercice"),
				'exited' => s("Sorti dans l'exercice"),
				'subtitles' => [
					TownSetting::PLACE_SUPPLIERS => s("{value} réglés aux fournisseurs dans l'exercice, TVA comprise.", ['value' => '{value}']),
					TownSetting::PLACE_INVESTMENTS => s("{value} sortis de la trésorerie pour s'équiper, TVA comprise.", ['value' => '{value}']),
					TownSetting::PLACE_ASSOCIATES => s("Ce qu'ils apportent leur reste dû. Ce qu'on leur rend ne l'est plus."),
					TownSetting::PLACE_BANK => s("Ce que la structure doit sur ses emprunts, aux comptes 16."),
					TownSetting::PLACE_OTHER => s("Les comptes qui ne vont à aucun lieu, comme les comptes d'attente, les produits divers et exceptionnels, les parts sociales et les dépôts."),
				],
				'results' => [
					TownSetting::PLACE_CUSTOMERS => s("Ventes de l'exercice, hors taxes"),
					TownSetting::PLACE_SUPPLIERS => s("Charges de l'exercice, hors taxes"),
				],
				'debts' => [
					'455' => s("Ce qui leur est dû, au compte 455"),
					'101' => s("Le capital, au compte 101"),
					'16' => s("Ce qui lui est dû, aux comptes 16"),
					'421' => s("Dû aux salariés, au compte 421"),
					'13' => s("La subvention d'investissement, aux comptes 13"),
				],
				// Ce qui fait passer le solde d'une racine du premier jour au dernier : ce que la trésorerie y a apporté ou en a
				// reçu, puis ce qui s'y écrit sans argent, mois par mois, à la place de `{value}`, sauf au compte 421
				'cash' => [
					'455' => s("Apporté moins rendu dans l'exercice"),
					'101' => s("Apporté par la trésorerie dans l'exercice"),
					'421' => s("Salaires payés dans l'exercice"),
					'13' => s("Encaissé dans l'exercice"),
				],
				'outside' => [
					'455' => s("Sans mouvement d'argent, {value}", ['value' => '{value}']),
					'101' => s("Sans mouvement d'argent, {value}", ['value' => '{value}']),
					'421' => s("Salaires passés dans l'exercice"),
					'13' => s("Quote-part virée au résultat (747), {value}", ['value' => '{value}']),
				],
				'bank' => [
					'loan' => s("Emprunt encaissé dans l'exercice"),
					'none' => s("aucun"),
					'repaid' => s("Remboursé par la trésorerie dans l'exercice"),
					'outside' => s("Sans mouvement de la trésorerie, {value}", ['value' => '{value}']),
					'interests' => s("Les intérêts, aux comptes 66"),
					'note' => s("Un remboursement passé par un compte de liaison (478) baisse la dette sans que la trésorerie bouge."),
				],
				// Les apports et les remboursements des associés, nommés par leur période à la place de `{value}`, et le capital
				// que la trésorerie a apporté
				'associates' => [
					'contributions' => s("Apports, {value}", ['value' => '{value}']),
					'contributionsNone' => s("Apports"),
					'refunds' => s("Remboursements, {value}", ['value' => '{value}']),
					'refundsNone' => s("Remboursements"),
					'none' => s("aucun"),
					'capital' => s("Capital apporté par la trésorerie"),
				],
				// Ce que l'État a rendu, versé ou prélevé, par période à la place de `{value}`
				'state' => [
					'credit' => s("La structure est en crédit de TVA. Elle n'en verse pas, on lui en rembourse."),
					'vatRefund' => s("TVA remboursée {value}", ['value' => '{value}']),
					'grants' => s("Subventions encaissées"),
					'taxes' => s("Taxes réglées, {value}", ['value' => '{value}']),
					'vat' => s("TVA versée"),
					'vatNone' => s("aucune en {value}", $year),
				],
				'settled' => [
					'counts' => s("Ce que le montant compte"),
					'excludes' => s("Ce qu'il ne compte pas"),
					'staff' => s("Salaires et cotisations réglés"),
				],
				'wear' => [
					'title' => s("Ce qui s'use"),
					'row' => s("Dotations aux amortissements, {value}", ['value' => '{value}']),
					'note' => s("L'usure du matériel et des bâtiments, {value}, part au résultat sans passer par la trésorerie.", ['value' => '{value}']),
				],
				'staff' => [
					'year' => s("L'exercice compte {value} de salaires et cotisations.", ['value' => '{value}']),
					'due' => s("Un salaire passé sans être payé reste dû aux salariés, jusqu'à ce que le 421 bouge la banque."),
				],
			],
			'stock' => [
				'title' => s("Le stock"),
				'subtitle' => s("Compté au {start} et au {end}. Entre les deux, la comptabilité ne le suit pas.", ['start' => $start, 'end' => $last]),
				'shed' => s("Au hangar"),
				'result' => s("Dans le résultat"),
				'row' => s("Variation de la production stockée (71), {value}", ['value' => '{value}']),
			],
			// La fiche d'un convoi, ce qui passe au résultat sans que la trésorerie bouge, un rang par mois à la place de `{value}`
			'convoys' => [
				'result' => s("Dans le résultat"),
				'68' => [
					'title' => s("L'usure de l'exercice"),
					'subtitle' => s("Les dotations aux amortissements disent ce que le matériel et les bâtiments perdent de leur valeur, sans que la trésorerie bouge."),
					'row' => s("Dotations (68), {value}", ['value' => '{value}']),
				],
				'747' => [
					'title' => s("La quote-part de subvention"),
					'subtitle' => s("La subvention d'investissement passe au résultat au rythme de l'amortissement de ce qu'elle a financé."),
					'row' => s("Quote-part (747), {value}", ['value' => '{value}']),
				],
			],
			'income' => [
				'subtitle' => s("{value} hors taxes inscrits dans le mois.", ['value' => '{value}']),
				'posts' => s("Par poste"),
				'accounts' => s("Produits du mois, par compte"),
			],
			'expense' => [
				'subtitle' => s("{value} hors taxes inscrits dans le mois.", ['value' => '{value}']),
				'posts' => s("Par poste"),
				'accounts' => s("Charges du mois, par compte"),
			],
			// Une classe de charges ou de produits, par son nom et ses deux chiffres
			'post' => s("{name} ({class})", ['name' => '{name}', 'class' => '{class}']),
			'postNumber' => s("Comptes {value}", ['value' => '{value}']),
			'classes' => $this->getClassNames(),
			'result' => [
				'income' => s("Produits"),
				'expense' => s("Charges"),
				'month' => s("Résultat du mois"),
			],
			'year' => [
				'title' => s("L'exercice {value}", $year),
				'income' => s("Produits de l'exercice, hors taxes"),
				'balance' => s("Trésorerie au {value}", $last),
				'expense' => s("Charges de l'exercice, hors taxes"),
				'result' => s("Résultat"),
			],
			'quay' => [
				'families' => s("Par famille"),
				'share' => s("{value}, soit {share} %", ['value' => '{value}', 'share' => '{share}']),
				'settled' => s("Du hors taxes au réglé"),
				'total' => s("Achats et services, hors taxes"),
				'vat' => s("TVA sur ces achats"),
				'other' => s("Autres comptes réglés aux fournisseurs"),
				'sum' => s("Réglé aux fournisseurs, TVA comprise"),
			],
			'family' => [
				'subtitle' => s("{value} hors taxes réglés dans l'exercice, soit {share} % des achats et des services.", ['value' => '{value}', 'share' => '{share}']),
				'months' => s("Mois par mois"),
				'accounts' => s("Les comptes de la famille"),
			],
			'lowest' => [
				'title' => s("La trésorerie au plus bas"),
				'subtitle' => s("Le {value}, le jour de l'exercice où il restait le moins.", \util\DateUi::textual($payload['treasury']['lowest']['date'], \util\DateUi::DAY_MONTH)),
				'day' => s("Ce jour-là"),
				'balance' => s("En banque et en caisse"),
				'around' => s("Autour"),
			],
			'president' => [
				'title' => s("La présidente de la République"),
			],
		];

		if(array_key_exists('closing', $payload)) {

			$closing = \util\DateUi::textual($payload['closing']['date'], \util\DateUi::DAY_MONTH);

			$texts['closing'] = [
				'income' => s("Produit, aux comptes {value}", ['value' => '{value}']),
				'expense' => s("Charge, aux comptes {value}", ['value' => '{value}']),
				'note' => s("Ensemble, les écritures du {date} changent le résultat de {value}.", ['date' => $closing, 'value' => '{value}']),
				'lastDay' => s("Dont {value} passés le {date} sans mouvement d'argent.", ['value' => '{value}', 'date' => $closing]),
				'before' => s("Avant les écritures du {date}, le résultat était de {value}.", ['date' => $closing, 'value' => '{value}']),
				// Le dernier jour, à la place du mois dans un rang de ce qui s'écrit sans argent
				'day' => s("le {value}", $closing),
				// La section de la fiche du résultat qui nomme les classes de la ligne « Autres écritures » de la carte
				'others' => s("Autres écritures du {value}", $closing),
				// Ce que cette section compte, dans son repli et dans son pied
				'classes' => [
					'more' => [
						p("{value} autre classe, {amount}", "{value} autres classes, {amount}", 1, ['value' => '{value}', 'amount' => '{amount}']),
						p("{value} autre classe, {amount}", "{value} autres classes, {amount}", 2, ['value' => '{value}', 'amount' => '{amount}']),
					],
					'count' => s("{value} classes", ['value' => '{value}']),
				],
			];

			$texts['places']['staff']['lastDay'] = s("{value} sont passés le {date}, sans règlement.", ['value' => '{value}', 'date' => $closing]);

			// Les rémunérations du dernier jour inscrites aux comptes courants des associés (`TownLib::getRemunerations()`)
			$texts['remunerations'] = [
				'title' => s("Rémunérations inscrites aux comptes des associés"),
				'note' => s("Créditées aux comptes courants des associés, elles font monter de {value} ce qui leur est dû.", ['value' => '{value}']),
				// Sous le titre de la classe, quand les rémunérations n'en font qu'une part, la note les nomme
				'shared' => s("Les rémunérations des associés, créditées à leurs comptes courants, font monter de {value} ce qui leur est dû.", ['value' => '{value}']),
				'among' => s("Dont rémunérations inscrites aux comptes des associés"),
				'rest' => s("Dont autres salaires et cotisations"),
				'debited' => s("Comptes débités"),
				'credited' => s("Comptes crédités"),
				'staff' => s("{value} sont des rémunérations inscrites le {date} aux comptes courants des associés, sans règlement. Elles pèsent sur le résultat et s'ajoutent à ce qui leur est dû.", ['value' => '{value}', 'date' => $closing]),
				'associates' => s("Rémunérations inscrites le {value}", $closing),
				'associatesNote' => s("Le {date}, {value} de rémunérations s'ajoutent à ce qui leur est dû, sans mouvement d'argent.", ['value' => '{value}', 'date' => $closing]),
			];

		}

		// Sans les fiches d'immobilisation dans la charge, ni leur section ni la remorque ne disent un mot
		if(array_key_exists('assets', $payload)) {

			$texts['assets'] = [
				'title' => s("Immobilisations inscrites, hors taxes"),
				'note' => s("Les investissements nommés le sont au mois de leur inscription en comptabilité, pas de leur règlement."),
				'trailer' => s("La livraison d'un investissement"),
				'arriving' => s("Ce qui arrive"),
			];

		}

		if(array_key_exists('sales', $payload)) {

			$texts['sales'] = [
				'year' => s("Sur l'exercice"),
				'sold' => s("Ventes livrées, hors taxes"),
				'quantity' => s("Quantité"),
				'best' => s("Mois le plus fort, {value}", ['value' => '{value}']),
				'percent' => s("{value} %", ['value' => '{value}']),
				'shares' => [
					'plants' => s("Part des ventes des espèces"),
					'products' => s("Part des ventes des produits"),
				],
				'ranks' => $this->getRanks($payload['sales']),
			];

		}

		return $texts;

	}

	/**
	 * Le rang de chaque ligne de l'étalage parmi toutes celles de son jeu, qu'elles aient une pile ou non.
	 */
	protected function getRanks(array $sales): array {

		$ranks = [];

		foreach(['plants', 'products'] as $set) {

			$count = count($sales[$set]['top']) + $sales[$set]['others']['count'];

			$ranks[$set] = [];

			foreach(array_keys($sales[$set]['top']) as $rank) {
				$ranks[$set][] = match($set) {
					'plants' => p("La seule espèce vendue.", "Au rang {rank} des {value} espèces vendues.", $count, ['rank' => $rank + 1]),
					'products' => p("Le seul produit vendu.", "Au rang {rank} des {value} produits vendus.", $count, ['rank' => $rank + 1]),
				};
			}

		}

		return $ranks;

	}

	/**
	 * Le nom court de chaque classe de charges et de produits, par ses deux chiffres, celui qui tient sur une ligne de la
	 * carte des écritures du dernier jour.
	 */
	protected function getClassNames(): array {

		return [
			'60' => s("Achats"),
			'61' => s("Services extérieurs"),
			'62' => s("Autres services extérieurs"),
			'63' => s("Impôts et taxes"),
			'64' => s("Salaires et cotisations"),
			'65' => s("Autres charges"),
			'66' => s("Charges financières"),
			'67' => s("Charges exceptionnelles"),
			'68' => s("Amortissements et provisions"),
			'69' => s("Impôt sur les bénéfices"),
			'70' => s("Ventes"),
			'71' => s("Variation de stock"),
			'72' => s("Production immobilisée"),
			'74' => s("Subventions"),
			'75' => s("Autres produits"),
			'76' => s("Produits financiers"),
			'77' => s("Produits exceptionnels"),
			'78' => s("Reprises"),
			'79' => s("Transferts de charges"),
		];

	}

}
?>
