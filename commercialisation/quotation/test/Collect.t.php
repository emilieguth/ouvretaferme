<?php
namespace quotation;

require_once __DIR__.'/QuotationBaseFixture.php';

/**
 * Les collectes d'un réseau : ouverture, périmètre, demande, relance, qui a répondu et le gel.
 *
 * Ce qui est tenu ici :
 *
 *   - une collecte s'ouvre au plus tôt jusqu'à demain, porte un nom et un lien à elle, et
 *     plusieurs coexistent sur le même réseau ;
 *   - le périmètre croise trois listes ; un département sans ferme inscrite s'ouvre, le lien
 *     atteignant aussi les fermes sans compte, et des sous-groupes sans ferme inscrite dans
 *     les départements cochés sont refusés ;
 *   - la demande part une fois, à une adresse par boîte, et la relance attend la demande ;
 *   - « a répondu » : une ferme par une ligne `Submission` dans la fenêtre, quelle qu'en soit
 *     l'origine (formulaire, suivi, tunnel), et la même ferme compte dans chacune des
 *     collectes qui la couvrent ; une réponse sans compte par un envoi dans cette collecte
 *     (`CollectResponse`), et dans elle seule ;
 *   - terminer une collecte à la main la ferme le jour même, et le gel de la nuit écrit
 *     `answered` et `total` une fois, sans toucher une collecte ouverte.
 *
 * ⚠️ **Les dates du produit sont celles du jour** : `SubmissionLib` date une confirmation par
 * `date('Y-m-d')` et `SuggestionLib::create()` pose `createdAt` à NOW(). Le décor ne recule donc
 * jamais une ligne dans le temps, c'est la fenêtre qu'il place autour d'aujourd'hui. Cette
 * fenêtre va de l'ouverture de la collecte (`createdAt`, que le décor pose) à sa fin, qui est
 * `closedAt` si elle a été terminée à la main, aujourd'hui si elle est ouverte, `endsAt` sinon.
 *
 * ⚠️ **L'indépendance du gel par collecte n'a pas de test.** Il faudrait une collecte dont le
 * calcul lève une `\Exception`, et aucune ne se fabrique par les Lib : toutes les entrées de
 * `countAnswers()` sont validées à l'écriture. Écrire une ligne impossible en SQL pour la
 * provoquer ferait tester une fixture et non le produit.
 *
 * ⚠️ **Le refus d'un sous-groupe sans ferme inscrite se joue sur le réseau G3 du décor
 * partagé** (`structure\FixtureLib`). Un sous-groupe range les comptes qui ont rattaché une
 * ferme, et le réseau propre à ce fichier n'en a aucun : un rattachement valide demande
 * l'adhésion de son auteur au groupe et à la ferme, avec son rôle, soit toute une structure à
 * monter, ce que le décor fait déjà. Le sous-groupe, lui, est posé dans la transaction.
 * Ailleurs, le sous-groupe ne s'éprouve que par ce qu'il écarte : les réponses sans compte,
 * qu'il écarte en bloc.
 *
 * Le réseau du décor n'existe pas en base, ses fermes rattachées sont posées en mémoire, et
 * toutes les adresses sont en example.org. Transaction annulée à la fin de chaque méthode.
 *
 * La grille d'une collecte se range par filière : la transaction pose les six filières de Ouvretaferme
 * quand la base ne les porte pas, et deux cotations générales de saison toute l'année dans deux filières
 * différentes, pour que le catalogue du jour en porte plus d'une quel que soit le mois (`QuotationBaseFixture`).
 *
 * Lancement : dev/test package=quotation file=Collect
 */
class CollectTest extends \Test {

	use QuotationBaseFixture;

	const COMMUNITY = 999511;

	/** Des fermes qui n'existent pas : `Submission` et `Suggestion` n'en lisent que l'identifiant. */
	const STRUCTURE = 999721;

	const QUOTATION = 999611;

	/** Le réseau du décor partagé, où F1 est rattachée par son administratrice et contribue aux relevés. */
	const NETWORK = \structure\FixtureLib::G3;

	/**
	 * Le groupe du décor porte sa ligne `structure\Community`, comme tout groupe : les relances
	 * et les demandes y lisent l'adresse de ses liens. Écrite en direct, comme dans `ResponseTest`,
	 * faute de Lib qui crée un groupe sans créer toute la structure.
	 */
	public function setUp(): void {

		Collect::model()->beginTransaction();

		$eCommunity = new \structure\Community([
			'structure' => $this->getStructureCommunity(),
			'fqn' => 'zztest-reseau-collecte',
		]);

		\structure\Community::model()->insert($eCommunity);

		$this->seedSectorsBase();

		$this->createQuotationBase('zzTest légume de toute l\'année', range(1, 12), Sector::VEGETABLE);
		$this->createQuotationBase('zzTest fruit de toute l\'année', range(1, 12), Sector::FRUIT);

	}

	public function tearDown(): void {
		Collect::model()->rollBack();
	}

	private function getStructureCommunity(): \structure\Structure {
		return new \structure\Structure(['id' => self::COMMUNITY, 'name' => 'zzTest réseau collecte', 'type' => \structure\Structure::COMMUNITY, 'communityType' => \structure\Structure::NETWORK]);
	}

	private function today(): string {
		return \Clock::date();
	}

	private function yesterday(): string {
		return date('Y-m-d', \Clock::shift('-1 day'));
	}

	private function tomorrow(): string {
		return date('Y-m-d', \Clock::shift('+1 day'));
	}

	/**
	 * Une collecte écrite par le Lib avec la date de fin voulue : `open()` refuse une fin passée,
	 * et c'est justement une collecte déjà close que le décor demande.
	 */
	private function seedCollect(string $endsAt, ?string $createdAt = NULL, string $name = 'zzTest collecte'): Collect {

		$eCollect = new Collect([
			'community' => $this->getStructureCommunity(),
			'name' => $name,
			'departments' => [],
			'endsAt' => $endsAt,
		]);

		CollectLib::create($eCollect);

		// L'insertion date la collecte de NOW() quoi qu'on lui passe ; une collecte close hier a pourtant été ouverte avant.
		if($createdAt !== NULL) {
			Collect::model()->update($eCollect, ['createdAt' => $createdAt.' 08:00:00']);
		}

		return CollectLib::getByCommunity($this->getStructureCommunity())[$eCollect['id']];

	}

	private function seedResponse(string $identity, string $email = '', string $postcode = '69003'): Response {

		$eResponse = new Response([
			'community' => $this->getStructureCommunity(),
			'name' => 'zzTest collecte '.$identity,
			'email' => ($email === '') ? 'zztest.collecte'.$identity.'@example.org' : $email,
			'legalPostcode' => $postcode,
			'organic' => Response::YES,
		]);

		ResponseLib::create($eResponse);

		return $eResponse;

	}

	private function seedPrice(Response $eResponse, string $startsAt, int $quotation = self::QUOTATION): Suggestion {

		$eSuggestion = new Suggestion([
			'response' => $eResponse,
			'quotation' => new Quotation(['id' => $quotation]),
			'type' => Suggestion::PRIVATE,
			'price' => 3.0,
			'startsAt' => $startsAt,
			'endsAt' => SuggestionLib::getValidUntil(),
		]);

		SuggestionLib::create($eSuggestion);

		return $eSuggestion;

	}

	/**
	 * Le gel attend que l'arrêté de la date d'évaluation ait écrit son détail : une ligne suffit.
	 * `build()` ne vaut que pour un formulaire : cette table s'écrit par insertion de collection
	 * dans le produit aussi.
	 */
	private function seedReferenceWritten(string $date, Response $eResponse): void {

		ReferenceDailyLib::create(new ReferenceDaily([
			'date' => $date,
			'structure' => new \structure\Structure(),
			'response' => $eResponse,
			'quotation' => new Quotation(['id' => self::QUOTATION]),
			'type' => Reference::PRIVATE,
			'level' => Reference::COMMUNITY,
			'area' => (string)$this->getStructureCommunity()['id'],
			'organic' => ReferenceDaily::YES,
			'membership' => FALSE,
			'active' => FALSE,
			'productPrice' => 3.0,
		]));

	}

	private function seedInvitation(string $email): Invitation {

		$eInvitation = new Invitation([
			'community' => $this->getStructureCommunity(),
			'email' => $email,
		]);

		InvitationLib::create($eInvitation);

		return $eInvitation;

	}

	/**
	 * Une ferme rattachée comme `CommunityLib::getMembers()` la rend.
	 */
	private function getStructureProducer(int $offset, int $pricesNetwork = 0, ?string $department = NULL): \structure\Structure {

		return new \structure\Structure([
			'id' => self::STRUCTURE + $offset,
			'name' => 'zzTest ferme '.$offset,
			'legalEmail' => 'zztest.fermecollecte'.$offset.'@example.org',
			'contributes' => TRUE,
			'confirmedAt' => NULL,
			'prices' => $pricesNetwork,
			'pricesNetwork' => $pricesNetwork,
			'department' => $department,
		]);

	}

	/**
	 * Une collecte en mémoire, placée autour d'aujourd'hui, périmètre posé comme
	 * `CollectLib::fillScope()` le pose, sans ferme exclue : sans ses deux collections, toute
	 * réduction lèverait.
	 * Elle n'est pas arrêtée : ses fermes se lisent sur les populations qu'on lui passe.
	 */
	private function getCollect(string $endsAt, ?string $createdAt = NULL, array $departments = [], ?string $closedAt = NULL): Collect {

		return new Collect([
			'id' => 1,
			'community' => $this->getStructureCommunity(),
			'name' => 'zzTest collecte en mémoire',
			'departments' => $departments,
			'organic' => Collect::ALL,
			'endsAt' => $endsAt,
			'closedAt' => $closedAt,
			'arrestedAt' => NULL,
			'createdAt' => ($createdAt ?? $this->today()).' 08:00:00',
			'requestedAt' => NULL,
			'answered' => NULL,
			'cSection' => new \Collection(),
			'cSector' => new \Collection(),
			'arrested' => [],
			'excluded' => ['structure' => [], 'response' => []],
		]);

	}

	/**
	 * Une ouverture par le Lib, dont on ne garde que le `FailWatch` : c'est lui que l'écran lit.
	 */
	private function open(string $endsAt, array $input = []): \FailWatch {

		$fw = new \FailWatch();

		// Le panneau poste toujours le choix du périmètre, et `open()` jette les deux listes
		// quand il vaut « tout le réseau » : un appel qui coche sans le poser n'ouvrirait rien
		// de restreint.
		$scope = $input['scope'] ?? ((($input['sections'] ?? []) === [] and ($input['departments'] ?? []) === []) ?
			CollectLib::SCOPE_ALL :
			CollectLib::SCOPE_RESTRICTED);

		// Et il poste toujours les filières, toutes cochées par défaut : sans elles, `open()`
		// refuse une collecte qui ne demanderait aucun prix.
		$sectors = $input['sectors'] ?? SectorLib::getByCommunity($this->getStructureCommunity())->getIds();

		try {
			CollectLib::open($this->getStructureCommunity(), $input + ['name' => 'zzTest ouverture', 'endsAt' => $endsAt, 'scope' => $scope, 'sectors' => $sectors]);
		} catch(\FailAction) {
		}

		return $fw;

	}

	public function testOpenRefusesAnEndTodayOrPast(): void {

		$this->assertTrue($this->open($this->today())->has('Collect::endsAt.future'), 'une fin aujourd\'hui est refusée');
		$this->assertTrue($this->open($this->yesterday())->has('Collect::endsAt.future'), 'une fin passée aussi');
		$this->assertTrue($this->open('')->has('Collect::endsAt.check'), 'une fin vide est refusée par le schéma');
		$this->assertEquals(0, Collect::model()->whereCommunity($this->getStructureCommunity())->count(), 'et rien n\'est écrit');

		$this->assertTrue($this->open($this->tomorrow())->ok(), 'le témoin : une fin demain est acceptée');

	}

