<?php
namespace vat;

/**
 * Case 0033, « Autres opérations non imposables » (E2 sur la CA3, ligne 03 sur le 3517-S, ligne 02
 * sur le 3517-AGR).
 *
 * Les valeurs attendues viennent de la notice de chaque formulaire, lue le 15/11/2026. Celle du
 * 3517-AGR (n° 5406, millésime 2025) fait entrer en ligne 02 « notamment les primes et aides
 * diverses » : RawLib::nonTaxableSubsidies(). Celles du 3517-S (n° 5424) et de la CA3 (n° 5426)
 * ne les citent pas : RawLib::otherNonTaxable(), commune aux trois, n'en compte aucune.
 *
 * On mesure un écart plutôt qu'un total : l'exercice de la structure porte déjà ses propres
 * écritures, et c'est la contribution des nôtres qui nous intéresse.
 *
 * Test auto-contenu : insère ses propres écritures sur une date isolée (le décor ne pose aucune
 * écriture sur F1, `FixtureLib`), dans une transaction annulée en tearDown.
 *
 * Lancement : dev/test package=vat file=RawOtherNonTaxable
 */
class RawOtherNonTaxableTest extends \Test {

	const STRUCTURE = \structure\FixtureLib::F1;
	const DATE = '2026-08-18'; // fenêtre isolée : aucune autre écriture ce jour-là

	private \structure\Structure $eStructure;
	private bool $ready = FALSE;

	public function init(): void {
		$this->eStructure = \structure\Structure::model()->select(\structure\Structure::getSelection())->whereId(self::STRUCTURE)->get();
		if($this->eStructure->notEmpty()) {
			\structure\StructureLib::connectDatabase($this->eStructure, migrate: TRUE);
			$this->ready = $this->financialYear()->notEmpty();
		}
	}

	public function setUp(): void {
		if($this->ready) {
			\journal\Operation::model()->beginTransaction();
		}
	}

	public function tearDown(): void {
		if($this->ready) {
			\journal\Operation::model()->rollBack();
		}
	}

	private function financialYear(): \financialYear\FinancialYear {
		foreach(\financialYear\FinancialYearLib::getAll() as $e) {
			if(str_starts_with($e['startDate'], '2026')) {
				return $e;
			}
		}
		return new \financialYear\FinancialYear();
	}

	private function search(): \Search {
		return new \Search([
			'minDate' => self::DATE,
			'maxDate' => self::DATE,
			'financialYear' => new \financialYear\FinancialYear(),
		]);
	}

