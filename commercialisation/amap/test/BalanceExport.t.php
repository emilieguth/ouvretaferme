<?php
namespace amap;

/**
 * Les deux exports CSV du bilan (G9-29 T4, puis chantier sans saison, lot 3) : celui du bureau, une
 * ligne par contrat qui livre sur une période libre (`amap/csv:exportPeriod`), et celui du
 * producteur, une ligne par adhérent du contrat archivé (`amap/contract:exportBalance`).
 *
 * Ce qui s'y prouve :
 * 1. chaque export reprend les colonnes et les montants de son tableau ;
 * 2. le bilan d'une période sort sans attendre aucun archivage, celui d'un contrat attend le sien ;
 * 3. « Ce qui reste » sort en texte, sans balise HTML ;
 * 4. les bornes de la période se contrôlent : absentes, fausses ou inversées, elles se refusent par
 *    leur message, et une période sans contrat rend l'en-tête seul ;
 * 5. les deux gestes ne paraissent qu'à qui peut exporter, l'export du bureau reste fermé au
 *    producteur, et le référent lit l'onglet Bilan sans l'exporter ;
 * 6. l'export du producteur perd la colonne des cagnottes avec le droit de les lire, comme l'onglet.
 *
 * Décor : `BalanceFixtureTest`, la saison de huit semaines à 12,50 € réglée par la cagnotte.
 *
 * Lancement : dev/test package=amap file=BalanceExport
 */
class BalanceExportTest extends BalanceFixtureTest {

	public function testThePeriodExportFollowsTheContractsTable(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');
		$this->engageOther($eContract, $cDistribution, 'Lea');

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		// Le contrat reste ouvert : le bilan d'une période n'attend aucun archivage.
		$export = $this->export('amap/csv:exportPeriod', $this->periodOf($cDistribution));

		$this->assertEquals([s("Contrat"), s("Producteur"), s("Souscriptions"), s("Engagé"), s("Sur la période")], $export[0], 'l\'en-tête n\'est pas celui du tableau des contrats');
		$this->assertEquals(2, count($export), 'le bilan n\'a pas une ligne pour le seul contrat de la période');

		$line = $export[1];

		$this->assertEquals($eContract['name'], $line[0], 'la ligne ne nomme pas le contrat');
		$this->assertEquals(2, $line[2], 'les deux souscriptions ne sont pas comptées');
		$this->assertEquals(200.0, $line[3], 'l\'engagé ne vaut pas deux fois huit paniers à 12,50 €');
		$this->assertEquals(200.0, $line[4], 'un contrat qui tient dans la période n\'y compte pas en entier');

		$this->connect($this->userProducer);

		$this->assertTrue($this->exportAction('amap/csv:exportPeriod', $this->periodOf($cDistribution)) instanceof \NotAllowedAction, 'le producteur exporte le bilan du bureau');
		$this->assertTrue($this->exportAction('amap/csv:period', ['id' => $this->sceneAmap['id']]) instanceof \NotAllowedAction, 'le producteur ouvre le panneau du bilan du bureau');

	}

	/** Un contrat qui ne se règle pas par la cagnotte sort la cagnotte de l'adhérent en cellule vide. */
	public function testAContractOutsideTheWalletExportsAnEmptyCell(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		// Sans `build()`, qui ne vérifierait que l'appartenance de la valeur à son enum : le décor veut
		// un contrat réglé hors de la cagnotte.
		$eContract['paymentMode'] = Contract::SCHEDULE;
		ContractLib::update($eContract, ['paymentMode']);

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$this->archiveWith($eContract);

		$lineProducer = $this->export('amap/contract:exportBalance', ['id' => $eContract['id']])[1];

		$this->assertEquals(NULL, $lineProducer[5], 'un contrat hors cagnotte sort une cagnotte');
		$this->assertEquals('a;;b'."\n", \util\CsvLib::toCsv([['a', NULL, 'b']]), 'une valeur nulle ne sort pas en cellule vide');

	}

	/** Le contrat qui continue après la période porte son dû entier et la part de la période. */
	public function testAnOverflowingContractCarriesItsShare(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution, $cDistributionAfter] = $this->closeScene('Camille', weeksAfter: [14]);

		$this->setClock($this->after($cDistributionAfter));
		$this->connect(self::USER);

		$line = $this->export('amap/csv:exportPeriod', $this->periodOf($cDistribution))[1];

