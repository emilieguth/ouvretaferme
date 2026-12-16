<?php
namespace vat;

/**
 * Assiette de la taxe sur le chiffre d'affaires des exploitants agricoles (CGI, art. 302 bis MB).
 *
 * AdarLib::getTax() est pure et testée à part ; c'est la collecte qui est vérifiée ici, contre le
 * périmètre du BOI-TCA-CAEA : § 80 pour ce qui entre, § 100 pour ce qui sort.
 *
 * On mesure un écart plutôt qu'un total : l'exercice de la structure porte déjà ses propres
 * écritures, et c'est la contribution des nôtres qui nous intéresse.
 *
 * Test auto-contenu : insère ses propres écritures sur une date isolée (le décor ne pose aucune écriture
 * sur F1, `FixtureLib`), dans une transaction annulée en tearDown.
 *
 * Lancement : dev/test package=vat file=AdarBase
 */
class AdarBaseTest extends \Test {

	const STRUCTURE = \structure\FixtureLib::F1;
	const DATE = '2026-08-17'; // fenêtre isolée : aucune autre écriture ce jour-là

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

	private function insert(\financialYear\FinancialYear $eFinancialYear, string $class, float $amount, string $vatRule): void {

		$eOperation = new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'accountNumber' => $class,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'date' => self::DATE,
			'description' => 'Assiette ADAR',
			'amount' => $amount,
			'type' => \journal\Operation::CREDIT,
			'vatRate' => 0.00,
			'vatRule' => $vatRule,
			'hash' => \journal\OperationLib::generateHash(),
		]);

		// Hors build() : seule la saisie (`OperationLib::prepareOperations()`, formulaire indexé et structure connectée) construit `vatRule`,
		// que `createFromValues()` ne construit pas, quand le cas pose la règle qu'il mesure. La transaction de la méthode emporte la ligne.
		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

	/**
	 * Ce qu'une écriture ajoute à l'assiette, ou n'y ajoute pas.
	 */
	private function contribution(string $class, float $amount, string $vatRule): float {

		$eFinancialYear = $this->financialYear();

		$before = AdarLib::getTaxableBase($eFinancialYear);
		$this->insert($eFinancialYear, $class, $amount, $vatRule);

		return round(AdarLib::getTaxableBase($eFinancialYear) - $before, 2);

	}

	/**
	 * § 80 - les ventes entrent dans l'assiette quel que soit leur régime de TVA : taxées, exonérées,
	 * exportées, intracommunautaires, hors champ.
	 */
	public function testSalesEnterWhateverTheVatRule(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$rules = [
			\journal\Operation::VAT_STD => 'soumise à la TVA',
			\journal\Operation::VAT_STD_COLLECTED => 'TVA collectée forcée',
			\journal\Operation::VAT_0 => 'exonérée ou en franchise',
			\journal\Operation::VAT_0_EXPORT => 'exportation',
			\journal\Operation::VAT_0_INTRACOM => 'livraison intracommunautaire',
			\journal\Operation::VAT_HC => 'hors champ de la TVA',
		];

		foreach($rules as $vatRule => $label) {
			$this->assertEquals(
				100.0,
				$this->contribution(\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS.'1', 100.00, $vatRule),
				'vente '.$label
			);
		}

	}

	/**
	 * Le II de l'article ajoute au chiffre d'affaires « les paiements accordés aux agriculteurs au
	 * titre des soutiens directs ».
	 *
	 * Sur les deux comptes qui les reçoivent : le 744, que son nom désigne, mais aussi le 745, où la
	 * pratique comptable agricole passe couramment DPB, paiement vert, paiement redistributif et
	 * complément jeune agriculteur.
	 */
	public function testDirectSupportPaymentsEnter(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$this->assertEquals(
			5000.0,
			$this->contribution(\account\AccountSetting::PRODUCT_PAC_DIRECT_ACCOUNT_CLASS.'1', 5000.00, \journal\Operation::VAT_HC),
			'aide directe PAC (744)'
		);

		$this->assertEquals(
			3000.0,
			$this->contribution(\account\AccountSetting::INCOME_GRANT_CLASS.'400', 3000.00, \journal\Operation::VAT_HC),
			'DPB et paiements connexes (745400)'
		);

	}

	/**
	 * § 100 - les cessions d'actif et les recettes exceptionnelles restent dehors, comme les lignes
	 * marquées « hors chiffre d'affaires ».
	 */
	public function testExcludedReceipts(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$this->assertEquals(
			0.0,
			$this->contribution(\account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS, 900.00, \journal\Operation::VAT_STD),
			'cession d\'élément d\'actif (757)'
		);

		$this->assertEquals(
			0.0,
			$this->contribution('771', 800.00, \journal\Operation::VAT_HC),
			'produit exceptionnel (77)'
		);

		$this->assertEquals(
			0.0,
			$this->contribution(\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS.'1', 700.00, \journal\Operation::VAT_HCA),
			'ligne marquée hors chiffre d\'affaires'
		);

	}

	/**
	 * Un avoir accordé vient en diminution : la somme est orientée crédit.
	 */
	public function testCreditNotesReduceTheBase(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$eFinancialYear = $this->financialYear();

		$before = AdarLib::getTaxableBase($eFinancialYear);

		$eOperation = new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'accountNumber' => \account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS.'1',
			'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS.'1'),
			'date' => self::DATE,
			'description' => 'Avoir client',
			'amount' => 250.00,
			'type' => \journal\Operation::DEBIT,
			'vatRate' => 0.00,
			'vatRule' => \journal\Operation::VAT_STD,
			'hash' => \journal\OperationLib::generateHash(),
		]);

		// Hors build() : seule la saisie (`OperationLib::prepareOperations()`, formulaire indexé et structure connectée) construit `vatRule`,
		// que `createFromValues()` ne construit pas, quand le cas pose la règle qu'il mesure. La transaction de la méthode emporte la ligne.
		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		$this->assertEquals(-250.0, round(AdarLib::getTaxableBase($eFinancialYear) - $before, 2), 'un avoir diminue l\'assiette');

	}

	/**
	 * Le détail montré à la structure couvre toute la classe 74, et pas seulement les deux comptes
	 * du calcul : c'est son objet même, puisque le numéro de compte ne dit pas le pilier de la PAC
	 * et que la structure doit pouvoir reconnaître ce qu'elle a perçu. Le 747 en est seul écarté,
	 * portant un étalement comptable et non une aide encaissée.
	 */
	public function testSubsidyAccountsCoverTheWholeClass(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$eFinancialYear = $this->financialYear();

		$before = count(AdarLib::getSubsidyAccounts($eFinancialYear));

		$this->insert($eFinancialYear, '74000000', 1000.00, \journal\Operation::VAT_HC);
		$this->insert($eFinancialYear, '74300000', 2000.00, \journal\Operation::VAT_HC);
		$this->insert($eFinancialYear, '74500000', 3000.00, \journal\Operation::VAT_HC);

		$accounts = AdarLib::getSubsidyAccounts($eFinancialYear);
		$amounts = array_column($accounts, 'amount', 'accountLabel');

		$this->assertEquals($before + 3, count($accounts), 'les trois comptes posés figurent au détail');
		$this->assertEquals(1000.0, $amounts['74000000'] ?? NULL, 'le 740, que le calcul ne regarde pas, est montré');
		$this->assertEquals(2000.0, $amounts['74300000'] ?? NULL, 'le 743, que le calcul ne regarde pas, est montré');
		$this->assertEquals(3000.0, $amounts['74500000'] ?? NULL, 'le 745, que le calcul retient, est montré');

	}

	/**
	 * Le 747 porte la quote-part d'une subvention d'investissement virée au résultat : l'y laisser
	 * inviterait la structure à ajouter à son assiette un étalement comptable qu'elle n'a pas perçu.
	 */
	public function testInvestmentGrantWriteBackStaysOut(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$eFinancialYear = $this->financialYear();

		$before = count(AdarLib::getSubsidyAccounts($eFinancialYear));

		$this->insert($eFinancialYear, '74700000', 4000.00, \journal\Operation::VAT_HC);

		$this->assertEquals($before, count(AdarLib::getSubsidyAccounts($eFinancialYear)), 'le 747 reste hors du détail');

	}

	/**
	 * Le détail et le calcul portent sur les mêmes écritures : une règle de TVA que l'assiette
	 * écarte ne doit pas apparaître dans ce que la structure est invitée à rapprocher.
	 */
	public function testSubsidyAccountsFollowTheTaxableVatRules(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$eFinancialYear = $this->financialYear();

		$before = count(AdarLib::getSubsidyAccounts($eFinancialYear));

		$this->insert($eFinancialYear, '74100000', 5000.00, \journal\Operation::VAT_HCA);

		$this->assertEquals($before, count(AdarLib::getSubsidyAccounts($eFinancialYear)), 'une ligne hors chiffre d\'affaires reste hors du détail');

	}

}
?>
