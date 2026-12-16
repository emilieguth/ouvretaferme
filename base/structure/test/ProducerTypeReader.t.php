<?php
namespace structure;

/**
 * Les cinq lecteurs de `producerType` qui ouvrent une fonction du produit à une ferme : rattachement
 * à un groupe, fermes partageables, `hasProducerByUser()`, proposition à une AMAP, et le repère
 * comptable de la page d'accueil. Chantier fermes-reelles, lot L1, correction n°4 de l'architecte.
 *
 * Tous lisaient `producerType === REAL` pour dire « ni ferme projet ni ferme école ». Tant que
 * toutes les fermes étaient REAL, les deux lectures se confondaient. Depuis L1, la duplication pose
 * TEST, et L2 ouvre LEARNER et INSTALLATION au choix. Le besoin (§8) dit qu'aucun droit ni aucune
 * fonction ne change selon la catégorie : les lecteurs écartent donc
 * `StructureSetting::PRODUCER_TYPES_COLLECTIVE` au lieu d'exiger REAL. Une ferme d'apprenant doit
 * pouvoir rejoindre son groupe de formation.
 *
 * Chaque contrôle parcourt les sept catégories de `OPEN`, écrites en clair et non dérivées de la
 * constante qu'elles vérifient. La ferme du décor naît TEST par le formulaire, et non par une
 * duplication qui coûterait environ un million d'ids à chaque semis : aucun lecteur ne lit
 * `creation`. Chaque autre catégorie est posée sur sa ligne dans une transaction annulée
 * aussitôt, pour isoler le filtre : une ferme école ou projet administrée par l'utilisateur n'est
 * pas un état du produit, et le contrôle ne dit rien d'autre que ce que le filtre lit.
 *
 * Le décor est semé une fois dans `init()`, hors transaction, puis retrouvé par son nom.
 * `StructureLib::create()` émet un `CREATE DATABASE`, qui valide toute transaction ouverte. Un
 * utilisateur fictif, en example.org, administre la ferme, le groupe et l'AMAP, et rien d'autre :
 * c'est ce qui permet à `hasProducerByUser()` de ne répondre que sur la ferme du décor.
 *
 * Lancement : dev/test package=structure file=ProducerTypeReader
 */
class ProducerTypeReaderTest extends \Test {

	const EMAIL_USER = 'zztest.categorie.lecteur@example.org';

	const NAME_FARM = 'zzTest ferme de test lectrice';
	const NAME_COMMUNITY = 'zzTest groupe de formation lecteur';
	const NAME_AMAP = 'zzTest AMAP lectrice';

	/** Ce que chaque catégorie ouvre : tout, sauf à la ferme projet d'un groupe et à la ferme école. */
	const OPEN = [
		Structure::REAL => TRUE,
		Structure::TEST => TRUE,
		Structure::LEARNER => TRUE,
		Structure::INSTALLATION => TRUE,
		Structure::PROJECT => FALSE,
		Structure::SCHOOL => FALSE,
		Structure::TRAINING => TRUE,
	];

	/** La raison du refus, quand le semis n'a pas pu aller au bout */
	private ?string $seedFailure = NULL;

	private \user\User $eUser;
	private Structure $eStructureFarm;
	private Structure $eStructureCommunity;
	private Structure $eStructureAmap;

	private \user\User $eUserInitial;

