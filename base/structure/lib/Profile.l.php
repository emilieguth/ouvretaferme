<?php
namespace structure;

/**
 * Ce que la fiche d'une ferme prépare et que ni un Lib de module ni une page ne portent : la ferme
 * lue avec les colonnes de sa fiche (`getByIdForProfile()`, pour www et la communauté), les ateliers
 * du rail des membres, et le voisinage.
 */
class ProfileLib {

	use \Notifiable;

	// Le lieu d'une ferme sur une carte qui en montre plusieurs se lit au centième de degré, environ 1 km, comme dans
	// la recherche de circuitscourts.fr (`\local\SearchLib::PRECISION`, et sa raison) : le point exact de la fiche
	// désigne souvent la maison, et une carte le livre pour toutes les fermes à la fois.
	const PRECISION = 2;

	/**
	 * Les fermes ouvertes par un suivi, par compte (`getFollowedIds()`).
	 *
	 * @var array<int, int[]>
	 */
	private static array $followedByUser = [];

	/**
	 * Les identifiants des fermes dont un gérant suit `$eUser`, que `Structure::canReadProfile()` lui ouvre quand leur
	 * fiche s'ouvre aux groupes. Le suivi vit dans la communauté, qui répond par l'événement `getProfileFollowed`, en
	 * une requête pour toutes les fermes, une fois par compte.
	 *
	 * Rien pour un visiteur, ni sous une borne (jeton de l'API, session ouverte depuis une autre instance) : une borne
	 * restreint des adhésions, et un suivi n'en est pas une.
	 *
	 * @return int[]
	 */
	public static function getFollowedIds(\user\User $eUser): array {

		if(
			$eUser->empty() or
			\user\ConnectionLib::getRestrictedStructures() !== NULL or
			\user\ConnectionLib::getRestrictedScopes() !== NULL
		) {
			return [];
		}

		// Un tableau par observateur, mis bout à bout. La clé est le compte seul : une borne rend [] plus haut.
		return self::$followedByUser[$eUser['id']] ??= array_merge([], ...self::notify('getProfileFollowed', $eUser));

	}

	// Si un gérant de cette ferme suit le lecteur en ligne, le dernier chemin de `Structure::canReadProfile()`.
	public static function isOpenedByFollow(Structure $eStructure): bool {
		return in_array($eStructure['id'], self::getFollowedIds(\user\ConnectionLib::getOnline()), TRUE);
	}

	// Vidé à chaque suivi posé ou retiré, pour qu'un même processus relise.
	public static function clearCache(): void {
		self::$followedByUser = [];
	}

	/**
	 * Ce qu'une ferme montre d'elle à côté de son nom, sa commune, son année d'installation et son logo, suit sa fiche :
	 * une fiche que le lecteur en ligne ne lit pas (`Structure::canReadProfile()`) ne laisse que le nom, ce que promet
	 * le réglage « Personne » à la ferme. Le dessin qui remplace un logo absent dirait sa production : il cède au
	 * dessin neutre. Toute vue qui montre une ferme à un autre lecteur que ses membres y passe la ferme avant de la
	 * rendre : dans la communauté, la page d'un membre, « Fermes et membres », les instantanés et les itinéraires. Le
	 * voisinage, lui, l'écarte (`getNeighbours()`). Rien ne s'écrit en base.
	 */
	public static function hideUnreadProfile(Structure $eStructure): void {

		if(
			$eStructure->empty() or
			$eStructure->canReadProfile()
		) {
			return;
		}

		$eStructure['legalCity'] = NULL;
		$eStructure['startedAt'] = NULL;
		$eStructure['logo'] = NULL;
		$eStructure['defaultLogo'] = 'none';

	}

	/**
	 * La ferme d'une fiche, lue par la fiche de www comme par celle de la communauté : une seule sélection pour les
	 * deux, qui est la borne de ce qu'une page lue de l'extérieur fait descendre.
	 *
	 * ⚠️ Sélection explicite plutôt que `Structure::getSelection()` : celle-ci fait descendre siret, legalEmail,
	 * subscription, consentData et les adresses légales, et porte une entrée paresseuse dont la closure ouvre la base
	 * de la ferme. Garantir la borne par une omission ne la garantit pas.
	 */
	public static function getByIdForProfile(int $id): Structure {

		return StructureLib::getById($id, [
			'id', 'name', 'logo', 'defaultLogo', 'banner', 'description', 'legalCity',
			'startedAt', 'organic', 'qualities',
			'type', 'status', 'producerType', 'parent', 'profileVisibility'
		]);

	}

