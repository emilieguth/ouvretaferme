<?php
namespace amap;

/**
 * Les ventes d'AMAP qu'un producteur sans informations légales ne verra pas passer livrées : la ligne
 * de son accueil (`DashboardLib::getLegal()`) et le bloc de ses écrans AMAP qui la lit.
 *
 * Ce qui s'y prouve, l'horloge figée par `setClock()` :
 * 1. une structure qui a ses informations, ou qui ne se déclare pas juridique, n'a pas de ligne ;
 * 2. avant la première date, la ligne compte les ventes de la prochaine date seule, sans retard, et
 *    le jour même de la distribution elle dit encore « à venir » ;
 * 3. après, elle compte les ventes de toutes les dates passées, l'échéance à la plus ancienne et le
 *    retard compté depuis elle, et entre deux dates, celles de la date passée seule ;
 * 4. une distribution déplacée se range selon son nouveau jour ;
 * 5. une vente annulée et une distribution annulée ne se comptent pas ;
 * 6. un producteur retiré de sa seule AMAP garde sa ligne tant que ses ventes restent bloquées, par
 *    le moteur de l'accueil, et la perd dès que ses informations sont remplies ;
 * 7. la ligne compte ce que la tâche de nuit livre une fois les informations remplies ;
 * 8. la liste de ses AMAP et la page d'une AMAP lisent la ligne de son accueil, ce qui manque compris,
 *    hors du compteur « À traiter » ;
 * 9. une ferme école, qui refuse le formulaire, ne donne ni le bloc ni la ligne à ses membres, ni le
 *    bloc aux comptes qu'elle ouvre.
 *
 * Décor : `SubscriptionFixtureTest`, deux adhérents engagés sur le contrat du premier producteur, dans
 * la transaction de chaque méthode, et l'AMAP sans adhérent (`seedAmapBlank()`).
 *
 * Lancement : dev/test package=amap file=ProducerLegal
 */
class ProducerLegalTest extends SubscriptionFixtureTest {

	const CLOCK_SEASON = '2026-06-01 10:00:00';

	/** Ce que `unlegalize()` laisse manquer à une structure française, dans l'ordre de `getLegalMissing()`. */
	const MISSING = ['legalName', 'legalCity', 'siret'];

	/** L'AMAP sans adhérent, que la structure du premier producteur rejoint pour ouvrir la liste de ses AMAP. */
	public function init(): void {

		parent::init();

		$this->seedAmapBlank();

	}

	public function testAStructureWithItsInformationHasNoLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cDistribution] = $this->legalScene();

		$this->setClock($this->dayAfter($this->nth($cDistribution, 1)).' 10:00:00');

		$this->assertEquals(4, $this->load()['sales'], 'la structure sans informations n\'a pas la ligne de ses quatre ventes');

		$this->legalize($this->structureFirst);

		$this->assertEquals(NULL, $this->load(), 'une structure qui a ses informations garde sa ligne');

		$this->unlegalize($this->structureFirst, FALSE);

		$this->assertEquals(NULL, $this->load(), 'une structure qui ne se déclare pas juridique a une ligne');

	}

	public function testBeforeTheFirstDateOnlyTheNextDateCounts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cDistribution] = $this->legalScene();

		$dateFirst = $this->getDeliveryDate($this->nth($cDistribution, 0));

		$this->setClock(new \DateTimeImmutable($dateFirst)->modify('-2 days')->format('Y-m-d').' 10:00:00');

		$this->assertEquals(
			['sales' => 2, 'dueAt' => $dateFirst, 'waitingDays' => NULL, 'missing' => self::MISSING],
			$this->load(),
			'avant la première date, la ligne ne compte pas les deux ventes de la prochaine date seule'
		);

		$this->setClock($dateFirst.' 20:00:00');

		$this->assertEquals(
			['sales' => 2, 'dueAt' => $dateFirst, 'waitingDays' => NULL, 'missing' => self::MISSING],
			$this->load(),
			'le jour de la distribution, la tâche n\'est pas encore passée et la ligne dit un retard'
		);

	}

	public function testAfterTheDatesTheLineIsLateFromTheOldest(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cDistribution] = $this->legalScene();

		$dateFirst = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$today = new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 1)))->modify('+3 days')->format('Y-m-d');

		$this->setClock($today.' 10:00:00');

		$this->assertEquals(
			['sales' => 4, 'dueAt' => $dateFirst, 'waitingDays' => (int)new \DateTimeImmutable($dateFirst)->diff(new \DateTimeImmutable($today))->days, 'missing' => self::MISSING],
			$this->load(),
			'après deux dates, la ligne ne compte pas leurs quatre ventes en retard depuis la plus ancienne'
		);

	}

	public function testBetweenTwoDatesOnlyThePastDateCounts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cDistribution] = $this->legalScene();

		$dateFirst = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$today = $this->dayAfter($this->nth($cDistribution, 0));

		$this->assertTrue($today < $this->getDeliveryDate($this->nth($cDistribution, 1)), 'le décor ne laisse pas un jour entre ses deux dates');

		$this->setClock($today.' 10:00:00');

		$this->assertEquals(
			['sales' => 2, 'dueAt' => $dateFirst, 'waitingDays' => 1, 'missing' => self::MISSING],
			$this->load(),
			'entre deux dates, la ligne ne compte pas les deux ventes de la date passée seule, en retard d\'un jour'
		);

	}

	public function testAMovedDateIsSortedByItsNewDay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cDistribution] = $this->legalScene();

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$dateFirst = $this->getDeliveryDate($eDistributionFirst);
		$dateMoved = new \DateTimeImmutable($dateFirst)->modify('+2 days')->format('Y-m-d');

		$this->move($eDistributionFirst, $dateMoved);

		$this->setClock(new \DateTimeImmutable($dateFirst)->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$this->assertEquals(
			['sales' => 2, 'dueAt' => $dateMoved, 'waitingDays' => NULL, 'missing' => self::MISSING],
			$this->load(),
			'la distribution déplacée deux jours plus tard se compte encore à son ancien jour'
		);

	}

	public function testACanceledSaleOrDistributionIsNotCounted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cDistribution] = $this->legalScene();

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		// Écrites en direct : le test veut une vente annulée sur une distribution active, puis une
		// distribution annulée dont les ventes restent confirmées, pour éprouver la borne de la ligne
		// et non les gestes d'annulation, qui annuleraient les deux ensemble.
		\selling\Sale::model()->update($this->saleOf($eDistributionFirst, 'Agathe'), ['preparationStatus' => \selling\Sale::CANCELED]);
		Distribution::model()->update($eDistributionSecond, ['status' => Distribution::CANCELED]);

		$this->setClock($this->dayAfter($eDistributionSecond).' 10:00:00');

		$this->assertEquals(
			['sales' => 1, 'dueAt' => $this->getDeliveryDate($eDistributionFirst), 'waitingDays' => (int)new \DateTimeImmutable($this->getDeliveryDate($eDistributionFirst))->diff(new \DateTimeImmutable(\Clock::date()))->days, 'missing' => self::MISSING],
			$this->load(),
			'une vente annulée ou une distribution annulée se compte'
		);

	}

	/**
	 * La ligne suit les ventes bloquées et non l'appartenance à une AMAP : un producteur sorti de sa
	 * seule AMAP, qui n'a donc plus `hasAmap`, la voit encore sur son accueil.
	 */
	public function testAProducerWhoLeftKeepsTheLineUntilTheInformationIsGiven(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cDistribution, $eContract] = $this->legalScene();

		$this->setClock($this->dayAfter($this->nth($cDistribution, 1)).' 10:00:00');

		ProducerLib::archive($this->producer($eContract));

		// `archive()` garde `hasAmap` tant que le producteur doit des paniers de dates à venir, ce que
		// le décor engage : la colonne est éteinte ici comme elle l'est quand il n'en doit plus, pour
		// éprouver que la ligne ne la lit pas.
		\structure\FeatureLib::updateFeature(\structure\StructureLib::getById($this->structureFirst), 'hasAmap', FALSE);

		$this->assertEquals(Producer::ARCHIVED, $this->producer($eContract)['status'], 'le producteur n\'est pas sorti de sa seule AMAP');

		$this->connect($this->userProducer);

		$this->assertEquals(4, $this->queue()['amap-legal']['data']['sales'] ?? NULL, 'le producteur sorti n\'a plus la ligne de ses quatre ventes bloquées');

		$this->legalize($this->structureFirst);

		$this->assertFalse(array_key_exists('amap-legal', $this->queue()), 'la ligne reste une fois les informations remplies');

	}

	/**
	 * Le bloc de ses écrans AMAP lit la ligne de son accueil, ce qui manque compris : sur la liste de ses
	 * AMAP, qui ne s'ouvre qu'à partir de deux, et sur la page d'une AMAP, hors de son compteur « À
	 * traiter ». Rien une fois les informations remplies.
	 */
	public function testTheProducerReadsTheLineOnItsAmapScreens(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cDistribution, $eContract] = $this->legalScene();

		// Une seconde AMAP, que `ProducerLib::create()` refuse à une structure sans ses informations.
		$this->legalize($this->structureFirst);
		$this->createProducer(new Producer([
			'amap' => $this->getStructure($this->amapBlank),
			'producer' => $this->getStructure($this->structureFirst),
			'user' => $this->getUser($this->userProducer)
		]), $this->getUser($this->userProducer));
		$this->unlegalize($this->structureFirst, TRUE);

		$this->setClock($this->dayAfter($this->nth($cDistribution, 1)).' 10:00:00');

		$this->connect($this->userProducer);

		$eProducer = $this->producer($eContract);
		$line = $this->load();

		$this->assertEquals([4, self::MISSING], [$line['sales'], $line['missing']], 'la ligne de l\'accueil ne compte pas ses quatre ventes ni ce qui manque');
		$this->assertEquals($line, $this->viewData('ferme/'.$this->structureFirst.'/amap')->legal, 'la liste de ses AMAP ne lit pas la ligne de son accueil');

		$data = $this->viewData('ferme/'.$this->structureFirst.'/amap/'.$eProducer['id']);

		$this->assertEquals([$line, 0], [$data->legal, $data->eProducer['todo']], 'la page de l\'AMAP ne lit pas la ligne de son accueil, ou la compte dans « À traiter »');

		$this->legalize($this->structureFirst);

		$this->assertEquals(
			[NULL, NULL],
			[$this->viewData('ferme/'.$this->structureFirst.'/amap')->legal, $this->viewData('ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'])->legal],
			'le bloc reste une fois les informations remplies'
		);

	}

	/**
	 * Le bouton ouvre `updateLegal`, qu'une ferme école refuse (`acceptUpdate()`) : ses membres n'ont ni
	 * le bloc ni la ligne, et les comptes connectés qu'elle ouvre (`StructureLib::canSchool()`) n'ont pas
	 * le bloc.
	 */
	public function testASchoolHasNoBlock(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cDistribution, $eContract] = $this->legalScene();

		$this->setClock($this->dayAfter($this->nth($cDistribution, 1)).' 10:00:00');

		$path = 'ferme/'.$this->structureFirst.'/amap/'.$this->producer($eContract)['id'];

		$this->connect($this->userProducer);

		if($this->assertDecorPresent(($this->viewData($path)->legal['sales'] ?? NULL) === 4, 'le bloc des quatre ventes du membre avant la ferme école') === FALSE) {
			return;
		}

		// Écrit en direct et non par `build()` : le type de producteur n'est pas ce que ce test éprouve, il
		// veut seulement une ferme école, que la transaction de la méthode défait.
		\structure\Structure::model()->update($this->getStructure($this->structureFirst), ['producerType' => \structure\Structure::SCHOOL]);

		$this->assertEquals(NULL, $this->viewData($path)->legal, 'le membre de la ferme école a le bloc d\'un formulaire qu\'elle refuse');
		$this->assertFalse(array_key_exists('amap-legal', $this->queue()), 'le membre de la ferme école a la ligne d\'un formulaire qu\'elle refuse');

		$this->connect($this->userEmployee);

		if($this->assertDecorPresent($this->getStructure($this->structureFirst)->canWrite() === FALSE, 'un compte connecté qui n\'est pas membre de la ferme école') === FALSE) {
			return;
		}

		$this->assertEquals(NULL, $this->viewData($path)->legal, 'un compte qui n\'est pas membre a le bloc de la ferme école');

	}

	/** La ligne et la tâche de nuit lisent la même population : ce que l'une compte, l'autre le livre. */
	public function testTheLineCountsWhatTheTaskDelivers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$cDistribution] = $this->legalScene();

		$this->setClock($this->dayAfter($this->nth($cDistribution, 1)).' 01:30:00');

		$sales = $this->load()['sales'];

		$this->deliver();

		$this->assertEquals(0, $this->countDelivered($cDistribution), 'la tâche livre une vente de la structure sans informations');

		$this->legalize($this->structureFirst);

		$this->deliver();

		$this->assertEquals($sales, $this->countDelivered($cDistribution), 'la ligne ne compte pas ce que la tâche livre une fois les informations remplies');
		$this->assertEquals(NULL, $this->load(), 'une vente livrée reste comptée');

	}

	/**
	 * Le contrat du premier producteur, deux adhérents engagés, les ventes des deux premières dates
	 * créées par son geste, et sa structure juridique sans informations.
	 */
	private function legalScene(): array {

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		foreach(['Agathe', 'Basile'] as $firstName) {
			$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, $firstName), $eProduct, $ePoint, $cDistribution);
		}

		$eProducer = $this->producer($eContract);

		foreach([$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)] as $eDistribution) {
			SaleLib::createByDistribution($eProducer, DistributionLib::getById($eDistribution['id']));
		}

		$this->unlegalize($this->structureFirst, TRUE);

		return [$cDistribution, $eContract];

	}

	/** La ligne telle que l'accueil du premier producteur la lit. */
	private function load(): ?array {
		return DashboardLib::load('amap-legal', \structure\StructureLib::getById($this->structureFirst));
	}

	/** La file de l'accueil du premier producteur, par le moteur, avec ses droits et ses gardes. */
	private function queue(): array {
		return \dashboard\DashboardLib::loadContributions(\structure\StructureLib::getById($this->structureFirst), slots: [\dashboard\DashboardSetting::QUEUE])[\dashboard\DashboardSetting::QUEUE] ?? [];
	}

	/**
	 * Écrites en direct et non par `build()` : la fiche légale n'est pas ce que ce test éprouve, il veut
	 * seulement les trois colonnes que lit `isLegalInfo()`, que la transaction de la méthode défait.
	 */
	private function legalize(int $structure): void {

		\structure\Structure::model()->update($this->getStructure($structure), [
			'isLegal' => TRUE,
			'legalName' => 'zzTest '.$structure,
			'legalCity' => 'Auch',
			'siret' => '00000000000000'
		]);

	}

	/** Même écriture : une structure commencée, juridique ou non, sans nom, ville ni SIRET. */
	private function unlegalize(int $structure, bool $isLegal): void {

		\structure\Structure::model()->update($this->getStructure($structure), [
			'isLegal' => $isLegal,
			'legalName' => NULL,
			'legalCity' => NULL,
			'siret' => NULL
		]);

	}

	private function move(Distribution $eDistribution, string $deliveryDate): void {

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);

		$fw = new \FailWatch();

		DistributionLib::updateDay($eDistributionRead, ConfigurationLib::readByStructure($this->getStructure($this->amap)), $deliveryDate);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('déplacement refusé : '.json_encode($fw->get())));

		DistributionLib::updateShopDate($eDistributionRead);

	}

	/** La tâche, bornée à l'AMAP du décor : sur tout le parc, elle livrerait aussi les ventes de la dev. */
	private function deliver(): void {
		SaleLib::deliverDueByAmap($this->getStructure($this->amap));
	}

	private function countDelivered(\Collection $cDistribution): int {

		return \selling\Sale::model()
			->whereStructure($this->structureFirst)
			->whereShopDate('IN', [$this->nth($cDistribution, 0)['shopDate']['id'], $this->nth($cDistribution, 1)['shopDate']['id']])
			->wherePreparationStatus(\selling\Sale::DELIVERED)
			->count();

	}

	private function dayAfter(Distribution $eDistribution): string {
		return new \DateTimeImmutable($this->getDeliveryDate($eDistribution))->modify('+1 day')->format('Y-m-d');
	}

	private function saleOf(Distribution $eDistribution, string $firstName): \selling\Sale {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->join(\selling\Customer::model(), 'm1.customer = m2.id')
			->where('m1.shopDate', $eDistribution['shopDate']['id'])
			->where('m2.firstName', $firstName)
			->get();

	}

}
?>
