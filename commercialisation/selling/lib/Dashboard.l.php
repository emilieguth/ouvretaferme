<?php
namespace selling;

/**
 * Ce que le package des ventes apporte à l'accueil d'une structure.
 *
 * Cinq blocs et des contributions au poste du haut, tous lisibles par la page de l'accueil : `selling`
 * vit dans la base commune `ouvretaferme`, et aucun ne demande de brancher une base de structure.
 * Seul `selling-top` est lourd, pour le temps de ses agrégats. Le contrat de la paire est écrit dans `base/dashboard/CLAUDE.md` et tenu par
 * `base/dashboard/test/DashboardBlockSentinel.t.php`.
 *
 * Les contributions sont les trois lignes de ce qui attend un geste (`selling-preparing-today`,
 * `selling-preparing`, `selling-late`) et les raccourcis. Aucune n'écrit : leurs boutons mènent à un écran existant.
 *
 * Aucun bloc ne réutilise une fonction de liste du produit, et ce n'est pas un principe mais une
 * mesure. `SaleLib::getNextByStructure()` recule dans le passé pour remplir cinq entrées quand
 * l'avenir en offre moins : juste pour le haut de la liste des ventes, faux sur un accueil, qui
 * proposerait « à livrer » sous un jour passé. Ce qui se partage avec le produit, c'est un critère,
 * jamais une requête : `InvoiceLib::applyAwaitingPayment()` dit ce qu'est une facture qu'il reste à
 * encaisser, et les deux pièces qui en comptent le prennent là, comme les filtres de la liste.
 */
class DashboardLib {

	/**
	 * Les commandes du premier jour de livraison montrées dans la carte, les plus grosses d'abord.
	 * Le plafond s'applique en SQL : une structure porte jusqu'à 74 commandes sur un même jour de
	 * livraison (2592, le 2026-09-21).
	 */
	const int MAX_SALES = 6;

	/**
	 * La fenêtre des livraisons à venir, bornes comprises : aujourd'hui et les sept jours suivants. C'est la
	 * fenêtre par défaut de « Ventes à venir et récoltes » (`viewPlanningSalesDays`), que
	 * `\product\ProductLib::getSoldForComingDays()` compte d'aujourd'hui inclus : les deux blocs, côte à côte dans
	 * « À suivre », finissent le même jour (L116). Une structure qui livre les huit jours fait huit rangs
	 * dans la carte, le jour regardé en tête et les sept autres dessous.
	 *
	 * ⚠️ La requête des jours ne porte pas de `LIMIT` : la fenêtre borne déjà les jours, et un plafond écrit
	 * à côté d'elle a cessé de dire la même chose le 2026-09-29, ce qui faisait perdre le dernier jour sans
	 * un mot.
	 */
	const int DELIVERY_DAYS = 7;

	/**
	 * Depuis combien de jours au plus la livraison d'un brouillon peut être passée pour qu'il compte.
	 *
	 * C'est une règle d'écran avant d'être une borne de requête : un brouillon de dix jours est une vente
	 * qu'on a commencée et pas finie, un brouillon de trois ans est un déchet, et l'accueil n'est pas
	 * l'endroit où on trie les déchets. Sans elle, le bloc affiche pour la plupart des structures un
	 * nombre qui n'a pas bougé depuis des mois et ne bougera pas : au dixième jour il dit ce qu'il disait
	 * au premier, donc il ne dit rien.
	 */
	const int DRAFT_DAYS = 30;

	/** Les jours où une livraison marquée rend une structure attentive à ses retards de livraison (`getLate()`). */
	const int LATE_ACTIVE_DAYS = 30;

	/**
	 * Depuis combien de mois au plus une facture doit avoir été émise pour compter parmi celles qu'il
	 * reste à encaisser.
	 *
	 * Une facture impayée depuis un mois est un règlement qu'on attend, une facture impayée depuis deux
	 * ans est presque toujours un règlement arrivé que personne n'a pointé : la compter fait annoncer à
	 * l'accueil une somme qu'aucune relance ne fera rentrer. Elles pèsent 2 122 des 10 366 factures en
	 * attente du parc, sur 118 structures, et 492 348 € des 2 887 427 € restant dus (mesuré le
	 * 2026-10-11 sur la base de dev, dernière facture au 2026-10-07, structures du décor écartées). La
	 * borne porte sur la date d'émission, la seule que toute facture porte : l'échéance est facultative,
	 * et un exercice remettrait le compte à zéro chaque 1er janvier. Les plus anciennes restent dans la
	 * liste des factures, où elles se pointent.
	 */
	const int UNPAID_MONTHS = 12;

	/**
	 * Les périodes que le menu des factures non réglées propose (L147), `UNPAID_MONTHS` par défaut. Une
	 * autre arrive en `?focus=`, et une valeur qui n'en est pas une revient au défaut.
	 */
	const array UNPAID_PERIODS = [3, 6, 12, 24];

	/**
	 * Le cumul de l'année bouge avec chaque livraison du jour : une heure de cache paie l'agrégat une
	 * fois par heure, et une vente livrée paraît au bilan dans l'heure.
	 */
	const int BILAN_CACHE = 3600;

	/**
	 * Les produits que « Produits les plus vendus » nomme sur chaque période (L143). Le reste se compte
	 * en une ligne, l'analyse des ventes par produit portant la liste entière.
	 */
	const int MAX_TOP = 5;

	/**
	 * Ce qui fait d'une structure une structure qui vend, pour le bilan et les raccourcis des ventes
	 * (L128, piste P2 arbitrée le 2026-10-31) : une vente livrée depuis douze mois, ou à livrer.
	 * `hasSales` ne le dit pas, posé au premier geste et jamais retiré.
	 */
	const int SELLING_MONTHS = 12;

	/** La réponse de `isSelling()`, par structure : chaque pièce des ventes la pose à chaque accueil. */
	private static array $selling = [];

	public static function getBlocks(): array {

		return [
			// Dans « À suivre » depuis L114 : ce qu'il reste à préparer se lit dans la file, et la carte suit
			// ce qui vient.
			'selling-deliveries' => [
				'section' => 'commercialisation',
				'shape' => \dashboard\DashboardSetting::WIDE,
				'feature' => 'hasSales',
				'right' => 'canSelling',
				'max' => self::MAX_SALES
			],
			'selling-unpaid' => [
				'section' => 'commercialisation',
				'feature' => 'hasInvoices',
				'right' => 'canSelling'
			],
			'selling-drafts' => [
				'section' => 'commercialisation',
				'column' => \dashboard\DashboardSetting::TODO,
				'feature' => 'hasSales',
				'right' => 'canSelling'
			],
			// Le bilan des ventes de l'année, dans « Bilan » après ceux de la production. Un bloc et non plus une pièce du poste
			// depuis L161 (décidé le 2026-11-06) : il s'éteint et se déplace comme les autres. Son cache
			// tient une heure, une vente livrée paraît dans l'heure.
			'selling-bilan' => [
				'section' => 'commercialisation',
				'column' => \dashboard\DashboardSetting::REVIEW,
				'feature' => 'hasSales',
				'right' => 'canSelling',
				'accept' => [self::isSelling(...)],
				'cache' => self::BILAN_CACHE
			],
			// Sous « Ventes de l'année » (L143), qu'il suit en tout, la structure qui vend et l'heure de cache.
			// Lourd : il agrège par produit les articles livrés de toute l'année. Rendu dans la page depuis que
			// l'index des articles vendus le lit sans revenir à la table (L207, décidé le 2026-11-18).
			'selling-top' => [
				'section' => 'commercialisation',
				'column' => \dashboard\DashboardSetting::REVIEW,
				'feature' => 'hasSales',
				'right' => 'canSelling',
				'accept' => [self::isSelling(...)],
				'cost' => \dashboard\DashboardSetting::HEAVY,
				'cache' => self::BILAN_CACHE,
				'max' => self::MAX_TOP,
				'position' => 1,
				'views' => [SellingSetting::DASHBOARD_TOP_PRODUCT, SellingSetting::DASHBOARD_TOP_PLANT]
			]
		];

	}

