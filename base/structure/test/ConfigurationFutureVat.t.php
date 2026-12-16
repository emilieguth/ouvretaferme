<?php
namespace structure;

/**
 * Un changement de redevabilité ou d'exigibilité daté dans le futur ne compte qu'à sa date (décidé le 2026-12-10) :
 * `ConfigurationLib::update()` ne l'écrit que dans l'historique, la tâche de la nuit
 * (`ConfigurationLib::synchronizeHistory()`) fait passer le réglage le jour dit, et l'historique reçoit la valeur
 * d'avant depuis la création de la structure (`ConfigurationHistoryLib::putOrigin()`).
 *
 * S'appuie sur la F3 du décor, dont la réponse et l'historique sont posés dans une transaction annulée.
 *
 * Lancement : dev/test package=structure file=ConfigurationFutureVat
 */
class ConfigurationFutureVatTest extends \dev\TransactionTest {

	const STRUCTURE = FixtureLib::F3;

	/** La création de la structure, avant l'horloge que `setUp()` fige au 10/12/2026. */
	const CREATED_AT = '2026-09-28 12:00:00';

	protected function getTransactionModel(): \ModuleModel {
		return Configuration::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->setClock('2026-12-10 12:00:00');

		// Écriture de masse hors Lib : le décor veut une structure non redevable, sans historique
		Configuration::model()
			->whereStructure(self::STRUCTURE)
			->update(['hasVat' => FALSE, 'vatChargeability' => Configuration::CASH]);

		ConfigurationHistory::model()
			->whereStructure(self::STRUCTURE)
			->delete();

		// Écriture hors Lib, qu'aucun geste ne fait : le décor veut une structure créée avant l'horloge du cas, où
		// la reprise pose la valeur d'origine. Une structure du décor semée sur une base neuve est créée le jour du semis.
		Structure::model()
			->whereId(self::STRUCTURE)
			->update(['createdAt' => self::CREATED_AT]);

		$_POST = [];

	}

	public function tearDown(): void {

		$_POST = [];

		parent::tearDown();

	}

	private function structure(): Structure {
		return Structure::model()->select(Structure::getSelection())->whereId(self::STRUCTURE)->get();
	}

	private function configuration(): Configuration {
		return ConfigurationLib::readByStructure($this->structure());
	}

	private function createdAt(): string {
		return substr(Structure::model()->select('createdAt')->whereId(self::STRUCTURE)->get()['createdAt'], 0, 10);
	}

	private function entries(string $field): array {

		return ConfigurationHistory::model()
			->select('effectiveAt', 'value')
			->whereStructure(self::STRUCTURE)
			->whereField($field)
			->whereOverwrittenBy(NULL)
			->sort(['effectiveAt' => SORT_ASC])
			->getCollection()
			->makeArray(fn(ConfigurationHistory $eConfigurationHistory) => [$eConfigurationHistory['effectiveAt'], $eConfigurationHistory['value'][$field]]);

	}

	private function build(array $properties, array $input): array {

		$_POST = $input;

		$eConfiguration = $this->configuration();

		$fw = new \FailWatch();
		$eConfiguration->build($properties, $_POST);

		return [$eConfiguration, $fw];

	}

	private function change(string $field, string $value, string $effectiveAt, bool $confirmed = FALSE): void {

		$input = [$field => $value, $field.'EffectiveAt' => $effectiveAt];

		if($confirmed) {
			$input[$field.'HistoryConfirmed'] = '1';
		}

		[$eConfiguration, $fw] = $this->build([$field], $input);

		$this->assertTrue($fw->ok(), 'le changement du '.$effectiveAt.' passe, lu : '.json_encode($fw->get()));

		ConfigurationLib::update($eConfiguration, [$field]);

		// update() lit la date d'effet dans le POST : une écriture qui suivrait l'inscrirait de nouveau
		$_POST = [];

	}

	/**
	 * La tâche de la nuit, au jour donné. Les réglages lus par conf() sont mémoïsés : ils s'oublient d'un jour à l'autre.
	 */
	private function night(string $date): bool {

		$this->setClock($date.' 00:05:00');
		$changed = ConfigurationLib::synchronizeHistory();
		ConfigurationLib::forget(new Structure(['id' => self::STRUCTURE]));

		return in_array(self::STRUCTURE, $changed);

	}

	public function testAFutureChangeOnlyWritesTheHistory(): void {

		$this->change('hasVat', '1', '2027-01-01');

		$this->assertFalse($this->configuration()['hasVat'], 'le réglage garde la valeur du jour');
		$this->assertEquals([[$this->createdAt(), FALSE], ['2027-01-01', TRUE]], $this->entries('hasVat'), 'l\'historique reçoit la valeur d\'avant depuis la création, puis le changement');

	}

