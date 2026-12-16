<?php
namespace quotation;

/**
 * La contribution sans compte : l'état du tunnel, en session.
 *
 * Rien n'est écrit en base avant la création du compte. Une structure sans compte
 * n'a ni zone, ni segment, ni consentement au partage — trois choses sans
 * lesquelles un prix ne peut pas entrer dans un arrêté. La ferme et ses prix
 * entrent donc en base à l'inscription, et à elle seule : `createForSignUp()` est
 * appelée depuis l'observateur de `logIn`, juste après la création du compte.
 */
class ContributeLib {

	// Une clé unique pour tout le tunnel : la session est partagée avec le reste du
	// produit, et quatre clés éparses seraient quatre choses à nettoyer.
	const KEY = 'quotationContribution';

	public static function get(): array {

		if(\session\SessionLib::exists(self::KEY) === FALSE) {
			return [];
		}

		return (array)\session\SessionLib::get(self::KEY);

	}

	public static function update(array $values): void {
		\session\SessionLib::set(self::KEY, $values + self::get());
	}

	public static function clear(): void {
		\session\SessionLib::delete(self::KEY);
	}

	// La ferme que l'inscription vient de créer, le temps d'une redirection. Une clé
	// à part de KEY : `apply()` vide la contribution, et l'écran suivant a encore
	// besoin de savoir où aller.
	const STRUCTURE_SIGNUP_KEY = 'quotationContributionStructure';

	/**
	 * Le compte vient d'être créé, la ferme reste à faire.
	 *
	 * Posé depuis l'observateur de `signUpCreate` et rien de plus : cet événement est
	 * notifié à l'intérieur de la transaction qui insère l'utilisateur, et un `Fail`
	 * y annule l'inscription entière (`SignUpLib::create()`). Créer une ferme à cet
	 * endroit, c'est faire dépendre la création d'un compte de la validité d'un nom
	 * de ferme, et glisser un `CREATE DATABASE` — qui commite implicitement en
	 * MySQL — au milieu d'une transaction ouverte. La ferme se crée donc juste
	 * après, sur `logIn`.
	 */
	public static function markSignUp(): void {

		if(self::get() === []) {
			return;
		}

		self::update(['signUp' => TRUE]);

	}

	/**
	 * L'inscription qui attend sa ferme.
	 */
	public static function isSignUp(): bool {
		return ((self::get()['signUp'] ?? FALSE) === TRUE);
	}

