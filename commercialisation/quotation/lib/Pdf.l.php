<?php
namespace quotation;

/**
 * Ce que le document mensuel a besoin de savoir de la date.
 */
class PdfLib {

	const COMMUNITY = 'community';
	const REGION = 'region';

	// Au-delà, le tableau du relevé d'une collecte ne tient plus dans la largeur d'une page.
	const ZONES_MAX = 4;

	// La valeur du choix de circuit « Les deux » dans le panneau d'une collecte.
	const BOTH = 'both';

	/**
	 * Le dernier arrêté du mois clos.
	 *
	 * Le dernier jour du mois précédent, ramené à un arrêté qui existe : le backfill
	 * garantit le 1er, le 15 et les dimanches, pas le 31. Sans ce repli, le document
	 * d'un mois de trente et un jours serait vide.
	 */
	public static function getClosedDate(): string {

		$last = \Clock::now()->modify('first day of this month')->modify('-1 day')->format('Y-m-d');

		// Jour par jour et non par un ORDER BY sur une plage : `level` n'est dans
		// aucun index, donc trier une plage de dates oblige MySQL à relire chaque
		// ligne pour le tester — 175 à 211 ms mesurées sur 936 000 lignes, que la
		// plage soit bornée ou non. Chaque test isolé est en revanche une recherche
		// exacte sur `date`, et le premier essai aboutit presque toujours.
		//
		// Dix jours suffisent : le backfill garantit le 1er, le 15 et les dimanches.
		// Vérifié sur les 213 arrêtés de l'historique — écart maximal entre deux
		// consécutifs : 7 jours, et les dix-neuf mois terminés ont tous un arrêté
		// dans leurs dix derniers jours.
		//
		// ⚠️ C'est une propriété des **données**, pas un invariant tenu par le code :
		// le plafond protège d'une panne bornée du cron, pas d'une panne de dix
		// jours d'affilée. Passé ce délai, le repli rend la fin de mois telle quelle
		// et le document sort vide plutôt que faux.
		$day = new \DateTime($last);

		for($i = 0; $i < 10; $i++) {

			$date = $day->format('Y-m-d');

			$exists = Reference::model()
				->whereDate($date)
				->whereLevel(Reference::COUNTRY)
				->exists();

			if($exists) {
				return $date;
			}

			$day->modify('-1 day');

		}

		return $last;

	}

	/**
	 * Le document joint à l'e-mail mensuel : vente directe, France entière.
	 *
	 * Construit une fois par envoi et non par destinataire : il ne dépend d'aucune
	 * ferme — ni la zone ni le circuit ne viennent d'elle — et chaque construction
	 * lance un navigateur sans tête.
	 */
	public static function buildNational(string $date): ?string {

		$filters = ResultLib::getFilters(['type' => Reference::PRIVATE], area: QuotationSetting::COUNTRY_SPLIT);

		// Rien de publié, rien à envoyer : le rendu ne se plaint pas d'un arrêté
		// manquant, il produit un document complet dont tous les tableaux sont vides.
		// Sans ce contrôle, une nuit de calcul perdue devient un e-mail vide parti à
		// tous les destinataires.
		$cQuotation = ResultLib::getByDate($date, $filters);
		$cQuotationPublished = $cQuotation->find(fn(Quotation $eQuotation) => $eQuotation['resultPrivate'] !== NULL);

		if($cQuotationPublished->empty()) {
			return NULL;
		}

		return \selling\PdfLib::build(
			'/quotation/pdf?'.http_build_query($filters + ['date' => $date]),
			footer: \financialYear\PdfUi::getFooter()
		);

	}

