<?php
namespace amap;

/**
 * Le producteur choisit ses dates parmi celles que le bureau a posées (décidé le 2026-11-20) : les
 * trois routes du panneau s'ouvrent au bureau de l'AMAP et à qui gère la structure qui livre, jugés
 * sur le rattachement que porte l'adresse (`Producer::canUpdateDates()`).
 *
 * Ce qui s'y prouve :
 * 1. le producteur d'une autre AMAP n'ouvre pas les dates d'un rattachement qui n'est pas le sien ;
 * 2. le bureau d'une autre AMAP non plus, quand il ouvre sans peine celles de la sienne ;
 * 3. un producteur retiré de l'AMAP n'ouvre plus les siennes (`acceptUpdate`) ;
 * 4. une date que le producteur ne peut plus retirer (livraison annulée) reste tenue quand il
 *    enregistre sans elle, et une date libre décochée part ;
 * 5. une origine hors de la liste (`ProducerLib::HOLDER_ORIGINS`) ne passe pas : le panneau n'en
 *    porte aucune et l'enregistrement répond comme sur la fiche du bureau, sans recharger ;
 * 6. l'écran du producteur : sans distribution à venir, aucune à choisir ; les dates posées, leur
 *    compte, et le choix ouvert à qui gère la structure, pas à son vendeur ; ses dates choisies,
 *    l'écran les lit, et offre les suivantes comme ajoutées après sa dernière (décidé le 2026-11-21).
 *
 * Décor : `DistributionFixtureTest`, plus l'AMAP sans adhérent (`seedAmapBlank()`), où la structure
 * témoin du décor livre et dont le salarié du décor devient administrateur dans la transaction de
 * la méthode.
 *
 * Lancement : dev/test package=amap file=ProducerChoosesDates
 */
class ProducerChoosesDatesTest extends DistributionFixtureTest {

	public function init(): void {

		parent::init();

		$this->seedAmapBlank();

	}

	public function testAnotherAmapProducerIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$cDistribution = $this->scene();
		$eProducerOther = $this->link($this->producer, $this->amapBlank, self::USER);

		$this->connect($this->userProducer);

		$this->assertEquals(
			$this->refusals(),
			array_column($this->routes($eProducerOther, $cDistribution), 0),
			'le producteur d\'une autre AMAP ouvre une route des dates d\'un rattachement qui n\'est pas le sien'
		);