	/**
	 * Les positions rangent la file entre deux lignes de même échéance. Les trois lignes de la file se
	 * lisent à chaque accueil : un geste fait doit les faire descendre.
	 */
	public static function getContributions(): array {

		return [
			// Aujourd'hui sur sa ligne, au-dessus des jours suivants (L153, demandé le 2026-11-02) : les deux
			// se lisent côte à côte sans qu'un jour se confonde avec l'autre.
			'selling-preparing-today' => [
				'slot' => 'queue',
				'section' => 'commercialisation',
				'feature' => 'hasSales',
				'right' => 'canSelling',
				'position' => 9
			],
			'selling-preparing' => [
				'slot' => 'queue',
				'section' => 'commercialisation',
				'feature' => 'hasSales',
				'right' => 'canSelling',
				'position' => 10
			],
			'selling-late' => [
				'slot' => 'queue',
				'section' => 'commercialisation',
				'feature' => 'hasSales',
				'right' => 'canSelling',
				'position' => 15
			],
			// Les raccourcis des ventes (L113), après ceux de la production : ce qui est à préparer
			// aujourd'hui, puis toute la liste. Le premier ne paraît que si le membre le choisit (décidé le
			// 2026-10-31).
			'selling-shortcut-preparing' => [
				'slot' => 'shortcut',
				'icon' => 'box-seam',
				'section' => 'commercialisation',
				'feature' => 'hasSales',
				'right' => 'canSelling',
				'accept' => [self::isSelling(...)],
				'default' => FALSE,
				'position' => 40
			],
			'selling-shortcut-sales' => [
				'slot' => 'shortcut',
				'icon' => 'basket3',
				'section' => 'commercialisation',
				'feature' => 'hasSales',
				'right' => 'canSelling',
				'accept' => [self::isSelling(...)],
				'position' => 50
			]
		];

	}

	/**
	 * Une vente livrée depuis `SELLING_MONTHS` mois, ou à livrer, hors brouillons et annulations. Sur
	 * l'index `(structure, deliveredAt)`, la lecture s'arrête à la première ligne.
	 */
	private static function isSelling(\structure\Structure $eStructure): bool {

		if(array_key_exists($eStructure['id'], self::$selling) === FALSE) {

			self::$selling[$eStructure['id']] = Sale::model()
				->whereStructure($eStructure)
				->whereDeliveredAt('>=', date('Y-m-d', \Clock::shift('-'.self::SELLING_MONTHS.' months')))
				->whereProfile('IN', [Sale::SALE, Sale::MARKET, Sale::PASS])
				->wherePreparationStatus('NOT IN', [Sale::DRAFT, Sale::CANCELED])
				->exists();

		}

		return self::$selling[$eStructure['id']];

	}

	public static function load(string $name, \structure\Structure $eStructure, ?string $focus = NULL): ?array {

		return match($name) {
			'selling-deliveries' => self::getDeliveries($eStructure, $focus),
			'selling-unpaid' => self::getUnpaid($eStructure, $focus),
			'selling-drafts' => self::getDrafts($eStructure),
			'selling-bilan' => self::getBilan($eStructure),
			'selling-top' => self::getTop($eStructure, $focus),
			'selling-preparing-today' => self::getPreparing($eStructure, TRUE),
			'selling-preparing' => self::getPreparing($eStructure, FALSE),
			'selling-late' => self::getLate($eStructure)
		};

	}

	/**
	 * L'écran qui porte la liste que chaque pièce compte, avec le filtre qui la retrouve : un bouton qui
	 * annonce 16 factures échues mène aux 16, jamais aux 743 de la liste entière, sinon le nombre est un
	 * compte que rien ne permet de vérifier et le geste promis demande de refaire à la main le tri que
	 * l'accueil vient de faire.
	 *
	 * Le bloc des factures à encaisser mène à celles qui attendent un règlement depuis la borne qu'il
	 * compte, et non à toutes : il ne compte que celles émises depuis `UNPAID_MONTHS`.
	 *
	 * « Préparer » mène aux ventes confirmées de son jour, par l'état et le préfixe de date que la liste
	 * filtre (L38, A9). Le compte peut s'écarter d'un marché confirmé ce jour-là, que la ligne de
	 * file écarte : 11 jours sur 1 120 dans le parc de dev (du 2026-09-01 au 2026-10-20, mesuré le
	 * 2026-10-12). Le bloc de la facturation garde son filtre `awaiting`, et ses trois lignes le filtre
	 * `reminder`, qu'aucun champ de la liste des factures ne sait montrer, et aucune interface neuve
	 * n'est à écrire dans la vente pour cela. Le bloc et ses lignes y ajoutent leur borne de date, et
	 * les lignes leur file, `none` pour les échues qu'aucune relance ne prend. L'adresse d'une ligne
	 * vient avec sa donnée (`getReminder()`), le socle ne connaissant que celle du bloc.
	 *
	 * « En retard de livraison » mène au filtre `late` de la liste, qui pose le critère de la ligne
	 * (`SaleLib::applyLateDelivery()`) sans sa condition d'affichage.
	 *
	 * `selling-deliveries` mène aux ventes du jour qu'il regarde, et non à sa fenêtre de huit jours, que
	 * la liste ne sait pas filtrer : c'est ce jour que sa carte détaille. La liste y montre aussi les
	 * brouillons, les ventes annulées et celles d'un marché, que le compte de la carte écarte.
	 */
	public static function getUrl(string $name, \structure\Structure $eStructure, ?array $data): string {

		return match($name) {
			// Le bilan de l'année mène à l'analyse de la même année (L126, demandé le 2026-10-31), et à la
			// liste des ventes pour qui n'a pas le droit d'analyser.
			'selling-bilan' => $eStructure->canAnalyzeCommercialisation() ?
				\structure\StructureUi::urlAnalyzeSelling($eStructure, $data['year'], \structure\Member::ITEM) :
				\structure\StructureUi::urlSellingSalesAll($eStructure),
			// Bloc en décalé : son adresse se pose avec l'emplacement, avant toute donnée, puis la route du bloc
			// la refait sur la vue lue. L'année qu'il regarde est toujours celle en cours (`getTop()`).
			'selling-top' => $eStructure->canAnalyzeCommercialisation() ?
				\structure\StructureUi::urlAnalyzeSelling($eStructure, \Clock::year(), \structure\Member::ITEM).self::getTopTab($data) :
				\structure\StructureUi::urlSellingSalesAll($eStructure),
			'selling-deliveries' => \structure\StructureUi::urlSellingSalesAll($eStructure).'?deliveredAt='.$data['day']['date'],
			'selling-preparing-today', 'selling-preparing' => \structure\StructureUi::urlSellingSalesAll($eStructure).'?preparationStatus='.Sale::CONFIRMED.'&deliveredAt='.$data['day'],
			'selling-drafts' => \structure\StructureUi::urlSellingSalesAll($eStructure).'?preparationStatus='.Sale::DRAFT.'&delivered='.self::DRAFT_DAYS,
			'selling-late' => \structure\StructureUi::urlSellingSalesAll($eStructure).'?late=1',
			'selling-unpaid' => \structure\StructureUi::urlSellingInvoices($eStructure).'?awaiting&from='.self::getUnpaidDay($data['months']),
			// Le filtre de la ligne de file, borné au jour même : le raccourci ne dit pas quel jour vient
			// ensuite, il mène à ce qui se prépare aujourd'hui.
			'selling-shortcut-preparing' => \structure\StructureUi::urlSellingSalesAll($eStructure).'?preparationStatus='.Sale::CONFIRMED.'&deliveredAt='.\Clock::date(),
			'selling-shortcut-sales' => \structure\StructureUi::urlSellingSales($eStructure)
		};

	}