	/**
	 * Les fermes dont le lecteur en ligne peut lire la fiche, avec le département de leur système (`department`, NULL
	 * sans système ni point), rangées par nom. Ce sont les fermes à la fiche ouverte à tous, plus celles que ce lecteur lit
	 * comme membre, par un groupe ou parce qu'un de leurs gérants le suit.
	 *
	 * ⚠️ La requête ne décide de rien : elle écarte ce qu'aucun chemin de `Structure::canReadProfile()` n'ouvre, les
	 * fiches PUBLIC, les fermes du lecteur ou de ses groupes et celles dont un gérant le suit, et c'est `canReadProfile()`
	 * qui tranche chaque ligne. La règle n'est écrite qu'une fois, et une ferme de trop dans la requête ne paraît pas.
	 *
	 * ⚠️ `lngLat`, le point du système au centième (`PRECISION`), n'est rendu que pour une ferme dont la fiche montre
	 * le lieu à ce lecteur (`getProfileShare()`, SHARED), NULL pour toute autre : une fiche PUBLIC se lit par tout
	 * compte, mais ne donne son lieu qu'à ses membres et à ses groupes. Le point est retiré ici, dans la méthode qui le
	 * lit, pour qu'aucune vue ne le reçoive d'une ferme qui le tait.
	 *
	 * Six requêtes au plus pour un compte, quel que soit le nombre de fermes : les fermes de ses groupes, la sienne, celles
	 * qu'un suivi lui ouvre (`getFollowedIds()`), et les trois de `AffiliationLib::fillCommunitiesByStructures()`, qui lit
	 * les groupes communs de toutes les fermes lues, pour
	 * `canReadProfile()` comme pour `getProfileShare()`. Une ferme réelle n'est ni une ferme projet ni une ferme école,
	 * et ces deux méthodes ne lisent plus la base pour elle (mesuré le 01/12 sur six comptes de la dev, de 3 à 5
	 * requêtes pour 3 à 26 fermes lues).
	 */
	public static function getReadable(): \Collection {

		$eUser = \user\ConnectionLib::getOnline();

		$structures = $eUser->empty() ? [] : array_values(array_unique([
			...MemberLib::getOnline()->getColumnCollection('structure')->getIds(),
			...AffiliationLib::getProducerIdsByUser($eUser),
			...self::getFollowedIds($eUser)
		]));

		// Les conditions du tirage au hasard de la communauté, recopiées et non partagées : `StructureSweepSentinel` lit le filtre du décor
		// dans l'instruction qui part de `Structure::model()`, et ne le verrait plus dans une méthode commune.
		$cStructure = Structure::model()
			->join(System::model(), 'm1.id = m2.structure', 'LEFT')
			->select([
				// `communityType` pour `MemberLib::buildVisitor()`, qui relirait sinon chaque ferme d'un compte visiteur.
				'id', 'name', 'logo', 'defaultLogo', 'legalCity', 'type', 'communityType', 'status', 'producerType', 'parent', 'profileVisibility',
				'department' => new \Sql('m2.placeDepartment', 'string'),
				'lng' => new \Sql('ROUND(ST_Longitude(m2.placeLngLat), '.self::PRECISION.')', 'float'),
				'lat' => new \Sql('ROUND(ST_Latitude(m2.placeLngLat), '.self::PRECISION.')', 'float')
			])
			->where('m1.type', Structure::PRODUCER)
			->where('m1.status', Structure::ACTIVE)
			->where('m1.producerType', Structure::REAL)
			->where('m1.id', 'NOT IN', StructureSetting::FIXTURE_STRUCTURES)
			// En SQL et non par `->or()` : un `where('m1.id', 'IN', …)` y passerait pour une borne aux yeux de
			// `StructureSweepSentinel`, qui ne garderait plus le filtre du décor de ce parcours des fiches ouvertes.
			->where(new \Sql('m1.profileVisibility = '.Structure::model()->format(Structure::PUBLIC).($structures === [] ? '' : ' OR m1.id IN ('.implode(', ', array_map(intval(...), $structures)).')')))
			->sort(['m1.name' => SORT_ASC])
			->getCollection(index: 'id');

		// Toutes les fermes, PUBLIC comprises : `getProfileShare()` lit les groupes communs de chacune, qu'il relirait
		// sinon ferme par ferme. Un visiteur n'a aucun groupe, et `getProfileCommunities()` le sait sans requête.
		if($eUser->notEmpty()) {
			AffiliationLib::fillCommunitiesByStructures($cStructure, $eUser);
		}

		$cStructure = $cStructure->find(fn(Structure $eStructure) => $eStructure->canReadProfile());

		foreach($cStructure as $eStructure) {

			$eStructure['lngLat'] = ($eStructure['lng'] !== NULL and $eStructure->getProfileShare() === Structure::PROFILE_SHARED) ?
				[$eStructure['lng'], $eStructure['lat']] :
				NULL;

			unset($eStructure['lng'], $eStructure['lat']);

		}

		return $cStructure;

	}

