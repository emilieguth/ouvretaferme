<?php
namespace thirdParty;

/**
 * La nature d'un tiers, personne physique ou morale, et le nom et les prénoms d'un entrepreneur individuel, que
 * l'annuaire des entreprises donne pour la déclaration des honoraires (`ThirdPartyLib::fillFromDirectory()`, qui lit
 * `\structure\StructureLib::getPersonIdentity()`), puis leur écriture à l'enregistrement d'un tiers, une fois validée la
 * transaction qui le porte (`ThirdPartyLib::updateFromDirectoryAfterCommit()`), sur chaque voie de création.
 *
 * L'annuaire répond par `ThirdPartyLib::$directoryRequest`, que chaque cas pose et que `tearDown()` retire, et qui
 * relève la profondeur de la pile des transactions à chaque appel : 1 est la transaction du test, donc aucune
 * transaction ouverte par le code éprouvé.
 *
 * La réponse se pose par la closure `$request`, aucune requête ne part. Le corps reprend la forme d'une réponse réelle
 * de l'annuaire pour un entrepreneur individuel, diffusé ou à diffusion partielle, relevée le 2026-11-29, aux valeurs
 * remplacées par des valeurs fictives.
 *
 * Lancement : dev/test package=thirdParty file=ThirdPartyDirectory
 */
class ThirdPartyDirectoryTest extends \account\AccountingTest {

	const string SIREN = '000000018';
	const string SIRET = '00000001800010';

	/** @var int[] La profondeur de la pile des transactions à chaque appel de l'annuaire */
	private array $calls = [];

	public function tearDown(): void {

		ThirdPartyLib::$directoryRequest = NULL;
		$this->calls = [];

		parent::tearDown();

	}

	public function testAnIndividualEntrepreneurIsANaturalPerson(): void {

		$eThirdParty = $this->thirdParty();

		$properties = ThirdPartyLib::fillFromDirectory($eThirdParty, $this->request($this->company()));

		$this->assertEquals(['type', 'lastName', 'firstNames'], $properties, 'les trois propriétés sont posées');
		$this->assertEquals(ThirdParty::NATURAL, $eThirdParty['type'], 'catégorie 1000');
		$this->assertEquals('MARTIN', $eThirdParty['lastName'], 'le nom de famille');
		$this->assertEquals('JEANNE LOUISE', $eThirdParty['firstNames'], 'tous les prénoms');

	}

	public function testTheSiretGivesItsSiren(): void {

		$asked = [];

		$eThirdParty = $this->thirdParty(['siren' => NULL, 'siret' => self::SIRET]);

		ThirdPartyLib::fillFromDirectory($eThirdParty, function(array $params) use(&$asked): ?string {
			$asked = $params;
			return $this->body($this->company());
		});

		$this->assertEquals(self::SIREN, $asked['q'], 'l\'annuaire est interrogé sur le SIREN du SIRET');
		$this->assertEquals(ThirdParty::NATURAL, $eThirdParty['type'], 'et répond pour lui');

	}

	public function testTheUsageNameIsLeftOut(): void {

		$company = $this->company();
		$company['dirigeants'][0]['nom'] = 'MARTIN (DURAND)';

		$eThirdParty = $this->thirdParty();
		ThirdPartyLib::fillFromDirectory($eThirdParty, $this->request($company));

		$this->assertEquals('MARTIN', $eThirdParty['lastName'], 'le nom d\'usage entre parenthèses n\'est pas gardé');

	}

	public function testTheNameKeepsTheCaseOfTheDirectory(): void {

		$cases = [
			'un nom à apostrophe' => ['O\'NEILL', 'MARIE-CLAIRE', 'O\'NEILL', 'MARIE-CLAIRE'],
			'un nom composé' => ['DE LA FONTAINE-MARTIN', 'JEAN PIERRE', 'DE LA FONTAINE-MARTIN', 'JEAN PIERRE'],
			'des blancs autour' => ['  D\'ARTAGNAN (DURAND) ', ' LOUIS ', 'D\'ARTAGNAN', 'LOUIS'],
		];

		foreach($cases as $case => [$lastName, $firstNames, $lastNameExpected, $firstNamesExpected]) {

			$company = $this->company();
			$company['dirigeants'][0]['nom'] = $lastName;
			$company['dirigeants'][0]['prenoms'] = $firstNames;

			$eThirdParty = $this->thirdParty();
			ThirdPartyLib::fillFromDirectory($eThirdParty, $this->request($company));

			$this->assertEquals($lastNameExpected, $eThirdParty['lastName'], $case.', le nom tel que l\'annuaire l\'écrit');
			$this->assertEquals($firstNamesExpected, $eThirdParty['firstNames'], $case.', les prénoms tels que l\'annuaire les écrit');

		}

	}