	public function init(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		// Une exception qui sort de init() interrompt le fichier sans bilan : elle se garde, et
		// chaque contrôle la rend en échec nommé.
		try {

			$this->eUser = $this->seedUser();
			$this->eStructureFarm = $this->seedStructure(Structure::PRODUCER, self::NAME_FARM, ['producerType' => Structure::TEST]);
			$this->eStructureCommunity = $this->seedStructure(Structure::COMMUNITY, self::NAME_COMMUNITY, ['communityType' => Structure::EDUCATION]);
			$this->eStructureAmap = $this->seedStructure(Structure::AMAP, self::NAME_AMAP, []);

		} catch(\Throwable $e) {
			$this->seedFailure = $e->getMessage().' ('.$e->getFile().':'.$e->getLine().')';
		}

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	public function finalize(): void {
		\user\ConnectionLib::setOnline($this->eUserInitial);
	}

	/** Le point de départ de tous les autres contrôles : la ferme du décor est en base en TEST. */
	public function testFarmIsTest(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->assertEquals(Structure::TEST, $this->getFarm()['producerType'], 'ferme du décor en TEST');

	}

	/** `AffiliationLib::create()` : la ferme d'apprenant rejoint son groupe de formation. */
	public function testAffiliation(): void {

		$this->forEachCategory(function(string $producerType, bool $open, Structure $eStructureFarm) {

			$fw = new \FailWatch();

			AffiliationLib::create(new Affiliation([
				'user' => $this->eUser,
				'structureProducer' => $eStructureFarm,
				'structureCommunity' => $this->eStructureCommunity,
				'contributesQuotation' => TRUE
			]));

			$affiliated = Affiliation::model()
				->whereStructureProducer($eStructureFarm)
				->whereStructureCommunity($this->eStructureCommunity)
				->exists();

			if($open) {
				$this->assertTrue($fw->ok(), $producerType.' : rattachement accepté ('.json_encode($fw->get()).')');
				$this->assertTrue($affiliated, $producerType.' : rattachement écrit');
			} else {
				$this->assertTrue($fw->has('Affiliation::structureProducer.check'), $producerType.' : rattachement refusé ('.json_encode($fw->get()).')');
				$this->assertFalse($affiliated, $producerType.' : rien d\'écrit');
			}

		});

	}

	/** `StructureLib::getShareableByUser()` : la liste des fermes que l'écran du groupe propose. */
	public function testShareable(): void {

		$this->forEachCategory(function(string $producerType, bool $open, Structure $eStructureFarm) {

			$cStructure = StructureLib::getShareableByUser($this->eUser, $this->eStructureCommunity);

			$this->assertEquals($open, $cStructure->offsetExists($eStructureFarm['id']), $producerType.' : proposée au partage');

		});

	}

	/** `StructureLib::hasProducerByUser()` : l'utilisateur n'a pas d'autre ferme que celle du décor. */
	public function testHasProducer(): void {

		$this->forEachCategory(function(string $producerType, bool $open) {
			$this->assertEquals($open, StructureLib::hasProducerByUser($this->eUser), $producerType.' : compte comme ferme de l\'utilisateur');
		});

	}

	/**
	 * `amap\ProducerLib::prepareCreate()` : une ferme TEST est proposée à l'AMAP, une ferme projet
	 * ne l'est pas, et `hasProducer` suit la même règle.
	 */
	public function testAmapProducer(): void {

		$this->forEachCategory(function(string $producerType, bool $open, Structure $eStructureFarm) {

			$eProducer = new \amap\Producer([
				'amap' => $this->eStructureAmap,
				'user' => $this->eUser
			]);

			\amap\ProducerLib::prepareCreate($eProducer);

			$this->assertEquals($open, $eProducer['cStructureJoinable']->offsetExists($eStructureFarm['id']), $producerType.' : proposée à l\'AMAP');
			$this->assertEquals($open, $eProducer['hasProducer'], $producerType.' : hasProducer');

		});

	}

	/**
	 * `company\CompanyLib::hasOwnedStructureWithoutHistory()` : la ferme du décor n'a aucun exercice,
	 * donc la réponse ne dépend que du filtre. Le lot L6 reviendra sur ce lecteur.
	 */
	public function testCompanyWithoutHistory(): void {

		$this->forEachCategory(function(string $producerType, bool $open, Structure $eStructureFarm) {

			$this->assertEquals($open, \company\CompanyLib::hasOwnedStructureWithoutHistory(new \Collection([$eStructureFarm['id'] => $eStructureFarm])), $producerType.' : ferme sans historique');

		});

	}

	/**
	 * Pose chaque catégorie sur la ferme du décor, connecte son administrateur et lance le contrôle,
	 * puis annule. `rollBack()` vide toute la pile sans point de reprise
	 * (`framework/core/Module.php:1900`) : la transaction s'ouvre et se ferme donc ici, une par
	 * catégorie. Les mémoïsations de processus sont purgées de part et d'autre, pour qu'aucune
	 * catégorie ne lise l'état de la précédente.
	 */
	private function forEachCategory(\Closure $check): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		foreach(self::OPEN as $producerType => $open) {

			Structure::model()->beginTransaction();

			try {

				$eStructureFarm = $this->getFarm();
				$eStructureFarm['producerType'] = $producerType;

				Structure::model()
					->select(['producerType'])
					->update($eStructureFarm);

				$this->forgetSeed();

				\user\ConnectionLib::setOnline($this->eUser);

				$check($producerType, $open, $this->getFarm());

			} finally {

				Structure::model()->rollBack();

				$this->forgetSeed();

				\user\ConnectionLib::setOnline($this->eUserInitial);

			}

		}

	}

