<?php
namespace quotation;

/**
 * Les relevés de prix de référence, arrêtés chaque jour.
 *
 * Un prix saisi vaut `QuotationSetting::VALIDITY_MONTHS` mois. À tout instant, les
 * relevés de prix sont donc l'ensemble des prix dont l'intervalle de validité couvre le jour — pas ceux
 * d'un mois calendaire. Le cron quotidien fige cet état dans `Reference`, et
 * c'est lui que les écrans lisent.
 *
 * Deux raisons de figer plutôt que de recalculer à la demande :
 *
 *   - **une référence parue ne change plus.** Un producteur qui corrige son prix
 *     aujourd'hui ne doit pas réécrire la cotation d'il y a trois semaines, sur
 *     laquelle d'autres se sont peut-être appuyés.
 *   - le coût : la courbe d'évolution d'une cotation sur un an, c'est 365 points
 *     à lire, contre 365 agrégations sur la table des prix.
 *
 * ⚠️ Les trois niveaux — département, région, France — sont chacun calculés
 * **depuis les prix bruts**, jamais sommés depuis l'étage inférieur. Le nombre
 * de répondants s'additionne, la médiane et les déciles non : une médiane
 * nationale déduite des médianes départementales serait fausse, et d'autant
 * plus fausse que les départements sont déséquilibrés.
 */
class ReferenceLib extends ReferenceCrud {

	/**
	 * Nombre minimum de structures pour qu'une cotation soit publiée au national.
	 *
	 * En deçà, une moyenne dit surtout ce que fait la plus grosse des trois. Les
	 * aberrations mesurées à la construction du référentiel — kiwi à cinq
	 * répondants, cassis à douze — sont toutes venues de là.
	 *
	 * Le seuil est le plus haut des trois, ce qui peut surprendre : c'est que le
	 * national puise dans tout le panel. Une cotation qui n'y trouve pas vingt
	 * structures n'est pas un marché national, c'est une poignée de producteurs
	 * dispersés — et le prix publié porterait le nom de la France sans en avoir
	 * l'assise.
	 *
	 * Un groupe fixe le sien (Community.quotationMinimum), jamais sous cinq.
	 */
	const MINIMUM = 20;

	/**
	 * Nombre minimum de structures en région et en département.
	 *
	 * Plus bas que MINIMUM parce que le vivier l'est aussi : demander vingt
	 * structures par département n'écarterait pas les prix fragiles, il supprimerait
	 * l'échelon. Dix est le plancher en dessous duquel un agrégat local cesse de
	 * résumer un marché — à cinq répondants dans un département, un lecteur du coin
	 * connaît les cinq, et la médiane devient une façon détournée de lire le prix du
	 * voisin.
	 *
	 * Conséquence assumée : une région peut publier un prix que la France ne publie
	 * pas. C'est le cas d'une production concentrée sur une zone, et l'afficher là où
	 * elle existe vaut mieux que de la taire partout.
	 */
	const MINIMUM_LOCAL = 10;

	/**
	 * Nombre de jours pendant lesquels le détail par structure est conservé.
	 *
	 * Assez pour rejouer un arrêté manqué ou vérifier d'où sort un chiffre, pas
	 * assez pour que la table devienne un second historique : c'est Reference qui
	 * garde la mémoire, et elle est agrégée.
	 *
	 * Quatorze jours et non sept, décidé le 2026-10-04. Le relevé d'une collecte n'en dépend plus :
	 * le gel copie dans `CollectDaily` les réponses qui le fondent, conservées sans limite.
	 */
	const DAILY_RETENTION = 14;

	/**
	 * Nombre de prévisionnels en dessous duquel on n'écrête pas.
	 *
	 * Une médiane sur trois valeurs ne vaut pas mieux que les trois valeurs, et
	 * couper autour d'elle reviendrait à écarter au hasard. Dix est le point où
	 * elle commence à résumer quelque chose — c'est aussi le seuil que le reste du
	 * calcul retient pour cesser de considérer un échantillon comme mince.
	 */
	const MIN_FORECASTS = 10;

	/**
	 * Nombre de lignes par insertion groupée.
	 *
	 * Un arrêté pose cent mille lignes : les insérer une à une prendrait des
	 * minutes, et d'un seul bloc dépasserait max_allowed_packet.
	 */
	const INSERT_BATCH = 2000;

	/**
	 * Arrête les relevés de prix du jour, en deux temps.
	 *
	 * D'abord le détail par structure dans ReferenceDaily, ensuite l'agrégat dans
	 * Reference. Passer par une table intermédiaire coûte une écriture, et en rend
	 * deux choses : on peut relire d'où sort un prix publié, et l'agrégation
	 * devient un simple regroupement au lieu d'un calcul qui traverse trois
	 * tables.
	 */
	public static function computeDay(string $date, bool $write = TRUE, bool $daily = TRUE): array {

		$rows = self::getDaily($date);

		$stats = ['farms' => count($rows), 'rows' => 0, 'dropped' => 0, 'declaredOnly' => 0, 'observedOnly' => 0, 'both' => 0];

		// Le détail par structure ne se garde que `DAILY_RETENTION` jours : le reconstruire pour une
		// date ancienne reviendrait à écrire cent mille lignes que la purge effacerait
		// dans la foulée. La reconstitution d'historique s'en passe donc — et elle le
		// peut, `getDaily()` repartant des suggestions et des ventes et ne lisant
		// jamais ReferenceDaily, qui n'est qu'une sortie. Un rejeu au-delà de la
		// rétention rend donc bien un arrêté complet.
		if($write and $daily) {

			ReferenceDaily::model()->whereDate($date)->delete();

			self::insert(ReferenceDaily::model(), self::buildDaily($date, $rows));

		}

		$cReference = self::aggregate($date, $rows, $stats);

		if($write) {

			Reference::model()->whereDate($date)->delete();

			self::insert(Reference::model(), $cReference);

			// Les répondants suivent la référence et non le détail : ils survivent à
			// la purge, et un rejeu d'historique les reconstitue avec elle.
			Respondent::model()->whereDate($date)->delete();

			self::insert(Respondent::model(), self::buildRespondents($date, $rows));

			if($daily) {
				self::purge($date);
			}

		}

		return $stats;

	}

	/**
	 * Arrête une date pour quelques cotations seulement, sans toucher aux autres.
	 *
	 * Sert à donner un dernier prix aux cotations hors saison depuis le lancement,
	 * que le repli du tableau montrerait sinon sans valeur. Ni le détail par
	 * structure ni les répondants ne sont écrits : ils décrivent un arrêté entier, et
	 * celui-ci n'en couvre qu'une part.
	 */
	public static function seedDay(string $date, array $quotations): int {

		$rows = array_filter(self::getDaily($date), fn(array $row) => in_array($row['quotation'], $quotations, TRUE));

		$stats = ['rows' => 0, 'dropped' => 0, 'declaredOnly' => 0, 'observedOnly' => 0, 'both' => 0];

		$cReference = self::aggregate($date, $rows, $stats);

		Reference::model()
			->whereDate($date)
			->whereQuotation('IN', $quotations)
			->delete();

		self::insert(Reference::model(), $cReference);

		return $cReference->count();

	}

	/**
	 * La date est-elle assez récente pour qu'un prix courant la concerne ?
	 */
	public static function isRecent(string $date): bool {
		return ($date >= \Clock::now()->modify('-'.QuotationSetting::HISTORY_DAYS.' day')->format('Y-m-d'));
	}

	/**
	 * Efface le détail par structure devenu trop ancien.
	 */
	public static function purge(string $date): int {

		return ReferenceDaily::model()
			->whereDate('<', new \DateTime($date)->modify('-'.self::DAILY_RETENTION.' day')->format('Y-m-d'))
			->delete();

	}

