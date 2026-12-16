<?php
namespace quotation;

/**
 * Ce que la page de résultats sert : les relevés de prix arrêtés à une date, et de
 * quoi s'y situer.
 *
 * L'agrégation elle-même vit dans ReferenceLib, qui la fige chaque nuit. Ici
 * il n'y a que ce qui dépend du lecteur — ses propres prix, et l'évolution qu'il
 * regarde.
 */
class ResultLib {

	/**
	 * Le mode de production de la ferme, qui sert de valeur par défaut au filtre.
	 *
	 * Deux valeurs seulement, jamais « conventionnel ». Un producteur bio se compare
	 * d'abord à des producteurs bio : lui servir la moyenne tous modes confondus lui
	 * donne un repère qu'il devra corriger de tête à chaque lecture. La conversion
	 * compte comme du bio — même conduite, et le segment serait trop maigre à part —,
	 * comme dans le calcul des arrêtés.
	 *
	 * Tous les autres reçoivent « tous », et c'est le point important : le segment
	 * conventionnel ne publie **rien**. Mesuré le 16/08/2026 sur les 81 888 lignes de
	 * référence de l'année, aucune ne porte `organic = no` — 33 fermes conventionnelles
	 * déclarent, contre 758 en bio, et 33 réparties sur 147 cotations, deux circuits et
	 * une vingtaine de zones n'atteignent jamais les 20 répondants du seuil. Ouvrir sur
	 * ce filtre servait donc une page vide à toute ferme non bio.
	 *
	 * « Tous » n'est pas un pis-aller : c'est le seul segment qui contient toujours le
	 * conventionnel, puisqu'il agrège les deux modes.
	 *
	 * Une ferme qui déclare plusieurs productions prend la plus engagée : c'est le
	 * même arbitrage qu'à l'agrégation, et les deux doivent dire la même chose.
	 */
	public static function getStructureOrganic(\structure\Structure $eStructure): string {

		$cProduction = \structure\Production::model()
			->select(['organic'])
			->whereStructure($eStructure)
			->whereStatus(\structure\Production::ACTIVE)
			->getCollection();

		foreach($cProduction as $eProduction) {

			if(in_array($eProduction['organic'], [\structure\Production::YES, \structure\Production::CONVERSION], TRUE)) {
				return Reference::YES;
			}

		}

		return Reference::ALL;

	}

	/**
	 * Les filtres de l'écran, validés, depuis les paramètres reçus.
	 *
	 * Construits ici et non dans la page : une zone ou un secteur inconnus filent
	 * jusqu'au WHERE, et laisser la vérification à l'appelant suffit à ce que le
	 * prochain écran l'oublie. Le point de passage doit être unique pour que la
	 * règle tienne, quelle que soit la porte d'entrée.
	 */

	/**
	 * Les zones d'une ferme : son pays, et sa région quand elle en a une.
	 *
	 * Ce sont les deux colonnes de prix de l'écran des résultats. La zone ne se
	 * choisit plus dans un menu — comparer ses prix à ceux d'une région où l'on ne
	 * vend pas n'apprend rien —, elle se déduit du code postal.
	 */
	public static function getStructureAreas(\structure\Structure $eStructure): array {

		$eStructure->expects(['legalPostcode', 'legalCountry']);

		$areas = QuotationSetting::getAreas(
			$eStructure['legalCountry']['code'] ?? NULL,
			$eStructure['legalPostcode']
		);

		return [
			'country' => $areas[Reference::COUNTRY] ?? QuotationSetting::COUNTRY_SPLIT,
			// NULL hors de France, et pour une ferme dont le code postal ne dit rien :
			// la seconde colonne disparaît alors plutôt que d'afficher un vide.
			'region' => $areas[Reference::REGION] ?? NULL,
		];

	}

	/**
	 * La région de la seconde colonne de prix.
	 *
	 * Demandée dans l'URL, validée contre les régions ouvertes, et à défaut celle de
	 * la ferme. NULL quand la ferme n'en a pas et que rien n'est demandé : la colonne
	 * disparaît alors.
	 */
	public static function getRegion(?string $requested, ?string $default): ?string {

		if($requested !== NULL and isset(QuotationSetting::getRegions()[$requested])) {
			return $requested;
		}

		return $default;

	}