	/**
	 * L'onglet de l'analyse des ventes qui détaille la vue du bloc, par produit ou par espèce. Les deux
	 * vues le nomment : sans lui, l'analyse rouvre le dernier onglet que le navigateur a gardé.
	 */
	private static function getTopTab(?array $data): string {

		if($data === NULL) {
			return '';
		}

		return match($data['view']) {
			SellingSetting::DASHBOARD_TOP_PRODUCT => '?tab=analyze-product',
			SellingSetting::DASHBOARD_TOP_PLANT => '?tab=analyze-plant'
		};

	}

	/**
	 * Les jours de livraison à venir, et les plus grosses commandes de celui qu'on regarde.
	 *
	 * Rien à livrer dans la fenêtre rend `NULL`, et le bloc disparaît : « jamais de tuile à zéro » est
	 * une règle de l'écran, et un jour de livraison vide n'est pas une information.
	 *
	 * Les jours partent tous, celui qu'on regarde compris : il ouvre la carte, et les autres la ferment
	 * en rangs, dont chacun désigne le jour dont on lira ensuite les commandes.
	 */
	private static function getDeliveries(\structure\Structure $eStructure, ?string $focus): ?array {

		$days = self::getDeliveryDays($eStructure);

		if($days === []) {
			return NULL;
		}

		$day = self::getFocusDay($days, $focus);
		$markets = self::getDeliveryMarkets($eStructure, $day['date']);
		$sales = self::getDeliverySales($eStructure, $day['date']);

		return [
			'day' => $day,
			'days' => $days,
			'markets' => $markets,
			'sales' => $sales,
			// Le plafond `MAX_SALES` s'applique en SQL : le jour porte souvent plus de commandes que la
			// carte n'en montre, et c'est leur reste qui ferme le tableau sur une dernière ligne.
			'others' => $day['sales'] - count($sales),
			// Les marchés se retranchent aussi. Ils ne sont pas plafonnés, donc tous listés, mais leur
			// montant entre dans le total du jour : oublié ici, il atterrit dans « N autres commandes »,
			// qui reste un nombre crédible et ne signale rien. Un montant HT tombe au centime, mais la
			// différence de flottants laisse un reste (5193,11 moins 5184,91 rend 8,199999999999818), que
			// `TextUi::money()` écrirait « 8,2000 ».
			'othersTurnover' => round($day['turnover'] - array_sum(array_column($sales, 'turnover')) - array_sum(array_column($markets, 'turnover')), 2)
		] + self::getDays();

	}

	/**
	 * Le jour qu'un rang désigne, et le premier de la fenêtre à défaut.
	 *
	 * La chaîne vient de l'URL et ne se croit pas : elle ne vaut que si elle nomme un des jours que la
	 * carte offre, sans quoi le bloc retombe sur son défaut. C'est la seule vérification qu'il y ait à
	 * faire, la donnée rendue étant ensuite lue sur le jour retenu et non sur ce qui a été demandé.
	 */
	private static function getFocusDay(array $days, ?string $focus): array {

		foreach($days as $day) {

			if($day['date'] === $focus) {
				return $day;
			}

		}

		return $days[0];

	}

	/**
	 * ⚠️ Les trois statuts sont ceux d'une commande qui reste à livrer : `delivered` en est exclu, là
	 * où `SaleLib::getNextByStructure()` l'inclut pour compter le chiffre d'affaires d'un jour. Un
	 * accueil qui compterait les livraisons faites afficherait un nombre que le geste de la journée ne
	 * fait jamais descendre.
	 */
	private static function getDeliveryDays(\structure\Structure $eStructure): array {

		$mSale = Sale::model();

		[$from, $to] = self::getDeliveryWindow();

		$cSale = $mSale
			->select([
				'deliveredAt',
				// Un marché se compte à part de la commande : il ne se prépare pas, donc il ne peut pas
				// entrer dans le dénominateur de « x sur y déjà préparées ». Les ventes faites sur un
				// marché portent le profil `sale-market`, absent du filtre de cette requête, donc son
				// montant comme son compte ne sont comptés qu'une fois, par sa seule ligne de marché.
				'sales' => new \Sql('SUM(profile != '.$mSale->format(Sale::MARKET).')', 'int'),
				'markets' => new \Sql('SUM(profile = '.$mSale->format(Sale::MARKET).')', 'int'),
				'prepared' => new \Sql('SUM(preparationStatus = '.$mSale->format(Sale::PREPARED).' AND profile != '.$mSale->format(Sale::MARKET).')', 'int'),
				// `COALESCE` et non un transtypage à la lecture : `SUM()` rend NULL sur un groupe dont
				// toutes les lignes portent NULL, et 5 des 1 049 commandes de la fenêtre n'ont pas de prix.
				'turnover' => new \Sql('COALESCE(SUM(priceExcludingVat), 0)', 'float')
			])
			->whereStructure($eStructure)
			->whereDeliveredAt('BETWEEN', new \Sql($mSale->format($from).' AND '.$mSale->format($to)))
			->wherePreparationStatus('IN', [Sale::CONFIRMED, Sale::SELLING, Sale::PREPARED])
			// La vente d'une livraison d'abonnement se prépare comme une commande
			->whereProfile('IN', [Sale::SALE, Sale::MARKET, Sale::PASS])
			->group('deliveredAt')
			->sort(['deliveredAt' => SORT_ASC])
			->getCollection();

		$days = [];

		foreach($cSale as $eSale) {

			$days[] = [
				'date' => $eSale['deliveredAt'],
				'sales' => $eSale['sales'],
				'markets' => $eSale['markets'],
				'prepared' => $eSale['prepared'],
				'turnover' => $eSale['turnover']
			];

		}

		return $days;

	}

	/**
	 * Les deux jours que l'accueil nomme au lieu de les dater (`\dashboard\DashboardUi::getDate()`),
	 * lus ici parce que l'heure est une donnée : une UI qui lit l'horloge décide de ce qu'elle rend.
	 */
	private static function getDays(): array {

		return [
			'today' => \Clock::date(),
			'tomorrow' => date('Y-m-d', \Clock::shift('+1 DAY'))
		];

	}