	public function testOpenRefusesACollectWithoutAName(): void {

		$fw = new \FailWatch();

		try {
			CollectLib::open($this->getStructureCommunity(), ['name' => '', 'endsAt' => $this->tomorrow()]);
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Collect::name.check'), 'un nom vide est refusé par le schéma');
		$this->assertEquals(0, Collect::model()->whereCommunity($this->getStructureCommunity())->count(), 'et rien n\'est écrit');

	}

	/**
	 * Un réseau tient plusieurs collectes à la fois depuis le lot « collectes » : ce qui les
	 * distingue est leur périmètre, pas leur date. L'unicité qui régnait ici est tombée avec lui.
	 */
	public function testOpenAllowsSeveralAtOnce(): void {

		$this->assertTrue($this->open(date('Y-m-d', \Clock::shift('+10 days')))->ok(), 'la première collecte s\'ouvre');
		$this->assertTrue($this->open($this->tomorrow())->ok(), 'une seconde s\'ouvre à côté d\'elle');

		$cCollect = CollectLib::getByCommunity($this->getStructureCommunity());

		$this->assertEquals(2, $cCollect->count(), 'deux collectes écrites');
		$this->assertEquals(2, CollectLib::getOpens($cCollect)->count(), 'les deux sont ouvertes');
		$this->assertEquals(
			[$this->tomorrow(), date('Y-m-d', \Clock::shift('+10 days'))],
			CollectLib::getOpens($cCollect)->getColumn('endsAt'),
			'de la fin la plus proche à la plus lointaine'
		);

		$this->assertEquals(2, count(array_unique($cCollect->getColumn('hash'))), 'chacune porte son propre lien');

	}

	/**
	 * Le lien d'une collecte est celui que le formulaire public lit pour savoir sur quoi il
	 * porte : `create()` tire son hash, et plus aucun jeton.
	 */
	public function testCreateDrawsAHash(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		$eCollect = $this->seedCollect($this->tomorrow());

		$this->assertEquals(1, preg_match('/^['.Collect::HASH_ALPHABET.']{5}$/', $eCollect['hash']), 'cinq signes de l\'alphabet du hash');
		$this->assertEquals(NULL, $eCollect['token'], 'et aucun jeton : il ne reste en base que pour les liens déjà partis');
		$this->assertEquals($eCollect['id'], CollectLib::getByReference($eStructureCommunity, $eCollect['hash'])['id'], 'le formulaire public retrouve la collecte par son hash');
		$this->assertTrue(CollectLib::hasHash($eStructureCommunity, $eCollect['hash']), 'que le réseau porte désormais');
		$this->assertFalse(CollectLib::hasHash(new \structure\Structure(['id' => self::STRUCTURE + 30]), $eCollect['hash']), 'et lui seul : l\'unicité se tient par réseau');

	}

	/**
	 * Une collecte ouverte avant le hash garde le jeton de 30 signes que ses e-mails portent :
	 * il la retrouve encore, pour que la page puisse rediriger vers sa nouvelle adresse.
	 */
	public function testAnOldTokenStillFindsItsCollect(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		$eCollect = $this->seedCollect($this->tomorrow());

		// Sans build() ni Lib : plus aucun chemin du produit n'écrit de jeton, et c'est une
		// collecte d'avant le lot que le décor demande.
		Collect::model()->update($eCollect, ['token' => str_repeat('z', 30)]);

		$this->assertEquals($eCollect['id'], CollectLib::getByReference($eStructureCommunity, str_repeat('z', 30))['id'], 'l\'ancien jeton rend la collecte');
		$this->assertTrue(CollectLib::getByReference($eStructureCommunity, 'zzzzz')->empty(), 'un hash inconnu ne rend rien');
		$this->assertTrue(CollectLib::getByReference($eStructureCommunity, '')->empty(), 'une référence vide non plus');
		$this->assertTrue(CollectLib::getByReference($eStructureCommunity, NULL)->empty(), 'ni une référence absente, qu\'une collecte sans jeton ne doit pas apparier');
		$this->assertTrue(CollectLib::getByReference(new \structure\Structure(['id' => self::STRUCTURE + 30]), $eCollect['hash'])->empty(), 'et le hash d\'un autre réseau ne dit rien sur cette page');

	}

	/**
	 * Un lien de collecte terminée ne retombe sur aucune autre : la ferme y lirait le nom, la
	 * description et la date de fin d'une collecte qu'on ne lui a pas adressée. Il rend sa
	 * collecte, qui n'accepte plus de réponse, et c'est ce que la page lit pour ne rien ouvrir.
	 */
	public function testTheLinkOfAFinishedCollectFallsBackOnNothing(): void {

		$eCollectOver = $this->seedCollect($this->tomorrow());
		CollectLib::close($eCollectOver);

		$eCollectOpen = $this->seedCollect($this->tomorrow(), name: 'zzTest collecte ouverte');

		$eStructureCommunity = $this->getStructureCommunity();

		$this->assertEquals($eCollectOpen['id'], CollectLib::getForResponse($eStructureCommunity, new Response())['id'], 'le témoin : sans lien de collecte, la collecte ouverte est trouvée');

		$eCollectNamed = CollectLib::getByReference($eStructureCommunity, $eCollectOver['hash']);

		$this->assertEquals($eCollectOver['id'], $eCollectNamed['id'], 'le hash de la collecte terminée la rend, elle et aucune autre');
		$this->assertFalse($eCollectNamed->acceptResponse(), 'et elle n\'accepte plus de réponse');
		$this->assertTrue(CollectLib::getByReference($eStructureCommunity, $eCollectOpen['hash'])->acceptResponse(), 'le témoin : la collecte ouverte en accepte');

	}

	public function testIsOpenUntilItsEnd(): void {

		$this->assertTrue($this->getCollect($this->today())->isOpen(), 'ouverte le jour de sa fin');
		$this->assertFalse($this->getCollect($this->yesterday())->isOpen(), 'close le lendemain');
		$this->assertFalse($this->getCollect($this->tomorrow(), closedAt: $this->today().' 10:00:00')->isOpen(), 'close aussi dès qu\'elle a été terminée à la main, avant sa date');

	}

	public function testAcceptInFiveStates(): void {

		$eCollectOpen = $this->getCollect($this->tomorrow());

		$eCollectRequested = $this->getCollect($this->tomorrow());
		$eCollectRequested['requestedAt'] = $this->today().' 10:00:00';

		$eCollectClosed = $this->getCollect($this->yesterday());

		$eCollectEnded = $this->getCollect($this->tomorrow(), closedAt: $this->today().' 10:00:00');

		$eCollectFrozen = $this->getCollect($this->yesterday());
		$eCollectFrozen['answered'] = 2;

		$this->assertEquals(
			[
				'ouverte' => [TRUE, FALSE, TRUE, FALSE],
				'demandée' => [FALSE, TRUE, TRUE, FALSE],
				'close' => [FALSE, FALSE, FALSE, TRUE],
				'terminée à la main' => [FALSE, FALSE, FALSE, TRUE],
				'gelée' => [FALSE, FALSE, FALSE, FALSE],
			],
			array_map(
				fn(Collect $eCollect) => [$eCollect->acceptRequest(), $eCollect->acceptRemind(), $eCollect->acceptClose(), $eCollect->acceptFreeze()],
				['ouverte' => $eCollectOpen, 'demandée' => $eCollectRequested, 'close' => $eCollectClosed, 'terminée à la main' => $eCollectEnded, 'gelée' => $eCollectFrozen]
			),
			'demande, relance, fin à la main et gel selon l\'état'
		);

	}

	public function testDepartmentsAreWhereTheNetworkHasSomeone(): void {

		$this->seedResponse('rhone', postcode: '69003');
		$this->seedResponse('drome', postcode: '26000');

		$this->assertEquals(['26', '69'], CollectLib::getDepartments($this->getStructureCommunity()), 'les départements d\'une collecte qui vise tout le réseau sont ceux où il a quelqu\'un');

	}

	/**
	 * Le lien d'une collecte atteint aussi les fermes qui n'ont pas de compte : un département
	 * où le réseau n'a encore personne reste une collecte valable.
	 */
	public function testOpenAcceptsADepartmentWithoutRegisteredFarm(): void {

		$this->assertTrue($this->open($this->tomorrow(), ['departments' => ['01']])->ok(), 'un département où le réseau n\'a personne s\'ouvre');
		$this->assertEquals(['01'], CollectLib::getByCommunity($this->getStructureCommunity())->first()['departments'], 'et la collecte garde son département');

	}

	/**
	 * Un sous-groupe ne range que des comptes : une ferme sans compte ne peut pas en faire
	 * partie, donc des sous-groupes sans ferme inscrite dans les départements cochés
	 * n'attendraient de prix de personne. Le refus a deux textes, selon que des départements
	 * sont cochés ou non.
	 */
	public function testOpenRefusesSectionsWithoutRegisteredFarm(): void {

		[$eStructureNetwork, $eUser, $department] = $this->getNetworkFarm();

		if($this->assertDecorPresent($eStructureNetwork->notEmpty(), 'le réseau G3 porte une ferme inscrite qui contribue aux relevés, dans un département connu, rattachée par un compte dont toutes les fermes sont dans ce département') === FALSE) {
			return;
		}

		$eSectionEmpty = $this->seedSection($eStructureNetwork, 'zzTest sous-groupe vide');
		$eSectionFarm = $this->seedSection($eStructureNetwork, 'zzTest sous-groupe ferme', $eUser);

		$departmentOther = ($department === '01') ? '02' : '01';

		$this->assertTrue($this->openNetwork($eStructureNetwork, ['sections' => [$eSectionEmpty['id']]])->has('Collect::scope'), 'un sous-groupe sans ferme inscrite est refusé');
		$this->assertTrue($this->openNetwork($eStructureNetwork, ['sections' => [$eSectionFarm['id']], 'departments' => [$departmentOther]])->has('Collect::scopeDepartments'), 'un sous-groupe dont la ferme est hors des départements cochés est refusé, avec le texte qui nomme les départements');
		$this->assertEquals(0, Collect::model()->whereCommunity($eStructureNetwork)->where('m1.name', 'zzTest ouverture')->count(), 'et rien n\'est écrit');

		$this->assertTrue($this->openNetwork($eStructureNetwork, ['sections' => [$eSectionFarm['id']], 'departments' => [$department]])->ok(), 'le témoin : le département de la ferme passe');
		$this->assertTrue($this->openNetwork($eStructureNetwork, ['sections' => [$eSectionFarm['id']]])->ok(), 'le témoin : le sous-groupe seul passe');

	}

	/**
	 * Une ferme inscrite du réseau du décor, le compte qui l'a rattachée et son département.
	 * Lue comme le refus la lit, pour qu'un sous-groupe qui range ce compte la vise.
	 */
	private function getNetworkFarm(): array {

		$eStructureNetwork = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::NETWORK)
			->whereType(\structure\Structure::COMMUNITY)
			->get();

		if($eStructureNetwork->empty()) {
			return [new \structure\Structure(), new \user\User(), NULL];
		}

		$ccUser = \structure\AffiliationLib::groupUsersByStructure(\structure\AffiliationLib::getByCommunity($eStructureNetwork));

		$cAffiliation = \structure\Affiliation::model()
			->select(['structureProducer' => ['legalPostcode', 'legalCountry' => ['code']]])
			->whereStructureCommunity($eStructureNetwork)
			->whereContributesQuotation(TRUE)
			->getCollection();

		// Une ferme ne contribue que si elle peut saisir ses prix (`CommunityLib::fillContributes()`),
		// ce qui demande une production cotée. Le test la pose dans sa transaction quand elle manque,
		// le décor commun ne se garnissant pas à la main.
		$structures = $cAffiliation->getColumnCollection('structureProducer')->getIds();

		$structuresProducing = \structure\Production::model()
			->select(['structure'])
			->whereStructure('IN', $structures)
			->whereFqn('maraichage')
			->getColumn('structure')
			->getIds();

		foreach(array_diff($structures, $structuresProducing) as $structure) {

			$fw = new \FailWatch();

			$eProduction = new \structure\Production(['structure' => new \structure\Structure(['id' => $structure])]);
			$eProduction->build(\structure\ProductionLib::getPropertiesCreate(), ['fqn' => 'maraichage', 'organic' => \structure\Production::NO], new \PropertyList('create'));

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('atelier de la ferme '.$structure.' refusé : '.json_encode($fw->get())));

			\structure\ProductionLib::create($eProduction);

		}

		// Les départements se lisent en une passe avant de choisir : une `Collection` n'a qu'un
		// curseur, et la reparcourir dans sa propre boucle arrêterait celle-ci.
		$departmentsByStructure = [];

		foreach($cAffiliation as $eAffiliation) {
			$eStructureProducer = $eAffiliation['structureProducer'];
			$eCountry = $eStructureProducer['legalCountry'];
			$departmentsByStructure[$eStructureProducer['id']] = QuotationSetting::getAreaDepartment($eCountry->notEmpty() ? $eCountry['code'] : NULL, $eStructureProducer['legalPostcode']);
		}

		$departmentsByUser = [];

		foreach($departmentsByStructure as $structure => $department) {

			if($ccUser->offsetExists($structure) === FALSE) {
				continue;
			}

			foreach($ccUser[$structure]->getIds() as $user) {
				$departmentsByUser[$user][$department ?? ''] = TRUE;
			}

		}

		// Un compte peut avoir rattaché plusieurs fermes : on n'en garde un que si toutes les
		// siennes sont dans le même département connu, sinon l'autre département ne serait pas vide.
		foreach($departmentsByUser as $user => $departments) {

			$departments = array_keys($departments);

			if(count($departments) === 1 and $departments[0] !== '') {
				return [$eStructureNetwork, new \user\User(['id' => $user]), (string)$departments[0]];
			}

		}

