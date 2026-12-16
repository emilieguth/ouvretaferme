<?php
namespace thirdParty;

class ThirdPartyLib extends \thirdParty\ThirdPartyCrud {

	// Le temps qu'une requête web consacre à l'annuaire, depuis son début (getDirectoryRequest())
	const DIRECTORY_SECONDS = 30;

	// La durée du code NAF d'un SIREN dans le cache partagé (getNaf()) : trente jours pour un code trouvé, un jour pour
	// une réponse vide, que l'annuaire ne diffuse pas le code, ne réponde pas ou réponde hors délai
	const int NAF_TIMEOUT = 86400 * 30;
	const int NAF_EMPTY_TIMEOUT = 86400;

	// L'appel à l'annuaire à l'enregistrement d'un tiers, getDirectoryRequest() quand elle est NULL : un test y met le
	// sien, qui répond à la place de l'annuaire et compte ses appels
	public static ?\Closure $directoryRequest = NULL;

	// Si la requête en cours peut encore appeler l'annuaire et geo.api.gouv.fr, isDirectoryOpen() quand elle est NULL :
	// un test y met la sienne, une requête de ligne de commande n'ayant jamais de borne
	public static ?\Closure $directoryOpen = NULL;

	const EXCLUDED_WORDS = ['vir', 'sas', 'web', 'mlle', 'les', 'sasu', 'mme', 'paiement', 'carte', 'votre', 'inst', 'faveur', 'virement', 'emis', 'vers', 'facture', 'remise', 'cheque', 'especes', 'versement', 'prelevement', 'devis', 'earl', 'sepa', 'interne'];

	// Mois et jours (sans accents, comme après normalisation) : n'identifient jamais un tiers et
	// polluent le matching flou (« mai » ~ « mains »). Écartés du libellé au même titre que les stop-words.
	const CALENDAR_WORDS = [
		'janvier', 'fevrier', 'mars', 'avril', 'mai', 'juin', 'juillet', 'aout', 'septembre', 'octobre', 'novembre', 'decembre',
		'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche',
	];

	// Petits mots de liaison / articles : présents dans beaucoup de libellés (« Paiement PAR carte… »),
	// ils n'identifient jamais un tiers. Écartés comme les autres stop-words.
	const LINK_WORDS = ['par', 'pour', 'avec', 'sur', 'sans', 'chez', 'dans', 'des', 'une', 'aux', 'nos', 'vos', 'ses'];