	/**
	 * Les deux bornes de la fenêtre des livraisons à venir, prises ici par les deux lectures qui la
	 * parcourent : écrites deux fois, elles cesseraient de dire la même chose sans que rien le signale, et
	 * la ligne de file annoncerait un premier jour à préparer que le bloc ne montre pas.
	 */
	private static function getDeliveryWindow(): array {

		return [
			\Clock::date(),
			date('Y-m-d', \Clock::shift('+ '.self::DELIVERY_DAYS.' days'))
		];

	}

	/**
	 * Les plus grosses commandes du premier jour, avec le nom du client et où elles en sont.
	 *
	 * Le prix passe par `COALESCE` sous son propre nom : le tri, lui, porte sur la colonne, dont les
	 * NULL partent en queue en ordre décroissant, ce qui est la place d'une commande sans montant.
	 *
	 * `preparationStatus` descend parce que la carte annonce « x sur y déjà préparées » : sans lui,
	 * l'écran donne le compte et jamais la ligne, et le lecteur à froid du 2026-09-30 a désigné la
	 * bonne par soustraction entre deux montants.
	 */
	private static function getDeliverySales(\structure\Structure $eStructure, string $date): array {

		$cSale = Sale::model()
			->select([
				'id',
				'items',
				'preparationStatus',
				'turnover' => new \Sql('COALESCE(priceExcludingVat, 0)', 'float'),
				'customer' => ['name']
			])
			->whereStructure($eStructure)
			->whereDeliveredAt($date)
			->wherePreparationStatus('IN', [Sale::CONFIRMED, Sale::SELLING, Sale::PREPARED])
			->whereProfile(Sale::SALE)
			// Le `LIMIT` est la taille de la file du filesort, donc sans départage ce sont `MAX_SALES` et
			// non la requête qui choisissent les six parmi les ex æquo : mesuré, le même jour rend un autre
			// jeu à chaque plafond, et porter la constante de 6 à 8 changerait les commandes montrées.
			->sort(['priceExcludingVat' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection(0, self::MAX_SALES);

		$sales = [];

		foreach($cSale as $eSale) {

			$sales[] = [
				'id' => $eSale['id'],
				'items' => $eSale['items'],
				'preparationStatus' => $eSale['preparationStatus'],
				'turnover' => $eSale['turnover'],
				'customer' => $eSale['customer']->empty() ? NULL : $eSale['customer']['name']
			];

		}

		return $sales;

	}

	/**
	 * Les marchés ouverts du jour, hors du classement des commandes et sans plafond.
	 *
	 * Sans `LIMIT`, parce qu'un marché n'est pas classé : `MAX_SALES` borne les plus grosses commandes,
	 * dont le reste se compte sur une dernière ligne, et un marché qui tomberait dans ce reste y
	 * porterait un montant que la soustraction de `getDeliveries()` ne saurait plus retrancher. Une
	 * structure n'ouvre qu'un ou deux marchés le même jour, le parc n'en porte pas plus.
	 *
	 * ⚠️ Le montant d'un marché n'est pas celui de ses propres lignes : il vaut la somme des ventes
	 * faites sur lui, que `SaleLib::recalculate()` y reporte à chaque vente ajoutée ou retirée. Un marché
	 * ouvert qui n'a encore rien vendu vaut donc 0,00 €, et ce n'est pas une donnée manquante.
	 */
	private static function getDeliveryMarkets(\structure\Structure $eStructure, string $date): array {

		$cSale = Sale::model()
			->select([
				'id',
				'items',
				'preparationStatus',
				'turnover' => new \Sql('COALESCE(priceExcludingVat, 0)', 'float'),
				'customer' => ['name']
			])
			->whereStructure($eStructure)
			->whereDeliveredAt($date)
			->wherePreparationStatus('IN', [Sale::CONFIRMED, Sale::SELLING, Sale::PREPARED])
			->whereProfile(Sale::MARKET)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$markets = [];

		foreach($cSale as $eSale) {

			$markets[] = [
				'id' => $eSale['id'],
				'items' => $eSale['items'],
				'preparationStatus' => $eSale['preparationStatus'],
				'turnover' => $eSale['turnover'],
				'customer' => $eSale['customer']->empty() ? NULL : $eSale['customer']['name']
			];

		}

		return $markets;

	}

	/**
	 * La facturation : ce qui reste à encaisser sur les factures émises depuis `UNPAID_MONTHS` (L76), puis
	 * ce qui en demande un geste, une ligne par geste, chacune avec l'adresse de la liste qui le porte
	 * (`getReminder()`). Ces lignes étaient dans « À faire », et le bloc ne les redisait pas (L70) ;
	 * elles le rejoignent depuis L108 (arbitré le 2026-10-27), la file ne gardant que les commandes.
	 *
	 * Les lignes se rangent de la plus urgente à la moins urgente, les échues qu'aucune relance ne prend,
	 * puis la deuxième relance, puis la première. Une ligne sans facture vaut `NULL`.
	 *
	 * Le menu du bloc change la période (L147), parmi `UNPAID_PERIODS`. Sur la période par défaut, rien à
	 * encaisser rend `NULL`, et le bloc ne paraît pas. Sur une autre, choisie dans ce menu, le bloc reste
	 * avec son zéro : retiré, il emporterait le menu qui ramène à la période d'avant.
	 */
	private static function getUnpaid(\structure\Structure $eStructure, ?string $focus): ?array {

		$months = in_array((int)$focus, self::UNPAID_PERIODS, TRUE) ? (int)$focus : self::UNPAID_MONTHS;

		$mInvoice = Invoice::model();

		InvoiceLib::applyAwaitingPayment($mInvoice);

		$eInvoice = $mInvoice
			->select([
				'invoices' => new \Sql('COUNT(*)', 'int'),
				// Le reste dû et non le montant facturé : sur une facture payée à moitié, la moitié
				// déjà encaissée n'attend plus rien. `paymentAmount` est nullable et ne se remplit
				// qu'à l'arrivée d'un règlement, donc son absence vaut zéro encaissé ; le second
				// `COALESCE` couvre le groupe vide, où `SUM()` rend NULL.
				'amount' => new \Sql('COALESCE(SUM(priceIncludingVat - COALESCE(paymentAmount, 0)), 0)', 'float')
			])
			->whereStructure($eStructure)
			->whereDate('>=', self::getUnpaidDay($months))
			->get();

		if($eInvoice['invoices'] === 0 and $months === self::UNPAID_MONTHS) {
			return NULL;
		}

		$lines = [];

		foreach([Invoice::REMINDER_NONE, Invoice::REMINDER_SECOND, Invoice::REMINDER_FIRST] as $reminder) {
			$lines[$reminder] = self::getReminder($eStructure, $reminder, $months);
		}

		return [
			'invoices' => $eInvoice['invoices'],
			'amount' => $eInvoice['amount'],
			'months' => $months,
			'periods' => self::UNPAID_PERIODS,
			'lines' => $lines
		];

	}

	/**
	 * Le premier jour d'émission d'une facture qui compte encore parmi celles à encaisser.
	 *
	 * L'heure vient de `\Clock`, comme pour `getDraftDay()`, et le jour voyage dans l'adresse de la
	 * liste au lieu d'y être recalculé : le bloc et la liste qu'il ouvre tombent ainsi sur la même borne.
	 */
	private static function getUnpaidDay(int $months): string {
		return date('Y-m-d', \Clock::shift('- '.$months.' months'));

	}

	/**
	 * Les ventes commencées et jamais finies dont la livraison est passée depuis moins de `DRAFT_DAYS`
	 * jours, leur montant déjà saisi, et depuis quand la plus ancienne attend.
	 *
	 * La raison de la borne est écrite sur la constante : elle tient à ce qu'un accueil doit rappeler,
	 * pas à ce qu'une requête coûte. Elle retire 83 % de ce que le bloc afficherait sans elle, 101
	 * brouillons sur 52 structures contre 614 sur 310 (mesuré le 2026-09-29 sur le parc réel,
	 * structures de recette écartées, à la référence du 2026-09-19 où s'arrêtent les données de la base
	 * de dev).
	 *
	 * Aucune borne de l'autre côté : `waitingDays` est négatif quand le brouillon le plus ancien porte
	 * une livraison à venir, ce qui est le cas courant d'une commande en cours de saisie, et c'est une
	 * valeur juste que l'UI ne dit que lorsqu'elle compte une attente.
	 *
	 * Les deux profils sont ceux des autres lectures de la vente : une `sale-market` est la part d'un
	 * client dans une vente de marché, déjà comptée par sa vente `market`, et la compter ici ferait
	 * annoncer un brouillon par client d'un même marché. Mesuré le 2026-09-29 sur le parc réel : 347 des
	 * 961 brouillons, sur 67 structures.
	 *
	 * ⚠️ Le bloc compte donc moins que la liste entière des ventes, et ce qui fait tomber les deux sur le
	 * même nombre est le filtre que `getUrl()` porte, jamais une phrase sous la carte : une légende qui
	 * explique l'interface est le diagnostic d'un défaut de conception, et celle-ci a déjà été écrite une
	 * fois, puis retirée.
	 */
	private static function getDrafts(\structure\Structure $eStructure): ?array {

		$mSale = Sale::model();
		$today = $mSale->format(\Clock::date());

		$eSale = $mSale
			->select([
				'sales' => new \Sql('COUNT(*)', 'int'),
				'turnover' => new \Sql('COALESCE(SUM(priceExcludingVat), 0)', 'float'),
				'oldest' => new \Sql('MIN(deliveredAt)', 'string'),
				'waitingDays' => new \Sql('DATEDIFF('.$today.', MIN(deliveredAt))', 'int')
			])
			->whereStructure($eStructure)
			->wherePreparationStatus(Sale::DRAFT)
			->whereProfile('IN', [Sale::SALE, Sale::MARKET])
			// Strictement après, comme le filtre `delivered` de la liste des ventes, que le pied de carte
			// ouvre : les deux bornes doivent tomber sur le même jour, sinon un brouillon paraît dans la
			// carte et manque dans la liste qu'elle promet.
			->whereDeliveredAt('>', self::getDraftDay())
			->get();

		if($eSale['sales'] === 0) {
			return NULL;
		}

		return [
			'sales' => $eSale['sales'],
			'turnover' => $eSale['turnover'],
			'oldest' => $eSale['oldest'],
			'waitingDays' => $eSale['waitingDays']
		];

	}

	/**
	 * Le jour que la livraison d'un brouillon doit dépasser pour qu'il compte encore.
	 *
	 * L'heure vient de `\Clock`, jamais de `CURDATE()` : un test fige l'horloge, et une borne lue par le
	 * serveur SQL lui échapperait.
	 */
	private static function getDraftDay(): string {
		return date('Y-m-d', \Clock::shift('- '.self::DRAFT_DAYS.' days'));
	}

	/**
	 * Les ventes livrées et leur montant entre deux jours inclus d'une même année, par mois,
	 * `[mois => ['sales' => …, 'turnover' => …]]`, les mois sans livraison absents.
	 *
	 * L'index `(structure, deliveredAt)` borne la lecture par plage ; le groupement se fait sur une
	 * expression, qu'aucun index ne porte.
	 *
	 * Le montant est le chiffre d'affaires de l'écran Analyses (`AnalyzeLib::filterSaleStats()`) : les
	 * profils de la vue du membre, les achats en négatif, et les ventes sans prix hors taxes écartées
	 * (arbitré le 2026-10-05). Le nombre ne compte que les ventes : un membre qui ne regarde que les achats n'en voit
	 * aucune.
	 */
	private static function getMonths(\structure\Structure $eStructure, string $from, string $to): array {

		$cSale = self::filterBetween($eStructure, $from, $to)
			->select([
				'month' => new \Sql('MONTH(deliveredAt)', 'int'),
				'sales' => self::getSalesField(),
				'turnover' => self::getTurnoverField()
			])
			->group(new \Sql('MONTH(deliveredAt)'))
			->getCollection();

		$months = [];

		foreach($cSale as $eSale) {
			$months[$eSale['month']] = [
				'sales' => $eSale['sales'],
				'turnover' => $eSale['turnover']
			];
		}

		return $months;

	}

	/**
	 * Le bilan des ventes de l'année (L126, demandé le 2026-10-31) : le montant livré du 1er janvier à
	 * aujourd'hui inclus, ses barres, une par mois jusqu'au mois en cours (`months`, l'axe du graphique),
	 * et l'écart à la même période de l'an dernier (`getCompared()`). Le grand chiffre est la somme des
	 * barres, donc le mois en cours compte ce qui est déjà livré.
	 *
	 * Un mois passé sans vente garde sa barre, à zéro, tant que l'année en a : un mois d'hiver sans
	 * marché ne retire pas l'activité de l'accueil. Sans aucune vente depuis le 1er janvier, `NULL` :
	 * l'accueil n'a alors pas de bande de bilan.
	 */
	private static function getBilan(\structure\Structure $eStructure): ?array {

		$today = \Clock::date();
		$year = \Clock::year();
		$month = (int)substr($today, 5, 2);

		$found = self::getMonths($eStructure, $year.'-01-01', $today);

		$months = [];

		for($i = 1; $i <= $month; $i++) {
			$months[$i] = array_key_exists($i, $found) ? $found[$i] : ['sales' => 0, 'turnover' => 0.0];
		}

		if(array_sum(array_column($months, 'sales')) <= 0) {
			return NULL;
		}

		$bars = array_column($months, 'turnover');
		$now = array_sum($bars);
		$compared = self::getCompared($eStructure, $today);

		return [
			'year' => $year,
			'months' => array_keys($months),
			'turnover' => [
				'now' => $now,
				'variation' => ($compared === NULL) ? NULL : \dashboard\DashboardLib::getVariation($now, $compared['turnover']),
				'bars' => $bars
			]
		];

	}

	/**
	 * Les produits les plus vendus de l'année et du mois en cours (L143), du plus gros montant hors
	 * taxes au plus petit, `MAX_TOP` par période, et combien d'autres produits la période a vendus.
	 *
	 * Un produit est celui que l'analyse des ventes par produit range (`AnalyzeLib::getStructureProducts()`) :
	 * une famille et ses déclinaisons font une ligne, une ligne par unité, sur les mêmes ventes livrées
	 * et le même montant. Le bloc et l'écran où il mène disent donc les mêmes chiffres.
	 *
	 * Le menu du bloc passe à la vue par espèce (L147, `SellingSetting::DASHBOARD_TOP_PLANT` en
	 * `$focus`, que le socle tire de la vue gardée du membre depuis L151), rangée comme l'analyse des
	 * ventes par espèce (`AnalyzeLib::getPlants()`).
	 *
	 * Sans aucun produit vendu dans l'année, `NULL`. Un mois sans vente garde sa diapositive vide, le
	 * mois de janvier commençant toujours ainsi.
	 */
	private static function getTop(\structure\Structure $eStructure, ?string $focus): ?array {

		$view = ($focus === SellingSetting::DASHBOARD_TOP_PLANT) ? SellingSetting::DASHBOARD_TOP_PLANT : SellingSetting::DASHBOARD_TOP_PRODUCT;

		$year = \Clock::year();
		$month = (int)substr(\Clock::date(), 5, 2);

		$from = $year.'-'.sprintf('%02d', $month).'-01';
		$to = date('Y-m-t', strtotime($from));

		if($view === SellingSetting::DASHBOARD_TOP_PLANT) {
			[$yearTop, $monthTop] = self::getTopPlants($eStructure, $year, $from, $to);
		} else {
			[$yearTop, $monthTop] = self::getTopProducts($eStructure, $year, $from, $to);
		}

		// La vue par espèce ne compte que les produits rattachés à une espèce : elle peut être vide
		// quand la vue par produit ne l'est pas, et le bloc reste alors pour qu'on revienne à celle-ci.
		if($yearTop['products'] === [] and $view === SellingSetting::DASHBOARD_TOP_PRODUCT) {
			return NULL;
		}

		return [
			'year' => $year,
			'month' => $month,
			'view' => $view,
			'periods' => [
				'year' => $yearTop,
				'month' => $monthTop
			]
		];

	}

	/**
	 * Les produits de l'année et ceux du mois, chacun avec le compte de ceux qui passent `MAX_TOP`, en une
	 * seule lecture des articles de l'année, qui contient le mois. Une famille et une unité font un
	 * groupe, et un groupe est du mois quand l'un de ses articles y est livré.
	 */
	private static function getTopProducts(\structure\Structure $eStructure, int $year, string $from, string $to): array {

		$mItem = self::filterTop($eStructure, $year.'-01-01', $year.'-12-31');
		$inMonth = self::getTopInMonth($mItem, $from, $to);

		$cItem = $mItem
			->select([
				'productVariantOf' => ['name', 'vignette', 'profile'],
				'unit' => ['short'],
				'quantity' => new \Sql('SUM(IF(packaging IS NULL, 1, packaging) * m1.number)', 'float'),
				'turnover' => new \Sql(AnalyzeLib::getNetTurnoverSum(), 'float'),
				'monthItems' => new \Sql('SUM('.$inMonth.')', 'int'),
				'monthQuantity' => new \Sql('SUM(IF('.$inMonth.', IF(packaging IS NULL, 1, packaging) * m1.number, 0))', 'float'),
				'monthTurnover' => new \Sql('ROUND(SUM(IF('.$inMonth.', '.AnalyzeLib::getNetTurnoverString().', 0)), 2)', 'float')
			])
			->group(['productVariantOf', 'unit'])
			->sort(new \Sql('turnover DESC'))
			->getCollection();

		$yearProducts = [];
		$monthProducts = [];

		foreach($cItem as $eItem) {

			$eProduct = $eItem['productVariantOf'];

			// Le produit et l'unité voyagent en tableaux, `load()` ne rendant ni `Element` ni `Collection`.
			$product = [
				'product' => ['id' => $eProduct['id'], 'name' => $eProduct['name'], 'vignette' => $eProduct['vignette'], 'profile' => $eProduct['profile']],
				'plant' => NULL,
				'unit' => $eItem['unit']->empty() ? NULL : ['id' => $eItem['unit']['id'], 'short' => $eItem['unit']['short']]
			];

			$yearProducts[] = $product + [
				'quantity' => $eItem['quantity'],
				'turnover' => $eItem['turnover']
			];

			if($eItem['monthItems'] > 0) {
				$monthProducts[] = $product + [
					'quantity' => $eItem['monthQuantity'],
					'turnover' => $eItem['monthTurnover']
				];
			}

		}

		// L'année est rangée par la requête, le mois sur ses propres montants.
		usort($monthProducts, fn(array $first, array $second) => $second['turnover'] <=> $first['turnover']);

		return [
			self::getTopPeriod($yearProducts),
			self::getTopPeriod($monthProducts)
		];

	}

	/**
	 * Les espèces de l'année et celles du mois, comme l'analyse des ventes par espèce les range
	 * (`AnalyzeLib::getPlants()`), en une seule lecture des articles de l'année : le montant de l'espèce
	 * additionne toutes ses unités, et la quantité dite dessous est celle de l'unité qui y pèse le plus.
	 * Toutes les lignes espèce et unité sont lues avant de couper à `MAX_TOP`, la coupe portant sur
	 * l'espèce et non sur la ligne.
	 */
	private static function getTopPlants(\structure\Structure $eStructure, int $year, string $from, string $to): array {

		$mItem = self::filterTop($eStructure, $year.'-01-01', $year.'-12-31', join: TRUE);
		$inMonth = self::getTopInMonth($mItem, $from, $to);

		$cItem = $mItem
			->select([
				'unit' => ['short'],
				'quantity' => new \Sql('SUM(IF(m1.packaging IS NULL, 1, m1.packaging) * m1.number)', 'float'),
				'turnover' => AnalyzeLib::getNetTurnoverField(),
				'monthItems' => new \Sql('SUM('.$inMonth.')', 'int'),
				'monthQuantity' => new \Sql('SUM(IF('.$inMonth.', IF(m1.packaging IS NULL, 1, m1.packaging) * m1.number, 0))', 'float'),
				'monthTurnover' => new \Sql('ROUND(SUM(IF('.$inMonth.', '.AnalyzeLib::getNetTurnoverString().', 0)), 2)', 'float')
			])
			->join(\product\Product::model()
				->select([
					'plant' => ['name', 'fqn', 'vignette']
				]), 'm1.product = m2.id')
			->where('m2.plant', '!=', NULL)
			->group(new \Sql('m2_plant, m1_unit'))
			->getCollection();

		$lines = ['year' => [], 'month' => []];

		foreach($cItem as $eItem) {

			$ePlant = $eItem['plant'];

			$line = [
				'product' => NULL,
				'plant' => ['id' => $ePlant['id'], 'name' => $ePlant['name'], 'fqn' => $ePlant['fqn'], 'vignette' => $ePlant['vignette']],
				'unit' => $eItem['unit']->empty() ? NULL : ['id' => $eItem['unit']['id'], 'short' => $eItem['unit']['short']]
			];

			$lines['year'][] = $line + [
				'quantity' => $eItem['quantity'],
				'turnover' => $eItem['turnover']
			];

			if($eItem['monthItems'] > 0) {
				$lines['month'][] = $line + [
					'quantity' => $eItem['monthQuantity'],
					'turnover' => $eItem['monthTurnover']
				];
			}

		}

		$periods = [];

		foreach(['year', 'month'] as $period) {

			$periodLines = $lines[$period];
			usort($periodLines, fn(array $first, array $second) => $second['turnover'] <=> $first['turnover']);

			$plants = [];

			foreach($periodLines as $line) {

				$plantId = $line['plant']['id'];

				// La première ligne d'une espèce est celle qui y pèse le plus : elle donne la quantité.
				if(array_key_exists($plantId, $plants)) {
					$plants[$plantId]['turnover'] += $line['turnover'];
				} else {
					$plants[$plantId] = $line;
				}

			}

			usort($plants, fn(array $first, array $second) => $second['turnover'] <=> $first['turnover']);

			$periods[] = self::getTopPeriod($plants);

		}

		return $periods;

	}

	/** Les `MAX_TOP` premiers d'une liste déjà rangée, et le compte de ceux qui les suivent. */
	private static function getTopPeriod(array $products): array {

		return [
			'products' => array_slice($products, 0, self::MAX_TOP),
			'others' => max(count($products) - self::MAX_TOP, 0)
		];

	}

	/** La condition qui dit qu'un article de l'année est livré dans le mois. */
	private static function getTopInMonth(ItemModel $mItem, string $from, string $to): string {
		return 'm1.deliveredAt BETWEEN '.$mItem->format($from).' AND '.$mItem->format($to);
	}

	/**
	 * Les articles que l'analyse des ventes par produit compte, sur une plage de livraison : ceux d'une
	 * vente livrée et prise dans les statistiques (`filterItemStats()`), selon la vue des compositions du
	 * membre (`filterItemComposition()`).
	 *
	 * Un model neuf : les filtres de l'analyse s'écrivent sur le model qu'on leur donne, et le singleton
	 * les garderait pour la requête suivante.
	 */
	private static function filterTop(\structure\Structure $eStructure, string $from, string $to, bool $join = FALSE): ItemModel {

		$mItem = new ItemModel();

		AnalyzeLib::filterItemStats($eStructure, $join, $mItem);
		AnalyzeLib::filterItemComposition($eStructure, $mItem);

		return $mItem
			->whereDeliveredAt('BETWEEN', new \Sql($mItem->format($from).' AND '.$mItem->format($to)))
			->whereProductVariantOf('!=', NULL)
			->where('m1.number != 0');

	}

	/**
	 * Les ventes et leur montant du 1er janvier de l'an dernier au même jour qu'aujourd'hui, ou `NULL`
	 * quand la première livraison ne permet pas la comparaison (`DashboardLib::isComparable()`).
	 */
	private static function getCompared(\structure\Structure $eStructure, string $today): ?array {

		$to = \dashboard\DashboardLib::getSameDayLastYear($today);
		$from = substr($to, 0, 4).'-01-01';

		if(\dashboard\DashboardLib::isComparable(self::getFirstDeliveredAt($eStructure), (int)substr($today, 0, 4)) === FALSE) {
			return NULL;
		}

		return self::getTotals($eStructure, $from, $to);

	}

	/** Les ventes et leur montant entre deux dates incluses, selon la définition de `getMonths()`. */
	private static function getTotals(\structure\Structure $eStructure, string $from, string $to): array {

		$eSale = self::filterBetween($eStructure, $from, $to)
			->select([
				'sales' => self::getSalesField(),
				'turnover' => self::getTurnoverField()
			])
			->get();

		return [
			'sales' => $eSale['sales'],
			'turnover' => $eSale['turnover']
		];

	}

	/**
	 * La première livraison que la définition officielle compte, ou `NULL` si la structure n'a rien livré.
	 * Le model se passe à `filterSaleStats()` pour la raison écrite sur `filterBetween()`.
	 */
	private static function getFirstDeliveredAt(\structure\Structure $eStructure): ?string {

		$mSale = Sale::model();

		AnalyzeLib::filterSaleStats($eStructure, $mSale);

		return $mSale
			->select(['first' => new \Sql('MIN(deliveredAt)')])
			->get()['first'];

	}

	/**
	 * La définition officielle posée sur le model, bornée à une plage de livraison.
	 *
	 * ⚠️ `filterSaleStats()` écrit ses conditions sur le singleton `Sale::model()` : la requête qui suit
	 * doit partir du même, sans quoi elles ne s'appliquent pas et restent posées pour la suivante.
	 */
	private static function filterBetween(\structure\Structure $eStructure, string $from, string $to): SaleModel {

		$mSale = Sale::model();

		AnalyzeLib::filterSaleStats($eStructure, $mSale);

		return $mSale->whereDeliveredAt('BETWEEN', new \Sql($mSale->format($from).' AND '.$mSale->format($to)));

	}

	/**
	 * Un agrégat sans groupement rend une ligne même quand rien ne correspond, et `SUM()` y vaut `NULL` :
	 * le zéro se pose en SQL.
	 *
	 * Une caisse se compte par ses ventes : `filterSaleStats()` garde sa seule ligne de marché, et non
	 * les ventes qu'elle réunit, que `marketSales` compte (`MarketLib`, au recalcul de la caisse).
	 */
	private static function getSalesField(): \Sql {
		return new \Sql('COALESCE(SUM(IF(m1.profile = "'.Sale::MARKET.'", COALESCE(m1.marketSales, 0), m1.profile != "'.Sale::PURCHASE.'")), 0)', 'int');
	}

	private static function getTurnoverField(): \Sql {
		return new \Sql('COALESCE('.AnalyzeLib::getTurnoverSum().', 0)', 'float');
	}

	/**
	 * Une commande à préparer, en condition SQL pour servir de filtre aux deux lignes de `getPreparing()`.
	 *
	 * Un marché ne se prépare pas, et `selling` est justement l'état d'un marché ouvert : compté, il
	 * faisait annoncer une commande à préparer que la carte des livraisons ne montre pas sur sa ligne de
	 * préparation. Un avoir non plus ne se prépare pas, et son montant négatif minorait ce qui reste à
	 * faire. Le critère est celui de `Sale::isCreditNote()`, le signe du montant. Le `COALESCE` n'est pas
	 * une précaution : la colonne est nullable et une commande sans prix reste à préparer, là où
	 * `priceExcludingVat >= 0` l'écarterait avec les avoirs.
	 */
	private static function getPreparingCondition(SaleModel $mSale): string {
		return 'profile = '.$mSale->format(Sale::SALE).' AND preparationStatus IN ('.$mSale->format(Sale::CONFIRMED).', '.$mSale->format(Sale::SELLING).') AND COALESCE(priceExcludingVat, 0) >= 0';
	}

	/**
	 * Ce qu'il reste à préparer pour aujourd'hui (`$today`), ou pour le prochain jour de livraison de la
	 * fenêtre à partir du lendemain, à l'échéance de ce jour : la file range alors les commandes du jour
	 * avant tout ce qui attend sans date. Les deux lignes se partagent la fenêtre sans se recouvrir, et
	 * aucune commande ne se compte deux fois dans la file.
	 *
	 * Une commande `prepared` n'attend plus rien. Sur la ligne des jours suivants, un jour dont tout est
	 * préparé laisse la place au suivant ; sur celle du jour, rien à préparer rend `NULL`, et la ligne
	 * n'existe pas.
	 *
	 * ⚠️ C'est bien une seconde lecture de `sellingSale` sur la même fenêtre que `getDeliveryDays()`, et
	 * elle ne se dérive pas de celle-là : le `turnover` du bloc somme aussi les commandes déjà préparées,
	 * donc la déduire demanderait d'ajouter à la requête du bloc une colonne qu'il n'affiche jamais, et de
	 * réécrire « pas encore préparée » en `sales - prepared` côté PHP. Seule la fenêtre leur est commune,
	 * et elle vient d'un seul endroit (`getDeliveryWindow()`). La garder
	 * coûte un balayage de plage sur `(structure, deliveredAt)` : 0,59 ms sur la structure la plus
	 * fournie du parc (2592, 74 commandes sur un même jour), mesuré le 2026-09-29.
	 */
	private static function getPreparing(\structure\Structure $eStructure, bool $today): ?array {

		$mSale = Sale::model();

		if($today) {
			$from = \Clock::date();
			$to = \Clock::date();
		} else {
			[, $to] = self::getDeliveryWindow();
			$from = date('Y-m-d', \Clock::shift('+1 DAY'));
		}

		$cSale = $mSale
			->select([
				'deliveredAt',
				'sales' => new \Sql('COUNT(*)', 'int'),
				'turnover' => new \Sql('COALESCE(SUM(priceExcludingVat), 0)', 'float')
			])
			->whereStructure($eStructure)
			->whereDeliveredAt('BETWEEN', new \Sql($mSale->format($from).' AND '.$mSale->format($to)))
			->where(self::getPreparingCondition($mSale))
			->group('deliveredAt')
			->sort(['deliveredAt' => SORT_ASC])
			->getCollection(0, 1);

		if($cSale->empty()) {
			return NULL;
		}

		$eSale = $cSale->first();

		return [
			'sales' => $eSale['sales'],
			'turnover' => $eSale['turnover'],
			'day' => $eSale['deliveredAt'],
			'dueAt' => $eSale['deliveredAt'],
			'waitingDays' => NULL
		] + self::getDays();

	}

	/**
	 * Les commandes en retard de livraison (L67, B8), au critère de `SaleLib::applyLateDelivery()`, leur
	 * montant et depuis quand la plus ancienne attend.
	 *
	 * La ligne ne paraît qu'à une structure qui a marqué au moins une livraison dans les `LATE_ACTIVE_DAYS`
	 * derniers jours : une structure qui ne marque jamais ses livraisons porterait la ligne tous les jours,
	 * pour des commandes déjà remises. Avec les deux bornes, 136 à 231 des quelque 1 000 structures qui
	 * vendent la verraient un jour donné, du 7 au 14 octobre (mesuré le 2026-10-19, base de dev figée au
	 * 2026-10-14) ; sans la seconde, 328 le 14. La condition ne lit aucune ligne de la requête : son
	 * `EXISTS` n'est pas corrélé, et la requête reste une.
	 */
	private static function getLate(\structure\Structure $eStructure): ?array {

		$mSale = Sale::model();
		$today = $mSale->format(\Clock::date());

		SaleLib::applyLateDelivery($mSale);

		$mSaleDelivered = new SaleModel()
			->whereStructure($eStructure)
			->whereProfile(Sale::SALE)
			->wherePreparationStatus(Sale::DELIVERED)
			->whereDeliveredAt('BETWEEN', new \Sql($mSale->format(date('Y-m-d', \Clock::shift('- '.self::LATE_ACTIVE_DAYS.' days'))).' AND '.$mSale->format(date('Y-m-d', \Clock::shift('- 1 day')))));

		$eSale = $mSale
			->select([
				'sales' => new \Sql('COUNT(*)', 'int'),
				'turnover' => new \Sql('COALESCE(SUM(priceExcludingVat), 0)', 'float'),
				'dueAt' => new \Sql('MIN(deliveredAt)', 'string'),
				'waitingDays' => new \Sql('DATEDIFF('.$today.', MIN(deliveredAt))', 'int')
			])
			->whereStructure($eStructure)
			->where($mSaleDelivered->existsSql())
			->get();

		if($eSale['sales'] === 0) {
			return NULL;
		}

		return [
			'sales' => $eSale['sales'],
			'turnover' => $eSale['turnover'],
			'dueAt' => $eSale['dueAt'],
			'waitingDays' => $eSale['waitingDays']
		];

	}

	/**
	 * Les factures qui attendent une relance, la première ou la deuxième selon la ligne
	 * (`InvoiceLib::applyReminder()`, le critère de la liste et de l'action groupée), ou, sous
	 * `REMINDER_NONE`, les échues qu'aucune relance ne prend et qui attendent un geste à la main
	 * (`InvoiceLib::applyUnreminded()`), depuis quand la plus ancienne est échue, et combien ont déjà reçu leur
	 * deuxième relance, ce qui teinte la ligne du danger comme la liste teinte la facture (`InvoiceUi::getLateTone()`).
	 * Une facture émise avant `UNPAID_MONTHS` n'y est pas :
	 * la ligne proposerait de relancer ce que le restant dû du bloc écarte comme probablement réglé,
	 * et le bouton porte la même borne pour que la liste rende le nombre annoncé.
	 */
	private static function getReminder(\structure\Structure $eStructure, string $reminder, int $months): ?array {

		$eConfiguration = $eStructure->conf(Configuration::class);

		// Sans délai réglé, aucune facture ne peut attendre sa deuxième relance : la réponse est connue sans la base.
		if(
			$reminder === Invoice::REMINDER_SECOND and
			$eConfiguration['invoiceSecondReminderDays'] === NULL
		) {
			return NULL;
		}

		$mInvoice = Invoice::model();

		match($reminder) {
			Invoice::REMINDER_NONE => InvoiceLib::applyUnreminded($mInvoice, $eConfiguration),
			Invoice::REMINDER_FIRST, Invoice::REMINDER_SECOND => InvoiceLib::applyReminder($mInvoice, $eConfiguration, $reminder)
		};

		$eInvoice = $mInvoice
			->select([
				'invoices' => new \Sql('COUNT(*)', 'int'),
				'amount' => new \Sql('COALESCE(SUM(priceIncludingVat - COALESCE(paymentAmount, 0)), 0)', 'float'),
				'dueAt' => new \Sql('MIN(dueDate)', 'string'),
				'waitingDays' => new \Sql('DATEDIFF('.$mInvoice->format(\Clock::date()).', MIN(dueDate))', 'int'),
				'secondReminded' => new \Sql('COALESCE(SUM(secondRemindedAt IS NOT NULL), 0)', 'int')
			])
			->whereStructure($eStructure)
			->whereDate('>=', self::getUnpaidDay($months))
			->get();

		if($eInvoice['invoices'] === 0) {
			return NULL;
		}

		return [
			'invoices' => $eInvoice['invoices'],
			'amount' => $eInvoice['amount'],
			'dueAt' => $eInvoice['dueAt'],
			'waitingDays' => $eInvoice['waitingDays'],
			'secondReminded' => $eInvoice['secondReminded'],
			'url' => \structure\StructureUi::urlSellingInvoices($eStructure).'?reminder='.$reminder.'&from='.self::getUnpaidDay($months)
		];

	}

}
?>