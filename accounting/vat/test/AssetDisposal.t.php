<?php
namespace vat;

/**
 * Collecte d'une cession d'immobilisation.
 *
 * Une cession se reconnaît à son compte de produit (757), et à lui seul : AssetLib::dispose() ne
 * génère que la sortie du patrimoine, le produit de cession étant saisi par l'utilisateur, et
 * Operation::acceptAttachAsset() interdit de rattacher une immobilisation à un compte de produit.
 * Aucun lien journalOperationAsset n'existe donc sur ces écritures.
 *
 * Ce test complète les tests de formules, qui partent d'un contexte fabriqué : il éprouve la requête
 * elle-même, sur de vraies écritures. Il existe parce qu'aucune cession n'est enregistrée en base.
 *
 * Test auto-contenu : insère ses écritures sur une date isolée, dans une transaction annulée.
 *
 * Lancement : dev/test package=vat file=AssetDisposal
 */
class AssetDisposalTest extends \Test {

	const STRUCTURE = \structure\FixtureLib::F1;
	const DATE = '2026-08-20'; // fenêtre isolée : aucune autre écriture ce jour-là
	const HT = 2000.00;
	const VAT = 400.00; // 20 % de 2000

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

	private function insertOperation(string $class, float $amount, string $type, float $vatRate, string $hash, string $vatRule, \journal\Operation $eLinked = new \journal\Operation()): \journal\Operation {

		$eOperation = new \journal\Operation([
			'financialYear' => $this->financialYear(),
			'accountNumber' => $class,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'date' => self::DATE,
			'description' => 'Test cession immobilisation',
			'amount' => $amount,
			'type' => $type,
			'vatRate' => $vatRate,
			'vatRule' => $vatRule,
			'hash' => $hash,
		]);

		if($eLinked->notEmpty()) {
			$eOperation['operation'] = $eLinked;
		}

		// Hors build() : seule la saisie (`OperationLib::prepareOperations()`, formulaire indexé et structure connectée) construit `vatRule`,
		// que `createFromValues()` ne construit pas, quand le cas pose la règle qu'il mesure. La transaction de la méthode emporte la ligne.
		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		return $eOperation;

	}

	/**
	 * Cession vendue 2 000 € HT, TVA 400 € : produit au crédit du 757, TVA au crédit du 44571.
	 *
	 * La règle de TVA est paramétrable parce que les deux valeurs se rencontrent en base : le compte
	 * 757 reçoit VAT_STD_COLLECTED par défaut (AccountLib::getVatRule()), mais le sélecteur du
	 * journal laisse choisir « Avec TVA » sans restriction. Les deux lignes de l'écriture portent
	 * toujours la même règle — c'est ce que vérifie DevObserverLib::checkVatRules().
	 */
	private function insertDisposal(string $vatRule = \journal\Operation::VAT_STD_COLLECTED): void {

		$hash = \journal\OperationLib::generateHash();

		$eProduct = $this->insertOperation(
			\account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS,
			self::HT,
			\journal\Operation::CREDIT,
			20.00,
			$hash,
			$vatRule
		);

		$this->insertOperation(
			\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT,
			self::VAT,
			\journal\Operation::CREDIT,
			0.00,
			$hash,
			$vatRule,
			$eProduct
		);

	}