	public function testANameThatIsNotAStringIsAbsent(): void {

		$company = $this->company();
		$company['dirigeants'][0]['nom'] = ['MARTIN'];
		$company['dirigeants'][0]['prenoms'] = 1980;

		$eThirdParty = $this->thirdParty();
		$properties = ThirdPartyLib::fillFromDirectory($eThirdParty, $this->request($company));

		$this->assertEquals(['type'], $properties, 'la nature seule, sans erreur');
		$this->assertEquals(NULL, $eThirdParty['lastName'], 'un nom en tableau se lit comme absent');
		$this->assertEquals(NULL, $eThirdParty['firstNames'], 'des prénoms en nombre se lisent comme absents');

	}

	public function testAnotherCategoryIsALegalPersonWithoutName(): void {

		$company = $this->company();
		$company['nature_juridique'] = '5499';
		$company['nom_raison_sociale'] = 'SARL DU PRE';

		$eThirdParty = $this->thirdParty();
		$properties = ThirdPartyLib::fillFromDirectory($eThirdParty, $this->request($company));

		$this->assertEquals(['type'], $properties, 'seule la nature est posée');
		$this->assertEquals(ThirdParty::LEGAL, $eThirdParty['type'], 'personne morale');
		$this->assertEquals(NULL, $eThirdParty['lastName'], 'sans nom, même si l\'annuaire nomme un dirigeant');
		$this->assertEquals(NULL, $eThirdParty['firstNames'], 'ni prénoms');

	}

	public function testAFormerNaturalPersonCategoryIsANaturalPerson(): void {

		$company = $this->company();
		$company['nature_juridique'] = '1600';

		$eThirdParty = $this->thirdParty();
		ThirdPartyLib::fillFromDirectory($eThirdParty, $this->request($company));

		$this->assertEquals(ThirdParty::NATURAL, $eThirdParty['type'], 'l\'ancienne catégorie « Exploitant agricole », regroupée sous 1000 depuis 2018, est une personne physique');
		$this->assertEquals('MARTIN', $eThirdParty['lastName'], 'qui reçoit son nom');

	}

	public function testANaturalPersonWithoutManagerHasNoName(): void {

		$company = $this->company();
		$company['dirigeants'] = [['type_dirigeant' => 'personne morale', 'siren' => '000000026', 'denomination' => 'HOLDING']];

		$eThirdParty = $this->thirdParty();
		$properties = ThirdPartyLib::fillFromDirectory($eThirdParty, $this->request($company));

		$this->assertEquals(['type'], $properties, 'la nature seule');
		$this->assertEquals(NULL, $eThirdParty['lastName'], 'un dirigeant personne morale ne donne pas de nom');

	}

	public function testANonDiffusibleValueStaysEmpty(): void {

		$company = $this->company();
		$company['dirigeants'][0]['nom'] = '[NON-DIFFUSIBLE]';
		$company['dirigeants'][0]['prenoms'] = '[PROTÉGÉ]';

		$eThirdParty = $this->thirdParty();
		$properties = ThirdPartyLib::fillFromDirectory($eThirdParty, $this->request($company));

		$this->assertEquals(['type'], $properties, 'la nature, diffusée, est posée');
		$this->assertEquals(NULL, $eThirdParty['lastName'], 'un nom non diffusible reste vide');
		$this->assertEquals(NULL, $eThirdParty['firstNames'], 'des prénoms protégés restent vides');

		$company = $this->company();
		$company['nature_juridique'] = '[NON-DIFFUSIBLE]';

		$eThirdParty = $this->thirdParty();

		$this->assertEquals([], ThirdPartyLib::fillFromDirectory($eThirdParty, $this->request($company)), 'une catégorie non diffusible ne pose rien');
		$this->assertEquals(NULL, $eThirdParty['type'], 'la nature reste vide');

	}

	public function testAPartiallyDiffusedCompanyGivesItsNatureOnly(): void {

		$eThirdParty = $this->thirdParty();
		$properties = ThirdPartyLib::fillFromDirectory($eThirdParty, $this->request($this->companyPartial()));

		$this->assertEquals(['type'], $properties, 'la nature seule');
		$this->assertEquals(ThirdParty::NATURAL, $eThirdParty['type'], 'personne physique, la catégorie étant diffusée');
		$this->assertEquals(NULL, $eThirdParty['lastName'], 'sans nom');
		$this->assertEquals(NULL, $eThirdParty['firstNames'], 'ni prénoms');

		// La diffusion partielle protège le nom même si l'annuaire le rendait en clair
		$company = $this->company();
		$company['statut_diffusion'] = 'P';

		$eThirdParty = $this->thirdParty();
		$properties = ThirdPartyLib::fillFromDirectory($eThirdParty, $this->request($company));

		$this->assertEquals(['type'], $properties, 'un nom rendu en clair sous diffusion partielle, la nature seule');
		$this->assertEquals(NULL, $eThirdParty['lastName'], 'le nom n\'est pas repris');
		$this->assertEquals(NULL, $eThirdParty['firstNames'], 'les prénoms non plus');

	}

	public function testAPartiallyDiffusedLegalPersonGivesItsNature(): void {

		$company = $this->companyPartial();
		$company['nature_juridique'] = '5499';

		$eThirdParty = $this->thirdParty();
		$properties = ThirdPartyLib::fillFromDirectory($eThirdParty, $this->request($company));

		$this->assertEquals(['type'], $properties, 'la nature seule');
		$this->assertEquals(ThirdParty::LEGAL, $eThirdParty['type'], 'personne morale');

	}