	/**
	 * La ferme décrite au tunnel, créée pour de bon.
	 *
	 * Appelée par l'observateur de `signUpCreate`, donc au moment exact où le compte
	 * existe : c'est la première seconde où une ferme peut avoir un propriétaire. Ce
	 * qui a été saisi avant n'était qu'un brouillon en session — sans compte, une
	 * ferme n'appartient à personne et ses prix n'entrent dans aucun arrêté.
	 *
	 * Les prix suivent dans la foulée : `apply()` les transforme en suggestions et
	 * vide la session. Une connexion, elle, ne passe jamais par ici — c'est ce qui
	 * garantit que les prix ne suivent qu'une inscription.
	 */
	public static function createForSignUp(\user\User $eUser): \structure\Structure {

		// La structure d'une contribution se crée sur place, sans passer par `Structure::acceptCreate()` : la même
		// porte se lit donc ici, et la contribution reste en session.
		if(\structure\StructureSetting::$createOpen === FALSE) {
			return new \structure\Structure();
		}

		$contribution = self::get();
		$structure = $contribution['structure'] ?? [];

		if(($contribution['prices'] ?? []) === [] or ($structure['name'] ?? NULL) === NULL) {
			return new \structure\Structure();
		}

		$eStructure = new \structure\Structure([
			'type' => \structure\Structure::PRODUCER,
			'producerType' => \structure\Structure::REAL,
			// Présumée, pas choisie : l'inscription à la mercuriale ne pose la question à personne.
			// ⚠️ La clé est nécessaire et ne fait pas que documenter : `StructureLib::create()` date
			// la catégorie de tout producteur dont l'élément n'en porte pas encore.
			'producerTypeUpdatedAt' => NULL,
			'owner' => $eUser,
			'isLegal' => TRUE,
			'verifiedCountry' => FALSE,
			// Accepté à l'étape « Votre ferme », sans quoi le tunnel n'atteint pas le compte.
			'consentData' => TRUE,
			'legalEmail' => $eUser['email'],
		]);

		$fw = new \FailWatch();

		$eStructure->build(['name', 'legalCountry', 'organic'], [
			'name' => $structure['name'],
			'legalCountry' => $structure['legalCountry'] ?? NULL,
			'organic' => $structure['organic'] ?? NULL,
		]);

		// La contribution reste en session : le compte est créé, la ferme non, et rien
		// n'est perdu tant que la personne peut y revenir.
		if($fw->ko()) {
			return new \structure\Structure();
		}

		\structure\StructureLib::create($eStructure);

		self::createProductions($eStructure, $contribution['sectors'] ?? [], $eStructure['organic'] ?? NULL);

		$cQuotationApplied = self::apply($eStructure);
		$applied = 0;

		if($cQuotationApplied->notEmpty()) {

			\structure\FeatureLib::updateFeature($eStructure, 'hasQuotation', TRUE);

			SubmissionLib::contribute($eStructure, $cQuotationApplied, $eUser);

			foreach($cQuotationApplied as $eQuotation) {
				$applied += $eQuotation['prices'];
			}

		}

		\session\SessionLib::set(self::STRUCTURE_SIGNUP_KEY, [
			'structure' => $eStructure['id'],
			'applied' => $applied,
		]);

		return $eStructure;

	}

	/**
	 * Les ateliers et les secteurs cotés, d'après les filières du tunnel.
	 *
	 * Un atelier par filière, sans doublon : deux filières peuvent tomber sur le même
	 * — les légumes et les plants sont tous deux du maraîchage — et `ProductionLib`
	 * refuse un fqn déjà posé sur la ferme.
	 */
	private static function createProductions(\structure\Structure $eStructure, array $sectors, ?string $organic): void {

		if($sectors === []) {
			return;
		}

		$cSector = SectorLib::getByCommunity()->find(fn(Sector $eSector) => in_array($eSector['id'], $sectors, TRUE));

		$fqns = [];

		foreach($cSector as $eSector) {

			if($eSector['production'] !== NULL) {
				$fqns[$eSector['production']] = TRUE;
			}

			FollowLib::create(new Follow([
				'structure' => $eStructure,
				'sector' => $eSector,
			]));

		}

		foreach(array_keys($fqns) as $fqn) {

			\structure\ProductionLib::create(new \structure\Production([
				'structure' => $eStructure,
				'fqn' => $fqn,
				// Le mode déclaré à l'étape 3, et non un défaut : c'est `Production.organic`
				// qui décide du segment bio ou conventionnel des prix
				// (`ReferenceLib::getOrganic()`), et la colonne ne se laisse pas vide.
				'organic' => $organic ?? \structure\Production::NO,
			]));

		}

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		// La date distingue « a répondu » de « n'a pas été interrogée » : sans elle,
		// l'écran de saisie repose la question des filières.
		$eConfiguration['quotationSectorsAt'] = new \Sql('NOW()');

		ConfigurationLib::update($eConfiguration, ['quotationSectorsAt']);

	}

	/**
	 * La première ferme du compte dont il peut ouvrir les relevés de prix, sous les deux questions de leur page.
	 */
	public static function getOpenStructure(\Collection $ccStructureUser): \structure\Structure {

		if($ccStructureUser->offsetExists(\structure\Structure::PRODUCER)) {

			foreach($ccStructureUser[\structure\Structure::PRODUCER] as $eStructure) {

				if($eStructure->canManage() and $eStructure->acceptQuotation()) {
					return $eStructure;
				}

			}

		}

		return new \structure\Structure();

	}