		$this->assertEquals(112.5, $line[3], 'le dû n\'est pas celui du contrat entier');
		$this->assertEquals(100.0, $line[4], 'la part de la période n\'est pas celle de ses huit dates sur neuf');

	}

	public function testTheProducerExportFollowsTheBalanceTab(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscriptionCamille, $cDistribution] = $this->closeScene('Camille');
		$eSubscriptionLea = $this->engageOther($eContract, $cDistribution, 'Léa & Théo');

		$this->credit($eSubscriptionCamille, 30.0);
		$this->credit($eSubscriptionLea, 12.5);
		$this->deliver($eContract, $this->nth($cDistribution, 0));

		$this->cancel($this->only($this->nth($cDistribution, 2)));

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$this->assertEquals(\NotExistsAction::class, get_class($this->exportAction('amap/contract:exportBalance', ['id' => $eContract['id']])), 'le bilan d\'un contrat pas encore archivé s\'exporte');

		$this->archiveWith($eContract);

		$export = $this->export('amap/contract:exportBalance', ['id' => $eContract['id']]);

		$this->assertEquals([s("Nom"), s("Prénom"), s("Produit"), s("Livraisons"), s("Livré"), s("Cagnotte"), s("Ce qui reste")], $export[0], 'l\'en-tête n\'est pas celui de l\'onglet Bilan');
		$this->assertEquals(3, count($export), 'le bilan n\'a pas une ligne par adhérent');

		$lines = [];

		foreach(array_slice($export, 1) as $line) {
			$lines[$line[1]] = $line;
		}

		$this->assertEquals(7, $lines['Camille'][3], 'Camille n\'a pas reçu sept paniers, la date annulée retirée');
		$this->assertEquals(87.5, $lines['Camille'][4], 'le livré de Camille ne vaut pas sept paniers');
		$this->assertEquals(17.5, $lines['Camille'][5], 'la cagnotte de Camille ne porte pas son crédit moins le panier livré');

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());

		// Un export n'est pas une page : « Soldé » y sort sans la balise qui le colore à l'écran.
		$this->assertEquals(s("Soldé"), $lines['Léa & Théo'][6], '« Ce qui reste » ne sort pas en texte brut');

		// Qui lit le bilan sans les cagnottes ne retrouve dans l'export ni elles ni ce que les adhérents
		// doivent, en-tête compris, comme à l'écran.
		$balance = BalanceLib::getByContract($eContractRead, wallets: FALSE);
		$export = new CsvUi()->getExportProducerBalance($balance['cSubscription'], $balance['wallets']);

		$this->assertEquals([s("Nom"), s("Prénom"), s("Produit"), s("Livraisons"), s("Livré")], $export[0], 'l\'export sans les cagnottes en garde la colonne, ou « Ce qui reste »');
		$this->assertEquals([5], array_unique(array_map(count(...), $export)), 'une ligne de l\'export sans les cagnottes n\'a pas autant de cellules que l\'en-tête');

	}

	public function testTheButtonsShowToWhoCanExport(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$this->assertTrue(str_contains($this->title($cDistribution), 'csv:period?id='.$this->sceneAmap['id'].'"'), 'la roue des distributions n\'offre pas l\'export du bilan');

		$this->archiveWith($eContract);

		$html = $this->renderView(
			'ferme/'.$this->sceneAmap['id'].'/producteurs/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/bilan',
			'amap/contract',
			'/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/bilan'
		);

		$this->assertTrue(str_contains($html, 'contract:exportBalance'), 'le bureau ne voit pas l\'export du bilan du contrat');

		$this->connect($this->userProducer);

		$this->assertTrue($this->export('amap/contract:exportBalance', ['id' => $eContract['id']]) !== [], 'le producteur n\'exporte pas le bilan de son contrat');

	}

	/**
	 * Sans bornes, l'export prend la période que le panneau propose, et il contrôle ses bornes : une borne absente ou
	 * fausse, ou une fin avant le début, se refuse par le message de son champ, sans rien exporter.
	 * Une période où rien ne se livre rend l'en-tête seul.
	 */
	public function testThePeriodIsChecked(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->closeScene('Camille');

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 2)).' 10:00:00');
		$this->connect(self::USER);

		$action = $this->exportAction('amap/csv:period', ['id' => $this->sceneAmap['id']]);

		$this->assertTrue($action instanceof \ViewAction, 'le panneau du bilan ne s\'ouvre pas');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$period = $this->periodOf($cDistribution);

		$this->assertEquals($this->export('amap/csv:exportPeriod', ['startAt' => $data->startAt, 'endAt' => $data->endAt] + $period), $this->export('amap/csv:exportPeriod', ['id' => $this->sceneAmap['id']]), 'sans bornes, l\'export ne prend pas la période que le panneau propose');

		$this->assertEquals(['FailAction', 'Balance::startAt.check'], $this->exportRefusal(['startAt' => ''] + $period), 'un début absent ne se refuse pas par son message');
		$this->assertEquals(['FailAction', 'Balance::endAt.check'], $this->exportRefusal(['endAt' => '2027-02-30'] + $period), 'une fin fausse ne se refuse pas par son message');
		$this->assertEquals(['FailAction', 'Balance::endAt.consistency'], $this->exportRefusal(['startAt' => $period['endAt'], 'endAt' => $period['startAt']] + $period), 'des bornes inversées ne se refusent pas par leur message');

		$before = new \DateTimeImmutable($period['startAt'])->modify('-1 year')->format('Y-m-d');

		$this->assertEquals([[s("Contrat"), s("Producteur"), s("Souscriptions"), s("Engagé"), s("Sur la période")]], $this->export('amap/csv:exportPeriod', ['startAt' => $before, 'endAt' => $before] + $period), 'une période sans livraison ne rend pas l\'en-tête seul');

	}

	/**
	 * Le référent du producteur lit l'onglet Bilan du contrat sans administrer l'AMAP ni la ferme :
	 * l'export, qui nomme chaque adhérent avec ce qu'il a réglé, lui reste fermé, comme celui du
	 * bureau.
	 */
	public function testTheReferentReadsTheBalanceWithoutExportingIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$this->archiveWith($eContract);

		$eUserReferent = $this->createUser('zztest.g929.referent@example.org', 'Référent');
		$this->customer($this->sceneAmap, 'zzReferent', $eUserReferent);
		$this->designate(ProducerLib::getById($eContract['producer']['id']), $eUserReferent);

		$this->connect($eUserReferent['id']);

		$html = $this->renderRoute('ferme/'.$this->sceneAmap['id'].'/producteurs/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/bilan', $data);

		$this->assertTrue(isset($data->balance), 'témoin : le référent ne lit pas l\'onglet Bilan');
		$this->assertFalse(str_contains($html, 'contract:exportBalance'), 'le référent voit l\'export du bilan du contrat');
		$this->assertTrue($this->exportAction('amap/contract:exportBalance', ['id' => $eContract['id']]) instanceof \NotAllowedAction, 'le référent exporte le bilan du contrat');
		$this->assertTrue($this->exportAction('amap/csv:exportPeriod', $this->periodOf($cDistribution)) instanceof \NotAllowedAction, 'le référent exporte le bilan d\'une période');
		$this->assertFalse(str_contains($this->title($cDistribution), 'csv:period'), 'le référent voit l\'export du bilan d\'une période');

	}

	/** Les bornes de la saison du décor, de sa première à sa dernière distribution. */
	private function periodOf(\Collection $cDistribution): array {

		return [
			'id' => $this->sceneAmap['id'],
			'startAt' => $this->getDeliveryDate($this->nth($cDistribution, 0)),
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		];

	}

	/** La tête de l'écran des distributions, roue comprise, sur les dates du décor. */
	private function title(\Collection $cDistribution): string {

		return new DistributionUi()->getTitle($this->sceneAmap, DistributionLib::getSummary($cDistribution), NULL, TRUE, TRUE, TRUE, FALSE);

	}

	/** Le refus de l'export, classe et message. */
	private function exportRefusal(array $input): array {
		return $this->executePage('amap/csv:exportPeriod', $input, 'GET');
	}

	private function exportAction(string $path, array $input): ?\Action {
		return $this->executePageAction($path, $input, 'GET');
	}

	private function export(string $path, array $input): array {

		$action = $this->exportAction($path, $input);

		if(($action instanceof \CsvAction) === FALSE) {
			throw new \Exception($path.' a levé '.($action === NULL ? 'aucune action' : get_class($action)));
		}

		return new \ReflectionProperty(\CsvAction::class, 'lines')->getValue($action);

	}

}
?>
