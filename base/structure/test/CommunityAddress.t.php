<?php
namespace structure;

/**
 * L'adresse d'un groupe, `structure\Community.fqn`, et ses anciennes adresses, `structure\CommunityRedirect`.
 *
 * Ce qui s'y prouve :
 * 1. `build()` abaisse la casse et refuse ce qui n'est pas une adresse, ce qui est réservé au domaine des
 *    réseaux, et ce qu'un autre groupe porte ou a porté ; chaque refus a son message ;
 * 2. `getFreeFqn()` rend une adresse que `build()` accepte, jusque dans les cas limites : nom réservé, nom
 *    sans lettre, nom trop long, valeur tronquée déjà prise, suffixe déjà pris ;
 * 3. une modification laisse derrière elle une redirection, et un retour à une ancienne adresse reprend
 *    la sienne ; une course perdue sur l'index unique annule toute l'écriture, nom compris ;
 * 4. `getByAddress()` trouve un groupe par son adresse actuelle ou ancienne, et rien pour le reste ;
 * 5. le formulaire Administratif enregistre nom et adresse ensemble sur un réseau, n'enregistre rien
 *    quand l'adresse est refusée, et ignore l'adresse postée pour un groupe de formation ou une ferme.
 *
 * Décor :
 * - les points 1 à 4 écrivent des lignes `Community` à des identifiants de structure fictifs, dans la
 *   transaction de la méthode : l'adresse ne lit rien d'autre de la structure que son id et son nom ;
 * - le point 5 et la course perdue passent par la vraie structure, que la page charge : un réseau, un
 *   second réseau, un groupe de formation et une ferme, semés dans `init()` hors transaction et
 *   retrouvés par leur nom, administrés par un utilisateur fictif en example.org. `StructureLib::create()`
 *   émet un `CREATE DATABASE`, qui validerait la transaction d'une méthode.
 *
 * Lancement : dev/test package=structure file=CommunityAddress
 */
class CommunityAddressTest extends \Test {

	/**
	 * Les identifiants de structure des points 1 à 4, au-dessus de ce que le compteur de `structure` peut
	 * atteindre (colonne `int unsigned`, plafond 4 294 967 295), comme `amap\BureauTest::STRUCTURE_FICTITIOUS`.
	 * Une plage juste au-dessus des ids réels finit rattrapée : 999801 l'a été le 16/09, par une structure
	 * créée à la main, et l'insertion de `Community` y levait sur l'unicité de `structure`.
	 */
	const STRUCTURE_FIRST = 4000000000;

	const EMAIL_OWNER = 'zztest.adresse@example.org';

	const NAME_NETWORK = 'zzTest adresse réseau';
	const NAME_NETWORK_OTHER = 'zzTest adresse réseau voisin';
	const NAME_EDUCATION = 'zzTest adresse formation';
	const NAME_PRODUCER = 'zzTest adresse ferme';

	private \user\User $eUserInitial;
	private \user\User $eUserOwner;

	/** @var array<string, Structure> Les structures semées, par nom */
	private array $seeded = [];

	/** La raison du refus, quand le semis n'a pas pu aller au bout. */
	private ?string $seedFailure = NULL;