	/**
	 * L'identifiant de la ferme que l'inscription vient de créer, sans le consommer.
	 *
	 * Lu par le tunnel pour savoir où renvoyer ; c'est l'écran de saisie, à
	 * l'arrivée, qui efface la trace.
	 */
	public static function getSignUpStructureId(): ?int {

		if(\session\SessionLib::exists(self::STRUCTURE_SIGNUP_KEY) === FALSE) {
			return NULL;
		}

		return ((array)\session\SessionLib::get(self::STRUCTURE_SIGNUP_KEY))['structure'] ?? NULL;

	}

	/**
	 * Combien de prix l'inscription a enregistrés, une seule fois.
	 *
	 * L'écran de saisie l'annonce à l'arrivée, puis la trace disparaît : la relire à
	 * chaque visite afficherait indéfiniment un bandeau qui parle d'un moment précis.
	 * Vérifié contre la ferme affichée — deux fermes peuvent se succéder dans une
	 * même session.
	 */
	public static function takeApplied(\structure\Structure $eStructure): int {

		if(\session\SessionLib::exists(self::STRUCTURE_SIGNUP_KEY) === FALSE) {
			return 0;
		}

		$signUp = (array)\session\SessionLib::get(self::STRUCTURE_SIGNUP_KEY);

		if(($signUp['structure'] ?? NULL) !== $eStructure['id']) {
			return 0;
		}

		\session\SessionLib::delete(self::STRUCTURE_SIGNUP_KEY);

		return (int)($signUp['applied'] ?? 0);

	}

	/**
	 * L'étape courante, déduite de ce qui est déjà là.
	 *
	 * Déduite et non stockée : un pas en arrière du navigateur, un lien partagé ou
	 * une session reprise le lendemain retombent alors sur l'écran juste, sans qu'un
	 * compteur ait à être tenu à jour.
	 */
	// L'ordre du tunnel, seul endroit où il est écrit. Il sert à déduire l'étape
	// courante et à décider si un retour en arrière est légitime.
	const STEPS = ['sector', 'prices', 'structure', 'account'];

	public static function getStep(array $contribution, ?string $requested = NULL): string {

		$reached = self::getReached($contribution);

		// Un retour en arrière est toujours accepté, une avance jamais : on ne saute
		// pas une étape en tapant son nom dans l'URL, mais on revient corriger sa
		// filière sans perdre ses prix — ils restent en session, et l'étape suivante
		// les retrouve.
		if($requested !== NULL and in_array($requested, self::STEPS, TRUE)) {

			if(array_search($requested, self::STEPS, TRUE) <= array_search($reached, self::STEPS, TRUE)) {
				return $requested;
			}

		}

		return $reached;

	}

	/**
	 * L'étape la plus avancée que la contribution permet d'atteindre.
	 */
	private static function getReached(array $contribution): string {

		if(($contribution['sectors'] ?? []) === []) {
			return 'sector';
		}

		if(($contribution['prices'] ?? []) === []) {
			return 'prices';
		}

		if(($contribution['structure'] ?? NULL) === NULL) {
			return 'structure';
		}

		return 'account';

	}

	/**
	 * Les étapes déjà franchies, pour que le fil d'étapes puisse y renvoyer.
	 */
	public static function getReachable(array $contribution): array {

		$reached = array_search(self::getReached($contribution), self::STEPS, TRUE);

		return array_slice(self::STEPS, 0, $reached + 1);

	}