	public static function getFilters(array $input, string $organicDefault = Reference::ALL, ?string $area = NULL): array {

		$organic = $input['organic'] ?? NULL;
		$sector = $input['sector'] ?? NULL;

		// Lus dans la table plutôt que recopiés : la colonne n'est plus un enum que
		// MySQL contrôle mais une référence, et un identifiant forgé ne doit pas passer.
		// Les filières de Ouvretaferme seulement : les écrans qui portent ce filtre sont
		// les écrans nationaux.
		$sectors = SectorLib::getByCommunity()->getIds();

		$type = $input['type'] ?? NULL;

		return [
			// La zone est imposée par l'appelant quand il la connaît — l'écran des
			// résultats la déduit de la ferme —, et le paramètre d'URL n'a plus cours :
			// il reste lu par les écrans qui n'ont pas de ferme sous la main, le PDF et
			// la page de méthode.
			'area' => QuotationSetting::getArea($area ?? $input['area'] ?? NULL),
			// Trois valeurs explicites, et un défaut qui n'est pas « tous » : sans
			// paramètre dans l'URL, la page s'ouvre sur le mode de production de la ferme.
			// « Tous » reste atteignable, mais il faut le demander.
			'organic' => in_array($organic, [Reference::YES, Reference::NO, Reference::ALL], TRUE) ? $organic : $organicDefault,
			'sector' => in_array((int)$sector, $sectors, TRUE) ? (int)$sector : NULL,
			// Le tableau ne montre qu'un circuit à la fois : un prix TTC et un prix HT
			// côte à côte se comparent malgré eux, alors qu'ils n'ont ni la même
			// assiette ni le même client.
			'type' => ($type === Reference::PRO) ? Reference::PRO : Reference::PRIVATE,
			// Les filières dépliées, celles dont on veut voir les hors-saison. Dans
			// l'URL pour qu'un lien partagé montre ce que son auteur regardait.
			'open' => self::getOpen($input['open'] ?? NULL, $sectors),
			// Deux pas seulement, le mois et l'année : sur un prix agricole, la veille
			// mesure le bruit du calcul — deux arrêtés consécutifs partagent l'essentiel
			// de leurs déclarations — et l'année dit la saison.
			'days' => ((int)($input['days'] ?? 0) === 365) ? 365 : 30,
			// La recherche est bornée : le champ vise à retrouver une cotation dont on
			// connaît le nom, pas à interroger le référentiel.
			'search' => mb_substr(trim((string)($input['search'] ?? '')), 0, 40),
			// « Mes cotations » ne veut rien dire pour qui ne déclare pas : la page
			// écarte le filtre dans ce cas, mais le POST est contournable.
			'mine' => (($input['mine'] ?? NULL) === '1'),
		];

	}

	/**
	 * Écarte les cotations que la recherche ne retient pas.
	 *
	 * Le rapprochement passe par `normalize()`, la même normalisation que le
	 * rattachement automatique : « poivron » retrouve « Poivron de couleur », et
	 * « chataigne » retrouve « Châtaigne ». Une recherche qui échouerait sur un
	 * accent sur cet écran-là serait particulièrement mal venue — la moitié du
	 * référentiel en porte un.
	 *
	 * Le nom de l'espèce compte autant que celui de la cotation : on cherche
	 * « courge » et on veut les six déclinaisons, dont aucune ne s'appelle
	 * « Courge » tout court.
	 */
	/**
	 * Le périmètre « mes réponses » : ce que la structure a déclaré, publié ou non.
	 *
	 * Un produit qui manque de répondants reste listé et reste compté : il dit au
	 * producteur que sa déclaration est bien là et que c'est le panel qui manque.
	 * Il n'a en revanche ni écart, ni position, ni rang — d'où un compteur de
	 * périmètre plus grand que l'effectif des blocs de comparaison, que chacun
	 * nomme explicitement.
	 */
	public static function isOwnPublished(Quotation $eQuotation, string $channel): bool {
		return (($eQuotation['own'.$channel] ?? NULL) !== NULL);
	}

