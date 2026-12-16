<?php
namespace amap;

/**
 * Le panneau qui désigne une personne chez plusieurs producteurs, ouvert par le bouton de la tête de
 * la page des référents.
 *
 * Ce qui s'y prouve :
 * 1. une personne devient référente de chaque producteur coché qu'elle ne suivait pas, en un envoi, et
 *    le producteur qu'elle suit déjà est écarté sans refuser le lot ; un seul ajout garde le message du
 *    panneau d'un producteur ;
 * 2. rien coché, ou rien que des producteurs déjà suivis, est refusé en phrase, et rien n'est écrit ;
 * 3. la personne doit être adhérente de l'AMAP avec un compte, comme sur le panneau d'un producteur ;
 * 4. le producteur d'une autre AMAP est refusé à un compte du bureau des deux, et le producteur
 *    retiré de l'AMAP est refusé ; dans les deux cas, aucune ligne du lot n'est écrite ;
 * 5. le panneau, la complétion et l'envoi restent au bureau : un adhérent de l'AMAP n'y entre pas ;
 * 6. la complétion ne propose que les adhérents de l'AMAP du panneau, ceux qui suivent déjà un
 *    producteur compris.
 *
 * Décor : celui de `ReferentPageTest`, une seconde AMAP possédée par le compte du bureau, sous le
 * même nom pour ne semer qu'une structure dans la base de dev.
 *
 * Lancement : dev/test package=amap file=ReferentCollection
 */
class ReferentCollectionTest extends SubscriptionFixtureTest {

	const NAME_AMAP_SECOND = 'zzTest L\'AMAP des Coteaux 🌾';

	protected int $amapSecond;

	/** La raison du refus du semis propre à ce fichier, rendue par assertFixtures(). */
	private ?string $secondFailure = NULL;

	public function init(): void {

		parent::init();

		$eUserInitial = \user\ConnectionLib::getOnline();

		try {
			$this->amapSecond = $this->seedStructure(\structure\Structure::AMAP, self::NAME_AMAP_SECOND, $this->getUser(self::USER))['id'];
		} catch(\Throwable $e) {
			$this->secondFailure = $e->getMessage().' ('.$e->getFile().':'.$e->getLine().')';
		}

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($eUserInitial);

	}

	protected function assertFixtures(): bool {

		if(parent::assertFixtures() === FALSE) {
			return FALSE;
		}

		if($this->secondFailure !== NULL) {
			$this->assertFail('semis de la seconde AMAP refusé : '.$this->secondFailure);
			return FALSE;
		}

		return TRUE;

	}

	public function testCreatesAtSeveralProducers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eProducerMain = $this->link($this->producer);
		$eProducerFirst = $this->link($this->structureFirst);
		$eProducerSecond = $this->link($this->structureSecond);

		$eUserEmployee = $this->getUser($this->userEmployee);

		$this->customer($eStructureAmap, 'Salarié', $eUserEmployee);