	/**
	 * Les cotations des filières choisies, dans l'ordre du référentiel.
	 *
	 * En saison seulement si QuotationSetting::SEASON_FILTER le demande : hors
	 * saison une cotation ne se remplit pas, mais tant que le panel se construit une
	 * liste tronquée coûte plus cher qu'une liste longue.
	 *
	 * Les garde-fous sont posés comme sur l'écran des contributeurs : une saisie au
	 * décuple se signale au moment où elle est faite, pas au moment où elle fausse un
	 * arrêté. Quelqu'un qui n'a pas de compte n'a personne pour le lui dire ensuite.
	 */
	public static function getQuotations(array $sectors): \Collection {

		if($sectors === []) {
			return new \Collection();
		}

		$select = Quotation::getSelection();
		$select['unit'] = ['id', 'singular', 'short', 'fqn'];
		$select['plant'] = ['id', 'name', 'fqn'];
		$select['sector'] = ['name', 'position', 'community'];

		$cQuotation = Quotation::model()
			->select($select)
			->whereStatus(Quotation::ACTIVE)
			->whereSector('IN', $sectors)
			// Le tunnel est public : il ne propose que le référentiel de Ouvretaferme, et
			// jamais la cotation d'un groupe, dont on ne fait pas partie.
			->whereCommunity(NULL)
			->getCollection(index: 'id');

		// Le même réglage que l'écran en ferme : le tunnel public demande les mêmes
		// prix, et deux listes différentes pour un même référentiel donneraient à
		// celui qui passe des deux côtés le sentiment d'un référentiel instable.
		// find() et non filter() : filter() viderait $cQuotation en place.
		if(QuotationSetting::SEASON_FILTER) {

			$month = (int)\Clock::format('n');

			$cQuotation = $cQuotation->find(
				fn(Quotation $eQuotation) => in_array($month, (array)$eQuotation['seasonMonths'], TRUE)
			);

		}

		SuggestionLib::addGuards($cQuotation);

		return SuggestionLib::sortByPlant($cQuotation);

	}

	/**
	 * Les filières postées existent-elles ?
	 *
	 * Par la table et non par une liste recopiée : une valeur forgée ne doit pas ouvrir
	 * un écran vide. Les filières de Ouvretaferme seulement — le tunnel est public,
	 * personne n'y est rattaché à un groupe.
	 *
	 * Plusieurs filières et non une seule : un maraîcher qui vend aussi des fruits
	 * n'a pas à choisir laquelle des deux il déclare, ni à repasser par le tunnel.
	 */
	public static function checkSectors(array $input): array {

		$known = SectorLib::getByCommunity()->getIds();

		$sectors = [];

		foreach($input as $sector) {

			if(in_array((int)$sector, $known, TRUE)) {
				$sectors[] = (int)$sector;
			}

		}

		if($sectors === []) {
			\Fail::log('Contribute::sector.check');
		}

		return $sectors;

	}

	/**
	 * Les prix postés, validés un par un par `build()`.
	 *
	 * Le même chemin que la saisie connectée : c'est `Suggestion::build()` qui dit
	 * ce qu'est un prix recevable et quelle cotation existe, et le tunnel public ne
	 * peut pas s'en écarter — sans quoi il accepterait ce que l'écran des
	 * contributeurs refuse.
	 */
	public static function checkPrices(array $input, array $sectors): array {

		if($sectors === []) {
			return [];
		}

		$cQuotation = self::getQuotations($sectors);
		$prices = [];

		foreach($input as $key => $value) {

			$value = trim((string)$value);

			// Une case vide n'est pas une erreur : c'est ce que dit quelqu'un qui ne
			// vend pas cette cotation. `build()` refuserait la chaîne vide sur une
			// colonne non nullable.
			if($value === '') {
				continue;
			}

			[$quotationId, $type] = array_pad(explode('_', (string)$key), 2, NULL);

			if($cQuotation->offsetExists((int)$quotationId) === FALSE) {
				continue;
			}

			// La cotation posée d'avance : le refus du prix la nomme, y compris quand
			// build() refuse celle qui est postée.
			$eSuggestion = new Suggestion(['quotation' => $cQuotation[(int)$quotationId]]);

			$eSuggestion->build(['quotation', 'type', 'price'], [
				'quotation' => (int)$quotationId,
				'type' => $type,
				'price' => $value,
			]);

			if($eSuggestion['price'] ?? NULL) {
				$prices[$quotationId.'_'.$type] = (float)$eSuggestion['price'];
			}

		}

		// Le même plancher que l'écran des contributeurs : la règle est celle des
		// relevés de prix, pas celle d'un formulaire.
		if(count($prices) < QuotationSetting::MINIMUM_PRICES) {
			\Fail::log('Contribute::prices.minimum');
		}

		return $prices;

	}