	public function testAPartiallyDiffusedCompanyWithoutCategoryGivesNothing(): void {

		$company = $this->companyPartial();
		$company['nature_juridique'] = '[NON-DIFFUSIBLE]';

		$eThirdParty = $this->thirdParty();

		$this->assertEquals([], ThirdPartyLib::fillFromDirectory($eThirdParty, $this->request($company)), 'rien n\'est posé');
		$this->assertEquals(NULL, $eThirdParty['type'], 'la nature reste vide');

	}

	public function testAMissingDiffusionStatusIsReadAsPartial(): void {

		$company = $this->company();
		unset($company['statut_diffusion']);

		$eThirdParty = $this->thirdParty();
		$properties = ThirdPartyLib::fillFromDirectory($eThirdParty, $this->request($company));

		$this->assertEquals(['type'], $properties, 'la nature seule');
		$this->assertEquals(ThirdParty::NATURAL, $eThirdParty['type'], 'la catégorie diffusée est reprise');
		$this->assertEquals(NULL, $eThirdParty['lastName'], 'le nom n\'est pas repris sans statut de diffusion');

	}

	public function testABodyThatIsNotTheExpectedAnswerGivesNothing(): void {

		$cases = [
			'une page d\'erreur' => '<html>502 Bad Gateway</html>',
			'un corps vide' => '',
			'un message sans résultats' => json_encode(['erreur' => 'quota']),
			'des résultats nuls' => json_encode(['results' => NULL]),
			'des résultats en chaîne' => json_encode(['results' => 'aucun']),
		];

		foreach($cases as $case => $body) {

			$warnings = \dev\TestLib::$warnings;

			$eThirdParty = $this->thirdParty();

			$this->assertEquals([], ThirdPartyLib::fillFromDirectory($eThirdParty, fn(array $params) => $body), $case.', rien n\'est posé');
			$this->assertEquals(NULL, $eThirdParty['type'], $case.', la nature reste vide');
			$this->assertEquals(NULL, \structure\StructureLib::getSirenName(self::SIREN, fn(array $params) => $body), $case.', aucun nom n\'est proposé');
			$this->assertEquals($warnings, \dev\TestLib::$warnings, $case.', sans avertissement');

		}

	}

	public function testASilentDirectoryGivesNothing(): void {

		$cases = [
			'pas de réponse' => fn(array $params) => NULL,
			'aucun résultat' => fn(array $params) => json_encode(['results' => []]),
			'une autre entreprise' => $this->request(['siren' => '000000026'] + $this->company()),
		];

		foreach($cases as $case => $request) {

			$eThirdParty = $this->thirdParty();

			$this->assertEquals([], ThirdPartyLib::fillFromDirectory($eThirdParty, $request), $case);
			$this->assertEquals(NULL, $eThirdParty['type'], $case.', la nature reste vide');

		}

		$eThirdParty = $this->thirdParty(['siren' => NULL, 'siret' => NULL]);

		$this->assertEquals([], ThirdPartyLib::fillFromDirectory($eThirdParty, fn(array $params) => throw new \Exception('No request without SIREN')), 'sans SIREN ni SIRET, l\'annuaire n\'est pas interrogé');

	}

	public function testAValueAlreadySetIsNeverReplaced(): void {

		$eThirdParty = $this->thirdParty(['type' => ThirdParty::NATURAL, 'lastName' => 'Dupont']);
		$properties = ThirdPartyLib::fillFromDirectory($eThirdParty, $this->request($this->company()));

		$this->assertEquals(['firstNames'], $properties, 'seuls les prénoms manquaient');
		$this->assertEquals('Dupont', $eThirdParty['lastName'], 'le nom posé reste');
		$this->assertEquals('JEANNE LOUISE', $eThirdParty['firstNames'], 'les prénoms viennent de l\'annuaire');

		$eThirdParty = $this->thirdParty(['type' => ThirdParty::LEGAL]);
		$properties = ThirdPartyLib::fillFromDirectory($eThirdParty, $this->request($this->company()));

		$this->assertEquals([], $properties, 'une nature posée que l\'annuaire contredit ne reçoit rien');
		$this->assertEquals(ThirdParty::LEGAL, $eThirdParty['type'], 'et reste');
		$this->assertEquals(NULL, $eThirdParty['lastName'], 'sans nom');

	}

	public function testANameLongerThanItsColumnStaysEmpty(): void {

		[, $max] = ThirdParty::model()->getPropertyRange('lastName');

		$company = $this->company();
		$company['dirigeants'][0]['nom'] = str_repeat('A', $max + 1);

		$eThirdParty = $this->thirdParty();
		$properties = ThirdPartyLib::fillFromDirectory($eThirdParty, $this->request($company));

		$this->assertEquals(['type', 'firstNames'], $properties, 'le nom trop long n\'est pas posé');
		$this->assertEquals(NULL, $eThirdParty['lastName'], 'il reste vide plutôt que coupé');

	}