		$this->assertEquals([], $this->held($eProducerOther), 'un refus a écrit');

	}

	public function testAnotherAmapBureauIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$cDistribution = $this->scene();
		$eProducer = $this->link($this->structureFirst, $this->amap, $this->userProducer);
		$eProducerOther = $this->link($this->producer, $this->amapBlank, self::USER);

		$eStructureAmapBlank = $this->getStructure($this->amapBlank);

		// Le panneau ne s'ouvre que sur une AMAP qui a des dates à venir (`Producer::acceptUpdateDates()`) :
		// le témoin du bureau de l'autre AMAP en demande.
		$this->configure($eStructureAmapBlank);
		$this->season($eStructureAmapBlank);

		// Sans `build()`, qui aurait jugé un formulaire d'invitation : le test veut un administrateur
		// déjà entré au bureau de l'autre AMAP.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($this->userEmployee),
			'structure' => $eStructureAmapBlank,
			'role' => \structure\RoleLib::getOne($eStructureAmapBlank, 'admin'),
			'status' => \structure\Member::IN
		]));

		$this->connect($this->userEmployee);

		$this->assertEquals(
			[\ViewAction::class, NULL],
			$this->executePage('amap/producer:updateHolder', ['id' => $eProducerOther['id']], 'GET'),
			'témoin : le bureau n\'ouvre pas le panneau d\'un producteur de son AMAP'
		);

		$this->assertEquals(
			$this->refusals(),
			array_column($this->routes($eProducer, $cDistribution), 0),
			'le bureau d\'une autre AMAP ouvre une route des dates'
		);

		$this->assertEquals([], $this->held($eProducer), 'un refus a écrit');

	}

	public function testLockedDateIsKept(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$cDistribution = $this->scene();

		if($this->assertDecorPresent($cDistribution->count() > 2, 'trois dates désignables') === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst, $this->amap, $this->userProducer);

		[$eDistributionLocked, $eDistributionFree, $eDistributionKept] = array_values(iterator_to_array($cDistribution->slice(0, 3)));

		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistribution, new \Collection([
			$eDistributionLocked['id'] => $eDistributionLocked,
			$eDistributionFree['id'] => $eDistributionFree,
			$eDistributionKept['id'] => $eDistributionKept
		]));

		// Écrite sans `cancelDelivery()`, comme dans `DistributionHolderTest` : seul l'état compte ici.
		$eDistributionHolder = DistributionHolder::model()
			->select('id')
			->whereProducer($eProducer)
			->whereDistribution($eDistributionLocked)
			->get();
		$eDistributionHolder['status'] = DistributionHolder::CANCELED;
		DistributionHolderLib::update($eDistributionHolder, ['status']);

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->save($eProducer, $cDistribution, [$eDistributionKept['id']], 'producer'),
			'le producteur n\'enregistre pas ses dates'
		);

		$held = [$eDistributionLocked['id'], $eDistributionKept['id']];
		sort($held);

		$this->assertEquals($held, $this->held($eProducer), 'la livraison annulée a été retirée, ou la date libre décochée est restée');

	}

	public function testUnknownOriginIsIgnored(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$cDistribution = $this->scene();
		$eProducer = $this->link($this->structureFirst, $this->amap, $this->userProducer);

		$this->connect($this->userProducer);

		$action = $this->executePageAction('amap/producer:updateHolder', ['id' => $eProducer['id'], 'origin' => 'ailleurs'], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals(
			[NULL, FALSE],
			[$data->origin, str_contains(new DistributionUi()->updateHolder($data->e, $data->calendar, $data->origin)->body, 'name="origin"')],
			'une origine hors de la liste passe dans le panneau'
		);

		$this->assertEquals(
			[\ViewAction::class, NULL],
			$this->save($eProducer, $cDistribution, [$cDistribution->first()['id']], 'ailleurs'),
			'une origine hors de la liste recharge l\'écran ou fait échouer l\'enregistrement'
		);

	}

	public function testArchivedProducerIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$cDistribution = $this->scene();
		$eProducer = $this->link($this->structureFirst, $this->amap, $this->userProducer);

		ProducerLib::archive($eProducer);

		$this->connect($this->userProducer);

		$this->assertEquals(
			array_fill(0, 3, [\NotExpectedAction::class, 'acceptUpdate']),
			$this->routes($eProducer, $cDistribution),
			'un producteur retiré de l\'AMAP ouvre encore une route de ses dates'
		);

		$this->assertEquals([], $this->held($eProducer), 'un refus a écrit');

	}

	public function testProducerScreen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducer = $this->link($this->structureFirst, $this->amap, $this->userProducer);

		$this->addSeller();

		$this->connect($this->userProducer);

		$data = $this->producerScreen($eProducer);

		$this->assertEquals(
			[0, TRUE, FALSE],
			[$data->eProducer['distributionsDesignable'], $data->cDistributionHeld->empty(), $data->eProducer->assertUpdateDates()],
			'sans distribution à venir, l\'écran en compte, ou offre d\'en choisir'
		);

		$this->connect(self::USER);

		$cDistribution = $this->scene();

		$this->connect($this->userEmployee);

		$data = $this->producerScreen($eProducer);

		$this->assertEquals(
			[$cDistribution->count(), FALSE],
			[$data->eProducer['distributionsDesignable'], $data->eProducer->assertUpdateDates()],
			'le vendeur ne lit pas les dates à choisir, ou peut les choisir'
		);

		$this->connect($this->userProducer);

		$data = $this->producerScreen($eProducer);

		$this->assertEquals(
			[$cDistribution->count(), TRUE],
			[$data->eProducer['distributionsDesignable'], $data->eProducer->assertUpdateDates()],
			'les dates posées, le producteur ne peut pas choisir les siennes'
		);

		// L'attribut qui mène au panneau avec l'origine de l'écran : c'est elle qui le recharge.
		$this->assertTrue(
			str_contains(DistributionUi::getHeldNoDate($data->eProducer, $data->cDistributionDesignable), DistributionUi::urlUpdateHolder($eProducer).'&origin=producer'),
			'le geste du producteur ne mène pas au panneau avec l\'origine de l\'écran'
		);

		$this->assertEquals([\ReloadAction::class, NULL], $this->save($eProducer, $cDistribution, [$cDistribution->first()['id']], 'producer'), 'le producteur n\'enregistre pas ses dates');

		$data = $this->producerScreen($eProducer);

		$this->assertEquals(
			[1, array_slice($cDistribution->getIds(), 1)],
			[$data->cDistributionHeld->count(), $data->cDistributionAdded->getIds()],
			'ses dates choisies, l\'écran ne les lit pas, ou n\'offre pas les suivantes comme ajoutées'
		);

	}

	/**
	 * Ce que la page de l'AMAP côté producteur prépare, sans la vue. La liste des AMAP de la structure
	 * est mémoïsée par processus (`ProducerLib::getMemorizedByProducer()`) : sans l'oublier, l'écran
	 * relirait le rattachement d'avant.
	 */
	private function producerScreen(Producer $eProducer): \stdClass {

		$this->forgetSeed();

		$action = $this->executePageAction('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'], [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** L'AMAP du décor, son calendrier réglé et des dates rendues désignables. */
	private function scene(): \Collection {

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure);
		$this->season($eStructure);

		return DistributionLib::getUpcomingByAmap($eStructure);

	}

	/** Un rattachement actif de `$structure` à `$amap`, relu avec sa sélection. */
	private function link(int $structure, int $amap, int $user): Producer {

		$eProducer = new Producer([
			'amap' => $this->getStructure($amap),
			'producer' => $this->getStructure($structure),
			'user' => $this->getUser($user)
		]);

		ProducerLib::create($eProducer);

		return Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducer['id'])
			->get();

	}

	/** Ce que rendent les trois routes du panneau, ouverture, calendrier et enregistrement. */
	private function routes(Producer $eProducer, \Collection $cDistribution): array {

		return [
			$this->executePage('amap/producer:updateHolder', ['id' => $eProducer['id'], 'origin' => 'producer'], 'GET'),
			$this->executePage('amap/producer:getDatesCalendar', ['id' => $eProducer['id']] + $this->postedPeriod($cDistribution), 'GET'),
			$this->save($eProducer, $cDistribution, [$cDistribution->first()['id']], 'producer')
		];

	}

	/**
	 * Qui ne gère ni l'AMAP ni la ferme du rattachement ne l'ouvre pas : le rattachement est introuvable. La classe
	 * seule se compare, le second terme d'une page introuvable étant le texte de l'erreur.
	 */
	private function refusals(): array {
		return array_fill(0, 3, \NotExistsAction::class);
	}

	/** Le geste du panneau par l'adresse du produit, sur la période de toute la saison. */
	private function save(Producer $eProducer, \Collection $cDistribution, array $distributions, string $origin): array {

		return $this->executePage('amap/producer:doUpdateHolder', [
			'id' => $eProducer['id'],
			'distributions' => $distributions,
			'origin' => $origin
		] + $this->postedPeriod($cDistribution));

	}

	/** Sans rythme, la période que le panneau poste toujours, ici toute la saison. */
	private function postedPeriod(\Collection $cDistribution): array {
		return ['datesFrequency' => '', 'datesStartAt' => $cDistribution->first()['shopDate']['deliveryDate'], 'datesEndAt' => $cDistribution->last()['shopDate']['deliveryDate']];
	}

	private function held(Producer $eProducer): array {

		$held = DistributionHolderLib::getDistributionIdsByProducer($eProducer, DistributionHolder::getStatusesDesignated());
		sort($held);

		return $held;

	}

}
?>
