<?php
namespace vat;

/**
 * Acomptes de TVA (44581) sur les déclarations annuelles.
 *
 * Un acompte versé est une créance sur l'État : il se passe au débit du 44581, que l'écriture de
 * liquidation vient solder au crédit une fois la déclaration établie. La lecture du compte doit
 * donc être orientée débit — orientée crédit, elle rendait un montant négatif que le garde
 * « > 0 » de l'écriture écartait, laissant le compte non soldé et l'ajustement 658/758 faux.
 *
 * Test auto-contenu : insère ses propres écritures sur une date isolée (le décor ne pose aucune écriture
 * sur F1, `FixtureLib`), dans une transaction annulée en tearDown.
 *
 * Lancement : dev/test package=vat file=Deposit
 */
class DepositTest extends \Test {

	const STRUCTURE = \structure\FixtureLib::F1;
	const DATE = '2026-08-16'; // fenêtre isolée : aucune autre écriture ce jour-là
	const DEPOSIT = 300.00;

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

	/**
	 * Un acompte versé : 44581 au débit, banque au crédit.
	 */
	private function insertDeposit(\financialYear\FinancialYear $eFinancialYear): void {

		$hash = \journal\OperationLib::generateHash();

		foreach([
			[\account\AccountSetting::VAT_DEPOSIT_CLASS, \journal\Operation::DEBIT],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT],
		] as [$class, $type]) {

			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'date' => self::DATE,
				'description' => 'Acompte de TVA',
				'amount' => self::DEPOSIT,
				'type' => $type,
				'vatRate' => 0.00,
				'vatRule' => \journal\Operation::VAT_HC,
				'hash' => $hash,
			]);

			// Hors build() : seule la saisie (`OperationLib::prepareOperations()`, formulaire indexé et structure connectée) construit `vatRule`,
			// que `createFromValues()` ne construit pas, quand le cas pose la règle qu'il mesure. La transaction de la méthode emporte la ligne.
			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

	}

	/**
	 * Le formulaire applicable se lit sur l'exercice, jamais sur la configuration de la structure :
	 * les deux valeurs se posent donc sur $eStructure['eFinancialYear'], que les appels passent
	 * ensuite en deuxième argument aux méthodes de calcul.
	 */
	private function setVatSettings(string $vatSystem, string $vatFrequency): void {

		$eFinancialYear = clone $this->financialYear();
		$eFinancialYear['vatSystem'] = $vatSystem;
		$eFinancialYear['vatFrequency'] = $vatFrequency;

		$this->eStructure['eFinancialYear'] = $eFinancialYear;

	}

	public function testDepositIsReadDebitFirst(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$this->insertDeposit($this->financialYear());

		$search = new \Search(['minDate' => self::DATE, 'maxDate' => self::DATE, 'financialYear' => new \financialYear\FinancialYear()]);

		$this->assertEquals(self::DEPOSIT, RawLib::deposit($search, 2), 'un acompte versé remonte en positif');

		// L'onglet de contrôle lit le même compte, par son numéro : sans index explicite sur la
		// collection, il ne trouvait jamais rien et affichait 0
		$check = VatLib::getForCheck($this->eStructure, $search);

		$this->assertEquals(
			self::DEPOSIT,
			round((float)($check['deposits'][\account\AccountSetting::VAT_DEPOSIT_CLASS] ?? 0), 2),
			'getForCheck indexe ses acomptes par numéro de compte'
		);

	}

	/**
	 * L'écriture de liquidation solde le 44581 et reste équilibrée.
	 *
	 * Vérifié sur le 3517-AGR, qui saisit ses acomptes sur une case unique ; le 3517-S les ventile
	 * en deux versements mais emprunte ensuite exactement le même chemin.
	 */
	public function testLiquidationSolvesDeposit(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$eFinancialYear = $this->financialYear();

		$this->insertDeposit($eFinancialYear);

		$this->setVatSettings(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::ANNUALLY);
		$this->assertEquals(Declaration::CA12A, DeclarationLib::getCerfa($this->eStructure['eFinancialYear']), 'cerfa forcé en CA12A');

		$search = new \Search(['minDate' => self::DATE, 'maxDate' => self::DATE, 'financialYear' => new \financialYear\FinancialYear()]);

		$eDeclaration = new Declaration([
			'from' => self::DATE,
			'to' => self::DATE,
			'cerfa' => Declaration::CA12A,
			'refundEvent' => NULL,
			'cerfaYear' => 2025,
			'data' => [],
			'financialYear' => $this->eStructure['eFinancialYear'],
		]);

		// L'acompte n'est pas pré-rempli par le formulaire : c'est une case saisie (ligne 25 du
		// 3517-AGR, ligne 30 du 3517-S), qu'on renseigne ici comme le ferait l'utilisateur
		$eDeclaration['data'] = VatLib::getVatDataDeclaration(
			$this->eStructure, $this->eStructure['eFinancialYear'], $search, precision: 2, input: ['0018' => self::DEPOSIT], eDeclaration: $eDeclaration
		);

		$cOperation = VatLib::generateOperationsFromDeclaration($this->eStructure, $eDeclaration)['cOperation'];

		$balance = 0.0;
		$deposit = 0.0;

		foreach($cOperation as $eOperation) {

			$signed = ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * $eOperation['amount'];

			$balance += $signed;

			if($eOperation['accountNumber'] === \account\AccountSetting::VAT_DEPOSIT_CLASS) {
				$deposit += $signed;
			}

		}

		$this->assertEquals(-self::DEPOSIT, round($deposit, 2), '44581 soldé au crédit');
		$this->assertEquals(0.0, round($balance, 2), 'écriture de liquidation équilibrée');

	}

}
?>