	/**
	 * Le détail par structure d'une journée : ce qu'elle déclare et ce qu'elle vend.
	 *
	 * Indexé par structure et cotation et circuit, avec les zones de la structure
	 * recopiées dessus — c'est ce qui permettra de grouper sans rejoindre.
	 */
	private static function getDaily(string $date): array {

		$organics = self::getOrganic();
		$active = self::getActive($date);
		// Deux conditions, deux natures : le prévisionnel compte-t-il (arbitrage, dans
		// les réglages), et peut-il parler de cette date (il n'a pas d'historique).
		$forecasts = (QuotationSetting::FORECAST_ENABLED and self::isRecent($date)) ? self::getForecasts($date) : [];
		$communities = self::getCommunities($date);
		$seasons = self::getSeasons();
		$month = (int)date('n', strtotime($date));
		$rows = [];

		$cSuggestion = Suggestion::model()
			->select([
				'structure' => ['id', 'legalPostcode', 'membership', 'legalCountry' => ['id', 'code']],
				'quotation', 'type', 'price', 'startsAt', 'updatedAt',
			])
			// Les prix des réponses sans compte sont lus par getResponses() et pas ici :
			// depuis qu'une suggestion peut appartenir à l'une ou à l'autre, cette
			// sélection les ramassait avec une structure vide.
			// ⚠️ L'index sur `response` rend un `EXPLAIN` en `ref`, et la requête est pourtant
			// deux fois plus lente qu'un balayage (84 ms contre 40 ms, mesuré le 13/09) :
			// `response IS NULL` couvre presque toute la table, et MySQL paie alors en accès
			// aléatoires ce qu'il lirait d'un trait. Accepté, la requête nourrit l'arrêté et
			// aucun écran ne l'attend.
			->whereResponse(NULL)
			->whereStructure('IN', \structure\StructureLib::getInstalledSql())
			->whereStartsAt('<=', $date)
			->whereEndsAt('>=', $date)
			->sort(['startsAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		foreach($cSuggestion as $eSuggestion) {

			$eStructure = $eSuggestion['structure'];
			$areas = self::getAreas($eStructure, $communities);

			if($areas === []) {
				continue;
			}

			// Le tri place la ligne la plus récente en dernier : elle écrase, une
			// structure ne comptant jamais deux fois.
			$key = $eStructure['id'].'|'.$eSuggestion['quotation']['id'].'|'.$eSuggestion['type'];

			$rows[$key] = [
				'eStructure' => $eStructure,
				'eResponse' => new Response(),
				'quotation' => $eSuggestion['quotation']['id'],
				'type' => $eSuggestion['type'],
				'areas' => $areas,
				'organic' => $organics[$eStructure['id']] ?? NULL,
				'membership' => (bool)$eStructure['membership'],
				'active' => array_key_exists($eStructure['id'], $active),
				'productPrice' => (float)$eSuggestion['price'],
				'productAge' => max(0, (int)((strtotime($date) - strtotime(mb_substr($eSuggestion['updatedAt'], 0, 10))) / 86400)),
				'itemPrice' => NULL,
				'itemQuantity' => NULL,
				'forecastPrice' => $forecasts[$key] ?? NULL,
			];

		}

		// Le tarif tient lieu de prix déclaré quand la structure n'a rien saisi : elle
		// a rattaché ses produits, ils se vendent, et ce qu'elle affiche vaut mieux
		// que rien. Posé **après** les suggestions et jamais à leur place — une
		// réponse explicite prime toujours sur une valeur reconstituée.
		//
		// La colonne est un instantané sans historique : l'appliquer à une date
		// ancienne collerait les tarifs d'aujourd'hui sur un arrêté d'il y a six
		// mois. D'où la même condition de fraîcheur que le prévisionnel.
		foreach(self::isRecent($date) ? self::getCatalogues() : [] as $key => $price) {

			if(isset($rows[$key])) {
				continue;
			}

			[$structureId, $quotationId, $type] = explode('|', $key);

			// Hors saison, un tarif de catalogue n'atteste de rien : il ne s'efface
			// jamais, et la fenêtre de vente qui le valide déborde forcément sur la
			// saison précédente. Mesuré sur la fève au 21/08/2026 — 97 tarifs pour
			// 4 ventes sur le mois. Le contrôle est refait ici parce qu'une ligne
			// écartée plus tard aurait déjà pesé sur le détail par structure.
			if(self::isInSeason((int)$quotationId, $month, $seasons) === FALSE) {
				continue;
			}

			$eStructure = self::getStructure((int)$structureId);

			if($eStructure->empty()) {
				continue;
			}

			$areas = self::getAreas($eStructure, $communities);

			if($areas === []) {
				continue;
			}

			$rows[$key] = [
				'eStructure' => $eStructure,
				'eResponse' => new Response(),
				'quotation' => (int)$quotationId,
				'type' => $type,
				'areas' => $areas,
				'organic' => $organics[$eStructure['id']] ?? NULL,
				'membership' => (bool)$eStructure['membership'],
				'active' => array_key_exists($eStructure['id'], $active),
				'productPrice' => $price,
				// L'âge mesure depuis quand un producteur n'a pas revu sa réponse.
				// Un tarif reconstitué n'a pas d'âge en ce sens : le dater de la nuit
				// dernière le ferait passer pour le plus frais de tous.
				'productAge' => NULL,
				'itemPrice' => NULL,
				'itemQuantity' => NULL,
				'forecastPrice' => $forecasts[$key] ?? NULL,
			];

		}

		foreach($forecasts as $key => $price) {

			if(isset($rows[$key])) {
				continue;
			}

			[$structureId, $quotationId, $type] = explode('|', $key);

			$eStructure = self::getStructure((int)$structureId);

			if($eStructure->empty()) {
				continue;
			}

			$areas = self::getAreas($eStructure, $communities);

			if($areas === []) {
				continue;
			}

			$rows[$key] = [
				'eStructure' => $eStructure,
				'eResponse' => new Response(),
				'quotation' => (int)$quotationId,
				'type' => $type,
				'areas' => $areas,
				'organic' => $organics[$eStructure['id']] ?? NULL,
				'membership' => (bool)$eStructure['membership'],
				'active' => array_key_exists($eStructure['id'], $active),
				'productPrice' => NULL,
				'productAge' => NULL,
				'itemPrice' => NULL,
				'itemQuantity' => NULL,
				'forecastPrice' => $price,
			];

		}

		foreach(self::getSales($date) as $key => $sale) {

			if(isset($rows[$key])) {
				$rows[$key]['itemPrice'] = $sale['price'];
				$rows[$key]['itemQuantity'] = $sale['quantity'];
				continue;
			}

			// Une structure qui vend sans avoir déclaré compte quand même : son prix est
			// constaté, ce qui vaut mieux qu'annoncé.
			$areas = self::getAreas($sale['eStructure'], $communities);

			if($areas === []) {
				continue;
			}

			$rows[$key] = [
				'eStructure' => $sale['eStructure'],
				'eResponse' => new Response(),
				'quotation' => $sale['quotation'],
				'type' => $sale['type'],
				'areas' => $areas,
				'organic' => $organics[$sale['eStructure']['id']] ?? NULL,
				'membership' => (bool)$sale['eStructure']['membership'],
				'active' => array_key_exists($sale['eStructure']['id'], $active),
				'productPrice' => NULL,
				'productAge' => NULL,
				'itemPrice' => $sale['price'],
				'itemQuantity' => $sale['quantity'],
				'forecastPrice' => $forecasts[$key] ?? NULL,
			];

		}

		foreach(self::getResponses($date) as $key => $row) {
			$rows[$key] = $row;
		}

		$paused = PauseLib::getPairs($date);

		if($paused === []) {
			return $rows;
		}

		// La pause appartient à une ferme : une réponse sans compte n'en a pas, et sa
		// clé de contributeur ne peut de toute façon désigner aucune paire mise en pause.
		return array_filter(
			$rows,
			fn(array $row) => (
				$row['eStructure']->empty() or
				array_key_exists($row['eStructure']['id'].'|'.$row['quotation'], $paused) === FALSE
			)
		);

	}

	/**
	 * Les prix des réponses sans compte, cinquième source du détail d'une journée.
	 *
	 * Elles rejoignent les quatre autres dans le même tableau et sous la même forme,
	 * pour que l'agrégation ne connaisse qu'un genre de contributeur. La clé est
	 * préfixée : un identifiant de réponse et un identifiant de structure se
	 * ressemblent, et rien ne garantit qu'ils ne se croisent pas.
	 */
	private static function getResponses(string $date): array {

		$rows = [];

		$cSuggestion = Suggestion::model()
			->select([
				'response' => ['id', 'community', 'organic', 'status', 'legalPostcode', 'legalCountry' => ['code']],
				'quotation', 'type', 'price', 'startsAt', 'updatedAt',
			])
			->whereResponse('!=', NULL)
			->whereStartsAt('<=', $date)
			->whereEndsAt('>=', $date)
			->sort(['startsAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		foreach($cSuggestion as $eSuggestion) {

			$eResponse = $eSuggestion['response'];

			// Une réponse que le réseau a retirée ne pèse plus, dès l'arrêté suivant.
			// Ses prix ont été effacés avec elle ; la garde tient le cas d'un arrêté
			// rejoué sur une date où ils vivaient encore.
			if($eResponse['status'] !== Response::ACTIVE) {
				continue;
			}

			$areas = self::getResponseAreas($eResponse);

			if($areas === []) {
				continue;
			}

			$key = 'r'.$eResponse['id'].'|'.$eSuggestion['quotation']['id'].'|'.$eSuggestion['type'];

			$rows[$key] = [
				'eStructure' => new \structure\Structure(),
				'eResponse' => $eResponse,
				'quotation' => $eSuggestion['quotation']['id'],
				'type' => $eSuggestion['type'],
				'areas' => $areas,
				'organic' => $eResponse['organic'],
				// Ni adhésion ni activité récente : une réponse n'a pas de compte, donc
				// rien à quoi rattacher l'une ou l'autre.
				'membership' => FALSE,
				'active' => FALSE,
				'productPrice' => (float)$eSuggestion['price'],
				'productAge' => max(0, (int)((strtotime($date) - strtotime(mb_substr($eSuggestion['updatedAt'], 0, 10))) / 86400)),
				'itemPrice' => NULL,
				'itemQuantity' => NULL,
				'forecastPrice' => NULL,
			];

		}

		return $rows;

	}

	/**
	 * Les zones d'une réponse, toutes bornées à son réseau : le réseau, et le département du réseau que
	 * donne son code postal.
	 *
	 * ⚠️ **C'est le seul point qui décide de la portée d'une réponse**, et c'est ce qui
	 * garantit que la mercuriale générale ne lit pas ces prix : aucun couple pays,
	 * région ou département n'est représentable ici. Un département du réseau n'est pas un
	 * département de la mercuriale. Un filtre posé plus loin dans la chaîne pourrait être
	 * oublié par un appelant à venir ; celui-ci ne le peut pas.
	 *
	 * Rend un tableau vide quand le réseau n'a pas allumé ses relevés, comme
	 * `getAreas()` le fait d'une structure hors zone couverte.
	 */
	private static function getResponseAreas(Response $eResponse): array {

		$communityId = $eResponse['community']['id'];

		if(in_array($communityId, self::getActiveCommunities(), TRUE) === FALSE) {
			return [];
		}

		$list = [[Reference::COMMUNITY, (string)$communityId]];

		$areas = QuotationSetting::getAreas(
			$eResponse['legalCountry']->notEmpty() ? $eResponse['legalCountry']['code'] : NULL,
			$eResponse['legalPostcode']
		);

		$department = $areas[Reference::DEPARTMENT] ?? NULL;

		if($department !== NULL) {
			$list[] = [Reference::COMMUNITY_DEPARTMENT, QuotationSetting::getCommunityArea($communityId, $department)];
		}

		return $list;

	}

	/**
	 * Qui alimente une ligne du détail, en une clé comparable.
	 *
	 * Les identifiants de structure et de réponse vivent dans deux tables : sans
	 * préfixe, la 12e ferme et la 12e réponse compteraient pour un seul contributeur.
	 */
	private static function getContributorKey(array $row): int|string {

		return $row['eStructure']->notEmpty() ? $row['eStructure']['id'] : 'r'.$row['eResponse']['id'];

	}

	/**
	 * Une ligne du détail est portée par une ferme **ou** par une réponse, jamais par
	 * les deux ni par aucune.
	 *
	 * Levée et non fail : aucune entrée du produit ne peut fabriquer cet état, seul un
	 * appelant fautif le peut, et il vaut mieux perdre un arrêté qu'écrire des lignes
	 * que plus aucune lecture ne retrouvera.
	 */
	private static function expectContributor(array $row): void {

		if($row['eStructure']->empty() === $row['eResponse']->empty()) {
			throw new \Exception('A daily row belongs either to a structure or to a response');
		}

	}

	/**
	 * Les zones qu'une structure alimente, en couples (niveau, zone).
	 *
	 * Une liste et non une carte indexée par niveau : une structure peut appartenir
	 * à plusieurs groupes, qui sont tous du niveau COMMUNITY.
	 *
	 * Rend un tableau vide si la structure est hors zone couverte — un groupe ne
	 * rattrape pas une structure dont le pays n'est pas coté, la question de la
	 * devise se posant de la même façon.
	 */
	private static function getAreas(\structure\Structure $eStructure, array $communities): array {

		$areas = QuotationSetting::getAreas($eStructure['legalCountry']['code'] ?? NULL, $eStructure['legalPostcode']);

		if($areas === []) {
			return [];
		}

		$list = [];

		foreach($areas as $level => $area) {
			$list[] = [$level, $area];
		}

		foreach($communities[$eStructure['id']] ?? [] as $communityId) {

			$list[] = [Reference::COMMUNITY, (string)$communityId];

			if(isset($areas[Reference::DEPARTMENT])) {
				$list[] = [Reference::COMMUNITY_DEPARTMENT, QuotationSetting::getCommunityArea($communityId, $areas[Reference::DEPARTMENT])];
			}

		}

		return $list;

	}

	/**
	 * Les groupes que chaque structure alimente, indexés par structure.
	 *
	 * Une seule lecture pour tout l'arrêté. Seuls les groupes qui ont activé leur
	 * relevés de prix comptent : sans ça on calculerait des lignes que personne ne
	 * regarde, pour chaque groupe existant.
	 *
	 * Les rattachements sont ceux du jour du calcul, deux jours après `$date` : une ferme
	 * arrêtée par une collecte qui se lit à `$date` compte donc aussi au groupe de cette
	 * collecte, qu'elle l'ait quitté depuis ou non.
	 */
	private static function getCommunities(string $date): array {

		$cAffiliation = \structure\Affiliation::model()
			->select(['structureProducer', 'structureCommunity'])
			->whereContributesQuotation(TRUE)
			->whereStructureCommunity('IN', self::getActiveCommunities())
			->getCollection();

		$communities = [];

		foreach($cAffiliation as $eAffiliation) {
			$communities[$eAffiliation['structureProducer']['id']][$eAffiliation['structureCommunity']['id']] = $eAffiliation['structureCommunity']['id'];
		}

		foreach(CollectStructureLib::getCommunitiesByDate($date, self::getActiveCommunities()) as $structureId => $communitiesArrested) {
			$communities[$structureId] = ($communities[$structureId] ?? []) + $communitiesArrested;
		}

		return $communities;

	}

	/**
	 * Les groupes dont les relevés de prix sont activés, et ce qu'ils règlent du calcul :
	 * le nombre de structures exigé pour publier, les deux bornes d'écrêtage et les deux
	 * facteurs du filtre par ratio.
	 *
	 * Indexé par identifiant de groupe, jamais par un scalaire : une requête peut traverser
	 * plusieurs groupes, et une seule est déjà servie deux fois par arrêté.
	 */
	private static ?array $cCommunityByStructure = NULL;

	/**
	 * Vide la mémoïsation des groupes actifs.
	 *
	 * Elle vit dans le processus et non dans la requête : un test qui sème un groupe
	 * après un premier arrêté le verrait ignoré, et un groupe semé par la méthode
	 * précédente survivrait à son annulation.
	 */
	public static function forgetCommunities(): void {
		self::$cCommunityByStructure = NULL;
	}

	private static function getActiveCommunities(): array {

		if(isset(self::$cCommunityByStructure) === FALSE) {

			$cCommunity = \structure\Community::model()
				->select(['structure', 'quotationMinimum', 'quotationTrimLow', 'quotationTrimHigh', 'quotationRatioHigh', 'quotationRatioLow'])
				->join(\structure\Feature::model(), 'm1.structure = m2.structure AND m2.hasQuotation = TRUE')
				->getCollection();

			self::$cCommunityByStructure = [];

			foreach($cCommunity as $eCommunity) {
				self::$cCommunityByStructure[$eCommunity['structure']['id']] = $eCommunity;
			}

		}

		return array_keys(self::$cCommunityByStructure);

	}

	/**
	 * Le nombre de structures requis pour publier une ligne.
	 *
	 * Trois cas : le national s'en tient à MINIMUM, la région et le département
	 * demandent MINIMUM_LOCAL, et un groupe applique le seuil qu'il s'est donné — un
	 * cercle restreint accepte de se comparer à moins de monde, mais jamais assez peu
	 * pour que l'agrégat rende le prix du voisin, ce que la borne du schéma garantit.
	 */
	private static function getMinimum(string $level, string $area): int {

		if($level === Reference::COMMUNITY or $level === Reference::COMMUNITY_DEPARTMENT) {

			self::getActiveCommunities();

			return self::$cCommunityByStructure[self::getCommunityId($level, $area)]['quotationMinimum'] ?? self::MINIMUM;

		}

		return match($level) {
			Reference::COUNTRY => self::MINIMUM,
			Reference::REGION, Reference::DEPARTMENT => self::MINIMUM_LOCAL,
		};

	}

	private static function getCommunityId(string $level, string $area): int {

		return match($level) {
			Reference::COMMUNITY => (int)$area,
			Reference::COMMUNITY_DEPARTMENT => QuotationSetting::splitCommunityArea($area)[0],
		};

	}

	/**
	 * Ce qui est écarté d'une série avant d'en faire un prix, sur une zone donnée.
	 *
	 * Rend [part basse, part haute, facteur haut, facteur bas]. Les deux premières en
	 * **pourcentage entier écarté de chaque côté**, telles que le groupe les a saisies :
	 * chaque consommateur en dérive l'indice dont il a besoin, et aucun ne reçoit une
	 * fraction qu'une soustraction aurait déjà abîmée. Les deux dernières valent NULL
	 * quand le groupe a éteint le filtre.
	 *
	 * Un groupe pose les quatre, tout le reste de la mercuriale prend les constantes :
	 * elle n'a pas d'écran d'administration.
	 */
	private static function getTrimming(string $level, string $area): array {

		if($level === Reference::COMMUNITY or $level === Reference::COMMUNITY_DEPARTMENT) {

			self::getActiveCommunities();

			$eCommunity = self::$cCommunityByStructure[self::getCommunityId($level, $area)] ?? NULL;

			if($eCommunity !== NULL) {
				return self::getTrimmingByCommunity($eCommunity);
			}

		}

		return [QuotationSetting::TRIM_SHARE_LOW, QuotationSetting::TRIM_SHARE_HIGH, QuotationSetting::RATIO_HIGH, QuotationSetting::RATIO_LOW];

	}

	/**
	 * Les deux seules parts écartées, pour qui trace une distribution à côté d'un prix
	 * publié.
	 *
	 * L'histogramme n'a pas que le ratio à reprendre : depuis qu'un groupe règle ses
	 * bornes, un axe figé à 10 % de chaque côté déborderait la fourchette annoncée juste
	 * au-dessus de lui.
	 */
	public static function getTrimmingByArea(string $area): array {

		[$shareLow, $shareHigh] = self::getTrimming(QuotationSetting::getLevel($area), $area);

		return [$shareLow, $shareHigh];

	}

	/**
	 * Les mêmes quatre réglages, lus sur un groupe déjà chargé.
	 *
	 * L'aperçu des réglages les prend ici, sur un élément qu'il a construit et qui n'est
	 * pas en base : il ne doit surtout pas écrire dans la mémoïsation, qui sert le calcul
	 * du reste de la requête.
	 *
	 * Les deux parts sortent telles qu'elles ont été saisies, sans conversion : c'est
	 * l'absence de conversion ici qui garantit qu'un groupe réglé comme la mercuriale
	 * générale calcule bit pour bit comme elle.
	 */
	private static function getTrimmingByCommunity(\structure\Community $eCommunity): array {

		return [
			(int)$eCommunity['quotationTrimLow'],
			(int)$eCommunity['quotationTrimHigh'],
			($eCommunity['quotationRatioHigh'] === NULL) ? NULL : (float)$eCommunity['quotationRatioHigh'],
			($eCommunity['quotationRatioLow'] === NULL) ? NULL : (float)$eCommunity['quotationRatioLow'],
		];

	}

	private static function buildDaily(string $date, array $rows): \Collection {

		$cDaily = new \Collection();

		foreach($rows as $row) {

			// ⚠️ La garde est ici et non en `addAfterCheck` : cette table s'écrit par
			// insertion de collection (`computeDay()` → `insert()`), jamais par `build()`,
			// et une étape de propriété n'y serait donc jamais appelée. Une ligne sans
			// porteur passerait les deux clés uniques, MySQL tenant deux NULL pour
			// distincts, et n'apparaîtrait plus dans aucune lecture.
			self::expectContributor($row);

			// Les deux porteurs sont réduits à leur identifiant, et une fois par ligne :
			// un arrêté en pose cent mille, et l'élément chargé traîne avec lui le code
			// postal, le pays et l'adhésion, dont l'insertion n'a que faire.
			$eStructureRow = $row['eStructure']->empty() ? $row['eStructure'] : new \structure\Structure(['id' => $row['eStructure']['id']]);
			$eResponseRow = $row['eResponse']->empty() ? $row['eResponse'] : new Response(['id' => $row['eResponse']['id']]);

			foreach($row['areas'] as [$level, $area]) {

				$cDaily[] = new ReferenceDaily([
					'date' => $date,
					'structure' => $eStructureRow,
					'response' => $eResponseRow,
					'quotation' => new Quotation(['id' => $row['quotation']]),
					'type' => $row['type'],
					'level' => $level,
					'area' => $area,
					'organic' => $row['organic'],
					'membership' => $row['membership'],
					'active' => $row['active'],
					'productPrice' => ($row['productPrice'] === NULL) ? NULL : round($row['productPrice'], 2),
					'itemPrice' => ($row['itemPrice'] === NULL) ? NULL : round($row['itemPrice'], 2),
					'itemQuantity' => ($row['itemQuantity'] === NULL) ? NULL : round($row['itemQuantity'], 2),
					'forecastPrice' => ($row['forecastPrice'] === NULL) ? NULL : round($row['forecastPrice'], 2),
				]);

			}

		}

		return $cDaily;

	}

	/**
	 * Les répondants d'un arrêté : une ligne par structure, circuit et zone, avec
	 * la liste des cotations où la structure a un prix publiable.
	 *
	 * Un prix publiable est une déclaration ou une vente, jamais un prévisionnel
	 * seul : il ne publie jamais seul, et le compter gonflerait l'effectif d'une
	 * assise que le prix n'a pas. La saison ne joue pas ici, elle joue sur ce que
	 * l'écran affiche, et c'est sur ces cotations affichées que le compte se fait.
	 */
	private static function buildRespondents(string $date, array $rows): \Collection {

		$grouped = [];

		foreach($rows as $row) {

			if($row['productPrice'] === NULL and $row['itemPrice'] === NULL) {
				continue;
			}

			// Même garde et même raison qu'en buildDaily(), avec une conséquence plus
			// lourde ici : aucune purge n'atteint cette table, une ligne sans porteur y
			// resterait pour toujours.
			self::expectContributor($row);

			$eStructureRow = $row['eStructure']->empty() ? $row['eStructure'] : new \structure\Structure(['id' => $row['eStructure']['id']]);
			$eResponseRow = $row['eResponse']->empty() ? $row['eResponse'] : new Response(['id' => $row['eResponse']['id']]);

			foreach($row['areas'] as [$level, $area]) {

				$key = self::getContributorKey($row).'|'.$row['type'].'|'.$level.'|'.$area;

				$grouped[$key] ??= [
					'eStructure' => $eStructureRow,
					'eResponse' => $eResponseRow,
					'type' => $row['type'],
					'level' => $level,
					'area' => $area,
					'organic' => $row['organic'],
					'quotations' => [],
				];

				$grouped[$key]['quotations'][] = $row['quotation'];

			}

		}

		$cRespondent = new \Collection();

		foreach($grouped as $group) {

			sort($group['quotations']);

			$cRespondent[] = new Respondent([
				'date' => $date,
				'structure' => $group['eStructure'],
				'response' => $group['eResponse'],
				'type' => $group['type'],
				'level' => $group['level'],
				'area' => $group['area'],
				'organic' => $group['organic'],
				'quotations' => $group['quotations'],
			]);

		}

		return $cRespondent;

	}

	/**
	 * L'agrégat par cotation, circuit, zone et mode.
	 *
	 * Chaque panier reçoit les valeurs brutes des structures, jamais l'agrégat du
	 * panier voisin : le nombre de structures s'additionne d'un niveau à l'autre, la
	 * médiane et les déciles non.
	 */
	private static function aggregate(string $date, array $rows, array &$stats): \Collection {

		$buckets = [];
		$owners = self::getQuotationCommunities();
		$seasons = self::getSeasons();
		$seasonsByCommunity = CommunityQuotationLib::getSeasonsByCommunity();
		$month = (int)date('n', strtotime($date));

		// Les cotations de saison ce mois-ci pour au moins un réseau qui leur a donné la sienne.
		$quotationsInCommunitySeason = [];

		foreach($seasonsByCommunity as $seasonsCommunity) {
			foreach($seasonsCommunity as $quotationId => $months) {
				if(in_array($month, $months, TRUE)) {
					$quotationsInCommunitySeason[$quotationId] = TRUE;
				}
			}
		}

		foreach($rows as $row) {

			// Hors saison, rien n'est publié. Un prix saisi vaut plusieurs mois et un
			// tarif de catalogue ne s'efface jamais, si bien qu'une cotation de printemps
			// gardait en août des dizaines de déclarantes pour deux vendeuses : le
			// prix publié n'avait plus de contrepartie réelle. Mesuré le 21/08/2026, quand
			// un prix valait deux mois, 30 des 183 cotations nationales étaient dans ce
			// cas, dont la fève à 132 déclarantes et 2 ventes.
			//
			// Le contrôle est ici et non à l'affichage — où il existait déjà mais
			// laissait passer tout ce qui était publié au national, c'est-à-dire
			// précisément ces lignes.
			//
			// Un réseau qui a donné sa propre saison à une cotation générale publie selon elle sur ses
			// zones (`COMMUNITY`, `COMMUNITY_DEPARTMENT`), et les autres zones gardent la saison générale :
			// la ligne n'est écartée ici que hors de toutes.
			$inSeason = self::isInSeason($row['quotation'], $month, $seasons);

			if($inSeason === FALSE and array_key_exists($row['quotation'], $quotationsInCommunitySeason) === FALSE) {
				continue;
			}

			$modes = [Reference::ALL];
			if($row['organic'] !== NULL) {
				$modes[] = $row['organic'];
			}

			// Un seul poids : l'activité récente, et sur le déclaré seulement — le
			// constaté est déjà pondéré par les volumes, l'y ajouter compterait
			// l'activité deux fois.
			//
			// L'adhésion en portait un second jusqu'au 24/08/2026. Il a été retiré :
			// mesuré sur l'arrêté du 21/08, les adhérents déclarent bien 1,8 % plus
			// cher que les autres, mais ils ne déclarent pas plus **juste** — l'écart
			// médian entre ce qu'ils annoncent et ce qu'ils encaissent vaut 0,09 %
			// contre 0,00 %, et les deux distributions se superposent. Le doublement
			// remontait donc le prix publié d'un demi-point sans rien gagner en
			// fiabilité, et d'autant plus fort que la zone était petite : 1,20 % en
			// département contre 0,63 % au national.
			//
			// L'effectif publié reste le nombre réel de structures : on pondère le
			// prix, on ne gonfle pas le compte.
			$weight = $row['active'] ? QuotationSetting::ACTIVITY_WEIGHT : 1;

			// Une cotation ajoutée par un groupe ne sort que dans ce groupe. La publier
			// au national reviendrait à imposer à tous une ligne qu'un seul cercle a
			// définie, et que personne d'autre ne saurait lire.
			$owner = $owners[$row['quotation']] ?? NULL;

			foreach($row['areas'] as [$level, $area]) {

				if($owner !== NULL and (in_array($level, [Reference::COMMUNITY, Reference::COMMUNITY_DEPARTMENT], TRUE) === FALSE or self::getCommunityId($level, $area) !== $owner)) {
					continue;
				}

				$communityId = in_array($level, [Reference::COMMUNITY, Reference::COMMUNITY_DEPARTMENT], TRUE) ? self::getCommunityId($level, $area) : NULL;
				$monthsCommunity = ($communityId === NULL) ? NULL : ($seasonsByCommunity[$communityId][$row['quotation']] ?? NULL);

				$inSeasonArea = ($monthsCommunity === NULL) ? $inSeason : in_array($month, $monthsCommunity, TRUE);

				if($inSeasonArea === FALSE) {
					continue;
				}

				foreach($modes as $mode) {

					$key = $row['quotation'].'|'.$row['type'].'|'.$level.'|'.$area.'|'.$mode;

					// L'effectif publié est l'union des structures dont un prix compte,
					// et non le plus grand des compteurs par source : celle qui vend
					// sans déclarer et celle qui déclare sans vendre sont deux avis,
					// que `max()` n'en comptait qu'un. Le prévisionnel reste dehors —
					// il ne publie jamais seul, il n'a pas à remplir le seuil.
					if($row['productPrice'] !== NULL or $row['itemPrice'] !== NULL) {
						$buckets[$key]['structures'][self::getContributorKey($row)] = TRUE;
					}

					if($row['productPrice'] !== NULL) {

						$buckets[$key]['productStructures'] = ($buckets[$key]['productStructures'] ?? 0) + 1;

						// Un tarif reconstitué n'a pas d'âge : le compter comme neuf
						// rajeunirait la moyenne de tout le panel.
						if($row['productAge'] !== NULL) {
							$buckets[$key]['ages'][] = $row['productAge'];
						}

						for($index = 0; $index < $weight; $index++) {
							$buckets[$key]['declared'][] = $row['productPrice'];
						}

					}

					// Les ventes sont gardées ligne à ligne et non sommées tout de suite :
					// l'écrêtage aux déciles a besoin des prix de chaque structure, et
					// une somme ne se déconstruit pas.
					if($row['itemPrice'] !== NULL) {
						$buckets[$key]['itemStructures'] = ($buckets[$key]['itemStructures'] ?? 0) + 1;
						$buckets[$key]['items'][] = [$row['itemPrice'], $row['itemQuantity']];
					}

					// Le prévisionnel n'est pas pondéré : il ne sert qu'à combler, et
					// donner du poids à une structure sur un prix qu'elle n'a jamais
					// pratiqué n'aurait pas de sens.
					if($row['forecastPrice'] !== NULL) {
						$buckets[$key]['forecastStructures'] = ($buckets[$key]['forecastStructures'] ?? 0) + 1;
						$buckets[$key]['forecast'][] = $row['forecastPrice'];
					}

				}
			}

		}

		$cReference = new \Collection();

		foreach($buckets as $key => $bucket) {
			self::push($cReference, $stats, $date, $key, $bucket['declared'] ?? [], $bucket);
		}

		return $cReference;

	}

	/**
	 * Les mois de saison de chaque cotation, indexés par identifiant.
	 */
	private static function getSeasons(): array {

		$cQuotation = Quotation::model()
			->select(['id', 'seasonMonths'])
			->getCollection();

		$seasons = [];

		foreach($cQuotation as $eQuotation) {
			$seasons[$eQuotation['id']] = (array)$eQuotation['seasonMonths'];
		}

		return $seasons;

	}

	/**
	 * Une saison vide vaut toute l'année.
	 *
	 * C'est la valeur par défaut de la colonne : une cotation qu'on vient d'ajouter
	 * n'a pas encore de calendrier, et la traiter comme hors saison toute l'année
	 * l'empêcherait de publier quoi que ce soit.
	 */
	private static function isInSeason(int $quotationId, int $month, array $seasons): bool {

		$months = $seasons[$quotationId] ?? [];

		if($months === []) {
			return TRUE;
		}

		return in_array($month, $months, TRUE);

	}

	/**
	 * Le groupe propriétaire de chaque cotation, pour les seules cotations de groupe.
	 */
	private static function getQuotationCommunities(): array {

		$cQuotation = Quotation::model()
			->select(['id', 'community'])
			->whereCommunity('!=', NULL)
			->getCollection();

		$owners = [];

		foreach($cQuotation as $eQuotation) {
			$owners[$eQuotation['id']] = $eQuotation['community']['id'];
		}

		return $owners;

	}

	/**
	 * Les structures qui ont vendu sur la fenêtre d'activité.
	 *
	 * Toutes ventes confondues, sans regarder ce qui a été vendu : c'est
	 * l'activité de la structure qu'on mesure, pas sa présence sur une cotation
	 * précise. Un maraîcher qui écoule sa production sait ce que valent ses prix,
	 * même sur une ligne qu'il n'a pas vendue cette quinzaine.
	 */
	private static function getActive(string $date): array {

		$from = new \DateTime($date)->modify('-'.QuotationSetting::ACTIVITY_WINDOW.' day')->format('Y-m-d');

		$cItem = \selling\Item::model()
			->select(['structure'])
			->whereCreatedAt('>=', $from.' 00:00:00')
			->whereCreatedAt('<=', $date.' 23:59:59')
			->whereStatus('IN', [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED, \selling\Sale::DELIVERED])
			->whereProfile('IN', [\selling\Item::SALE, \selling\Item::MARKET])
			->group(['structure'])
			->getCollection();

		return array_flip($cItem->getColumnCollection('structure')->getIds());

	}

	/**
	 * Le prix réellement encaissé par chaque structure sur la fenêtre glissante.
	 *
	 * Net divisé par quantité, et non moyenne des prix unitaires : c'est un prix
	 * de marché, celui auquel la marchandise est effectivement partie.
	 *
	 * Daté sur `createdAt` et non sur `deliveredAt` : ce qui compte est le moment
	 * où le prix a été consenti, pas celui où la caisse a été livrée.
	 */
	private static function getSales(string $date): array {

		$attachments = self::getAttachments();

		if($attachments === []) {
			return [];
		}

		$from = new \DateTime($date)->modify('-'.QuotationSetting::SALES_WINDOW.' day')->format('Y-m-d');

		$cItem = \selling\Item::model()
			->select([
				'structure', 'product', 'type',
				'net' => new \Sql('SUM(IF(type = "private", netPriceIncludingVat, netPriceExcludingVat))', 'float'),
				'quantity' => new \Sql('SUM(IF(packaging IS NULL, 1, packaging) * number)', 'float'),
			])
			->whereCreatedAt('>=', $from.' 00:00:00')
			->whereCreatedAt('<=', $date.' 23:59:59')
			->whereProduct('IN', array_keys($attachments))
			->whereStatus('IN', [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED, \selling\Sale::DELIVERED])
			->whereProfile('IN', [\selling\Item::SALE, \selling\Item::MARKET])
			->group(['structure', 'product', 'type'])
			->getCollection();

		$sums = [];

		foreach($cItem as $eItem) {

			$attachment = $attachments[$eItem['product']['id']];
			$quantity = $eItem['quantity'] * $attachment['factor'];

			if($quantity <= 0 or $eItem['net'] <= 0) {
				continue;
			}

			$key = $eItem['structure']['id'].'|'.$attachment['quotation'].'|'.$eItem['type'];

			$sums[$key]['eStructure'] = $attachment['eStructure'];
			$sums[$key]['quotation'] = $attachment['quotation'];
			$sums[$key]['type'] = $eItem['type'];
			$sums[$key]['net'] = ($sums[$key]['net'] ?? 0) + $eItem['net'];
			$sums[$key]['quantity'] = ($sums[$key]['quantity'] ?? 0) + $quantity;

		}

		$sales = [];

		foreach($sums as $key => $sum) {

			$price = $sum['net'] / $sum['quantity'];

			if($price < QuotationSetting::MIN_PRICE or $price > QuotationSetting::MAX_PRICE) {
				continue;
			}

			$sales[$key] = $sum + ['price' => $price];

		}

		return $sales;

	}

	/**
	 * Toutes les structures, chargées une fois pour tout le processus.
	 *
	 * Rien ne le vide : au rejeu, les 136 arrêtés partagent le même tableau. C'est
	 * voulu — la table entière tient en mémoire et la relire à chaque date coûterait
	 * plus que de la garder — mais ce n'est pas un cache de passage, et une donnée
	 * modifiée en cours de rejeu ne serait pas relue.
	 *
	 * Indexé par id, et l'accès se fait toujours par un id que l'appelant tient déjà
	 * d'une ligne qu'il traite : il n'y a donc pas de lecture d'une structure qu'on
	 * n'aurait pas le droit de lire, malgré la portée statique.
	 */
	private static array $cStructure = [];

	private static function getStructure(int $structureId): \structure\Structure {

		if(self::$cStructure === []) {

			$cStructure = \structure\Structure::model()
				->select(['id', 'legalPostcode', 'membership', 'legalCountry' => ['id', 'code']])
				->getCollection(index: 'id');

			foreach($cStructure as $eStructure) {
				self::$cStructure[$eStructure['id']] = $eStructure;
			}

		}

		return self::$cStructure[$structureId] ?? new \structure\Structure();

	}

	/**
	 * Le prévisionnel de saison de chaque structure, par cotation et par circuit,
	 * une fois les valeurs aberrantes écartées.
	 */
	private static function getForecasts(string $date): array {
		return self::trimForecasts(self::buildForecasts($date));
	}

	/**
	 * Rattaché par l'espèce et non par un produit : un prévisionnel se pose sur une
	 * espèce et une unité, pas sur une référence de vente. Toutes les cotations
	 * d'une espèce dont l'unité correspond reçoivent donc la même valeur — le
	 * prévisionnel ne distingue pas la tomate cerise de la tomate ancienne, et
	 * prétendre le contraire serait inventer.
	 */
	private static function buildForecasts(string $date): array {

		$season = (int)mb_substr($date, 0, 4);

		$cStructureConsenting = \structure\Structure::model()
			->select(['id'])
			->whereConsentData(TRUE)
			->whereId('IN', \structure\StructureLib::getInstalledSql())
			->getCollection(index: 'id');

		$cQuotation = Quotation::model()
			->select(['id', 'plant', 'unit' => ['id', 'fqn']])
			->whereStatus(Quotation::ACTIVE)
			->getCollection();

		$byPlant = [];

		foreach($cQuotation as $eQuotation) {

			// Un prévisionnel se pose sur une espèce : une cotation qui n'en porte pas —
			// celles qu'un groupe ajoute — ne peut rien en recevoir.
			if($eQuotation['plant']->empty()) {
				continue;
			}

			$family = SuggestionLib::UNITS[$eQuotation['unit']['fqn'] ?? ''][0] ?? NULL;

			if($family !== NULL) {
				$byPlant[$eQuotation['plant']['id']][$family][] = $eQuotation['id'];
			}

		}

		if($byPlant === []) {
			return [];
		}

		$cForecast = \plant\ForecastLib::getBySeasonAndStructures($season, $cStructureConsenting, ['structure', 'plant' => ['reference'], 'unit', 'privatePrice', 'proPrice']);

		$forecasts = [];

		foreach($cForecast as $eForecast) {

			// Le prévisionnel porte sur l'espèce de la structure ; la cotation porte
			// sur l'espèce de référence.
			$plantId = $eForecast['plant']['reference']->notEmpty() ?
				$eForecast['plant']['reference']['id'] :
				$eForecast['plant']['id'];

			$family = SuggestionLib::FORECAST_UNITS[$eForecast['unit']] ?? '';

			foreach($byPlant[$plantId][$family] ?? [] as $quotationId) {

				foreach([Suggestion::PRIVATE => 'privatePrice', Suggestion::PRO => 'proPrice'] as $type => $property) {

					$price = $eForecast[$property];

					if($price === NULL or $price < QuotationSetting::MIN_PRICE or $price > QuotationSetting::MAX_PRICE) {
						continue;
					}

					$forecasts[$eForecast['structure']['id'].'|'.$quotationId.'|'.$type] = (float)$price;

				}

			}

		}

		return $forecasts;

	}

	/**
	 * Écarte les prévisionnels aberrants, cotation par cotation et circuit par circuit.
	 *
	 * **La référence est la médiane des prévisionnels eux-mêmes**, et non le dernier
	 * prix publié. Un prix publié n'existe pas au premier arrêté, ni sur une cotation
	 * qui n'a jamais atteint son seuil — l'écrêtage ne pourrait alors pas s'amorcer,
	 * et il manquerait précisément là où il sert. La médiane, elle, se calcule dans
	 * la même passe et ne dépend de rien.
	 *
	 * Une médiane et non une moyenne : c'est ce qui rend la borne insensible aux
	 * valeurs qu'elle est chargée d'écarter. Un fenouil prévu à 128 € le kilo au
	 * milieu de dizaines de prévisionnels autour de 4 € ne déplace pas la médiane
	 * d'un centime, alors qu'il doublerait la moyenne.
	 *
	 * Ces valeurs-là ne sont pas des prix mais des erreurs d'unité — un tarif au
	 * cageot ou au plateau saisi dans une case au kilo. Elles ne gênaient personne
	 * tant qu'elles ne servaient qu'à leur auteur ; elles deviennent nuisibles dès
	 * qu'un arrêté les lit. Mesuré au 21/08/2026 sur 1 636 lignes : la médiane du
	 * rapport au prix publié vaut 0,94 et le neuvième décile 1,09 — le prévisionnel
	 * est donc juste dans son ensemble, et c'est une queue de 37 lignes qui fait
	 * tout le dégât.
	 *
	 * En dessous de MIN_FORECASTS valeurs, rien n'est écarté : une médiane sur trois
	 * prévisionnels ne vaut pas mieux que les prévisionnels eux-mêmes, et couper
	 * dessus reviendrait à tirer au sort.
	 */
	private static function trimForecasts(array $forecasts): array {

		$byQuotation = [];

		foreach($forecasts as $key => $price) {

			[, $quotationId, $type] = explode('|', $key);

			$byQuotation[$quotationId.'|'.$type][] = $price;

		}

		$bounds = [];

		foreach($byQuotation as $group => $prices) {

			if(count($prices) < self::MIN_FORECASTS) {
				continue;
			}

			sort($prices);

			$median = self::percentile($prices, 0.50);

			$bounds[$group] = [
				$median * (1 - QuotationSetting::FORECAST_BAND),
				$median * (1 + QuotationSetting::FORECAST_BAND),
			];

		}

		$trimmed = [];

		foreach($forecasts as $key => $price) {

			[, $quotationId, $type] = explode('|', $key);

			$bound = $bounds[$quotationId.'|'.$type] ?? NULL;

			if($bound !== NULL and ($price < $bound[0] or $price > $bound[1])) {
				continue;
			}

			$trimmed[$key] = $price;

		}

		return $trimmed;

	}

	/**
	 * Les produits rattachés, avec leur structure et leur facteur de conversion.
	 */
	/**
	 * Le prix catalogue de chaque structure, par cotation et par circuit.
	 *
	 * Reconstitué chaque nuit par `ProductLib::updateCatalogPrices()` et déjà
	 * ramené à l'unité de la cotation ; il ne reste ici qu'à moyenner les produits
	 * qu'une structure a rattachés à la même ligne.
	 */
	private static function getCatalogues(): array {

		$cQuotationProduct = Product::model()
			->select(['structure', 'quotation', 'catalogPricePrivate', 'catalogPricePro'])
			->whereStatus(Product::ACCEPTED)
			->whereStructure('IN', \structure\StructureLib::getInstalledSql())
			->getCollection();

		$sums = [];

		foreach($cQuotationProduct as $eQuotationProduct) {

			foreach([Suggestion::PRIVATE => 'catalogPricePrivate', Suggestion::PRO => 'catalogPricePro'] as $type => $property) {

				if($eQuotationProduct[$property] === NULL) {
					continue;
				}

				$key = $eQuotationProduct['structure']['id'].'|'.$eQuotationProduct['quotation']['id'].'|'.$type;

				$sums[$key][] = (float)$eQuotationProduct[$property];

			}

		}

		$catalogues = [];

		foreach($sums as $key => $prices) {
			$catalogues[$key] = array_sum($prices) / count($prices);
		}

		return $catalogues;

	}

	private static function getAttachments(): array {

		$cQuotationProduct = Product::model()
			->select([
				'quotation' => ['id', 'unit' => ['id', 'fqn']],
				'structure' => ['id', 'legalPostcode', 'membership', 'legalCountry' => ['id', 'code']],
				'product' => ['id', 'unit' => ['id', 'fqn', 'singular']],
			])
			// ⚠️ ACCEPTED et rien d'autre : une suggestion non tranchée ne doit pas
			// peser sur un prix publié. Le filtre remplace l'ancien `quotation IS NOT
			// NULL`, devenu sans objet depuis que la colonne est obligatoire.
			->whereStatus(Product::ACCEPTED)
			->whereStructure('IN', \structure\StructureLib::getInstalledSql())
			->getCollection();

		$attachments = [];

		foreach($cQuotationProduct as $eQuotationProduct) {

			$target = SuggestionLib::UNITS[$eQuotationProduct['quotation']['unit']['fqn'] ?? ''] ?? NULL;
			// getUnitFqn() côté produit seulement : l'unité d'une cotation vient du
			// référentiel et porte toujours son fqn, celle d'un produit peut avoir été
			// créée par la structure et n'être reconnaissable qu'à son libellé.
			$unit = SuggestionLib::UNITS[SuggestionLib::getUnitFqn($eQuotationProduct['product']['unit']) ?? ''] ?? NULL;

			if($target === NULL or $unit === NULL or $unit[0] !== $target[0]) {
				continue;
			}

			$attachments[$eQuotationProduct['product']['id']] = [
				'quotation' => $eQuotationProduct['quotation']['id'],
				'eStructure' => $eQuotationProduct['structure'],
				'factor' => $unit[1] / $target[1],
			];

		}

		return $attachments;

	}

	/**
	 * Le mode de production de chaque structure, ou des seules structures de `$structures`. Une
	 * structure sans production active n'en a pas, et manque au tableau.
	 *
	 * Une structure peut porter plusieurs productions ; la conversion l'emporte
	 * sur le conventionnel et le bio sur les deux, parce qu'un producteur qui a
	 * une parcelle en bio se compare aux bios.
	 */
	public static function getOrganic(?array $structures = NULL): array {

		if($structures === []) {
			return [];
		}

		$cProduction = \structure\Production::model()
			->select(['structure', 'organic'])
			->whereStatus(\structure\Production::ACTIVE)
			->whereStructure('IN', $structures, if: $structures !== NULL)
			->getCollection();

		// La conversion compte comme du bio : c'est la même conduite, et le segment
		// serait trop maigre pour publier quoi que ce soit à part.
		$rank = [
			\structure\Production::NO => [0, Reference::NO],
			\structure\Production::CONVERSION => [1, Reference::YES],
			\structure\Production::YES => [2, Reference::YES],
		];

		$organic = [];
		$scores = [];

		foreach($cProduction as $eProduction) {

			$structureId = $eProduction['structure']['id'];
			[$score, $value] = $rank[$eProduction['organic']];

			if(($scores[$structureId] ?? -1) < $score) {
				$scores[$structureId] = $score;
				$organic[$structureId] = $value;
			}

		}

		return $organic;

	}

	/**
	 * Une ligne de référence : les trois sources, et le prix qu'on en tire.
	 *
	 * Le déclaré et le constaté se valent — l'un est ce qu'on affiche, l'autre ce
	 * qu'on encaisse, et la vérité d'un marché est entre les deux — mais ils se
	 * valent **par ferme**, pas par source : ils entrent dans une moyenne pondérée
	 * par le nombre de fermes derrière chacun. Le prévisionnel
	 * n'est pas de la même nature : il n'a jamais été pratiqué. Il n'entre donc
	 * qu'en **renfort**, quand les deux autres réunissent moins de
	 * FORECAST_THRESHOLD structures, et sans jamais dépasser FORECAST_MAX_WEIGHT
	 * du résultat. Son poids décroît à mesure que les vraies sources se
	 * remplissent : à neuf structures il ne pèse presque rien, à zéro il fait
	 * la moitié.
	 */
	private static function push(\Collection $cReference, array &$stats, string $date, string $key, array $values, array $bucket): void {

		[$quotationId, $type, $level, $area, $organic] = explode('|', $key);

		$productStructures = $bucket['productStructures'] ?? 0;
		$itemStructures = $bucket['itemStructures'] ?? 0;
		$forecastStructures = $bucket['forecastStructures'] ?? 0;

		// Le seuil se juge sur les structures **réelles**, jamais sur la série
		// pondérée : trois adhérentes pèsent six voix mais restent trois avis.
		// Et sur leur union, pas sur le plus fourni des compteurs : une structure
		// qui vend sans déclarer compte autant que celle qui déclare sans vendre.
		$structures = count($bucket['structures'] ?? []);

		$minimum = self::getMinimum($level, $area);

		$enough = ($structures >= $minimum);

		// Le ratio d'abord, l'écrêtage ensuite, et l'ordre n'est pas indifférent : dans
		// l'autre sens l'écrêtage a déjà retiré la valeur aberrante, et le ratio ne
		// trouve plus rien à écarter.
		[$shareLow, $shareHigh, $ratioHigh, $ratioLow] = self::getTrimming($level, $area);

		$productPrice = NULL;
		$median = NULL;
		$low = NULL;
		$high = NULL;

		if($productStructures >= $minimum) {
			[$productPrice, $median, $low, $high] = self::getTrimmedMean(self::applyRatio(array_values($values), $ratioHigh, $ratioLow), $shareLow, $shareHigh);
		}

		[$itemPrice, $itemQuantity, $itemMedian, $itemLow, $itemHigh] = self::getObserved($bucket['items'] ?? []);

		// Le prévisionnel est filtré comme le déclaré : c'est une saisie humaine, et
		// elle porte les mêmes fautes d'unité. Il pèse en outre là où l'échantillon
		// est mince, donc là où une valeur aberrante fait le plus de dégâts.
		//
		// Le ratio s'y ajoute pour une raison précise : trimForecasts() borne déjà le
		// prévisionnel autour de sa médiane nationale, mais renonce sous MIN_FORECASTS
		// valeurs. Sur cette queue-là, le ratio est le seul filtre qui reste.
		$forecastPrice = NULL;
		$forecastMedian = NULL;
		$forecastLow = NULL;
		$forecastHigh = NULL;

		if(($bucket['forecast'] ?? []) !== []) {
			[$forecastPrice, $forecastMedian, $forecastLow, $forecastHigh] = self::getTrimmedMean(self::applyRatio($bucket['forecast'], $ratioHigh, $ratioLow), $shareLow, $shareHigh);
		}

		$price = self::getBlended([[$productPrice, $productStructures], [$itemPrice, $itemStructures]]);

		// Le prévisionnel renforce, il ne porte jamais seul : publier une cotation
		// sur lui seul reviendrait à un poids de 100 %, alors qu'il est plafonné à
		// FORECAST_MAX_WEIGHT — et à présenter comme prix de marché une valeur que
		// personne n'a pratiquée.
		if($price === NULL or $enough === FALSE) {
			$stats['dropped']++;
			return;
		}

		$forecastWeight = self::getForecastWeight($structures, $forecastStructures, $forecastPrice, $price);

		if($forecastWeight > 0) {
			$price = $price * (1 - $forecastWeight) + $forecastPrice * $forecastWeight;
		}

		$ages = $bucket['ages'] ?? [];
		$productAge = ($ages === []) ? NULL : (int)round(array_sum($ages) / count($ages));

		$stats[($productPrice !== NULL and $itemPrice !== NULL) ? 'both' : ($productPrice !== NULL ? 'declaredOnly' : 'observedOnly')]++;
		$stats['rows']++;

		$cReference[] = new Reference([
			'date' => $date,
			'quotation' => new Quotation(['id' => (int)$quotationId]),
			'type' => $type,
			'level' => $level,
			'area' => $area,
			'organic' => $organic,
			'price' => round($price, 2),
			'productPrice' => $productPrice,
			'productStructures' => $productStructures,
			'productMedian' => $median,
			'productLow' => $low,
			'productHigh' => $high,
			'itemPrice' => ($itemPrice === NULL) ? NULL : round($itemPrice, 2),
			'itemQuantity' => ($itemPrice === NULL) ? NULL : round($itemQuantity, 2),
			'itemStructures' => $itemStructures,
			'itemMedian' => ($itemMedian === NULL) ? NULL : round($itemMedian, 2),
			'itemLow' => ($itemLow === NULL) ? NULL : round($itemLow, 2),
			'itemHigh' => ($itemHigh === NULL) ? NULL : round($itemHigh, 2),
			'forecastPrice' => ($forecastPrice === NULL) ? NULL : round($forecastPrice, 2),
			'forecastStructures' => $forecastStructures,
			'forecastMedian' => $forecastMedian,
			'forecastLow' => $forecastLow,
			'forecastHigh' => $forecastHigh,
			'structures' => $structures,
			'productAge' => $productAge,
			'confidence' => self::getConfidence($productStructures, $itemStructures, $structures, $productAge, $forecastWeight),
		]);

	}

	/**
	 * La fiabilité d'une ligne, de 0 à 100.
	 *
	 * Trois facteurs, et un délibérément absent.
	 *
	 *   - le **croisement des sources** plafonne l'indice. Un prix appuyé sur ce
	 *     qu'on annonce **et** sur ce qu'on encaisse vaut mieux qu'un prix appuyé
	 *     sur un seul, quel que soit l'effectif. C'est ce qui empêche l'indice de
	 *     n'être qu'un habillage du nombre de structures — auquel cas autant
	 *     afficher ce nombre, qui se comprend sans explication.
	 *   - l'**effectif**, en asymptote : passer de 5 à 15 structures vaut beaucoup
	 *     plus que de 60 à 70.
	 *   - l'**ancienneté** des déclarations et le **renfort du prévisionnel**, en
	 *     retranchement. Les deux disent la même chose sous deux formes : le prix
	 *     s'appuie sur autre chose que des ventes récentes.
	 *
	 * La **largeur de la fourchette** n'y entre pas, à dessein : elle s'élargit
	 * mécaniquement avec l'effectif, et la compter reviendrait à pénaliser une
	 * cotation pour la seule raison qu'elle est bien fournie.
	 *
	 * Ne descend jamais sous CONFIDENCE_FLOOR : une ligne publiée ne se désavoue
	 * pas, sans quoi il ne fallait pas la publier.
	 */
	private static function getConfidence(int $productStructures, int $itemStructures, int $structures, ?int $productAge, float $forecastWeight): int {

		$ceiling = ($productStructures > 0 and $itemStructures > 0) ? 100 : 70;

		// L'échelle est calée sur MINIMUM, le seuil national, alors qu'une zone publie en
		// dessous : un département à MINIMUM_LOCAL, un groupe à son propre seuil. Ces lignes
		// existent, et max() les tient à 0 au lieu du négatif.
		$raw = $structures / ($structures + 15);
		$floor = self::MINIMUM / (self::MINIMUM + 15);

		$size = max(0.0, ($raw - $floor) / (1 - $floor));

		$score = $ceiling * (0.35 + 0.65 * $size);

		// Le prévisionnel pèse au plus FORECAST_MAX_WEIGHT, soit 15 points ici.
		$score -= $forecastWeight * 30;

		// L'ancienneté est bornée par la validité, comptée ici en mois de trente jours.
		if($productAge !== NULL) {
			$score -= min($productAge / (QuotationSetting::VALIDITY_MONTHS * 30), 1.0) * 15;
		}

		return (int)max(QuotationSetting::CONFIDENCE_FLOOR, min(100, round($score)));

	}

	/**
	 * Le déclaré et le constaté, pondérés par le nombre de fermes derrière chacun.
	 *
	 * À moyenne simple, une seule ferme qui a vendu pesait autant que deux cents qui
	 * affichent un tarif. Mesuré sur l'arrêté du 13/08/2026 : le poireau publiait
	 * 4,86 €, soit exactement (3,72 € sur 214 fermes + 6,01 € sur 5) / 2, et 39 %
	 * au-dessus du relevé FRAB de la même saison ; le radis rave d'Auvergne tombait
	 * à 2,00 € sur une vente unique à 0,58 € contre 3,43 € déclarés par quinze
	 * fermes. Sur cet arrêté, 481 lignes sur 1 424 avaient un côté constaté cinq
	 * fois moins fourni que leur côté déclaré.
	 *
	 * Une ferme présente des deux côtés compte deux fois, une par source : ses deux
	 * valeurs sont deux mesures différentes du même prix — ce qu'elle affiche et ce
	 * qu'elle encaisse — et non la même voix répétée.
	 *
	 * Rend NULL quand aucune source ne porte de prix : c'est le signal que la ligne
	 * ne se publie pas.
	 */
	private static function getBlended(array $sources): ?float {

		$total = 0.0;
		$structures = 0;

		foreach($sources as [$price, $count]) {

			if($price === NULL or $count <= 0) {
				continue;
			}

			$total += $price * $count;
			$structures += $count;

		}

		return ($structures === 0) ? NULL : $total / $structures;

	}

	/**
	 * Le poids du prévisionnel, entre 0 et FORECAST_MAX_WEIGHT.
	 *
	 * Nul dès que les sources réelles réunissent FORECAST_THRESHOLD structures.
	 * En dessous il croît linéairement à mesure qu'elles se vident, pour atteindre
	 * son maximum quand il n'y a plus personne. Une marche brutale à dix
	 * structures ferait sauter le prix publié d'un jour à l'autre sans que le
	 * marché ait bougé.
	 *
	 * Nul aussi en dessous de MIN_FORECASTS prévisionnels, et c'est la même raison
	 * qui l'exige des deux côtés : trimForecasts() n'écrête pas sous ce compte, une
	 * médiane sur cinq valeurs n'ayant rien à résumer. Le poids s'appliquait pourtant
	 * dès le premier prévisionnel — les deux garde-fous n'étaient pas alignés, et le
	 * seuil bas masquait le défaut par accident. Mesuré le 25/08/2026 en montant le
	 * seuil à 40 : sur les 482 lignes que ça touchait, les 167 non écrêtées se
	 * déplaçaient de 4,21 % en moyenne contre 1,61 % pour les écrêtées, et portaient
	 * tous les extrêmes — Raisin de table doublait, de 6,39 € à 12,80 €, sur cinq
	 * prévisionnels dont un à 213 € le kilo.
	 */
	private static function getForecastWeight(int $structures, int $forecastStructures, ?float $forecastPrice, ?float $price): float {

		if($forecastPrice === NULL or $price === NULL) {
			return 0.0;
		}

		if($forecastStructures < self::MIN_FORECASTS) {
			return 0.0;
		}

		if($structures >= QuotationSetting::FORECAST_THRESHOLD) {
			return 0.0;
		}

		$missing = (QuotationSetting::FORECAST_THRESHOLD - $structures) / QuotationSetting::FORECAST_THRESHOLD;

		return round(QuotationSetting::FORECAST_MAX_WEIGHT * $missing, 4);

	}

	/**
	 * Le prix constaté : moyenne pondérée par les volumes, écrêtée aux déciles.
	 *
	 * Les deux à la fois, et dans cet ordre. Les déciles se calculent sur les prix
	 * **par structure**, une voix chacune, comme pour le déclaré — sans quoi une
	 * seule structure à gros volume fixerait à elle seule les bornes qui sont
	 * censées l'encadrer. La moyenne, elle, reste pondérée par les volumes sur les
	 * structures retenues : c'est un prix de marché, mille kilos ne valent pas un
	 * kilo.
	 *
	 * Rend [prix, volume] ou [NULL, 0].
	 */
	private static function getObserved(array $items): array {

		if($items === []) {
			return [NULL, 0.0, NULL, NULL, NULL];
		}

		$prices = array_column($items, 0);
		sort($prices);

		$low = self::percentile($prices, 0.10);
		$high = self::percentile($prices, 0.90);
		$median = self::percentile($prices, 0.50);

		$net = 0.0;
		$quantity = 0.0;

		foreach($items as [$price, $volume]) {

			if($price < $low or $price > $high or $volume <= 0) {
				continue;
			}

			$net += $price * $volume;
			$quantity += $volume;

		}

		return ($quantity > 0) ? [$net / $quantity, $quantity, $median, $low, $high] : [NULL, 0.0, NULL, NULL, NULL];

	}

	/**
	 * Écarte les prix très éloignés de la moyenne, avant l'écrêtage.
	 *
	 * Le repère est la moyenne de la série **brute** : c'est celle que le réglage
	 * nomme, et la recalculer après chaque retrait ferait dépendre le résultat de
	 * l'ordre des valeurs.
	 *
	 * ⚠️ **Il ne s'applique que s'il laisse la majorité de la série.** Au-delà, ce
	 * n'est plus une aberration qu'il écarte, c'est la série qu'il remplace par sa
	 * queue : une seule valeur énorme emporte la moyenne qui lui sert de repère, et
	 * ce sont les prix normaux qui passent sous la borne basse. Sur [10, 10, 500] à 3,
	 * la moyenne vaut 173,33 et le filtre garde 500 en écartant les deux 10 —
	 * exactement l'inverse de ce qu'on lui demande. Deux prévisionnels dont l'un vaut
	 * six fois l'autre suffisent, et le prévisionnel n'a pas de seuil de publication
	 * qui l'en protège.
	 *
	 * Ce n'est pas une précaution contre un cas rare : le repère du filtre étant la
	 * moyenne, une aberration assez grosse la déplace jusqu'à mettre les prix normaux
	 * hors bornes, et le schéma autorise des facteurs jusqu'à 1,1 où il suffit d'une
	 * série un peu étalée. Le repli couvre aussi la série entièrement écartée —
	 * [1, 1, 1, 10] à 3 —, qui ferait diviser getTrimmedMean() par zéro.
	 *
	 * ⚠️ L'ordre du tableau est conservé : getDistribution() en dépend, ChartLib
	 * lisant une série triée.
	 */
	private static function applyRatio(array $prices, ?float $high, ?float $low): array {

		if($high === NULL or $low === NULL or $prices === []) {
			return $prices;
		}

		$mean = array_sum($prices) / count($prices);

		$retained = array_filter($prices, fn($price) => ($price <= $mean * $high and $price >= $mean / $low));

		return (count($retained) * 2 <= count($prices)) ? $prices : array_values($retained);

	}

	/**
	 * La moyenne des valeurs comprises entre les deux déciles.
	 *
	 * Une poignée de saisies au décuple suffit sinon à porter la moyenne au-dessus
	 * de la fourchette qu'elle est censée résumer — mesuré sur l'ail : 27,07 € de
	 * moyenne brute pour 14,00 € de médiane et un neuvième décile à 18,50 €.
	 *
	 * ⚠️ Sous une dizaine de valeurs les déciles ne coupent presque rien, et sur
	 * une valeur unique ils ne coupent rien du tout. L'écrêtage protège des séries
	 * fournies, pas des séries maigres.
	 *
	 * ⚠️ Les deux bornes sont des valeurs de la série : au moins une est toujours
	 * retenue, y compris quand elles se rejoignent, donc la division ci-dessous ne
	 * peut pas tomber sur zéro.
	 *
	 * Les deux parts arrivent en pourcentage entier ; le rang haut se prend sur la
	 * soustraction des **entiers**, `(100 - part) / 100`, qui rend exactement le double
	 * de `0.90` là où `1 - part / 100` rend son voisin.
	 */
	private static function getTrimmedMean(array $prices, int $shareLow = QuotationSetting::TRIM_SHARE_LOW, int $shareHigh = QuotationSetting::TRIM_SHARE_HIGH): array {

		sort($prices);

		$low = self::percentile($prices, $shareLow / 100);
		$high = self::percentile($prices, (100 - $shareHigh) / 100);
		$median = self::percentile($prices, 0.50);

		$retained = array_filter($prices, fn($price) => ($price >= $low and $price <= $high));

		return [round(array_sum($retained) / count($retained), 2), $median, $low, $high];

	}

	/**
	 * La fourchette se lit aux déciles, jamais au minimum et au maximum bruts :
	 * les extrêmes sont des saisies fautives, pas des prix de marché.
	 */
	private static function percentile(array $prices, float $rank): float {

		$count = count($prices);

		// Pas d'arrondi ici : il rendait la fonction incohérente avec elle-même — le
		// cas impair rend la valeur brute — et l'arrondi appartient de toute façon à
		// l'écriture, pas au calcul.
		if($rank === 0.50 and $count % 2 === 0) {
			$middle = intdiv($count, 2);
			return ($prices[$middle - 1] + $prices[$middle]) / 2;
		}

		return $prices[(int)round($rank * ($count - 1))];

	}

	private static function insert(\ModuleModel $mElement, \Collection $cElement): void {

		$batch = new \Collection();

		foreach($cElement as $eElement) {

			$batch[] = $eElement;

			// Par paquets : une requête de cent mille lignes dépasse max_allowed_packet.
			if($batch->count() >= self::INSERT_BATCH) {
				$mElement->insert($batch);
				$batch = new \Collection();
			}

		}

		if($batch->notEmpty()) {
			$mElement->insert($batch);
		}

	}

	/**
	 * Les relevés de prix arrêtés à une date, pour une zone.
	 *
	 * La date par défaut est J-3 : le temps que les saisies du jour se posent, et
	 * qu'un producteur qui s'est trompé le matin ait pu se corriger.
	 *
	 * La liste part du référentiel et non des prix : une cotation de saison sans
	 * prix publié ici est rendue avec des résultats NULL. C'est ce qui permet à
	 * l'écran de distinguer « cette cotation n'existe pas » de « elle n'est pas
	 * publiée sur cette zone », et de garder la même liste quand on descend au
	 * département.
	 *
	 * `$quotationsOwned` garde hors saison les cotations où la structure qui regarde a
	 * un prix en cours : la saisie reste ouverte toute l'année (`SEASON_FILTER`), et un
	 * prix qu'on vient de saisir ne doit pas disparaître de l'écran qui le montre.
	 */
	/**
	 * La cotation telle que l'écran et le document la lisent, quel que soit le chemin qui l'apporte.
	 *
	 * Les prix gelés d'une collecte terminée passent par la même liste
	 * (`CollectPriceLib::getByCollect()`) : sans elle, une colonne ajoutée ici se verrait sur le
	 * relevé d'avant le gel et manquerait ensuite.
	 */
	public static function getQuotationSelection(): array {

		$select = Quotation::getSelection();
		$select['unit'] = ['singular', 'short', 'fqn'];
		$select['plant'] = ['id', 'name', 'fqn'];
		// Le nom de la filière titre chaque bloc du tableau et du document, son rang et
		// son groupe donnent leur ordre : les six de Ouvretaferme, puis celles du groupe.
		$select['sector'] = ['name', 'position', 'community'];

		return $select;

	}

	public static function getByDate(string $date, string $area = 'FR', ?int $sector = NULL, string $organic = Reference::ALL, ?int $communityId = NULL, array $quotationsOwned = []): \Collection {

		$mQuotation = Quotation::model()
			->select(self::getQuotationSelection())
			->whereStatus(Quotation::ACTIVE);

		// Le référentiel de base, plus les cotations du groupe regardé s'il y en a un.
		// Sans ce filtre, les cotations de tous les groupes s'afficheraient dans les
		// relevés de prix nationaux, sans prix et sans que personne sache d'où elles sortent.
		if($communityId === NULL) {
			$mQuotation->whereCommunity(NULL);
		} else {
			$mQuotation->or(
				fn() => $this->whereCommunity(NULL),
				fn() => $this->whereCommunity($communityId)
			);
		}

		if($sector !== NULL) {
			$mQuotation->whereSector($sector);
		}

		$cQuotationAll = $mQuotation->getCollection();

		if($cQuotationAll->empty()) {
			return new \Collection();
		}

		// Le groupe regardé lit les cotations générales avec la saison qu'il leur a donnée.
		if($communityId !== NULL) {
			CommunityQuotationLib::applySeasons(new \structure\Structure(['id' => $communityId]), $cQuotationAll);
		}

		$cReference = Reference::model()
			->select([
				'quotation', 'type', 'structures', 'price', 'confidence',
				'productPrice', 'productStructures', 'productMedian', 'productLow', 'productHigh',
				'itemPrice', 'itemQuantity', 'itemStructures', 'itemMedian', 'itemLow', 'itemHigh',
				'forecastPrice', 'forecastStructures',
			])
			->whereDate($date)
			->whereArea($area)
			->whereOrganic($organic)
			->whereQuotation('IN', $cQuotationAll->getIds())
			->getCollection();

		$results = [];

		foreach($cReference as $eReference) {

			$results[$eReference['quotation']['id']][$eReference['type']] = [
				'n' => $eReference['structures'],
				'price' => (float)$eReference['price'],
				'confidence' => $eReference['confidence'],
				'declared' => ($eReference['productPrice'] === NULL) ? NULL : (float)$eReference['productPrice'],
				// NULL quand aucune structure n'a déclaré : il n'y a alors pas de
				// fourchette, et l'écran doit le dire plutôt que d'en inventer une.
				// À défaut de déclaration, la dispersion du constaté prend le relais :
				// c'est une autre mesure, mais elle existe et elle est solide. La
				// provenance se lit à productStructures — zéro veut dire que la
				// fourchette vient des ventes, et l'écran doit le dire.
				'median' => self::getFallback($eReference, 'Median'),
				'min' => self::getFallback($eReference, 'Low'),
				'max' => self::getFallback($eReference, 'High'),
				'itemMedian' => ($eReference['itemMedian'] === NULL) ? NULL : (float)$eReference['itemMedian'],
				'itemMin' => ($eReference['itemLow'] === NULL) ? NULL : (float)$eReference['itemLow'],
				'itemMax' => ($eReference['itemHigh'] === NULL) ? NULL : (float)$eReference['itemHigh'],
				'observed' => ($eReference['itemPrice'] === NULL) ? NULL : (float)$eReference['itemPrice'],
				'quantity' => ($eReference['itemQuantity'] === NULL) ? NULL : (float)$eReference['itemQuantity'],
				'forecast' => ($eReference['forecastPrice'] === NULL) ? NULL : (float)$eReference['forecastPrice'],
			];

		}

		$month = (int)date('n', strtotime($date));
		$published = self::getPublished($date, $organic, ($communityId === NULL) ? QuotationSetting::COUNTRY_SPLIT : (string)$communityId);
		$cQuotation = new \Collection();

		foreach($cQuotationAll as $eQuotation) {

			$result = $results[$eQuotation['id']] ?? [];

			// Hors saison, une cotation ne figure que si elle est publiée au niveau
			// national — pas si elle l'est ici. Sur la zone regardée, l'absence tient
			// alors au calendrier et non au nombre de répondants ; se fier à la zone
			// ferait changer la liste de forme à chaque changement de département,
			// ce qu'on cherche justement à éviter.
			if(
				in_array($month, (array)$eQuotation['seasonMonths'], TRUE) === FALSE and
				isset($published[$eQuotation['id']]) === FALSE and
				in_array($eQuotation['id'], $quotationsOwned, TRUE) === FALSE
			) {
				continue;
			}

			$eQuotation['resultPrivate'] = $result[Reference::PRIVATE] ?? NULL;
			$eQuotation['resultPro'] = $result[Reference::PRO] ?? NULL;

			$cQuotation[$eQuotation['id']] = $eQuotation;

		}

		return SuggestionLib::sortByPlant($cQuotation);

	}

	/**
	 * Le nombre de cotations que getByDate() liste au national, sans filière : actives, du référentiel
	 * de base, de saison au mois du relevé ou publiées au national dans l'année qui précède.
	 * La liste ne dépend pas de la zone, qui ne choisit que les prix.
	 */
	public static function countByDate(string $date): int {

		$month = (int)date('n', strtotime($date));
		// Citée hors des closures : or() les lie au modèle, où self:: ne désigne plus ce Lib.
		$published = self::wherePublished(new ReferenceModel(), $date, Reference::ALL, QuotationSetting::COUNTRY_SPLIT)->getSql();

		return Quotation::model()
			->whereStatus(Quotation::ACTIVE)
			->whereCommunity(NULL)
			->or(
				fn() => $this->where('JSON_CONTAINS(m1.seasonMonths, \''.$month.'\')'),
				fn() => $this->whereId('IN', $published)
			)
			->count();

	}

	public static function getByAreas(string $date, string $level, array $areas, string $type, string $organic): \Collection {

		if($areas === []) {
			return new \Collection();
		}

		// Un seul IN : un second, sur les cotations, fait prendre à MySQL l'index unique au lieu de
		// celui qui commence par `area`, et le coût est multiplié par douze.
		return Reference::model()
			->select(['quotation' => ['id', 'name', 'sector' => ['name', 'position', 'community'], 'plant' => ['id', 'name', 'fqn'], 'unit' => ['id', 'short', 'singular']], 'area', 'price', 'confidence'])
			->whereArea('IN', $areas)
			->whereLevel($level)
			->whereDate($date)
			->whereType($type)
			->whereOrganic($organic)
			->getCollection();

	}

	public static function getByLevel(string $date, string $level, string $type, string $organic = Reference::ALL): \Collection {

		return Reference::model()
			->select(['quotation' => ['id', 'name', 'sector' => ['name', 'position', 'community'], 'plant' => ['id', 'name', 'fqn'], 'unit' => ['id', 'short', 'singular']], 'area', 'level', 'price', 'productPrice', 'structures', 'confidence'])
			->whereDate($date)
			->whereLevel('IN', [$level, Reference::COUNTRY])
			->whereType($type)
			->whereOrganic($organic)
			->getCollection();

	}

	/**
	 * La date que l'arrêté du jour **devrait** porter.
	 *
	 * Théorique : elle se calcule sans regarder la base. C'est ce qu'il faut au cron,
	 * qui décide quel jour calculer — mais jamais à un écran, qui doit lire une date
	 * qui existe. Voir getLastDate().
	 */
	public static function getCurrentDate(): string {
		return \Clock::now()->modify('-'.QuotationSetting::REFERENCE_DELAY.' day')->format('Y-m-d');
	}

	/**
	 * Le dernier arrêté réellement posé, à cette date ou avant.
	 *
	 * Un cron manqué, un rattrapage en retard, et `getCurrentDate()` désigne un jour
	 * vide : la lecture ne rend alors rien, **sans erreur**. Mesuré en dev, où le
	 * dernier arrêté était au 11 et la date théorique au 12 — le garde-fou de saisie
	 * ne s'affichait plus du tout, et la carte d'un groupe annonçait « relevé du 12 »
	 * au-dessus de « 0 cotation publiée ».
	 *
	 * Rend la date théorique quand la table est vide : il n'y a alors rien à afficher
	 * de toute façon, et un NULL obligerait chaque appelant à s'en occuper.
	 */
	public static function getLastDate(?string $date = NULL): string {

		$date = $date ?? self::getCurrentDate();

		$eReference = Reference::model()
			->select(['date'])
			->whereLevel(Reference::COUNTRY)
			->whereDate('<=', $date)
			->sort(['date' => SORT_DESC])
			->get();

		return $eReference->empty() ? $date : $eReference['date'];

	}

	/**
	 * Les prix déclarés un à un, pour l'histogramme de distribution.
	 *
	 * Lus dans `ReferenceDaily`, qui garde le détail par structure `DAILY_RETENTION` jours. C'est
	 * la seule table qui porte les valeurs individuelles : `Reference` n'a que la
	 * médiane et les déciles, et une distribution ne se reconstitue pas depuis un
	 * agrégat.
	 *
	 * ⚠️ **Seuls les arrêtés d'au plus `DAILY_RETENTION` jours sont servis.** Le passé se
	 * parcourt en **semaines**, une semaine étant représentée par son dernier arrêté : seules
	 * les semaines que la rétention couvre gardent leur détail, les plus anciennes l'ont perdu.
	 * L'écran le sait par `isWithinRetention()` et le dit, plutôt que d'afficher un graphique vide.
	 */
	public static function getDistribution(Quotation $eQuotation, string $date, string $area, string $type, string $organic = Reference::ALL): array {

		$mReferenceDaily = ReferenceDaily::model()
			->select(['productPrice', 'active'])
			->whereDate($date)
			->whereQuotation($eQuotation)
			->whereType($type)
			->whereArea($area)
			->whereProductPrice('!=', NULL);

		// ReferenceDaily porte le mode réel de chaque structure, sans ligne « tous » :
		// l'absence de filtre *est* le mode « tous ».
		if($organic !== Reference::ALL) {
			$mReferenceDaily->whereOrganic(($organic === Reference::YES) ? ReferenceDaily::YES : ReferenceDaily::NO);
		}

		$cReferenceDaily = $mReferenceDaily->getCollection();
		$level = QuotationSetting::getLevel($area);

		// Le seuil se compte en structures déclarantes et non en prix pondérés : l'activité
		// comptant double, dix prix peuvent venir de cinq fermes seulement. Et le prix publié
		// mêle ventes et catalogue, il peut donc passer son seuil sans que les déclarations
		// le passent.
		if($cReferenceDaily->count() < self::getMinimum($level, $area)) {
			return [];
		}

		$prices = self::getWeightedPrices($cReferenceDaily);

		// Le même filtre qu'à l'agrégation, sinon les déciles de l'histogramme ne
		// retombent pas sur la fourchette publiée juste à côté.
		[, , $ratioHigh, $ratioLow] = self::getTrimming($level, $area);

		$prices = self::applyRatio($prices, $ratioHigh, $ratioLow);

		sort($prices);

		return $prices;

	}

	/**
	 * Une série de prix déclarés, chacun répété selon son poids.
	 *
	 * L'activité récente compte double, comme à l'agrégation : sans ça, l'histogramme
	 * afficherait des déciles qui ne retombent pas sur la fourchette publiée juste à
	 * côté, et le lecteur y verrait une incohérence plutôt qu'une pondération.
	 *
	 * ⚠️ Ce n'est pas la pondération de aggregate() : celle-là pose un poids scalaire
	 * qu'un seul parcours éclate dans les paniers de chaque zone et de chaque mode, et
	 * elle ne peut pas lire ReferenceDaily, qui est sa propre sortie — c'est ce qui rend
	 * possible le rejeu d'un arrêté au-delà de la rétention du détail. La règle commune
	 * aux deux tient dans ACTIVITY_WEIGHT, et nulle part ailleurs.
	 */
	private static function getWeightedPrices(iterable $cReferenceDaily): array {

		$prices = [];

		foreach($cReferenceDaily as $eReferenceDaily) {

			$weight = $eReferenceDaily['active'] ? QuotationSetting::ACTIVITY_WEIGHT : 1;

			for($repeat = 0; $repeat < $weight; $repeat++) {
				$prices[] = (float)$eReferenceDaily['productPrice'];
			}

		}

		return $prices;

	}

	/**
	 * Si cette date est encore dans la fenêtre de rétention du détail par structure.
	 *
	 * Elle regarde le **calendrier**, jamais le contenu : une date dans la fenêtre
	 * peut très bien ne porter aucune ligne. Nommée `hasDistribution()` auparavant,
	 * elle promettait une distribution et mesurait une date — d'où un script de
	 * diagnostic qui affichait « détail disponible : true » au-dessus de « aucune
	 * déclaration », deux affirmations vraies qui ne parlaient pas de la même chose.
	 */
	public static function isWithinRetention(string $date): bool {

		return ($date >= \Clock::now()->modify('-'.self::DAILY_RETENTION.' day')->format('Y-m-d'));

	}

	/**
	 * Ce que des réglages non enregistrés changeraient aux prix publiés d'un groupe.
	 *
	 * Une prévisualisation : elle n'écrit rien, et le groupe qu'elle reçoit peut très
	 * bien ne pas être celui de la base — c'est même le cas courant, l'écran la
	 * recalculant à chaque frappe.
	 *
	 * ⚠️ Elle ne vaut que pour l'arrêté servi : le détail par structure est purgé au
	 * bout de DAILY_RETENTION jours, et sans lui il n'y a plus de série à refiltrer.
	 * L'appelant le dit à l'écran plutôt que de rendre un tableau vide.
	 *
	 * ⚠️ Elle rejoue la seule part **déclarée** du prix. Le prix publié y mêle le
	 * constaté et le prévisionnel (getBlended(), getForecastWeight()), que le détail
	 * conservé ne permet pas de reconstituer : l'écart annoncé est donc celui de la
	 * part que ces réglages gouvernent, et il se lit sur le prix déclaré publié.
	 *
	 * Rend une ligne par cotation dont ce prix bouge, la plus déplacée en premier.
	 */
	public static function simulateCommunity(\structure\Structure $eStructureCommunity, \structure\Community $eCommunity, string $date): array {

		$area = (string)$eStructureCommunity['id'];

		// La portée de l'écran du groupe, et non les quatre couples circuit × mode qu'un
		// arrêté calcule : ses adhérents lisent la vente directe tous modes confondus, et
		// une même cotation répétée quatre fois se lirait comme quatre désaccords. Le
		// filtre, lui, s'applique bien aux quatre.
		$cReference = Reference::model()
			->select([
				'quotation' => ['name', 'unit' => ['short', 'singular']],
				'productPrice', 'productStructures',
			])
			->whereDate($date)
			->whereLevel(Reference::COMMUNITY)
			->whereArea($area)
			->whereType(Reference::PRIVATE)
			->whereOrganic(Reference::ALL)
			->whereProductPrice('!=', NULL)
			->getCollection();

		if($cReference->empty()) {
			return [];
		}

		// Une seule lecture du détail, bornée par les cotations publiées et par le
		// circuit : sans elles, la sélection ne prend de son index que la date, soit
		// tout l'arrêté du parc.
		$cReferenceDaily = ReferenceDaily::model()
			->select(['quotation', 'productPrice', 'active'])
			->whereDate($date)
			->whereQuotation('IN', $cReference->getColumnCollection('quotation')->getIds())
			->whereType(Reference::PRIVATE)
			->whereLevel(Reference::COMMUNITY)
			->whereArea($area)
			->whereProductPrice('!=', NULL)
			->getCollection();

		$series = [];

		foreach($cReferenceDaily as $eReferenceDaily) {
			$series[$eReferenceDaily['quotation']['id']][] = $eReferenceDaily;
		}

		[$shareLow, $shareHigh, $ratioHigh, $ratioLow] = self::getTrimmingByCommunity($eCommunity);

		$rows = [];

		foreach($cReference as $eReference) {

			$prices = self::getWeightedPrices($series[$eReference['quotation']['id']] ?? []);

			if($prices === []) {
				continue;
			}

			$filtered = self::applyRatio($prices, $ratioHigh, $ratioLow);

			[$after] = self::getTrimmedMean($filtered, $shareLow, $shareHigh);

			$before = (float)$eReference['productPrice'];

			// Au centime, qui est la précision publiée : en deçà, la ligne dirait qu'un prix
			// a bougé et afficherait deux fois le même montant. La tolérance coïncide
			// aujourd'hui avec l'égalité stricte, `getTrimmedMean()` arrondissant déjà à deux
			// décimales et la colonne n'en portant pas plus — elle tient pour le jour où l'un
			// des deux cessera d'être vrai, et le test le dit plutôt que de le prouver.
			if(abs($after - $before) < 0.005) {
				continue;
			}

			$rows[] = [
				'eQuotation' => $eReference['quotation'],
				'structures' => $eReference['productStructures'],
				'dropped' => count(array_filter(
					$series[$eReference['quotation']['id']],
					fn(ReferenceDaily $eReferenceDaily) => in_array((float)$eReferenceDaily['productPrice'], $filtered, TRUE) === FALSE
				)),
				'mean' => array_sum($prices) / count($prices),
				'before' => $before,
				'after' => $after,
			];

		}

		usort($rows, fn($first, $second) => abs($second['after'] - $second['before']) <=> abs($first['after'] - $first['before']));

		return $rows;

	}

	/**
	 * Les relevés de prix d'un groupe à une date.
	 *
	 * Le référentiel de base plus les cotations que le groupe a ajoutées, moins ce
	 * qu'il a choisi de masquer. L'exclusion se joue **ici et non au calcul** :
	 * `Reference` n'étant jamais recalculée, ne pas calculer une cotation exclue
	 * rendrait l'exclusion définitive pour la période, et le groupe ne pourrait plus
	 * se raviser.
	 */
	public static function getByCommunity(\structure\Structure $eStructureCommunity, string $date, array $exclusions = []): \Collection {

		return self::getByDate($date, (string)$eStructureCommunity['id'], organic: Reference::ALL, communityId: $eStructureCommunity['id'])
			->find(fn(Quotation $eQuotation) => isset($exclusions[$eQuotation['id']]) === FALSE);

	}

	/**
	 * Les prix d'une collecte sur toute sa grille : le réseau et chacun de ses départements, tous
	 * modes de production confondus puis en bio et hors bio. C'est ce que le gel et la
	 * reconstruction enregistrent, et ce que la page d'une collecte et son onglet Régions relisent
	 * ensuite.
	 *
	 * Un département se calcule comme le réseau, sur le même périmètre et avec les mêmes réglages.
	 *
	 * Rend [zone][mode] => cotations, une zone ou un mode sans aucun prix publié étant absent.
	 */
	public static function getGridByCollect(Collect $eCollect, array $exclusions, bool $outside): array {
		return self::calculateCollect($eCollect, $exclusions, $outside)[0];
	}

	/**
	 * Ce que le gel enregistre pour une variante : sa grille, le nombre de fermes hors réseau qui y
	 * déclarent au moins un prix, et les producteurs de chaque zone (`getCollectRespondents()`).
	 */
	public static function getFreezeByCollect(Collect $eCollect, array $exclusions, bool $outside): array {
		return self::calculateCollect($eCollect, $exclusions, $outside);
	}

	/**
	 * Le calcul d'une variante, sur les réponses que le gel a copiées (`CollectDaily`) et avec les
	 * réglages posés sur la collecte : c'est la même lecture au gel et à chaque reconstruction, une
	 * fois le détail du jour purgé.
	 *
	 * Les cotations sont celles que le réseau publie à la date d'évaluation, moins celles qu'il
	 * exclut au moment du calcul : un réseau qui exclut une cotation après le gel la retire de son
	 * relevé en le reconstruisant, et la copie, qui ne tient pas compte des exclusions, la lui rend
	 * s'il se ravise.
	 *
	 * Rend [prix, fermes hors réseau retenues, producteurs par zone].
	 */
	private static function calculateCollect(Collect $eCollect, array $exclusions, bool $outside): array {

		if($eCollect->acceptPrices() === FALSE) {
			throw new \NotExpectedAction('Collect still open');
		}

		$eCollect->expects(['minimum', 'trimLow', 'trimHigh', 'ratioHigh', 'ratioLow']);

		// Un seuil absent publierait toute cotation, une ferme suffisant à en faire un prix : une
		// collecte gelée sans réglages ne se calcule plus.
		if($eCollect['minimum'] === NULL) {
			throw new \NotExpectedAction('Collect without settings');
		}

		$eStructureCommunity = $eCollect['community'];
		$area = (string)$eStructureCommunity['id'];

		$cQuotation = self::getByCollectQuotations($eCollect, $exclusions);

		if($cQuotation->empty()) {
			return [[], 0, []];
		}

		[$series, $outsideStructures] = self::getCollectSeries($eCollect, $area, $cQuotation->getIds(), $outside);

		$minimum = $eCollect['minimum'];
		$shareLow = $eCollect['trimLow'];
		$shareHigh = $eCollect['trimHigh'];
		$ratioHigh = $eCollect['ratioHigh'];
		$ratioLow = $eCollect['ratioLow'];

		$prices = [];

		foreach($series as $zone => $seriesByOrganic) {

			// Une clé de tableau numérique devient un entier : le réseau `'6325'` revient en `6325`.
			$zone = (string)$zone;

			foreach($seriesByOrganic as $organic => $seriesByType) {

				$cQuotationPriced = new \Collection();

				foreach($cQuotation as $eQuotation) {

					$results = [];

					foreach([Reference::PRIVATE, Reference::PRO] as $type) {

						$structures = count($seriesByType[$type][$eQuotation['id']] ?? []);

						// Le seuil se juge sur les structures réelles et non sur la série pondérée, comme à
						// l'arrêté : deux adhérentes pèsent quatre voix mais restent deux avis.
						if($structures < $minimum) {
							continue;
						}

						$pricesWeighted = self::getWeightedPrices($seriesByType[$type][$eQuotation['id']]);

						// Le ratio d'abord, l'écrêtage ensuite : dans l'autre sens l'écrêtage a déjà retiré
						// la valeur aberrante, et le ratio ne trouve plus rien à écarter.
						$weighted = self::applyRatio($pricesWeighted, $ratioHigh, $ratioLow);

						[$price, $median, $low, $high] = self::getTrimmedMean($weighted, $shareLow, $shareHigh);

						// Les extrêmes se lisent avant le ratio, qui écarte lui aussi des prix : ils disent
						// ce que les deux ensemble ont retiré. La pondération ne change ni l'un ni l'autre.
						$results[$type] = [
							'n' => $structures,
							'price' => $price,
							'median' => $median,
							'min' => $low,
							'max' => $high,
							'lowest' => min($pricesWeighted),
							'highest' => max($pricesWeighted),
						];

					}

					if($results === []) {
						continue;
					}

					// Une copie par case de la grille : la même cotation porte un résultat différent
					// dans chaque zone et chaque mode.
					$eQuotationPriced = clone $eQuotation;
					$eQuotationPriced['resultPrivate'] = $results[Reference::PRIVATE] ?? NULL;
					$eQuotationPriced['resultPro'] = $results[Reference::PRO] ?? NULL;

					$cQuotationPriced[$eQuotation['id']] = $eQuotationPriced;

				}

				if($cQuotationPriced->notEmpty()) {
					$prices[$zone][$organic] = $cQuotationPriced;
				}

			}

		}

		return [$prices, $outsideStructures, array_intersect_key(self::getCollectRespondents($series), $prices)];

	}

	/**
	 * Les producteurs de chaque zone, tous modes de production confondus : par circuit et les deux
	 * ensemble, une ferme qui vend sur les deux circuits ne comptant qu'une fois. Toute la série de la
	 * zone, y compris les cotations restées sous le seuil, comme le relevé national
	 * (`ResultLib::getRespondents()`) : le chiffre dit qui a répondu, pas qui est publié.
	 *
	 * Une ligne porte une ferme ou une réponse sans compte, jamais les deux.
	 */
	private static function getCollectRespondents(array $series): array {

		$respondents = [];

		foreach($series as $zone => $seriesByOrganic) {

			$all = [];
			$byType = [Reference::PRIVATE => [], Reference::PRO => []];

			foreach($seriesByOrganic[Reference::ALL] as $type => $seriesByQuotation) {

				foreach($seriesByQuotation as $rows) {

					foreach($rows as $eCollectDaily) {

						$key = $eCollectDaily['structure']->notEmpty()
							? 'structure-'.$eCollectDaily['structure']['id']
							: 'response-'.$eCollectDaily['response']['id'];

						$all[$key] = TRUE;
						$byType[$type][$key] = TRUE;

					}

				}

			}

			$respondents[$zone] = [
				'respondents' => count($all),
				'respondentsPrivate' => count($byType[Reference::PRIVATE]),
				'respondentsPro' => count($byType[Reference::PRO]),
			];

		}

		return $respondents;

	}

	/**
	 * Les cotations qu'une collecte calcule : celles que le réseau publie à sa date d'évaluation,
	 * dans les filières de la collecte.
	 */
	private static function getByCollectQuotations(Collect $eCollect, array $exclusions): \Collection {

		$cQuotation = self::getByCommunity($eCollect['community'], $eCollect->getValuationDate(), $exclusions);

		if($eCollect['cSector']->notEmpty()) {
			$sectorIds = $eCollect['cSector']->getIds();
			$cQuotation = $cQuotation->find(fn(Quotation $eQuotation) => in_array($eQuotation['sector']['id'], $sectorIds, TRUE));
		}

		return $cQuotation;

	}

	/**
	 * Le détail par structure qu'une collecte retient, que le gel copie dans `CollectDaily` : le
	 * réseau et ses départements, et les fermes hors réseau, pour que les deux variantes et chacune
	 * des reconstructions se calculent sur la même copie. Les exclusions du réseau n'y entrent pas,
	 * le calcul les applique à son heure (`calculateCollect()`).
	 *
	 * Deux populations et non une : les fermes rattachées que le périmètre retient, et les réponses
	 * sans compte que ce même périmètre retient par leur département. Ce sont celles que compte le
	 * `util-counter` posé au-dessus du tableau ; une autre lecture afficherait un nombre de fermes
	 * qui ne serait pas le sien.
	 *
	 * Une troisième : les fermes hors réseau qui partagent leurs prix avec la mercuriale générale,
	 * lues sur leur ligne de département. Une ligne `DEPARTMENT` n'existe que pour une ferme qui
	 * partage, c'est donc elle qui porte le consentement. Tous les membres du réseau en sont écartés,
	 * pas seulement ceux du périmètre : un membre qu'un sous-groupe laisse dehors, ou qui ne partage
	 * pas avec le réseau, ne rentre pas par la mercuriale générale.
	 *
	 * La sélection est bornée par les cotations et par le niveau : sans elles, elle ne prend de son
	 * index que la date, soit tout le détail du parc pour ce jour.
	 */
	public static function getCollectRows(Collect $eCollect): \Collection {

		if($eCollect->acceptPrices() === FALSE) {
			throw new \NotExpectedAction('Collect still open');
		}

		$eStructureCommunity = $eCollect['community'];

		$date = $eCollect->getValuationDate();
		$area = (string)$eStructureCommunity['id'];

		$cQuotation = self::getByCollectQuotations($eCollect, []);

		if($cQuotation->empty()) {
			return new \Collection();
		}

		[$cStructureMember, $cResponseCommunity] = CollectLib::getPopulations($eStructureCommunity, $eCollect);

		[$cStructure, $cResponse] = CollectLib::applyScope(
			$eCollect,
			$cStructureMember,
			$cResponseCommunity,
			new \Collection()
		);

		$departments = ($eCollect['departments'] !== []) ? $eCollect['departments'] : CollectLib::getDepartments($eStructureCommunity);

		// Une collecte en bio ne retient que les lignes en bio, à tous les niveaux : celles des
		// fermes hors réseau, et celles du réseau, dont le mode est celui du jour où elle se lit.
		$mReferenceDaily = ReferenceDaily::model()
			->select(['quotation', 'type', 'level', 'area', 'organic', 'structure', 'response', 'productPrice', 'active'])
			->whereDate($date)
			->whereQuotation('IN', $cQuotation->getIds())
			->whereProductPrice('!=', NULL)
			->whereOrganic(ReferenceDaily::YES, if: $eCollect['organic'] === Collect::YES);

		$wheres = [
			fn() => $this
				->whereLevel('IN', [Reference::COMMUNITY, Reference::COMMUNITY_DEPARTMENT])
				->or(
					fn() => $this->whereArea($area),
					fn() => $this->whereArea('LIKE', $area.'-%')
				)
		];

		if($departments !== []) {
			$wheres[] = fn() => $this
				->whereLevel(Reference::DEPARTMENT)
				->whereArea('IN', $departments);
		}

		$mReferenceDaily->or(...$wheres);

		return $mReferenceDaily
			->getCollection()
			->find(function(ReferenceDaily $eReferenceDaily) use($cStructureMember, $cStructure, $cResponse): bool {

				if($eReferenceDaily['level'] === ReferenceDaily::DEPARTMENT) {
					return ($cStructureMember->offsetExists($eReferenceDaily['structure']['id']) === FALSE);
				}

				return $eReferenceDaily['structure']->notEmpty()
					? $cStructure->offsetExists($eReferenceDaily['structure']['id'])
					: $cResponse->offsetExists($eReferenceDaily['response']['id']);

			});

	}

	/**
	 * Les réponses copiées d'une collecte, groupées par zone, par mode, par circuit puis par
	 * cotation, et le nombre de fermes hors réseau qui y entrent.
	 *
	 * Une ferme hors réseau compte dans le réseau et dans le département du réseau où elle se
	 * trouve. Une ligne sans mode de production ne compte que dans `ALL` : on ne sait pas de quel
	 * côté la ranger.
	 *
	 * Une région se calcule comme un département, sur ses propres réponses, une médiane ne
	 * s'agrégeant pas. Elle ne se calcule que dès deux régions : seule, elle redirait le réseau.
	 */
	private static function getCollectSeries(Collect $eCollect, string $area, array $quotationIds, bool $outside): array {

		$series = [];
		$structuresOutside = [];

		$cCollectDaily = CollectDailyLib::getByCollect($eCollect, $quotationIds, $outside);

		$regions = [];

		foreach($cCollectDaily as $eCollectDaily) {

			$region = self::getCollectRegion($eCollectDaily);

			if($region !== NULL) {
				$regions[$region] = TRUE;
			}

		}

		foreach($cCollectDaily as $eCollectDaily) {

			if($eCollectDaily['level'] === CollectDaily::DEPARTMENT) {

				$structuresOutside[$eCollectDaily['structure']['id']] = TRUE;

				$zones = [$area, QuotationSetting::getCommunityArea($eCollect['community']['id'], $eCollectDaily['area'])];

			} else {
				$zones = [$eCollectDaily['area']];
			}

			$region = (count($regions) >= 2) ? self::getCollectRegion($eCollectDaily) : NULL;

			if($region !== NULL) {
				$zones[] = QuotationSetting::getCommunityRegionArea($eCollect['community']['id'], $region);
			}

			$organics = [Reference::ALL];

			if($eCollectDaily['organic'] !== NULL) {
				$organics[] = match($eCollectDaily['organic']) {
					CollectDaily::YES => Reference::YES,
					CollectDaily::NO => Reference::NO,
				};
			}

			foreach($zones as $zone) {
				foreach($organics as $organic) {
					$series[$zone][$organic][$eCollectDaily['type']][$eCollectDaily['quotation']['id']][] = $eCollectDaily;
				}
			}

		}

		return [$series, count($structuresOutside)];

	}

	/**
	 * La région ouverte à la lecture où se trouve une réponse copiée. Une ligne du réseau seul ne
	 * dit pas de département, et l'outre-mer, fermé à la lecture, n'a pas de relevé à part.
	 */
	private static function getCollectRegion(CollectDaily $eCollectDaily): ?string {

		$department = match($eCollectDaily['level']) {
			CollectDaily::COMMUNITY => NULL,
			CollectDaily::COMMUNITY_DEPARTMENT => QuotationSetting::splitCommunityArea($eCollectDaily['area'])[1],
			CollectDaily::DEPARTMENT => $eCollectDaily['area'],
		};

		if($department === NULL) {
			return NULL;
		}

		$region = QuotationSetting::getRegionByDepartment($department);

		return in_array($region, QuotationSetting::REGIONS_CLOSED, TRUE) ? NULL : $region;

	}

	/**
	 * Le prix de référence du jour de chaque cotation, pour encadrer la saisie.
	 *
	 * Pris au niveau national et tous modes confondus : c'est un garde-fou contre
	 * la faute de frappe et l'erreur d'unité, pas une comparaison. Le restreindre à
	 * la zone de la structure le rendrait absent là où elle est seule, c'est-à-dire
	 * précisément là où personne ne relèverait sa saisie.
	 *
	 * Rend [quotationId][type] => prix.
	 */
	public static function getGuardPrices(array $quotationIds, ?string $date = NULL): array {

		if($quotationIds === []) {
			return [];
		}

		// L'arrêté réellement posé, et non la date théorique : sans ça le garde-fou
		// disparaît en silence dès qu'un cron a manqué.
		$date = self::getLastDate($date);

		$cReference = Reference::model()
			->select(['quotation', 'type', 'price'])
			->whereDate($date)
			->whereArea(QuotationSetting::COUNTRY_SPLIT)
			->whereOrganic(Reference::ALL)
			->whereQuotation('IN', $quotationIds)
			->getCollection();

		$prices = [];

		foreach($cReference as $eReference) {
			$prices[$eReference['quotation']['id']][$eReference['type']] = (float)$eReference['price'];
		}

		return $prices;

	}

	/**
	 * Les cotations publiées au niveau national jusqu'à une date.
	 *
	 * Le national est le sur-ensemble de toutes les zones : ce qu'aucun département
	 * ne publie peut l'être ici, l'inverse est impossible.
	 *
	 * **Jusqu'à** la date et non à la date exacte. Ce compte ne sert qu'à décider
	 * quelles cotations hors saison restent affichables, et ce qu'on vient lire en
	 * dépliant est leur **dernier** prix connu — « à combien se vendait le poireau en
	 * mars ». Or une cotation hors saison n'est presque jamais publiée le jour même,
	 * par définition : mesuré le 25/08/2026, 38 cotations hors saison en août et zéro
	 * publiée ce jour-là. La garde écartait donc les 38, le repli n'avait rien à
	 * replier, et l'affichage des prix hors saison avait disparu sans que rien ne
	 * casse.
	 *
	 * Bornée à un an en arrière, et pas seulement par prudence : un prix arrêté il y a
	 * dix-huit mois ne renseigne plus sur une saison. La borne garde aussi la requête
	 * finie — sans elle, le regroupement porterait sur tout l'historique national à
	 * chaque chargement, et cette table dépasse le million de lignes en production.
	 */
	private static function getPublished(string $date, string $organic, string $area): array {

		$cReference = self::wherePublished(Reference::model(), $date, $organic, $area)
			->group(['quotation'])
			->getCollection();

		return array_flip($cReference->getColumnCollection('quotation')->getIds());

	}

	/**
	 * Les cotations publiées sur la zone dans l'année qui précède la date. Une seule écriture pour
	 * getPublished(), qui en lit la liste, et countByDate(), qui la cite en sous-requête :
	 * les deux décident ensemble de ce que getByDate() liste hors saison.
	 */
	private static function wherePublished(ReferenceModel $mReference, string $date, string $organic, string $area): ReferenceModel {

		$from = new \DateTime($date)->modify('-1 year')->format('Y-m-d');

		return $mReference
			->select(['quotation'])
			->whereDate('BETWEEN', new \Sql($mReference->format($from).' AND '.$mReference->format($date)))
			->whereArea($area)
			->whereOrganic($organic);

	}

	/**
	 * La valeur du déclaré, ou celle du constaté à défaut.
	 */
	private static function getFallback(Reference $eReference, string $suffix): ?float {

		$value = $eReference['product'.$suffix] ?? $eReference['item'.$suffix];

		return ($value === NULL) ? NULL : (float)$value;

	}

}
?>