	// Les coordonnées de contact ne sont pas exposées à l'API : ApiData::convertProperties() refuse un
	// corps auquel manque l'une des propriétés attendues, si bien que les y ajouter casserait tous les
	// clients qui postent la liste d'aujourd'hui.
	public static function getPropertiesCreate(?string $origin = NULL): array {

		$properties = ['name', 'legalName', 'siret', 'siren', 'vatNumber', 'country'];

		if($origin !== 'api') {
			$properties = array_merge($properties, ['supplierAccountNumber', 'customerAccountNumber', 'user', 'contactName', 'contactEmail', 'contactPhone']);
		}

		// Le fichier d'un import porte l'adresse du siège, que l'écran de création ne demande pas
		if($origin === 'import') {
			$properties = array_merge($properties, ['legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity']);
		}

		return $properties;

	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {

		$properties = ['name', 'legalName', 'siret', 'siren', 'vatNumber'];

		if($origin !== 'api') {
			$properties = array_merge($properties, ['supplierAccountNumber', 'customerAccountNumber', 'user', 'contactName', 'contactEmail', 'contactPhone', 'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity', 'legalCityCode', 'profession']);
		}

		return $properties;

	}

	public static function getAll(\Search $search): \Collection {

		$search->validateSort(['id', 'name']);

		if($search->get('direction') === \invoicing\Invoicing::IN) {
			ThirdParty::model()
        ->join(\invoicing\Invoicing::model(), 'm1.id = m2.seller', 'LEFT')
				->where('m2.id IS NOT NULL');
		} else if($search->get('direction') === \invoicing\Invoicing::OUT) {
			ThirdParty::model()
        ->join(\invoicing\Invoicing::model(), 'm1.id = m2.buyer', 'LEFT')
				->where('m2.id IS NOT NULL');
		}

		return ThirdParty::model()
	    ->select(ThirdParty::getSelection())
	    ->whereName('LIKE', '%'.$search->get('name').'%', if: $search->get('name'))
	    ->whereSiren('LIKE', '%'.$search->get('siren').'%', if: $search->get('siren'))
	    ->sort($search->buildSort())
	    ->getCollection(index: 'id');

	}

	public static function hasName(\Collection $cThirdParty, string $name): bool {

		$normalize = fn(string $value): string => mb_strtolower(preg_replace('/\s+/u', '', $value));

		$name = $normalize($name);

		return $cThirdParty->find(fn(ThirdParty $eThirdParty) => $normalize($eThirdParty['name']) === $name)->notEmpty();

	}

	public static function getByName(string $name): ThirdParty {

		return ThirdParty::model()
      ->select(ThirdParty::getSelection())
      ->whereName($name)
      ->get();

	}

	public static function getBySiren(string $siren): \Collection {

		$cThirdParty = ThirdParty::model()
			->select(ThirdParty::getSelection())
			->whereSiren($siren)
			->getCollection(index: 'id');

		$cThirdPartySiret = ThirdParty::model()
			->select(ThirdParty::getSelection())
			->whereSiren(NULL)
			->whereSiret('LIKE', $siren.'%')
			->getCollection(index: 'id');

		return $cThirdParty->appendCollection($cThirdPartySiret);

	}

	/**
	 * Les tiers dont le SIREN commence par ces chiffres, lu dans le SIRET quand la colonne est vide comme
	 * `getBySiren()`. Des chiffres seuls : un `%` ou un `_` passé tel quel élargirait le LIKE.
	 */
	public static function getBySirenStart(string $siren): \Collection {

		$cThirdParty = ThirdParty::model()
			->select(ThirdParty::getSelection())
			->whereSiren('LIKE', $siren.'%')
			->getCollection(index: 'id');

		$cThirdPartySiret = ThirdParty::model()
			->select(ThirdParty::getSelection())
			->whereSiren(NULL)
			->whereSiret('LIKE', $siren.'%')
			->getCollection(index: 'id');

		return $cThirdParty
			->appendCollection($cThirdPartySiret)
			->sort('name');

	}

	public static function getWithVatNumber(): \Collection {

		return ThirdParty::model()
			->select(ThirdParty::getSelection())
			->whereVatNumber('!=', NULL)
			->getCollection(index: 'id');

	}

	/** Les fournisseurs à la TVA sur les encaissements, listés sous les factures d'achat de la déclaration de TVA. */
	public static function getWithSupplierVatOnPayment(): \Collection {

		return ThirdParty::model()
			->select(ThirdParty::getSelection())
			->whereHasSupplierVatOnPayment(TRUE)
			->sort(['name' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	public static function getWithoutSiren(): \Collection {

		return ThirdParty::model()
			->select(ThirdParty::getSelection())
			->whereSiren(NULL)
			->whereSiret(NULL)
			->getCollection(index: 'id');

	}

	/**
	 * Un tiers connu par son seul nom, créé s'il n'existe pas encore.
	 * $accountNumber, quand il est fourni, alimente le rôle : fournisseur pour une classe 6,
	 * client pour une classe 7.
	 */
	public static function getOrCreateByName(string $name, ?string $accountNumber = NULL): ThirdParty {

		$eThirdParty = self::getByName($name);

		if($eThirdParty->notEmpty()) {
			return $eThirdParty;
		}

		$eThirdParty = self::recalculateRoles(new ThirdParty(['name' => $name, 'roles' => []]), $accountNumber);

		self::create($eThirdParty);

		return $eThirdParty;

	}

	/**
	 * Le tiers d'un client, qui naît avec lui quand aucun ne le représente encore : celui que la fiche
	 * désigne, sinon celui de son SIREN, sinon celui de son nom, sinon un tiers neuf portant son nom,
	 * son SIRET et son SIREN. Le client y est rattaché (`CustomerLib::associateThirdParty()`), et un
	 * tiers neuf retrouve les justificatifs déjà lus de son SIREN ou de son nom (`create()`).
	 *
	 * La fiche est relue : le rattachement qu'un appel précédent du même import vient de poser doit se
	 * voir au suivant, sans quoi chaque règlement du client chercherait de nouveau son tiers.
	 *
	 * Un tiers du même nom dont le SIREN est autre ne représente pas le client, et le nom étant unique,
	 * aucun tiers ne peut naître pour lui : le tiers est rendu sans rattachement, pour que l'écriture
	 * garde sa contrepartie, et la fiche se rattache à la main depuis le tiers.
	 */
	public static function getOrCreateByCustomer(\selling\Customer $eCustomer): ThirdParty {

		$eCustomer = \selling\CustomerLib::getById($eCustomer['id']);

		if($eCustomer['thirdParty']->notEmpty()) {
			return self::getById($eCustomer['thirdParty']['id']);
		}

		$eThirdParty = self::getByCustomer($eCustomer);

		if($eThirdParty->empty()) {
			return self::createByCustomer($eCustomer);
		}

		if(self::isCustomerCompatible($eThirdParty, $eCustomer)) {
			\selling\CustomerLib::associateThirdParty($eCustomer, $eThirdParty);
		}

		return $eThirdParty;

	}

	/**
	 * Crée le tiers d'un client qu'aucun tiers ne représente. Deux confirmations du même client peuvent
	 * passer la recherche ensemble : la seconde bute sur l'unicité du nom ou du SIRET, que seule l'écriture
	 * voit, et se rattache alors au tiers que la première vient de créer, sous la même règle de SIREN.
	 */
	public static function createByCustomer(\selling\Customer $eCustomer): ThirdParty {

		$eCustomer->expects(['id', 'name', 'siret', 'thirdParty']);

		$eThirdParty = new ThirdParty([
			'name' => $eCustomer->getName(),
			'siret' => $eCustomer['siret'],
			'siren' => $eCustomer->getSiren(),
		]);

		try {
			self::create($eThirdParty);
		} catch(\DuplicateException) {

			// create() a ouvert sa transaction sans la refermer, et l'INSERT refusé n'a rien écrit
			ThirdParty::model()->commit();

			$eThirdParty = self::getByCustomer($eCustomer);

			if($eThirdParty->notEmpty() and self::isCustomerCompatible($eThirdParty, $eCustomer)) {
				\selling\CustomerLib::associateThirdParty($eCustomer, $eThirdParty);
			}

			return $eThirdParty;

		}

		\selling\CustomerLib::associateThirdParty($eCustomer, $eThirdParty);

		return $eThirdParty;

	}

	/**
	 * Un client particulier est présumé personne physique (C. conso., article liminaire, 1°, LEGIARTI000049464063) : le tiers qui le représente
	 * en prend la nature, et le nom et le prénom de la fiche quand il n'en a pas. La présomption cède : une nature déjà
	 * posée reste, qu'elle vienne de l'annuaire ou de la saisie, et la fiche du tiers la corrige ; un tiers qui porte un
	 * SIREN ou un client professionnel n'en reçoit pas. Un point de vente
	 * (destination collective) n'est pas une personne, et ne pose rien.
	 * Un client professionnel ne dit rien de la nature, l'entrepreneur individuel étant une personne physique
	 * (article L526-22 du code de commerce) : son SIREN la donne, par l'annuaire (`fillFromDirectory()`).
	 */
	public static function fillFromCustomer(ThirdParty $eThirdParty, \selling\Customer $eCustomer): void {

		$eCustomer = \selling\CustomerLib::getById($eCustomer['id'], ['structure', 'type', 'destination', 'firstName', 'lastName']);

		if(
			$eCustomer->empty() or
			$eCustomer->isPrivate() === FALSE or
			$eCustomer->isIndividual() === FALSE
		) {
			return;
		}

		$eThirdParty = self::getById($eThirdParty['id'], ['id', 'type', 'lastName', 'firstNames', 'siren', 'siret']);

		// Un SIREN ou un client professionnel rattaché disent une entreprise, dont l'annuaire donne la nature : le
		// particulier rattaché au même tiers ne la présume pas
		if(
			$eThirdParty->empty() or
			$eThirdParty['type'] !== NULL or
			$eThirdParty['siren'] !== NULL or
			$eThirdParty['siret'] !== NULL or
			\selling\Customer::model()
				->whereStructure($eCustomer['structure'])
				->whereThirdParty($eThirdParty)
				->whereType(\selling\Customer::PRO)
				->exists()
		) {
			return;
		}

		$eThirdParty['type'] = ThirdParty::NATURAL;
		$eThirdParty['lastName'] ??= $eCustomer['lastName'];
		$eThirdParty['firstNames'] ??= $eCustomer['firstName'];

		self::update($eThirdParty, ['type', 'lastName', 'firstNames']);

	}

	/** Le tiers qui porte le SIREN du client, sinon celui de son nom. */
	private static function getByCustomer(\selling\Customer $eCustomer): ThirdParty {

		$eThirdParty = self::getByCustomerSiren($eCustomer);

		if($eThirdParty->notEmpty()) {
			return $eThirdParty;
		}

		return self::getByName($eCustomer->getName());

	}

	/**
	 * Le tiers qui porte le SIRET du client, sinon le seul qui porte son SIREN : plusieurs tiers d'un SIREN
	 * sans celui du SIRET ne départagent rien. Le SIRET se cherche d'abord et à part : unique parmi les
	 * tiers, il est aussi la colonne sur laquelle la création du tiers se refuse, et un tiers dont la
	 * colonne SIREN contredit le SIRET échappe à la recherche par le SIREN.
	 */
	public static function getByCustomerSiren(\selling\Customer $eCustomer): ThirdParty {

		if($eCustomer['siret'] !== NULL) {

			$eThirdParty = ThirdParty::model()
				->select(ThirdParty::getSelection())
				->whereSiret($eCustomer['siret'])
				->get();

			if($eThirdParty->notEmpty()) {
				return $eThirdParty;
			}

		}

		$siren = $eCustomer->getSiren();

		if($siren === NULL) {
			return new ThirdParty();
		}

		$cThirdParty = self::getBySiren($siren);

		if($cThirdParty->count() === 1) {
			return $cThirdParty->first();
		}

		return new ThirdParty();

	}

	/** Un tiers représente le client quand ils portent le même SIRET, ou quand son SIREN, ou celui du client, est vide, ou qu'ils sont égaux. */
	public static function isCustomerCompatible(ThirdParty $eThirdParty, \selling\Customer $eCustomer): bool {

		return (
			($eCustomer['siret'] !== NULL and $eThirdParty['siret'] === $eCustomer['siret']) or
			$eThirdParty->getSiren() === NULL or
			$eCustomer->getSiren() === NULL or
			$eThirdParty->getSiren() === $eCustomer->getSiren()
		);

	}

	public static function extractWeightByCashflow(ThirdParty $eThirdParty, \bank\Cashflow $eCashflow): int {

		$memoItems = self::normalizeName($eCashflow->getMemo());

		$weight = 0;

		// Étage 1 : le libellé nettoyé (empreinte) a déjà été affecté à ce tiers → signal dominant.
		// Les autres signaux plafonnent à quelques centaines ; 10000 × occurrences garantit que
		// l'empreinte l'emporte, et le nombre d'occurrences départage deux tiers de même empreinte.
		$fingerprint = self::fingerprint($eCashflow->getMemo());
		if($fingerprint !== '' and isset($eThirdParty['fingerprints'][$fingerprint])) {
			$weight += self::FINGERPRINT_WEIGHT * $eThirdParty['fingerprints'][$fingerprint];
		}

		// Recherche par memo
		foreach($memoItems as $memoItem) {
			if(mb_strlen($memoItem) < 3) {
				continue;
			}

			$memoItem = mb_strtolower($memoItem);

			if(strtolower($eThirdParty['name']) === strtolower($memoItem)) {

				$weight += 50;

				// On a déjà vu ce terme au moins 2 fois dans des allocations précédentes
			} else if(isset($eThirdParty['memos'][$memoItem])) {

				$weight += 10 * $eThirdParty['memos'][$memoItem];

			} else if(mb_strlen($memoItem) > 3 and mb_strpos(strtolower($eThirdParty['name']), strtolower($memoItem)) !== FALSE) {

				// Plus il faut modifier, moins y'a de chances que ça soit le bon tiers. - pas forcément très fiable...
				//$weight -= levenshtein(strtolower($eThirdParty['name']), strtolower($memoItem));

			}
		}

		// Recherche par name
		$weight += self::scoreNameMatch($eThirdParty['name'], $eCashflow->getMemo());

		return $weight;

	}

	// Au-delà de ce nombre de tiers partageant une même empreinte, on considère le libellé ambigu
	// (typiquement un remboursement : le libellé nomme un intermédiaire, pas le vrai tiers).
	const FINGERPRINT_COLLISION_THRESHOLD = 5;

	// Poids ajouté par occurrence d'empreinte connue (étage 1). Sert aussi de seuil : au-dessus,
	// un candidat est « porté par une empreinte » et n'est pas soumis au filtre flux.
	const FINGERPRINT_WEIGHT = 10000;

	// En dessous de ce poids, la suggestion repose sur un signal trop faible (match flou d'un seul
	// mot, memo isolé) → on préfère ne rien suggérer. Un match de nom exact vaut déjà 100.
	const SUGGESTION_MIN_WEIGHT = 100;

	public static function getByCashflow(\Collection $cThirdParty, \bank\Cashflow $eCashflow): ThirdParty {

		// Abstention sur collision d'empreinte : si le libellé nettoyé a déjà été affecté à
		// plusieurs tiers différents, on ne devine pas un tiers au hasard — le montant / la pièce
		// tranchera. Évite de suggérer un fournisseur erroné sur les remboursements.
		$fingerprint = self::fingerprint($eCashflow->getMemo());
		if($fingerprint !== '' and self::countThirdPartiesByFingerprint($cThirdParty, $fingerprint) >= self::FINGERPRINT_COLLISION_THRESHOLD) {
			return new ThirdParty();
		}

		$weight = NULL;
		$eThirdPartyBest = new ThirdParty();

		foreach($cThirdParty as $eThirdParty) {

			$currentWeight = self::extractWeightByCashflow($eThirdParty, $eCashflow);

			if($currentWeight <= 0) {
				continue;
			}

			// Filtre « flux » : un candidat FAIBLE (sans empreinte) dont le rôle habituel contredit
			// le sens du mouvement (client sur un décaissement, fournisseur sur un encaissement) est
			// écarté. Les tiers portés par une empreinte (avoirs récurrents…) ne sont jamais filtrés.
			if($currentWeight < self::FINGERPRINT_WEIGHT and self::isCompatibleWithFlow($eThirdParty, $eCashflow['type']) === FALSE) {
				continue;
			}

			if($weight === NULL or $weight < $currentWeight) {
				$weight = $currentWeight;
				$eThirdPartyBest = $eThirdParty;
			}

		}

		// Seuil de confiance : sous ce poids, le signal est trop faible pour risquer une suggestion.
		if($weight === NULL or $weight < self::SUGGESTION_MIN_WEIGHT) {
			return new ThirdParty();
		}

		return $eThirdPartyBest;

	}
	/**
	 * Remonte les tiers d'une trame sans écarter les autres. L'origine reste distincte de celle du
	 * mouvement bancaire : les deux se croisent sur un même écran, et l'affichage les annonce
	 * séparément. Le poids du mouvement passe devant, il vient de l'opération qu'on affecte.
	 */
	public static function raiseByPattern(\Collection $cThirdParty, array $ids): \Collection {

		foreach($cThirdParty as &$eThirdParty) {

			$eThirdParty['weight'] ??= 0;
			$eThirdParty['fromPattern'] = in_array($eThirdParty['id'], $ids);

		}

		return $cThirdParty->sort(['weight' => SORT_DESC, 'fromPattern' => SORT_DESC, 'name' => SORT_ASC]);

	}

	/**
	 * Remonte en tête les associés, les tiers à qui un compte courant d'associé est ouvert
	 * (`AccountLib::filterAssociateThirdParties()`), sans écarter les autres : celui qu'on choisit sans
	 * compte courant en reçoit un avec l'écriture. Le tri est stable : chaque groupe garde l'ordre des noms
	 * que la base a rendu, dans sa collation, qui range « Élise » avec les « E ».
	 */
	public static function raiseAssociates(\Collection $cThirdParty): \Collection {

		$associates = \account\AccountLib::filterAssociateThirdParties($cThirdParty->getIds());

		foreach($cThirdParty as &$eThirdParty) {
			$eThirdParty['isAssociate'] = in_array($eThirdParty['id'], $associates);
		}

		return $cThirdParty->sort(['isAssociate' => SORT_DESC]);

	}

	public static function filterByCashflow(\Collection $cThirdParty, \bank\Cashflow $eCashflow): \Collection {

		foreach($cThirdParty as &$eThirdParty) {

			$eThirdParty['weight'] = self::extractWeightByCashflow($eThirdParty, $eCashflow);

		}

		return $cThirdParty->sort(['weight' => SORT_DESC, 'name' => SORT_ASC]);

	}

	/**
	 * Le rôle habituel du tiers (client / fournisseur, appris des comptes 6/7 de ses écritures)
	 * est-il compatible avec le sens du mouvement ? Un client pur ne reçoit pas de décaissement,
	 * un fournisseur pur n'émet pas d'encaissement. Rôle inconnu ou mixte → compatible (on ne tranche pas).
	 */
	public static function isCompatibleWithFlow(ThirdParty $eThirdParty, ?string $type): bool {

		if($type !== 'debit' and $type !== 'credit') {
			return TRUE;
		}

		$customer = $eThirdParty['roles']['customer'] ?? 0; // écritures classe 7 (produits)
		$supplier = $eThirdParty['roles']['supplier'] ?? 0; // écritures classe 6 (charges)

		$clientPur = ($customer > 0 and $supplier === 0);
		$fournisseurPur = ($supplier > 0 and $customer === 0);

		if($type === 'debit') { // décaissement → on n'attend pas un client pur
			return $clientPur === FALSE;
		}

		return $fournisseurPur === FALSE; // encaissement → on n'attend pas un fournisseur pur
	}

	/** Nombre de tiers de la collection dont les empreintes contiennent celle du libellé. */
	public static function countThirdPartiesByFingerprint(\Collection $cThirdParty, string $fingerprint): int {

		$count = 0;

		foreach($cThirdParty as $eThirdParty) {
			if(isset($eThirdParty['fingerprints'][$fingerprint])) {
				$count++;
			}
		}

		return $count;
	}

	public static function recalculateMemos(\bank\Cashflow $eCashflow, ThirdParty $eThirdParty): ThirdParty {

		if($eThirdParty['memos'] === NULL) {
			$eThirdParty['memos'] = [];
		}

		// Mêmes mots-identité que l'empreinte (normalizeName retire chiffres, symboles, stop-words,
		// mois et mots de liaison) → plus de numéros de facture / références qui ne se répètent jamais.
		foreach(array_unique(self::normalizeName($eCashflow->getMemo())) as $mot) {

			if(isset($eThirdParty['memos'][$mot]) === FALSE) {
				$eThirdParty['memos'][$mot] = 0;
			}
			$eThirdParty['memos'][$mot]++;
		}

		return $eThirdParty;
	}

	/**
	 * Enregistre l'empreinte du libellé bancaire pour ce tiers (étage 1 de la prédiction).
	 * L'empreinte = le libellé nettoyé de ses dates / n° de carte / références ; deux paiements
	 * successifs d'un même commerçant partagent la même empreinte malgré ces variations.
	 */
	public static function recalculateFingerprint(\bank\Cashflow $eCashflow, ThirdParty $eThirdParty): ThirdParty {

		$fingerprint = self::fingerprint($eCashflow->getMemo());

		if($fingerprint === '') {
			return $eThirdParty;
		}

		if($eThirdParty['fingerprints'] === NULL) {
			$eThirdParty['fingerprints'] = [];
		}

		if(isset($eThirdParty['fingerprints'][$fingerprint]) === FALSE) {
			$eThirdParty['fingerprints'][$fingerprint] = 0;
		}
		$eThirdParty['fingerprints'][$fingerprint]++;

		return $eThirdParty;
	}

	/**
	 * Apprend les memos et l'empreinte d'un cashflow pour un tiers (rapprochement). Recharge le tiers
	 * avec ses memos/fingerprints pour ne pas dépendre de l'état passé par l'appelant.
	 * À appeler une fois par (cashflow, tiers) rapproché.
	 */
	public static function learnFromCashflow(\bank\Cashflow $eCashflow, ThirdParty $eThirdParty): void {

		if($eThirdParty->empty()) {
			return;
		}

		$eThirdParty = self::getById($eThirdParty['id'], ['id', 'memos', 'fingerprints']);
		if($eThirdParty->empty()) {
			return;
		}

		$eThirdParty = self::recalculateMemos($eCashflow, $eThirdParty);
		$eThirdParty = self::recalculateFingerprint($eCashflow, $eThirdParty);
		self::update($eThirdParty, ['memos', 'fingerprints']);
	}

	/**
	 * Le(s) tiers auxquels chaque cashflow est affecté (via ses écritures). Un cashflow peut porter
	 * plusieurs écritures d'un même tiers (principale + TVA + banque) : on ne retient qu'une fois
	 * chaque tiers, car un memo/une empreinte est une propriété du MOUVEMENT bancaire, pas de l'écriture.
	 * → cashflowId => [thirdPartyId => TRUE]
	 */
	private static function getCashflowThirdParties(): array {

		$cOperationCashflow = \journal\OperationCashflow::model()
			->select(['operation', 'cashflow'])
			->getCollection();

		$cOperation = \journal\Operation::model()
			->select(['id', 'thirdParty'])
			->whereThirdParty('!=', NULL)
			->getCollection(index: 'id');

		$byCashflow = [];
		foreach($cOperationCashflow as $eOperationCashflow) {

			$operationId = $eOperationCashflow['operation']['id'];

			if($cOperation->offsetExists($operationId) === FALSE) {
				continue;
			}

			$byCashflow[$eOperationCashflow['cashflow']['id']][$cOperation[$operationId]['thirdParty']['id']] = TRUE;
		}

		return $byCashflow;
	}

	/**
	 * Reconstruit toutes les empreintes des tiers, une fois par (cashflow, tiers). Idempotent.
	 * À lancer après l'ajout de la colonne (la structure doit être connectée).
	 */
	public static function rebuildFingerprints(): void {

		$byCashflow = self::getCashflowThirdParties();
		$cCashflow = \bank\Cashflow::model()
			->select(['id', 'memo', 'name'])
			->whereId('IN', array_keys($byCashflow))
			->getCollection(index: 'id');

		$byThirdParty = [];
		foreach($byCashflow as $cashflowId => $thirdPartyIds) {

			if($cCashflow->offsetExists($cashflowId) === FALSE) {
				continue;
			}

			$fingerprint = self::fingerprint($cCashflow[$cashflowId]->getMemo());
			if($fingerprint === '') {
				continue;
			}

			foreach(array_keys($thirdPartyIds) as $thirdPartyId) {
				$byThirdParty[$thirdPartyId][$fingerprint] = ($byThirdParty[$thirdPartyId][$fingerprint] ?? 0) + 1;
			}
		}

		foreach($byThirdParty as $thirdPartyId => $fingerprints) {
			self::update(new ThirdParty(['id' => $thirdPartyId, 'fingerprints' => $fingerprints]), ['fingerprints']);
		}
	}

	/**
	 * Reconstruit tous les memos des tiers, une fois par (cashflow, tiers), depuis le libellé bancaire.
	 * Idempotent, et nettoie au passage les termes « fantômes » d'écritures supprimées.
	 */
	public static function rebuildMemos(): void {

		$byCashflow = self::getCashflowThirdParties();
		$cCashflow = \bank\Cashflow::model()
			->select(['id', 'memo', 'name'])
			->whereId('IN', array_keys($byCashflow))
			->getCollection(index: 'id');

		$eThirdPartyById = [];
		foreach($byCashflow as $cashflowId => $thirdPartyIds) {

			if($cCashflow->offsetExists($cashflowId) === FALSE) {
				continue;
			}

			foreach(array_keys($thirdPartyIds) as $thirdPartyId) {

				if(isset($eThirdPartyById[$thirdPartyId]) === FALSE) {
					$eThirdPartyById[$thirdPartyId] = new ThirdParty(['id' => $thirdPartyId, 'memos' => []]);
				}

				$eThirdPartyById[$thirdPartyId] = self::recalculateMemos($cCashflow[$cashflowId], $eThirdPartyById[$thirdPartyId]);
			}
		}

		foreach($eThirdPartyById as $eThirdParty) {
			self::update($eThirdParty, ['memos']);
		}
	}

	/**
	 * Le rôle qu'implique le compte d'une écriture : classe 7 (produits) → client,
	 * classe 6 (charges) → fournisseur. Les autres comptes n'apportent rien.
	 */
	public static function getRoleByAccountNumber(?string $accountNumber): ?string {

		return match(mb_substr((string) $accountNumber, 0, 1)) {
			'7' => 'customer',
			'6' => 'supplier',
			default => NULL
		};

	}

	/**
	 * Enregistre le rôle déduit du compte d'une écriture. Le tiers d'une écriture n'est bâti que sur
	 * son id (cast element de build()) : on le recharge avec ses rôles, sinon l'update les écraserait.
	 */
	public static function learnRoleFromOperation(ThirdParty $eThirdParty, ?string $accountNumber): void {

		if($eThirdParty->empty() or self::getRoleByAccountNumber($accountNumber) === NULL) {
			return;
		}

		$eThirdParty = self::getById($eThirdParty['id'], ['id', 'roles']);

		if($eThirdParty->empty()) {
			return;
		}

		self::update(self::recalculateRoles($eThirdParty, $accountNumber), ['roles']);

	}

	/**
	 * Apprend le rôle du tiers (client / fournisseur) d'après le compte d'une écriture.
	 */
	public static function recalculateRoles(ThirdParty $eThirdParty, ?string $accountNumber): ThirdParty {

		$eThirdParty->expects(['roles']);

		$role = self::getRoleByAccountNumber($accountNumber);

		if($role === NULL) {
			return $eThirdParty;
		}

		if($eThirdParty['roles'] === NULL) {
			$eThirdParty['roles'] = [];
		}

		if(isset($eThirdParty['roles'][$role]) === FALSE) {
			$eThirdParty['roles'][$role] = 0;
		}
		$eThirdParty['roles'][$role]++;

		return $eThirdParty;
	}

	/**
	 * Ajoute aux compteurs de rôles du tiers ceux d'un lot d'écritures, que getRoleByAccountNumber() ne
	 * déduit pas : une ligne de 401 compte pour le fournisseur, une ligne de 411 pour le client. Le tiers
	 * se relit sous verrou, un autre geste pouvant compter ses rôles en même temps.
	 *
	 * @param array<string, int> $roles nombre de lignes par rôle (customer, supplier)
	 */
	public static function addRoles(ThirdParty $eThirdParty, array $roles): void {

		$roles = array_filter($roles, fn(int $count) => $count > 0);

		if($roles === []) {
			return;
		}

		ThirdParty::model()->beginTransaction();

			$eThirdPartyLocked = ThirdParty::model()
				->select(['id', 'roles'])
				->whereId($eThirdParty)
				->option('for-update')
				->get();

			if($eThirdPartyLocked->notEmpty()) {

				$eThirdPartyLocked['roles'] ??= [];

				foreach($roles as $role => $count) {
					$eThirdPartyLocked['roles'][$role] = ($eThirdPartyLocked['roles'][$role] ?? 0) + $count;
				}

				ThirdParty::model()
					->select(['roles'])
					->update($eThirdPartyLocked);

			}

		ThirdParty::model()->commit();

	}

	/**
	 * Reconstruit les rôles de tous les tiers depuis les comptes 6/7 de leurs écritures.
	 * Idempotent. À lancer une fois après l'ajout de la colonne (structure connectée).
	 */
	public static function rebuildRoles(): void {

		$cOperation = \journal\Operation::model()
			->select(['thirdParty', 'accountNumber'])
			->whereThirdParty('!=', NULL)
			->getCollection();

		$byThirdParty = [];
		foreach($cOperation as $eOperation) {

			$role = self::getRoleByAccountNumber($eOperation['accountNumber']);

			if($role === NULL) {
				continue;
			}

			$thirdPartyId = $eOperation['thirdParty']['id'];
			$byThirdParty[$thirdPartyId][$role] = ($byThirdParty[$thirdPartyId][$role] ?? 0) + 1;
		}

		foreach($byThirdParty as $thirdPartyId => $roles) {
			self::update(new ThirdParty(['id' => $thirdPartyId, 'roles' => $roles]), ['roles']);
		}
	}

	/** Empreinte d'un libellé : ses mots-identité (sans dates/n° de carte/réfs), triés et dédoublonnés. */
	public static function fingerprint(string $memo): string {

		$words = self::normalizeName($memo);
		$words = array_unique($words);
		sort($words);

		return implode(' ', $words);
	}

	/**
	 * La clé qui rapproche deux noms aux mêmes mots, ou aux mêmes lettres une fois leurs mots collés
	 * (« BIO COOP » et « BIOCOOP ») : elle colle les mots de fingerprint(), et porte les deux cas. Un
	 * chiffre y vaut une espace (normalizeName()) : il n'entre pas dans la clé et coupe le mot qu'il
	 * touche, « AB1CDEF » ne se rapproche donc pas de « ABCDEF ». Vide pour un nom sans mot retenu, qui ne
	 * se rapproche d'aucun autre.
	 */
	public static function getNameKey(string $name): string {
		return str_replace(' ', '', self::fingerprint($name));
	}

	public static function normalizeName(string $name): array {
		// minuscules
		$name = mb_strtolower($name, 'UTF-8');

		// accents → sans accents
		$name = iconv('UTF-8', 'ASCII//TRANSLIT', $name);

		// suppression chiffres et symboles
		$name = preg_replace('/[^a-z\s]/', ' ', $name);

		// collapse espaces
		$name = preg_replace('/\s+/', ' ', $name);

		return array_values(array_filter(explode(' ', trim($name)), fn($val) => mb_strlen($val) >= 3 and in_array($val, self::EXCLUDED_WORDS) === FALSE and in_array($val, self::CALENDAR_WORDS) === FALSE and in_array($val, self::LINK_WORDS) === FALSE));
	}

	/**
	 * Les formes juridiques et les mots du métier ou des relevés, qui reviennent dans les noms de beaucoup
	 * de fournisseurs et dans les libellés bancaires sans en désigner aucun. Liste propre à
	 * `getNameWords()` : `EXCLUDED_WORDS` sert aussi au tiers suggéré d'une opération, que l'élargir
	 * changerait.
	 */
	const NAME_COMMON_WORDS = [
		'sarl', 'sas', 'earl', 'gaec', 'scea', 'cave', 'caves', 'maitre', 'notaire', 'ferme', 'domaine',
		'chateau', 'les', 'des', 'cabinet', 'garage', 'boulangerie', 'epicerie', 'restaurant', 'france',
		'vins', 'sud', 'ouest', 'monsieur', 'madame',
		'eurl', 'scop', 'cuma', 'selarl', 'gmbh', 'limited', 'etablissements', 'societe', 'compagnie',
		'agricole', 'credit', 'banque', 'mutuel', 'mutuelle', 'fermes', 'jardin', 'jardins', 'terre', 'terres', 'saint', 'sainte', 'centre', 'groupe', 'group',
		'cooperative', 'coop', 'distribution', 'transport', 'transports', 'location', 'magasin', 'marche', 'europe', 'franc', 'commercial', 'international',
		'service', 'services', 'siege', 'agence', 'contact', 'station',
		'boucherie', 'charcuterie', 'fromagerie', 'pharmacie', 'hotel', 'librairie', 'pressing', 'traiteur', 'brasserie', 'pizzeria', 'quincaillerie', 'boulangeries',
	];

	/**
	 * Les mots qui désignent un nom : ceux de `normalizeName()`, sans les mots communs, et de quatre
	 * lettres au moins, un mot plus court se trouvant au hasard dans un libellé.
	 *
	 * @return string[]
	 */
	public static function getNameWords(string $name): array {

		return array_values(array_unique(array_filter(
			self::normalizeName($name),
			fn(string $word) => (
				mb_strlen($word) >= 4 and
				in_array($word, self::NAME_COMMON_WORDS) === FALSE
			)
		)));

	}

	/**
	 * Un nom se lit dans des libellés quand les mots qu'on y trouve couvrent au moins la moitié de ses
	 * mots (un nom d'un mot : ce mot). Un seul mot ne suffit pas à un nom long, que son mot le plus
	 * courant ferait reconnaître partout.
	 *
	 * Un mot se trouve tel quel, ou à une lettre près quand il en compte au moins
	 * `NAME_TYPO_LENGTH` (`matchesNameWord()`) : un libellé de carte écrit le commerçant comme il a été
	 * saisi (« atypyc » pour Atypic). La tolérance s'arrête là, alors que `scoreNameMatch()` admet des mots
	 * voisins : un tiers suggéré se devine parmi ceux de la structure, alors qu'un nom qui ajoute un point
	 * à un indice doit se lire dans le libellé.
	 *
	 * @param string[] $nameWords les mots du nom (`getNameWords()`)
	 * @param array<?string> $labels les libellés, chacun pouvant manquer
	 */
	public static function matchesNameWords(array $nameWords, array $labels): bool {

		if($nameWords === []) {
			return FALSE;
		}

		$labelWords = self::getLabelWords($labels);

		$found = count(array_filter($nameWords, fn(string $nameWord) => self::matchesNameWord($nameWord, $labelWords)));

		return ($found * 2 >= count($nameWords));

	}

	/**
	 * Un nom lu sur une pièce est confirmé quand chacun de ses mots se lit dans les libellés, au sens de
	 * `matchesNameWord()`. La moitié de `matchesNameWords()` ne suffit pas ici : une lecture qui écorche un
	 * mot sur deux (« FEU VERT CLÉONONT FÉBRIN ») rend un nom faux qui se retrouverait partout dans le
	 * titre, les tiers et la reconnaissance. Un nom sans mot distinctif (« EDF », un nom fait de mots
	 * communs) se juge sur tous ses mots de trois lettres ; un nom sans aucun mot n'est jamais confirmé.
	 *
	 * @param array<?string> $labels les libellés, chacun pouvant manquer
	 */
	public static function isNameConfirmed(string $name, array $labels): bool {

		$nameWords = self::getNameWords($name);

		if($nameWords === []) {
			$nameWords = array_values(array_unique(self::normalizeName($name)));
		}

		if($nameWords === []) {
			return FALSE;
		}

		$labelWords = self::getLabelWords($labels);

		foreach($nameWords as $nameWord) {

			if(self::matchesNameWord($nameWord, $labelWords) === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	/**
	 * @param array<?string> $labels
	 * @return string[]
	 */
	private static function getLabelWords(array $labels): array {

		$labelWords = [];

		foreach($labels as $label) {

			if($label !== NULL) {
				$labelWords = array_merge($labelWords, self::normalizeName($label));
			}

		}

		return array_values(array_unique($labelWords));

	}

	/**
	 * Le nombre de lettres à partir duquel un mot du nom se reconnaît à une lettre près (une lettre
	 * changée, ajoutée ou retirée). Un libellé de carte tronque ou écorche les mots longs
	 * (« carburan », « atypyc ») ; un mot de cinq lettres en devient un autre au hasard d'une lettre
	 * (« pause » lu dans « Marie-Paule »), et à sept on perd « atypic ». Mesuré le 05/11/2026 sur les
	 * paires justificatif et opération de la dev.
	 */
	const NAME_TYPO_LENGTH = 6;

	/**
	 * @param string[] $labelWords les mots des libellés (`normalizeName()`)
	 */
	private static function matchesNameWord(string $nameWord, array $labelWords): bool {

		if(in_array($nameWord, $labelWords, TRUE)) {
			return TRUE;
		}

		if(strlen($nameWord) < self::NAME_TYPO_LENGTH) {
			return FALSE;
		}

		// Les mots sont en ASCII depuis `normalizeName()` : `levenshtein()` compte des lettres
		foreach($labelWords as $labelWord) {

			if(levenshtein($nameWord, $labelWord) === 1) {
				return TRUE;
			}

		}

		return FALSE;

	}

	// Chat GPT a écrit cette fonction
	// https://fr.wikipedia.org/wiki/Distance_de_Jaro-Winkler
	public static function jaroWinkler(string $s1, string $s2): float {
		// implémentation adaptée de Wikipédia, robuste et courte
		$m = 0;
		$t = 0;
		$l = 0;

		$s1_len = strlen($s1);
		$s2_len = strlen($s2);

		if ($s1_len === 0 && $s2_len === 0) return 1.0;

		$match_distance = (int) floor(max($s1_len, $s2_len) / 2) - 1;

		$s1_matches = array_fill(0, $s1_len, false);
		$s2_matches = array_fill(0, $s2_len, false);

		// Count matches
		for ($i = 0; $i < $s1_len; $i++) {
			$start = max(0, $i - $match_distance);
			$end   = min($i + $match_distance + 1, $s2_len);

			for ($j = $start; $j < $end; $j++) {
				if ($s2_matches[$j]) continue;
				if ($s1[$i] !== $s2[$j]) continue;
				$s1_matches[$i] = $s2_matches[$j] = true;
				$m++;
				break;
			}
		}

		if ($m === 0) return 0.0;

		// Count transpositions
		$k = 0;
		for ($i = 0; $i < $s1_len; $i++) {
			if (!$s1_matches[$i]) continue;
			while (!$s2_matches[$k]) $k++;
			if ($s1[$i] !== $s2[$k]) $t++;
			$k++;
		}

		$jaro = (1/3) * ($m / $s1_len + $m / $s2_len + ($m - $t/2) / $m);

		// Jaro-Winkler prefix
		for ($i = 0; $i < min(4, $s1_len, $s2_len); $i++) {
			if ($s1[$i] === $s2[$i]) $l++;
			else break;
		}

		return $jaro + $l * 0.1 * (1 - $jaro);
	}

	public static function scoreNameMatch(string $thirdPartyName, string $comparisonString, float $ratio = 0.30): float {

		$comparisonNormalized = self::normalizeName($comparisonString);
		$thirdPartyNormalized = self::normalizeName($thirdPartyName);

		$score = 0;
		$matches = 0;

		foreach($thirdPartyNormalized as $thirdPartyWord) {
			foreach($comparisonNormalized as $comparedWord) {
				if($thirdPartyWord === $comparedWord) {
					$score += 100;
					$matches++;
					continue 2;
				}

				$sim = self::jaroWinkler($thirdPartyWord, $comparedWord);

				if ($sim >= 0.95) {
					// quasi identique
					$score += 100;
					$matches++;
					continue 2;
				}

				if ($sim >= 0.90) {
					// variante légère acceptable
					$score += 60;
					$matches++;
					continue 2;
				}
			}
		}

		if(count($thirdPartyNormalized) > 0 and ($matches / count($thirdPartyNormalized)) < $ratio) {
			return 0; // rejet direct
		}

		return $score;
	}

	/**
	 * `$match` à FALSE laisse les justificatifs à l'appelant, qui crée des tiers par lots et les rapproche
	 * ensemble une fois sa transaction validée (`CsvLib::importThirdParties()`).
	 *
	 * Un tiers qui porte un SIREN ou un SIRET est complété par l'annuaire des entreprises une fois validée la transaction
	 * qui le porte, celle de l'appelant comprise (`updateFromDirectoryAfterCommit()`) : toutes les voies de création
	 * passent ici.
	 */
	public static function create(ThirdParty $e, bool $match = TRUE): void {

		ThirdParty::model()->beginTransaction();

			$e['normalizedName'] = self::normalizeName($e['name']);

			parent::create($e);

			self::updateFromDirectoryAfterCommit($e);

			if($match and \structure\Structure::getConnected()->conf(\structure\Feature::class)['hasAccounting']) {
				\proof\MatchLib::matchCreatedThirdParties(new \Collection([$e]));
			}

		ThirdParty::model()->commit();

	}

	/**
	 * Retirer la marque de TVA sur les encaissements laisse au règlement les factures de biens de ce fournisseur encore à
	 * régler, qu'elle y laissait (`vat\DeclarationPurchaseLib::getPostponedBySupplier()`) : chacune reçoit le choix « au
	 * règlement », que l'utilisateur peut encore changer sur la facture. La règle les lit avec la marque, donc avant
	 * qu'elle soit retirée.
	 *
	 * Un SIREN ou un SIRET écrit après la création complète le tiers par l'annuaire comme à sa création
	 * (`updateFromDirectoryAfterCommit()`). L'écriture de l'annuaire elle-même (`updateFromDirectory()`) ne porte ni
	 * l'un ni l'autre, et n'en appelle donc pas une seconde.
	 */
	public static function update(ThirdParty $e, array $properties): void {

		// Le nom normalisé suit le nom, comme à la création (`create()`), sans quoi il garderait les mots de l'ancien
		if(in_array('name', $properties, TRUE)) {
			$e['normalizedName'] = self::normalizeName($e['name']);
			$properties[] = 'normalizedName';
		}

		// Le nom de famille et les prénoms sont ceux d'une personne physique, et partent avec elle dans la même écriture
		if(
			in_array('type', $properties, TRUE) and
			$e['type'] !== ThirdParty::NATURAL
		) {
			$e['lastName'] = NULL;
			$e['firstNames'] = NULL;
			$properties = array_values(array_unique(array_merge($properties, ['lastName', 'firstNames'])));
		}

		if(in_array('hasSupplierVatOnPayment', $properties, TRUE) === FALSE or $e['hasSupplierVatOnPayment']) {
			parent::update($e, $properties);
		} else {
			self::updateRemovingSupplierVatOnPayment($e, $properties);
		}

		if(array_intersect(['siren', 'siret'], $properties) !== []) {
			self::updateFromDirectoryAfterCommit($e);
		}

	}

	private static function updateRemovingSupplierVatOnPayment(ThirdParty $e, array $properties): void {

		ThirdParty::model()->beginTransaction();

			// Relue sous verrou : seul un retrait change le sort des factures
			$hasSupplierVatOnPayment = ThirdParty::model()
				->select('hasSupplierVatOnPayment')
				->whereId($e)
				->option('for-update')
				->getValue('hasSupplierVatOnPayment');

			if($hasSupplierVatOnPayment) {

				foreach(\vat\DeclarationPurchaseLib::getPostponedBySupplier($e) as $eInvoicing) {

					$eInvoicing['vatDeductionChoice'] = \invoicing\Invoicing::PAYMENT;

					\invoicing\InvoicingLib::update($eInvoicing, ['vatDeductionChoice']);

				}

			}

			parent::update($e, $properties);

		ThirdParty::model()->commit();

	}

	/**
	 * Pose sur le tiers ce que l'annuaire des entreprises dit de son SIREN pour la déclaration des honoraires
	 * (`\structure\StructureLib::getPersonIdentity()`) : sa nature, et pour un entrepreneur individuel son nom et ses
	 * prénoms. Une valeur déjà posée sur le tiers prime sur l'annuaire, qui ne la remplace jamais. Une nature posée qui
	 * contredit l'annuaire ne reçoit aucun nom : il serait celui d'une autre personne que celle que le tiers désigne.
	 * Un nom plus long que sa colonne reste vide : coupé, il ne serait plus celui de la personne.
	 *
	 * Rien n'est écrit : l'appelant écrit les propriétés rendues. `$request` remplace l'appel dans les tests.
	 *
	 * @return array Les propriétés posées, vide si l'annuaire ne répond pas, ne diffuse pas la nature, ou si tout était
	 * déjà posé
	 */
	public static function fillFromDirectory(ThirdParty $e, ?\Closure $request = NULL): array {

		$e->expects(['siren', 'siret', 'type', 'lastName', 'firstNames']);

		$siren = $e->getSiren();

		if($siren === NULL) {
			return [];
		}

		$identity = \structure\StructureLib::getPersonIdentity($siren, $request);

		if($identity === NULL or $identity['natural'] === NULL) {
			return [];
		}

		$type = $identity['natural'] ? ThirdParty::NATURAL : ThirdParty::LEGAL;
		$properties = [];

		if($e['type'] === NULL) {
			$e['type'] = $type;
			$properties[] = 'type';
		} else if($e['type'] !== $type) {
			return [];
		}

		if($type === ThirdParty::LEGAL) {
			return $properties;
		}

		foreach(['lastName', 'firstNames'] as $property) {

			[, $max] = ThirdParty::model()->getPropertyRange($property);

			if(
				$e[$property] === NULL and
				$identity[$property] !== NULL and
				mb_strlen($identity[$property]) <= $max
			) {
				$e[$property] = $identity[$property];
				$properties[] = $property;
			}

		}

		return $properties;

	}

	/**
	 * Complète le tiers par l'annuaire (`updateFromDirectory()`) une fois validée la transaction ouverte, tout de suite
	 * s'il n'y en a pas : l'annuaire peut tarder plusieurs secondes, et une transaction ouverte pendant ce temps tiendrait
	 * ses verrous. Un `rollBack()` jette l'appel avec le tiers. Un tiers sans SIREN ni SIRET n'appelle rien.
	 *
	 * L'appel ne fait rien si la structure ouverte au commit n'est plus celle du tiers : il relirait, et écrirait, le
	 * tiers de même identifiant d'une autre structure. Il ne la rouvre pas, `\structure\StructureLib::connectDatabase()`
	 * migrant la base. Un échec de l'annuaire ou de l'écriture est consigné, jamais levé : le tiers est déjà créé, et un
	 * rappel qui lève ferait lever le `commit()` de l'appelant. Un tiers resté sans réponse garde une nature vide, que
	 * reprend un nouveau passage de `thirdParty/configure/fillTypeFromDirectory`.
	 *
	 * Sans structure ouverte, l'appel ne se pose pas : il n'aurait aucune base où relire le tiers, et `create()` ne
	 * doit pas lever après son insert.
	 */
	public static function updateFromDirectoryAfterCommit(ThirdParty $e): void {

		if(
			$e->getSiren() === NULL or
			\structure\Structure::hasConnected() === FALSE
		) {
			return;
		}

		$eStructure = \structure\Structure::getConnected();

		ThirdParty::model()->afterCommit(NULL, function() use($e, $eStructure) {

			if(\structure\Structure::isConnected($eStructure) === FALSE) {
				return;
			}

			try {
				self::updateFromDirectory($e, self::$directoryRequest ?? self::getDirectoryRequest());
			} catch(\Throwable $exception) {
				\dev\ErrorPhpLib::handleException($exception);
			}

		});

	}

	/**
	 * L'appel du produit : trois secondes au plus, une redemande sur un refus de débit, quatre appels par seconde au
	 * plus par processus. Une requête web cesse d'appeler `DIRECTORY_SECONDS` après son début, pour qu'un import de
	 * nombreux tiers ne fasse pas attendre l'utilisateur sans fin ; les tiers suivants restent vides. La ligne de
	 * commande (tâche de fond, file, script) n'a pas de borne.
	 */
	private static function getDirectoryRequest(): \Closure {

		$request = \structure\StructureLib::getCompanyApiRequest([
			CURLOPT_TIMEOUT => 3,
			CURLOPT_CONNECTTIMEOUT => 3,
		], retries: 1, interval: 250000);

		return function(array $params) use($request): ?string {

			if(self::isDirectoryOpen() === FALSE) {
				return NULL;
			}

			return $request($params);

		};

	}

	/**
	 * Si la requête en cours peut encore appeler l'annuaire ou geo.api.gouv.fr : une requête web cesse
	 * `DIRECTORY_SECONDS` après son début, la ligne de commande n'a pas de borne.
	 */
	public static function isDirectoryOpen(): bool {

		if(self::$directoryOpen !== NULL) {
			return (self::$directoryOpen)();
		}

		return (PHP_SAPI === 'cli' or microtime(TRUE) <= SERVER('REQUEST_TIME_FLOAT', 'float') + self::DIRECTORY_SECONDS);

	}

	/**
	 * Écrit sur le tiers ce que l'annuaire dit de son SIREN (`fillFromDirectory()`), appelée par
	 * `updateFromDirectoryAfterCommit()`. Le tiers est relu en base, pour que seule une valeur enregistrée prime sur
	 * l'annuaire. Un annuaire muet ne change rien. `$request` remplace l'appel dans les tests.
	 *
	 * Un tiers dont la nature est posée est tenu pour complet et n'interroge pas l'annuaire : un entrepreneur à
	 * diffusion partielle garde une nature sans nom (`\structure\StructureLib::getPersonIdentity()`), et chaque
	 * enregistrement de sa fiche referait sinon un appel qui ne lui donnerait rien de plus. Ni le nom resté vide d'un
	 * tel tiers, ni une nature que l'annuaire contredirait depuis, ne sont donc relus par cette méthode.
	 */
	public static function updateFromDirectory(ThirdParty $e, ?\Closure $request = NULL): void {

		$eThirdParty = self::getById($e['id'], ['id', 'siren', 'siret', 'type', 'lastName', 'firstNames']);

		if($eThirdParty->empty() or $eThirdParty['type'] !== NULL) {
			return;
		}

		$properties = self::fillFromDirectory($eThirdParty, $request);

		if($properties !== []) {
			self::updateFilledFromDirectory($eThirdParty, $properties);
		}

	}

	/**
	 * Écrit les propriétés que `fillFromDirectory()` a posées sur le tiers si sa nature est encore vide en base, et rend
	 * FALSE sans rien écrire sinon. L'annuaire répond plusieurs secondes après la lecture du tiers, et une nature choisie
	 * sur sa fiche pendant ce temps prime sur lui. Elle est relue sous verrou dans la transaction qui écrit, pour
	 * qu'aucune écriture de la fiche ne passe entre la relecture et l'écriture.
	 */
	public static function updateFilledFromDirectory(ThirdParty $e, array $properties): bool {

		ThirdParty::model()->beginTransaction();

			$typeEmpty = ThirdParty::model()
				->whereId($e)
				->whereType(NULL)
				->option('for-update')
				->exists();

			if($typeEmpty) {
				self::update($e, $properties);
			}

		ThirdParty::model()->commit();

		return $typeEmpty;

	}

	/**
	 * Le code NAF du SIREN du tiers dans l'annuaire, qui met en tête la profession qui lui correspond, NULL sans SIREN
	 * ou sans code diffusé. Le code est public et ne dépend d'aucune structure : il se garde dans le cache partagé sous
	 * le seul SIREN, la réponse vide comprise, en chaîne vide que `get()` distingue d'une clé absente (`FALSE`), pour
	 * qu'une fiche sans code diffusé ne rappelle pas l'annuaire à chaque rendu.
	 */
	public static function getNaf(ThirdParty $e, ?\Closure $request = NULL): ?string {

		$siren = $e->getSiren();

		if($siren === NULL or \structure\Structure::checkSiren($siren) === FALSE) {
			return NULL;
		}

		$key = 'thirdParty-naf-'.$siren;
		$naf = \Cache::redis()->get($key);

		if($naf === FALSE) {

			$identity = \structure\StructureLib::getTaxReturnIdentity($siren, $request ?? self::$directoryRequest ?? self::getDirectoryRequest());
			$naf = $identity['naf'] ?? '';

			\Cache::redis()->set($key, $naf, ($naf === '') ? self::NAF_EMPTY_TIMEOUT : self::NAF_TIMEOUT);

		}

		return ($naf === '') ? NULL : $naf;

	}

	/**
	 * Complète par l'annuaire, puis par geo.api.gouv.fr, ce que la déclaration des honoraires demande au tiers : sa
	 * nature et le nom d'un entrepreneur individuel (`fillFromDirectory()`), son adresse (`fillAddress()`) et le code
	 * INSEE de sa commune (`fillCityCode()`). Une valeur posée n'est jamais remplacée, y compris une valeur saisie sur
	 * la fiche pendant les appels : l'écriture relit le tiers sous verrou (`updateFilledIfEmpty()`).
	 *
	 * geo.api.gouv.fr s'arrête avec l'annuaire, `DIRECTORY_SECONDS` après le début d'une requête web
	 * (`isDirectoryOpen()`). `$directory` et `$place` remplacent les appels dans les tests.
	 *
	 * `$answered` reçoit FALSE dès qu'un appel est resté sans réponse lue : l'annuaire sans corps, ou avec un corps
	 * qui n'est pas une liste de résultats (`\structure\StructureLib::readCompanyApi()` le tient pour une absence de
	 * réponse), geo.api.gouv.fr sans liste de communes. Une réponse lue, même vide, ne le change pas, et un tiers que
	 * rien n'interroge le garde à TRUE.
	 *
	 * @return array Les propriétés écrites
	 */
	public static function completeFromDirectory(ThirdParty $e, ?\Closure $directory = NULL, ?\Closure $place = NULL, ?bool &$answered = NULL): array {

		$answered = TRUE;

		$eThirdParty = self::getById($e['id'], ['id', 'siren', 'siret', 'type', 'lastName', 'firstNames', 'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity', 'legalCityCode', 'country']);

		if($eThirdParty->empty()) {
			return [];
		}

		$directory ??= self::$directoryRequest ?? self::getDirectoryRequest();
		$place ??= fn(array $arguments): ?array => self::isDirectoryOpen() ? \main\PlaceLib::requestCommunes($arguments) : NULL;

		$directory = function(array $params) use($directory, &$answered): ?string {

			$values = $directory($params);

			if(is_array(json_decode($values ?? '', TRUE)['results'] ?? NULL) === FALSE) {
				$answered = FALSE;
			}

			return $values;

		};

		$place = function(array $arguments) use($place, &$answered): ?array {

			$communes = $place($arguments);

			if($communes === NULL) {
				$answered = FALSE;
			}

			return $communes;

		};

		$properties = ($eThirdParty['type'] === NULL) ? self::fillFromDirectory($eThirdParty, $directory) : [];

		$siren = $eThirdParty->getSiren();
		$identity = ($siren === NULL) ? NULL : \structure\StructureLib::getTaxReturnIdentity($siren, $directory);

		$properties = array_merge(
			$properties,
			self::fillAddress($eThirdParty, $identity),
			self::fillCityCode($eThirdParty, $identity, $place)
		);

		if($properties === []) {
			return [];
		}

		return self::updateFilledIfEmpty($eThirdParty, $properties);

	}

	/**
	 * Pose sur le tiers l'adresse de l'établissement que l'annuaire rend (`\structure\StructureLib::getTaxReturnIdentity()`)
	 * quand aucune n'est saisie : une adresse saisie, même en partie, décrit le tiers mieux que le siège de son SIREN, et
	 * la compléter par morceaux mêlerait deux adresses. Une valeur plus longue que sa colonne laisse l'adresse vide.
	 *
	 * Rien n'est écrit : l'appelant écrit les propriétés rendues.
	 */
	public static function fillAddress(ThirdParty $e, ?array $identity): array {

		$e->expects(['legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity', 'country']);

		if(
			$identity === NULL or
			$identity['postcode'] === NULL or
			$identity['city'] === NULL or
			self::isFrance($e) === FALSE or
			array_any(['legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity'], fn(string $property) => $e[$property] !== NULL)
		) {
			return [];
		}

		$street = trim(implode(' ', array_filter([$identity['number'], $identity['repetition'], $identity['type'], $identity['street']], fn(?string $value) => $value !== NULL)));

		$values = [
			'legalStreet1' => ($street === '') ? NULL : $street,
			'legalStreet2' => $identity['complement'],
			'legalPostcode' => $identity['postcode'],
			'legalCity' => $identity['city'],
		];

		foreach($values as $property => $value) {

			[, $max] = ThirdParty::model()->getPropertyRange($property);

			if($value !== NULL and $max !== NULL and mb_strlen($value) > $max) {
				return [];
			}

		}

		$values = array_filter($values, fn(?string $value) => $value !== NULL);

		foreach($values as $property => $value) {
			$e[$property] = $value;
		}

		return array_keys($values);

	}

	/**
	 * Pose le code INSEE de la commune du tiers quand il est vide, pour une adresse en France : celui de l'annuaire
	 * quand l'adresse du tiers est celle que l'annuaire rend (même code postal et même commune), sinon celui que
	 * geo.api.gouv.fr donne de son code postal et de sa commune (`\main\PlaceLib::getCityCode()`). Le code est gardé tel
	 * que la source le donne, sans contrôle de son ancienneté : une commune fusionnée depuis garde le sien. Un code de
	 * l'annuaire qui n'a pas la forme d'un code INSEE (`\main\PlaceLib::checkCityCode()`) n'est pas gardé, et la
	 * commune est demandée à geo.api.gouv.fr.
	 *
	 * Rien n'est écrit : l'appelant écrit les propriétés rendues.
	 */
	public static function fillCityCode(ThirdParty $e, ?array $identity, ?\Closure $place = NULL): array {

		$e->expects(['legalPostcode', 'legalCity', 'legalCityCode', 'country']);

		if(
			$e['legalCityCode'] !== NULL or
			$e['legalPostcode'] === NULL or
			$e['legalCity'] === NULL or
			self::isFrance($e) === FALSE
		) {
			return [];
		}

		if(
			is_string($identity['cityCode'] ?? NULL) and
			\main\PlaceLib::checkCityCode($identity['cityCode']) and
			$identity['postcode'] === $e['legalPostcode'] and
			toFqn($identity['city'] ?? '') === toFqn($e['legalCity'])
		) {
			$cityCode = $identity['cityCode'];
		} else {
			$cityCode = \main\PlaceLib::getCityCode($e['legalPostcode'], $e['legalCity'], $place);
		}

		if($cityCode === NULL) {
			return [];
		}

		$e['legalCityCode'] = $cityCode;

		return ['legalCityCode'];

	}

	private static function isFrance(ThirdParty $e): bool {
		return ($e['country']->empty() or $e['country']['id'] === \user\UserSetting::FR);
	}

	/**
	 * Écrit celles des propriétés posées sur le tiers qui sont encore vides en base, relues sous verrou dans la
	 * transaction qui écrit : une valeur saisie sur la fiche pendant les appels prime sur l'annuaire.
	 *
	 * @return array Les propriétés écrites
	 */
	public static function updateFilledIfEmpty(ThirdParty $e, array $properties): array {

		ThirdParty::model()->beginTransaction();

			$eThirdPartyLocked = ThirdParty::model()
				->select($properties)
				->whereId($e)
				->option('for-update')
				->get();

			$propertiesEmpty = array_values(array_filter($properties, fn(string $property) => ($eThirdPartyLocked->notEmpty() and $eThirdPartyLocked[$property] === NULL)));

			// Le nom que l'annuaire donne est celui de la nature qu'il donne : une nature choisie entre-temps le refuse
			if(in_array('type', $properties, TRUE) and in_array('type', $propertiesEmpty, TRUE) === FALSE) {
				$propertiesEmpty = array_values(array_diff($propertiesEmpty, ['lastName', 'firstNames']));
			}

			$properties = $propertiesEmpty;

			if($properties !== []) {
				self::update($e, $properties);
			}

		ThirdParty::model()->commit();

		return $properties;

	}

	public static function delete(ThirdParty $e): void {

		if(
			\structure\Structure::getConnected()->conf(\structure\Feature::class)['hasAccounting'] and
			\journal\PatternThirdParty::model()->whereThirdParty($e)->exists()
		) {
			ThirdParty::fail('deletePatternUsed');
			return;
		}

		ThirdParty::model()->beginTransaction();

			parent::delete($e);

			if(\structure\Structure::getConnected()->conf(\structure\Feature::class)['hasAccounting']) {
				\proof\ProofLib::detachThirdParty($e);
			}

			// Les emprunts vivent dans la base de la structure avec ou sans comptabilité, comme les tiers
			\loan\LoanLib::detachThirdParty($e);

		ThirdParty::model()->commit();

	}

	public static function updateElectronicAddresses(\structure\Structure $eStructure, ThirdParty $eThirdParty): void {

		// Le tiers vit dans la base de sa structure et le client dans la base commune : l'id du
		// tiers n'est unique que borné par la structure, sinon on ramasse tout le parc.
		$cCustomer = \selling\Customer::model()
			->select('id')
			->whereStructure($eStructure)
			->whereThirdParty($eThirdParty)
			->getCollection();

		$electronicAddresses = \selling\Invoice::model()
			->select('customerElectronicAddress')
			->whereStructure($eStructure)
			->whereCustomer('IN', $cCustomer)
			->whereCustomerElectronicAddress('!=', NULL)
			->getColumn('customerElectronicAddress');

		$eThirdParty = self::getById($eThirdParty['id']);

		$electronicAddresses = array_unique(array_merge($eThirdParty['electronicAddresses'], $electronicAddresses));
		sort($electronicAddresses);

		ThirdParty::model()->update($eThirdParty, ['electronicAddresses' => $electronicAddresses]);

	}

	public static function addElectronicAddress(ThirdParty $eThirdParty, string $electronicAddress): void {

		if(AddressLib::checkByThirdParty($eThirdParty, $electronicAddress) === FALSE) {
			\Fail::log('Address::format.incorrect');
			return;
		}

		// Sans plateforme, aucun annuaire ne peut être consulté (NULL) : l'adresse au bon format est gardée
		// sur la fiche, et rien ne peut partir vers elle tant qu'aucune plateforme n'est déclarée
		try {
			$exists = \invoicing\PlatformLib::checkDirectory($eThirdParty['siren'], $electronicAddress);
		} catch(\invoicing\PlatformUnreachableException $e) {
			// L'adresse ne s'ajoute pas sans avoir été trouvée dans un annuaire
			\Fail::log($e->getFqn());
			return;
		}

		if($exists === FALSE and LIME_ENV !== ENV_DEV) {
			\Fail::log('Address::unknown');
			return;
		}

		if($eThirdParty['electronicAddresses'] === NULL) {
			$eThirdParty['electronicAddresses'] = [];
		}

		if(in_array($electronicAddress, $eThirdParty['electronicAddresses'])) {
			return;
		}

		$eThirdParty['electronicAddresses'][] = $electronicAddress;
		sort($eThirdParty['electronicAddresses']);

		ThirdParty::model()->update($eThirdParty, $eThirdParty->extracts(['electronicAddresses']));

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_THIRD_PARTY_ADDRESS_ADD, ['thirdParty' => $eThirdParty, 'address' => $electronicAddress]);

	}

	/**
	 * Retire des adresses sans la garde d'usage de deleteElectronicAddress() : une adresse venue
	 * d'une autre structure est déjà posée sur des factures de celle-ci, et c'est ce qu'on répare.
	 */
	public static function deleteForeignElectronicAddresses(ThirdParty $eThirdParty, array $electronicAddresses): void {

		$eThirdParty['electronicAddresses'] = array_values(array_diff($eThirdParty['electronicAddresses'], $electronicAddresses));

		ThirdParty::model()->update($eThirdParty, $eThirdParty->extracts(['electronicAddresses']));

	}

	public static function deleteElectronicAddress(ThirdParty $eThirdParty, string $electronicAddress): void {

		if(empty($eThirdParty['electronicAddresses']) or in_array($electronicAddress, $eThirdParty['electronicAddresses']) === FALSE) {
			return;
		}

		// On vérifie qu'elle n'a pas été utilisée quelque part
		if(AddressLib::isAddressUsed($electronicAddress)) {
			\Fail::log('Address::alreadyInUse');
			return;
		}

		$key = array_search($electronicAddress, $eThirdParty['electronicAddresses']);
		if($key === FALSE) {
			return;
		}

		unset($eThirdParty['electronicAddresses'][$key]);
		$eThirdParty['electronicAddresses'] = array_unique($eThirdParty['electronicAddresses']);
		sort($eThirdParty['electronicAddresses']);

		ThirdParty::model()->update($eThirdParty, $eThirdParty->extracts(['electronicAddresses']));

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_THIRD_PARTY_ADDRESS_DELETE, ['thirdParty' => $eThirdParty, 'address' => $electronicAddress]);

	}

	private static function loadFinancialYearAccrual(ThirdParty $eThirdParty): void {

		if(\structure\Structure::getConnected()->conf(\structure\Feature::class)['hasAccounting']) {
			$eThirdParty['eFinancialYearAccrual'] = \financialYear\FinancialYearLib::getFirstOpenAccrual();
		} else {
			$eThirdParty['eFinancialYearAccrual'] = new \financialYear\FinancialYear();
		}

	}

	/**
	 * Le tiers de l'associé qu'est ce membre, quand rien n'est à deviner : le membre est relié à un tiers,
	 * qui porte un compte courant d'associé et un seul. Vide sinon, et l'écriture d'un justificatif qu'il
	 * a payé de son argent ne se propose pas.
	 */
	public static function getAssociateByUser(\user\User $eUser): ThirdParty {

		if($eUser->empty()) {
			return new ThirdParty();
		}

		$eThirdParty = ThirdParty::model()
			->select(ThirdParty::getSelection())
			->whereUser($eUser)
			->get();

		if(
			$eThirdParty->empty() or
			\account\AccountLib::countAssociateClasses($eThirdParty) !== 1
		) {
			return new ThirdParty();
		}

		return $eThirdParty;

	}

	/**
	 * Les personnes de l'équipe que le formulaire propose de relier au tiers.
	 */
	public static function loadUsers(ThirdParty $eThirdParty): void {

		$eThirdParty['cUser'] = \structure\MemberLib::getUsersActiveByStructure(\structure\Structure::getConnected());

	}

	public static function loadAccountNumbersNext(ThirdParty $eThirdParty): void {

		self::loadFinancialYearAccrual($eThirdParty);

		foreach(ThirdParty::ACCOUNT_NUMBER_PREFIXES as $property => $prefix) {
			$eThirdParty[$property.'Next'] = $eThirdParty['eFinancialYearAccrual']->notEmpty() ? self::getNextAccountNumber($property) : NULL;
		}

	}

	/**
	 * Le nom de chaque tiers, par numéro de compte qu'il porte, fournisseur ou client. Un numéro n'est
	 * porté que par une fiche (isAccountNumberTaken()).
	 */
	public static function getNamesByAccountNumber(): array {

		$cThirdParty = ThirdParty::model()
			->select(['name', 'supplierAccountNumber', 'customerAccountNumber'])
			->or(
				fn() => $this->whereSupplierAccountNumber('!=', NULL),
				fn() => $this->whereCustomerAccountNumber('!=', NULL),
			)
			->getCollection();

		$names = [];

		foreach($cThirdParty as $eThirdParty) {

			foreach(array_keys(ThirdParty::ACCOUNT_NUMBER_PREFIXES) as $property) {

				if($eThirdParty[$property] !== NULL) {
					$names[$eThirdParty[$property]] = $eThirdParty['name'];
				}

			}

		}

		return $names;

	}

	public static function getNextAccountNumber(string $property): string {

		$prefix = ThirdParty::ACCOUNT_NUMBER_PREFIXES[$property];
		$pattern = '"^'.$prefix.'[0-9]{5}$"';

		$lastAccount = \account\Account::model()
			->select(['last' => new \Sql('MAX(CAST(IF(class REGEXP '.$pattern.', class, "0") AS UNSIGNED))', 'int')])
			->get()['last'] ?? 0;

		$lastThirdParty = ThirdParty::model()
			->select(['last' => new \Sql('MAX(CAST(IF('.$property.' REGEXP '.$pattern.', '.$property.', "0") AS UNSIGNED))', 'int')])
			->get()['last'] ?? 0;

		$accountNumber = max($lastAccount, $lastThirdParty, (int)($prefix.'00000')) + 1;

		// La fiche refuserait un numéro de 8 que commence déjà celui d'un tiers, ou qui est le libellé au
		// journal d'un compte du plan plus court, complété par des 0 : 4110001 y devient 41100010.
		while(
			self::isAccountNumberOverlapping((string)$accountNumber) or
			\account\Account::model()->whereClass('IN', ThirdParty::getClassesCompletedTo((string)$accountNumber))->exists()
		) {
			$accountNumber++;
		}

		return (string)$accountNumber;

	}

	public static function isAccountNumberTaken(string $accountNumber, ThirdParty $eThirdPartyExcluded = new ThirdParty()): bool {

		return ThirdParty::model()
			->or(
				fn() => $this->whereSupplierAccountNumber($accountNumber),
				fn() => $this->whereCustomerAccountNumber($accountNumber),
			)
			->whereId('!=', $eThirdPartyExcluded, if: $eThirdPartyExcluded->exists())
			->exists();

	}

	/**
	 * Un autre tiers porte-t-il un numéro qui commence celui-ci, ou que celui-ci commence ? Le numéro
	 * identique relève de isAccountNumberTaken(). Un numéro ne porte que des chiffres et des lettres,
	 * aucun caractère que LIKE interpréterait.
	 */
	public static function isAccountNumberOverlapping(string $accountNumber, ThirdParty $eThirdPartyExcluded = new ThirdParty()): bool {

		$mThirdParty = ThirdParty::model();
		$accountNumberSql = $mThirdParty->format($accountNumber);

		$overlaps = fn(string $property) => $property.' != '.$accountNumberSql.' AND ('.$accountNumberSql.' LIKE CONCAT('.$property.', \'%\') OR '.$property.' LIKE CONCAT('.$accountNumberSql.', \'%\'))';

		return $mThirdParty
			->or(
				fn() => $this->where($overlaps('supplierAccountNumber')),
				fn() => $this->where($overlaps('customerAccountNumber')),
			)
			->whereId('!=', $eThirdPartyExcluded, if: $eThirdPartyExcluded->exists())
			->exists();

	}

	/**
	 * Retire des tiers les numéros de compte que `$classesKept` ne contient pas, à la réinitialisation de
	 * la comptabilité (`ResetLib::reset()`) : le plan qui les portait est effacé. Écriture de masse en
	 * tableau, une par colonne : le critère se juge colonne par colonne, et le geste retire une valeur de
	 * fiche sans rien changer d'autre au tiers.
	 */
	public static function removeAccountNumbers(array $classesKept): void {

		foreach(['supplierAccountNumber', 'customerAccountNumber'] as $property) {

			ThirdParty::model()
				->where($property, 'NOT IN', $classesKept)
				->update([$property => NULL]);

		}

	}

	public static function getCustomersByThirdParty(ThirdParty $eThirdParty): \Collection {

		return \selling\Customer::model()
			->select(\selling\Customer::getSelection())
			->whereStructure(\structure\Structure::getConnected())
			->whereThirdParty($eThirdParty)
			->getCollection();

	}

	public static function getInvoicingByThirdParty(ThirdParty $eThirdParty): \Collection {

		$directionSql = \invoicing\InvoicingLib::getRoleExpression();

		return \invoicing\Invoicing::model()
			->select([
				'electronicAddress' => new \Sql('IF(buyerElectronicAddress IS NULL, sellerElectronicAddress, buyerElectronicAddress)'),
				'direction' => new \Sql($directionSql),
				'count' => new \Sql('COUNT(*)', 'int')
			])
			->or(
				fn() => $this->whereBuyerElectronicAddress('IN', $eThirdParty['electronicAddresses']),
				fn() => $this->whereSellerElectronicAddress('IN', $eThirdParty['electronicAddresses']),
			)
			->group(['electronicAddress', new \Sql($directionSql)])
			->getCollection(index: ['electronicAddress', 'direction']);



	}

}
?>