	private static function getCountryCode(\user\Country $eCountry): ?string {

		if($eCountry->empty()) {
			return NULL;
		}

		$eFound = \user\Country::model()
			->select(['id', 'code'])
			->whereId($eCountry)
			->get();

		return $eFound->empty() ? NULL : $eFound['code'];

	}

	/**
	 * L'élément que le formulaire de l'étape 3 décrit, hydraté depuis la session.
	 *
	 * Un `structure\Structure` détaché, jamais enregistré : il ne sert qu'à porter
	 * les valeurs saisies d'un affichage à l'autre et à donner aux `dynamicGroup`
	 * l'élément qu'ils attendent. C'est ce qui permet au tunnel d'afficher les mêmes
	 * champs que l'écran de configuration — libellés, liste de pays, recherche du
	 * SIRET dans la base de l'administration — sans les réécrire.
	 */
	public static function getStructure(array $contribution): \structure\Structure {

		$eStructure = new \structure\Structure();
		$structure = $contribution['structure'] ?? [];

		$eStructure['name'] = $structure['name'] ?? NULL;
		$eStructure['siret'] = $structure['siret'] ?? NULL;
		$eStructure['legalPostcode'] = $structure['legalPostcode'] ?? NULL;
		$eStructure['organic'] = $structure['organic'] ?? NULL;

		$eStructure['legalCountry'] = ($structure['legalCountry'] ?? NULL) === NULL ?
			new \user\Country() :
			\user\Country::model()->select(['id', 'code'])->whereId($structure['legalCountry'])->get();

		return $eStructure;

	}