	public function init(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->eUserOwner = new \user\User();

		// Une exception qui sort de init() interrompt le fichier sans bilan : le refus se garde et
		// chaque méthode qui a besoin du décor le rend en échec nommé.
		try {
			$this->seed();
		} catch(\Throwable $e) {
			$this->seedFailure = $e->getMessage().' ('.$e->getFile().':'.$e->getLine().')';
		}

		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	public function finalize(): void {
		\user\ConnectionLib::setOnline($this->eUserInitial);
	}

	public function setUp(): void {

		Community::model()->beginTransaction();

		$this->forgetMemoization();

	}

	public function tearDown(): void {

		// Une course perdue a déjà tout annulé : `rollBack()` vide la pile entière, sans point de reprise.
		if(Community::model()->pdo()->inTransaction()) {
			Community::model()->rollBack();
		}

		$this->forgetMemoization();

		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	/**
	 * `Structure::community()` et les rôles du membre connecté se mémoïsent dans le processus : une adresse
	 * écrite puis annulée resterait lue telle qu'elle a été écrite. Chaque statique reprend sa valeur de
	 * départ, comme dans `CommunityFixtureTest::forgetMemoized()`.
	 */
	private function forgetMemoization(): void {

		foreach([Structure::class, ConfigurationLib::class, FeatureLib::class, MemberLib::class] as $class) {

			foreach(new \ReflectionClass($class)->getProperties(\ReflectionProperty::IS_STATIC) as $property) {

				if($property->getDeclaringClass()->getName() === $class and $property->hasDefaultValue()) {
					$property->setValue(NULL, $property->getDefaultValue());
				}

			}

		}

	}

	/**
	 * 1. `build()` : les refus, leur nom et leur message.
	 */
	public function testBuild(): void {

		$eStructure = $this->getStructureFictitious(0, 'zzTest adresse');
		$eStructureOther = $this->getStructureFictitious(1, 'zzTest adresse voisine');

		$this->insertCommunity($eStructure, 'zztest-adresse');
		$this->insertCommunity($eStructureOther, 'zztest-adresse-voisine');
		$this->insertRedirect($eStructure, 'zztest-adresse-ancienne');
		$this->insertRedirect($eStructureOther, 'zztest-adresse-voisine-ancienne');

		$this->assertEquals(['zztest-adresse-majuscules', NULL], $this->build($eStructure, 'ZZTest-Adresse-Majuscules'), 'l\'adresse est abaissée en minuscules');

		$eCommunity = CommunityLib::getByStructure($eStructure);
		$eCommunity->build(['fqn'], ['fqn' => 'zztest-adresse-neuve'], new \PropertyList('update'));
		$this->assertEquals('zztest-adresse', $eCommunity['oldFqn'], 'en modification, l\'ancienne adresse est retenue pour la redirection');

		foreach([
			'a.b' => 'format',
			'a_b' => 'check',
			'-a' => 'format',
			'' => 'check',
			str_repeat('a', \Filter::MAX_FQN_SIZE + 1) => 'check',
		] as $value => $expected) {
			$this->assertEquals('Community::fqn.'.$expected, $this->build($eStructure, (string)$value)[1], '« '.$value.' » est refusée par l\'étape '.$expected);
		}

		foreach(RESERVED_FQN as $value) {
			$this->assertEquals('Community::fqn.reserved', $this->build($eStructure, $value)[1], '« '.$value.' » est réservée au domaine des réseaux');
		}

		$this->assertEquals('Community::fqn.duplicate', $this->build($eStructure, 'zztest-adresse-voisine')[1], 'l\'adresse actuelle d\'un autre groupe est refusée');
		$this->assertEquals('Community::fqn.duplicate', $this->build($eStructure, 'zztest-adresse-voisine-ancienne')[1], 'une ancienne adresse d\'un autre groupe aussi : elle redirige encore vers lui');
		$this->assertEquals(['zztest-adresse-ancienne', NULL], $this->build($eStructure, 'zztest-adresse-ancienne'), 'sa propre ancienne adresse se reprend');
		$this->assertEquals(['zztest-adresse', NULL], $this->build($eStructure, 'zztest-adresse'), 'et son adresse actuelle se garde');

		foreach(['check', 'format', 'reserved', 'duplicate'] as $step) {
			$this->assertTrue(new AlertUi()->getError('Community::fqn.'.$step, []) !== NULL, 'le refus '.$step.' a son message');
		}

	}

	/**
	 * 2. `getFreeFqn()` : chaque adresse rendue est celle qu'on attend, et `build()` l'accepte.
	 */
	public function testFreeFqn(): void {

		$long = 'zztest'.str_repeat('a', 294);
		$longTruncated = substr($long, 0, \Filter::MAX_FQN_SIZE);

		// Le décor des cas : un groupe porte l'adresse, un autre l'a portée.
		$this->insertCommunity($this->getStructureFictitious(10, 'zzTest prise'), 'zztest-prise');
		$this->insertRedirect($this->getStructureFictitious(11, 'zzTest redirigée'), 'zztest-redirigee');
		$this->insertCommunity($this->getStructureFictitious(12, 'zzTest tronquée'), $longTruncated);
		$this->insertCommunity($this->getStructureFictitious(13, 'zzTest collision'), 'zztest-collision');
		$this->insertCommunity($this->getStructureFictitious(14, 'zzTest collision suffixée'), 'zztest-collision-'.$this->getStructureId(24));

		$cases = [
			[20, 'zzTest Adresse Libre', 'zztest-adresse-libre', 'un nom libre donne l\'adresse nue'],
			[21, 'zzTest prise', 'zztest-prise-'.$this->getStructureId(21), 'un nom pris est suffixé par l\'id de la structure'],
			[22, 'User', 'user-'.$this->getStructureId(22), 'un nom réservé aussi'],
			[23, '..', 'groupe-'.$this->getStructureId(23), 'un nom sans lettre ni chiffre donne groupe-{id}'],
			[24, 'zzTest collision', 'zztest-collision-'.$this->getStructureId(24).'-2', 'un suffixe déjà pris prend le compteur'],
			[25, 'zzTest redirigée', 'zztest-redirigee-'.$this->getStructureId(25), 'une adresse qui redirige vers un autre groupe est prise'],
			[26, 'zzTest Oustal®', 'zztest-oustal-r', 'la translittération qui rend une majuscule est abaissée'],
			[27, 'zzTest'.str_repeat('b', 294), substr('zztest'.str_repeat('b', 294), 0, \Filter::MAX_FQN_SIZE), 'un nom trop long est tronqué à la taille de la colonne'],
			[28, $long, substr($long, 0, \Filter::MAX_FQN_SIZE - strlen('-'.$this->getStructureId(28))).'-'.$this->getStructureId(28), 'une valeur tronquée déjà prise est suffixée, le suffixe entier'],
		];

		foreach($cases as [$offset, $name, $expected, $message]) {

			$eStructure = $this->getStructureFictitious($offset, $name);

			$fqn = CommunityLib::getFreeFqn($eStructure);

			$this->assertEquals($expected, $fqn, $message);
			$this->assertTrue(strlen($fqn) <= \Filter::MAX_FQN_SIZE, 'et tient dans la colonne : '.$message);
			$this->assertEquals([$fqn, NULL], $this->build($eStructure, $fqn), 'et build() l\'accepte telle quelle : '.$message);

		}

		$this->assertDiffer($longTruncated, CommunityLib::getFreeFqn($this->getStructureFictitious(28, $long)), 'la valeur tronquée prise n\'est jamais rendue');

	}

	/**
	 * 2 bis. La création d'un groupe lui donne son adresse.
	 */
	public function testCreateForStructure(): void {

		$eStructure = $this->getStructureFictitious(30, 'zzTest création');
		$eStructure['type'] = Structure::COMMUNITY;
		$eStructure['communityType'] = Structure::NETWORK;

		CommunityLib::createForStructure($eStructure);

		$this->assertEquals('zztest-creation', CommunityLib::getByStructure($eStructure)['fqn'], 'le groupe créé porte l\'adresse tirée de son nom');

	}

	/**
	 * 3. Les redirections laissées par les modifications.
	 */
	public function testUpdateLeavesRedirects(): void {

		$eStructure = $this->getStructureFictitious(40, 'zzTest x');

		$this->insertCommunity($eStructure, 'zztest-x');

		$this->updateFqn($eStructure, 'zztest-y');
		$this->assertEquals(['zztest-y', ['zztest-x']], $this->readAddresses($eStructure), 'x → y : l\'ancienne adresse redirige');

		$this->updateFqn($eStructure, 'zztest-x');
		$this->assertEquals(['zztest-x', ['zztest-y']], $this->readAddresses($eStructure), 'y → x : x est reprise et sa redirection supprimée, y redirige');

		$this->updateFqn($eStructure, 'zztest-y');
		$this->updateFqn($eStructure, 'zztest-z');
		$this->assertEquals(['zztest-z', ['zztest-x', 'zztest-y']], $this->readAddresses($eStructure), 'x → y → z : les deux anciennes adresses désignent le groupe, sans enchaînement');

		$eCommunity = CommunityLib::getByStructure($eStructure);
		$eCommunity['quotationMinimum'] = 6;
		CommunityLib::update($eCommunity, ['quotationMinimum']);
		$this->assertEquals(['zztest-z', ['zztest-x', 'zztest-y']], $this->readAddresses($eStructure), 'une modification sans adresse ne touche pas aux redirections');

		$this->assertEquals('zztest-z', CommunityLib::getByAddress('zztest-z')['fqn'], 'getByAddress() trouve l\'adresse actuelle');
		$this->assertEquals(['id' => $eStructure['id'], 'fqn' => 'zztest-z'], $this->readFound('zztest-x'), 'et une ancienne, qui rend le groupe à son adresse actuelle');
		$this->assertTrue(CommunityLib::getByAddress('zztest-inconnue')->empty(), 'rien pour une adresse inconnue');
		$this->assertTrue(CommunityLib::getByAddress('ZZTEST-Z')->empty(), 'ni pour une casse différente, que la colonne ascii_bin distingue');
		$this->assertTrue(CommunityLib::getByAddress('réseau')->empty(), 'ni pour une chaîne non ASCII, que la colonne refuserait de comparer');
		$this->assertTrue(CommunityLib::getByAddress("zztest-\xff")->empty(), 'ni pour une chaîne qui n\'est pas de l\'UTF-8');

	}

	/**
	 * 3 bis. Une course perdue sur l'index unique : aucune redirection, et le nom modifié dans la même
	 * écriture ne l'est pas non plus.
	 *
	 * Sans transaction de méthode, puisque le refus annule la pile entière : l'état se relit en base après
	 * coup. La course est jouée en passant `build()`, qui aurait refusé l'adresse du voisin plus tôt.
	 */
	public function testLostRaceWritesNothing(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		Community::model()->rollBack();

		$eStructure = $this->readStructure(self::NAME_NETWORK);
		$eStructureOther = $this->readStructure(self::NAME_NETWORK_OTHER);

		$eCommunity = CommunityLib::getByStructure($eStructure);
		$eCommunity['structure'] = $eStructure;
		$eCommunity['oldFqn'] = $eCommunity['fqn'];
		$eCommunity['fqn'] = CommunityLib::getByStructure($eStructureOther)['fqn'];

		$eStructure['name'] = self::NAME_NETWORK.' renommé';

		$fw = new \FailWatch();

		StructureLib::updateAdministrative($eStructure, ['name'], $eCommunity, ['fqn']);

		$this->assertTrue($fw->has('Community::fqn.duplicate'), 'le refus tardif est nommé comme celui de build()');
		$this->assertFalse(Community::model()->pdo()->inTransaction(), 'aucune transaction ne reste ouverte');

		$this->forgetMemoization();

		$this->assertEquals(self::NAME_NETWORK, $this->readStructure(self::NAME_NETWORK)['name'], 'le nom n\'est pas enregistré');
		$this->assertEquals($eCommunity['oldFqn'], CommunityLib::getByStructure($eStructure)['fqn'], 'l\'adresse non plus');
		$this->assertEquals([], $this->readAddresses($eStructure)[1], 'et aucune redirection n\'est écrite');

		// La méthode suivante rouvre la transaction dans setUp() ; tearDown() n'en trouve aucune ici.
		Community::model()->beginTransaction();

	}

	/**
	 * 5. Le formulaire Administratif d'un réseau.
	 */
	public function testFormNetwork(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eStructure = $this->readStructure(self::NAME_NETWORK);
		$fqn = CommunityLib::getByStructure($eStructure)['fqn'];

		$this->assertEquals(
			[\FailAction::class, 'Community::fqn.reserved'],
			$this->callUpdate($eStructure, ['name' => self::NAME_NETWORK.' renommé', 'fqn' => 'user']),
			'une adresse réservée est refusée'
		);

		$this->assertEquals(self::NAME_NETWORK, $this->readStructure(self::NAME_NETWORK)['name'], 'et le nom posté avec elle n\'est pas enregistré');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->callUpdate($eStructure, ['name' => self::NAME_NETWORK.' renommé', 'fqn' => 'ZZTest-Adresse-Reseau-Neuve']),
			'nom et adresse s\'enregistrent ensemble'
		);

		$this->forgetMemoization();

		$eStructureRenamed = Structure::model()->select(['name'])->whereId($eStructure['id'])->get();

		$this->assertEquals(self::NAME_NETWORK.' renommé', $eStructureRenamed['name'], 'le nom est enregistré');
		$this->assertEquals(['zztest-adresse-reseau-neuve', [$fqn]], $this->readAddresses($eStructure), 'l\'adresse en minuscules, et l\'ancienne redirige');

	}

	/**
	 * 5 bis. Un groupe de formation n'a pas d'adresse à régler : un POST forgé qui en porte une n'écrit
	 * que le reste. Une ferme non plus, et elle n'a pas de ligne `Community`.
	 */
	public function testFormIgnoresAddressElsewhere(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eStructure = $this->readStructure(self::NAME_EDUCATION);
		$fqn = CommunityLib::getByStructure($eStructure)['fqn'];

		$this->assertEquals([], CommunityLib::getPropertiesAdministrative($eStructure), 'le groupe de formation n\'a pas de relevés de prix, donc pas d\'adresse à régler');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->callUpdate($eStructure, ['name' => self::NAME_EDUCATION.' renommé', 'fqn' => 'zztest-adresse-forgee']),
			'le POST forgé est accepté'
		);

		$this->forgetMemoization();

		$this->assertEquals(self::NAME_EDUCATION.' renommé', Structure::model()->select(['name'])->whereId($eStructure['id'])->get()['name'], 'le nom est enregistré');
		$this->assertEquals([$fqn, []], $this->readAddresses($eStructure), 'l\'adresse ne l\'est pas');

		$eStructureProducer = $this->readStructure(self::NAME_PRODUCER);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->callUpdate($eStructureProducer, ['name' => self::NAME_PRODUCER.' renommée', 'fqn' => 'zztest-adresse-forgee']),
			'une ferme enregistre ses informations comme avant'
		);