	public static function searchQuotations(\Collection $cQuotation, string $search, bool $mine, string $type): \Collection {

		if($search === '' and $mine === FALSE) {
			return $cQuotation;
		}

		$needle = QuotationLib::normalize($search);
		$channel = ($type === Reference::PRO) ? 'Pro' : 'Private';

		return $cQuotation->find(function(Quotation $eQuotation) use($needle, $mine, $channel) {

			if($mine and self::isOwnPublished($eQuotation, $channel) === FALSE) {
				return FALSE;
			}

			if($needle === '') {
				return TRUE;
			}

			$haystack = QuotationLib::normalize($eQuotation['name']);

			if($eQuotation['plant']->notEmpty()) {
				$haystack .= ' '.QuotationLib::normalize($eQuotation['plant']['name']);
			}

			return str_contains($haystack, $needle);

		});

	}

	/**
	 * Les filières dépliées, lues d'un paramètre séparé par des virgules.
	 */
	private static function getOpen(?string $input, array $sectors): array {

		if($input === NULL or $input === '') {
			return [];
		}

		return array_values(array_intersect(array_map(intval(...), explode(',', $input)), $sectors));

	}

	/**
	 * Trie les cotations d'après le paramètre de tri, en mémoire.
	 *
	 * En PHP et non en SQL : la collection ne vient pas d'une requête mais du
	 * référentiel enrichi des références, et une partie des clés — l'écart du
	 * lecteur à la médiane — n'existe qu'après ce montage.
	 *
	 * Le tri joue **dans** la filière et jamais à travers : comparer la variation
	 * d'un plant à celle d'une tomate n'apprend rien, et fusionner les tableaux
	 * casserait le regroupement qui rend la page parcourable.
	 */

	public static function sortQuotations(\Collection $cQuotation, \Search $search, string $type): \Collection {

		if($search->getSort() === 'deviation' and $cQuotation->notEmpty()) {
			$cQuotation->first()->expects(['deviation']);
		}


		// La variation ne se trie pas quand sa colonne n'est pas rendue : une URL
		// forgée trierait sur un critère invisible, et l'ordre paraîtrait aléatoire.
		// Le prix n'est plus triable : la colonne n'a plus de lien de tri, et un tri
		// posé par une URL forgée classerait les cotations sur un critère que rien à
		// l'écran ne permet de désigner.
		$sorts = ['name', 'deviation', 'structures'];

		if(FEATURE_QUOTATION_VARIATION !== FALSE) {
			$sorts[] = 'evolution';
		}

		$search->validateSort($sorts, '');

		// Search::splitSort() est privée : le suffixe se lit ici, « - » pour décroissant.
		$sort = (string)$search->getSort();
		$descending = str_ends_with($sort, '-');
		$property = rtrim($sort, '+-');

		// L'état neutre rend l'ordre du référentiel — espèce puis nom — qui groupe les
		// déclinaisons d'une même espèce. Ce n'est pas « trié par nom ».
		if(in_array($property, ['evolution', 'deviation', 'structures'], TRUE) === FALSE) {
			return $cQuotation;
		}

		$channel = ($type === Reference::PRO) ? 'Pro' : 'Private';
		$sign = $descending ? -1 : 1;

		return $cQuotation->sort(function(Quotation $a, Quotation $b) use ($property, $channel, $sign) {

			$valueA = self::getSortValue($a, $property, $channel);
			$valueB = self::getSortValue($b, $property, $channel);

			// Une cotation non publiée n'a rien à trier : elle reste en fin de liste,
			// quel que soit le sens, plutôt que de peupler le haut du tableau de vides.
			if($valueA === NULL or $valueB === NULL) {
				return ($valueA === NULL ? 1 : 0) - ($valueB === NULL ? 1 : 0);
			}

			return $sign * ($valueA <=> $valueB);

		});

	}