	/**
	 * Le pays, le nom, le SIRET et le code postal de la ferme.
	 *
	 * La validation passe par `build()` : ce sont les contraintes du module structure
	 * qui disent ce qu'est un nom, un SIRET ou un code postal recevable, et le tunnel
	 * ne peut pas s'en écarter — sans quoi il accepterait ce que l'écran de
	 * configuration refuse, sur les mêmes colonnes.
	 *
	 * Une règle s'ajoute, propre aux relevés de prix : le pays doit être couvert. Le SIRET
	 * suit la règle du module, obligatoire en France et effacé ailleurs, mais son refus est
	 * celui de la mercuriale : l'étape `siret.empty` du module parle du module de vente,
	 * qui n'est pas ce que la ferme vient faire ici.
	 *
	 * `$properties` retire le SIRET à la page d'un réseau, qui ne le demande pas.
	 */
	public static function checkStructure(array $input, array $properties = ['name', 'legalCountry', 'siret', 'legalPostcode']): ?array {

		// Le type est posé avant la construction : les callbacks du module interrogent
		// l'élément en cours — `isFrance()`, `isCommunity()`, `isLegal()` — et sur un
		// élément nu ces lectures lèvent des notices, donc en dev une réponse ajax
		// inexploitable. Une ferme qui vient déclarer ses prix est un producteur.
		$eStructure = new \structure\Structure([
			'type' => \structure\Structure::PRODUCER,
			'isLegal' => FALSE,
			'verifiedCountry' => FALSE,
		]);

		// ⚠️ `legalCountry` avant `siret` : l'étape `siret.empty` appelle `isFrance()`, qui
		// lit `legalCountry` sur l'élément en cours de construction. Dans l'autre ordre, la
		// propriété n'y est pas encore et build() lève une notice — donc, en dev, une
		// réponse ajax inexploitable.
		// Une description posée sur la liste remplace toute celle de la classe pour ce build
		// (`PropertyList::adoptDeclared()`). Elle reprend donc les deux étapes que le module
		// déclare, et ne change que la clé du refus : un FALSE rendu par une étape se nomme
		// d'après le module de l'élément, et deviendrait `Structure::siret.empty`.
		$lStructure = new \PropertyList();
		\structure\Structure::properties($lStructure);
		$siret = $lStructure->getDeclared('siret');

		$l = new \PropertyList();

		$l->property('siret')
			->replaceCheck($siret->check)
			->addAfterCheck('empty', function(?string &$value) use($siret) {

				// Liée comme build() la lierait : l'étape du module lit `isFrance()` sur l'élément.
				$empty = \Closure::bind($siret->afterCheck['empty'], $this, \structure\Structure::class);

				if($empty($value) === FALSE) {
					throw new \FailException('quotation\Contribute::siret.empty', wrapper: 'siret');
				}

				return TRUE;

			});

		// Le mode de production n'entre dans le build que s'il a été choisi : le
		// callback `organic.prepare` du module refuse le NULL et lève un fail qui n'a
		// pas de message ici, lequel doublerait le nôtre sans rien afficher.
		if(($input['organic'] ?? '') !== '') {
			$properties[] = 'organic';
		}

		$eStructure->build($properties, $input, $l);

		// Sans réponse, il n'y a pas de valeur honnête à écrire : la colonne est
		// nullable côté ferme mais pas côté atelier, et c'est l'atelier qui décide du
		// segment bio ou conventionnel des prix.
		if(($eStructure['organic'] ?? NULL) === NULL) {
			\Fail::log('Contribute::organic.check');
		}

		// Une ferme d'un pays sans zone de cotation aurait des prix qui n'entrent dans aucun
		// agrégat. Le refus porte sur le pays, seul à le décider : `getAreas()` trouve une
		// zone à tout code postal d'un pays couvert.
		// build() rend un élément pays réduit à son identifiant : le code à deux lettres
		// se relit en base, c'est lui que la zone de cotation attend.
		$areas = QuotationSetting::getAreas(
			self::getCountryCode($eStructure['legalCountry']),
			$eStructure['legalPostcode'] ?? ''
		);

		if($areas === []) {
			\Fail::log('Contribute::legalCountry.covered');
		} else if(
			$areas[Reference::COUNTRY] === QuotationSetting::COUNTRY_SPLIT and
			($eStructure['legalPostcode'] ?? '') !== '' and
			array_key_exists(Reference::DEPARTMENT, $areas) === FALSE
		) {
			// Un code postal français qui ne désigne aucun département situerait les prix au
			// pays seul, hors de toute région et du périmètre de toute collecte : seule la
			// personne qui le saisit peut le corriger. Le code vide reste admis là où l'écran
			// ne l'exige pas.
			\Fail::log('Contribute::legalPostcode.unknown');
		}

		$structure = [
			'name' => $eStructure['name'] ?? NULL,
			'legalPostcode' => $eStructure['legalPostcode'] ?? NULL,
			'legalCountry' => $eStructure['legalCountry']->notEmpty() ? $eStructure['legalCountry']['id'] : NULL,
			'organic' => $eStructure['organic'] ?? NULL,
		];

		if(in_array('siret', $properties, TRUE)) {
			$structure['siret'] = $eStructure['siret'] ?? NULL;
		}

		return $structure;

	}