	/**
	 * Le relevé d'un groupe : ses fermes seules, ou avec les autres fermes de sa région.
	 *
	 * Un circuit, ou les deux quand `$type` est NULL. Jumeau de `buildNational()` : rien de
	 * publié, rien à rendre.
	 *
	 * `$areas` sort de `getRequestedAreas()` : les zones d'une collecte mises en vis-à-vis.
	 */
	public static function buildCommunity(\structure\Structure $eStructureCommunity, string $date, string $scope, ?string $type, Collect $eCollect = new Collect(), array $areas = [], bool $range = FALSE): ?string {

		if($areas === []) {
			$cQuotation = self::getPublished(self::getCommunityQuotations($eStructureCommunity, \structure\CommunityLib::getByStructure($eStructureCommunity), $date, $scope, $eCollect), $type);
		} else {
			$cQuotation = self::getZonesQuotations(self::getCollectZones($eCollect, $areas, $type));
		}

		if($cQuotation->empty()) {
			return NULL;
		}

		$query = [
			'id' => $eStructureCommunity['id'],
			'date' => $date,
			'scope' => $scope,
		];

		if($type === NULL) {
			$query['both'] = 1;
		} else {
			$query['type'] = $type;
		}

		if($eCollect->notEmpty()) {
			$query['collect'] = $eCollect['id'];
		}

		if($areas !== []) {
			$query['areas'] = $areas;
		}

		if($range) {
			$query['range'] = 1;
		}

		return \selling\PdfLib::build(
			'/quotation/pdf:community?'.http_build_query($query),
			footer: \financialYear\PdfUi::getFooter()
		);

	}

	/**
	 * La fourchette sous chaque prix ne se demande qu'en vis-à-vis : une zone seule a déjà sa colonne.
	 */
	public static function getRequestedRange(bool $range, array $areas): bool {

		if($range and count($areas) < 2) {
			throw new \NotExpectedAction('Range needs several areas');
		}

		return $range;

	}

	/**
	 * Les cotations qui publient un prix sur ce circuit, ou sur l'un des deux quand `$type` est NULL.
	 */
	public static function getPublished(\Collection $cQuotation, ?string $type): \Collection {

		return $cQuotation->find(fn(Quotation $eQuotation) => match($type) {
			NULL => ($eQuotation['resultPrivate'] !== NULL or $eQuotation['resultPro'] !== NULL),
			Reference::PRIVATE => ($eQuotation['resultPrivate'] !== NULL),
			Reference::PRO => ($eQuotation['resultPro'] !== NULL),
		});

	}

	/**
	 * Les circuits que publie le relevé d'une collecte, dans la seule portée qu'elle a.
	 *
	 * Une collecte ne vise jamais au-delà de son réseau : la portée régionale, que le relevé du
	 * groupe propose, n'a pas d'équivalent ici.
	 */
	public static function getCollectCircuits(\Collection $cQuotation): array {

		$types = array_values(array_filter(
			[Reference::PRIVATE, Reference::PRO],
			fn(string $type) => self::getPublished($cQuotation, $type)->notEmpty()
		));

		return ($types === []) ? [] : [self::COMMUNITY => $types];

	}

	/**
	 * Les producteurs dont l'arrêté du groupe a lu les prix, sur le circuit demandé ou sur les deux.
	 *
	 * Une ligne de `Respondent` porte une ferme ou une réponse sans compte, jamais les deux :
	 * les deux décomptes s'additionnent sans se recouvrir. Les rattachements du groupe ne
	 * répondent pas à la question, une ferme rattachée pouvant n'avoir donné aucun prix.
	 */
	public static function getCommunityRespondents(\structure\Structure $eStructureCommunity, string $date, ?string $type, string $organic): int {

		$mRespondent = Respondent::model()
			->select(['respondents' => new \Sql('COUNT(DISTINCT structure) + COUNT(DISTINCT response)', 'int')])
			->whereDate($date)
			->whereLevel(Reference::COMMUNITY)
			->whereArea((string)$eStructureCommunity['id']);

		if($type !== NULL) {
			$mRespondent->whereType($type);
		}

		if($organic !== Reference::ALL) {
			$mRespondent->whereOrganic($organic);
		}

		return $mRespondent->get()['respondents'];

	}

	public static function getRequestedType(bool $both, ?string $type): ?string {

		if($both or $type === self::BOTH) {
			return NULL;
		}

		return match($type) {
			Reference::PRO => Reference::PRO,
			default => Reference::PRIVATE,
		};

	}