	private static function getSortValue(Quotation $eQuotation, string $property, string $channel): int|float|NULL {

		$result = $eQuotation['result'.$channel] ?? NULL;

		if($result === NULL) {
			return NULL;
		}

		return match($property) {
			'price' => $result['price'],
			'structures' => $eQuotation['reference']['n'] ?? NULL,
			'evolution' => $eQuotation['evolution'.$channel],
			'deviation' => $eQuotation['deviation'] ?? NULL,
		};

	}

	/**
	 * L'écart du lecteur au prix de référence, en proportion.
	 */
	public static function getDeviation(Quotation $eQuotation, string $channel, string $level = \structure\Member::COUNTRY): ?float {

		$own = $eQuotation['own'.$channel] ?? NULL;

		$property = ($level === \structure\Member::REGION) ? 'resultRegion'.$channel : 'result'.$channel;
		$reference = $eQuotation[$property]['price'] ?? NULL;

		if($own === NULL or $reference === NULL or $reference <= 0) {
			return NULL;
		}

		return ($own - $reference) / $reference;

	}

	public static function addDeviations(\Collection $cQuotation, array $filters): void {

		$channel = (($filters['type'] ?? NULL) === Reference::PRO) ? 'Pro' : 'Private';
		$level = $filters['level'] ?? \structure\Member::COUNTRY;

		$property = ($level === \structure\Member::REGION) ? 'resultRegion'.$channel : 'result'.$channel;

		foreach($cQuotation as $eQuotation) {
			$eQuotation['reference'] = $eQuotation[$property] ?? NULL;
			$eQuotation['deviation'] = self::getDeviation($eQuotation, $channel, $level);
		}

	}

