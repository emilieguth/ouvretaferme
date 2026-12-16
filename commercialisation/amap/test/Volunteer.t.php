<?php
namespace amap;

/**
 * Les inscriptions aux postes de permanence (lot F2) : qui écrit, jusqu'à quand, et ce que le planning
 * du bureau en dit.
 *
 * Ce qui est éprouvé ici et qui ne se lit pas dans le code :
 * 1. la fenêtre d'inscription : `dutySignupDays` vide laisse ouvert jusqu'au jour de la distribution,
 *    et un délai la ferme la veille du délai, pas le jour même ;
 * 2. les deux acteurs de `canSignup()`, qui n'écrivent pas jusqu'au même jour : le bureau jusqu'à la
 *    distribution même en mode `OFFICE`, l'adhérent seulement en `FREE` et dans la fenêtre ;
 * 3. `canWrite()` épinglé sur la personne : un adhérent ne désinscrit pas son voisin, même quand le
 *    collectif laisse chacun s'inscrire, et c'est `prepareCreate()` qui le tient à la création,
 *    `canCreate()` ne pesant pas une personne que le POST n'a pas encore apportée ;
 * 4. le plafond du poste, relu **derrière le verrou de sa ligne**, donc sur le chemin de l'API comme
 *    sur celui du formulaire, et la clé unique qui refuse la seconde inscription de la même personne ;
 * 5. ce que `applyStaffing()` pose sur chaque poste, `filled`, et `Duty::acceptDelete()`, sans quoi
 *    l'écran du bureau proposerait « Retirer le poste » sur un poste que des adhérents tiennent ;
 * 5 bis. ce que l'écran de l'adhérent lit : sa saison dans l'ordre des dates, les autres inscrits du
 *    même poste, son compte, les postes ouverts rangés sous leur date, la borne des cinq dates et ce
 *    que son accueil écrit de sa prochaine permanence ;
 * 6. les deux régimes de `DutyLib::delete()` : le geste date par date refuse un poste tenu, une seconde
 *    fois derrière le verrou, et le report l'emporte avec ses inscriptions, l'ORM ne posant aucune
 *    contrainte étrangère et une ligne orpheline n'ayant plus rien pour être retrouvée ;
 * 7. la fusion de deux fiches, qui supprime avant de déplacer : `UNIQUE (duty, customer)` refuse la
 *    seconde ligne quand les deux fiches tenaient le même poste ;
 * 8. chaque refus a son message dans `AlertUi`, sans quoi il ne s'afficherait pas.
 *
 * Le décor est celui des distributions (`DistributionFixtureTest`), une transaction par méthode.
 *
 * Lancement : dev/test package=amap file=Volunteer
 */
class VolunteerTest extends DistributionFixtureTest {

	/**
	 * L'AMAP prête à tenir des permanences, vue par son bureau.
	 *
	 * Le compte est posé explicitement : `canSignup()` comme `assertCreate()` pèsent le membre connecté,
	 * et un fichier de test ne part d'aucune session.
	 */
	/**
	 * Les postes sur lesquels une seconde connexion a écrit : elle a validé tout de suite, et le
	 * `rollBack()` de la fixture ne peut donc rien annuler de ce qu'elle a posé.
	 */
	private array $concurrentDuties = [];

	public function tearDown(): void {

		parent::tearDown();

		// Après l'annulation, jamais avant : la transaction du cas tient les verrous de `amapVolunteer`
		// sur ce poste dès que le produit y a supprimé par condition, et cette suppression attendrait
		// jusqu'au « Lock wait timeout ».
		foreach($this->concurrentDuties as $dutyId) {
			$this->concurrently('DELETE FROM '.$this->volunteerTable().' WHERE duty = '.$dutyId);
		}

		$this->concurrentDuties = [];

	}

	private function amap(): \structure\Structure {

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure);
		$this->features($eStructure, ['duties']);