	/**
	 * Reporte sur la ferme ce que le tunnel a recueilli, et seulement ce qui manque.
	 *
	 * Trois champs, trois raisons de ne pas écraser : le nom est celui que le
	 * producteur a choisi à l'inscription, le SIRET peut avoir été vérifié depuis, et
	 * un code postal déjà renseigné est celui de l'adresse légale. Le tunnel comble,
	 * il ne corrige pas.
	 */
	private static function completeStructure(\structure\Structure $eStructure, array $structure): void {

		$properties = [];

		// Le pays d'abord : la zone de cotation se lit sur le couple pays + code
		// postal, et un code postal posé sans son pays serait lu comme français.
		self::completeCountry($eStructure, $structure['legalCountry'] ?? NULL);

		foreach(['name', 'siret', 'legalPostcode'] as $property) {

			$value = trim((string)($structure[$property] ?? ''));

			if($value === '' or ($eStructure[$property] ?? NULL) !== NULL) {
				continue;
			}

			$eStructure[$property] = $value;
			$properties[] = $property;

		}

		if($properties === []) {
			return;
		}

		\structure\StructureLib::update($eStructure, $properties);

	}

	/**
	 * Le pays légal, s'il manque, depuis l'identifiant retenu par le tunnel.
	 *
	 * Une propriété déléguée : c'est un élément `user\Country` qu'il faut poser, pas
	 * son identifiant — celui-ci ne sert qu'à le retrouver.
	 */
	private static function completeCountry(\structure\Structure $eStructure, ?int $countryId): void {

		if($countryId === NULL or $eStructure['legalCountry']->notEmpty()) {
			return;
		}

		$eCountry = \user\Country::model()
			->select(['id', 'code'])
			->whereId($countryId)
			->get();

		if($eCountry->empty()) {
			return;
		}

		$eStructure['legalCountry'] = $eCountry;

		\structure\StructureLib::update($eStructure, ['legalCountry']);

	}

	private static function apply(\structure\Structure $eStructure): \Collection {

		$contribution = self::get();
		$prices = $contribution['prices'] ?? [];
		$cQuotationApplied = new \Collection();

		if($prices === []) {
			return $cQuotationApplied;
		}



		// Ce qui a été saisi au tunnel complète la ferme, sans jamais l'écraser : le
		// producteur a pu renseigner autre chose à l'inscription, et c'est cette
		// saisie-là qui fait foi. C'est ce qui tient la promesse de l'écran — « ces
		// informations sont enregistrées avec votre compte ».
		self::completeStructure($eStructure, $contribution['structure'] ?? []);

		if($eStructure['consentData'] !== TRUE or SuggestionLib::isCovered($eStructure) === FALSE) {
			return $cQuotationApplied;
		}

		$today = \Clock::date();
		$endsAt = SuggestionLib::getValidUntil();

		foreach($prices as $key => $price) {

			[$quotationId, $type] = array_pad(explode('_', (string)$key), 2, NULL);

			$eQuotation = Quotation::model()
				->select(Quotation::getSelection())
				->whereStatus(Quotation::ACTIVE)
				->whereId((int)$quotationId)
				->get();

			if($eQuotation->empty()) {
				continue;
			}

			// Un prix déjà déclaré depuis le compte l'emporte : il est plus récent que
			// ce qui traînait en session, et l'écraser reviendrait à défaire une saisie
			// que la structure vient de faire.
			$exists = Suggestion::model()
				->whereStructure($eStructure)
				->whereQuotation($eQuotation)
				->whereType($type)
				->whereEndsAt('>=', $today)
				->count();

			if($exists > 0) {
				continue;
			}

			$eSuggestion = new Suggestion([
				'structure' => $eStructure,
				'quotation' => $eQuotation,
				'type' => $type,
				'startsAt' => $today,
				'endsAt' => $endsAt,
				'price' => $price,
			]);

			SuggestionLib::create($eSuggestion);

			if($cQuotationApplied->offsetExists($eQuotation['id']) === FALSE) {
				$eQuotation['prices'] = 0;
				$cQuotationApplied[$eQuotation['id']] = $eQuotation;
			}

			$cQuotationApplied[$eQuotation['id']]['prices']++;

		}

		self::clear();

		return $cQuotationApplied;

	}

}
?>