		return [new \structure\Structure(), new \user\User(), NULL];

	}

	private function seedSection(\structure\Structure $eStructureNetwork, string $name, \user\User $eUser = new \user\User()): \structure\Section {

		// Sans build() : il vérifierait le nom saisi à l'écran, que le décor fixe lui-même.
		$eSection = new \structure\Section(['structure' => $eStructureNetwork, 'name' => $name]);

		\structure\SectionLib::create($eSection);

		if($eUser->notEmpty()) {
			\structure\SectionLib::associateUser($eSection, $eUser);
		}

		return $eSection;

	}

	/**
	 * Une ouverture restreinte sur le réseau du décor, filières cochées comme le panneau les poste.
	 */
	private function openNetwork(\structure\Structure $eStructureNetwork, array $input): \FailWatch {

		$fw = new \FailWatch();

		try {
			CollectLib::open($eStructureNetwork, $input + [
				'name' => 'zzTest ouverture',
				'endsAt' => $this->tomorrow(),
				'scope' => CollectLib::SCOPE_RESTRICTED,
				'sectors' => SectorLib::getByCommunity($eStructureNetwork)->getIds(),
			]);
		} catch(\FailAction) {
		}

		return $fw;

	}

	/**
	 * Le panneau masque les deux listes sans les vider, `.hide` les laissant dans le
	 * formulaire : cocher un département puis revenir à « Tout le réseau » les poste quand
	 * même, et la collecte écrite doit dire tout le réseau.
	 */
	public function testOpenIgnoresTheListsOnTheWholeNetwork(): void {

		$this->seedResponse('toutreseau', postcode: '69003');

		$this->assertTrue($this->open($this->tomorrow(), ['scope' => CollectLib::SCOPE_ALL, 'departments' => ['69'], 'sections' => [1]])->ok(), 'les deux listes cochées et « tout le réseau » choisi');

		$eCollect = CollectLib::getByCommunity($this->getStructureCommunity())->first();

		$this->assertEquals([[], 0], [$eCollect['departments'], $eCollect['cSection']->count()], 'la collecte est ouverte à tout le réseau');

	}

	/**
	 * Aucune ligne de filière vaut toutes les filières : cocher la liste entière n'écrit donc
	 * rien, sans quoi le même périmètre aurait deux écritures à réconcilier partout où il se
	 * lit, et un réseau qui ajoute une filière rendrait la seconde fausse.
	 */
	public function testOpenWritesSectorsOnlyWhenTheyRestrict(): void {

		$eStructureCommunity = $this->getStructureCommunity();
		$sectors = SectorLib::getByCommunity($eStructureCommunity)->getIds();

		$this->assertTrue(count($sectors) >= 2, 'le témoin : le réseau a au moins deux filières à cocher');

		$this->assertTrue($this->open($this->tomorrow(), ['name' => 'zzTest toutes filieres', 'sectors' => $sectors])->ok(), 'toutes les filières cochées');
		$this->assertTrue($this->open($this->tomorrow(), ['name' => 'zzTest une filiere', 'sectors' => [$sectors[0]]])->ok(), 'une seule cochée');

		$written = [];

		foreach(CollectLib::getByCommunity($eStructureCommunity) as $eCollect) {
			$written[] = [$eCollect['name'], $eCollect['cSector']->getIds()];
		}

		$this->assertEquals([['zzTest une filiere', [$sectors[0]]], ['zzTest toutes filieres', []]], $written, 'seule la collecte qui restreint porte des lignes');

	}

	/**
	 * La grille que le lien d'une collecte ouvre ne demande que ses filières : une ferme
	 * appelée sur une seule n'a pas à relire tout le catalogue pour trouver ce qu'on attend
	 * d'elle.
	 */
	public function testTheGridKeepsTheSectorsOfTheCollect(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		$cQuotationAll = ResponseLib::getQuotations($eStructureCommunity, new Response());

		$this->assertTrue($cQuotationAll->count() > 0, 'le témoin : le catalogue du jour n\'est pas vide');

		$counts = array_count_values($cQuotationAll->getColumnCollection('sector')->getIds());
		$sectorId = array_key_first($counts);

		$eCollect = $this->getCollect($this->tomorrow());
		$eCollect['cSector'] = new \Collection([$sectorId => new Sector(['id' => $sectorId])]);

		$cQuotationSector = ResponseLib::getQuotations($eStructureCommunity, new Response(), $eCollect);

		$this->assertTrue($counts[$sectorId] < $cQuotationAll->count(), 'le témoin : le catalogue du jour porte plus d\'une filière, sinon la borne ne prouverait rien');
		$this->assertEquals($counts[$sectorId], $cQuotationSector->count(), 'la grille ne porte que les cotations de la filière');
		$this->assertEquals([$sectorId], array_keys(array_count_values($cQuotationSector->getColumnCollection('sector')->getIds())), 'et aucune autre filière n\'y paraît');

	}

	/**
	 * Aucune ligne de filière vaut toutes les filières : décocher la liste entière donnerait donc
	 * le périmètre le plus large, l'inverse exact du geste. Le refus est le seul moyen de
	 * distinguer les deux, un encodage ne pouvant pas porter trois états avec deux formes.
	 */
	public function testOpenRefusesACollectWithoutSector(): void {

		$eStructureCommunity = $this->getStructureCommunity();
		$sectors = SectorLib::getByCommunity($eStructureCommunity)->getIds();

		$this->assertTrue($sectors !== [], 'le témoin : le réseau a des filières, sans quoi le refus n\'aurait pas lieu d\'être');

		$this->assertTrue($this->open($this->tomorrow(), ['sectors' => []])->has('Collect::sectors'), 'une collecte sans filière est refusée');
		$this->assertEquals(0, Collect::model()->whereCommunity($eStructureCommunity)->count(), 'et rien n\'est écrit');

		$this->assertTrue($this->open($this->tomorrow(), ['sectors' => [$sectors[0]]])->ok(), 'le témoin : une seule filière suffit');

	}

	/**
	 * La borne par filières doit tenir à l'écriture comme à l'affichage, et sur les deux étapes
	 * qui écrivent. `updatePrices()` ferme tout prix que la grille reçue ne porte pas, et
	 * l'adresse de l'action ne nomme que le réseau : la collecte doit donc voyager dans le
	 * formulaire des prix, dans celui de l'identité, qui est celle qui écrit enfin ce que la
	 * première a rangé, et dans l'adresse qui mène de l'une à l'autre.
	 *
	 * C'est la jointure qui porte le défaut, pas chacun des deux bouts : la grille du POST se
	 * compare donc ici à celle du GET, et non à ce qu'on croit qu'elle vaut.
	 */
	public function testTheCollectTravelsThroughEveryStepThatWrites(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		$sectors = [];

		foreach(ResponseLib::getQuotations($eStructureCommunity, new Response()) as $eQuotation) {
			$sectors[$eQuotation['sector']['id']] = TRUE;
		}

		$this->assertTrue(count($sectors) >= 2, 'le témoin : le catalogue du jour porte au moins deux filières');

		$this->assertTrue($this->open($this->tomorrow(), ['name' => 'zzTest borne', 'sectors' => [array_key_first($sectors)]])->ok(), 'le décor : une collecte qui ne demande qu\'une filière');

		$eCollect = CollectLib::getByCommunity($eStructureCommunity)->first();

		// La collecte telle que chaque étape la résout : par le hash que le formulaire poste.
		$eCollectPosted = $this->getPosted($eStructureCommunity, $eCollect['hash']);

		$this->assertEquals($eCollect['id'], $eCollectPosted['id'], 'le hash posté retrouve la collecte');

		$cQuotationPosted = ResponseLib::getQuotations($eStructureCommunity, new Response(), $eCollectPosted);
		$cQuotationAll = ResponseLib::getQuotations($eStructureCommunity, new Response());

		$this->assertTrue($cQuotationPosted->count() < $cQuotationAll->count(), 'le témoin : sans le hash, la grille du POST serait plus large que celle du GET');

		$this->assertTrue(str_contains($this->renderHidden($eCollect, 'prices'), 'name="collect" type="hidden" value="'.$eCollect['hash'].'"'), 'le formulaire des prix poste la collecte');
		$this->assertTrue(str_contains($this->renderHidden($eCollect, 'structure'), 'name="collect" type="hidden" value="'.$eCollect['hash'].'"'), 'celui de l\'identité aussi, et c\'est lui qui écrit');

		$eCommunity = new \structure\Community(['fqn' => 'zztest-reseau-collecte']);

		$this->assertTrue(str_ends_with(ResponseUi::urlStep($eCommunity, '', '', 'structure', $eCollect), '/releves-de-prix/'.$eCollect['hash'].'?step=structure'), 'sur le lien de la collecte, l\'adresse qui mène d\'une étape à l\'autre la garde dans son chemin');
		$this->assertTrue(str_ends_with(ResponseUi::urlStep($eCommunity, '', 'zztestjetondereponse', 'structure', $eCollect), '/reponse/zztestjetondereponse?step=structure&collect='.$eCollect['hash']), 'sur le lien d\'une réponse, elle suit en paramètre');
		$this->assertTrue(str_ends_with(ResponseUi::urlStep($eCommunity, 'zztestjetondinvitation', '', 'structure', $eCollect), '/invitation/zztestjetondinvitation?step=structure&collect='.$eCollect['hash']), 'sur celui d\'une invitation de même');
		$this->assertFalse(str_contains(ResponseUi::urlStep($eCommunity, '', 'zztestjetondereponse', 'done', new Collect()), 'collect='), 'et une réponse dont la collecte est terminée garde son lien sans en nommer aucune');

	}

	/**
	 * Les crochets de `ResponseUi` sont `protected` : la sous-classe anonyme les ouvre sans rien
	 * changer à ce qu'ils rendent.
	 */
	private function renderHidden(Collect $eCollect, string $step): string {

		$ui = new class(
			$this->getStructureCommunity(),
			'',
			new Response(),
			new \structure\Community(['fqn' => 'zztest-reseau-collecte']),
			new Response(),
			FALSE,
			eCollect: $eCollect
		) extends ResponseUi {

			public function getHidden(\util\FormUi $form, string $step): string {

				return match($step) {
					'prices' => $this->getPricesHidden($form, []),
					'structure' => $this->getStructureHidden($form),
				};

			}

		};

		return $ui->getHidden(new \util\FormUi(), $step);

	}

	/**
	 * Un réseau neuf n'a rien à restreindre, et l'ouverture tient quand même.
	 *
	 * La précondition est celle d'un réseau qui vient d'être créé : aucun sous-groupe, parce que
	 * `hasCommunitySections` naît éteint, et aucun département, parce que son périmètre
	 * d'intervention naît vide. Le panneau ne montre alors pas le bloc du périmètre, donc le formulaire
	 * ne poste pas `scope`, et `open()` le lit avec « tout le réseau » pour défaut.
	 *
	 * C'est la raison de l'unique lecture par défaut du Lib, qu'un lecteur de `open()` seule ne
	 * peut pas deviner : « champ non posté » est ici un état du formulaire et non une sélection
	 * incomplète. Mesuré, ce défaut ne change aucun branchement, `NULL !== SCOPE_RESTRICTED`
	 * autant que `SCOPE_ALL !== SCOPE_RESTRICTED` : ce qu'il évite est la notice `Undefined
	 * array key`, qui casse le JSON d'une réponse ajax en dev et rend le formulaire muet. Aucun
	 * lancement en ligne de commande n'en voit la conséquence, d'où le gestionnaire d'erreurs
	 * posé ici, sans lequel l'assertion serait vraie des deux côtés.
	 */
	public function testANewNetworkOpensWithoutAScope(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		$this->assertEquals([], CollectLib::getScopeDepartments(\structure\CommunityLib::getByStructure($eStructureCommunity), new Collect()), 'la précondition : le périmètre d\'intervention du réseau du décor est vide, donc aucun département');

		$body = $this->renderCreate(new \Collection(), []);

		$this->assertFalse(str_contains($body, 'name="scope"'), 'sans sous-groupe ni département, le panneau ne montre pas le périmètre, donc le formulaire ne poste pas scope');

		$this->assertTrue(str_contains($this->renderCreate(new \Collection(), ['05' => 1]), 'name="scope"'), 'le témoin : dès qu\'il y a un département, le périmètre paraît et scope est posté');

		$sectors = SectorLib::getByCommunity($eStructureCommunity)->getIds();

		$fw = new \FailWatch();
		$raised = [];

		set_error_handler(function(int $number, string $message) use (&$raised): bool {
			$raised[] = $message;
			return TRUE;
		});

		try {
			$eCollect = CollectLib::open($eStructureCommunity, ['name' => 'zzTest reseau neuf', 'endsAt' => $this->tomorrow(), 'sectors' => $sectors]);
		} catch(\FailAction) {
			$eCollect = new Collect();
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $raised, 'une ouverture sans scope posté ne lève aucune notice, qui casserait le JSON de la réponse ajax et rendrait le formulaire muet : '.implode(', ', $raised));
		$this->assertTrue($fw->ok(), 'une ouverture sans scope posté passe, c\'est la première collecte de tout réseau neuf');
		$this->assertTrue($eCollect->notEmpty(), 'et elle rend bien une collecte');
		$this->assertEquals([], $eCollect['departments'], 'qui ne restreint rien par département');
		$this->assertEquals(0, CollectSection::model()->whereCollect($eCollect)->count(), 'ni par sous-groupe');

	}

	/**
	 * Le corps du panneau d'ouverture. Les deux listes du périmètre viennent de la page, donc le
	 * test les pose comme la page les poserait sur un réseau neuf.
	 */
	private function renderCreate(\Collection $cSection, array $departments): string {

		$eStructureCommunity = $this->getStructureCommunity();

		return new CollectUi()->create(
			$eStructureCommunity,
			$cSection,
			$departments,
			SectorLib::getByCommunity($eStructureCommunity),
			FALSE
		)->body;

	}

	/**
	 * Hors d'une collecte ouverte rien ne s'écrit, et le refus se joue sur la collecte que le
	 * formulaire a nommée.
	 *
	 * Le formulaire ne s'affiche déjà que sur une collecte ouverte, mais un envoi se rejoue et
	 * une collecte se termine entre l'affichage et le clic, que ce soit par le bouton du réseau
	 * ou par la minuit de `endsAt`. Les prix tapés ne sont alors pas écrits (écart 2 du lot
	 * saisie-collecte, accepté le 13/10/2026).
	 */
	public function testAWriteOutsideAnOpenCollectIsRefused(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		$eCollect = $this->seedCollect($this->tomorrow(), name: 'zzTest fenetre');

		$this->assertTrue($this->checkResponse($this->getPosted($eStructureCommunity, $eCollect['hash']))->ok(), 'le témoin : sur la collecte ouverte, l\'envoi passe');

		CollectLib::close($eCollect);

		$eCollectNamed = $this->getPosted($eStructureCommunity, $eCollect['hash']);

		$this->assertEquals($eCollect['id'], $eCollectNamed['id'], 'terminée entre les deux instants, la collecte nommée reste celle du formulaire');
		$this->assertTrue($this->checkResponse($eCollectNamed)->has('Collect::closed'), 'et l\'envoi est refusé');

		$eCollectEnded = $this->seedCollect($this->yesterday(), $this->yesterday(), 'zzTest fenetre passee');

		$this->assertTrue($this->checkResponse($this->getPosted($eStructureCommunity, $eCollectEnded['hash']))->has('Collect::closed'), 'une collecte dont la date est passée refuse de même, sans que personne l\'ait terminée');

		// L'autre sens, celui d'un envoi qui ne nomme rien : il ne retombe sur aucune collecte, là
		// où le repli de l'affichage en trouverait une et donnerait sa grille à des prix saisis
		// sur une autre.
		$eCollectOpen = $this->seedCollect($this->tomorrow(), name: 'zzTest ouverte apres');

		$eCollectFallback = CollectLib::getForResponse($eStructureCommunity, new Response());

		$this->assertEquals($eCollectOpen['id'], $eCollectFallback['id'], 'le témoin : le repli de l\'affichage, lui, trouve la collecte ouverte');

		foreach(['', NULL, 'zzzzz'] as $reference) {

			$eCollectWritten = $this->getPosted($eStructureCommunity, $reference, $eCollectFallback);

			$this->assertTrue($eCollectWritten->empty(), 'un envoi qui poste '.var_export($reference, TRUE).' ne nomme aucune collecte, et le repli n\'a pas voix au chapitre');
			$this->assertTrue($this->checkResponse($eCollectWritten)->has('Collect::closed'), 'il est refusé comme une collecte terminée');

		}

		$this->assertEquals($eCollectFallback['id'], CollectLib::getForWrite(FALSE, new Collect(), $eCollectFallback)['id'], 'une lecture, elle, garde ce que l\'affichage a résolu');

	}

	/**
	 * Le refus de `checkResponse()`, dont on ne garde que le `FailWatch` : c'est lui que les deux
	 * actions du formulaire valident avant d'écrire.
	 */
	/**
	 * La collecte d'un POST, résolue comme la page la résout : le hash posté une fois par
	 * `getByReference()`, puis l'écriture qui reprend cette collecte.
	 */
	private function getPosted(\structure\Structure $eStructureCommunity, ?string $reference, Collect $eCollectDisplay = new Collect()): Collect {
		return CollectLib::getForWrite(TRUE, CollectLib::getByReference($eStructureCommunity, $reference), $eCollectDisplay);
	}

	private function checkResponse(Collect $eCollect): \FailWatch {

		$fw = new \FailWatch();

		CollectLib::checkResponse($eCollect);

		return $fw;

	}

	/**
	 * Hors d'une collecte ouverte, la page ne rend aucun formulaire, et elle distingue les deux
	 * cas qui l'amènent : le lien d'une collecte terminée, ou un réseau qui ne demande rien.
	 *
	 * Rien ne se saisit hors d'une collecte (décidé le 13/10/2026).
	 */
	public function testNoCollectSaysWhichCase(): void {

		$ui = new ResponseUi($this->getStructureCommunity(), '', new Response(), new \structure\Community(['fqn' => 'zztest-reseau-collecte']));

		$closed = $ui->getNoCollect(TRUE);

		$this->assertFalse(str_contains($closed, '<form'), 'le lien d\'une collecte terminée ne rend aucun formulaire');

		$none = $ui->getNoCollect(FALSE);

		$this->assertFalse(str_contains($none, '<form'), 'un réseau sans collecte ouverte non plus');
		$this->assertDiffer($closed, $none, 'et les deux cas ne rendent pas le même bloc');

	}

	/**
	 * Le lien d'une collecte survit à la reconnaissance de l'appareil.
	 *
	 * Le cas est le plus courant qui soit, celui d'un second relevé : la ferme a déjà répondu
	 * depuis ce navigateur, elle clique sur le lien de la nouvelle collecte, et le JS la renvoie
	 * sur sa réponse. Si cette adresse ne porte pas la collecte, la page ne sait plus laquelle
	 * la ferme a suivie et retombe sur son repli.
	 *
	 * Les trois adresses que la page fabrique pour y revenir sont donc contrôlées ensemble :
	 * celle que le JS ouvre, et les deux boutons de l'écran de reconnaissance.
	 */
	public function testTheLinkOfACollectSurvivesTheRecognizedDevice(): void {

		$eCollect = $this->seedCollect($this->tomorrow(), name: 'zzTest collecte ouverte appareil');

		$build = fn(Response $eResponse) => new ResponseUi(
			$this->getStructureCommunity(),
			'',
			$eResponse,
			new \structure\Community(['fqn' => 'zztest-reseau-collecte']),
			new Response(),
			FALSE,
			eCollect: $eCollect
		);

		// `getMemory()` ne donne l'ordre de reconnaître que sans réponse ni invitation, et l'écran
		// de reconnaissance en a forcément une : les deux rendus partent d'états différents.
		$recognize = $build(new Response())->getMemory(FALSE);

		$this->assertTrue(str_contains($recognize, '/reponse/__token__?origin=device&amp;collect='.$eCollect['hash']), 'la collecte suit l\'adresse que le JS ouvre');

		$eResponse = $this->seedResponse('appareil')->merge(['updatedAt' => \Clock::datetime()]);

		$recognized = $build($eResponse)->getRecognized(3);

		$this->assertTrue(str_contains($recognized, '/reponse/'.$eResponse['token'].'?collect='.$eCollect['hash']), '« Reprendre mes prix » la porte en paramètre de la réponse');
		$this->assertTrue(str_contains($recognized, '/releves-de-prix/'.$eCollect['hash'].'?origin=restart'), 'et « Recommencer de zéro » ramène sur son lien');

	}

	/**
	 * Le tunnel public relit une réponse par son lien personnel, et `getForResponse()` en tire un
	 * département pour choisir la collecte du repli. La sélection doit donc porter le code du
	 * pays, que `Response::getSelection()` ne charge pas : sans lui la lecture lève une notice au
	 * milieu de la réponse ajax, le client la reçoit en `JSON.parse` et affiche une erreur, alors
	 * que l'écriture, elle, est passée.
	 */
	public function testAResponseReadByItsOwnLinkCarriesItsCountryCode(): void {

		$eStructureCommunity = $this->getStructureCommunity();
		$eCountry = \user\Country::model()->select(['id', 'code'])->whereCode('FR')->get();

		$this->assertTrue($eCountry->notEmpty(), 'le témoin : le référentiel des pays porte la France');

		// Pas `seedResponse()` : le décor des autres méthodes laisse le pays vide, et c'est le
		// pays posé qui révèle la colonne manquante.
		$eResponse = new Response([
			'community' => $eStructureCommunity,
			'name' => 'zzTest collecte pays',
			'email' => 'zztest.collectepays@example.org',
			'legalPostcode' => '69003',
			'legalCountry' => $eCountry,
			'organic' => Response::YES,
		]);

		ResponseLib::create($eResponse);

		$this->assertTrue(ResponseLib::getByToken($eResponse['token'])['legalCountry']->offsetExists('code'), 'la réponse du lien de retour porte le code de son pays');
		$this->assertTrue(ResponseLib::getByCommunity($eStructureCommunity)[$eResponse['id']]['legalCountry']->offsetExists('code'), 'celle de la liste du réseau aussi');

		$eInvitation = $this->seedInvitation('zztest.collectepaysinvite@example.org');
		$eResponseInvited = new Response([
			'community' => $eStructureCommunity,
			'invitation' => $eInvitation,
			'name' => 'zzTest collecte pays invite',
			'email' => 'zztest.collectepaysinvite@example.org',
			'legalPostcode' => '69003',
			'legalCountry' => $eCountry,
			'organic' => Response::YES,
		]);

		ResponseLib::create($eResponseInvited);

		$this->assertTrue(ResponseLib::getByInvitation($eInvitation)['legalCountry']->offsetExists('code'), 'et celle du lien d\'invitation, troisième route par laquelle une réponse connue atteint le repli');

		$this->assertTrue($this->open($this->tomorrow(), ['name' => 'zzTest departement', 'departments' => ['69']])->ok(), 'le décor : une collecte bornée au département 69');

		$this->assertEquals('zzTest departement', CollectLib::getForResponse($eStructureCommunity, ResponseLib::getByToken($eResponse['token']))['name'], 'et le repli situe bien la réponse par son pays et son code postal');

	}
	public function testOpenRefusesAnUnknownDepartment(): void {

		$this->seedResponse('inconnu');

		$this->assertTrue($this->open($this->tomorrow(), ['departments' => ['999']])->has('Collect::departments.unknown'), 'un code qui n\'est pas un département est refusé');
		$this->assertEquals(0, Collect::model()->whereCommunity($this->getStructureCommunity())->count(), 'et rien n\'est écrit');

	}

	/**
	 * Le périmètre réduit les trois populations, et c'est cette paire que lisent la demande, la
	 * relance et le décompte : une réponse hors du département sort, et une adresse invitée sort
	 * en bloc, n'ayant ni compte ni code postal par quoi la placer.
	 */
	public function testApplyScopeReducesThePopulations(): void {

		$eResponseIn = $this->seedResponse('dedans', postcode: '69003');
		$this->seedResponse('dehors', postcode: '26000');
		$this->seedInvitation('zztest.collecteinvite@example.org');

		$eStructureCommunity = $this->getStructureCommunity();
		[$cStructure, $cResponse, $cInvitationPending] = CollectLib::getPopulations($eStructureCommunity);

		$this->assertEquals([2, 1], [$cResponse->count(), $cInvitationPending->count()], 'le témoin : deux réponses et une invitation avant toute réduction');

		[, $cResponseAll, $cInvitationAll] = CollectLib::applyScope($this->getCollect($this->tomorrow()), $cStructure, $cResponse, $cInvitationPending);

		$this->assertEquals([2, 1], [$cResponseAll->count(), $cInvitationAll->count()], 'une collecte sans périmètre ne réduit rien');

		[, $cResponseScope, $cInvitationScope] = CollectLib::applyScope($this->getCollect($this->tomorrow(), departments: ['69']), $cStructure, $cResponse, $cInvitationPending);

		$this->assertEquals([$eResponseIn['id']], $cResponseScope->getIds(), 'un département ne garde que la réponse qui s\'y trouve');
		$this->assertEquals(0, $cInvitationScope->count(), 'et laisse dehors l\'adresse invitée, qu\'aucune liste ne sait placer');

	}

	/**
	 * Un sous-groupe range des utilisateurs : une réponse sans compte n'en est rattachée à
	 * aucune, donc toute collecte qui en coche un l'écarte, quel que soit son département.
	 */
	public function testASectionExcludesEveryResponseWithoutAnAccount(): void {

		$this->seedResponse('sousgroupe', postcode: '69003');

		$eStructureCommunity = $this->getStructureCommunity();
		[$cStructure, $cResponse, $cInvitationPending] = CollectLib::getPopulations($eStructureCommunity);

		$eCollect = $this->getCollect($this->tomorrow(), departments: ['69']);
		$eCollect['cSection'] = new \Collection([1 => new \structure\Section(['id' => 1, 'name' => 'zzTest sous-groupe', 'users' => []])]);

		[, $cResponseScope] = CollectLib::applyScope($eCollect, $cStructure, $cResponse, $cInvitationPending);

		$this->assertEquals(0, $cResponseScope->count(), 'un sous-groupe coché écarte les réponses sans compte');

	}

	/**
	 * Les rattachements que la page a déjà lus pour le gabarit sont ceux qui bornent le
	 * sous-groupe : `applyScope()` ne les relit pas. Le sous-groupe ne range qu'un compte, donc
	 * les rattachements des autres comptes seuls n'y placent aucune ferme, ce qu'une relecture
	 * ne rendrait pas.
	 */
	public function testApplyScopeBoundsASectionWithTheAffiliationsItIsGiven(): void {

		[$eStructureNetwork, $eUser] = $this->getNetworkFarm();

		if($this->assertDecorPresent($eStructureNetwork->notEmpty(), 'le réseau G3 porte une ferme inscrite qui contribue aux relevés, rattachée par un compte') === FALSE) {
			return;
		}

		$cAffiliation = \structure\AffiliationLib::getByCommunity($eStructureNetwork);
		$cAffiliationOthers = $cAffiliation->find(fn(\structure\Affiliation $eAffiliation) => $eAffiliation['user']->is($eUser) === FALSE);

		if($this->assertDecorPresent($cAffiliationOthers->notEmpty(), 'le réseau G3 porte aussi une ferme rattachée par un autre compte') === FALSE) {
			return;
		}

		[$cStructure] = CollectLib::getPopulations($eStructureNetwork);

		$eCollect = $this->getCollect($this->tomorrow());
		$eCollect['community'] = $eStructureNetwork;
		$eCollect['cSection'] = new \Collection([1 => new \structure\Section(['id' => 1, 'name' => 'zzTest sous-groupe', 'users' => [$eUser['id']]])]);

		[$cStructureRead] = CollectLib::applyScope($eCollect, $cStructure, new \Collection(), new \Collection());
		[$cStructureGiven] = CollectLib::applyScope($eCollect, $cStructure, new \Collection(), new \Collection(), $cAffiliation);
		[$cStructureOthers] = CollectLib::applyScope($eCollect, $cStructure, new \Collection(), new \Collection(), $cAffiliationOthers);

		$this->assertTrue($cStructureRead->notEmpty(), 'le témoin : le sous-groupe garde les fermes du compte qu\'il range');
		$this->assertEquals($cStructureRead->getIds(), $cStructureGiven->getIds(), 'les rattachements passés rendent les fermes qu\'une lecture rendrait');
		$this->assertEquals(0, $cStructureOthers->count(), 'et ceux des autres comptes seulement n\'en gardent aucune : ce sont eux qui bornent, pas une relecture');

	}

	private function getCounts(Collect $eCollect): array {

		$eStructureCommunity = $this->getStructureCommunity();

		$cResponse = ResponseLib::getByCommunity($eStructureCommunity);
		$cInvitationPending = InvitationLib::getPendingByCommunity($eStructureCommunity, $cResponse);

		CollectLib::addAnswers($eCollect, new \Collection(), $cResponse);

		return CommunityLib::getRespondentCounts($eStructureCommunity, $eCollect, new \Collection(), $cResponse, $cInvitationPending);

	}

	public function testRequestLeavesOnce(): void {

		$this->seedSixRowsFourAddresses();

		$this->assertTrue($this->open($this->tomorrow())->ok(), 'la collecte s\'ouvre');

		$eCollect = CollectLib::getOpens(CollectLib::getByCommunity($this->getStructureCommunity()))->first();
		$counts = $this->getCounts($eCollect);

		// L'invitation de collecteb est la réponse b, qui porte son adresse : cinq fermes, pas six.
		$this->assertEquals([5, 4], [$counts['total'], $counts['requests']], 'six rangées, cinq fermes, et la demande annonce quatre boîtes');

		$this->assertEquals(4, CollectLib::request($this->getStructureCommunity(), $eCollect), 'la demande part vers quatre adresses');
		$this->assertTrue($eCollect['requestedAt'] !== NULL, 'et se lit sur l\'élément après l\'appel');

		$cCommunityMail = CommunityMail::model()
			->select(['type', 'collect', 'email'])
			->whereCommunity($this->getStructureCommunity())
			->getCollection();

		$this->assertEquals(
			[CommunityMail::REQUEST => 4],
			array_count_values($cCommunityMail->getColumn('type')),
			'quatre lignes, toutes de demande'
		);

		$this->assertEquals([$eCollect['id']], array_values(array_unique($cCommunityMail->getColumnCollection('collect')->getIds())), 'rattachées à la collecte');

		$fw = new \FailWatch();

		try {
			CollectLib::request($this->getStructureCommunity(), $eCollect);
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Collect::requested'), 'un second appel est refusé');
		$this->assertEquals(4, CommunityMail::model()->whereCommunity($this->getStructureCommunity())->count(), 'et n\'écrit rien');

	}

	/**
	 * Une demande vers personne ne part pas, et ne marque pas la collecte : celle qui suivra
	 * l'invitation des premières fermes doit rester possible.
	 */
	public function testRequestRefusesNobody(): void {

		$this->seedResponse('personnerhone', postcode: '69003');

		$this->assertTrue($this->open($this->tomorrow(), ['departments' => ['26']])->ok(), 'une collecte sur un département sans ferme');

		$eStructureCommunity = $this->getStructureCommunity();
		$eCollect = CollectLib::getOpens(CollectLib::getByCommunity($eStructureCommunity))->first();

		$fw = new \FailWatch();

		try {
			CollectLib::request($eStructureCommunity, $eCollect);
			$this->assertFail('la demande vers personne est refusée');
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Collect::requestedNobody'), 'au nom de son refus');
		$this->assertEquals(NULL, Collect::model()->select(['requestedAt'])->whereId($eCollect)->get()['requestedAt'], 'la collecte reste à demander');
		$this->assertEquals(0, CommunityMail::model()->whereCollect($eCollect)->count(), 'et aucun message n\'est écrit');

	}

	/**
	 * Décidé le 14/10/2026 : une collecte se supprime à tout moment, depuis sa page, et ses
	 * réponses lui survivent ; seul leur rattachement à la collecte part avec elle.
	 */
	public function testDeleteTakesWhatOnlyExistsForTheCollect(): void {

		$this->seedSixRowsFourAddresses();

		$eStructureCommunity = $this->getStructureCommunity();
		$sectors = SectorLib::getByCommunity($eStructureCommunity)->getIds();

		$this->assertTrue($this->open($this->tomorrow(), ['name' => 'zzTest supprimee', 'sectors' => [$sectors[0]]])->ok(), 'la collecte à supprimer, sur une filière');
		$this->assertTrue($this->open($this->tomorrow(), ['name' => 'zzTest gardee', 'sectors' => [$sectors[0]]])->ok(), 'et une autre, qui doit rester');

		$cCollect = CollectLib::getByCommunity($eStructureCommunity);

		$eCollect = $cCollect->find(fn(Collect $eCollect) => $eCollect['name'] === 'zzTest supprimee')->first();
		$eCollectKept = $cCollect->find(fn(Collect $eCollect) => $eCollect['name'] === 'zzTest gardee')->first();

		$this->assertEquals(4, CollectLib::request($eStructureCommunity, $eCollect), 'sa demande part, et laisse quatre messages en son nom');

		$eResponse = $this->seedResponse('supprimee');
		CollectResponseLib::answer($eCollect, $eResponse);
		CollectResponseLib::answer($eCollectKept, $eResponse);

		$responses = Response::model()->whereCommunity($eStructureCommunity)->count();

		CollectLib::delete($eCollect);

		$this->assertFalse(Collect::model()->whereId($eCollect)->exists(), 'la collecte est partie');
		$this->assertEquals(0, CollectSector::model()->whereCollect($eCollect)->count(), 'avec ses filières');
		$this->assertEquals(0, CommunityMail::model()->whereCollect($eCollect)->count(), 'et ses messages');
		$this->assertEquals(0, CollectResponse::model()->whereCollect($eCollect)->count(), 'et le rattachement de ses réponses');
		$this->assertEquals($responses, Response::model()->whereCommunity($eStructureCommunity)->count(), 'les réponses du réseau restent');
		$this->assertTrue(Collect::model()->whereId($eCollectKept)->exists(), 'l\'autre collecte aussi');
		$this->assertEquals(1, CollectSector::model()->whereCollect($eCollectKept)->count(), 'avec sa filière');
		$this->assertEquals(1, CollectResponse::model()->whereCollect($eCollectKept)->whereResponse($eResponse)->count(), 'et la réponse qui y a été envoyée');

	}

	/**
	 * Le panneau de suppression poste la collecte à supprimer, et la roue de la page y mène.
	 */
	public function testDeletePanelWeighsTheLoss(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		$this->assertTrue($this->open($this->tomorrow())->ok(), 'une collecte ouverte');

		$eCollect = CollectLib::getOpens(CollectLib::getByCommunity($eStructureCommunity))->first();

		$panel = new CollectUi()->deleteCollect($eStructureCommunity, $eCollect);

		$this->assertTrue(str_contains($panel->body, 'data-ajax="/quotation/community:doDeleteCollect" post-id="'.$eStructureCommunity['id'].'" post-collect="'.$eCollect['id'].'"'), 'le bouton poste la collecte à supprimer');

		// Les portes de la tête lisent ce que la page pose sur la collecte.
		$eCollect['remindable'] = 0;
		$eCollect['counts'] = ['requests' => 0];

		$h = new CollectUi()->getPageTitle($eStructureCommunity, $eCollect);

		$this->assertTrue(str_contains($h, 'href="/quotation/community:deleteCollect?id='.$eStructureCommunity['id'].'&collect='.$eCollect['id'].'"'), 'la roue de la page la propose');

	}

	/**
	 * La forme vue chez un groupe : six rangées, quatre boîtes. Trois réponses dont deux sur la même adresse
	 * sous deux graphies, et trois invitations dont une sur l'adresse d'une réponse.
	 */
	private function seedSixRowsFourAddresses(): void {

		$this->seedResponse('a', 'zztest.collectea@example.org');
		$this->seedResponse('b', 'zztest.collecteb@example.org');
		$this->seedResponse('A', 'ZZTest.CollecteA@example.org');

		$this->seedInvitation('zztest.collectec@example.org');
		$this->seedInvitation('zztest.collected@example.org');
		$this->seedInvitation('zztest.collecteb@example.org');

	}

	/**
	 * Une demande ne part qu'aux destinataires du périmètre de sa collecte : c'est la paire
	 * réduite que `request()` passe aux messages, pas les populations entières.
	 */
	public function testRequestFollowsTheScope(): void {

		$this->seedResponse('demanderhone', postcode: '69003');
		$this->seedResponse('demandedrome', postcode: '26000');

		$this->assertTrue($this->open($this->tomorrow(), ['departments' => ['69']])->ok(), 'la collecte s\'ouvre sur un seul département');

		$eCollect = CollectLib::getOpens(CollectLib::getByCommunity($this->getStructureCommunity()))->first();

		$this->assertEquals(1, CollectLib::request($this->getStructureCommunity(), $eCollect), 'la demande ne part qu\'à la réponse du département');
		$this->assertEquals(
			['zztest.collectedemanderhone@example.org'],
			CommunityMail::model()->select(['email'])->whereCollect($eCollect)->getCollection()->getColumn('email'),
			'et c\'est bien celle-là'
		);

	}

	/**
	 * La relance n'existe que pendant une collecte ouverte et demandée (décision du
	 * 16/09). Une relance sans collecte du tout ne se joue pas ici : la route la refuse avant
	 * d'appeler le Lib (`community.p.php`, « Collect not in community »), et l'éprouver sur un
	 * élément vide ferait lever `expects()` au lieu de la règle.
	 */
	public function testRemindWaitsForTheRequest(): void {

		$this->seedResponse('relance');

		$remind = function(Collect $eCollect, string $message): void {

			try {
				CommunityLib::remindQuotation($this->getStructureCommunity(), $eCollect);
				$this->assertFail($message);
			} catch(\NotExpectedAction) {
				$this->assertTrue(TRUE, $message);
			}

		};

		$eCollectClosed = $this->seedCollect($this->yesterday());

		$remind($eCollectClosed, 'une relance sur une collecte close est refusée');

		$this->assertTrue($this->open($this->tomorrow())->ok(), 'une collecte s\'ouvre');

		$eCollectOpen = CollectLib::getOpens(CollectLib::getByCommunity($this->getStructureCommunity()))->first();

		$remind($eCollectOpen, 'une relance avant la demande est refusée');

		$this->assertEquals(0, CommunityMail::model()->whereCommunity($this->getStructureCommunity())->count(), 'et aucune ligne n\'est écrite');

	}

	/**
	 * La roue d'une ligne de la liste ne porte « Relancer les fermes » que si la collecte a
	 * quelqu'un à relancer, et le nombre qu'elle annonce est celui de son périmètre : deux
	 * collectes ouvertes sur le même réseau n'annoncent donc pas le même.
	 */
	public function testCountRemindableIsScopedByCollect(): void {

		$this->seedResponse('relancerhone', postcode: '69003');
		$this->seedResponse('relancedrome', postcode: '26000');

		$this->assertTrue($this->open($this->tomorrow())->ok(), 'une collecte ouverte sur tout le réseau');
		$this->assertTrue($this->open(date('Y-m-d', \Clock::shift('+10 days')), ['departments' => ['69']])->ok(), 'une autre sur un seul département');

		$eStructureCommunity = $this->getStructureCommunity();
		$cCollect = CollectLib::getByCommunity($eStructureCommunity);

		$this->assertEquals([], CommunityLib::countRemindable($eStructureCommunity, $cCollect), 'avant la demande, aucune des deux n\'est relançable');

		foreach($cCollect as $eCollect) {
			CollectLib::request($eStructureCommunity, $eCollect);
		}

		$this->assertEquals([0, 0], array_values(CommunityLib::countRemindable($eStructureCommunity, CollectLib::getByCommunity($eStructureCommunity))), 'juste après la demande, les deux sont relançables mais n\'ont personne à relancer : le délai de '.QuotationSetting::REMINDER_DELAY.' jours entre deux messages n\'est pas écoulé');

		// Une relance ne part qu'une semaine après le dernier message ; le décor recule les
		// lignes plutôt que d'attendre, `getRecent()` les lisant sur `createdAt`.
		CommunityMail::model()
			->whereCommunity($eStructureCommunity)
			->update(['createdAt' => date('Y-m-d H:i:s', \Clock::shift('-'.(QuotationSetting::REMINDER_DELAY + 1).' days'))]);

		$reminders = CommunityLib::countRemindable($eStructureCommunity, CollectLib::getByCommunity($eStructureCommunity));
		ksort($reminders);

		$this->assertEquals([2, 1], array_values($reminders), 'le délai passé, chacune annonce les siennes : tout le réseau, puis le seul département');

	}

	/**
	 * Une ferme a répondu par une ligne `Submission` dans la fenêtre, quel que soit l'écrivain.
	 */
	public function testStructureAnswersByAnySubmission(): void {

		$eStructureForm = $this->getStructureProducer(1);
		$eStructureTracking = $this->getStructureProducer(2);
		$eStructureTunnel = $this->getStructureProducer(3);
		$eStructureSilent = $this->getStructureProducer(4, 3);

		SubmissionLib::confirm($eStructureForm, new \Collection());
		SubmissionLib::confirmQuotation($eStructureTracking, new Quotation(['id' => self::QUOTATION]));
		SubmissionLib::contribute($eStructureTunnel, new \Collection([
			self::QUOTATION => new Quotation(['id' => self::QUOTATION, 'prices' => 2]),
		]), new \user\User());

		$cStructure = new \Collection([
			$eStructureForm['id'] => $eStructureForm,
			$eStructureTracking['id'] => $eStructureTracking,
			$eStructureTunnel['id'] => $eStructureTunnel,
			$eStructureSilent['id'] => $eStructureSilent,
		]);

		CollectLib::addAnswers($this->getCollect($this->tomorrow(), $this->yesterday()), $cStructure, new \Collection());

		$this->assertEquals(
			[TRUE, TRUE, TRUE, FALSE],
			array_values($cStructure->getColumn('answered')),
			'formulaire, suivi et tunnel ont répondu ; la ferme qui a des prix sans avoir rien confirmé dans la fenêtre non'
		);

		$this->assertEquals($this->today(), $eStructureTunnel['answeredAt'], 'la date de réponse est celle de la confirmation');
		$this->assertEquals(0, $eStructureForm['pricesCollect'], 'une ferme qui a confirmé sans prix sur les cotations du réseau a répondu, avec zéro prix saisi');

		$eSubmission = Submission::model()
			->select(['quotation', 'quotations', 'prices', 'confirmedBy'])
			->whereStructure($eStructureTunnel)
			->get();

		$this->assertEquals([self::QUOTATION, 1, 2], [$eSubmission['quotation']['id'], $eSubmission['quotations'], $eSubmission['prices']], 'le tunnel écrit une ligne par cotation, avec sa cotation et ses prix');

	}

	/**
	 * Les bornes de la fenêtre, qui va de l'ouverture de la collecte à sa fin.
	 */
	public function testStructureWindowBounds(): void {

		$eStructure = $this->getStructureProducer(5);

		SubmissionLib::confirmQuotation($eStructure, new Quotation(['id' => self::QUOTATION]));

		$answered = function(Collect $eCollect) use($eStructure): bool {

			$cStructure = new \Collection([$eStructure['id'] => $eStructure]);
			CollectLib::addAnswers($eCollect, $cStructure, new \Collection());

			return $eStructure['answered'];

		};

		$this->assertTrue($answered($this->getCollect($this->tomorrow(), $this->yesterday())), 'une collecte ouverte avant-hier compte la confirmation du jour');
		$this->assertTrue($answered($this->getCollect($this->tomorrow(), $this->today())), 'le jour de l\'ouverture compte');
		$this->assertFalse($answered($this->getCollect($this->tomorrow(), $this->tomorrow())), 'une confirmation antérieure à l\'ouverture ne compte pas');
		$this->assertFalse($answered($this->getCollect($this->yesterday(), date('Y-m-d', \Clock::shift('-10 days')))), 'ni une confirmation postérieure à la fin d\'une collecte close');
		$this->assertFalse($answered($this->getCollect($this->tomorrow(), $this->yesterday(), closedAt: $this->yesterday().' 18:00:00')), 'une collecte terminée à la main hier soir ne voit pas la confirmation d\'aujourd\'hui');
		$this->assertTrue($answered($this->getCollect($this->tomorrow(), $this->yesterday(), closedAt: $this->today().' 18:00:00')), 'terminée aujourd\'hui, elle la voit : c\'est pourquoi `closedAt` est un datetime et sa borne le jour entier');

	}

	/**
	 * Une même ferme compte dans chacune des collectes qui la couvrent : ce qui rattache une
	 * ferme à une collecte est sa fenêtre croisée avec son périmètre, et aucune colonne.
	 */
	public function testAStructureCountsInEveryCollectThatCoversIt(): void {

		$eStructure = $this->getStructureProducer(8);

		SubmissionLib::confirmQuotation($eStructure, new Quotation(['id' => self::QUOTATION]));

		$answered = function(Collect $eCollect) use($eStructure): bool {

			$cStructure = new \Collection([$eStructure['id'] => $eStructure]);
			CollectLib::addAnswers($eCollect, $cStructure, new \Collection());

			return $eStructure['answered'];

		};

		$this->assertEquals(
			[TRUE, TRUE],
			[$answered($this->getCollect($this->tomorrow(), $this->yesterday())), $answered($this->getCollect(date('Y-m-d', \Clock::shift('+10 days')), $this->today()))],
			'une seule confirmation, deux collectes ouvertes qui la couvrent, deux réponses'
		);

	}

	/**
	 * Réseau sans collecte : a répondu qui a des prix ouverts, lecture que gardent les appelants
	 * hors de l'onglet Répondants. Une ferme aux seuls prix d'un autre réseau a répondu, sans prix
	 * saisi pour celui-ci.
	 */
	public function testWithoutCollectAnsweredMeansPrices(): void {

		$eStructureOther = $this->getStructureProducer(6);
		$eStructureOther['prices'] = 3;

		$eStructureNone = $this->getStructureProducer(7);

		$cStructure = new \Collection([
			$eStructureOther['id'] => $eStructureOther,
			$eStructureNone['id'] => $eStructureNone,
		]);

		CollectLib::addAnswers(new Collect(), $cStructure, new \Collection());

		$this->assertEquals([TRUE, FALSE], array_values($cStructure->getColumn('answered')), 'a répondu qui a des prix');
		$this->assertEquals(0, $eStructureOther['pricesCollect'], 'les prix d\'un autre réseau ne sont pas saisis pour celui-ci');

	}

	/**
	 * Une réponse a répondu à la collecte dont elle a ouvert l'adresse, et à elle seule : une
	 * autre collecte du réseau, ouverte le même jour, ne la compte pas (constat de recette du
	 * 14/10/2026, collectes 656 et 718).
	 */
	public function testResponseAnswersInItsCollectOnly(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		$eCollectClosed = $this->seedCollect($this->tomorrow(), name: 'zzTest collecte terminée');
		$eCollectOpen = $this->seedCollect($this->tomorrow(), name: 'zzTest collecte ouverte ensuite');

		$eResponseClosed = $this->seedResponse('terminee');
		$this->seedPrice($eResponseClosed, $this->today());
		CollectResponseLib::answer($eCollectClosed, $eResponseClosed);

		CollectLib::close($eCollectClosed);

		$eResponseOpen = $this->seedResponse('ouverte');
		$this->seedPrice($eResponseOpen, $this->today());
		CollectResponseLib::answer($eCollectOpen, $eResponseOpen);

		$answered = function(Collect $eCollect) use($eStructureCommunity): array {

			$cResponse = ResponseLib::getByCommunity($eStructureCommunity);
			CollectLib::addAnswers(CollectLib::getByIdForCommunity($eStructureCommunity, $eCollect['id']), new \Collection(), $cResponse);

			$answered = array_combine($cResponse->getIds(), $cResponse->getColumn('answered'));
			ksort($answered);

			return $answered;

		};

		$this->assertEquals([$eResponseClosed['id'] => TRUE, $eResponseOpen['id'] => FALSE], $answered($eCollectClosed), 'la collecte terminée ne compte que la réponse envoyée chez elle');
		$this->assertEquals([$eResponseClosed['id'] => FALSE, $eResponseOpen['id'] => TRUE], $answered($eCollectOpen), 'celle ouverte le même jour ne compte que la sienne');

		CollectResponseLib::answer($eCollectOpen, $eResponseOpen);

		$this->assertEquals(1, CollectResponse::model()->whereCollect($eCollectOpen)->whereResponse($eResponseOpen)->count(), 'un second envoi dans la même collecte avance la date sans doubler la ligne');

	}

	/**
	 * Une grille vidée n'est pas une réponse : elle ne rattache rien à la collecte.
	 */
	public function testEmptiedGridDoesNotAnswer(): void {

		$eCollect = $this->seedCollect($this->tomorrow());
		$eResponse = $this->seedResponse('vide');

		ResponseLib::updatePrices($eResponse, $eCollect, new \Collection(), ['price' => []]);

		$this->assertEquals(0, CollectResponse::model()->whereCollect($eCollect)->count(), 'aucun rattachement sans prix');

	}

	/**
	 * Terminer une collecte à la main la ferme le jour même : elle n'est plus ouverte, et la
	 * nuit suivante la gèle sans attendre sa date de fin.
	 */
	public function testCloseEndsItTheSameDay(): void {

		$eResponse = $this->seedResponse('fin');
		$this->seedPrice($eResponse, $this->today());
		$this->seedResponse('finsansprix');

		$this->assertTrue($this->open(date('Y-m-d', \Clock::shift('+30 days')))->ok(), 'la collecte s\'ouvre pour un mois');

		$eCollect = CollectLib::getOpens(CollectLib::getByCommunity($this->getStructureCommunity()))->first();

		CollectResponseLib::answer($eCollect, $eResponse);

		CollectLib::close($eCollect);

		$eCollectRead = CollectLib::getByIdForCommunity($this->getStructureCommunity(), $eCollect['id']);

		$this->assertTrue($eCollectRead['closedAt'] !== NULL, 'la fin est datée');
		$this->assertFalse($eCollectRead->isOpen(), 'et la collecte n\'est plus ouverte, un mois avant sa date de fin');
		$this->assertEquals(0, CollectLib::getOpens(CollectLib::getByCommunity($this->getStructureCommunity()))->count(), 'le réseau n\'a plus de collecte ouverte');

		$this->seedReferenceWritten($eCollectRead->getValuationDate(), $eResponse);

		CollectLib::freeze();

		$this->assertEquals(
			['answered' => 1, 'total' => 2],
			Collect::model()->select(['answered', 'total'])->whereId($eCollect['id'])->get()->extracts(['answered', 'total']),
			'et le gel de la nuit lui écrit ses chiffres sans attendre sa date'
		);

	}

	/**
	 * Le gel de la nuit : une collecte close hier reçoit ses chiffres une fois, une collecte
	 * ouverte n'est pas touchée.
	 */
	public function testFreezeWritesOnce(): void {

		// Un prix créé pendant la collecte close hier : le produit date tout d'aujourd'hui.
		$eResponse = $this->seedResponse('gel');
		$this->seedPrice($eResponse, '2026-01-01');

		$eResponseWithout = $this->seedResponse('gelsansprix');
		$eInvitation = $this->seedInvitation('zztest.gelinvitation@example.org');

		// Le gel compte les rangées nées au plus tard le jour de la fin : les trois l'ont précédée.
		Response::model()->whereId('IN', [$eResponse['id'], $eResponseWithout['id']])->update(['createdAt' => $this->yesterday().' 10:00:00']);
		Invitation::model()->update($eInvitation, ['createdAt' => $this->yesterday().' 10:00:00']);

		$eCollectClosed = $this->seedCollect($this->yesterday(), date('Y-m-d', \Clock::shift('-10 days')));

		CollectResponseLib::answer($eCollectClosed, $eResponse);

		$this->seedReferenceWritten($eCollectClosed->getValuationDate(), $eResponse);

		CollectLib::freeze();

		$read = fn(Collect $eCollect) => Collect::model()->select(['answered', 'total'])->whereId($eCollect['id'])->get()->extracts(['answered', 'total']);
		$readZone = fn(Collect $eCollect) => Collect::model()->select(['pricesByZone'])->whereId($eCollect['id'])->get()['pricesByZone'];

		$this->assertEquals(['answered' => 1, 'total' => 3], $read($eCollectClosed), 'la collecte close hier : une réponse avec prix sur trois rangées');
		$this->assertTrue($readZone($eCollectClosed), 'et son gel se marque par zone et par mode');

		$eResponseAfter = $this->seedResponse('gelapres');
		$this->seedPrice($eResponseAfter, '2026-01-01');

		$eCollectOpen = $this->seedCollect($this->tomorrow());

		CollectResponseLib::answer($eCollectClosed, $eResponseAfter);

		CollectLib::freeze();

		$this->assertEquals(['answered' => 1, 'total' => 3], $read($eCollectClosed), 'un second passage ne réécrit pas les chiffres, malgré une réponse de plus');
		$this->assertEquals(['answered' => NULL, 'total' => NULL], $read($eCollectOpen), 'la collecte ouverte n\'est pas gelée');
		$this->assertFalse($readZone($eCollectOpen), 'ni marquée');

	}

	/**
	 * Le décompte que chaque ligne de la liste affiche : une collecte gelée porte le sien,
	 * arrêté le jour de sa fin, les autres se comptent sur leur périmètre.
	 *
	 * ⚠️ C'est ici que se prouve que `fillAnswers()` écrit bien sur les collectes de la
	 * collection, et non sur des copies : trois lignes qui afficheraient le même total, ou un
	 * libellé non substitué, sont ce que rend la version fautive.
	 */
	public function testFillAnswersGivesEachCollectItsOwnCount(): void {

		$eResponse = $this->seedResponse('comptagerhone', postcode: '69003');
		$this->seedPrice($eResponse, $this->today());
		$this->seedResponse('comptagedrome', postcode: '26000');

		$eStructureCommunity = $this->getStructureCommunity();

		$this->assertTrue($this->open($this->tomorrow())->ok(), 'une collecte sur tout le réseau');
		$this->assertTrue($this->open(date('Y-m-d', \Clock::shift('+10 days')), ['departments' => ['69']])->ok(), 'une autre sur un seul département');

		$eCollectFrozen = $this->seedCollect($this->yesterday(), date('Y-m-d', \Clock::shift('-10 days')));
		Collect::model()->update($eCollectFrozen, ['answered' => 7, 'total' => 9]);

		$cCollect = CollectLib::getByCommunity($eStructureCommunity);

		foreach(CollectLib::getOpens($cCollect) as $eCollectOpen) {
			CollectResponseLib::answer($eCollectOpen, $eResponse);
		}

		CollectLib::fillAnswers($eStructureCommunity, $cCollect);

		$answers = [];

		foreach($cCollect as $eCollect) {
			$answers[$eCollect['id']] = [$eCollect['answers']['answered'], $eCollect['answers']['total']];
		}

		ksort($answers);

		$this->assertEquals(
			[[1, 2], [1, 1], [7, 9]],
			array_values($answers),
			'tout le réseau, puis le seul département, puis les chiffres gelés tels quels'
		);

	}

	/**
	 * L'onglet Collectes, préparé comme `page/community.p.php` le prépare : les collectes en cours,
	 * puis l'archive. Les fermes d'une collecte, son invitation et son lien vivent sur sa page, que
	 * `renderCollectPage()` rend.
	 */
	private function renderCollects(): string {

		$eStructureCommunity = $this->getStructureCommunity();

		$cCollect = CollectLib::getByCommunity($eStructureCommunity);

		$reminders = CommunityLib::countRemindable($eStructureCommunity, $cCollect);

		CollectLib::fillAnswers($eStructureCommunity, $cCollect);

		foreach($cCollect as $eCollectRow) {
			$eCollectRow['remindable'] = $reminders[$eCollectRow['id']] ?? 0;
		}

		// Dans le même ordre que la page : les deux listes copient leurs éléments, donc se tirent
		// après le garnissage.
		$cCollectOpen = CollectLib::getOpens($cCollect);
		$cCollectClosed = CollectLib::getCloseds($cCollect);

		return new CommunityUi()->getMembers($eStructureCommunity, $cCollectOpen, $cCollectClosed);

	}

	/**
	 * La collecte préparée comme sa route la prépare
	 * (`/groupe/{id}/releves-de-prix/collecte/{collect}`) : ce qui décrit la collecte se pose sur
	 * elle, et seules les trois populations, qui ne lui appartiennent pas, sont rendues à part.
	 */
	private function prepareCollectPage(Collect $eCollect): array {

		$eStructureCommunity = $this->getStructureCommunity();

		$eCollect['remindable'] = CommunityLib::countRemindable($eStructureCommunity, new \Collection([$eCollect['id'] => $eCollect]))[$eCollect['id']] ?? 0;

		$cMember = CommunityLib::getMembers($eStructureCommunity);
		$cResponse = ResponseLib::getByCommunity($eStructureCommunity);
		$cInvitationPending = InvitationLib::getPendingByCommunity($eStructureCommunity, $cResponse);

		$eCollect['respondentsTotal'] = $cMember->count() + $cResponse->count() + $cInvitationPending->count();

		CollectLib::fillAnswers($eStructureCommunity, new \Collection([$eCollect['id'] => $eCollect]));

		[$cMember, $cResponse, $cInvitationPending] = CollectLib::applyScope($eCollect, $cMember, $cResponse, $cInvitationPending, \structure\AffiliationLib::getByCommunity($eStructureCommunity));

		CollectLib::addAnswers($eCollect, $cMember, $cResponse);

		$eCollect['counts'] = CommunityLib::getRespondentCounts($eStructureCommunity, $eCollect, $cMember, $cResponse, $cInvitationPending);
		$cInvitationPending = $cInvitationPending->find(fn(Invitation $eInvitation) => $eInvitation['sameEmailAs'] === NULL);
		$eCollect['respondentsScoped'] = $cMember->count() + $cResponse->count() + $cInvitationPending->count();
		$eCollect['messageTargets'] = CommunityLib::fillMessageTargets($cMember, $cResponse, $cInvitationPending);

		$cQuotation = CollectPriceLib::getByCollect($eCollect);

		$eCollect['report'] = CommunityLib::getReport($eStructureCommunity, $eCollect);
		$eCollect['excludeTargets'] = CommunityLib::fillExcludeTargets($eCollect, $cMember, $cResponse, $cInvitationPending);
		$eCollect['selectAnswers'] = CommunityLib::fillSelectAnswers($cMember, $cResponse, $cInvitationPending);
		CollectLib::fillPublished($eCollect);
		$eCollect['settings'] = CollectLib::getSettings($eCollect, \structure\CommunityLib::getByStructure($eStructureCommunity));
		$eCollect['aggregated'] = Reference::model()->exists();
		$eCollect['circuits'] = PdfLib::getCollectCircuits($cQuotation);
		$eCollect['cQuotationPublished'] = PdfLib::getPublished($cQuotation, NULL);

		return [$cMember, $cResponse, $cInvitationPending];

	}

	/**
	 * La page d'une collecte : `getPage()` ne reçoit que les trois populations.
	 */
	private function renderCollectPage(Collect $eCollect): string {

		$eStructureCommunity = $this->getStructureCommunity();

		[$cMember, $cResponse, $cInvitationPending] = $this->prepareCollectPage($eCollect);

		return new CollectUi()->getPage(
			$eStructureCommunity,
			\structure\CommunityLib::getByStructure($eStructureCommunity),
			$eCollect,
			$cMember,
			$cResponse,
			$cInvitationPending
		);

	}

	/**
	 * L'onglet Collectes selon ce que le réseau a ouvert : l'ouverture tant qu'aucune collecte
	 * n'existe, puis les collectes.
	 *
	 * Sans collecte, il ne reste que l'ouverture : ni invitation, ni lien du réseau, rien ne se
	 * faisant hors d'une collecte (décidé le 13/10/2026).
	 */
	public function testRespondentsRenderEachCollectState(): void {

		$this->seedPrice($this->seedResponse('rendu'), $this->today());
		$this->seedInvitation('zztest.renduinvitation@example.org');

		$h = $this->renderCollects();

		$this->assertTrue(str_contains($h, 'community:openCollect'), 'sans collecte : le bouton d\'ouverture');
		$this->assertFalse(str_contains($h, 'community:doInvite') or str_contains($h, 'community:inviteCollect'), 'sans invitation');
		$this->assertFalse(str_contains($h, 'quotation-community-link') or str_contains($h, 'data-copy-selector'), 'et sans lien à copier');

		$this->seedCollect(date('Y-m-d', \Clock::shift('-5 days')), name: 'zzTest collecte close');
		$this->assertTrue($this->open($this->tomorrow())->ok(), 'une collecte s\'ouvre après une collecte close');

		$h = $this->renderCollects();

		$this->assertFalse(str_contains($h, 'community:requestCollect'), 'ouverte, la carte n\'offre pas la demande de prix, qui se fait sur la page de la collecte (décidé le 14/10/2026)');

		// Retour du 03/10 : la liste ne dit plus à quelle collecte répond une ferme
		// invitée ou servie par le lien du réseau, ces gestes vivent sur la page de chaque collecte.
		$this->assertFalse(str_contains($h, 'community:doInvite'), 'ni d\'invitation');
		$this->assertFalse(str_contains($h, 'quotation-community-link'), 'ni de lien du réseau');

		$eCollectOpen = CollectLib::getOpens(CollectLib::getByCommunity($this->getStructureCommunity()))->first();
		CollectLib::request($this->getStructureCommunity(), $eCollectOpen);

		$h = $this->renderCollects();

		$this->assertFalse(str_contains($h, 'community:remindCollect'), 'la demande partie, la carte n\'offre pas non plus la relance');

	}

	/**
	 * La page d'une collecte selon son état : ouverte, elle invite et donne son adresse à copier ;
	 * terminée, elle n'invite plus et ne donne plus son adresse.
	 */
	public function testCollectPageFollowsTheCollectState(): void {

		$this->seedPrice($this->seedResponse('page'), $this->today());
		$this->seedInvitation('zztest.pageinvitation@example.org');

		$eCollectClosed = $this->seedCollect(date('Y-m-d', \Clock::shift('-5 days')), name: 'zzTest page close');
		$this->assertTrue($this->open($this->tomorrow())->ok(), 'une collecte ouverte et une collecte close');

		$eCollectOpen = CollectLib::getOpens(CollectLib::getByCommunity($this->getStructureCommunity()))->first();

		[$cMember, $cResponse, $cInvitationPending] = $this->prepareCollectPage($eCollectOpen);

		$this->assertEquals([0, 1, 1], [$cMember->count(), $cResponse->count(), $cInvitationPending->count()], 'deux fermes dans le périmètre : la réponse et l\'invitation');

		$h = $this->renderCollectPage($eCollectOpen);

		$this->assertTrue(str_contains($h, 'href="/quotation/community:inviteCollect?id='.$this->getStructureCommunity()['id'].'&collect='.$eCollectOpen['id'].'"'), 'ouverte : l\'invitation à cette collecte');
		$this->assertTrue(str_contains($h, 'data-copy-selector="#quotation-collect-address-'.$eCollectOpen['id'].'"'), 'et l\'adresse de la collecte à copier');
		$this->assertEquals(1, substr_count($h, 'id="quotation-collect-address-'.$eCollectOpen['id'].'">'.encode(ResponseUi::urlCollect(\structure\CommunityLib::getByStructure($this->getStructureCommunity()), $eCollectOpen)).'<'), 'une seule adresse par écran, `doCopy()` prenant la première, et c\'est celle de la collecte par son hash');
		$this->assertTrue(str_contains($h, '<a href="'.encode(ResponseUi::urlCollect(\structure\CommunityLib::getByStructure($this->getStructureCommunity()), $eCollectOpen)).'" id="quotation-collect-address-'.$eCollectOpen['id'].'">'), 'l\'adresse affichée est un lien vers elle-même');
		$this->assertFalse(str_contains($h, 'quotation-community-link'), 'et jamais le lien du réseau, qui ne dit pas à quelle collecte répondre');

		CollectLib::freeze();

		$h = $this->renderCollectPage($eCollectClosed);

		$this->assertFalse(str_contains($h, 'community:inviteCollect'), 'une collecte terminée n\'invite plus personne');
		$this->assertFalse(str_contains($h, 'quotation-collect-address-'), 'et ne donne plus son adresse');

	}

	/**
	 * La page d'une collecte, côté gérant, est une fiche ouverte depuis les Collectes, et le retour
	 * de la bande y ramène (arbitrage du 04/10, voie 2). La vue est jouée
	 * elle-même, et non `getPage()`.
	 */
	public function testCollectPageCarriesOnlyItsOwnTabs(): void {

		$this->seedPrice($this->seedResponse('onglets'), $this->today());
		$this->assertTrue($this->open($this->tomorrow())->ok(), 'une collecte ouverte');

		$eStructureCommunity = $this->getStructureCommunity();
		$eCollect = CollectLib::getOpens(CollectLib::getByCommunity($eStructureCommunity))->first();

		$h = $this->renderCollectView($eCollect);

		$this->assertTrue(str_contains($h, 'href="'.CommunityUi::url($eStructureCommunity).'"'), 'le retour mène aux Collectes');
		$this->assertEquals(CommunityUi::urlTab($eStructureCommunity, 'respondents'), CommunityUi::url($eStructureCommunity), 'qui sont le premier onglet des relevés');

	}

	/**
	 * La vue de la collecte, chargée comme `ViewAction::run()` la charge, par `require_once`.
	 */
	private function renderCollectView(Collect $eCollect): string {

		require_once __DIR__.'/../view/community.v.php';

		$eStructureCommunity = $this->getStructureCommunity();

		[$cMember, $cResponse, $cInvitationPending] = $this->prepareCollectPage($eCollect);

		$data = new \stdClass();
		$data->eStructure = $eStructureCommunity;
		$data->eCommunity = \structure\CommunityLib::getByStructure($eStructureCommunity);
		$data->eCollect = $eCollect;
		$data->manage = TRUE;
		$data->reading = 'collect';
		$data->regions = FALSE;
		$data->cMember = $cMember;
		$data->cResponse = $cResponse;
		$data->cInvitationPending = $cInvitationPending;

		$view = \View::get('/groupe/{id}/releves-de-prix/collecte/{collect}', new \ViewAction());
		$template = new \ReflectionClass(\CommunityTemplate::class)->newInstanceWithoutConstructor();

		ob_start();

		try {
			new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);
		} finally {
			$h = ob_get_clean();
		}

		// La tête de la fiche et ses onglets ne sont pas écrits par la vue : elle les pose sur le
		// gabarit, qui les rend dans la bande de l'écran.
		return $template->mainTitle.$template->mainTabs.$h;

	}

	/**
	 * Le compteur du titre des fermes compte le périmètre de la collecte élue, et non tout le réseau.
	 *
	 * Les deux nombres se calculent sur les mêmes trois populations, avant et après `applyScope()` :
	 * le décor doit donc les rendre différents, sinon le compteur peut montrer l'un pour l'autre
	 * sans qu'aucune assertion ne le voie.
	 */
	public function testRespondentsCountTheScopeAndNotTheNetwork(): void {

		$this->seedResponse('compteur rhone', postcode: '69003');
		$this->seedResponse('compteur ain', postcode: '01000');

		$this->assertTrue($this->open($this->tomorrow(), ['departments' => ['69']])->ok(), 'une collecte bornée au Rhône');

		$eStructureCommunity = $this->getStructureCommunity();

		$cMember = CommunityLib::getMembers($eStructureCommunity);
		$cResponse = ResponseLib::getByCommunity($eStructureCommunity);
		$cInvitationPending = InvitationLib::getPendingByCommunity($eStructureCommunity, $cResponse);

		$respondentsTotal = $cMember->count() + $cResponse->count() + $cInvitationPending->count();

		$eCollect = CollectLib::getOpens(CollectLib::getByCommunity($eStructureCommunity))->first() ?? new Collect();

		[$cMemberScope, $cResponseScope, $cInvitationScope] = CollectLib::applyScope($eCollect, $cMember, $cResponse, $cInvitationPending);

		$respondentsScoped = $cMemberScope->count() + $cResponseScope->count() + $cInvitationScope->count();

		if($this->assertTrue($respondentsScoped < $respondentsTotal, 'le décor : le périmètre du Rhône écarte au moins une des trois populations, '.$respondentsScoped.' sur '.$respondentsTotal) === FALSE) {
			return;
		}

		$this->prepareCollectPage($eCollect);

		$this->assertEquals($respondentsScoped, $eCollect['respondentsScoped'], 'le compteur du titre des fermes est celui du périmètre, et non le '.$respondentsTotal.' de tout le réseau');

	}

	/**
	 * Les collectes en deux zones : une carte par collecte en cours, qui mène à sa page, et un
	 * rang par collecte terminée, qui y mène aussi et se reprend.
	 *
	 * Les deux zones se rendent par deux méthodes et le test les éprouve séparément, pour qu'un
	 * geste rendu dans la mauvaise ne puisse pas passer pour rendu.
	 */
	/**
	 * Décidé le 14/10/2026 : « si / 0 on affiche pas 0 / 0 ». Une collecte qui n'attend aucune
	 * ferme ne porte de décompte ni dans la fiche de sa page, ni sur sa carte, ni dans la colonne Réponses.
	 */
	public function testNoCountOverZero(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		$this->assertTrue($this->open($this->tomorrow(), ['departments' => ['2A']])->ok(), 'une collecte ouverte sur un département sans ferme');

		$this->seedCollect($this->yesterday(), name: 'zzTest collecte terminée');

		$cCollect = CollectLib::getByCommunity($eStructureCommunity);
		CollectLib::fillAnswers($eStructureCommunity, $cCollect);

		foreach($cCollect as $eCollect) {
			$eCollect['answers'] = ['answered' => 0, 'automatic' => 0, 'total' => 0];
		}

		$cCollectOpen = CollectLib::getOpens($cCollect);
		$eCollectOpen = $cCollectOpen->first();

		// La fiche qui ouvre la page lit le décompte que la page pose sur la collecte.
		$eCollectOpen['counts'] = ['answered' => 0, 'automatic' => 0, 'total' => 2, 'requests' => 0];
		$hAwaited = new CollectUi()->getFactsRecord($eStructureCommunity, $eCollectOpen, TRUE);

		$eCollectOpen['counts'] = ['answered' => 0, 'automatic' => 0, 'total' => 0, 'requests' => 0];

		$this->assertDiffer(
			$hAwaited,
			new CollectUi()->getFactsRecord($eStructureCommunity, $eCollectOpen, TRUE),
			'la fiche ne porte son décompte que lorsqu\'une ferme est attendue'
		);

		$cCollectClosed = CollectLib::getCloseds($cCollect);

		$hOpen = new CollectUi()->getOpen($eStructureCommunity, $cCollectOpen, TRUE);
		$hClosed = new CollectUi()->getClosed($eStructureCommunity, $cCollectClosed, TRUE);

		$eCollectOpen['answers'] = ['answered' => 0, 'automatic' => 0, 'total' => 2];
		$cCollectClosed->first()['answers'] = ['answered' => 0, 'automatic' => 0, 'total' => 2];

		$this->assertDiffer(new CollectUi()->getOpen($eStructureCommunity, $cCollectOpen, TRUE), $hOpen, 'la carte de même');
		$this->assertDiffer(new CollectUi()->getClosed($eStructureCommunity, $cCollectClosed, TRUE), $hClosed, 'et le rang terminé');

	}

	public function testCollectsSplitOpenCardsFromClosedRows(): void {

		$this->seedResponse('liste', postcode: '69003');

		$eStructureCommunity = $this->getStructureCommunity();

		$this->assertTrue($this->open($this->tomorrow(), ['departments' => ['69']])->ok(), 'une collecte ouverte sur un département');

		$eCollectClosed = $this->seedCollect($this->yesterday(), name: 'zzTest collecte terminée');

		$cCollect = CollectLib::getByCommunity($eStructureCommunity);
		CollectLib::fillAnswers($eStructureCommunity, $cCollect);

		foreach($cCollect as $eCollect) {
			$eCollect['remindable'] = 0;
		}

		$cCollectOpen = CollectLib::getOpens($cCollect);
		$cCollectClosed = CollectLib::getCloseds($cCollect);

		$this->assertEquals([1, 1], [$cCollectOpen->count(), $cCollectClosed->count()], 'une de chaque');

		$h = new CollectUi()->getOpen($eStructureCommunity, $cCollectOpen, TRUE);

		$eCollectOpen = $cCollectOpen->first();

		$this->assertTrue(str_contains($h, 'href="'.CollectUi::url($eStructureCommunity, $eCollectOpen).'"'), 'la collecte en cours mène à sa page');
		$this->assertEquals([0, 1], [$eCollectOpen['answers']['answered'], $eCollectOpen['answers']['total']], 'et son décompte compte la ferme de son département');

		$h = new CollectUi()->getClosed($eStructureCommunity, $cCollectClosed, TRUE);

		$this->assertFalse(str_contains($h, 'community:closeCollect'), 'une collecte terminée ne se termine pas deux fois');
		$this->assertTrue(str_contains($h, 'href="'.CollectUi::url($eStructureCommunity, $eCollectClosed).'"'), 'le rang d\'une collecte terminée ouvre la même page que la carte');
		$this->assertTrue(str_contains($h, 'from='.$eCollectClosed['id']), 'la reprise passe l\'identifiant de la collecte reprise au panneau d\'ouverture');

	}

	/**
	 * Sur la page d'une collecte, la relance n'est une porte que lorsqu'elle a quelqu'un à
	 * relancer, et la demande de prix cesse d'en être une dès qu'elle est partie.
	 */
	public function testPageDoorsFollowTheCollectState(): void {

		$this->seedResponse('portes', postcode: '69003');

		$eStructureCommunity = $this->getStructureCommunity();

		$this->assertTrue($this->open($this->tomorrow())->ok(), 'une collecte ouverte');

		$cCollect = CollectLib::getByCommunity($eStructureCommunity);
		CollectLib::fillAnswers($eStructureCommunity, $cCollect);

		$cCollectOpen = CollectLib::getOpens($cCollect);

		$eCollect = $cCollectOpen->first();
		$eCollect['remindable'] = 0;
		$eCollect['counts'] = ['requests' => 1];

		$h = implode('', new CollectUi()->getPageDoors($eStructureCommunity, $eCollect));

		$this->assertTrue(str_contains($h, 'community:requestCollect'), 'avant l\'envoi : la demande est une porte');
		$this->assertFalse(str_contains($h, 'community:remindCollect'), 'et la relance n\'en est pas une');
		$this->assertTrue(str_contains($h, 'community:closeCollect?id='.$eStructureCommunity['id'].'&collect='.$eCollect['id'].'"'), 'terminer est à côté de la demande');

		// Décidé le 14/10/2026 : « pas d'envoi de mail si pas de ferme ».
		$eCollect['counts'] = ['requests' => 0];

		$h = implode('', new CollectUi()->getPageDoors($eStructureCommunity, $eCollect));

		$this->assertFalse(str_contains($h, 'community:requestCollect'), 'sans destinataire, la demande n\'est pas une porte');
		$this->assertTrue(str_contains($h, 'community:closeCollect?id='.$eStructureCommunity['id'].'&collect='.$eCollect['id'].'"'), 'et terminer reste');

		// La demande passe par le Lib et non par la route, le test éprouvant le rendu des portes et
		// non le droit d'écrire.
		CollectLib::request($eStructureCommunity, $eCollect);

		$cCollect = CollectLib::getByCommunity($eStructureCommunity);
		CollectLib::fillAnswers($eStructureCommunity, $cCollect);

		$cCollectOpen = CollectLib::getOpens($cCollect);

		$eCollect = $cCollectOpen->first();
		$eCollect['remindable'] = 3;
		$eCollect['counts'] = ['requests' => 1];

		$h = implode('', new CollectUi()->getPageDoors($eStructureCommunity, $eCollect));

		$this->assertFalse(str_contains($h, 'community:requestCollect'), 'après l\'envoi : la demande n\'est plus une porte');
		$this->assertTrue(str_contains($h, 'community:remindCollect'), 'la relance en devient une');

	}

	/**
	 * Un réseau entre deux collectes : la zone des collectes en cours appelle le geste plutôt que de
	 * constater l'absence.
	 */
	public function testOpenZoneCallsTheGestureWhenNoCollectIsOpen(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		$h = new CollectUi()->getOpen($eStructureCommunity, new \Collection(), TRUE);

		$this->assertTrue(str_contains($h, 'community:openCollect'), 'le geste d\'ouverture');

	}

	/**
	 * Le tunnel écrit maintenant des lignes `Submission`, et la question « être relancée » ne
	 * change pas pour autant : elle est gardée par `hasQuotation`, que le tunnel posait déjà
	 * (`ContributeLib::createForSignUp()`), et le formulaire ne lit pas le journal.
	 *
	 * ⚠️ `createForSignUp()` n'est pas joué : il crée une structure, dont la base
	 * `structure_<id>` valide la transaction. Le test joue ce que le tunnel écrit, drapeau et
	 * lignes, sur une ferme qui n'existe pas, dont seule la configuration est écrite ici : le
	 * formulaire lit la TVA sur elle.
	 */
	public function testTunnelKeepsTheAlertQuestion(): void {

		$eStructure = new \structure\Structure([
			'id' => self::STRUCTURE + 20,
			'name' => 'zzTest ferme du tunnel',
			'type' => \structure\Structure::PRODUCER,
			'legalCountry' => new \user\Country(['id' => \user\UserSetting::FR]),
		]);

		\structure\ConfigurationLib::createForStructure($eStructure);

		$cQuotation = SuggestionLib::getByStructure($eStructure);

		if($cQuotation->empty()) {
			$this->assertFail('aucune cotation générale n\'est proposée à une ferme, le formulaire rendrait un état vide');
			return;
		}

		$eConfiguration = SuggestionLib::getConfiguration($eStructure);

		$render = function(bool $hasQuotation) use($eStructure, $cQuotation, $eConfiguration): string {

			$eStructure->conf(\structure\Feature::class)['hasQuotation'] = $hasQuotation;

			// Chaque rendu tire ses identifiants de champ : ils sont neutralisés pour comparer deux rendus.
			return preg_replace('/field-[0-9a-f]{13}/', 'field-X', new SuggestionUi()->getForm($eStructure, $cQuotation, clone $eConfiguration));

		};

		$this->assertTrue(str_contains($render(FALSE), 'name="quotationAlert"'), 'le témoin : sans hasQuotation, la question est posée');

		$before = $render(TRUE);

		SubmissionLib::contribute($eStructure, new \Collection([
			$cQuotation->first()['id'] => new Quotation(['id' => $cQuotation->first()['id'], 'prices' => 1]),
		]), new \user\User());

		$this->assertEquals(1, Submission::model()->whereStructure($eStructure)->whereQuotation($cQuotation->first()['id'])->count(), 'le tunnel a écrit sa ligne');

		$after = $render(TRUE);

		$this->assertFalse(str_contains($before, 'name="quotationAlert"'), 'une ferme venue du tunnel ne se voit pas poser la question');
		$this->assertEquals($before, $after, 'et le formulaire est le même avant et après les lignes du tunnel');

	}

	/**
	 * Le tableur des prix d'une collecte dont le gel ne porte que le réseau : une feuille par circuit
	 * publié, une ligne par cotation qui a un prix sur ce circuit, et les extrêmes sans écrêtage à
	 * côté de la fourchette, vides sur un prix gelé avant qu'ils ne s'écrivent. C'est un document
	 * remis hors de l'écran, d'où le contrôle de ses lignes. Les zones côte à côte sont dans
	 * `CollectZone`.
	 */
	public function testSpreadsheetHasOneSheetPerCircuit(): void {

		$quotation = fn(int $id, string $name, ?array $private, ?array $pro) => new Quotation([
			'id' => $id,
			'name' => $name,
			'unit' => new \product\Unit(['singular' => 'kg']),
			'resultPrivate' => $private,
			'resultPro' => $pro,
		]);

		$cQuotation = new \Collection([
			self::QUOTATION => $quotation(self::QUOTATION, 'zzTest laitue', ['n' => 5, 'price' => 3.4, 'min' => 2.8, 'max' => 4.2, 'lowest' => 1.5, 'highest' => 9.0], ['n' => 4, 'price' => 3.72, 'min' => 2.4, 'max' => 5.1, 'lowest' => NULL, 'highest' => NULL]),
			self::QUOTATION + 1 => $quotation(self::QUOTATION + 1, 'zzTest concombre', ['n' => 6, 'price' => 2.0, 'min' => 1.8, 'max' => 2.2, 'lowest' => 1.8, 'highest' => 2.2], NULL),
		]);

		$eStructureCommunity = new \structure\Structure(['id' => self::COMMUNITY]);

		$sheet = fn(?string $type) => [
			'cQuotation' => PdfLib::getPublished($cQuotation, $type),
			'zones' => [['area' => (string)self::COMMUNITY, 'cQuotation' => PdfLib::getPublished($cQuotation, $type)]],
		];

		$sheets = new CollectUi()->getXlsx($eStructureCommunity, [
			Reference::PRIVATE => $sheet(Reference::PRIVATE),
			Reference::PRO => $sheet(Reference::PRO),
		]);

		$this->assertEquals(2, count($sheets), 'une feuille par circuit');

		[$private, $pro] = array_values($sheets);

		$this->assertEquals(4, count($private['rows']), 'la vente directe porte ses deux cotations sous le nom de la zone et ceux des colonnes');
		$this->assertEquals(['zzTest laitue', 'kg', 3.4, 2.8, 4.2, 1.5, 9.0, 5], $private['rows'][2], 'la fourchette puis les extrêmes sans écrêtage');
		$this->assertEquals(3, count($pro['rows']), 'la vente en magasin ne porte que la cotation qui y a un prix');
		$this->assertEquals([NULL, NULL], array_slice($pro['rows'][2], 5, 2), 'des extrêmes jamais écrits laissent leurs cellules vides');

	}

	/**
	 * L'en-tête d'une collecte terminée à la main.
	 *
	 * La pastille date la clôture réelle et non l'échéance prévue, parce que c'est ce jour-là que
	 * les prix de la collecte se lisent (`Collect::getValuationDate()`) : dater sur `endsAt`
	 * annoncerait une date à venir au-dessus de prix d'avant-hier. L'en-tête ne porte pas l'adresse
	 * de la collecte, `doCopy()` prenant la première de l'écran : celle de la page est sur sa fiche,
	 * suivie du bouton qui la copie.
	 */
	public function testClosedCollectIsDatedOnItsClosure(): void {

		$eStructureCommunity = $this->getStructureCommunity();

		$eCollect = new Collect([
			'id' => self::COMMUNITY + 71,
			'name' => 'zzTest collecte au nom assez long pour envelopper',
			'hash' => 'zzzzz',
			'endsAt' => $this->tomorrow(),
			'createdAt' => $this->yesterday().' 08:00:00',
			'closedAt' => $this->yesterday().' 18:30:00',
			'answers' => ['answered' => 3, 'total' => 8],
			'report' => ['remaining' => 0, 'sent' => 0, 'sentAt' => NULL],
			'reportedAt' => NULL,
			'published' => FALSE,
			'departments' => [],
			'cSection' => new \Collection(),
			'cSector' => new \Collection(),
		]);

		$this->assertEquals($this->yesterday(), $eCollect->getValuationDate(), 'la pastille date la clôture réelle, et jamais l\'échéance, que la clôture a devancée');

		$h = new CollectUi()->getPageTitle($eStructureCommunity, $eCollect);

		$this->assertFalse(str_contains($h, 'quotation-collect-address-'), 'sans l\'adresse de la collecte : celle de la page est sur sa fiche, suivie du bouton qui la copie');

	}

	/**
	 * Une collecte terminée attend son calcul avec ou sans réponse : le gel lit tout prix valide, le
	 * décompte ne dit pas ce qu'il trouvera.
	 */
	public function testPendingPricesDoNotNeedAnAnswer(): void {

		$eStructureCommunity = $this->getStructureCommunity();
		$eCommunity = \structure\CommunityLib::getByStructure($eStructureCommunity);

		$render = fn(array $counts) => new CollectUi()->getPrices(
			$eStructureCommunity, $eCommunity,
			new Collect([
				'id' => self::COMMUNITY + 72,
				'endsAt' => $this->yesterday(),
				'closedAt' => NULL,
				'answered' => NULL,
				'minimum' => NULL,
				'answers' => $counts,
				'aggregated' => TRUE,
				'cQuotationPublished' => new \Collection(),
				'circuits' => [],
			])
		);

		$this->assertEquals($render(['answered' => 0, 'total' => 36]), $render(['answered' => 4, 'total' => 36]), 'avec ou sans réponse, la collecte terminée rend la même attente');

	}

	/**
	 * La période d'une collecte, et le millésime qu'elle tait.
	 *
	 * Deux bornes égales ne décrivent pas une durée : un réseau qui ouvre et clôt le même jour
	 * lirait « Du 03/10 au 03/10 » et chercherait d'abord la panne. Et le millésime ne s'écrit
	 * que lorsqu'il distingue quelque chose, c'est-à-dire quand la collecte franchit le
	 * 31 décembre.
	 */
	public function testCollectPeriodReadsAsOneLine(): void {

		$build = fn(string $createdAt, string $endsAt, ?string $closedAt) => new Collect([
			'id' => self::COMMUNITY + 73,
			'createdAt' => $createdAt,
			'endsAt' => $endsAt,
			'closedAt' => $closedAt,
		]);

		$day = fn(string $date) => \util\DateUi::numeric($date, \util\DateUi::DAY_MONTH);
		$full = fn(string $date) => \util\DateUi::numeric($date, \util\DateUi::DATE);

		$eCollectOpen = $build('2026-10-01 09:00:00', '2026-11-30', NULL);
		$eCollectSameDay = $build('2026-10-03 08:00:00', '2026-10-23', '2026-10-03 19:00:00');
		$eCollectNewYear = $build('2025-12-15 09:00:00', '2026-01-31', NULL);

		$this->assertEquals(
			s("Du {from} au {to}", ['from' => $day('2026-10-01'), 'to' => $day('2026-11-30')]),
			CollectUi::getName($eCollectOpen),
			'deux bornes distinctes décrivent une période'
		);

		$this->assertEquals(
			s("Le {from}", ['from' => $day('2026-10-03')]),
			CollectUi::getName($eCollectSameDay),
			'ouverte et close le même jour, la période est ce jour, et sa fin est la clôture et non l\'échéance'
		);

		$this->assertEquals(
			s("Collecte du {from}", ['from' => $day('2026-10-03')]),
			CollectUi::getLabel($eCollectSameDay),
			'le titre long tient le même jour unique'
		);

		$this->assertEquals(
			s("Du {from} au {to}", ['from' => $full('2025-12-15'), 'to' => $full('2026-01-31')]),
			CollectUi::getName($eCollectNewYear),
			'une collecte qui franchit le 31 décembre écrit ses deux millésimes'
		);

		$this->assertEquals(
			$full('2025-12-20'),
			CollectUi::getDateLabel($eCollectNewYear, '2025-12-20'),
			'et toute date lue dans son plan prend le même format, sinon la page mélange les deux'
		);

		$this->assertEquals(
			$day('2026-10-15'),
			CollectUi::getDateLabel($eCollectOpen, '2026-10-15'),
			'quand la collecte tient dans une année, le millésime ne distingue rien et se tait'
		);

	}

}
?>
