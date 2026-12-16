<?php
namespace taxReturn;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';

/**
 * Le banc d'attaque de la liasse fiscale (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : chaque
 * route d'écriture ou de lecture de `taxReturn` qui désigne un élément, contre un élément de F1 joué par
 * l'administrateur de F2 et par un lecteur qui n'est pas membre de F1.
 *
 * Toutes les pages passent par `TaxReturnLib::load()`, qui ne s'ouvre qu'aux structures de la bêta
 * (`FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA`), une constante qui ne nomme aucune structure du décor : le témoin
 * est refusé partout, et chaque route reste non jugée tant que la liasse ne s'ouvre pas à F1.
 *
 * Lancement : dev/test package=taxReturn file=AttackBench
 */
class AttackBenchTest extends \account\AccountingTest {

	use \structure\AttackBenchFixture;

	const PAGES = ['accounting/taxReturn/page'];

	const MODULES = [
		Associate::class,
		Subsidiary::class,
		Entry::class,
		Deposit::class,
	];

	const UNCOVERED = [];

	const ELEMENTS = [];

	/** La cession désignée par son type et la part d'associé par sa case, que la route cherche dans la liasse de l'exercice. */
	const INPUTS = [
		'taxReturn/index:/@/liasse-fiscale:detailDisposal' => ['type' => 'asset'],
		'taxReturn/index:/@/liasse-fiscale:detailShare' => ['code' => ShareLib::RESULT],
	];

	/**
	 * Les gestes de la liasse écrivent sur l'exercice ouvert de la structure postée (`StructureLib::loadAccounting()`),
	 * la case ou la ligne par `code` : aucun identifiant posté ne désigne l'exercice, la structure le désigne.
	 */
	const POSTS = [
		'taxReturn/index:/@/liasse-fiscale:doUpdateGate' => [\structure\Structure::class, 'structure'],
		'taxReturn/index:/@/liasse-fiscale:doUpdateAncillary' => [\structure\Structure::class, 'structure'],
		'taxReturn/index:/@/liasse-fiscale:doUpdateCase' => [\structure\Structure::class, 'structure'],
		'taxReturn/index:/@/liasse-fiscale:doUpdatePrecomputedLine' => [\structure\Structure::class, 'structure'],
		'taxReturn/index:/@/liasse-fiscale:doUpdateDeferred' => [\structure\Structure::class, 'structure'],
		'taxReturn/index:/@/liasse-fiscale:doUpdateTitleEntry' => [\structure\Structure::class, 'structure'],
		'taxReturn/index:/@/liasse-fiscale:doUpdateProvision' => [\structure\Structure::class, 'structure'],
		'taxReturn/index:/@/liasse-fiscale:doUpdateShare' => [\structure\Structure::class, 'structure'],
		'taxReturn/index:/@/liasse-fiscale:doUpdatePartner' => [\structure\Structure::class, 'structure'],
	];