		$eReferentFirst = $this->designate($eProducerFirst, $eUserEmployee);

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/referent:doCreateCollection', [
			'amap' => $this->amap,
			'user' => $eUserEmployee['id'],
			'producers' => [$eProducerMain['id'], $eProducerFirst['id'], $eProducerSecond['id']]
		]);

		$cReferent = $this->referents($eUserEmployee, $eStructureAmap);

		$this->assertEquals(
			[\ReloadAction::class, 'Referent::createdCollection'],
			[$action === NULL ? NULL : $action::class, $this->reloadProperty($action, 'fqn')],
			'deux producteurs ajoutés rendent le message à plusieurs'
		);

		$this->assertEquals(
			$this->sorted([$eProducerMain['id'], $eProducerFirst['id'], $eProducerSecond['id']]),
			$this->sorted($cReferent->getColumnCollection('producer')->getIds()),
			'la personne suit les trois producteurs, une fois chacun'
		);

		$this->assertTrue($cReferent->offsetExists($eReferentFirst['id']), 'la désignation qui existait reste la même ligne');

		$this->assertEquals(
			$this->sorted(array_map(fn(int $id) => '#amap-referent-'.$id, array_values(array_diff($cReferent->getIds(), [$eReferentFirst['id']])))),
			$this->sorted($this->reloadProperty($action, 'highlight') ?? []),
			'l\'écran éclaire les deux désignations ajoutées, et elles seules'
		);

		$eUserProducer = $this->getUser($this->userProducer);

		$this->customer($eStructureAmap, 'Producteur', $eUserProducer);

		$this->connect(self::USER);

		$this->assertEquals(
			[\ReloadAction::class, 'Referent::created', NULL],
			$this->actionOutcome('amap/referent:doCreateCollection', [
				'amap' => $this->amap,
				'user' => $eUserProducer['id'],
				'producers' => [$eProducerMain['id']]
			]),
			'un seul producteur ajouté garde le message du panneau d\'un producteur'
		);

	}

	public function testRefusesNothingToAdd(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eProducerFirst = $this->link($this->structureFirst);
		$eProducerSecond = $this->link($this->structureSecond);

		$eUserEmployee = $this->getUser($this->userEmployee);

		$this->customer($eStructureAmap, 'Salarié', $eUserEmployee);

		$this->designate($eProducerFirst, $eUserEmployee);
		$this->designate($eProducerSecond, $eUserEmployee);

		$this->connect(self::USER);

		$this->assertEquals(
			[
				[\FailAction::class, 'Referent::producers.check', NULL],
				[\FailAction::class, 'Referent::producers.check', NULL]
			],
			[
				$this->actionOutcome('amap/referent:doCreateCollection', [
					'amap' => $this->amap,
					'user' => $eUserEmployee['id'],
					'producers' => [$eProducerFirst['id'], $eProducerSecond['id']]
				]),
				$this->actionOutcome('amap/referent:doCreateCollection', [
					'amap' => $this->amap,
					'user' => $eUserEmployee['id']
				])
			],
			'des producteurs tous suivis, ou aucun coché, sont refusés en phrase'
		);

		$this->assertEquals(2, $this->referents($eUserEmployee, $eStructureAmap)->count(), 'un envoi refusé n\'a rien écrit');

	}

	public function testRefusesUndesignableUser(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eProducerFirst = $this->link($this->structureFirst);
		$eProducerSecond = $this->link($this->structureSecond);

		// Le compte du producteur n'est pas adhérent de cette AMAP : `designable` le refuse.
		$eUserProducer = $this->getUser($this->userProducer);

		$this->connect(self::USER);

		$this->assertEquals(
			[
				[\FailAction::class, 'Referent::user.designable', NULL],
				[\FailAction::class, 'Referent::user.check', NULL]
			],
			[
				$this->actionOutcome('amap/referent:doCreateCollection', [
					'amap' => $this->amap,
					'user' => $eUserProducer['id'],
					'producers' => [$eProducerFirst['id'], $eProducerSecond['id']]
				]),
				$this->actionOutcome('amap/referent:doCreateCollection', [
					'amap' => $this->amap,
					'producers' => [$eProducerFirst['id'], $eProducerSecond['id']]
				])
			],
			'une personne qui n\'est pas adhérente avec un compte, ou personne, est refusée en phrase'
		);

		$this->assertEquals(0, $this->referents($eUserProducer, $eStructureAmap)->count(), 'le refus n\'a rien écrit');

	}

	public function testStaysInItsAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eProducerFirst = $this->link($this->structureFirst);
		$eProducerSecond = $this->link($this->structureSecond);

		// Le même compte au bureau des deux AMAP (propriétaire de la seconde, `init()`), et la personne
		// adhérente de la première seulement : seule la borne d'AMAP de la route refuse le lot.
		$eProducerElsewhere = new Producer([
			'amap' => $this->getStructure($this->amapSecond),
			'producer' => $this->getStructure($this->structureSecond),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducerElsewhere, $this->getUser($this->userProducer));

		$eUserEmployee = $this->getUser($this->userEmployee);

		$this->customer($eStructureAmap, 'Salarié', $eUserEmployee);

		$this->connect(self::USER);

		$this->assertEquals(
			// `executePage()` ne garde que le mot qui suit « can not validate » : `property`, de
			// `validateProperty('amap')`, la seule borne qui porte ce mot sur cette route.
			[\NotExpectedAction::class, 'property'],
			$this->executePage('amap/referent:doCreateCollection', [
				'amap' => $this->amap,
				'user' => $eUserEmployee['id'],
				'producers' => [$eProducerFirst['id'], $eProducerElsewhere['id']]
			]),
			'le producteur d\'une autre AMAP passe, pour un compte du bureau des deux'
		);

		ProducerLib::archive($eProducerSecond);

		$this->assertEquals(
			[\NotExpectedAction::class, 'acceptCreate'],
			$this->executePage('amap/referent:doCreateCollection', [
				'amap' => $this->amap,
				'user' => $eUserEmployee['id'],
				'producers' => [$eProducerFirst['id'], $eProducerSecond['id']]
			]),
			'un producteur retiré de l\'AMAP reçoit un référent'
		);

		$this->assertEquals(
			[0, 0],
			[
				$this->referents($eUserEmployee, $eStructureAmap)->count(),
				Referent::model()->whereUser($eUserEmployee)->whereProducer($eProducerElsewhere)->count()
			],
			'un lot refusé a écrit une de ses lignes'
		);

	}

	public function testStaysWithBureau(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eProducerFirst = $this->link($this->structureFirst);

		$eUserEmployee = $this->getUser($this->userEmployee);

		$this->customer($eStructureAmap, 'Salarié', $eUserEmployee);

		// Un adhérent référent d'un producteur, qui n'est pas du bureau.
		$this->designate($eProducerFirst, $eUserEmployee);

		$this->connect($this->userEmployee);

		$this->assertEquals(
			[
				[\NotAllowedAction::class, 'canManage'],
				[\NotAllowedAction::class, 'canManage'],
				[\NotAllowedAction::class, 'canManage']
			],
			[
				$this->executePage('amap/referent:createCollection', ['amap' => $this->amap], 'GET'),
				$this->executePage('amap/referent:queryCollection', ['amap' => $this->amap, 'query' => '']),
				$this->executePage('amap/referent:doCreateCollection', [
					'amap' => $this->amap,
					'user' => $eUserEmployee['id'],
					'producers' => [$eProducerFirst['id']]
				])
			],
			'un adhérent qui n\'est pas du bureau ouvre le panneau, la complétion ou l\'envoi'
		);

	}

	public function testQueryStaysInItsAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eProducerFirst = $this->link($this->structureFirst);

		$eUserEmployee = $this->getUser($this->userEmployee);
		$eUserProducer = $this->getUser($this->userProducer);

		$eCustomerEmployee = $this->customer($eStructureAmap, 'Salarié', $eUserEmployee);
		$eCustomerElsewhere = $this->customer($this->getStructure($this->amapSecond), 'Producteur', $eUserProducer);

		$this->designate($eProducerFirst, $eUserEmployee);

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/referent:queryCollection', ['amap' => $this->amap, 'query' => '']);

		if($this->assertDecorPresent($action instanceof \ViewAction, 'la complétion rend sa vue au bureau') === FALSE) {
			return;
		}

		$customers = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->cCustomer->getIds();

		$this->assertEquals(
			[TRUE, FALSE],
			[in_array($eCustomerEmployee['id'], $customers, TRUE), in_array($eCustomerElsewhere['id'], $customers, TRUE)],
			'la complétion propose l\'adhérent qui suit déjà un producteur, et jamais celui d\'une autre AMAP'
		);

	}

	private function designate(Producer $eProducer, \user\User $eUser): Referent {

		$eReferent = new Referent(['producer' => $eProducer, 'user' => $eUser]);

		// Sans `build()` : ce fichier pèse le panneau à plusieurs producteurs, pas celui d'un seul.
		ReferentLib::create($eReferent);

		return $eReferent;

	}

	/** Les désignations d'une personne chez les producteurs d'une AMAP, indexées par identifiant. */
	private function referents(\user\User $eUser, \structure\Structure $eStructureAmap): \Collection {

		return Referent::model()
			->select(['id', 'producer'])
			->join(Producer::model(), 'm1.producer = m2.id')
			->where('m1.user', $eUser)
			->where('m2.amap', $eStructureAmap)
			->getCollection(index: 'id');

	}

	private function reloadProperty(?\Action $action, string $property): mixed {

		if($action instanceof \ReloadAction === FALSE) {
			return NULL;
		}

		return new \ReflectionProperty(\ReloadAction::class, $property)->getValue($action);

	}

	private function sorted(array $values): array {

		sort($values);

		return $values;

	}

}
?>