	private function assertSeed(): bool {

		if($this->seedFailure !== NULL) {
			$this->assertFail('semis du décor refusé : '.$this->seedFailure);
			return FALSE;
		}

		return TRUE;

	}

	private function getFarm(): Structure {

		return Structure::model()
			->select(Structure::getSelection())
			->whereId($this->eStructureFarm['id'])
			->get();

	}

	/**
	 * ⚠️ Le semis et chaque catégorie remplissent des mémoïsations de processus (les adhésions du
	 * connecté, la catégorie par structure, les fonctionnalités) que le contrôle suivant lirait
	 * comme si elles venaient de la base. Aucune de ces classes n'offre de purge : chaque statique
	 * reprend sa valeur de départ, comme dans `amap\AmapFixtureTest::forgetSeed()`.
	 */
	private function forgetSeed(): void {

		foreach([Structure::class, ConfigurationLib::class, FeatureLib::class, MemberLib::class] as $class) {

			foreach(new \ReflectionClass($class)->getProperties(\ReflectionProperty::IS_STATIC) as $property) {

				if($property->getDeclaringClass()->getName() === $class and $property->hasDefaultValue()) {
					$property->setValue(NULL, $property->getDefaultValue());
				}

			}

		}

	}

	/** Rejoue `ModulePage::doCreate()` au nom de l'utilisateur du décor, comme le formulaire. */
	private function seedStructure(string $type, string $name, array $input): Structure {

		$eStructure = Structure::model()
			->select(Structure::getSelection())
			->whereName($name)
			->get();

		if($eStructure->notEmpty()) {
			return $eStructure;
		}

		\user\ConnectionLib::setOnline($this->eUser);

		$eStructure = new Structure(['type' => $type, 'owner' => $this->eUser]);

		$fw = new \FailWatch();

		$eStructure->build(StructureLib::getPropertiesCreate()($eStructure), $input + [
			'name' => $name,
			'isLegal' => 0,
			'legalEmail' => self::EMAIL_USER,
			'legalCountry' => \user\UserSetting::FR,
			'startedAt' => date('Y'),
			'organic' => Structure::NO,
			'qualities' => [],
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création de « '.$name.' » refusée : '.json_encode($fw->get())));

		StructureLib::create($eStructure);

		return Structure::model()
			->select(Structure::getSelection())
			->whereId($eStructure['id'])
			->get();

	}

	/** Retrouvé par son adresse, que la contrainte d'unicité de `user.email` rend sûre. */
	private function seedUser(): \user\User {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::EMAIL_USER)
			->get();

		if($eUser->notEmpty()) {
			return $eUser;
		}

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Lecteur de catégorie',
			'email' => self::EMAIL_USER,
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

}
?>