	const ATTACK_A_ONLY = [
		'taxReturn/index:/@/liasse-fiscale:doUpdateGate' => 'la liasse se lit sur l\'exercice de la structure postée, que canAnalyzeAccounting puis Entry::canWrite() bornent',
		'taxReturn/index:/@/liasse-fiscale:doUpdateAncillary' => 'la liasse se lit sur l\'exercice de la structure postée, que canAnalyzeAccounting puis Entry::canWrite() bornent',
		'taxReturn/index:/@/liasse-fiscale:doUpdateCase' => 'la liasse se lit sur l\'exercice de la structure postée, que canAnalyzeAccounting puis Entry::canWrite() bornent',
		'taxReturn/index:/@/liasse-fiscale:doUpdatePrecomputedLine' => 'la liasse se lit sur l\'exercice de la structure postée, que canAnalyzeAccounting puis Entry::canWrite() bornent',
		'taxReturn/index:/@/liasse-fiscale:doUpdateDeferred' => 'la liasse se lit sur l\'exercice de la structure postée, que canAnalyzeAccounting puis Entry::canWrite() bornent',
		'taxReturn/index:/@/liasse-fiscale:doUpdateTitleEntry' => 'la liasse se lit sur l\'exercice de la structure postée, que canAnalyzeAccounting puis Entry::canWrite() bornent',
		'taxReturn/index:/@/liasse-fiscale:doUpdateProvision' => 'la liasse se lit sur l\'exercice de la structure postée, que canAnalyzeAccounting puis Entry::canWrite() bornent',
		'taxReturn/index:/@/liasse-fiscale:doUpdateShare' => 'la liasse se lit sur l\'exercice de la structure postée, que canAnalyzeAccounting puis Entry::canWrite() bornent',
		'taxReturn/index:/@/liasse-fiscale:doUpdatePartner' => 'la liasse se lit sur l\'exercice de la structure postée, que canAnalyzeAccounting puis Entry::canWrite() bornent',
		'taxReturn/index:/@/liasse-fiscale:updateAncillary' => 'la page ne désigne que la structure postée, l\'activité annexe de l\'exercice ouvert de la structure (TaxReturnLib::load()), bornée par la garde du constructeur (canAnalyzeAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'taxReturn/index:/@/liasse-fiscale:lines' => 'la page ne désigne que la structure postée, un groupe de lignes de la liasse de l\'exercice ouvert de la structure (TaxReturnLib::load()), borné par la garde du constructeur (canAnalyzeAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'taxReturn/index:/@/liasse-fiscale:detailLine' => 'la page ne désigne que la structure postée, une ligne de résultat de la liasse de l\'exercice ouvert de la structure (TaxReturnLib::load()), bornée par la garde du constructeur (canAnalyzeAccounting) et Entry::canRead() : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'taxReturn/index:/@/liasse-fiscale:detailResult' => 'la page ne désigne que la structure postée, une case de résultat de la liasse de l\'exercice ouvert de la structure (TaxReturnLib::load()), bornée par la garde du constructeur (canAnalyzeAccounting) et Entry::canRead() : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'taxReturn/index:/@/liasse-fiscale:detailExemption' => 'la page ne désigne que la structure postée, l\'exonération de la liasse de l\'exercice ouvert de la structure (TaxReturnLib::load()), bornée par la garde du constructeur (canAnalyzeAccounting) et Entry::canRead() : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'taxReturn/index:/@/liasse-fiscale:detail' => 'la page ne désigne que la structure postée, une case de la liasse de l\'exercice ouvert de la structure (TaxReturnLib::load()), bornée par la garde du constructeur (canAnalyzeAccounting) et Entry::canRead() : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'taxReturn/index:/@/liasse-fiscale:detailFixedAsset' => 'la page ne désigne que la structure postée, un compte d\'immobilisations de la liasse de l\'exercice ouvert de la structure (TaxReturnLib::load()), borné par la garde du constructeur (canAnalyzeAccounting) et Entry::canRead() : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'taxReturn/index:/@/liasse-fiscale:detailProvision' => 'la page ne désigne que la structure postée, une ligne de provisions de la liasse de l\'exercice ouvert de la structure (TaxReturnLib::load()), bornée par la garde du constructeur (canAnalyzeAccounting) et Entry::canRead() : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
	];

	const EXCEPTIONS = [];

	const OUTSIDE = [];

	const BREACHES = [];