		$this->forgetMemoization();

		$this->assertEquals(self::NAME_PRODUCER.' renommée', Structure::model()->select(['name'])->whereId($eStructureProducer['id'])->get()['name'], 'son nom est enregistré');
		$this->assertTrue(CommunityLib::getByStructure($eStructureProducer)->empty(), 'et aucune ligne Community ne lui est créée');
		$this->assertTrue(CommunityLib::getByAddress('zztest-adresse-forgee')->empty(), 'l\'adresse forgée n\'existe nulle part');

	}

	/**
	 * 6. Les routes du domaine des réseaux, jouées comme `HttpRoute` les résout après la réécriture du vhost.
	 *
	 * Ici et non dans `quotation/test/Response.t.php` : la page charge la structure du groupe, et le
	 * groupe de Response est fictif. La page d'un réseau répond à son adresse actuelle ; une ancienne
	 * adresse, ou l'ancienne route par id sur `www`, redirige en 301 vers l'adresse reconstruite, jeton et
	 * requête gardés ; un POST sur une ancienne adresse est traité sur le groupe, sans redirection. La racine
	 * d'un réseau redirige en 302.
	 */
	public function testRoutes(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eStructure = $this->readStructure(self::NAME_NETWORK);
		$old = CommunityLib::getByStructure($eStructure)['fqn'];

		$this->setQuotation($eStructure, TRUE);
		$this->updateFqn($eStructure, 'zztest-adresse-reseau-routes');

		$eCommunity = CommunityLib::getByStructure($eStructure);
		$new = $eCommunity['fqn'];

		$eResponse = new \quotation\Response([
			'community' => $eStructure,
			'name' => 'zzTest adresse réponse',
			'email' => 'zztest.adresse.reponse@example.org',
			'legalPostcode' => '69003',
			'organic' => \quotation\Response::YES,
		]);

		\quotation\ResponseLib::create($eResponse);

		$eInvitation = new \quotation\Invitation([
			'community' => $eStructure,
			'email' => 'zztest.adresse.invitation@example.org',
		]);

		\quotation\InvitationLib::create($eInvitation);

		$this->assertEquals([\ViewAction::class, NULL], $this->callRoute('GET', 'reseau/'.$new.'/releves-de-prix'), 'la page du réseau répond à son adresse');
		$this->assertEquals([\ViewAction::class, NULL], $this->callRoute('GET', 'reseau/'.$new.'/releves-de-prix/reponse/'.$eResponse['token']), 'avec le lien de retour d\'une réponse');
		$this->assertEquals([\ViewAction::class, NULL], $this->callRoute('GET', 'reseau/'.$new.'/releves-de-prix/invitation/'.$eInvitation['token']), 'et avec un lien d\'invitation');
		$this->assertEquals([\ViewAction::class, '/error:404'], $this->callRoute('GET', 'reseau/zztest-adresse-inconnue/releves-de-prix'), 'une adresse inconnue rend la 404');

		$this->assertEquals(
			[\PermanentRedirectAction::class, \quotation\ResponseUi::urlInvitation($eCommunity, $eInvitation['token']).'?step=structure&origin=structure'],
			$this->callRoute('GET', 'reseau/'.$old.'/releves-de-prix/invitation/'.$eInvitation['token'], ['step' => 'structure', 'origin' => 'structure']),
			'une ancienne adresse redirige en 301 vers l\'actuelle, jeton et requête gardés, sans les paramètres de route'
		);

		$this->assertEquals(
			[\PermanentRedirectAction::class, \quotation\ResponseUi::urlResponse($eCommunity, $eResponse['token']).'?step=done'],
			$this->callRoute('GET', 'releves-de-prix/reseau/'.$eStructure['id'].'/reponse/'.$eResponse['token'], ['step' => 'done']),
			'l\'ancienne route par id aussi'
		);

		$this->assertEquals(
			[\PermanentRedirectAction::class, \quotation\ResponseUi::urlCommunity($eCommunity)],
			$this->callRoute('GET', 'releves-de-prix/reseau/'.$eStructure['id']),
			'et le lien ouvert par id, sans requête'
		);

		$this->assertEquals(
			[\RedirectAction::class, \quotation\ResponseUi::urlStep($eCommunity, '', '', 'prices', new \quotation\Collect())],
			$this->callRoute('POST', 'reseau/'.$old.'/releves-de-prix:doStructure'),
			'un POST sur une ancienne adresse est traité sur le groupe : sans prix en attente, retour à l\'adresse actuelle du réseau, qui n\'a pas de collecte ouverte'
		);

		$this->assertEquals(
			[\FailAction::class, 'Collect::closed'],
			$this->callRoute('POST', 'reseau/'.$old.'/releves-de-prix:doPrices'),
			'doPrices sur une ancienne adresse retrouve le groupe : l\'envoi est refusé faute de collecte ouverte, comme à l\'adresse actuelle'
		);
		$this->assertEquals([\ViewAction::class, '/error:404'], $this->callRoute('POST', 'reseau/zztest-adresse-inconnue/releves-de-prix:doPrices'), 'et doPrices sur une adresse inconnue rend la 404');

		// En 302 et non en 301, que le navigateur garderait en cache : la racine deviendra la page du réseau.
		$this->assertEquals([\TemporaryRedirectAction::class, \quotation\ResponseUi::urlCommunity($eCommunity)], $this->callRoute('GET', 'reseau/'.$new), 'la racine du réseau mène à ses relevés de prix, en 302');
		$this->assertEquals([\TemporaryRedirectAction::class, \quotation\ResponseUi::urlCommunity($eCommunity)], $this->callRoute('GET', 'reseau/'.$old), 'depuis une ancienne adresse aussi');
		$this->assertEquals([\TemporaryRedirectAction::class, \Lime::getUrl()], $this->callRoute('GET', 'reseau/'), 'et le domaine seul mène à l\'accueil du site');
		$this->assertEquals([\ViewAction::class, '/error:404'], $this->callRoute('GET', 'reseau/zztest-adresse-inconnue'), 'une racine inconnue rend la 404');

		$this->setQuotation($eStructure, FALSE);

		$this->assertEquals([\ViewAction::class, '/error:404'], $this->callRoute('GET', 'reseau/'.$new.'/releves-de-prix'), 'relevés éteints, la page rend la 404');
		$this->assertEquals([\ViewAction::class, '/error:404'], $this->callRoute('GET', 'reseau/'.$new), 'et la racine du réseau aussi');
		$this->assertEquals([\ViewAction::class, '/error:404'], $this->callRoute('GET', 'releves-de-prix/reseau/'.$eStructure['id']), 'et l\'ancienne route par id');

	}

	/**
	 * 7. Le domaine des réseaux suit l'adresse du site posée après le chargement du package.
	 *
	 * Le package est déjà chargé quand ce test tourne : une adresse posée ensuite par `Lime::setUrls()` est
	 * le cas de la production, où le secret charge le package avant `main/Lime.s.php`. Un domaine figé au
	 * chargement y rendait `https://reseau./<adresse>` dans le lien copié d'une collecte.
	 */
	public function testDomainFollowsSiteUrl(): void {

		$url = \Lime::getUrl();

		$eCommunity = new Community(['fqn' => 'zztest-adresse-domaine']);
		$eCollect = new \quotation\Collect(['hash' => 'zzhash']);

		try {

			\Lime::setUrls([LIME_ENV => 'https://www.example.org']);

			$this->assertEquals('reseau.example.org', StructureSetting::communityDomain(), 'le domaine se dérive de l\'adresse posée après le chargement');
			$this->assertEquals('reseau.example.org', CommunityUi::domain(FALSE), 'et l\'adresse affichée sans protocole aussi');
			$this->assertTrue(str_ends_with(\quotation\ResponseUi::urlCollect($eCommunity, $eCollect), '://reseau.example.org/zztest-adresse-domaine/releves-de-prix/zzhash'), 'le lien copié d\'une collecte porte le domaine');

		} finally {
			\Lime::setUrls([LIME_ENV => $url]);
		}

		$this->assertEquals($url, \Lime::getUrl(), 'l\'adresse du site est rendue à la fin du test');

	}

	private function setQuotation(Structure $eStructure, bool $on): void {

		$eFeature = FeatureLib::readByStructure($eStructure);
		$eFeature['hasQuotation'] = $on;

		FeatureLib::update($eFeature, ['hasQuotation']);

		$this->forgetMemoization();

	}

	/**
	 * Une route jouée comme `HttpRoute` la résout, forme de `shop\ShopFqnTest::runSellingShopRoute()`. Rend
	 * la classe de l'action levée, et la vue pour une `ViewAction`, l'adresse pour une redirection ou le premier
	 * refus pour une `FailAction`.
	 *
	 * @return array{0: class-string, 1: ?string}
	 */
	private function callRoute(string $method, string $path, array $get = []): array {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$get, [], $get];

		try {
			\Page::execute(\Route::getCompatiblePages($path), new \stdClass());
			return ['aucune action', NULL];
		} catch(\ViewAction $action) {
			return [\ViewAction::class, new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action)];
		} catch(\RedirectAction | \PermanentRedirectAction $action) {
			return [get_class($action), new \ReflectionProperty($action, 'url')->getValue($action)];
		} catch(\FailAction $action) {

			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);

			return [\FailAction::class, is_string($fail) ? $fail : $fail->format()[0][0]];

		} catch(\Action $action) {
			return [get_class($action), NULL];
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			$this->forgetMemoization();
		}

	}

	private function getStructureId(int $offset): int {
		return self::STRUCTURE_FIRST + $offset;
	}

	private function getStructureFictitious(int $offset, string $name): Structure {
		return new Structure(['id' => $this->getStructureId($offset), 'name' => $name]);
	}

	/** Écrite en direct : un groupe fictif n'a pas de structure que `createForStructure()` pourrait lire. */
	private function insertCommunity(Structure $eStructure, string $fqn): void {

		$eCommunity = new Community([
			'structure' => $eStructure,
			'fqn' => $fqn,
		]);

		Community::model()->insert($eCommunity);

	}

	private function insertRedirect(Structure $eStructure, string $fqn): void {

		CommunityRedirectLib::create(new CommunityRedirect([
			'fqn' => $fqn,
			'structure' => $eStructure,
		]));

	}

	/**
	 * L'adresse que `build()` retient pour ce groupe, et le premier refus.
	 *
	 * @return array{0: ?string, 1: ?string}
	 */
	private function build(Structure $eStructure, string $value): array {

		$eCommunity = new Community(['structure' => $eStructure]);

		$fw = new \FailWatch();

		$eCommunity->build(['fqn'], ['fqn' => $value], new \PropertyList('create'));

		$fails = $fw->format();

		return $fails === [] ? [$eCommunity['fqn'], NULL] : [NULL, $fails[0][0]];

	}

	private function updateFqn(Structure $eStructure, string $fqn): void {

		$eCommunity = CommunityLib::getByStructure($eStructure);
		$eCommunity['structure'] = $eStructure;

		$fw = new \FailWatch();

		$eCommunity->build(['fqn'], ['fqn' => $fqn], new \PropertyList('update'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('adresse '.$fqn.' refusée : '.json_encode($fw->get())));

		CommunityLib::update($eCommunity, ['fqn']);

	}

	/** @return array{0: string, 1: string[]} L'adresse actuelle et les anciennes, triées. */
	private function readAddresses(Structure $eStructure): array {

		$redirects = CommunityRedirect::model()
			->select(['fqn'])
			->whereStructure($eStructure)
			->getColumn('fqn');

		sort($redirects);

		return [CommunityLib::getByStructure($eStructure)['fqn'], $redirects];

	}

	private function readFound(string $fqn): array {

		$eCommunity = CommunityLib::getByAddress($fqn);

		return ['id' => $eCommunity['structure']['id'], 'fqn' => $eCommunity['fqn']];

	}

	private function assertSeed(): bool {

		if($this->seedFailure !== NULL) {
			$this->assertFail('semis du décor refusé : '.$this->seedFailure);
			return FALSE;
		}

		return TRUE;

	}

	private function readStructure(string $name): Structure {

		return Structure::model()
			->select(Structure::getSelection())
			->whereId($this->seeded[$name]['id'])
			->get();

	}

	/**
	 * `structure/structure:doUpdate` joué comme une requête ajax par le propriétaire, forme de
	 * `amap\SettingsTest::callPage()`. Les autres champs du formulaire sont postés à leur valeur actuelle.
	 *
	 * @return array{0: class-string, 1: ?string}
	 */
	private function callUpdate(Structure $eStructure, array $changes): array {

		// HttpRoute pose LIME_URL, pas le lanceur de tests : ConnectionLib::checkLogged() la lit en
		// valeur par défaut d'argument
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($this->eUserOwner);
		$this->forgetMemoization();

		$input = ['id' => $eStructure['id']];

		foreach(StructureLib::getPropertiesUpdate()($eStructure) as $property) {

			$value = $eStructure[$property];

			if($value instanceof \Element) {
				$input[$property] = $value->empty() ? '' : $value['id'];
			} else if($value instanceof \Set) {
				$input[$property] = $value->get();
			} else if($value === NULL) {
				$input[$property] = '';
			} else {
				$input[$property] = $value;
			}

		}

		$input = $changes + $input;

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$postInitial, $requestInitial] = [$_POST, $_REQUEST];
		$_POST = $input;
		$_REQUEST = $input;

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'structure/structure:doUpdate'), new \stdClass());
			return ['aucune action', NULL];
		} catch(\NotAction $action) {
			$wrong = new \ReflectionProperty(\NotAction::class, 'wrong')->getValue($action) ?? '';
			return [get_class($action), preg_match('/can not validate ([a-zA-Z]+)/', $wrong, $match) ? $match[1] : $wrong];
		} catch(\FailAction $action) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
			return [\FailAction::class, is_string($fail) ? $fail : implode(', ', array_column($fail->format(), 0))];
		} catch(\Action $action) {
			return [get_class($action), NULL];
		} finally {
			[$_POST, $_REQUEST] = [$postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($this->eUserInitial);
		}

	}

	private function seed(): void {

		$this->eUserOwner = $this->seedUser();

		\user\ConnectionLib::setOnline($this->eUserOwner);

		foreach([
			self::NAME_NETWORK => [Structure::COMMUNITY, Structure::NETWORK],
			self::NAME_NETWORK_OTHER => [Structure::COMMUNITY, Structure::NETWORK],
			self::NAME_EDUCATION => [Structure::COMMUNITY, Structure::EDUCATION],
			self::NAME_PRODUCER => [Structure::PRODUCER, NULL],
		] as $name => [$type, $communityType]) {
			$this->seeded[$name] = $this->seedStructure($name, $type, $communityType);
		}

	}

	/** Retrouvé par son adresse, que la contrainte d'unicité de `user.email` rend sûre. */
	private function seedUser(): \user\User {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::EMAIL_OWNER)
			->get();

		if($eUser->notEmpty()) {
			return $eUser;
		}

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Adresse',
			'email' => self::EMAIL_OWNER,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		\user\UserLib::create($eUser);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création de l\'utilisateur fictif refusée : '.json_encode($fw->get())));

		return \user\UserLib::getById($eUser['id'], \user\User::getSelection());

	}

	/**
	 * Créée comme par l'écran de démarrage, ou remise d'aplomb : nom d'origine, adresse tirée du nom et
	 * aucune redirection, au cas où un lancement interrompu en aurait laissé.
	 */
	private function seedStructure(string $name, string $type, ?string $communityType): Structure {

		$eStructure = Structure::model()
			->select(['id'])
			->whereName('IN', [$name, $name.' renommé', $name.' renommée'])
			->get();

		if($eStructure->empty()) {

			$eStructure = new Structure(['type' => $type, 'owner' => $this->eUserOwner]);

			$input = [
				'name' => $name,
				'isLegal' => 0,
				'legalEmail' => 'zztest.adresse@example.org',
				'legalCountry' => \user\UserSetting::FR,
				'startedAt' => date('Y'),
				'organic' => Structure::NO,
				'qualities' => [],
			];

			if($type === Structure::PRODUCER) {
				$input['producerType'] = Structure::REAL;
			}

			if($communityType !== NULL) {
				$input['communityType'] = $communityType;
			}

			$fw = new \FailWatch();

			$eStructure->build(StructureLib::getPropertiesCreate()($eStructure), $input, new \PropertyList('create'));

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création de « '.$name.' » refusée : '.json_encode($fw->get())));

			StructureLib::create($eStructure);

		}

		$eStructure = Structure::model()
			->select(Structure::getSelection())
			->whereId($eStructure['id'])
			->get();

		if($eStructure['name'] !== $name) {
			$eStructure['name'] = $name;
			StructureLib::update($eStructure, ['name']);
		}

		if($type === Structure::COMMUNITY) {

			$cCommunityRedirect = CommunityRedirect::model()
				->select(['id'])
				->whereStructure($eStructure)
				->getCollection();

			foreach($cCommunityRedirect as $eCommunityRedirect) {
				CommunityRedirectLib::delete($eCommunityRedirect);
			}

		}

		return $eStructure;

	}

}
?>