	private function insert(string $class, float $amount, ?string $vatRule, string $type = \journal\Operation::CREDIT, ?string $hash = NULL): void {

		$eOperation = new \journal\Operation([
			'financialYear' => $this->financialYear(),
			'accountNumber' => $class,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'date' => self::DATE,
			'description' => 'Case 0033',
			'amount' => $amount,
			'type' => $type,
			'vatRate' => 0.00,
			'vatRule' => $vatRule,
			'hash' => $hash ?? \journal\OperationLib::generateHash(),
		]);

		// Hors build() : seule la saisie (`OperationLib::prepareOperations()`, formulaire indexé et structure connectée) construit `vatRule`,
		// que `createFromValues()` ne construit pas, quand le cas pose la règle qu'il mesure. La transaction de la méthode emporte la ligne.
		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

	/**
	 * Ce qu'une écriture ajoute à la case, ou n'y ajoute pas.
	 */
	private function contribution(string $class, float $amount, ?string $vatRule): float {

		$before = RawLib::otherNonTaxable($this->search(), 2);
		$this->insert($class, $amount, $vatRule);

		return round(RawLib::otherNonTaxable($this->search(), 2) - $before, 2);

	}

	/**
	 * Ce qu'une écriture ajoute aux primes et aides de la ligne 02 du 3517-AGR.
	 */
	private function subsidyContribution(string $class, float $amount, ?string $vatRule): float {

		$before = RawLib::nonTaxableSubsidies($this->search(), 2);
		$this->insert($class, $amount, $vatRule);

		return round(RawLib::nonTaxableSubsidies($this->search(), 2) - $before, 2);

	}

	/**
	 * Ce que la case recense : une vente exonérée ou en franchise.
	 */
	public function testExemptSalesEnter(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$this->assertEquals(
			100.0,
			$this->contribution(\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS.'1', 100.00, \journal\Operation::VAT_0),
			'vente de classe 70 en règle VAT_0'
		);

	}

	/**
	 * Une vente qui porte de la TVA est déclarée dans la ligne de son taux, pas ici.
	 */
	public function testTaxedSalesStayOut(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$this->assertEquals(
			0.0,
			$this->contribution(\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS.'1', 100.00, \journal\Operation::VAT_STD),
			'vente de classe 70 en règle VAT_STD'
		);

	}

	/**
	 * Aucune subvention n'entre dans la part commune aux trois formulaires, sur aucun des comptes
	 * de la classe 74 et sous aucune règle de TVA : les notices du 3517-S et de la CA3 ne les citent pas.
	 */
	public function testSubsidiesStayOut(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$classes = [
			\account\AccountSetting::PRODUCT_OPERATING_SUBVENTION_ACCOUNT_CLASS.'1' => 'subvention d\'exploitation (741)',
			'7431' => 'subvention de la classe 743',
			\account\AccountSetting::PRODUCT_PAC_DIRECT_ACCOUNT_CLASS.'1' => 'aide directe PAC (744)',
			\account\AccountSetting::INCOME_GRANT_CLASS.'400' => 'subvention au revenu (745400)',
			\account\AccountSetting::PRODUCT_OTHER_SUBVENTION_CLASS.'1' => 'autre subvention (748)',
		];

		foreach($classes as $class => $label) {

			foreach([\journal\Operation::VAT_HC, \journal\Operation::VAT_0, \journal\Operation::VAT_STD] as $vatRule) {

				$this->assertEquals(
					0.0,
					$this->contribution((string)$class, 5000.00, $vatRule),
					$label.' en règle '.$vatRule
				);

			}

		}

	}

	/**
	 * Notice du 3517-AGR, ligne 02 : « notamment les primes et aides diverses ». Toute aide
	 * exonérée, hors champ ou sans règle y entre, quel que soit son compte de la classe 74.
	 */
	public function testAgrSubsidiesEnter(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$classes = [
			'7401' => 'subvention d\'exploitation (740)',
			'7421' => 'indemnité liée à la production (742)',
			'7431' => 'subvention aux produits (743)',
			\account\AccountSetting::PRODUCT_PAC_DIRECT_ACCOUNT_CLASS.'1' => 'aide directe PAC (744)',
			\account\AccountSetting::INCOME_GRANT_CLASS.'400' => 'subvention au revenu (745400)',
			\account\AccountSetting::PRODUCT_OTHER_SUBVENTION_CLASS.'1' => 'autre subvention (748)',
		];

		foreach($classes as $class => $label) {

			foreach([\journal\Operation::VAT_HC, \journal\Operation::VAT_0, NULL] as $vatRule) {

				$this->assertEquals(
					5000.0,
					$this->subsidyContribution((string)$class, 5000.00, $vatRule),
					$label.' en règle '.($vatRule ?? 'absente')
				);

			}

		}

	}

	/**
	 * Une aide taxée est liée au prix d'une vente et se déclare avec elle (article 266 du CGI, 1, a).
	 * Les deux autres sorties sont déduites, sans texte lu qui les fonde : la règle hors chiffre
	 * d'affaires, et le 747, qui étale une subvention d'investissement.
	 */
	public function testAgrSubsidiesOut(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$cases = [
			['7441', \journal\Operation::VAT_STD, 'aide PAC en règle VAT_STD'],
			['7441', \journal\Operation::VAT_HCA, 'aide PAC hors chiffre d\'affaires (déduit)'],
			[\account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS.'1', \journal\Operation::VAT_HC, 'quote-part de subvention d\'investissement, 747 (déduit)'],
			[\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS.'1', \journal\Operation::VAT_0, 'vente exonérée, déjà dans la part commune'],
		];

		foreach($cases as [$class, $vatRule, $label]) {
			$this->assertEquals(0.0, $this->subsidyContribution($class, 5000.00, $vatRule), $label);
		}

	}

	/**
	 * Une aide passée contre un compte à recevoir se montre, une aide versée non, quel que soit le compte
	 * qui porte le versement. Le 747 et une aide taxée n'y entrent pas : la ligne 02 ne les compte pas.
	 */
	public function testSubsidiesToReceive(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$entry = function(string $subsidy, float $amount, string $type, string $counterpart, ?string $vatRule = \journal\Operation::VAT_HC): void {
			$hash = \journal\OperationLib::generateHash();
			$this->insert($subsidy, $amount, $vatRule, $type, $hash);
			$this->insert($counterpart, $amount, NULL, $type === \journal\Operation::CREDIT ? \journal\Operation::DEBIT : \journal\Operation::CREDIT, $hash);
		};

		$entry('7481', 680.00, \journal\Operation::CREDIT, \account\AccountSetting::THIRD_ACCOUNT_GRANT_TO_GET_CLASS.'00');
		$entry('7441', 700.00, \journal\Operation::DEBIT, \account\AccountSetting::THIRD_ACCOUNT_GRANT_TO_GET_CLASS.'00');
		$entry('7442', 300.00, \journal\Operation::CREDIT, \account\AccountSetting::OTHER_DEBTOR_CLASS);
		$entry('7443', 200.00, \journal\Operation::CREDIT, \account\AccountSetting::STATE_PRODUCT_TO_RECEIVE_CLASS);
		$entry('7444', 5000.00, \journal\Operation::CREDIT, '51200000');
		$entry('7445', 400.00, \journal\Operation::CREDIT, '10800000');
		$entry('7446', 90.00, \journal\Operation::CREDIT, '64600000');
		$entry(\account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS.'1', 1200.00, \journal\Operation::CREDIT, \account\AccountSetting::THIRD_ACCOUNT_GRANT_TO_GET_CLASS.'00');
		$entry('7447', 800.00, \journal\Operation::CREDIT, \account\AccountSetting::THIRD_ACCOUNT_GRANT_TO_GET_CLASS.'00', \journal\Operation::VAT_STD);

		$cOperation = RawLib::getSubsidiesToReceive($this->search(), 0);
		$amounts = [];
		foreach($cOperation as $eOperation) {
			$amounts[substr($eOperation['accountLabel'], 0, 4)] = $eOperation['amount'];
		}
		ksort($amounts);

		$this->assertEquals(['7441' => -700.0, '7442' => 300.0, '7443' => 200.0, '7481' => 680.0], $amounts, 'aides à recevoir, extourne en négatif ; versements, 747 et aide taxée dehors');

	}

	/**
	 * Ce que le formulaire écarte sans texte qui fonde l'exclusion se montre sur la déclaration :
	 * le 747 sur le 3517-AGR, tout le 74 sur la CA3, rien sur le 3517-S, dont la notice ferme la
	 * liste de la ligne 03. Un montant nul ne se montre pas.
	 */
	public function testUnverifiedSubsidies(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$this->assertEquals([], RawLib::getUnverifiedSubsidies(Declaration::CA12A, $this->search(), 0), 'aucune écriture, aucun avertissement');

		$this->insert('7441', 5000.00, \journal\Operation::VAT_HC);
		$this->insert(\account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS.'1', 1200.00, \journal\Operation::VAT_HC);
		$this->insert('7442', 800.00, \journal\Operation::VAT_STD);

		$this->assertEquals([747 => 1200.0], RawLib::getUnverifiedSubsidies(Declaration::CA12A, $this->search(), 0), '3517-AGR : le 747 seul, le 744 étant en ligne 02');
		$this->assertEquals([74 => 6200.0], RawLib::getUnverifiedSubsidies(Declaration::CA3, $this->search(), 0), 'CA3 : tout le 74 hors champ, 747 compris, sans l\'aide taxée');
		$this->assertEquals([], RawLib::getUnverifiedSubsidies(Declaration::CA12, $this->search(), 0), '3517-S : liste fermée, rien à montrer');

	}

}
?>