	public function testTheCreationWritesWhatTheDirectorySays(): void {

		$this->answer($this->company());

		$eThirdParty = $this->createThirdParty(['siren' => self::SIREN]);

		$eThirdPartyRead = ThirdPartyLib::getById($eThirdParty['id']);

		$this->assertEquals([1], $this->calls, 'un appel, hors de toute transaction du code');
		$this->assertEquals(ThirdParty::NATURAL, $eThirdPartyRead['type'], 'la nature est écrite');
		$this->assertEquals('MARTIN', $eThirdPartyRead['lastName'], 'le nom');
		$this->assertEquals('JEANNE LOUISE', $eThirdPartyRead['firstNames'], 'les prénoms');

	}

	public function testTheSiretAloneAsksTheDirectory(): void {

		$this->answer($this->company());

		$eThirdParty = $this->createThirdParty(['siret' => self::SIRET]);

		$this->assertEquals([1], $this->calls, 'un tiers à SIRET seul interroge l\'annuaire');
		$this->assertEquals(ThirdParty::NATURAL, ThirdPartyLib::getById($eThirdParty['id'])['type'], 'et reçoit sa nature');

	}

	public function testASilentDirectoryLeavesTheCreatedThirdParty(): void {

		$this->answer(NULL);

		$eThirdParty = $this->createThirdParty(['siren' => self::SIREN]);

		$eThirdPartyRead = ThirdPartyLib::getById($eThirdParty['id']);

		$this->assertEquals([1], $this->calls, 'l\'annuaire est interrogé');
		$this->assertEquals(TRUE, $eThirdPartyRead->notEmpty(), 'le tiers reste créé');
		$this->assertEquals(self::SIREN, $eThirdPartyRead['siren'], 'tel qu\'il a été saisi');
		$this->assertEquals(NULL, $eThirdPartyRead['type'], 'sans nature');

	}

	public function testADirectoryThatRaisesLeavesTheCreatedThirdParty(): void {

		ThirdPartyLib::$directoryRequest = function(array $params): ?string {
			$this->calls[] = $this->getStack();
			throw new \Exception('Directory down');
		};

		$eThirdParty = $this->createThirdParty(['siren' => self::SIREN]);

		$eThirdPartyRead = ThirdPartyLib::getById($eThirdParty['id']);

		$this->assertEquals([1], $this->calls, 'l\'annuaire a été appelé');
		$this->assertEquals(TRUE, $eThirdPartyRead->notEmpty(), 'create() rend la main, le tiers est écrit');
		$this->assertEquals(NULL, $eThirdPartyRead['type'], 'sans nature');

	}

	public function testWithoutSirenTheDirectoryIsNeverAsked(): void {

		$this->answer($this->company());

		$eThirdParty = $this->createThirdParty([]);

		$this->assertEquals([], $this->calls, 'sans SIREN ni SIRET, aucun appel');
		$this->assertEquals(NULL, ThirdPartyLib::getById($eThirdParty['id'])['type'], 'et rien n\'est posé');

	}

	public function testInATransactionTheDirectoryWaitsForTheCommit(): void {

		$this->answer($this->company());

		$eThirdParty = $this->inCallerTransaction(ThirdParty::model(), function(): ThirdParty {

			$eThirdParty = $this->createThirdParty(['siren' => self::SIREN]);

			$this->assertEquals([], $this->calls, 'aucun appel tant que la transaction de l\'appelant est ouverte');

			return $eThirdParty;

		});

		$this->assertEquals([1], $this->calls, 'un appel à son commit, hors de toute transaction du code');
		$this->assertEquals(ThirdParty::NATURAL, ThirdPartyLib::getById($eThirdParty['id'])['type'], 'la nature est écrite');

	}

	public function testARollBackDropsTheCall(): void {

		$this->answer($this->company());

		$eThirdParty = $this->inCallerTransaction(ThirdParty::model(), fn(): ThirdParty => $this->createThirdParty(['siren' => self::SIREN]), commit: FALSE);

		// Une transaction validée ensuite déclencherait un appel resté en attente
		$this->inCallerTransaction(ThirdParty::model(), fn() => NULL);

		$this->assertEquals([], $this->calls, 'l\'appel est jeté avec le tiers');
		$this->assertEquals(TRUE, ThirdPartyLib::getById($eThirdParty['id'])->empty(), 'qui n\'existe pas');

	}