	/**
	 * Charge les ateliers des fermes du rail des membres, en une requête.
	 *
	 * Le rail est indexé par utilisateur et une même ferme y figure sous chacun de ses associés :
	 * les ateliers se posent donc sur chaque occurrence, et non sur la première rencontrée.
	 *
	 * Le tri se fait ferme par ferme et non écran par écran : le périmètre vit sur le
	 * rattachement, donc un même groupe peut lire la production de l'une et pas de l'autre.
	 * Chaque ferme reçoit sa collection, vide pour celle qui n'a pas ouvert sa production —
	 * l'infobulle la lit sans avoir à savoir pourquoi elle est vide.
	 *
	 * ⚠️ Le groupe est demandé parce que le partage porte des publics : ce que le rail montre est
	 * ce que **ce lecteur-là** peut lire, et une ferme qui n'ouvre qu'à l'équipe ne remplit pas
	 * l'infobulle d'un producteur.
	 */
	public static function prepareRailProductions(\Collection $ccStructure, Structure $eStructureCommunity): void {

		$audience = CommunityRightLib::getAudience($eStructureCommunity->getMember()['role']);

		$cStructure = new \Collection();

		foreach($ccStructure as $cStructureUser) {
			foreach($cStructureUser as $eStructure) {

				$eStructure['cProduction'] = new \Collection();

				if(CommunityRightLib::grants($eStructureCommunity, 'shareProduction', $eStructure['granted']['shareProduction'], $audience, $eStructure['audiencesBringing'])) {
					$cStructure[$eStructure['id']] = $eStructure;
				}

			}
		}

		if($cStructure->empty()) {
			return;
		}

		// Les fermes rattachées au groupe ouvert, lues sur ses rattachements (`AffiliationLib::groupStructuresByUser()`), et
		// parmi elles celles qui partagent leur production avec ce lecteur.
		$ccProduction = ProductionLib::getByStructures($cStructure);

		foreach($ccStructure as $cStructureUser) {
			foreach($cStructureUser as $eStructure) {

				if($ccProduction->offsetExists($eStructure['id'])) {
					$eStructure['cProduction'] = $ccProduction[$eStructure['id']];
				}

			}
		}

	}