		return $eStructure;

	}

	/** Les fonctionnalités de l'AMAP, posées sans repasser par l'interrupteur, que `FeatureTest` éprouve. */
	private function features(\structure\Structure $eStructure, array $features): Configuration {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['features'] = $features;

		ConfigurationLib::update($eConfiguration, ['features']);

		// `ConfigurationLib::getByStructure()` mémoïse par structure : sans purge, les droits liraient la
		// liste d'avant.
		$this->forgetSeed();

		return $eConfiguration;

	}

	/** Les deux réglages que la fenêtre d'inscription lit, posés hors formulaire. */
	private function signup(\structure\Structure $eStructure, string $dutyMode, ?int $dutySignupDays): Configuration {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['dutyMode'] = $dutyMode;
		$eConfiguration['dutySignupDays'] = $dutySignupDays;

		ConfigurationLib::update($eConfiguration, ['dutyMode', 'dutySignupDays']);

		$this->forgetSeed();

		return ConfigurationLib::readByStructure($eStructure);

	}

	/**
	 * Une saison à venir avec un poste sur sa première date, et la distribution rechargée par le chemin
	 * de l'écran : c'est là que `Volunteer` lit l'AMAP, l'état et la date, que ses droits exigent.
	 *
	 * Six mois de fenêtre pour la même raison que `DutyTest` : `period()` part d'aujourd'hui + 30 jours,
	 * et un décor de recette qui occupe les huit semaines par défaut ferait refuser la saison entière
	 * avant toute assertion.
	 *
	 * @return array{0: Duty, 1: \Collection}
	 */
	private function duty(\structure\Structure $eStructure, int $places = 2): array {

		$cDistribution = DutyLib::getStaffable($this->season($eStructure, 26), \Clock::date());

		foreach(DutyLib::getByDistributions($cDistribution) as $cDuty) {

			foreach($cDuty as $eDutyExisting) {
				DutyLib::delete($eDutyExisting, refuseIfTaken: FALSE);
			}

		}

		$eDuty = new Duty([
			'distribution' => $cDistribution->first(),
			'name' => 'zzTest Paniers',
			'places' => $places
		]);

		DutyLib::create($eDuty);

		// Rechargé par le chemin de `getCreateElement()` et non gardé tel quel : les droits d'une
		// inscription lisent l'AMAP, l'état et la date de la distribution, et `getByDistributions()` ne
		// charge le poste qu'avec sa clé étrangère.
		return [DutyLib::getById($eDuty['id']), DutyLib::getPlanning(DistributionLib::getByAmap($eStructure))];

	}

	/** Le poste rechargé comme l'écran le sert, avec ce que `applyStaffing()` pose dessus. */
	private function restaff(\structure\Structure $eStructure, Duty $eDuty): Duty {
		return DutyLib::getPlanning(DistributionLib::getByAmap($eStructure))[$eDuty['distribution']['id']]['cDuty'][$eDuty['id']];
	}

	/** Un adhérent de l'AMAP, avec ou sans compte relié. */
	private function customer(\structure\Structure $eStructure, string $firstName, \user\User $eUser = new \user\User()): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		$eCustomer->build(['category', 'firstName', 'lastName', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => $firstName,
			'lastName' => 'zzTest F2',
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('adhérent '.$firstName.' refusé : '.json_encode($fw->get())));

		// La fiche est une ligne de sa structure, qui l'écrit et la relit
		return $this->inStructure($eStructure, function() use($eCustomer, $eUser) {

			\selling\CustomerLib::create($eCustomer);

			// Le compte se relie après coup : `createFromUser()` recopie l'adresse de livraison du compte,
			// et les comptes fictifs du décor n'en portent aucune.
			if($eUser->exists()) {
				$eCustomer['user'] = $eUser;
				\selling\CustomerLib::update($eCustomer, ['user']);
			}

			return \selling\CustomerLib::getById($eCustomer['id']);

		});

	}

	/** L'inscription posée par le Lib, sans passer par la page : le test n'éprouve ici que l'écriture. */
	private function signupCustomer(Duty $eDuty, \selling\Customer $eCustomer): Volunteer {

		$eVolunteer = VolunteerLib::getNew($eDuty);
		$eVolunteer['customer'] = $eCustomer;

		VolunteerLib::create($eVolunteer);

		return $eVolunteer;

	}

	/**
	 * La fenêtre d'inscription, la seule règle de date du lot.
	 *
	 * Elle se lit sur la configuration et non sur l'écran : c'est `Configuration` qui la porte, et deux
	 * écrans plus un droit la relisent.
	 */
	public function testSignupWindow(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eConfiguration = new Configuration(['dutySignupDays' => NULL]);

		$this->assertEquals('2026-10-15', $eConfiguration->getSignupDeadline('2026-10-15'), 'sans délai, la fenêtre court jusqu\'au jour de la distribution');

		$eConfiguration['dutySignupDays'] = 3;

		$this->assertEquals('2026-10-12', $eConfiguration->getSignupDeadline('2026-10-15'), 'un délai de trois jours ferme trois jours avant');

		$eConfiguration['dutySignupDays'] = 0;

		$this->assertEquals('2026-10-15', $eConfiguration->getSignupDeadline('2026-10-15'), 'un délai nul se lit comme l\'absence de délai, et c\'est ce que l\'écran annonce');

		$eConfiguration['dutySignupDays'] = 3;

		$this->assertTrue($eConfiguration->isSignupOpen(date('Y-m-d', strtotime(\Clock::date().' + 4 days'))), 'la veille de l\'échéance, c\'est ouvert');
		$this->assertTrue($eConfiguration->isSignupOpen(date('Y-m-d', strtotime(\Clock::date().' + 3 days'))), 'le jour de l\'échéance aussi : la borne est inclusive');
		$this->assertFalse($eConfiguration->isSignupOpen(date('Y-m-d', strtotime(\Clock::date().' + 2 days'))), 'le lendemain, c\'est fermé');

	}

	/**
	 * Les deux acteurs, et ce qui les sépare.
	 *
	 * `canSignup()` ne pèse pas la personne inscrite : c'est le droit d'écrire sur ce poste, et c'est
	 * pourquoi il se teste sur une inscription neuve, qui n'en porte pas.
	 */
	public function testCanSignup(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->signup($eStructure, Configuration::FREE, NULL);

		[$eDuty] = $this->duty($eStructure);

		$this->assertTrue(VolunteerLib::getNew($eDuty)->canSignup(), 'le bureau inscrit');

		$this->signup($eStructure, Configuration::OFFICE, NULL);

		$this->assertTrue(VolunteerLib::getNew($eDuty)->canSignup(), 'et le mode ne le concerne pas : il inscrit aussi quand lui seul le peut');

		$this->connect($this->userEmployee);

		$this->assertFalse(VolunteerLib::getNew($eDuty)->canSignup(), 'un adhérent n\'inscrit personne quand le bureau tient la liste');

		$this->signup($eStructure, Configuration::FREE, NULL);

		$this->assertTrue(VolunteerLib::getNew($eDuty)->canSignup(), 'en inscription libre, il inscrit');

		// La fenêtre se ferme en reculant la date de la distribution sous le délai, et non en avançant
		// le délai au-delà de la saison : c'est la distance entre aujourd'hui et la livraison que la
		// règle lit, et un délai plus long que la saison entière fermerait tout sans rien prouver.
		$deliveryDate = $eDuty['distribution']['shopDate']['deliveryDate'];
		$days = (int)((strtotime($deliveryDate) - strtotime(\Clock::date())) / 86400);

		$this->signup($eStructure, Configuration::FREE, $days + 1);

		$this->assertFalse(VolunteerLib::getNew($eDuty)->canSignup(), 'passé la fenêtre, il n\'inscrit plus');

		$this->connect(self::USER);

		$this->assertTrue(VolunteerLib::getNew($eDuty)->canSignup(), 'le bureau, lui, inscrit encore : la fenêtre ne le borne pas');

	}

	/**
	 * Le panneau « Inscrire quelqu'un » nomme tous les adhérents de l'AMAP, un par un : il reste au
	 * bureau.
	 *
	 * Sa route est une route de création, et `canCreate()` est épinglé sur `canSignup()`, qui s'ouvre
	 * à quiconque dès que l'AMAP est en inscription libre et la fenêtre ouverte : c'est le geste de
	 * l'adhérent, qui ne passe pas par ce panneau. La paire par défaut de `ModulePage` ne suffit donc
	 * pas, et la closure pose sa propre garde sur le poste.
	 */
	public function testPanelStaysWithTheOffice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->signup($eStructure, Configuration::FREE, NULL);

		[$eDuty] = $this->duty($eStructure);

		$this->connect($this->userEmployee);

		$this->assertTrue(VolunteerLib::getNew($eDuty)->canCreate(), 'un compte hors du collectif peut s\'inscrire, la fenêtre étant ouverte');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/volunteer:create', ['duty' => $eDuty['id']], 'GET')[0], 'et le panneau lui reste fermé');

		$this->connect(self::USER);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/volunteer:create', ['duty' => $eDuty['id']], 'GET'), 'le bureau, lui, l\'ouvre');

	}

	/**
	 * Ce que le geste de l'adhérent renvoie, et ce qui le décide.
	 *
	 * « Où il manque du monde » rend une pile de plis dont un seul est ouvert : un `ReloadAction` refait
	 * la page entière, donc une pile recalculée, et referme sous les yeux de l'adhérent le pli qu'il
	 * venait d'ouvrir pour s'y inscrire. C'est `origin` qui choisit la réponse, comme sur l'écran du
	 * bureau, et non l'identité de l'acteur : le membre du bureau s'inscrit lui-même depuis cet écran.
	 *
	 * La classe de l'action levée est le seul endroit où la différence se lit, le corps de la réponse
	 * étant rendu par la vue et non par la page.
	 */
	public function testMemberGestureAnswersWithoutReload(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->signup($eStructure, Configuration::FREE, NULL);

		[$eDuty] = $this->duty($eStructure);

		$eCustomer = $this->customer($eStructure, 'Jeanne', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		$input = ['duty' => $eDuty['id'], 'customer' => $eCustomer['id']];

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/volunteer:doCreate', $input + ['origin' => 'volunteer']), 'l\'inscription depuis l\'écran de l\'adhérent ne refait pas la page');

		$eVolunteer = VolunteerLib::getByDuty($eDuty)->first();

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/volunteer:doDelete', ['id' => $eVolunteer['id'], 'origin' => 'volunteer']), 'la désinscription non plus');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/volunteer:doCreate', $input), 'et c\'est bien l\'origine qui les sépare : sans elle, le même geste recharge tout');

		// L'origine se poste : un adhérent qui se présente comme le bureau ne reçoit pas pour autant la
		// ligne de la grille, qui nomme les inscrits de la date.
		VolunteerLib::delete(VolunteerLib::getByDuty($eDuty)->first());

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/volunteer:doCreate', $input + ['origin' => 'duty']), 'l\'origine du bureau postée par un adhérent recharge, sans rendre l\'écran du bureau');

		$eVolunteer = VolunteerLib::getByDuty($eDuty)->first();

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/volunteer:doDelete', ['id' => $eVolunteer['id'], 'origin' => 'duty']), 'et sa désinscription de même');

		$this->connect(self::USER);

	}

	/**
	 * Un geste du bureau renvoie la ligne de sa date et la ligne de chiffres recomptées : l'état de la
	 * date suit ses inscrits, et le compte par état avec lui, sans recharger la grille.
	 */
	public function testOfficeGestureAnswersTheDateAndTheFigures(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();

		[$eDuty, $cDistribution] = $this->duty($eStructure);

		// Les autres dates de la saison gardent leur état : le compte se lit contre celui d'avant le geste.
		$before = DutyLib::getSummary($cDistribution)['staffing'];

		$eCustomer = $this->customer($eStructure, 'Jeanne');

		$answer = function(string $path, array $input): array {

			$action = $this->executePageAction($path, $input);

			if(($action instanceof \ViewAction) === FALSE) {
				throw new \Exception('le geste du bureau recharge la page au lieu de répondre');
			}

			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

			return [$data->eDistribution, $data->summary['staffing'], $data->columns];

		};

		[$eDistribution, $staffing, $columns] = $answer('amap/volunteer:doCreate', ['duty' => $eDuty['id'], 'customer' => $eCustomer['id'], 'origin' => 'duty']);

		$this->assertEquals($eDuty['distribution']['id'], $eDistribution['id'], 'la réponse ne porte pas la date du poste');
		$this->assertEquals(Duty::STAFFING_PARTIAL, $eDistribution['staffing'], 'une place prise sur deux ne met pas la date à compléter');
		$this->assertEquals([$before[Duty::STAFFING_NONE] - 1, $before[Duty::STAFFING_PARTIAL] + 1], [$staffing[Duty::STAFFING_NONE], $staffing[Duty::STAFFING_PARTIAL]], 'la ligne de chiffres ne passe pas la date de sans inscrit à compléter');
		$this->assertTrue(array_key_exists('zztest paniers#1', $columns) and $eDistribution['dutyColumns']['zztest paniers#1']->is($eDuty), 'la ligne rendue ne range pas le poste sous sa colonne');

		$eVolunteer = VolunteerLib::getByDuty($eDuty)->first();

		[$eDistribution, $staffing] = $answer('amap/volunteer:doDelete', ['id' => $eVolunteer['id'], 'origin' => 'duty']);

		$this->assertEquals(Duty::STAFFING_NONE, $eDistribution['staffing'], 'la désinscription ne rend pas la date sans inscrit');
		$this->assertEquals($before, $staffing, 'la ligne de chiffres ne revient pas à son compte d\'avant après la désinscription');

	}

	/**
	 * Le droit sur la ligne, une fois la personne connue.
	 *
	 * C'est la seconde moitié du partage : `canSignup()` dit qu'on peut écrire sur ce poste, `canWrite()`
	 * dit sur **qui**.
	 */
	public function testCanWrite(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->signup($eStructure, Configuration::FREE, NULL);

		[$eDuty] = $this->duty($eStructure);

		$eCustomerMine = $this->customer($eStructure, 'Jeanne', $this->getUser($this->userEmployee));
		$eCustomerOther = $this->customer($eStructure, 'Camille');

		$eVolunteerMine = $this->signupCustomer($eDuty, $eCustomerMine);
		$eVolunteerOther = $this->signupCustomer($eDuty, $eCustomerOther);

		$reload = fn(Volunteer $eVolunteer) => Volunteer::model()->select(Volunteer::getSelection())->whereId($eVolunteer['id'])->get();

		$this->assertTrue($reload($eVolunteerMine)->canWrite(), 'le bureau écrit sur n\'importe qui du collectif');
		$this->assertTrue($reload($eVolunteerOther)->canWrite(), 'y compris sur une fiche sans compte');

		$this->connect($this->userEmployee);

		$this->assertTrue($reload($eVolunteerMine)->canWrite(), 'l\'adhérent se désinscrit lui-même');
		$this->assertFalse($reload($eVolunteerOther)->canWrite(), 'et ne touche pas à son voisin, même en inscription libre');

		$this->connect(self::USER);

	}

	/**
	 * Ce que `prepareCreate()` réduit, et qui est la seule borne sur la personne à la création.
	 *
	 * Le POST est contournable : la liste posée ici est ce que `build()` interroge, donc c'est elle qui
	 * décide, et non le champ rendu.
	 */
	public function testPrepareCreate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->signup($eStructure, Configuration::FREE, NULL);

		[$eDuty] = $this->duty($eStructure);

		$eCustomerMine = $this->customer($eStructure, 'Jeanne', $this->getUser($this->userEmployee));
		$eCustomerOther = $this->customer($eStructure, 'Camille');

		$eVolunteer = VolunteerLib::getNew($eDuty);
		VolunteerLib::prepareCreate($eVolunteer);

		$this->assertTrue($eVolunteer['cCustomerRegistrable']->offsetExists($eCustomerMine['id']), 'le bureau inscrit qui il veut du collectif');
		$this->assertTrue($eVolunteer['cCustomerRegistrable']->offsetExists($eCustomerOther['id']), 'compte relié ou non : tenir un poste ne demande pas de se connecter');

		$this->connect($this->userEmployee);

		$eVolunteer = VolunteerLib::getNew($eDuty);
		VolunteerLib::prepareCreate($eVolunteer);

		$this->assertTrue($eVolunteer['cCustomerRegistrable']->offsetExists($eCustomerMine['id']), 'l\'adhérent s\'inscrit lui-même');
		$this->assertFalse($eVolunteer['cCustomerRegistrable']->offsetExists($eCustomerOther['id']), 'et n\'inscrit pas son voisin, ce que seule cette liste refuse');

		$this->connect(self::USER);

		$this->signupCustomer($eDuty, $eCustomerMine);

		$eVolunteer = VolunteerLib::getNew($eDuty);
		VolunteerLib::prepareCreate($eVolunteer);

		$this->assertFalse($eVolunteer['cCustomerRegistrable']->offsetExists($eCustomerMine['id']), 'une personne déjà inscrite sort de la liste');
		$this->assertEquals([$eCustomerMine['id']], $eVolunteer['registered'], 'et se retrouve dans les inscrits, pour que le doublon soit nommé comme tel');

	}

	/** Les deux refus de `build()`, avec leur message. */
	public function testBuildRefusals(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->signup($eStructure, Configuration::FREE, NULL);

		[$eDuty] = $this->duty($eStructure);

		$eCustomer = $this->customer($eStructure, 'Jeanne');
		$eCustomerElsewhere = $this->customer($this->getStructure($this->structureFirst), 'Ailleurs');

		$build = function(\selling\Customer $eCustomerPosted) use($eDuty): \FailWatch {

			$eVolunteer = VolunteerLib::getNew($eDuty);
			VolunteerLib::prepareCreate($eVolunteer);

			$fw = new \FailWatch();

			$eVolunteer->build(['customer'], ['customer' => $eCustomerPosted['id']], new \PropertyList('create'));

			return $fw;

		};

		$this->assertTrue($build($eCustomer)->ok(), 'un adhérent du collectif passe');

		$this->assertTrue($build($eCustomerElsewhere)->has('Volunteer::customer.registrable'), 'la fiche d\'une autre structure est refusée, la seule borne inter-AMAP du module');

		$this->signupCustomer($eDuty, $eCustomer);

		$this->assertTrue($build($eCustomer)->has('Volunteer::customer.duplicate'), 'et une seconde inscription de la même personne est nommée comme un doublon');

	}

	/**
	 * Le plafond du poste, relu dans la transaction qui écrit.
	 *
	 * Le test l'exerce par le Lib et non par la page : c'est là que le refus vit, et c'est ce chemin que
	 * l'API emprunte.
	 */
	public function testCreateFull(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();

		[$eDuty] = $this->duty($eStructure, places: 1);

		$this->signupCustomer($eDuty, $this->customer($eStructure, 'Jeanne'));

		$fw = new \FailWatch();

		$this->signupCustomer($eDuty, $this->customer($eStructure, 'Camille'));

		$this->assertTrue($fw->has('Volunteer::customer.full'), 'la dernière place prise, la suivante est refusée');
		$this->assertEquals(1, VolunteerLib::countByDuty($eDuty), 'et rien n\'est écrit');

	}

	/**
	 * Le poste retiré pendant qu'on remplissait le panneau. C'est l'élément vide rendu par
	 * `getForUpdate()` : la comparaison de plafond n'a plus de plafond à qui se comparer, et hériter
	 * de celui que l'écran portait écrirait sur une ligne qui n'existe plus.
	 */
	public function testCreateOnDeletedDuty(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();

		[$eDuty] = $this->duty($eStructure, places: 1);

		$eVolunteer = VolunteerLib::getNew($eDuty);
		$eVolunteer['customer'] = $this->customer($eStructure, 'Jeanne');

		DutyLib::delete($eDuty);

		$fw = new \FailWatch();

		VolunteerLib::create($eVolunteer);

		$this->assertTrue($fw->has('Volunteer::duty.deleted'), 'le poste retiré entre-temps refuse l\'inscription');
		$this->assertEquals(0, VolunteerLib::countByDuty($eDuty), 'et rien n\'est écrit');

	}

	/** Ce que le planning du bureau lit sur chaque poste, et que l'écran ne recalcule pas. */
	public function testStaffing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();

		[$eDuty] = $this->duty($eStructure, places: 2);

		$this->assertEquals(0, $this->restaff($eStructure, $eDuty)['filled'], 'un poste neuf n\'est tenu par personne');
		$this->assertTrue($eDuty->acceptDelete(), 'et se retire');

		$eCustomer = $this->customer($eStructure, 'Jeanne');
		$this->signupCustomer($eDuty, $eCustomer);

		$eDutyStaffed = $this->restaff($eStructure, $eDuty);

		$this->assertEquals(1, $eDutyStaffed['filled'], 'une inscription se compte');

		// Les deux droits de la ligne, posés par `applyAssertions()` : ouvrir le panneau écrit un poste,
		// « Inscrire quelqu'un » écrit une inscription. Ils coïncident pour le bureau, qui gère l'AMAP, et
		// c'est là leur piège : ce qui se vérifie ici, c'est que la seconde question est bien posée sur
		// chaque date, et non déduite de la première.
		foreach(DutyLib::getPlanning(DistributionLib::getByAmap($eStructure)) as $eDistributionPlanning) {
			$this->assertTrue($eDistributionPlanning['assertDuty'], 'le bureau déclare les postes de chaque date');
			$this->assertTrue($eDistributionPlanning['assertVolunteer'], 'et y inscrit quelqu\'un, sur un droit à lui');
		}

		$this->assertEquals([$eCustomer['id']], $eDutyStaffed['cVolunteer']->getColumnCollection('customer')->getIds(), 'et se nomme sous le poste');
		$this->assertFalse($eDuty->acceptDelete(), 'un poste que quelqu\'un tient ne se retire plus');

	}

	/**
	 * Ce que l'écran de l'adhérent lit, et qui ne se lit pas dans le code : la période dans l'ordre des
	 * dates, les autres inscrits du même poste sans la personne elle-même, le compte de l'écran, le
	 * rangement de « Où il manque du monde », et le résumé que l'accueil écrit sous « Mes permanences ».
	 */
	public function testPeriodByCustomer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$eConfiguration = $this->signup($eStructure, Configuration::FREE, NULL);

		[$eDuty, $cDistribution] = $this->duty($eStructure, places: 2);

		$eCustomer = $this->customer($eStructure, 'Jeanne');
		$eCustomerOther = $this->customer($eStructure, 'Anatole');

		$this->signupCustomer($eDuty, $eCustomer);
		$this->signupCustomer($eDuty, $eCustomerOther);

		$cVolunteer = VolunteerLib::getInPeriodByCustomer($eConfiguration, $eCustomer, VolunteerLib::getPeriodByCustomer($eConfiguration, $eCustomer));

		$this->assertEquals(1, $cVolunteer->count(), 'la période ne porte que les inscriptions de la personne');

		$eVolunteer = $cVolunteer->first();

		$this->assertFalse($eVolunteer['past'], 'une distribution à venir n\'est pas derrière elle');
		$this->assertEquals([$eCustomerOther['id']], $eVolunteer['cVolunteerOther']->getColumnCollection('customer')->getIds(), 'l\'écran nomme qui tient le poste avec elle, jamais elle-même');
		$this->assertEquals($eVolunteer['id'], VolunteerLib::getNext($cVolunteer, new \Collection())['id'], 'la carte de tête est la première encore devant');
		$this->assertEquals(['past' => 0, 'upcoming' => 1, 'kept' => 1, 'reached' => FALSE, 'exempt' => FALSE], VolunteerLib::countPeriod($cVolunteer, NULL), 'et le compte de l\'écran suit la même liste');

		// Quatre dates portent un poste libre, pour que la borne ait de quoi couper.
		$opened = 0;

		foreach($cDistribution as $eDistribution) {

			if($opened === 4) {
				break;
			}

			DutyLib::create(new Duty([
				'distribution' => $eDistribution,
				'name' => 'zzTest Rangement',
				'places' => 1
			]));

			$opened++;

		}

		$cDutyOpen = VolunteerLib::getOpenByCustomer($eConfiguration, $eCustomer);

		$this->assertFalse($cDutyOpen->offsetExists($eDuty['id']), 'le poste qu\'elle tient déjà ne lui est plus proposé');
		$this->assertEquals(4, $cDutyOpen->count(), 'les quatre postes libres le sont');

		[$cDistributionOpen, $distributionsLater] = VolunteerLib::groupOpenByDistributions($cDutyOpen);

		$this->assertEquals(4, $cDistributionOpen->count(), 'les quatre dates sont là : aucune ne reste derrière une phrase qui la nomme sans l\'ouvrir');
		// Le nombre est écrit en clair et non lu dans `OPEN_DISTRIBUTIONS` : comparer la constante à
		// elle-même passerait au vert quelle que soit sa valeur. Quatre dates tiennent sous la borne des
		// cinq, aucune n'attend son bouton.
		$this->assertEquals(
			0,
			$cDistributionOpen->find(fn(Distribution $eDistributionOpen) => $eDistributionOpen['later'])->count(),
			'une des quatre premières dates attend « Voir les … distributions suivantes »'
		);
		$this->assertEquals(0, $distributionsLater, 'le bouton compte une date cachée sous la borne');
		$this->assertEquals(1, $cDistributionOpen->first()['cDutyOpen']->count(), 'la première date ne porte pas son seul poste libre');

		// Une seconde permanence, plus loin dans la saison : c'est elle qui sépare la date écrite en tête
		// du résumé et le compte qu'il ajoute derrière.
		$eDutyLater = $cDutyOpen->find(fn(Duty $eDutyOpen) => $eDutyOpen['distribution']->is($eDuty['distribution']) === FALSE)->first();

		$this->signupCustomer(DutyLib::getById($eDutyLater['id']), $eCustomer);

		$cVolunteerUpcoming = VolunteerLib::getUpcomingByCustomer($eStructure, $eCustomer);

		$this->assertEquals(2, $cVolunteerUpcoming->count(), 'l\'accueil ne compte pas les deux permanences qui sont devant elle');
		$this->assertEquals('zzTest Paniers', $cVolunteerUpcoming->first()['dutyName'], 'le nom du poste ne lui arrive pas à plat, ou le tri ne part pas de la date la plus proche');
		$this->assertEquals(
			$eDuty['distribution']['shopDate']['deliveryDate'],
			$cVolunteerUpcoming->first()['deliveryDate'],
			'la date de livraison ne lui arrive pas à plat, en alias de la table jointe'
		);

	}

	/**
	 * La borne des cinq dates, éprouvée sur la base : six dates portent un poste libre, les cinq
	 * premières se montrent et la sixième attend son bouton, qui la compte. Chaque poste porte ses
	 * places libres, que la ligne affiche sans les recalculer.
	 */
	public function testTheOpenListStopsAtFiveDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$eConfiguration = $this->signup($eStructure, Configuration::FREE, NULL);

		[$eDuty, $cDistribution] = $this->duty($eStructure, places: 3);

		$eCustomer = $this->customer($eStructure, 'Jeanne');
		$this->signupCustomer($eDuty, $this->customer($eStructure, 'Anatole'));

		// Le poste du décor tient la première date, cinq autres en ouvrent un chacune.
		$opened = 0;

		foreach($cDistribution as $eDistribution) {

			if($opened === 5) {
				break;
			}

			if($eDistribution->is($eDuty['distribution'])) {
				continue;
			}

			DutyLib::create(new Duty([
				'distribution' => $eDistribution,
				'name' => 'zzTest Rangement',
				'places' => 1
			]));

			$opened++;

		}

		[$cDistributionOpen, $distributionsLater] = VolunteerLib::groupOpenByDistributions(VolunteerLib::getOpenByCustomer($eConfiguration, $eCustomer));

		$this->assertEquals(6, $cDistributionOpen->count(), 'les six dates ne sont pas toutes rendues');
		// Écrits en clair et non lus dans `OPEN_DISTRIBUTIONS`, pour la raison de `testSeasonByCustomer()`.
		$this->assertEquals(
			[FALSE, FALSE, FALSE, FALSE, FALSE, TRUE],
			$cDistributionOpen->makeArray(fn(Distribution $eDistributionOpen) => $eDistributionOpen['later']),
			'seule la sixième date attend « Voir les … distributions suivantes »'
		);
		$this->assertEquals(1, $distributionsLater, 'le bouton ne compte pas la date qu\'il montre');
		$this->assertEquals(2, $cDistributionOpen->first()['cDutyOpen'][$eDuty['id']]['free'], 'un poste de trois places tenu par un adhérent n\'en laisse pas deux libres');

	}

	/**
	 * Ce que le panneau du bureau dit d'un adhérent déjà pris ce jour-là. Le produit accepte deux postes
	 * sur la même distribution, `UNIQUE (duty, customer)` ne fermant que le même poste : l'écran le
	 * signale et éteint son raccourci, il ne le refuse pas.
	 */
	public function testRegistrablesSameDay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->signup($eStructure, Configuration::FREE, NULL);

		[$eDuty] = $this->duty($eStructure, places: 2);

		$eDutyOther = new Duty([
			'distribution' => $eDuty['distribution'],
			'name' => 'zzTest Rangement',
			'places' => 1
		]);

		DutyLib::create($eDutyOther);

		$eCustomer = $this->customer($eStructure, 'Jeanne');
		$eCustomerFree = $this->customer($eStructure, 'Anatole');

		$this->signupCustomer($eDuty, $eCustomer);

		$cCustomer = VolunteerLib::getRegistrablesByDuty(DutyLib::getById($eDutyOther['id']), '', FALSE);

		$this->assertTrue($cCustomer->offsetExists($eCustomer['id']), 'la personne d\'un autre poste du jour reste proposée');
		$this->assertEquals('zzTest Paniers', $cCustomer[$eCustomer['id']]['volunteerSameDay'], 'le panneau nomme le poste qu\'elle tient déjà ce jour-là');
		$this->assertEquals('', $cCustomer[$eCustomerFree['id']]['volunteerSameDay'], 'et ne dit rien de celle qui n\'en tient aucun');

	}

	/**
	 * Les deux régimes du retrait. Le geste date par date refuse un poste tenu, et le refuse une seconde
	 * fois derrière le verrou, là où `Duty::acceptDelete()` a répondu avant la transaction ; le report
	 * emporte le poste et ses inscriptions, que rien ne rattacherait ensuite.
	 *
	 * ⚠️ Une seule connexion ici : ce test fixe que la règle vit **derrière le verrou** et non dans le
	 * garde de `ModulePage`, ce dont l'API a besoin. Il ne rejoue pas l'entrelacement, qui demanderait
	 * deux transactions concurrentes ; c'est `dev\RowLockTest` qui éprouve le verrou lui-même.
	 */
	public function testDeleteCascades(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();

		[$eDuty] = $this->duty($eStructure);

		$eVolunteer = $this->signupCustomer($eDuty, $this->customer($eStructure, 'Jeanne'));

		$this->assertFalse($eDuty->acceptDelete(), 'le poste refuse de partir tant qu\'il est tenu');

		$fw = new \FailWatch();

		DutyLib::delete($eDuty);

		$this->assertTrue($fw->has('Duty::taken'), 'et le refuse encore derrière le verrou, sur le compte relu');
		$this->assertTrue(DutyLib::getById($eDuty['id'])->notEmpty(), 'donc il est toujours là');
		$this->assertEquals(1, VolunteerLib::countByDuty($eDuty), 'avec son inscrit');

		DutyLib::delete($eDuty, refuseIfTaken: FALSE);

		$this->assertTrue(DutyLib::getById($eDuty['id'])->empty(), 'quand le bureau passe outre depuis les réglages, le poste part');
		$this->assertEquals(0, VolunteerLib::countByDuty($eDuty), 'et les inscriptions partent avec lui');
		$this->assertTrue(VolunteerLib::getById($eVolunteer['id'])->empty(), 'sans laisser de ligne orpheline');

	}

	/**
	 * Le même effacement, mais sur une inscription née **après** que le report a ouvert sa vue.
	 *
	 * `DutyLib::synchronizeUpcoming()` lit ses postes avant de prendre le moindre verrou : sous
	 * REPEATABLE READ l'instantané de la transaction se fige à son premier SELECT nu, et tout ce
	 * qu'elle relira ensuite, verrous compris, sera l'état de cet instant. Une inscription validée
	 * pendant l'attente du verrou échappe donc à une relecture, et le poste partirait en la laissant
	 * orpheline : plus rien ne la montre, toutes les lectures joignant `amapDuty`.
	 *
	 * La transaction est ici celle que `DistributionFixtureTest::setUp()` ouvre autour de chaque cas,
	 * et les fixtures ci-dessus ont déjà figé sa vue : c'est la même situation, sans avoir à en ouvrir
	 * une seconde.
	 */
	public function testDeleteCascadesAfterSnapshot(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();

		[$eDuty] = $this->duty($eStructure);
		$eCustomer = $this->customer($eStructure, 'Jeanne');

		$this->signupConcurrently($eDuty, $eCustomer);

		$this->assertEquals(0, VolunteerLib::countByDuty($eDuty), 'la vue figée du cas ne voit pas l\'inscription née depuis');

		DutyLib::delete($eDuty, refuseIfTaken: FALSE);

		$this->assertTrue(DutyLib::getById($eDuty['id'])->empty(), 'le poste part');

		// Relue par un verrou et non par une lecture ordinaire : seule une lecture verrouillante rend
		// la version courante, là où la vue figée du cas ne distinguerait pas une orpheline d'une ligne
		// effacée, ne voyant ni l'une ni l'autre. Une autre connexion ne le dirait pas non plus, la
		// suppression du produit n'étant pas validée.
		$this->assertTrue(Volunteer::model()->select(['id'])->whereDuty($eDuty)->getForUpdate()->empty(), 'et l\'inscription née pendant l\'attente part avec lui, sans rester orpheline');

	}

	/**
	 * L'inscription que valide un adhérent pendant que le report attend le verrou du poste.
	 *
	 * Une seconde connexion, et écrite en SQL : `VolunteerLib::create()` écrirait dans la transaction
	 * du cas, donc dans l'instantané que la scène veut justement contourner.
	 */
	private function signupConcurrently(Duty $eDuty, \selling\Customer $eCustomer): void {

		$this->concurrentDuties[] = (int)$eDuty['id'];

		$this->concurrently('INSERT INTO '.$this->volunteerTable().' (duty, customer, createdAt) VALUES ('.(int)$eDuty['id'].', '.(int)$eCustomer['id'].', NOW())');

	}

	private function concurrently(string $statement): void {
		new \Database('amap')->exec($statement);
	}

	private function volunteerTable(): string {
		return '`'.Volunteer::model()->getDatabase().'`.`'.Volunteer::model()->getTable().'`';
	}

	/** La fusion de deux fiches d'adhérent, côté permanences. */
	public function testUpdateCustomer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();

		$cDistribution = DutyLib::getStaffable($this->season($eStructure, 26), \Clock::date());

		foreach(DutyLib::getByDistributions($cDistribution) as $cDuty) {

			foreach($cDuty as $eDutyExisting) {
				DutyLib::delete($eDutyExisting, refuseIfTaken: FALSE);
			}

		}

		$eDutyShared = new Duty(['distribution' => $cDistribution->first(), 'name' => 'zzTest Paniers', 'places' => 4]);
		$eDutyAlone = new Duty(['distribution' => $cDistribution->first(), 'name' => 'zzTest Accueil', 'places' => 4]);

		DutyLib::create($eDutyShared);
		DutyLib::create($eDutyAlone);

		$eCustomerKept = $this->customer($eStructure, 'Gardée');
		$eCustomerMerged = $this->customer($eStructure, 'Absorbée');

		$this->signupCustomer($eDutyShared, $eCustomerKept);
		$this->signupCustomer($eDutyShared, $eCustomerMerged);
		$this->signupCustomer($eDutyAlone, $eCustomerMerged);

		VolunteerLib::updateCustomer($eCustomerMerged, $eCustomerKept);

		$this->assertEquals(0, Volunteer::model()->whereCustomer($eCustomerMerged)->count(), 'la fiche absorbée ne tient plus rien');
		$this->assertEquals(1, VolunteerLib::countByDuty($eDutyShared), 'le poste que les deux tenaient ne se tient pas deux fois');
		$this->assertEquals(1, VolunteerLib::countByDuty($eDutyAlone), 'et celui que l\'absorbée tenait seule passe à la fiche conservée');

	}

	/** Un refus sans message ne s'affiche pas : chaque nom levé par le module est dans `AlertUi`. */
	public function testAlerts(): void {

		foreach(['customer.check', 'customer.duplicate', 'customer.registrable', 'customer.full', 'duty.deleted'] as $name) {
			$this->assertTrue(AlertUi::getError('Volunteer::'.$name, [1]) !== NULL, 'Volunteer::'.$name.' a son message');
		}

		foreach(['created', 'deleted'] as $name) {
			$this->assertTrue(AlertUi::getSuccess('Volunteer::'.$name) !== NULL, 'Volunteer::'.$name.' a son message');
		}

		foreach(['dutySignupDays.check', 'dutyRemindDays.check', 'dutyAlertDays.check'] as $name) {
			$this->assertTrue(AlertUi::getError('Configuration::'.$name) !== NULL, 'Configuration::'.$name.' a son message');
		}

		$this->assertTrue(AlertUi::getError('Duty::taken') !== NULL, 'Duty::taken a son message');

	}

}
?>