	/**
	 * Les zones demandées pour le relevé d'une collecte, dans l'ordre du panneau.
	 *
	 * Le seul contrôle de `areas[]`, appelé par l'export, l'aperçu et le rendu signé. Une zone n'est
	 * acceptée que parmi celles que porte le gel de cette collecte, ce qui la borne à son réseau et
	 * à sa variante. Le panneau empêche déjà tous ces refus, l'adresse non.
	 */
	public static function getRequestedAreas(Collect $eCollect, array $areas, ?string $type, string $scope): array {

		if($areas === []) {
			return [];
		}

		if($eCollect->empty() or $scope !== self::COMMUNITY) {
			throw new \NotExpectedAction('Areas need a collect');
		}

		foreach($areas as $area) {

			if(is_string($area) === FALSE) {
				throw new \NotExpectedAction('Area is not a string');
			}

		}

		$areas = array_unique($areas);

		if(count($areas) > self::ZONES_MAX or ($type === NULL and count($areas) > 1)) {
			throw new \NotExpectedAction('Too many areas');
		}

		$available = CollectPriceLib::getAreasByCollect($eCollect);

		foreach($areas as $area) {

			if(in_array($area, $available, TRUE) === FALSE) {
				throw new \NotExpectedAction('Area not in collect');
			}

		}

		return array_values(array_intersect($available, $areas));

	}

	/**
	 * Ce que le relevé d'une collecte met en regard : pour chaque zone, ses cotations publiées sur
	 * ce circuit et ses producteurs. Sans zone demandée, le réseau. `respondents` vaut NULL sur une
	 * collecte que la reprise n'a pas pu compléter : un document qui tait une mesure vaut mieux qu'un
	 * document qui en invente une.
	 */
	public static function getCollectZones(Collect $eCollect, array $areas, ?string $type): array {

		if($areas === []) {
			$areas = [(string)$eCollect['community']['id']];
		}

		$cQuotationByArea = CollectPriceLib::getByCollectAreas($eCollect, $areas);
		$cCollectArea = CollectAreaLib::getByCollect($eCollect);

		$zones = [];

		foreach($areas as $area) {

			$zones[] = [
				'area' => $area,
				'cQuotation' => self::getPublished($cQuotationByArea[$area] ?? new \Collection(), $type),
				'respondents' => self::getRespondents($cCollectArea, $area, $type),
			];

		}

		return $zones;

	}

	/**
	 * Les producteurs d'une zone, sur un circuit ou sur les deux, NULL quand la reprise n'a pas pu
	 * figer la zone.
	 */
	private static function getRespondents(\Collection $cCollectArea, string $area, ?string $type): ?int {

		if($cCollectArea->offsetExists($area) === FALSE) {
			return NULL;
		}

		return $cCollectArea[$area][match($type) {
			NULL => 'respondents',
			Reference::PRIVATE => 'respondentsPrivate',
			Reference::PRO => 'respondentsPro',
		}];

	}

	/**
	 * Les zones que propose l'onglet Résultats d'une collecte, dans l'ordre du panneau : toutes celles
	 * dont le gel porte un prix, sur l'un ou l'autre circuit, chacune avec ses producteurs sur le
	 * circuit lu. Une zone muette sur ce circuit reste proposée : son tableau dit alors qu'aucune
	 * cotation n'y atteint le seuil.
	 *
	 * @return list<array{area: string, respondents: ?int}>
	 */
	public static function getCollectResultZones(Collect $eCollect, string $type): array {

		$cCollectArea = CollectAreaLib::getByCollect($eCollect);

		return array_map(fn(string $area) => [
			'area' => $area,
			'respondents' => self::getRespondents($cCollectArea, $area, $type),
		], CollectPriceLib::getAreasByCollect($eCollect));

	}