	public function testAChangeOfTodayWritesTheSetting(): void {

		$this->change('hasVat', '1', '2026-12-10');

		$this->assertTrue($this->configuration()['hasVat'], 'un changement du jour compte tout de suite');
		$this->assertEquals([['2026-12-10', TRUE]], $this->entries('hasVat'), 'aucune valeur d\'origine pour un changement qui n\'est pas à venir');

	}

	public function testTwoFutureChangesAreWritten(): void {

		$this->change('hasVat', '1', '2027-01-01');
		$this->change('hasVat', '0', '2027-04-01');

		$this->assertEquals([[$this->createdAt(), FALSE], ['2027-01-01', TRUE], ['2027-04-01', FALSE]], $this->entries('hasVat'), 'redevable au 01/01 puis non redevable au 01/04 : la seconde valeur, égale au réglage du jour, s\'écrit aussi');
		$this->assertFalse($this->configuration()['hasVat'], 'le réglage ne bouge pas');

	}

	public function testAFutureChargeabilityChange(): void {

		$this->change('vatChargeability', Configuration::DEBIT, '2027-01-01');

		$this->assertEquals(Configuration::CASH, $this->configuration()['vatChargeability'], 'l\'exigibilité garde la valeur du jour');
		$this->assertEquals([[$this->createdAt(), Configuration::CASH], ['2027-01-01', Configuration::DEBIT]], $this->entries('vatChargeability'), 'même règle que la redevabilité');

	}

	public function testAnUnansweredStructureAnswersBeforeProgramming(): void {

		// Écriture hors Lib : le décor veut une structure qui n'a pas répondu
		Configuration::model()
			->whereStructure(self::STRUCTURE)
			->update(['hasVat' => NULL]);

		[, $fw] = $this->build(['hasVat'], ['hasVat' => '1', 'hasVatEffectiveAt' => '2027-01-01']);

		$this->assertTrue($fw->has('Configuration::hasVat.futureUnanswered'), 'une date à venir sans réponse du jour se refuse, lu : '.json_encode($fw->get()));

		[, $fw] = $this->build(['hasVat'], ['hasVat' => '1', 'hasVatEffectiveAt' => '2026-12-10']);

		$this->assertTrue($fw->ok(), 'la réponse du jour passe, lu : '.json_encode($fw->get()));

	}

	public function testTheNightAppliesTheChangeOnItsDay(): void {

		$this->change('hasVat', '1', '2027-01-01');
		$this->change('hasVat', '0', '2027-04-01');

		$this->assertFalse($this->night('2026-12-31'), 'la veille, rien ne change');
		$this->assertFalse($this->configuration()['hasVat'], 'la veille, non redevable');

		$this->assertTrue($this->night('2027-01-01'), 'le jour dit, le réglage change');
		$this->assertTrue($this->configuration()['hasVat'], 'le 01/01/2027, redevable');

		$this->assertFalse($this->night('2027-01-01'), 'rejouée, la tâche ne change plus rien');
		$this->assertEquals([[$this->createdAt(), FALSE], ['2027-01-01', TRUE], ['2027-04-01', FALSE]], $this->entries('hasVat'), 'la tâche n\'écrit rien dans l\'historique');

		$this->night('2027-04-03');
		$this->assertFalse($this->configuration()['hasVat'], 'deux nuits manquées se rattrapent la suivante');

	}

	public function testTheNightLeavesAFutureOnlyHistory(): void {

		$eConfigurationHistory = new ConfigurationHistory([
			'structure' => new Structure(['id' => self::STRUCTURE]),
			'field' => 'hasVat',
			'value' => ['hasVat' => TRUE],
			'effectiveAt' => '2027-01-01',
		]);

		// Hors Lib : le décor pose l'historique qu'un changement programmé avant ce lot a laissé, sans valeur d'origine
		ConfigurationHistory::model()->insert($eConfigurationHistory);

		$this->night('2026-12-10');

		$this->assertFalse($this->configuration()['hasVat'], 'aucun choix d\'aujourd\'hui ou d\'avant : le réglage garde sa valeur');
		$this->assertEquals([self::STRUCTURE => ['hasVat']], array_intersect_key(ConfigurationHistoryLib::getWithoutOrigin(), [self::STRUCTURE => TRUE]), 'la reprise le trouve');

		$this->assertEquals(1, ConfigurationHistoryLib::putOrigin($this->configuration(), ['hasVat']), 'la reprise pose la valeur d\'origine');
		$this->assertEquals(0, ConfigurationHistoryLib::putOrigin($this->configuration(), ['hasVat']), 'rejouée, elle ne pose rien');
		$this->assertEquals([[$this->createdAt(), FALSE], ['2027-01-01', TRUE]], $this->entries('hasVat'), 'l\'historique explique la période d\'avant');
		$this->assertEquals([], array_intersect_key(ConfigurationHistoryLib::getWithoutOrigin(), [self::STRUCTURE => TRUE]), 'contrôle de la reprise');

	}