	/**
	 * Le rappel relirait par son identifiant le tiers de la structure ouverte au commit : sous une autre structure, il
	 * ne fait rien.
	 */
	public function testAnotherStructureOpenAtTheCommitGetsNothing(): void {

		$this->answer($this->company());

		$eStructureOther = \structure\Structure::model()
			->select(['id', 'version', 'type', 'producerType', 'legalCountry', 'legalPostcode'])
			->whereId(\structure\FixtureLib::F2)
			->get();

		if($this->assertDecorPresent($eStructureOther->notEmpty(), 'la structure F2 du décor, ouverte au commit') === FALSE) {
			return;
		}

		[$eThirdParty, $typeOther] = $this->inCallerTransaction(ThirdParty::model(), function() use($eStructureOther): array {

			$eThirdParty = $this->createThirdParty(['siren' => self::SIREN]);

			\structure\StructureLib::connectDatabase($eStructureOther, migrate: FALSE);

			// Sans build() ni create() : l'autre structure reçoit, sous le même identifiant, un tiers que le rappel
			// pourrait relire et compléter, ce qu'aucun geste du produit ne choisit
			ThirdParty::model()
				->whereId($eThirdParty['id'])
				->delete();

			$eThirdPartyOther = new ThirdParty([
				'id' => $eThirdParty['id'],
				'name' => 'Tiers d\'une autre structure '.uniqid(),
				'siren' => self::SIREN,
			]);

			ThirdParty::model()->insert($eThirdPartyOther);

			$typeOther = ThirdParty::model()
				->select('type')
				->whereId($eThirdParty['id'])
				->getValue('type');

			return [$eThirdParty, $typeOther];

		});

		$typeOtherAfter = ThirdParty::model()
			->select('type')
			->whereId($eThirdParty['id'])
			->getValue('type');

		\structure\StructureLib::connectDatabase($this->eStructure, migrate: FALSE);

		$this->assertEquals([], $this->calls, 'aucun appel sous une autre structure');
		$this->assertEquals($typeOther, $typeOtherAfter, 'rien n\'est écrit chez l\'autre structure');
		$this->assertEquals(NULL, ThirdPartyLib::getById($eThirdParty['id'])['type'], 'le tiers reste vide, que la reprise complétera');

	}

	public function testAThirdPartyWithItsNatureIsNotAskedAgain(): void {

		$this->answer($this->company());

		$cases = [
			'une personne morale' => [ThirdParty::LEGAL, NULL],
			'un entrepreneur à diffusion partielle, sans nom' => [ThirdParty::NATURAL, NULL],
			'une personne physique dont seul le nom est posé' => [ThirdParty::NATURAL, 'DUPONT'],
		];

		foreach($cases as $case => [$type, $lastName]) {

			$eThirdParty = $this->createThirdParty([]);

			// Sans build() : la nature n'est pas une propriété de la saisie, le test pose celle qu'un enregistrement
			// antérieur aurait laissée
			$eThirdParty['type'] = $type;
			$eThirdParty['lastName'] = $lastName;
			ThirdPartyLib::update($eThirdParty, ['type', 'lastName']);

			$eThirdParty->build(['siren'], ['siren' => self::SIREN]);
			ThirdPartyLib::update($eThirdParty, ['siren']);

			$eThirdPartyRead = ThirdPartyLib::getById($eThirdParty['id']);

			$this->assertEquals([], $this->calls, $case.', aucun appel');
			$this->assertEquals([$type, $lastName, NULL], [$eThirdPartyRead['type'], $eThirdPartyRead['lastName'], $eThirdPartyRead['firstNames']], $case.', rien ne change');

			$eThirdParty->build(['siren'], ['siren' => NULL]);
			ThirdPartyLib::update($eThirdParty, ['siren']);

		}

	}

	public function testASirenSetLaterAsksTheDirectory(): void {

		$this->answer($this->company());

		$eThirdParty = $this->createThirdParty([]);

		$eThirdParty['name'] = 'Tiers de l\'annuaire renommé '.uniqid();
		ThirdPartyLib::update($eThirdParty, ['name']);

		$this->assertEquals([], $this->calls, 'un enregistrement sans SIREN ni SIRET n\'appelle rien');

		$fw = new \FailWatch();
		$eThirdParty->build(['siren'], ['siren' => self::SIREN]);
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('SIREN refusé : '.json_encode($fw->get())));

		ThirdPartyLib::update($eThirdParty, ['siren']);

		$eThirdPartyRead = ThirdPartyLib::getById($eThirdParty['id']);