	/**
	 * La zone que lit l'onglet Résultats d'une collecte sur un circuit : ses cotations publiées, et
	 * celles que le réseau publie et qu'elle tait, faute de fermes assez nombreuses dans la zone. Le
	 * réseau n'en tait aucune.
	 *
	 * Une zone absente de `$zones` rend le réseau, comme un circuit inconnu rend le premier : `$zones`
	 * sort de `getCollectResultZones()`, donc du gel de cette collecte, ce qui borne l'adresse à son
	 * réseau et à sa variante. Une zone ne charge jamais les extrêmes sans écrêtage : dans une zone de
	 * quelques fermes, chacun désigne l'une d'elles.
	 *
	 * @return array{area: string, cQuotation: \Collection, cQuotationBelow: \Collection}
	 */
	public static function getCollectResultZone(Collect $eCollect, \Collection $cQuotationNetwork, array $zones, ?string $area, string $type): array {

		$network = (string)$eCollect['community']['id'];

		if($area === $network or in_array($area, array_column($zones, 'area'), TRUE) === FALSE) {
			return [
				'area' => $network,
				'cQuotation' => $cQuotationNetwork,
				'cQuotationBelow' => new \Collection(),
			];
		}

		$cQuotation = self::getPublished(CollectPriceLib::getByCollectAreas($eCollect, [$area])[$area] ?? new \Collection(), $type);

		return [
			'area' => $area,
			'cQuotation' => $cQuotation,
			'cQuotationBelow' => $cQuotationNetwork->find(fn(Quotation $eQuotation) => $cQuotation->offsetExists($eQuotation['id']) === FALSE),
		];

	}

	/**
	 * Le tableur d'une collecte, une feuille par circuit que le réseau publie. Chaque feuille porte les
	 * zones qui y publient au moins un prix, dans l'ordre du panneau, chacune avec ses cotations
	 * publiées, et ses lignes sont leur réunion. Seul le réseau porte les extrêmes sans écrêtage,
	 * comme à l'écran (`getCollectResultZone()`).
	 *
	 * @return array<string, array{cQuotation: \Collection, zones: list<array{area: string, cQuotation: \Collection}>}>
	 */
	public static function getCollectSheets(Collect $eCollect): array {

		$network = (string)$eCollect['community']['id'];
		$areas = CollectPriceLib::getAreasByCollect($eCollect);

		$cQuotationNetwork = CollectPriceLib::getByCollect($eCollect, TRUE);
		$cQuotationByArea = CollectPriceLib::getByCollectAreas($eCollect, array_values(array_diff($areas, [$network])));

		$sheets = [];

		foreach(self::getCollectCircuits($cQuotationNetwork)[self::COMMUNITY] ?? [] as $type) {

			$zones = [];

			foreach($areas as $area) {

				$cQuotation = self::getPublished(($area === $network) ? $cQuotationNetwork : ($cQuotationByArea[$area] ?? new \Collection()), $type);

				if($cQuotation->notEmpty()) {
					$zones[] = [
						'area' => $area,
						'cQuotation' => $cQuotation,
					];
				}

			}

			$sheets[$type] = [
				'cQuotation' => self::getZonesQuotations($zones),
				'zones' => $zones,
			];

		}

		return $sheets;

	}

	/**
	 * Toutes les cotations d'une liste de zones, une ligne chacune. Une zone peut publier un prix que
	 * l'autre n'a pas : la liste du document est leur réunion.
	 */
	public static function getZonesQuotations(array $zones): \Collection {

		$cQuotation = new \Collection();

		foreach($zones as $zone) {

			foreach($zone['cQuotation'] as $quotationId => $eQuotation) {
				$cQuotation[$quotationId] = $eQuotation;
			}

		}

		return SuggestionLib::sortByPlant($cQuotation);

	}

