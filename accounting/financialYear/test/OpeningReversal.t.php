<?php
namespace financialYear;

/**
 * Les extournes de l'ouverture : OpeningLib::getReversableData().
 *
 * La contre-passation est un clone de l'écriture de l'exercice clos, et un clone garde tout ce qui
 * la rattachait à cet exercice. Mesuré le 04/09/2026 sur deux structures du parc : les extournes
 * étaient écrites dans l'exercice précédent, clos, datées du premier jour du suivant, et n'entraient
 * donc jamais dans l'exercice qu'elles devaient ouvrir.
 *
 * Structure de référence #7 : 2025 clos, 2026 ouvert. Le journal extournable et l'écriture à
 * contre-passer sont posés dans la transaction du harnais.
 *
 * Lancement : dev/test package=financialYear file=OpeningReversal
 */
class OpeningReversalTest extends \account\AccountingTest {

	private FinancialYear $eFinancialYearPrevious;
	private FinancialYear $eFinancialYear;
	private \journal\JournalCode $eJournalCode;
	private Import $eImport;

	public function setUp(): void {

		parent::setUp();

		$this->eFinancialYear = FinancialYearLib::getByDate('2026-06-30');
		$this->eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($this->eFinancialYear);

		if($this->eFinancialYear->empty() or $this->eFinancialYearPrevious->empty()) {
			throw new \Exception('La structure de référence doit porter 2025 et 2026.');
		}

		$eUser = \user\User::model()
			->select(['id'])
			->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
			->get();

		\user\ConnectionLib::setOnline($eUser);

		$fw = new \FailWatch();

		$this->eJournalCode = new \journal\JournalCode();
		$this->eJournalCode->build(\journal\JournalCodeLib::getPropertiesCreate(), ['code' => 'EXT', 'name' => 'Extourne', 'isReversable' => TRUE]);

		$fw->validate();

		\journal\JournalCodeLib::create($this->eJournalCode);

		// Pas de build() : l'import n'est là que pour être porté par l'écriture à contre-passer, son contenu ne se lit pas.
		$this->eImport = new Import([
			'financialYear' => $this->eFinancialYearPrevious,
			'filename' => 'zzReversalAi.txt',
			'status' => Import::DONE,
			'content' => '',
			'rules' => [],
			'createdBy' => $eUser,
		]);

		Import::model()->insert($this->eImport);

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach([['48600000', \journal\Operation::DEBIT], ['61600000', \journal\Operation::CREDIT]] as [$accountLabel, $type]) {

			$eOperation = new \journal\Operation([
				'financialYear' => $this->eFinancialYearPrevious,
				'journalCode' => $this->eJournalCode,
				'accountNumber' => $accountLabel,
				'accountLabel' => $accountLabel,
				'date' => '2025-12-31',
				'description' => 'Charge constatée d\'avance',
				'document' => 'CCA-2025',
				'documentDate' => '2025-12-31',
				'amount' => 743.00,
				'type' => $type,
				'number' => 4242,
				'validatedAt' => '2026-01-24 10:00:00',
				'hash' => $hash,
				'import' => $this->eImport,
				'createdBy' => $eUser,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

	}

	public function testReversalBelongsToTheOpenedFinancialYear(): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_RETAINED);

		[$cJournalCode, $ccOperation] = OpeningLib::getReversableData($this->eFinancialYearPrevious, $this->eFinancialYear, $hash);

		// La liste des journaux n'est pas indexée par id, seules les écritures le sont
		$this->assertTrue($cJournalCode->find(fn($e) => $e['id'] === $this->eJournalCode['id'])->notEmpty(), 'le journal extournable est proposé');
		$this->assertTrue($ccOperation->offsetExists($this->eJournalCode['id']), 'ses écritures sont rangées sous son id');

		$cOperation = $ccOperation[$this->eJournalCode['id']];

		$this->assertEquals(2, $cOperation->count(), 'les deux lignes de l\'écriture sont contre-passées');

		foreach($cOperation as $eOperation) {

			$this->assertEquals($this->eFinancialYear['id'], $eOperation['financialYear']['id'], 'l\'extourne appartient à l\'exercice ouvert, pas à l\'exercice clos');
			$this->assertEquals($this->eFinancialYear['startDate'], $eOperation['date'], 'datée du premier jour de l\'exercice ouvert');
			$this->assertEquals($this->eFinancialYear['startDate'], $eOperation['occurredAt'], 'survenue le jour de l\'ouverture, pas le jour de l\'écriture contre-passée');
			$this->assertEquals(NULL, $eOperation['number'], 'le numéro de l\'écriture d\'origine ne suit pas');
			$this->assertEquals(NULL, $eOperation['validatedAt'], 'une écriture neuve n\'est pas validée');
			$this->assertTrue($eOperation['operation']->empty(), 'aucun lien vers une écriture de l\'exercice clos');
			$this->assertTrue($eOperation['import']->empty(), 'aucun import : l\'extourne est écrite par l\'ouverture');
			$this->assertEquals($hash, $eOperation['hash'], 'le groupe de l\'ouverture');
			$this->assertEquals(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN, $eOperation['journalCode']['code'], 'écrite au journal des OD de bilan');

		}

		$types = $cOperation->getColumn('type');
		sort($types);
		$this->assertEquals([\journal\Operation::CREDIT, \journal\Operation::DEBIT], $types, 'le sens de chaque ligne est inversé, l\'écriture reste équilibrée');

	}

	/**
	 * Contrôle du contrôle : l'écriture d'origine, elle, reste dans son exercice.
	 */
	public function testOriginalStaysInItsFinancialYear(): void {

		$n = \journal\Operation::model()
			->whereFinancialYear($this->eFinancialYearPrevious)
			->whereJournalCode($this->eJournalCode)
			->count();

		$this->assertEquals(2, $n, 'les deux lignes posées par le décor sont dans l\'exercice clos');
		$this->assertEquals(2, \journal\Operation::model()->whereImport($this->eImport)->count(), 'et portent leur import, que l\'extourne ne recopie pas');

	}

}
?>