		$this->assertEquals([1], $this->calls, 'le SIREN posé après coup interroge l\'annuaire, hors transaction');
		$this->assertEquals(ThirdParty::NATURAL, $eThirdPartyRead['type'], 'la nature est écrite');
		$this->assertEquals('MARTIN', $eThirdPartyRead['lastName'], 'le nom');

	}

	public function testASiretSetAloneLaterAsksTheDirectory(): void {

		$this->answer($this->company());

		$eThirdParty = $this->createThirdParty([]);

		$fw = new \FailWatch();
		$eThirdParty->build(['siret'], ['siret' => self::SIRET]);
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('SIRET refusé : '.json_encode($fw->get())));

		ThirdPartyLib::update($eThirdParty, ['siret']);

		$eThirdPartyRead = ThirdPartyLib::getById($eThirdParty['id']);

		$this->assertEquals([1], $this->calls, 'le SIRET posé seul après coup interroge l\'annuaire, hors transaction');
		$this->assertEquals(NULL, $eThirdPartyRead['siren'], 'sans SIREN enregistré');
		$this->assertEquals(ThirdParty::NATURAL, $eThirdPartyRead['type'], 'la nature est écrite');
		$this->assertEquals('MARTIN', $eThirdPartyRead['lastName'], 'le nom');

	}

	/**
	 * Aucune voie du produit ne crée de tiers sans structure ouverte, mais `create()` le permettait avant l'annuaire et
	 * doit le permettre encore.
	 */
	public function testWithoutConnectedStructureTheCreationAsksNothing(): void {

		$this->answer($this->company());

		$eThirdParty = new ThirdParty();

		$fw = new \FailWatch();

		$eThirdParty->build(['name', 'siren', 'country'], [
			'name' => 'Tiers de l\'annuaire sans structure '.uniqid(),
			'siren' => self::SIREN,
			'country' => $this->eStructure['legalCountry']['id'],
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('tiers du décor refusé : '.json_encode($fw->get())));

		$eStructure = \structure\Structure::getConnected();
		\structure\Structure::resetConnected();

		$exception = NULL;

		try {
			ThirdPartyLib::create($eThirdParty, match: FALSE);
		} catch(\Throwable $exception) {
		} finally {
			\structure\Structure::setConnected($eStructure);
		}

		$this->assertEquals(NULL, $exception?->getMessage(), 'create() rend la main sans structure ouverte');
		$this->assertEquals(TRUE, ThirdPartyLib::getById($eThirdParty['id'])->notEmpty(), 'le tiers est écrit');
		$this->assertEquals([], $this->calls, 'sans appel à l\'annuaire');

	}

	public function testTheDirectoryWritingAsksNothingMore(): void {

		$this->answer($this->company());

		$eThirdParty = $this->createThirdParty([]);

		// Le SIREN est posé sans passer par update(), pour que seul updateFromDirectory() écrive ensuite
		ThirdParty::model()->update($eThirdParty, ['siren' => self::SIREN]);

		$asked = 0;

		$this->inCallerTransaction(ThirdParty::model(), function() use($eThirdParty, &$asked): void {

			ThirdPartyLib::updateFromDirectory($eThirdParty, function(array $params) use(&$asked): ?string {
				$asked++;
				return $this->body($this->company());
			});

		});

		$this->assertEquals(1, $asked, 'l\'annuaire est lu une fois');
		$this->assertEquals([], $this->calls, 'et son écriture n\'en demande pas une seconde, même au commit');
		$this->assertEquals(ThirdParty::NATURAL, ThirdPartyLib::getById($eThirdParty['id'])['type'], 'la nature est écrite');

	}

	/**
	 * La fiche choisit « Personne morale » pendant que l'annuaire répond « personne physique » : le choix est écrit le
	 * premier, et l'annuaire ne le remplace pas.
	 */
	public function testANatureChosenWhileTheDirectoryAnswersIsKept(): void {

		$eThirdParty = $this->createThirdParty([]);

		// Le SIREN est posé sans passer par update(), pour que seul updateFromDirectory() interroge l'annuaire
		ThirdParty::model()->update($eThirdParty, ['siren' => self::SIREN]);

		ThirdPartyLib::updateFromDirectory($eThirdParty, function(array $params) use($eThirdParty): ?string {

			$fw = new \FailWatch();

			$eThirdPartyForm = ThirdPartyLib::getById($eThirdParty['id']);
			$eThirdPartyForm->build(['type'], ['type' => ThirdParty::LEGAL]);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('nature refusée : '.json_encode($fw->get())));

			ThirdPartyLib::update($eThirdPartyForm, ['type']);

			return $this->body($this->company());

		});

		$eThirdPartyRead = ThirdPartyLib::getById($eThirdParty['id']);

		$this->assertEquals(
			[ThirdParty::LEGAL, NULL, NULL],
			[$eThirdPartyRead['type'], $eThirdPartyRead['lastName'], $eThirdPartyRead['firstNames']],
			'la nature choisie sur la fiche reste, sans le nom que l\'annuaire donnait'
		);

		$eThirdPartyRead['type'] = ThirdParty::NATURAL;

		$this->assertFalse(ThirdPartyLib::updateFilledFromDirectory($eThirdPartyRead, ['type']), 'l\'écriture de l\'annuaire sur une nature posée rend FALSE');
		$this->assertEquals(ThirdParty::LEGAL, ThirdPartyLib::getById($eThirdParty['id'])['type'], 'sans rien écrire');

	}

	public function testUnderTestsTheDirectoryIsSilent(): void {

		$this->assertEquals(NULL, (\structure\StructureLib::getCompanyApiRequest())(['q' => self::SIREN]), 'aucun appel ne part sous le lanceur de tests');

		$eThirdParty = $this->createThirdParty(['siren' => self::SIREN]);

		$this->assertEquals(NULL, ThirdPartyLib::getById($eThirdParty['id'])['type'], 'sans réponse posée, le tiers reste vide');

	}

	public function testTheCsvImportAsksOnceCommitted(): void {

		$head = ['name', 'legal_name', 'siret', 'siren', 'country', 'customer_account', 'supplier_account'];

		\Cache::redis()->set(CsvLib::getKey($this->eStructure), CsvLib::convertThirdParties([
			$head,
			['TEST annuaire à SIRET', '', self::SIRET, '', '', '', ''],
			['TEST annuaire à SIREN', '', '', '000000026', '', '', ''],
			['TEST annuaire sans SIREN', '', '', '', '', '', ''],
		]));

		$this->answer($this->company());

		try {
			$created = CsvLib::importThirdParties($this->eStructure, CsvLib::getThirdParties($this->eStructure)['import']);
		} finally {
			CsvLib::resetThirdParties($this->eStructure);
		}

		$this->assertEquals(3, $created, 'les trois lignes sont créées');
		$this->assertEquals([1, 1], $this->calls, 'deux appels, au commit du fichier, aucun dans sa transaction');
		$this->assertEquals(ThirdParty::NATURAL, ThirdPartyLib::getByName('TEST annuaire à SIRET')['type'], 'le tiers dont l\'annuaire répond reçoit sa nature');

	}

	public function testACustomerBecomingAThirdPartyAsksTheDirectory(): void {

		$this->answer($this->company());

		// La transaction d'un import de ventes (`\preaccounting\ImportLib::do()`) ou d'une autoconsommation
		// (`\financialYear\SelfConsumptionLib::write()`), qui créent le tiers d'un client par getOrCreateByCustomer()
		$eThirdParty = $this->inCallerTransaction(\selling\Customer::model(), function(): ThirdParty {

			$eThirdParty = ThirdPartyLib::getOrCreateByCustomer($this->createCustomer(self::SIRET));

			$this->assertEquals([], $this->calls, 'aucun appel dans la transaction de l\'appelant');

			return $eThirdParty;

		});

		$this->assertEquals([1], $this->calls, 'un appel à son commit');
		$this->assertEquals(ThirdParty::NATURAL, ThirdPartyLib::getById($eThirdParty['id'])['type'], 'le tiers du client reçoit sa nature');

	}

	public function testAConfirmedTicketCustomerAsksTheDirectory(): void {

		$this->answer($this->company());

		$eCustomer = $this->createCustomer(self::SIRET);

		ExternalObserverLib::customerConfirmed($eCustomer);

		$eThirdParty = \selling\CustomerLib::getById($eCustomer['id'])['thirdParty'];

		$this->assertEquals([1], $this->calls, 'le client confirmé sur un ticket interroge l\'annuaire');
		$this->assertEquals(ThirdParty::NATURAL, ThirdPartyLib::getById($eThirdParty['id'])['type'], 'son tiers reçoit sa nature');

	}

	public function testACustomerCollisionAsksNothingMore(): void {

		$this->answer($this->company());

		$eThirdParty = $this->createThirdParty(['siret' => self::SIRET]);

		$this->assertEquals([1], $this->calls, 'le tiers du SIRET interroge l\'annuaire à sa création');

		// Le client porte le SIRET d'un tiers qui existe : la création bute sur l'unicité et se rattache à lui
		$this->assertTrue(ThirdPartyLib::createByCustomer($this->createCustomer(self::SIRET))->is($eThirdParty), 'la création refusée rend le tiers du SIRET');
		$this->assertEquals([1], $this->calls, 'sans appel de plus');

	}

	/**
	 * Joue `$run` dans une transaction ouverte par l'appelant du code éprouvé, au-dessus de celle du test, puis la
	 * valide, ou l'annule sous `$commit` à FALSE. Le rollBack() vide la pile, transaction du test comprise : elle est
	 * rouverte pour que tearDown() l'annule.
	 */
	private function inCallerTransaction(\ModuleModel $m, \Closure $run, bool $commit = TRUE): mixed {

		$m->beginTransaction();

		$value = $run();

		if($commit) {
			$m->commit();
		} else {
			$m->rollBack();
			$m->beginTransaction();
		}

		return $value;

	}

	private function createThirdParty(array $values): ThirdParty {

		$eThirdParty = new ThirdParty();

		$fw = new \FailWatch();

		$eThirdParty->build(['name', 'siren', 'siret', 'country'], $values + [
			'name' => 'Tiers de l\'annuaire '.uniqid(),
			'siren' => NULL,
			'siret' => NULL,
			'country' => $this->eStructure['legalCountry']['id'],
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('tiers du décor refusé : '.json_encode($fw->get())));

		ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	private function createCustomer(string $siret): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRO,
			'destination' => \selling\Customer::INDIVIDUAL,
			'commercialName' => 'Client de l\'annuaire '.uniqid(),
			'email' => 'third-party-directory-'.uniqid().'@example.org',
			'siret' => $siret,
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			'thirdParty' => new ThirdParty(),
		]);

		// Sans build() : le formulaire client exige l'adresse et le contact, que le tiers ne lit pas
		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	/**
	 * L'annuaire répond `$company` à chaque appel, ou se tait sous NULL.
	 */
	private function answer(?array $company): void {

		ThirdPartyLib::$directoryRequest = function(array $params) use($company): ?string {
			$this->calls[] = $this->getStack();
			return ($company === NULL) ? NULL : $this->body($company);
		};

	}

	private function getStack(): int {
		return array_sum(array_column(\ModuleModel::getTransactionStates(), 'stack'));
	}

	private function thirdParty(array $values = []): ThirdParty {

		return new ThirdParty($values + [
			'siren' => self::SIREN,
			'siret' => NULL,
			'type' => NULL,
			'lastName' => NULL,
			'firstNames' => NULL,
		]);

	}

	/**
	 * La lecture d'un justificatif nomme un entrepreneur individuel par l'enseigne de son siège, que l'annuaire diffuse
	 * en liste ou en nom commercial (`StructureLib::getSirenName()`, `$brand`) : sa pièce l'imprime au-dessus du nom
	 * de la personne. Une société garde sa raison sociale, et la création d'un tiers, sans `$brand`, le nom légal.
	 */
	public function testAReadIndividualEntrepreneurIsNamedByItsBrand(): void {

		$withBrands = $this->company();
		$withBrands['siege']['liste_enseignes'] = ['GARAGE DU PLATEAU'];

		$withTradeName = $this->company();
		$withTradeName['siege']['liste_enseignes'] = NULL;
		$withTradeName['siege']['nom_commercial'] = 'GARAGE DU CAUSSE';

		$withoutBrand = $this->company();
		$withoutBrand['siege']['liste_enseignes'] = NULL;

		$hidden = $this->company();
		$hidden['siege']['liste_enseignes'] = ['[NON-DIFFUSIBLE]'];

		$company = ['nom_raison_sociale' => 'SARL DU PRE', 'nature_juridique' => '5499'] + $this->company();
		$company['siege']['liste_enseignes'] = ['LE PRE FLEURI'];

		$cases = [
			'un entrepreneur individuel qui a une enseigne' => [$withBrands, 'Garage Du Plateau'],
			'un entrepreneur individuel qui a un nom commercial' => [$withTradeName, 'Garage Du Causse'],
			'un entrepreneur individuel sans enseigne' => [$withoutBrand, 'Jeanne Martin'],
			'un entrepreneur individuel dont l\'enseigne n\'est pas diffusée' => [$hidden, 'Jeanne Martin'],
			'une société qui a une enseigne' => [$company, 'Sarl Du Pre'],
		];

		foreach($cases as $case => [$body, $expected]) {
			$this->assertEquals($expected, \structure\StructureLib::getSirenName(self::SIREN, $this->request($body), brand: TRUE), $case);
		}

		$this->assertEquals('Jeanne Martin', \structure\StructureLib::getSirenName(self::SIREN, $this->request($withBrands)), 'sans $brand, le nom légal de la personne');

	}

	private function request(array $company): \Closure {
		return fn(array $params): ?string => $this->body($company);
	}

	private function body(array $company): string {
		return json_encode(['results' => [$company], 'total_results' => 1, 'page' => 1, 'per_page' => 1, 'total_pages' => 1]);
	}

	private function company(): array {

		return [
			'siren' => self::SIREN,
			'nom_complet' => 'JEANNE MARTIN',
			'nom_raison_sociale' => NULL,
			'nature_juridique' => '1000',
			'statut_diffusion' => 'O',
			'activite_principale' => '01.13Z',
			'nombre_etablissements_ouverts' => 1,
			'siege' => [
				'siret' => self::SIRET,
				'code_postal' => '63450',
				'libelle_commune' => 'SAINT-AMANT-TALLENDE',
			],
			'dirigeants' => [
				['nom' => 'MARTIN', 'prenoms' => 'JEANNE LOUISE', 'annee_de_naissance' => '1980', 'qualite' => NULL, 'type_dirigeant' => 'personne physique'],
			],
		];

	}

	/**
	 * Un entrepreneur individuel à diffusion partielle, dans la forme relevée le 2026-11-29 sur quatre réponses réelles
	 * de l'annuaire : la catégorie et la commune du siège restent diffusées, les noms, l'adresse et l'état civil du
	 * dirigeant valent `[NON-DIFFUSIBLE]`.
	 */
	private function companyPartial(): array {

		$nonDiffusible = '[NON-DIFFUSIBLE]';

		return [
			'siren' => self::SIREN,
			'nom_complet' => $nonDiffusible,
			'nom_raison_sociale' => $nonDiffusible,
			'nature_juridique' => '1000',
			'statut_diffusion' => 'P',
			'activite_principale' => '01.13Z',
			'nombre_etablissements_ouverts' => 1,
			'siege' => [
				'siret' => self::SIRET,
				'adresse' => $nonDiffusible,
				'numero_voie' => $nonDiffusible,
				'libelle_voie' => $nonDiffusible,
				'code_postal' => $nonDiffusible,
				'libelle_commune' => 'SAINT-AMANT-TALLENDE',
				'statut_diffusion_etablissement' => 'P',
			],
			'dirigeants' => [
				['nom' => $nonDiffusible, 'prenoms' => $nonDiffusible, 'annee_de_naissance' => $nonDiffusible, 'date_de_naissance' => $nonDiffusible, 'qualite' => NULL, 'nationalite' => $nonDiffusible, 'type_dirigeant' => 'personne physique'],
			],
		];

	}

}
?>