	const UNJUDGED = [
		'taxReturn/index:/@/liasse-fiscale:updateAssociate' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:updateSubsidiary' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:updateLine' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:updateDeposit' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:doUpdateAssociate' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:doDeleteAssociate' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:doUpdateSubsidiary' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:doDeleteSubsidiary' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:doUpdateLine' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:doDeleteLine' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:doUpdateDeposit' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:doWithdrawDeposit' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:doUpdateGate' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:doUpdateAncillary' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:doUpdateCase' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:doUpdatePrecomputedLine' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:doUpdateDeferred' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:doUpdateTitleEntry' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:doUpdateProvision' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:doUpdateShare' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:doUpdatePartner' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:pdf' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas) ; la liasse ouverte à F1, le témoin ferait imprimer la liasse par le navigateur sans tête (PdfLib::build()), un service que le banc n\'appelle pas',
		'taxReturn/index:/@/liasse-fiscale:detailDisposal' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:detailShare' => 'TaxReturnLib::load() : acceptTaxReturnScreen, la liasse fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas)',
		'taxReturn/index:/@/liasse-fiscale:updateAncillary' => 'le témoin y est refusé, la liasse est fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas), comme pour les routes d\'UNJUDGED du banc, à fabriquer en L7e-2',
		'taxReturn/index:/@/liasse-fiscale:lines' => 'le témoin y est refusé, la liasse est fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas), comme pour les routes d\'UNJUDGED du banc, à fabriquer en L7e-2',
		'taxReturn/index:/@/liasse-fiscale:detailLine' => 'le témoin y est refusé, la liasse est fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas), comme pour les routes d\'UNJUDGED du banc, à fabriquer en L7e-2',
		'taxReturn/index:/@/liasse-fiscale:detailResult' => 'le témoin y est refusé, la liasse est fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas), comme pour les routes d\'UNJUDGED du banc, à fabriquer en L7e-2',
		'taxReturn/index:/@/liasse-fiscale:detailExemption' => 'le témoin y est refusé, la liasse est fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas), comme pour les routes d\'UNJUDGED du banc, à fabriquer en L7e-2',
		'taxReturn/index:/@/liasse-fiscale:detail' => 'le témoin y est refusé, la liasse est fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas), comme pour les routes d\'UNJUDGED du banc, à fabriquer en L7e-2',
		'taxReturn/index:/@/liasse-fiscale:detailFixedAsset' => 'le témoin y est refusé, la liasse est fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas), comme pour les routes d\'UNJUDGED du banc, à fabriquer en L7e-2',
		'taxReturn/index:/@/liasse-fiscale:detailProvision' => 'le témoin y est refusé, la liasse est fermée à F1 (FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA ne le cite pas), comme pour les routes d\'UNJUDGED du banc, à fabriquer en L7e-2',
	];

	/**
	 * Les routes `->get()` rejouées : la liasse et son PDF montrés depuis un dépôt (`DepositLib::getByIdForFinancialYear()`),
	 * la cession d'une immobilisation et la part d'un associé, cherchées dans la liasse de l'exercice.
	 */
	protected static function getGetRoutes(): array {
		return [
			'taxReturn/index:/@/liasse-fiscale' => [Deposit::class, 'deposit'],
			'taxReturn/index:/@/liasse-fiscale:pdf' => [Deposit::class, 'deposit'],
			'taxReturn/index:/@/liasse-fiscale:detailDisposal' => [\asset\Asset::class, 'id'],
			'taxReturn/index:/@/liasse-fiscale:detailShare' => [Associate::class, 'associate'],
			// Les pages de la structure postée, rejouées sur F1 elle-même (ATTACK_A_ONLY)
			'taxReturn/index:/@/liasse-fiscale:updateAncillary' => [\structure\Structure::class, 'structure'],
			'taxReturn/index:/@/liasse-fiscale:lines' => [\structure\Structure::class, 'structure'],
			'taxReturn/index:/@/liasse-fiscale:detailLine' => [\structure\Structure::class, 'structure'],
			'taxReturn/index:/@/liasse-fiscale:detailResult' => [\structure\Structure::class, 'structure'],
			'taxReturn/index:/@/liasse-fiscale:detailExemption' => [\structure\Structure::class, 'structure'],
			'taxReturn/index:/@/liasse-fiscale:detail' => [\structure\Structure::class, 'structure'],
			'taxReturn/index:/@/liasse-fiscale:detailFixedAsset' => [\structure\Structure::class, 'structure'],
			'taxReturn/index:/@/liasse-fiscale:detailProvision' => [\structure\Structure::class, 'structure'],
		];
	}

	protected static function replaysReads(): bool {
		return TRUE;
	}

	public function setUp(): void {

		parent::setUp();

		$this->setUpAttackers();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testAssociate(): void {
		$this->attackModule(Associate::class);
	}

	public function testSubsidiary(): void {
		$this->attackModule(Subsidiary::class);
	}

	public function testEntry(): void {
		$this->attackModule(Entry::class);
	}

	public function testDeposit(): void {
		$this->attackModule(Deposit::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	/**
	 * Les exercices de F1 et les lignes de leur liasse, qu'aucun identifiant posté ne désigne : la porte écrit sur
	 * l'exercice, les autres gestes dans `Entry`.
	 */
	protected function getTrace(\Element $eElement): array {

		if(($eElement instanceof \structure\Structure) === FALSE) {
			return [];
		}

		$this->connectStructure(\structure\FixtureLib::F1);

		return [
			sha1(serialize(\financialYear\FinancialYear::model()
				->select(\financialYear\FinancialYear::model()->getProperties())
				->sort('id')
				->getCollection())),
			sha1(serialize(Entry::model()
				->select(Entry::model()->getProperties())
				->sort('id')
				->getCollection())),
		];

	}

	protected function createElement(string $element): \Element {

		return match($element) {
			Associate::class => $this->createAssociate(),
			Subsidiary::class => $this->createSubsidiary(),
			Entry::class => $this->createEntry(),
			Deposit::class => $this->createDeposit(),
			\asset\Asset::class => \asset\AssetFixtureTest::asset($this->findFinancialYearByYear('2026'), ['description' => 'Fiche du banc']),
			\structure\Structure::class => $this->eStructure,
		};

	}

	/*
	 * Les quatre fabriques insèrent en direct : la page qui les construit par build() ne s'ouvre qu'aux structures de la
	 * bêta de la liasse, et le banc n'a besoin que d'une ligne de l'exercice 2026 de F1 pour que chaque route la désigne.
	 * build() n'aurait vérifié que la forme des champs d'adresse, de parts et de montants, posés ici dans leurs bornes.
	 */

	private function createAssociate(): Associate {

		$eAssociate = new Associate([
			'financialYear' => $this->findFinancialYearByYear('2026'),
			'type' => Associate::NATURAL,
			'lastName' => 'Banc',
			'firstName' => 'Associé',
			'street1' => '1 rue du Banc',
			'postcode' => '75001',
			'city' => 'Paris',
			'country' => \user\CountryLib::getByCode('FR'),
			'quality' => Associate::PARTNER,
			'capitalShare' => 10.0,
			'shares' => 10,
			'profitShare' => 10.0,
			'createdBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
			'updatedBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
		]);

		Associate::model()->insert($eAssociate);

		return $eAssociate;

	}

	private function createSubsidiary(): Subsidiary {

		$eSubsidiary = new Subsidiary([
			'financialYear' => $this->findFinancialYearByYear('2026'),
			'legalCategory' => 5499,
			'legalName' => 'Filiale du banc',
			'siren' => '123456782',
			'share' => 30.0,
			'street1' => '1 rue du Banc',
			'postcode' => '75001',
			'city' => 'Paris',
			'country' => \user\CountryLib::getByCode('FR'),
			'createdBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
			'updatedBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
		]);

		Subsidiary::model()->insert($eSubsidiary);

		return $eSubsidiary;

	}

	private function createEntry(): Entry {

		$eEntry = new Entry([
			'financialYear' => $this->findFinancialYearByYear('2026'),
			'code' => 'FP',
			'label' => 'Ligne du banc',
			'value' => 100,
			'createdBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
			'updatedBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
		]);

		Entry::model()->insert($eEntry);

		return $eEntry;

	}

	private function createDeposit(): Deposit {

		$eDeposit = new Deposit([
			'financialYear' => $this->findFinancialYearByYear('2026'),
			'depositedOn' => '2027-05-05',
			'photo' => [],
			'createdBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
			'updatedBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
		]);

		Deposit::model()->insert($eDeposit);

		return $eDeposit;

	}

}
?>
