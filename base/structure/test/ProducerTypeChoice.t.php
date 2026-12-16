<?php
namespace structure;

/**
 * Le choix de la catégorie par l'utilisateur : le champ unique, la règle qui dit quelle
 * ferme peut encore en changer, et la date qui enregistre que le choix vient de quelqu'un.
 * Chantier fermes-reelles, lot L2.
 *
 * Ce que le lot a posé et que ce fichier éprouve :
 *
 * - l'étape `chosen`, qui refuse une ferme de producteur postée sans catégorie et marque le
 *   groupe qui l'attend ; le formulaire de création la fait choisir avant de s'ouvrir, le profil
 *   et le groupe de formation la proposent en une liste (arbitrage du 2026-09-16) ;
 * - `Structure::acceptUpdateProducerType()`, et le fait que `StructureLib::getPropertiesUpdate()`
 *   en soit le miroir exact — c'est le seul chemin par lequel la règle atteint l'API ;
 * - `producerTypeUpdatedAt`, posée par `StructureLib::create()` et par `StructureLib::update()`,
 *   et **jamais** par l'inscription à la mercuriale, qui présume la catégorie au lieu de la
 *   demander (décision du 2026-09-16) ;
 * - la couture `StructureCommunityLib::getPropertiesShare()`, qui dit une fois pour les deux portes
 *   d'entrée dans un groupe que seule la formation redemande la catégorie.
 *
 * Le décor est semé une fois dans `init()`, hors transaction, puis retrouvé par son nom :
 * `StructureLib::create()` émet un `CREATE DATABASE`, qui valide toute transaction ouverte. Son
 * propriétaire est fictif, en example.org, où rien n'est jamais délivré. Les écritures des
 * contrôles se font dans une transaction annulée aussitôt.
 *
 * Lancement : dev/test package=structure file=ProducerTypeChoice
 */
class ProducerTypeChoiceTest extends \Test {

	/** Un domaine réservé, où rien n'est jamais délivré. */
	const EMAIL_USER = 'zztest.categorie.choix@example.org';
	const EMAIL_SIGNUP = 'zztest.categorie.mercuriale@example.org';

	/** Une ferme de test née du formulaire : c'est la seule catégorie qui accepte encore de changer. */
	const NAME_FARM = 'zzTest catégorie modifiable';

	/** Une ferme née de l'inscription à la mercuriale, dont la catégorie est présumée. */
	const NAME_SIGNUP = 'zzTest catégorie mercuriale';

	/**
	 * Qui peut encore changer de catégorie, catégorie par catégorie et écrite en clair — et non
	 * dérivée de la constante que le contrôle vérifie. Une ferme installée est figée partout
	 * (arbitrage du 2026-09-16), une ferme projet et une ferme école ne se choisissent pas.
	 */
	const OPEN = [
		Structure::REAL => FALSE,
		Structure::TEST => TRUE,
		Structure::LEARNER => TRUE,
		Structure::INSTALLATION => TRUE,
		Structure::PROJECT => FALSE,
		Structure::SCHOOL => FALSE,
		// La ferme de formation porte des données fictives : la passer en REAL les mêlerait aux chiffres.
		Structure::TRAINING => FALSE,
	];

	/** La raison du refus, quand le semis n'a pas pu aller au bout */
	private ?string $seedFailure = NULL;

	private \user\User $eUser;
	private Structure $eStructureFarm;
	private Structure $eStructureSignUp;

	private \user\User $eUserInitial;