	private function search(): \Search {

		return new \Search(['minDate' => self::DATE, 'maxDate' => self::DATE, 'financialYear' => new \financialYear\FinancialYear()]);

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

	public function testDisposalIsCollectedFromItsAccount(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$this->insertDisposal();

		$search = $this->search();

		$byRateBase = RawLib::assetDisposal($search, $this->eStructure, 2);

		$this->assertEquals(self::HT, round($byRateBase['20'] ?? 0, 2), 'base HT lue sur le compte 757, ventilée au taux normal');

		$byRate = RawLib::assetDisposalTaxByRate($search, $this->eStructure, 2);

		$this->assertEquals(self::VAT, round($byRate['20'] ?? 0, 2), 'TVA de la cession, ventilée au taux normal');

	}

	/**
	 * Sur le 3517-AGR, la cession a sa propre ligne : la TVA n'apparaît pas en plus dans la ligne du
	 * taux, et le total de TVA brute ne la compte qu'une fois.
	 */
	public function testDisposalIsIsolatedOnItsOwnLine(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$this->insertDisposal();

		$this->setVatSettings(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::ANNUALLY);

		$data = VatLib::getVatDataDeclaration($this->eStructure, $this->eStructure['eFinancialYear'], $this->search(), precision: 2);

		$this->assertEquals(self::HT, round($data['0970-base'] ?? 0, 2), 'ligne 10 - base de la cession');
		$this->assertEquals(self::VAT, round($data['0970'] ?? 0, 2), 'ligne 10 - TVA de la cession');
		$this->assertEquals(0.0, round($data['0207'] ?? 0, 2), 'ligne 04 - la TVA de cession n\'y figure pas');
		$this->assertEquals(self::VAT, round($data['15-number'] ?? 0, 2), 'ligne 15 - TVA comptée une seule fois');

	}

	/**
	 * La CA3 n'a pas de ligne pour les cessions : la TVA reste dans la ligne du taux, et la base
	 * n'apparaît pas séparément.
	 */
	public function testDisposalStaysOnRateLineForCa3(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$this->insertDisposal();

		$this->setVatSettings(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY);

		$data = VatLib::getVatDataDeclaration($this->eStructure, $this->eStructure['eFinancialYear'], $this->search(), precision: 2);

		$this->assertEquals(self::VAT, round($data['0207'] ?? 0, 2), 'ligne 08 - la TVA de cession y reste');
		$this->assertEquals(self::VAT, round($data['16-number'] ?? 0, 2), 'ligne 16 - TVA comptée une seule fois');

	}

	/**
	 * Le produit de cession n'entre pas dans le chiffre d'affaires : les formulaires qui l'isolent
	 * sur leur propre ligne le retranchent de la ligne du taux.
	 *
	 * La base de la ligne du taux tombe donc à zéro par soustraction, et non parce que la cession
	 * serait absente du chiffre d'affaires collecté : elle y est, et doit y être — sans quoi la
	 * soustraction rendrait la ligne négative.
	 */
	public function testDisposalIsNotTurnover(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$this->insertDisposal();

		$this->setVatSettings(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::ANNUALLY);

		$data = VatLib::getVatDataDeclaration($this->eStructure, $this->eStructure['eFinancialYear'], $this->search(), precision: 2);

		$this->assertEquals(0.0, round($data['0207-base'] ?? 0, 2), 'la cession n\'est pas une vente');

	}

	/**
	 * Une cession saisie avec la règle « Avec TVA » se déclare comme celle saisie en « TVA collectée ».
	 *
	 * Les deux collectes doivent porter sur le même périmètre : la base de cession est retranchée de
	 * la ligne du taux, et le compte 757 n'entrait dans le chiffre d'affaires que par la branche
	 * VAT_STD_COLLECTED de getTurnoverOperations(). Avec VAT_STD, la soustraction s'appliquait donc à
	 * un total qui ne contenait pas la cession, et la ligne du taux partait en négatif.
	 */
	public function testDisposalIsCollectedWhateverTheStandardVatRule(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$this->insertDisposal(\journal\Operation::VAT_STD);

		$search = $this->search();

		$this->assertEquals(self::HT, round(RawLib::assetDisposal($search, $this->eStructure, 2)['20'] ?? 0, 2), 'base HT de la cession');
		$this->assertEquals(self::VAT, round(RawLib::assetDisposalTaxByRate($search, $this->eStructure, 2)['20'] ?? 0, 2), 'TVA de la cession');

		$this->setVatSettings(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::ANNUALLY);

		$data = VatLib::getVatDataDeclaration($this->eStructure, $this->eStructure['eFinancialYear'], $search, precision: 2);

		$this->assertEquals(self::HT, round($data['0970-base'] ?? 0, 2), 'ligne 10 - base de la cession');
		$this->assertEquals(self::VAT, round($data['0970'] ?? 0, 2), 'ligne 10 - TVA de la cession');
		$this->assertEquals(0.0, round($data['0207-base'] ?? 0, 2), 'ligne 04 - base ramenée à zéro, et non en négatif');
		$this->assertEquals(0.0, round($data['0207'] ?? 0, 2), 'ligne 04 - la TVA de cession n\'y figure pas');
		$this->assertEquals(self::VAT, round($data['15-number'] ?? 0, 2), 'ligne 15 - TVA comptée une seule fois');

	}

}
?>