	public static function hasPublishedRegion(\Collection $cQuotation, string $channel): bool {

		foreach($cQuotation as $eQuotation) {

			if(($eQuotation['resultRegion'.$channel] ?? NULL) !== NULL) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Les cotations arrêtées à une date, pour une zone et un secteur.
	 */
	public static function getByDate(string $date, array $filters = [], array $quotationsOwned = []): \Collection {

		return ReferenceLib::getByDate(
			$date,
			$filters['area'] ?? 'FR',
			$filters['sector'] ?? NULL,
			$filters['organic'] ?? Reference::ALL,
			quotationsOwned: $quotationsOwned
		);

	}

	/**
	 * Le dernier relevé posé, l'effectif de ses producteurs et le nombre de ses cotations, pour
	 * l'ardoise de l'accroche des écrans d'entrée (pays, consentement, identité, secteurs).
	 * L'effectif se compte sur la zone dont les résultats montrent les prix, celle de
	 * getStructureAreas() : le chiffre de l'ardoise et les prix ne doivent pas se contredire.
	 */
	public static function getLastReference(\structure\Structure $eStructure): array {

		$date = ReferenceLib::getLastDate();
		$area = self::getStructureAreas($eStructure)['country'];

		return [
			'date' => $date,
			'respondents' => self::getRespondents($date, ['area' => $area]),
			'quotations' => ReferenceLib::countByDate($date),
		];

	}

	/**
	 * Le relevé ouvert à tous, celui de /releves-de-prix et de la page Relevés de prix des outils de la communauté :
	 * la France, toutes filières, bio ou non, au dernier arrêté posé. Rien ne vient de la requête, ce qui borne la
	 * lecture à ce que la page publique montre.
	 *
	 * L'arrêté réellement posé, et non getCurrentDate() qui rend une date théorique inexistante si un cron a manqué.
	 */
	public static function getPublic(): array {

		$date = ReferenceLib::getLastDate();
		$filters = ['area' => 'FR', 'sector' => NULL, 'organic' => Reference::ALL];

		return [
			'date' => $date,
			'filters' => $filters,
			'cSector' => SectorLib::getByCommunity(),
			'cQuotation' => self::getByDate($date, $filters),
			'respondents' => self::getRespondents($date, $filters),
		];

	}

	/**
	 * Le nombre de structures dont un prix compte dans les relevés à cette date.
	 *
	 * Compté sur les structures distinctes et non lu sur la cotation la mieux
	 * fournie : celle-ci ne dit que le meilleur cas, et sous-estime largement la
	 * participation puisqu'aucune structure ne renseigne tout le référentiel.
	 *
	 * **Toutes les sources, pas seulement les saisies.** Une structure dont le tarif
	 * catalogue ou les ventes réelles alimentent un prix publié compte comme celle
	 * qui a répondu au formulaire — c'est ce que le chiffre annonce, et c'est ce que
	 * les lignes du tableau comptent déjà. Les compter différemment donnait un
	 * bandeau à 199 au-dessus d'une ligne à 343.
	 *
	 * Le prévisionnel reste dehors : il ne publie jamais seul, et gonfler l'effectif
	 * avec lui annoncerait une assise que le prix n'a pas.
	 *
	 * Lu sur `Respondent`, posée par l'arrêté avec une ligne par structure, circuit
	 * et zone. Le détail par structure (`ReferenceDaily`) répondait à la même
	 * question mais en parcourant 25 000 lignes par appel, trois fois par page ; la
	 * table des répondants en a 900 par zone et n'est pas purgée, si bien qu'un
	 * arrêté ancien garde son effectif.
	 *
	 * Restreint aux cotations réellement affichées quand la liste est connue : le
	 * chiffre répond de ce que la page montre, filière, recherche et circuit
	 * compris. Chaque ligne porte les cotations de sa structure, l'intersection se
	 * fait ici plutôt qu'en SQL, ce qui épargne une seconde table de liaison pour
	 * un tableau de 900 lignes. Sans liste, cas de l'écran d'attente qui n'a pas de
	 * tableau, il compte tout le monde sur la zone.
	 */
	public static function getRespondents(string $date, array $filters = [], ?array $quotations = NULL): int {

		if($quotations !== NULL and $quotations === []) {
			return 0;
		}

		$area = $filters['area'] ?? QuotationSetting::COUNTRY_SPLIT;
		$organic = $filters['organic'] ?? Reference::ALL;
		$type = $filters['type'] ?? NULL;

		$mRespondent = Respondent::model()
			->whereDate($date)
			->whereLevel(QuotationSetting::getLevel($area))
			->whereArea($area);

		if($type !== NULL) {
			$mRespondent->whereType($type);
		}

		if($organic !== Reference::ALL) {
			$mRespondent->whereOrganic($organic);
		}

		if($quotations === NULL) {

			return $mRespondent
				->select(['structures' => new \Sql('COUNT(DISTINCT structure)', 'int')])
				->get()['structures'] ?? 0;

		}

		$displayed = array_flip($quotations);
		$structures = [];

		foreach($mRespondent->select(['structure', 'quotations'])->getCollection() as $eRespondent) {

			if(array_intersect_key(array_flip($eRespondent['quotations']), $displayed) !== []) {
				$structures[$eRespondent['structure']['id']] = TRUE;
			}

		}

		return count($structures);

	}

	/**
	 * Restreint une requête sur les déclarations aux structures d'une zone.
	 *
	 * La zone se déduit entièrement du code postal (`QuotationSetting::getAreas()`),
	 * elle est donc exprimable en SQL : un département est un préfixe, une région
	 * est la liste de ses départements. Cette liste-là est bornée — treize
	 * départements au plus — là où la liste des structures ne l'est pas.
	 *
	 * `m1.` sur toutes les colonnes de gauche : `quotationSuggestion` et `structure`
	 * partagent `id` et `createdAt`, et une colonne non qualifiée désignerait la
	 * mauvaise table.
	 */
	private static function whereArea(\ModuleModel $mSuggestion, string $area): void {

		// La France entière est la zone par défaut : rien à restreindre, et la
		// jointure elle-même serait du travail pour rien.
		if($area === QuotationSetting::COUNTRY_SPLIT) {
			return;
		}

		$mSuggestion->join(\structure\Structure::model(), 'm1.structure = m2.id');

		// Un pays : la restriction porte sur le pays légal, pas sur le code postal.
		if(in_array($area, QuotationSetting::COUNTRIES, TRUE)) {

			$mSuggestion
				->join(\user\Country::model(), 'm2.legalCountry = m3.id')
				->where('m3.code', $area);

			return;

		}

		// Une région, ou un département nommé directement.
		$departments = QuotationSetting::REGIONS[$area] ?? [$area];

		$mSuggestion->where(
			'LEFT(m2.legalPostcode, '.mb_strlen($departments[0]).') IN ('.implode(', ', array_map(fn($d) => "'".$d."'", $departments)).')'
		);

	}

	/**
	 * Restreint une requête sur les déclarations aux structures d'un mode de production.
	 *
	 * `EXISTS` et non une jointure : une structure porte plusieurs productions, et
	 * une jointure multiplierait ses déclarations autant de fois. Le `COUNT(DISTINCT)`
	 * s'en remettrait, pas un `COUNT(*)` qu'on ajouterait un jour à côté.
	 */
	private static function whereOrganic(\ModuleModel $mSuggestion, string $organic): void {

		if($organic === Reference::ALL) {
			return;
		}

		// Le bio embarque la conversion, comme à l'agrégation.
		$values = ($organic === Reference::YES) ?
			[\structure\Production::YES, \structure\Production::CONVERSION] :
			[\structure\Production::NO];

		$mSuggestion->where(new \structure\ProductionModel()
			->whereStructure(new \Sql('m1.structure'))
			->whereStatus(\structure\Production::ACTIVE)
			->whereOrganic('IN', $values)
			->existsSql());

	}

	/**
	 * Ajoute à chaque cotation l'évolution de sa médiane.
	 *
	 * Comparé **à zone identique**, sinon l'écart dirait le changement
	 * d'échantillon plutôt que celui des prix. Une cotation absente de l'arrêté
	 * précédent ne reçoit rien : mieux vaut pas de comparaison qu'une comparaison
	 * muette sur ce qui lui manque.
	 */
	public static function addEvolution(\Collection $cQuotation, string $date, array $filters = [], int $days = 30): void {

		foreach($cQuotation as $eQuotation) {
			$eQuotation['evolutionPrivate'] = NULL;
			$eQuotation['evolutionPro'] = NULL;
		}

		if($cQuotation->empty()) {
			return;
		}

		$before = new \DateTime($date)->modify('-'.$days.' day')->format('Y-m-d');

		$cReference = Reference::model()
			->select(['quotation', 'type', 'price'])
			->whereDate($before)
			->whereArea($filters['area'] ?? 'FR')
			->whereOrganic($filters['organic'] ?? Reference::ALL)
			->whereQuotation('IN', $cQuotation->getIds())
			->getCollection();

		foreach($cReference as $eReference) {

			$eQuotation = $cQuotation[$eReference['quotation']['id']];
			$channel = ($eReference['type'] === Reference::PRIVATE) ? 'Private' : 'Pro';

			$median = (float)$eReference['price'];
			$after = $eQuotation['result'.$channel];

			if($after === NULL or $median <= 0) {
				continue;
			}

			$eQuotation['evolution'.$channel] = (int)round(100 * ($after['price'] - $median) / $median);

		}

	}

	/**
	 * Pose sur chaque cotation ce que le tableau lit et que l'agrégat ne dit pas :
	 * si elle est hors saison.
	 */
	public static function addTableData(\Collection $cQuotation, string $date): void {

		$month = (int)date('n', strtotime($date));

		foreach($cQuotation as $eQuotation) {
			$eQuotation['offSeason'] = (in_array($month, (array)$eQuotation['seasonMonths'], TRUE) === FALSE);
		}

	}

	/**
	 * Le niveau de confiance qui écrase l'affichage, ou NULL s'il n'y en a pas.
	 *
	 * Un niveau qui domine devient la norme, et la norme ne se signale pas : seuls
	 * les écarts portent une marque. Au national les trois niveaux se partagent
	 * l'écran et chaque marque distingue ; au département tous les panels tombent à
	 * cinq structures, et une marque constante devient un ornement.
	 *
	 * Le seuil vient de la donnée : les zones se séparent en deux paquets, 85 à 99 %
	 * de niveau dominant pour les panels maigres, puis 62 / 61 / 52 % pour
	 * l'Occitanie, la Bretagne et le national. 80 % tombe au milieu du vide.
	 */
	const NORM_SHARE = 0.80;

	public static function getConfidenceNorm(\Collection $cQuotation, string $type): ?int {

		$channel = ($type === Reference::PRO) ? 'Pro' : 'Private';
		$counts = [];
		$total = 0;

		foreach($cQuotation as $eQuotation) {

			$result = $eQuotation['result'.$channel] ?? NULL;
			$level = ($result === NULL) ? NULL : QuotationSetting::getConfidenceLevel($result['confidence'] ?? NULL);

			if($level === NULL) {
				continue;
			}

			$counts[$level] = ($counts[$level] ?? 0) + 1;
			$total++;

		}

		if($total === 0) {
			return NULL;
		}

		arsort($counts);

		$dominant = array_key_first($counts);

		return ($counts[$dominant] / $total >= self::NORM_SHARE) ? $dominant : NULL;

	}

	/**
	 * Le dernier arrêté où chaque cotation était publiée, pour les hors-saison.
	 *
	 * Ce qu'on vient chercher en dépliant, c'est le prix : savoir à combien se
	 * vendait le poireau en mars. Une ligne repliée sans son dernier prix connu ne
	 * sert à rien.
	 *
	 * Une seule requête pour toutes les cotations d'un coup, servie par l'index
	 * (area, level, type, organic, quotation, date) — sans lui elle parcourait le
	 * million de lignes.
	 */
	public static function addLastPublished(\Collection $cQuotation, array $filters, string $date): void {

		if($cQuotation->empty()) {
			return;
		}

		$level = QuotationSetting::getLevel($filters['area'] ?? 'FR');

		$cReference = Reference::model()
			->select(['quotation', 'last' => new \Sql('MAX(date)', 'string')])
			->whereArea($filters['area'] ?? 'FR')
			->whereLevel($level)
			->whereType($filters['type'] ?? Reference::PRIVATE)
			->whereOrganic($filters['organic'] ?? Reference::ALL)
			->whereQuotation('IN', $cQuotation->getIds())
			->whereDate('<=', $date)
			->group(['quotation'])
			->getCollection();

		$lasts = [];

		foreach($cReference as $eReference) {
			$lasts[$eReference['quotation']['id']] = $eReference['last'];
		}

		if($lasts === []) {
			return;
		}

		$cLast = Reference::model()
			->select(['quotation', 'date', 'type', 'structures', 'price', 'productMedian', 'productLow', 'productHigh', 'itemMedian', 'itemLow', 'itemHigh', 'confidence'])
			->whereArea($filters['area'] ?? 'FR')
			->whereLevel($level)
			->whereType($filters['type'] ?? Reference::PRIVATE)
			->whereOrganic($filters['organic'] ?? Reference::ALL)
			->whereQuotation('IN', array_keys($lasts))
			->whereDate('IN', array_values(array_unique($lasts)))
			->getCollection();

		foreach($cLast as $eReference) {

			$quotationId = $eReference['quotation']['id'];

			if(($lasts[$quotationId] ?? NULL) !== $eReference['date']) {
				continue;
			}

			$cQuotation[$quotationId]['last'] = [
				'date' => $eReference['date'],
				'price' => (float)$eReference['price'],
				'n' => $eReference['structures'],
				'confidence' => $eReference['confidence'],
			];

		}

	}

	/**
	 * Les prix de la structure elle-même, pour qu'elle se situe dans la plage.
	 *
	 * Ses prix **en cours de validité**, et non ceux de la date affichée : c'est
	 * ce qu'elle peut corriger aujourd'hui qui l'intéresse, pas ce qu'elle
	 * pratiquait il y a trois jours.
	 */
	/**
	 * Le prix de la région de la ferme, à côté du prix du pays.
	 *
	 * Deux colonnes plutôt qu'un sélecteur de zone : ce qu'un producteur veut savoir,
	 * c'est où il se situe chez lui **et** dans l'ensemble, et les deux chiffres se
	 * lisent ensemble. Une région qui n'atteint pas le seuil de publication n'a pas
	 * de ligne de référence : la cellule reste vide, ce qui est l'information.
	 */
	public static function addRegionPrices(\Collection $cQuotation, ?string $region, string $date, array $filters): void {

		foreach($cQuotation as $eQuotation) {
			$eQuotation['resultRegionPrivate'] = NULL;
			$eQuotation['resultRegionPro'] = NULL;
		}

		if($region === NULL or $cQuotation->empty()) {
			return;
		}

		$cReference = Reference::model()
			->select(['quotation', 'type', 'structures', 'price', 'confidence'])
			->whereDate($date)
			->whereArea($region)
			->whereOrganic($filters['organic'] ?? Reference::ALL)
			->whereQuotation('IN', $cQuotation->getIds())
			->getCollection();

		foreach($cReference as $eReference) {

			$property = ($eReference['type'] === Reference::PRIVATE) ? 'resultRegionPrivate' : 'resultRegionPro';

			$cQuotation[$eReference['quotation']['id']][$property] = [
				'n' => $eReference['structures'],
				'price' => (float)$eReference['price'],
				'confidence' => $eReference['confidence'],
			];

		}

	}

	/**
	 * Un modèle neuf et non le singleton : `fillOwnPrices()` ne l'exécute pas sur une collection
	 * vide, et une condition restée sur le singleton passerait à la requête suivante.
	 */
	private static function whereOpen(\structure\Structure $eStructure, string $date): SuggestionModel {

		return new SuggestionModel()
			->whereStructure($eStructure)
			->whereStartsAt('<=', $date)
			->whereEndsAt('>=', $date);

	}

	/**
	 * Les prix de la structure sur une page du moment. Une cotation en pause garde son prix à la
	 * saisie, pour être reprise, mais ne se compare plus aux arrêtés qu'elle cesse d'alimenter.
	 */
	private static function whereTransmitted(\structure\Structure $eStructure, string $date): SuggestionModel {
		return PauseLib::applyNotPaused(self::whereOpen($eStructure, $date), $date);
	}

	public static function getOwnQuotations(\structure\Structure $eStructure, string $date): array {

		return self::whereTransmitted($eStructure, $date)
			->getColumn('quotation')
			->getIds();

	}

	public static function addOwnPrices(\Collection $cQuotation, \structure\Structure $eStructure, string $date): void {
		self::fillOwnPrices($cQuotation, self::whereTransmitted($eStructure, $date));
	}

	/**
	 * Les prix de la structure face au relevé figé d'une collecte. La pause n'y entre pas : sa
	 * table ne dit que l'état actuel, une pause posée le jour où le cron arrête la date
	 * d'évaluation, après son passage, porte cette date, et une reprise n'y laisse aucune trace.
	 * Elle ne dit donc pas ce que le relevé a retenu.
	 */
	public static function addOwnPricesByCollect(\Collection $cQuotation, \structure\Structure $eStructure, Collect $eCollect): void {
		self::fillOwnPrices($cQuotation, self::whereOpen($eStructure, $eCollect->getValuationDate()));
	}

	private static function fillOwnPrices(\Collection $cQuotation, SuggestionModel $mSuggestion): void {

		foreach($cQuotation as $eQuotation) {
			$eQuotation['ownPrivate'] = NULL;
			$eQuotation['ownPro'] = NULL;
		}

		if($cQuotation->empty()) {
			return;
		}

		$cSuggestion = $mSuggestion
			->select(['quotation', 'type', 'price'])
			->whereQuotation('IN', $cQuotation->getIds())
			->getCollection();

		foreach($cSuggestion as $eSuggestion) {
			$property = ($eSuggestion['type'] === Suggestion::PRIVATE) ? 'ownPrivate' : 'ownPro';
			$cQuotation[$eSuggestion['quotation']['id']][$property] = (float)$eSuggestion['price'];
		}

	}

}
?>