	/**
	 * Les zones proposées au téléchargement d'une collecte : le réseau, les régions que le gel porte
	 * et les départements du périmètre. Un département du périmètre sans prix figé reste proposé, et
	 * se présente fermé : le responsable voit qu'il n'y a rien à en tirer, plutôt que de le chercher.
	 */
	public static function getCollectPanelZones(Collect $eCollect): array {

		$areas = CollectPriceLib::getAreasByCollect($eCollect);

		$network = (string)$eCollect['community']['id'];

		$regions = array_values(array_filter($areas, fn(string $area) => QuotationSetting::splitCommunityRegionArea($area) !== NULL));

		$departments = ($eCollect['departments'] === []) ? CollectLib::getDepartments($eCollect['community']) : $eCollect['departments'];

		$departmentsPublished = [];

		foreach(array_diff($areas, $regions, [$network]) as $area) {
			$departmentsPublished[$area] = QuotationSetting::getCollectAreaCode($area);
		}

		$departments = array_values(array_unique(array_merge($departments, array_values($departmentsPublished))));

		sort($departments, SORT_NATURAL);

		return [
			'network' => $network,
			'regions' => $regions,
			'departments' => array_map(fn(string $department) => [
				'area' => QuotationSetting::getCommunityArea($eCollect['community']['id'], $department),
				'code' => $department,
				'published' => in_array($department, $departmentsPublished, TRUE),
			], $departments),
		];

	}

	/**
	 * Les cotations du relevé d'un groupe, dans l'une ou l'autre portée, moins celles qu'il masque.
	 *
	 * La portée régionale lit l'arrêté de la région tel quel : les fermes du groupe qui y sont
	 * installées y comptent déjà, celles d'ailleurs n'y sont pas, et les cotations propres au
	 * groupe n'y ont aucun prix.
	 */
	public static function getCommunityQuotations(\structure\Structure $eStructureCommunity, \structure\Community $eCommunity, string $date, string $scope, Collect $eCollect = new Collect()): \Collection {

		$exclusions = CommunityLib::getExclusions($eStructureCommunity);

		if($scope === self::COMMUNITY) {

			// Le relevé d'une collecte porte les prix de son périmètre, pas ceux du réseau entier :
			// c'est ce que la confirmation d'envoi promet aux fermes, et ce que l'écran de la
			// collecte leur a montré. La portée régionale n'a pas d'équivalent, une collecte ne
			// visant jamais au-delà du réseau.
			if($eCollect->notEmpty()) {
				return CollectPriceLib::getByCollect($eCollect);
			}

			return ReferenceLib::getByCommunity($eStructureCommunity, $date, $exclusions);

		}

		if($scope !== self::REGION or $eCommunity['quotationRegion'] === NULL) {
			throw new \NotExpectedAction('No region for this community');
		}

		return ResultLib::getByDate($date, ['area' => $eCommunity['quotationRegion'], 'organic' => Reference::ALL])
			->find(fn(Quotation $eQuotation) => array_key_exists($eQuotation['id'], $exclusions) === FALSE);

	}

	/**
	 * Le nom du fichier porte la date de l'arrêté, au jour.
	 *
	 * Au jour et non au mois depuis que le téléchargement rend l'arrêté courant :
	 * deux relevés du même mois auraient porté le même nom et se seraient écrasés
	 * dans le dossier de téléchargements. La pièce jointe de l'envoi mensuel suit la
	 * même règle — elle porte l'arrêté qui clôt le mois, autant qu'elle le dise.
	 *
	 * Le tableur d'une collecte porte le même nom que son relevé, à l'extension près.
	 */
	public static function getFilename(string $date, string $suffix = '', string $extension = 'pdf'): string {
		return 'releves-de-prix-'.$date.(($suffix === '') ? '' : '-'.$suffix).'.'.$extension;
	}

	/**
	 * Le relevé d'un groupe porte son adresse, et sa région quand il l'élargit : le document du
	 * groupe et celui de la région ne s'écrasent pas plus que deux arrêtés. Les zones d'une collecte
	 * s'y ajoutent pour la même raison.
	 */
	public static function getCommunityFilename(\structure\Community $eCommunity, string $date, string $scope, string $extension = 'pdf', array $areas = []): string {

		$codes = array_filter(array_map(QuotationSetting::getCollectAreaCode(...), $areas), fn(?string $code) => $code !== NULL);

		return self::getFilename($date, implode('-', array_merge([match($scope) {
			self::COMMUNITY => $eCommunity['fqn'],
			self::REGION => $eCommunity['fqn'].'-'.strtolower($eCommunity['quotationRegion']),
		}], array_map(strtolower(...), $codes))), $extension);

	}

}
?>