	public function testTheNightNeverWritesAnUnknownValue(): void {

		// Le décor : un exercice 2025 redevable, borné par un « non renseigné » au 01/01/2026, et un réglage du jour non
		// redevable, sans choix dans l'historique depuis
		ConfigurationHistoryLib::createForPeriod(new Structure(['id' => self::STRUCTURE]), 'hasVat', TRUE, '2025-01-01', '2025-12-31');

		$this->night('2026-12-10');

		$this->assertFalse($this->configuration()['hasVat'], 'le « non renseigné » du 01/01/2026 ne remet le réglage ni à NULL ni au choix de 2025');

	}

	public function testTheNextChangeIsNeverAnUnknownValue(): void {

		// Un exercice 2026 redevable, borné par un « non renseigné » au 01/01/2027, comme le pose la porte d'assujettissement,
		// et le réglage du jour qui le dit, écrit hors Lib comme dans setUp()
		Configuration::model()
			->whereStructure(self::STRUCTURE)
			->update(['hasVat' => TRUE]);

		ConfigurationLib::forget($this->structure());

		ConfigurationHistoryLib::createForPeriod(new Structure(['id' => self::STRUCTURE]), 'hasVat', TRUE, '2026-01-01', '2026-12-31');

		$this->assertEquals([], ConfigurationHistoryLib::getNext($this->structure()), 'le « non renseigné » du 01/01/2027 n\'annonce aucun changement');

		$this->change('hasVat', '0', '2027-03-01');

		$next = ConfigurationHistoryLib::getNext($this->structure());

		$this->assertEquals(['2027-03-01', FALSE], [$next['hasVat']['effectiveAt'] ?? NULL, $next['hasVat']['value']['hasVat'] ?? NULL], 'le changement d\'après lui est annoncé');

	}

	public function testCancellingAFutureChangeKeepsTheSetting(): void {

		$this->change('hasVat', '1', '2027-01-01');

		ConfigurationHistoryLib::cancel($this->structure(), 'hasVat', '2027-01-01');

		$this->assertFalse($this->configuration()['hasVat'], 'le changement annulé ne comptait pas encore');
		$this->assertEquals([[$this->createdAt(), FALSE]], $this->entries('hasVat'), 'seul le changement part');

	}

	public function testCancellingTheChoiceOfTodayTakesTheOneBefore(): void {

		$this->change('hasVat', '1', '2027-01-01');
		$this->night('2027-01-01');

		ConfigurationHistoryLib::cancel($this->structure(), 'hasVat', '2027-01-01');

		$this->assertFalse($this->configuration()['hasVat'], 'le réglage reprend le choix resté en vigueur aujourd\'hui');

	}

	public function testTheHistoryChangeComparesToTheValueAtItsDate(): void {

		$this->change('hasVat', '1', '2027-01-01');

		$eStructure = $this->structure();

		$this->assertTrue(Configuration::isHistoryChange($eStructure, 'hasVat', FALSE, FALSE, '2027-04-01'), 'non redevable au 01/04/2027 change l\'historique, redevable à cette date');
		$this->assertFalse(Configuration::isHistoryChange($eStructure, 'hasVat', TRUE, FALSE, '2027-04-01'), 'redevable au 01/04/2027 ne change rien');
		$this->assertFalse(Configuration::isHistoryChange($eStructure, 'hasVat', TRUE, FALSE, NULL), 'sans date, aucun historique');

	}

	public function testTheHistoryGivesTheRegimeAtEachDate(): void {

		$this->change('hasVat', '1', '2027-01-01');

		$eStructure = $this->structure();

		$this->assertFalse(ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', '2026-12-20'), 'le 20/12/2026, hors TVA');
		$this->assertTrue(ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', '2027-01-05'), 'le 05/01/2027, sous TVA');

		$this->night('2027-01-05');

		$this->assertTrue($this->configuration()['hasVat'], 'le réglage est passé');
		$this->assertFalse(ConfigurationLib::getConfigurationForDate($this->structure(), 'hasVat', '2026-12-20'), 'le 20/12/2026 relu le 05/01/2027, toujours hors TVA');

	}

}
?>