	public function init(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		// Une exception qui sort de init() interrompt le fichier sans bilan : elle se garde, et
		// chaque contrôle qui dépend du semis la rend en échec nommé.
		try {

			$this->eUser = $this->seedUser(self::EMAIL_USER);
			$this->eStructureFarm = $this->seedFarm();
			$this->eStructureSignUp = $this->seedSignUp();

		} catch(\Throwable $e) {
			$this->seedFailure = $e->getMessage().' ('.$e->getFile().':'.$e->getLine().')';
		}

		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	public function finalize(): void {
		\user\ConnectionLib::setOnline($this->eUserInitial);
	}

	/**
	 * Les quatre catégories que l'écran propose, postées telles quelles. Le champ `isReal` de
	 * l'ancien formulaire en deux temps est ignoré s'il revient d'un onglet resté ouvert.
	 */
	public function testFieldIsBuilt(): void {

		$cases = [
			'installée' => [['producerType' => Structure::REAL], Structure::REAL],
			'étudiant' => [['producerType' => Structure::LEARNER], Structure::LEARNER],
			'test' => [['producerType' => Structure::TEST], Structure::TEST],
			'installation' => [['producerType' => Structure::INSTALLATION], Structure::INSTALLATION],
			'ancien « oui » posté avec une catégorie' => [['isReal' => '1', 'producerType' => Structure::TEST], Structure::TEST],
		];

		foreach($cases as $label => [$input, $expected]) {

			[$eStructure, $fw] = $this->buildProducer($input);

			$this->assertTrue($fw->ok(), $label.' : accepté ('.json_encode($fw->get()).')');
			$this->assertEquals($expected, $eStructure['producerType'], $label.' : catégorie obtenue');

		}

	}

	/**
	 * Une catégorie absente se refuse par `chosen`, et le refus marque le groupe du champ. Le wrapper est ce qui voyage jusqu'au navigateur, où il
	 * choisit les nœuds `[data-wrapper~=…]` à colorer : c'est donc lui qu'on mesure, et non le
	 * seul nom du refus.
	 */
	public function testMissingAnswerNamesWhatIsMissing(): void {

		$cases = [
			'rien de coché' => [[], 'Structure::producerType.chosen', 'producerType'],
			'ancien « oui » seul' => [['isReal' => '1'], 'Structure::producerType.chosen', 'producerType'],
		];

		foreach($cases as $label => [$input, $failName, $wrapper]) {

			[, $fw] = $this->buildProducer($input);

			$this->assertTrue($fw->has($failName), $label.' : refusé par '.$failName.' ('.json_encode($fw->get()).')');
			$this->assertEquals(FALSE, $fw->has('Structure::producerType.type'), $label.' : et par elle seule, un refus interrompt la chaîne');
			$this->assertEquals(1, $fw->count(), $label.' : un seul refus ('.json_encode($fw->get()).')');

			[$failNameSent, $messageSent, $wrapperSent] = $fw->format()[0];

			$this->assertEquals($failName, $failNameSent, $label.' : le nom envoyé');
			$this->assertEquals($wrapper, $wrapperSent, $label.' : le groupe marqué');
			$this->assertTrue($messageSent !== NULL, $label.' : le refus a un message');

		}

	}

	/**
	 * L'API emprunte le même `build()` que le formulaire : une catégorie postée seule passe, une
	 * catégorie de groupe reste refusée.
	 */
	public function testApiBuildIsUnchanged(): void {

		[$eStructure, $fw] = $this->buildProducer(['producerType' => Structure::TEST]);

		$this->assertTrue($fw->ok(), 'catégorie postée seule acceptée ('.json_encode($fw->get()).')');
		$this->assertEquals(Structure::TEST, $eStructure['producerType'], 'catégorie postée seule gardée');

		[, $fw] = $this->buildProducer(['producerType' => Structure::PROJECT]);

		$this->assertTrue($fw->has('Structure::producerType.type'), 'ferme projet toujours refusée ('.json_encode($fw->get()).')');

	}

	/** La règle d'état, catégorie par catégorie, et la duplication qui la ferme dans tous les cas. */
	public function testAcceptUpdateProducerType(): void {

		foreach(self::OPEN as $producerType => $open) {

			$eStructure = new Structure([
				'type' => Structure::PRODUCER,
				'producerType' => $producerType,
				'creation' => NULL,
			]);

			$this->assertEquals($open, $eStructure->acceptUpdateProducerType(), $producerType.' : changement de catégorie');

			$eStructureDuplicate = new Structure([
				'type' => Structure::PRODUCER,
				'producerType' => $producerType,
				'creation' => Structure::DUPLICATION,
			]);

			$this->assertEquals(FALSE, $eStructureDuplicate->acceptUpdateProducerType(), $producerType.' dupliquée : figée');

		}

		foreach([Structure::COMMUNITY, Structure::SHOP, Structure::AMAP] as $type) {

			$eStructure = new Structure([
				'type' => $type,
				'producerType' => NULL,
				'creation' => NULL,
			]);

			$this->assertEquals(FALSE, $eStructure->acceptUpdateProducerType(), $type.' : pas de catégorie à changer');

		}

	}

	/**
	 * Le miroir, et c'est lui qui compte : `ModuleApi` n'interroge jamais un `accept*` nommé, donc
	 * la règle n'atteint l'API que si la liste de propriétés la lit.
	 */
	public function testPropertiesUpdateMirrorsAccept(): void {

		foreach(self::OPEN as $producerType => $open) {

			foreach([NULL, Structure::DUPLICATION] as $creation) {

				$eStructure = new Structure([
					'type' => Structure::PRODUCER,
					'producerType' => $producerType,
					'creation' => $creation,
					'isLegal' => FALSE,
					'legalCountry' => \user\UserSetting::FR,
					'verifiedCountry' => TRUE,
				]);

				$properties = StructureLib::getPropertiesUpdate()($eStructure);

				$this->assertEquals(
					$eStructure->acceptUpdateProducerType(),
					in_array('producerType', $properties),
					$producerType.' / '.($creation ?? 'création ordinaire').' : la liste suit la règle'
				);

			}

		}

	}

	/**
	 * La date se pose au moment où la catégorie s'écrit, et pas ailleurs : un enregistrement du
	 * profil qui ne porte pas la catégorie ne doit pas prétendre qu'on vient de la choisir.
	 */
	public function testUpdateStampsDateOnlyWithCategory(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		Structure::model()->beginTransaction();

		try {

			$eStructure = $this->getFarm();

			$this->assertEquals(NULL, $eStructure['producerTypeUpdatedAt'], 'la ferme du décor part sans date');

			$eStructure['name'] = self::NAME_FARM.' (renommée)';
			StructureLib::update($eStructure, ['name']);

			$this->assertEquals(NULL, $this->getFarm()['producerTypeUpdatedAt'], 'un enregistrement sans catégorie ne date rien');

			$eStructure['producerType'] = Structure::LEARNER;
			StructureLib::update($eStructure, ['producerType']);

			$eStructureUpdated = $this->getFarm();

			$this->assertEquals(Structure::LEARNER, $eStructureUpdated['producerType'], 'la catégorie est écrite');
			$this->assertTrue($eStructureUpdated['producerTypeUpdatedAt'] !== NULL, 'et datée');

		} finally {
			Structure::model()->rollBack();
		}

	}

	/**
	 * L'inscription à la mercuriale pose REAL sans jamais poser la question : la date reste nulle,
	 * et c'est elle qui permettra à l'équipe de retrouver ces fermes en L3.
	 */
	public function testSignUpPresumesWithoutStamping(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eStructure = Structure::model()
			->select(['producerType', 'producerTypeUpdatedAt'])
			->whereId($this->eStructureSignUp['id'])
			->get();

		$this->assertEquals(Structure::REAL, $eStructure['producerType'], 'catégorie présumée');
		$this->assertEquals(NULL, $eStructure['producerTypeUpdatedAt'], 'présumée, donc jamais datée');

	}

	/**
	 * La couture des deux portes d'entrée dans un groupe : seule la formation redemande la
	 * catégorie, et seulement aux fermes qui peuvent encore en changer.
	 */
	public function testOnlyEducationAsksAgain(): void {

		$communityTypes = [
			Structure::EDUCATION => TRUE,
			Structure::NETWORK => FALSE,
		];

		foreach($communityTypes as $communityType => $asks) {

			$eStructureCommunity = new Structure([
				'type' => Structure::COMMUNITY,
				'communityType' => $communityType,
			]);

			$classCommunity = StructureLib::getCommunityClass($eStructureCommunity);

			foreach(self::OPEN as $producerType => $open) {

				$eStructureProducer = new Structure([
					'type' => Structure::PRODUCER,
					'producerType' => $producerType,
					'creation' => NULL,
				]);

				$this->assertEquals(
					($asks and $open) ? ['producerType'] : [],
					$classCommunity::getPropertiesShare($eStructureProducer),
					$communityType.' / '.$producerType.' : ce que l\'entrée dans le groupe écrit'
				);

			}

		}

	}

	private function buildProducer(array $input): array {

		$eStructure = new Structure(['type' => Structure::PRODUCER]);

		$fw = new \FailWatch();

		$eStructure->build(StructureLib::getPropertiesCreate()($eStructure), $this->getInput() + $input, new \PropertyList('create'));

		return [$eStructure, $fw];

	}

	/** Le POST de `/demarrer/ferme`, dont les deux champs de catégorie sont posés par l'appelant. */
	private function getInput(string $name = self::NAME_FARM): array {

		return [
			'name' => $name,
			'isLegal' => 0,
			'legalEmail' => self::EMAIL_USER,
			'legalCountry' => \user\UserSetting::FR,
			'startedAt' => date('Y'),
			'organic' => Structure::NO,
			'qualities' => [],
		];

	}

	private function getFarm(): Structure {

		return Structure::model()
			->select(Structure::getSelection())
			->whereId($this->eStructureFarm['id'])
			->get();

	}

	private function assertSeed(): bool {

		if($this->seedFailure !== NULL) {
			$this->assertFail('semis du décor refusé : '.$this->seedFailure);
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * Rejoue `ModulePage::doCreate()` sur une ferme de test, puis remet sa date à NULL : le contrôle
	 * des dates a besoin d'une ferme qui n'a pas encore été qualifiée, et la chaîne réelle la date —
	 * c'est précisément ce que `ProducerTypeTest::testRealChainPostsReal()` prouve.
	 */
	private function seedFarm(): Structure {

		$eStructure = Structure::model()
			->select(['id'])
			->whereName(self::NAME_FARM)
			->get();

		if($eStructure->notEmpty()) {
			$this->clearFarmDate($eStructure);
			return $eStructure;
		}

		\user\ConnectionLib::setOnline($this->eUser);

		$eStructure = new Structure([
			'type' => Structure::PRODUCER,
			'owner' => $this->eUser,
		]);

		$fw = new \FailWatch();

		$eStructure->build(StructureLib::getPropertiesCreate()($eStructure), $this->getInput() + ['producerType' => Structure::TEST], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('construction de la ferme refusée : '.json_encode($fw->get())));

		StructureLib::create($eStructure);

		$this->clearFarmDate($eStructure);

		return $eStructure;

	}

	/**
	 * L'état de départ que le produit ne sait pas fabriquer : une ferme choisie mais non datée
	 * n'existe qu'avant L2. Écrit en direct et non par le Lib, qui poserait la date qu'on retire.
	 */
	private function clearFarmDate(Structure $eStructure): void {

		Structure::model()
			->whereId($eStructure['id'])
			->update([
				'producerType' => Structure::TEST,
				'producerTypeUpdatedAt' => NULL
			]);

	}

	/** La chaîne réelle de l'inscription à la mercuriale, contribution posée en session comme le tunnel. */
	private function seedSignUp(): Structure {

		$eStructure = Structure::model()
			->select(['id'])
			->whereName(self::NAME_SIGNUP)
			->get();

		if($eStructure->notEmpty()) {
			return $eStructure;
		}

		$eUser = $this->seedUser(self::EMAIL_SIGNUP);

		\user\ConnectionLib::setOnline($eUser);

		\quotation\ContributeLib::update([
			'structure' => [
				'name' => self::NAME_SIGNUP,
				'legalCountry' => \user\UserSetting::FR,
				'organic' => Structure::NO,
			],
			// Une contribution vide ferait renoncer `createForSignUp()` avant toute création.
			// L'arrêté n'existe pas : `apply()` ne trouve rien et passe, ce qui suffit ici — le
			// contrôle porte sur la catégorie de la ferme, pas sur les prix qui la suivent.
			'prices' => ['0_zztest' => 1.5],
		]);

		try {

			$eStructure = \quotation\ContributeLib::createForSignUp($eUser);

			if($eStructure->empty()) {
				throw new \Exception('createForSignUp() a rendu un élément vide');
			}

			return $eStructure;

		} finally {
			\quotation\ContributeLib::clear();
		}

	}

	private function seedUser(string $email): \user\User {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get();

		if($eUser->notEmpty()) {
			return $eUser;
		}

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Choix',
			'email' => $email,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		\user\UserLib::create($eUser);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création du propriétaire fictif refusée : '.json_encode($fw->get())));

		return \user\UserLib::getById($eUser['id'], \user\User::getSelection());

	}

}
?>