	/**
	 * Les fermes proches, nommées par leur commune et jamais par une distance.
	 *
	 * Bornées à ce que ce lecteur voit **partagé**, et non à ce à quoi il a accès : une ferme
	 * dont aucun groupe ne lève `shareProduction` cache sa position sur sa propre fiche, elle
	 * n'a pas à la voir déduite depuis celle d'une autre.
	 *
	 * ⚠️ En PHP, `placeLngLat` rend bien **(longitude, latitude)**, comme son nom l'annonce — mais
	 * aucune des couches traversées ne le dit seule, et deux d'entre elles disent le contraire :
	 * la colonne stocke l'ordre interne du SRID 4326, soit (latitude, longitude) ;
	 * `ST_AsGeoJSON()` seul le rendrait en (longitude, latitude) ; le cadriciel le lit par
	 * `ST_AsGeoJSON(ST_PointFromText(ST_AsText(…)))` (`framework/core/Module.php:4911`), dont
	 * l'aller-retour repasse par l'ordre interne, puis `MySQLApi::decodePoint()`
	 * (`framework/core/Database/drivers/MySQL/MySQLApi.php:50-52`) l'inverse une dernière fois.
	 * Seule la distance rendue tranche : inverser donne 72,7 km entre Tallende et Beaulieu là où
	 * la bonne lecture donne 53,5 km, sans la moindre erreur. Le test le fixe.
	 */
	/**
	 * Les quatre valeurs du système d'une ferme : surface, altitude, climat, vente directe.
	 *
	 * ⚠️ **Une seule définition pour deux écrans** — la scène de la fiche et la carte de ferme
	 * école. Elles les calculaient chacune de leur côté et avaient déjà divergé : la carte
	 * rangeait le climat sous l'altitude et le détail des débouchés sur une ligne, là où la fiche
	 * en faisait une valeur à part et deux lignes. « Le même affichage » ne s'obtient pas en
	 * réalignant deux calculs, il s'obtient en n'en ayant qu'un.
	 *
	 * ⚠️ Ici et non dans une UI : la carte est rendue en boucle, et deux requêtes par ferme dans
	 * une méthode d'affichage se paient au nombre de fermes.
	 *
	 * Chaque entrée rend `[libellé, valeur, précision, la valeur est-elle un mot]`, et une valeur
	 * absente rend NULL — c'est l'appelant qui les écarte, pour que les présentes se rangent à
	 * gauche. Le vocabulaire vient du describer et ne s'invente pas : « Vente directe », et non
	 * « circuit court ».
	 */
	public static function getSystemFigures(\structure\System $eSystem, \Collection $cProduction): array {

		if($eSystem->empty()) {
			return [];
		}

		$productions = $cProduction->count();

		$outlets = [];

		foreach(['sellingSemi', 'sellingLong'] as $property) {

			if(($eSystem[$property] ?? 0) > 0) {
				$outlets[] = s("{value} % {label}", ['value' => $eSystem[$property], 'label' => mb_strtolower(\structure\SystemUi::p($property)->label)]);
			}

		}

		return [
			($eSystem['totalArea'] === NULL) ? NULL : [
				s("Surface"), $eSystem['totalArea'].' '.s("ha"),
				($productions === 0) ? '' : $productions.' '.p("atelier", "ateliers", $productions),
				FALSE
			],
			// Zéro est une non-saisie, pas une mesure : les 8 systèmes du dépôt qui portent 0
			// sont tous à l'intérieur des terres — Lathus, Sèvres-Anxaumont, Essay, Liège —, où
			// l'altitude nulle n'existe pas. Affichée, elle se lit comme un relevé.
			(($eSystem['altitude'] ?? 0) === 0) ? NULL : [
				s("Altitude"), $eSystem['altitude'].' '.s("m"), '', FALSE
			],
			($eSystem['climate'] === NULL) ? NULL : [
				s("Climat"), \structure\SystemUi::p('climate')->values[$eSystem['climate']], '', TRUE
			],
			(($eSystem['sellingDirect'] ?? 0) === 0) ? NULL : [
				\structure\SystemUi::p('sellingDirect')->label, s("{value} %", $eSystem['sellingDirect']),
				// Une ligne par débouché : les deux bout à bout formaient une phrase longue et
				// grise sous un chiffre, où l'on ne distinguait plus les deux valeurs.
				implode('<br/>', $outlets),
				FALSE
			]
		];

	}

	public static function getNeighbours(Structure $eStructure, System $eSystem, \user\User $eUser, int $limit = 6): \Collection {

		if($eSystem->empty() or $eSystem['placeLngLat'] === NULL) {
			return new \Collection();
		}

		// ⚠️ Une ferme école n'a pas de voisins, et ce n'est pas une question de goût : depuis
		// qu'elle porte le centre de son département, la recherche par distance trouvait **sa
		// propre source** à 10 km et la nommait sur sa fiche. Toute l'anonymisation tombe par ce
		// chemin — le nom, la commune et le logo de la ferme réelle, affichés sur la copie qui
		// existe pour les cacher.
		if($eStructure->isSchool()) {
			return new \Collection();
		}

		$cStructureShared = AffiliationLib::getSharedStructuresByUser($eUser);

		unset($cStructureShared[$eStructure['id']]);

		if($cStructureShared->empty()) {
			return new \Collection();
		}

		// Des fermes dont aucune n'est ouverte : celles que les groupes du compte lui partagent, que
		// `getSharedStructuresByUser()` tire de ses adhésions.
		$cSystem = System::model()
			->select(['structure', 'place', 'placeLngLat'])
			->whereStructure('IN', $cStructureShared)
			->getCollection(index: 'structure');

		[$latitude, $longitude] = self::getCoordinates($eSystem);

		$cStructureNeighbour = new \Collection();

		foreach($cStructureShared as $eStructureNeighbour) {

			$eSystemNeighbour = $cSystem[$eStructureNeighbour['id']] ?? new System();

			if($eSystemNeighbour->empty() or $eSystemNeighbour['placeLngLat'] === NULL) {
				continue;
			}

			[$latitudeNeighbour, $longitudeNeighbour] = self::getCoordinates($eSystemNeighbour);

			$eStructureNeighbour['place'] = $eSystemNeighbour['place'];
			$eStructureNeighbour['distance'] = self::getDistance($latitude, $longitude, $latitudeNeighbour, $longitudeNeighbour);

			$cStructureNeighbour[$eStructureNeighbour['id']] = $eStructureNeighbour;

		}

		// Le nom départage les distances égales : ce sont des géocodages à la commune, deux
		// fermes du même village sont à zéro l'une de l'autre et l'ordre serait sinon celui de
		// la base, différent d'un rendu à l'autre.
		$cStructureNeighbour->sort([
			'distance' => SORT_ASC,
			'name' => SORT_ASC
		]);

		// Une voisine dont la fiche ne s'ouvre pas au lecteur en ligne n'y figure pas : sa place dans une liste rangée
		// par distance dirait de combien elle est proche. Elle s'écarte avant la limite, que les voisines lues suivantes
		// complètent. Les groupes du lecteur se lisent en une requête pour toutes, au nom du compte en ligne, celui que
		// `Structure::canReadProfile()` lit.
		AffiliationLib::fillCommunitiesByStructures($cStructureNeighbour->find(fn(Structure $eStructureNeighbour) => $eStructureNeighbour['profileVisibility'] === Structure::MEMBERS), \user\ConnectionLib::getOnline());

		$cStructureNeighbour = $cStructureNeighbour->find(fn(Structure $eStructureNeighbour) => $eStructureNeighbour->canReadProfile());

		// Collection::slice() cherche aveuglément `length` positions et lève au-delà de la
		// dernière : la borner au nombre d'éléments est à la charge de l'appelant. Les clés se
		// préservent, la collection est indexée par ferme.
		if($cStructureNeighbour->count() > $limit) {
			$cStructureNeighbour = $cStructureNeighbour->slice(0, $limit, preserveKeys: TRUE);
		}

		return $cStructureNeighbour;

	}

	private static function getCoordinates(System $eSystem): array {

		[$longitude, $latitude] = $eSystem['placeLngLat'];

		return [(float)$latitude, (float)$longitude];

	}

	/** Haversine, en mètres. */
	private static function getDistance(float $latitude1, float $longitude1, float $latitude2, float $longitude2): float {

		$radius = 6371000;

		$deltaLatitude = deg2rad($latitude2 - $latitude1);
		$deltaLongitude = deg2rad($longitude2 - $longitude1);

		$a = sin($deltaLatitude / 2) ** 2
			+ cos(deg2rad($latitude1)) * cos(deg2rad($latitude2)) * sin($deltaLongitude / 2) ** 2;

		return $radius * 2 * atan2(sqrt($a), sqrt(1 - $a));

	}

}
?>
