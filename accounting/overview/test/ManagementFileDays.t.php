<?php
namespace overview;

/**
 * Les délais de paiement et les rotations de stocks de « L'équilibre » (R80 à R86), et le bilan de clôture vide qui
 * retire le graphique (R89).
 *
 * Les délais se lisent par `compute()` avec les périodes de `getVatPeriods()` du décor : des périodes vides rendraient
 * tout exercice hors TVA (`getHasVat()`), et la TVA sortirait du flux sans que le cas le voie. Les montants attendus
 * sont posés à la main depuis la règle, le calcul en commentaire ; l'exercice du jour du décor court du 01/01 au
 * 31/12/2026, soit 365 jours (R80, ouverture et clôture comprises), ce que chaque cas vérifie avant de s'en servir.
 *
 * Le décor est celui de `ManagementFileTest`. Un cas qui parcourt les régimes efface les écritures de l'exercice du
 * jour avant chaque tour, les délais n'étant pas des montants qui se lisent par différence.
 *
 * Lancement : dev/test package=overview file=ManagementFileDays
 */
class ManagementFileDaysTest extends \preaccounting\FecFixtureTest {

	const DAYS = 365;

	/**
	 * Délai clients, créances de la clôture sur le chiffre d'affaires toutes taxes (R80), dans les deux tenues (R82).
	 * Assujettie : 1 200 facturés dont 200 de TVA au 44571, 600 encaissés, 600 / (1 000 + 200) × 365 = 182,5.
	 * Non assujettie : 1 000 facturés, 500 encaissés, 500 / 1 000 × 365 = 182,5, le chiffre d'affaires tel quel.
	 */
	public function testCustomerDays(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				return;
			}

			foreach([\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH] as $accountingType) {

				$label = $accountingType.($hasVat ? ', assujettie' : ', non assujettie');

				$this->reset($accountingType, ['2024-01-01' => $hasVat]);

				if($hasVat) {
					$this->write('facture', [['411', 'debit', 1200.0], ['706', 'credit', 1000.0], ['44571', 'credit', 200.0]]);
					$this->write('encaissement', [['512', 'debit', 600.0], ['411', 'credit', 600.0]]);
				} else {
					$this->write('facture', [['411', 'debit', 1000.0], ['706', 'credit', 1000.0]]);
					$this->write('encaissement', [['512', 'debit', 500.0], ['411', 'credit', 500.0]]);
				}

				$values = $this->computeBalance();

				$this->assertEquals(182.5, round($values['customerDays']['days'], 2), $label.' : la moitié de l\'exercice');
				$this->assertTrue($values['customerDays']['hasBalance'], $label.' : une créance à la clôture');

			}

		});

	}

	/**
	 * Délai fournisseurs, dettes de la clôture sur les achats et charges externes toutes taxes (R81), dans les deux
	 * tenues (R82) : 500 au 601 et 100 de TVA au 44566, 300 réglés. Assujettie, 300 / (500 + 100) × 365 = 182,5.
	 * Hors TVA, le 44566 n'entre pas au flux (R131) : 300 / 500 × 365 = 219. La TVA autoliquidée du 445662 n'entre pas
	 * au flux, ni la dette d'immobilisation du 4084 au solde : le délai ne bouge pas.
	 */
	public function testSupplierDays(): void {

		foreach([\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH] as $accountingType) {

			foreach([[TRUE, 182.5, ', assujettie'], [FALSE, 219.0, ', non assujettie']] as [$hasVat, $expected, $regime]) {

				$label = $accountingType.$regime;

				$this->reset($accountingType, ['2024-01-01' => $hasVat]);

				$this->write('facture', [['601', 'debit', 500.0], ['44566', 'debit', 100.0], ['401', 'credit', 600.0]]);
				$this->write('règlement', [['401', 'debit', 300.0], ['512', 'credit', 300.0]]);

				$this->assertEquals($expected, round($this->computeBalance()['supplierDays']['days'], 2), $label.' : délai fournisseurs');

				$this->write('autoliquidation', [['445662', 'debit', 50.0], ['4452', 'credit', 50.0]]);
				$this->write('immobilisation', [['2154', 'debit', 1000.0], ['4084', 'credit', 1000.0]]);

				$values = $this->computeBalance();

				$this->assertEquals($expected, round($values['supplierDays']['days'], 2), $label.' : ni le 445662 ni le 4084');
				$this->assertTrue($values['supplierDays']['hasBalance'], $label.' : une dette à la clôture');

			}

		}

	}

	/**
	 * En engagement, la TVA des comptes d'attente entre au flux (R80, R81, décision du 22/11/2026) : crédits moins
	 * débits du 44587 et du 44588 pour les ventes, débits moins crédits du 44586 et du 44589 pour les achats.
	 * Ventes : 600 au 44587 (100 de TVA), 120 au 44588 (20), un avoir de 120 au 44587 (20) : créances 600, chiffre
	 * d'affaires 500 + 100 - 100 = 500, TVA 100 + 20 - 20 = 100, 600 / 600 × 365 = 365.
	 * Achats : 300 au 44586 (50), 120 au 44589 (20), un avoir de 60 au 44586 (10) : dettes 360, achats
	 * 250 + 100 - 50 = 300, TVA 50 + 20 - 10 = 60, 360 / 360 × 365 = 365.
	 */
	public function testVatWaiting(): void {

		$this->reset(\financialYear\FinancialYear::ACCRUAL, ['2024-01-01' => TRUE]);

		$this->write('vente', [['411', 'debit', 600.0], ['706', 'credit', 500.0], ['44587', 'credit', 100.0]]);
		$this->write('vente à l\'encaissement', [['411', 'debit', 120.0], ['706', 'credit', 100.0], ['44588', 'credit', 20.0]]);
		$this->write('avoir', [['411', 'credit', 120.0], ['706', 'debit', 100.0], ['44587', 'debit', 20.0]]);

		$this->write('achat', [['601', 'debit', 250.0], ['44586', 'debit', 50.0], ['401', 'credit', 300.0]]);
		$this->write('achat au paiement', [['602', 'debit', 100.0], ['44589', 'debit', 20.0], ['401', 'credit', 120.0]]);
		$this->write('avoir reçu', [['401', 'debit', 60.0], ['601', 'credit', 50.0], ['44586', 'credit', 10.0]]);

		$values = $this->computeBalance();

		$this->assertEquals(['balance' => 600.0, 'flow' => 500.0, 'vat' => 100.0], $this->round($values['customers']), 'les ventes et leur TVA d\'attente');
		$this->assertEquals(['balance' => 360.0, 'flow' => 300.0, 'vat' => 60.0], $this->round($values['suppliers']), 'les achats et leur TVA d\'attente');
		$this->assertEquals(365.0, round($values['customerDays']['days'], 2), 'délai clients');
		$this->assertEquals(365.0, round($values['supplierDays']['days'], 2), 'délai fournisseurs');

	}

	/**
	 * La TVA déduite avant règlement (44585), en trésorerie assujettie, seule tenue où elle s'écrit (R81). Une écriture
	 * dont toutes les lignes sont au 445 et dont une au moins est au 44585 transfère une taxe sans passer d'achat : elle
	 * n'entre pas à la TVA des achats, son 44566 compris. Ailleurs, le débit du 44585 remplace la ligne de taxe du
	 * règlement et compte pour la part des charges dans les charges et les immobilisations de l'écriture.
	 *
	 * Chaque exercice d'un cas est lu seul dans l'exercice du jour : N porte la constatation au dépôt de la déclaration,
	 * N+1 le règlement. Achat au 607, 1 000 HT et 200 de TVA ; immobilisation au 2154, 10 000 HT et 2 000 de TVA.
	 */
	public function testVatDeductedUnpaid(): void {

		$purchaseFinding = ['constatation' => [['44566', 'debit', 200.0], ['44585', 'credit', 200.0]]];
		$assetFinding = ['constatation' => [['44562', 'debit', 2000.0], ['44585', 'credit', 2000.0]]];
		$mixedFinding = ['constatation' => [['44566', 'debit', 200.0], ['44562', 'debit', 2000.0], ['44585', 'credit', 2200.0]]];

		$purchasePayment = ['règlement' => [['607', 'debit', 1000.0], ['44585', 'debit', 200.0], ['512', 'credit', 1200.0]]];
		$assetPayment = ['règlement' => [['2154', 'debit', 10000.0], ['44585', 'debit', 2000.0], ['512', 'credit', 12000.0]]];
		$mixedPayment = ['règlement' => [['607', 'debit', 1000.0], ['2154', 'debit', 10000.0], ['44585', 'debit', 2200.0], ['512', 'credit', 13200.0]]];

		$cases = [
			'achat réglé l\'exercice suivant' => [
				['N', $purchaseFinding, 0.0],
				['N+1', $purchasePayment, 200.0],
			],
			'immobilisation réglée l\'exercice suivant' => [
				['N', $assetFinding, 0.0],
				['N+1', $assetPayment, 0.0],
			],
			'facture mixte réglée l\'exercice suivant' => [
				['N', $mixedFinding, 0.0],
				['N+1', $mixedPayment, 200.0],
			],
			'achat réglé le même exercice' => [
				['N', $purchaseFinding + $purchasePayment, 200.0],
			],
			'immobilisation réglée le même exercice' => [
				['N', $assetFinding + $assetPayment, 0.0],
			],
			'facture mixte réglée le même exercice' => [
				['N', $mixedFinding + $mixedPayment, 200.0],
			],
			'règlement partiel d\'un achat, la part déduite sous la taxe de la ligne' => [
				['N+1', ['règlement' => [['607', 'debit', 600.0], ['44566', 'debit', 40.0], ['44585', 'debit', 80.0], ['512', 'credit', 720.0]]], 120.0],
			],
			'règlement partiel d\'une immobilisation, la part déduite sous la taxe de la ligne' => [
				['N+1', ['règlement' => [['2154', 'debit', 6000.0], ['44562', 'debit', 400.0], ['44585', 'debit', 800.0], ['512', 'credit', 7200.0]]], 0.0],
			],
			'achat saisi à la main puis reclassé' => [
				['N', $purchaseFinding, 0.0],
				['N+1', [
					'saisie' => [['607', 'debit', 1000.0], ['44566', 'debit', 200.0], ['512', 'credit', 1200.0]],
					'reclassement' => [['44585', 'debit', 200.0], ['44566', 'credit', 200.0]],
				], 200.0],
			],
			'immobilisation saisie à la main puis reclassée' => [
				['N', $assetFinding, 0.0],
				['N+1', [
					'saisie' => [['2154', 'debit', 10000.0], ['44562', 'debit', 2000.0], ['512', 'credit', 12000.0]],
					'reclassement' => [['44585', 'debit', 2000.0], ['44562', 'credit', 2000.0]],
				], 0.0],
			],
			'avoir reçu, remboursé l\'exercice suivant' => [
				['N', ['constatation' => [['44585', 'debit', 200.0], ['44566', 'credit', 200.0]]], 0.0],
				['N+1', ['remboursement' => [['512', 'debit', 1200.0], ['607', 'credit', 1000.0], ['44585', 'credit', 200.0]]], 0.0],
			],
			'opération diverse qui extourne la constatation' => [
				['N', $purchaseFinding + ['extourne' => [['44585', 'debit', 200.0], ['44566', 'credit', 200.0]]], 0.0],
			],
			// Tout au 445 sans 44585, l'écriture garde sa lecture : 50 au débit du 44566 moins 50 au crédit du 44586
			'reclassement de la TVA d\'une facture non parvenue' => [
				['N', ['reclassement' => [['44566', 'debit', 50.0], ['44586', 'credit', 50.0]]], 0.0],
			],
			// L'avoir d'achat compensé met les charges en solde créditeur : la part est nulle, pas négative
			'règlement d\'une immobilisation compensé par un avoir d\'achat' => [
				['N+1', ['règlement' => [['2154', 'debit', 10000.0], ['44585', 'debit', 2000.0], ['607', 'credit', 100.0], ['512', 'credit', 11900.0]]], 0.0],
			],
		];

		foreach($cases as $case => $exercises) {

			foreach($exercises as [$exercise, $entries, $expected]) {

				$this->reset(\financialYear\FinancialYear::CASH, ['2024-01-01' => TRUE]);

				foreach($entries as $name => $lines) {
					$this->write($name, $lines);
				}

				$this->assertEquals($expected, round($this->computeBalance()['suppliers']['vat'], 2), $case.', exercice '.$exercise);

			}

		}

	}

	/**
	 * La part des charges se lit sur le hors taxe de l'écriture, sans regarder les taux : sur une facture mixte dont
	 * l'achat est à 5,5 % (55 de TVA sur 1 000) et l'immobilisation à 20 % (2 000 sur 10 000), le règlement compte
	 * 2 055 × 1 000 / 11 000 = 186,82 au lieu des 55 de l'achat. Ce cas fixe une limite de la lecture, pas un
	 * comportement voulu : il casse le jour où la part se calcule taux par taux.
	 */
	public function testVatDeductedUnpaidRatesLimit(): void {

		$this->reset(\financialYear\FinancialYear::CASH, ['2024-01-01' => TRUE]);

		$this->write('constatation', [['44566', 'debit', 55.0], ['44562', 'debit', 2000.0], ['44585', 'credit', 2055.0]]);

		$this->assertEquals(0.0, round($this->computeBalance()['suppliers']['vat'], 2), 'exercice N');

		$this->reset(\financialYear\FinancialYear::CASH, ['2024-01-01' => TRUE]);

		$this->write('règlement', [['607', 'debit', 1000.0], ['2154', 'debit', 10000.0], ['44585', 'debit', 2055.0], ['512', 'credit', 13055.0]]);

		$this->assertEquals(186.82, round($this->computeBalance()['suppliers']['vat'], 2), 'exercice N+1, la part approchée par le hors taxe');

	}

	/**
	 * Le 44586 et le 44589 gardent leur lecture, débits moins crédits, à côté d'une constatation au 44585 qui n'entre
	 * pas : 50 + 20 - 10 = 60 (R81).
	 */
	public function testVatWaitingBesideDeductedUnpaid(): void {

		$this->reset(\financialYear\FinancialYear::CASH, ['2024-01-01' => TRUE]);

		$this->write('constatation', [['44566', 'debit', 200.0], ['44585', 'credit', 200.0]]);
		$this->write('achat', [['601', 'debit', 250.0], ['44586', 'debit', 50.0], ['401', 'credit', 300.0]]);
		$this->write('achat au paiement', [['602', 'debit', 100.0], ['44589', 'debit', 20.0], ['401', 'credit', 120.0]]);
		$this->write('avoir reçu', [['401', 'debit', 60.0], ['601', 'credit', 50.0], ['44586', 'credit', 10.0]]);

		$this->assertEquals(60.0, round($this->computeBalance()['suppliers']['vat'], 2), 'TVA des achats');

	}

	/**
	 * Le 4457 est lu en crédits seuls et le 44566 en débits seuls, la liquidation de la TVA les soldant : un avoir
	 * émis au débit du 44571, ou reçu au crédit du 44566, réduit le flux hors taxe sans réduire sa TVA (R80, R81).
	 * Ce cas fixe une limite écrite dans la règle, pas un comportement voulu : il casse le jour où la règle change.
	 * Ventes : 1 200 facturés dont 200 au 44571, un avoir de 600 dont 100 au 44571, créances 600, chiffre d'affaires
	 * 500, TVA 200, 600 / 700 × 365 = 312,86. Achats : 600 dont 100 au 44566, un avoir de 300 dont 50 au 44566,
	 * dettes 300, achats 250, TVA 100, 300 / 350 × 365 = 312,86.
	 */
	public function testCreditNoteVatLimit(): void {

		$this->reset(\financialYear\FinancialYear::ACCRUAL, ['2024-01-01' => TRUE]);

		$this->write('facture', [['411', 'debit', 1200.0], ['706', 'credit', 1000.0], ['44571', 'credit', 200.0]]);
		$this->write('avoir émis', [['411', 'credit', 600.0], ['706', 'debit', 500.0], ['44571', 'debit', 100.0]]);

		$this->write('facture reçue', [['601', 'debit', 500.0], ['44566', 'debit', 100.0], ['401', 'credit', 600.0]]);
		$this->write('avoir reçu', [['401', 'debit', 300.0], ['601', 'credit', 250.0], ['44566', 'credit', 50.0]]);

		$values = $this->computeBalance();

		$this->assertEquals(['balance' => 600.0, 'flow' => 500.0, 'vat' => 200.0], $this->round($values['customers']), 'l\'avoir émis ne réduit pas la TVA des ventes');
		$this->assertEquals(['balance' => 300.0, 'flow' => 250.0, 'vat' => 100.0], $this->round($values['suppliers']), 'l\'avoir reçu ne réduit pas la TVA des achats');
		$this->assertEquals(312.86, round($values['customerDays']['days'], 2), 'délai clients');
		$this->assertEquals(312.86, round($values['supplierDays']['days'], 2), 'délai fournisseurs');

	}

	/**
	 * Le report des soldes (`isOpening`) n'entre pas au flux (R80, R81), même quand une autre ligne de la même écriture
	 * porte le même compte (point 16 du plan, `getMovements()`). L'écriture d'ouverture reporte 100 au 44587, 50 au
	 * 44571 et 40 au 44586, et porte hors report 30 au crédit du 44587 et 10 au débit du 44586 : seules ces deux
	 * lignes comptent, TVA des ventes 30, des achats 10.
	 */
	public function testVatReport(): void {

		$this->reset(\financialYear\FinancialYear::ACCRUAL, ['2024-01-01' => TRUE]);

		$this->write('ouverture', [
			['411', 'debit', 150.0, TRUE],
			['44587', 'credit', 100.0, TRUE],
			['44571', 'credit', 50.0, TRUE],
			['44586', 'debit', 40.0, TRUE],
			['401', 'credit', 40.0, TRUE],
			['411', 'debit', 30.0],
			['44587', 'credit', 30.0],
			['44586', 'debit', 10.0],
			['401', 'credit', 10.0],
		], opening: TRUE);

		$values = ManagementFileLib::computeFinancialYear($this->getFinancialYear());

		$this->assertEquals(30.0, round($values['customers']['vat'], 2), 'TVA des ventes, hors report');
		$this->assertEquals(10.0, round($values['suppliers']['vat'], 2), 'TVA des achats, hors report');

	}

	/**
	 * La TVA entre au flux dès que l'exercice n'est pas hors TVA de bout en bout, sans prorata (R61, § 10 de la
	 * spécification) : 1 200 facturés dont 200 au 44571, rien d'encaissé. Assujettie à partir du 01/06/2026,
	 * 1 200 / (1 000 + 200) × 365 = 365. Hors TVA tout l'exercice, le 44571 n'entre pas (R131) :
	 * 1 200 / 1 000 × 365 = 438.
	 */
	public function testVatPartial(): void {

		foreach([
			'assujettie en partie' => [['2024-01-01' => FALSE, '2026-06-01' => TRUE], 365.0],
			'hors TVA de bout en bout' => [['2024-01-01' => FALSE], 438.0],
		] as $case => [$history, $expected]) {

			$this->reset(\financialYear\FinancialYear::ACCRUAL, $history);

			$this->write('facture', [['411', 'debit', 1200.0], ['706', 'credit', 1000.0], ['44571', 'credit', 200.0]]);

			$this->assertEquals($expected, round($this->computeBalance()['customerDays']['days'], 2), $case);

		}

	}

	/**
	 * Un exercice d'engagement sans créance ni dette a 0 jour (R82, R85, CL-128) : ses factures entrent au compte du
	 * tiers à leur date, un solde nul dit que rien n'était dû.
	 */
	public function testAccrualNoBalance(): void {

		$this->reset(\financialYear\FinancialYear::ACCRUAL, ['2024-01-01' => FALSE]);

		$this->write('vente encaissée', [['512', 'debit', 1000.0], ['706', 'credit', 1000.0]]);
		$this->write('achat payé', [['601', 'debit', 500.0], ['512', 'credit', 500.0]]);

		$values = $this->computeBalance();

		$this->assertTrue($values['isAccrual'], 'exercice d\'engagement');
		$this->assertEquals(['days' => 0.0, 'hasBalance' => FALSE], $values['customerDays'], 'délai clients');
		$this->assertEquals(['days' => 0.0, 'hasBalance' => FALSE], $values['supplierDays'], 'délai fournisseurs');

	}

	/**
	 * Un exercice de trésorerie sans constatation n'a ni créance ni dette (R82, CL-133) : `hasBalance` faux, que la
	 * page rend par « Aucune créance enregistrée » et « Aucune dette enregistrée ».
	 */
	public function testCashNoBalance(): void {

		$this->reset(\financialYear\FinancialYear::CASH, ['2024-01-01' => FALSE]);

		$this->write('vente encaissée', [['512', 'debit', 1000.0], ['706', 'credit', 1000.0]]);
		$this->write('achat payé', [['601', 'debit', 500.0], ['512', 'credit', 500.0]]);

		$values = $this->computeBalance();

		$this->assertFalse($values['isAccrual'], 'exercice de trésorerie');
		$this->assertFalse($values['customerDays']['hasBalance'], 'aucune créance');
		$this->assertFalse($values['supplierDays']['hasBalance'], 'aucune dette');

	}

	/**
	 * Un historique qui mêle les deux tenues se lit exercice par exercice (R82, CL-128) : l'exercice du jour à
	 * l'engagement, le suivant en trésorerie, chacun avec 1 000 de ventes encaissées et 500 d'achats payés, sans
	 * créance ni dette. L'engagement a 0 jour, la trésorerie n'a ni créance ni dette, que la page rend par ses phrases.
	 */
	public function testMixedHistory(): void {

		$this->reset(\financialYear\FinancialYear::ACCRUAL, ['2024-01-01' => FALSE]);

		$eFinancialYear = $this->getFinancialYear();
		$eFinancialYearNext = \financialYear\FinancialYearLib::getNextFinancialYear($eFinancialYear);

		// Sans build() : la tenue d'un exercice ne change pas ainsi par le formulaire, et le rollback la remet. Le cas repart d'un exercice suivant vide, ce que le produit ne fait que par la remise à zéro de la comptabilité
		\financialYear\FinancialYear::model()->whereId($eFinancialYearNext['id'])->update(['accountingType' => \financialYear\FinancialYear::CASH]);
		\journal\Operation::model()->whereFinancialYear($eFinancialYearNext)->delete();
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eFinancialYearNext = \financialYear\FinancialYear::model()->select(\financialYear\FinancialYear::getSelection())->whereId($eFinancialYearNext['id'])->get();

		foreach([$eFinancialYear, $eFinancialYearNext] as $eFinancialYearWritten) {
			$this->write('vente encaissée', [['512', 'debit', 1000.0], ['706', 'credit', 1000.0]], eFinancialYear: $eFinancialYearWritten);
			$this->write('achat payé', [['601', 'debit', 500.0], ['512', 'credit', 500.0]], eFinancialYear: $eFinancialYearWritten);
		}

		$cFinancialYear = new \Collection([$eFinancialYear['id'] => $eFinancialYear, $eFinancialYearNext['id'] => $eFinancialYearNext]);
		$values = ManagementFileLib::compute($cFinancialYear, ManagementFileLib::PAGE_BALANCE, ManagementFileLib::getVatPeriods($this->eStructure, $eFinancialYearNext));

		$this->assertTrue($values[$eFinancialYear['id']]['isAccrual'], 'l\'exercice du jour est à l\'engagement');
		$this->assertEquals(['days' => 0.0, 'hasBalance' => FALSE], $values[$eFinancialYear['id']]['customerDays'], 'engagement : délai clients');
		$this->assertEquals(['days' => 0.0, 'hasBalance' => FALSE], $values[$eFinancialYear['id']]['supplierDays'], 'engagement : délai fournisseurs');

		$this->assertFalse($values[$eFinancialYearNext['id']]['isAccrual'], 'le suivant est en trésorerie');
		$this->assertFalse($values[$eFinancialYearNext['id']]['customerDays']['hasBalance'], 'trésorerie : aucune créance');
		$this->assertFalse($values[$eFinancialYearNext['id']]['supplierDays']['hasBalance'], 'trésorerie : aucune dette');

	}

	/**
	 * Un exercice de trésorerie dont la clôture constate une vente au 411, sa TVA au 44587 (R82, CL-132, CL-136) : le
	 * délai est calculé, et la TVA d'attente entre au flux. 600 encaissés dont 100 au 44571, 120 constatés dont 20 au
	 * 44587 : 120 / (600 + 100 + 20) × 365 = 60,83.
	 */
	public function testCashWithConstatation(): void {

		$this->reset(\financialYear\FinancialYear::CASH, ['2024-01-01' => TRUE]);

		$this->write('ventes encaissées', [['512', 'debit', 600.0], ['706', 'credit', 500.0], ['44571', 'credit', 100.0]]);
		$this->write('créance constatée à la clôture', [['411', 'debit', 120.0], ['706', 'credit', 100.0], ['44587', 'credit', 20.0]]);

		$values = $this->computeBalance();

		$this->assertEquals(['balance' => 120.0, 'flow' => 600.0, 'vat' => 120.0], $this->round($values['customers']), 'la créance, les ventes et toute leur TVA');
		$this->assertEquals(60.83, round($values['customerDays']['days'], 2), 'délai clients');

	}

	/**
	 * Deux exercices de trésorerie (R82, CL-134) : une dette de 120 constatée au 401 à la clôture du premier, sa TVA de
	 * 20 au 44586, reportée puis extournée à l'ouverture du second et payée dans le second. Les achats du second ne la
	 * comptent pas : l'extourne retire 100 au 601 et 20 au 44586, le paiement remet 100 au 601 et 20 au 44566. Avec un
	 * autre achat payé de 300 et 60 de TVA, achats 300, TVA 60, et plus de dette au 401.
	 */
	public function testCashReversal(): void {

		$this->reset(\financialYear\FinancialYear::CASH, ['2024-01-01' => TRUE]);

		$this->write('report', [['401', 'credit', 120.0, TRUE], ['110', 'debit', 120.0, TRUE]], opening: TRUE);
		$this->write('extourne de la dette constatée', [['401', 'debit', 120.0], ['601', 'credit', 100.0], ['44586', 'credit', 20.0]], opening: TRUE);
		$this->write('paiement de la dette', [['601', 'debit', 100.0], ['44566', 'debit', 20.0], ['512', 'credit', 120.0]]);
		$this->write('autre achat', [['602', 'debit', 300.0], ['44566', 'debit', 60.0], ['512', 'credit', 360.0]]);

		$values = $this->computeBalance();

		$this->assertEquals(300.0, round($values['suppliers']['flow'], 2), 'les achats ne comptent pas la dette de l\'exercice d\'avant');
		$this->assertEquals(60.0, round($values['suppliers']['vat'], 2), 'leur TVA non plus');
		$this->assertFalse($values['supplierDays']['hasBalance'], 'la dette est soldée');

	}

	/**
	 * Le même côté clients (R82, CL-134) : une créance de 120 constatée au 411 à la clôture du premier exercice, sa
	 * TVA de 20 au 44587, reportée puis extournée à l'ouverture du second et encaissée dans le second. Le chiffre
	 * d'affaires du second ne la compte pas : l'extourne retire 100 au 706 et 20 au 44587, l'encaissement remet 100 au
	 * 706 et 20 au 44571. Avec une autre vente encaissée de 500 et 100 de TVA, chiffre d'affaires 500, TVA 100, et
	 * plus de créance au 411.
	 */
	public function testCashReversalCustomer(): void {

		$this->reset(\financialYear\FinancialYear::CASH, ['2024-01-01' => TRUE]);

		$this->write('report', [['411', 'debit', 120.0, TRUE], ['110', 'credit', 120.0, TRUE]], opening: TRUE);
		$this->write('extourne de la créance constatée', [['411', 'credit', 120.0], ['706', 'debit', 100.0], ['44587', 'debit', 20.0]], opening: TRUE);
		$this->write('encaissement de la créance', [['512', 'debit', 120.0], ['706', 'credit', 100.0], ['44571', 'credit', 20.0]]);
		$this->write('autre vente', [['512', 'debit', 600.0], ['706', 'credit', 500.0], ['44571', 'credit', 100.0]]);

		$values = $this->computeBalance();

		$this->assertEquals(500.0, round($values['customers']['flow'], 2), 'le chiffre d\'affaires ne compte pas la créance de l\'exercice d\'avant');
		$this->assertEquals(100.0, round($values['customers']['vat'], 2), 'sa TVA non plus');
		$this->assertFalse($values['customerDays']['hasBalance'], 'la créance est soldée');

	}

	/**
	 * Trésorerie puis engagement, porte ouverte (CL-135, CL-140) : la créance constatée à la clôture de trésorerie
	 * n'est pas extournée, elle reste en à-nouveau et l'encaissement de l'exercice d'engagement la solde avec sa TVA
	 * d'attente. Une vente de 120 dont 20 de TVA, facturée en 1984 et encaissée en 1985 : la clôture de 1984 porte
	 * 100 de chiffre d'affaires et 20 de TVA d'attente, le règlement de 1985 aucun chiffre d'affaires, et la TVA
	 * d'attente qu'il solde annule celle qu'il rend exigible. Sur les deux exercices, le flux toutes taxes vaut 120,
	 * le facturé, et le chiffre d'affaires 100 : rien n'est compté deux fois (R80).
	 *
	 * Le décor passe par la clôture et l'ouverture du produit, comme `EntryBalanceSettlementTest::testReceivable()`,
	 * pour casser si l'une ou l'autre change d'écriture. Il est posé en 1984 et 1985, loin des exercices du décor.
	 */
	public function testCashThenAccrual(): void {

		$this->setAdminOnline();
		$this->setVatHistory(['1984-01-01' => TRUE]);
		$this->setHasVat(TRUE);

		$financialYears = [];

		foreach([1984 => \financialYear\FinancialYear::CASH, 1985 => \financialYear\FinancialYear::ACCRUAL] as $year => $accountingType) {

			$eFinancialYear = \financialYear\FinancialYearLib::initializeFirst($this->eStructure, [
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
				'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
				'accountingType' => $accountingType,
				'plan' => \financialYear\FinancialYear::AGRICULTURAL,
				'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
			], origin: 'onboarding');

			$financialYears[] = \financialYear\FinancialYear::model()->select(\financialYear\FinancialYear::getSelection())->whereId($eFinancialYear['id'])->get();

		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		[$eFinancialYearCash, $eFinancialYearAccrual] = $financialYears;

		$this->setClock('1984-12-10 12:00:00');
		$eInvoice = $this->createInvoice($this->createSaleWithItems([[120.0, 20.0]], withPayment: FALSE));

		$this->setClock('1985-02-01 12:00:00');
		$this->payInvoice($eInvoice, 120.0);

		$this->closeCash($eFinancialYearCash, $eInvoice);

		$this->assertFalse(\financialYear\OpeningLib::isReversing($eFinancialYearCash, $eFinancialYearAccrual), 'porte ouverte, la créance n\'est pas extournée');

		\financialYear\OpeningLib::open($eFinancialYearCash, $eFinancialYearAccrual, [], []);

		$this->setAdminOnline();
		\preaccounting\ImportLib::do($this->getStructureAccounting(), 'invoice', '1985-02-01', $this->getRegister(), \invoicing\Invoicing::OUT);

		$flow = 0.0;
		$sales = 0.0;

		foreach([$eFinancialYearCash, $eFinancialYearAccrual] as $eFinancialYear) {

			$customers = ManagementFileLib::computeFinancialYear($eFinancialYear)['customers'];

			$flow += $customers['flow'] + $customers['vat'];
			$sales += $customers['flow'];

		}

		$this->assertEquals(120.0, round($flow, 2), 'le flux toutes taxes des deux exercices est le facturé');
		$this->assertEquals(100.0, round($sales, 2), 'la vente n\'est comptée qu\'une fois');

	}

	/**
	 * Un flux nul ou négatif donne un tiret, avant toute lecture du solde, dans les deux tenues (R85) : 400 facturés
	 * et 600 d'avoirs remboursés, chiffre d'affaires de -200 contre 400 de créances ; 400 d'achats à crédit et 600
	 * d'avoirs reçus, achats de -200 contre 400 de dettes.
	 */
	public function testNegativeFlow(): void {

		foreach([\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH] as $accountingType) {

			$this->reset($accountingType, ['2024-01-01' => FALSE]);

			$this->write('facture', [['411', 'debit', 400.0], ['706', 'credit', 400.0]]);
			$this->write('avoir remboursé', [['706', 'debit', 600.0], ['512', 'credit', 600.0]]);
			$this->write('achat', [['601', 'debit', 400.0], ['401', 'credit', 400.0]]);
			$this->write('avoir reçu', [['512', 'debit', 600.0], ['601', 'credit', 600.0]]);

			$values = $this->computeBalance();

			$this->assertEquals(NULL, $values['customerDays']['days'], $accountingType.' : délai clients');
			$this->assertEquals(NULL, $values['supplierDays']['days'], $accountingType.' : délai fournisseurs');

		}

	}

	/**
	 * Les soldes se lisent compte par compte (R80, R81, R29) : un 412 créditeur, un 419 et un sous-compte client
	 * créditeur ne réduisent pas les 1 000 de créances ; un 402 débiteur et un 409 ne réduisent pas les 500 de dettes
	 * (CL-82).
	 */
	public function testCompensation(): void {

		$this->reset(\financialYear\FinancialYear::ACCRUAL, ['2024-01-01' => FALSE]);

		$this->write('facture', [['411', 'debit', 1000.0], ['706', 'credit', 1000.0]]);
		$this->write('client créditeur', [['512', 'debit', 450.0], ['412', 'credit', 300.0], ['419', 'credit', 100.0], ['4111', 'credit', 50.0]]);
		$this->write('achat', [['601', 'debit', 500.0], ['401', 'credit', 500.0]]);
		$this->write('fournisseur débiteur', [['402', 'debit', 100.0], ['409', 'debit', 50.0], ['512', 'credit', 150.0]]);

		$values = ManagementFileLib::computeFinancialYear($this->getFinancialYear());

		$this->assertEquals(1000.0, round($values['customers']['balance'], 2), 'créances');
		$this->assertEquals(500.0, round($values['suppliers']['balance'], 2), 'dettes');

	}

	/**
	 * Aucun plafond (CL-88) : 1 000 de créances reportées et 1 000 facturés non encaissés, sur 1 000 de chiffre
	 * d'affaires, 2 000 / 1 000 × 365 = 730.
	 */
	public function testLongDelay(): void {

		$this->reset(\financialYear\FinancialYear::ACCRUAL, ['2024-01-01' => FALSE]);

		$this->write('report', [['411', 'debit', 1000.0, TRUE], ['110', 'credit', 1000.0, TRUE]], opening: TRUE);
		$this->write('facture', [['411', 'debit', 1000.0], ['706', 'credit', 1000.0]]);

		$this->assertEquals(730.0, round($this->computeBalance()['customerDays']['days'], 2), 'deux fois l\'exercice');

	}

	/**
	 * Un exercice qui ne dure pas douze mois garde ses jours réels (R80, R86, CL-89, CL-90) : 500 de créances sur
	 * 1 000 de chiffre d'affaires. Six mois, du 01/07 au 31/12/2026, 184 jours : 92. Dix-huit mois, du 01/01/2026 au
	 * 30/06/2027, 365 + 181 = 546 jours : 273.
	 */
	public function testShortExercise(): void {

		$eFinancialYear = $this->getFinancialYear();
		$eFinancialYearNext = \financialYear\FinancialYearLib::getNextFinancialYear($eFinancialYear);

		foreach([
			'six mois' => ['2026-07-01', '2026-12-31', 184, 92.0],
			'dix-huit mois' => ['2026-01-01', '2027-06-30', 546, 273.0],
		] as $case => [$startDate, $endDate, $days, $expected]) {

			// Sans build() : les dates d'un exercice ne se déplacent pas ainsi par le formulaire, et le rollback les remet. L'exercice suivant recule d'autant pour ne pas chevaucher.
			\financialYear\FinancialYear::model()->whereId($eFinancialYear['id'])->update(['startDate' => $startDate, 'endDate' => $endDate]);
			\financialYear\FinancialYear::model()->whereId($eFinancialYearNext['id'])->update(['startDate' => date('Y-m-d', strtotime($endDate.' +1 day'))]);
			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

			$this->reset(\financialYear\FinancialYear::ACCRUAL, ['2024-01-01' => FALSE], $days);

			$this->write('facture', [['411', 'debit', 1000.0], ['706', 'credit', 1000.0]]);
			$this->write('encaissement', [['512', 'debit', 500.0], ['411', 'credit', 500.0]]);

			$this->assertEquals($expected, round($this->computeBalance()['customerDays']['days'], 2), $case);

		}

	}

	/**
	 * Un premier exercice sans bilan d'ouverture tourne sur la moitié de son stock de clôture (R83, CL-65) : 2 000
	 * d'approvisionnements au 3100 constatés contre le 6031, 4 000 achetés au 601. Stock moyen (0 + 2 000) / 2 = 1 000,
	 * consommation 4 000 - 2 000 = 2 000, 1 000 / 2 000 × 365 = 182,5.
	 */
	public function testRotationFirstExercise(): void {

		$this->reset(\financialYear\FinancialYear::ACCRUAL, ['2024-01-01' => FALSE]);

		$this->write('achats', [['601', 'debit', 4000.0], ['512', 'credit', 4000.0]]);
		$this->write('inventaire', [['3100', 'debit', 2000.0], ['6031', 'credit', 2000.0]]);

		$supplies = ManagementFileLib::computeFinancialYear($this->getFinancialYear())['rotations']['supplies'];

		$this->assertTrue($supplies['hasStock'], 'un stock');
		$this->assertEquals(182.5, round($supplies['days'], 2), 'la moitié de l\'exercice');

	}

	/**
	 * Les produits et les marchandises (R83), sans stock d'ouverture. Produits : 1 000 au 3500 contre le 7135, 4 000
	 * vendus au 701, (0 + 1 000) / 2 / 4 000 × 365 = 45,63. Marchandises : 600 au 3700 contre le 6037, 2 400 achetées
	 * au 607, coût d'achat 2 400 - 600 = 1 800, (0 + 600) / 2 / 1 800 × 365 = 60,83.
	 */
	public function testRotations(): void {

		$this->reset(\financialYear\FinancialYear::ACCRUAL, ['2024-01-01' => FALSE]);

		$this->write('ventes', [['512', 'debit', 4000.0], ['701', 'credit', 4000.0]]);
		$this->write('inventaire des produits', [['3500', 'debit', 1000.0], ['7135', 'credit', 1000.0]]);
		$this->write('achats de marchandises', [['607', 'debit', 2400.0], ['512', 'credit', 2400.0]]);
		$this->write('inventaire des marchandises', [['3700', 'debit', 600.0], ['6037', 'credit', 600.0]]);

		$rotations = ManagementFileLib::computeFinancialYear($this->getFinancialYear())['rotations'];

		$this->assertEquals(45.63, round($rotations['products']['days'], 2), 'produits en stock');
		$this->assertEquals(60.83, round($rotations['goods']['days'], 2), 'marchandises');

	}

	/**
	 * Sans classe 3, aucune des trois natures n'a de stock (R84, CL-64), que la page rend par « Aucun stock
	 * enregistré » dans chaque case.
	 */
	public function testNoStock(): void {

		$this->reset(\financialYear\FinancialYear::ACCRUAL, ['2024-01-01' => FALSE]);

		$this->write('achats', [['601', 'debit', 4000.0], ['512', 'credit', 4000.0]]);

		$rotations = ManagementFileLib::computeFinancialYear($this->getFinancialYear())['rotations'];

		foreach(['supplies', 'products', 'goods'] as $nature) {
			$this->assertFalse($rotations[$nature]['hasStock'], $nature);
		}

	}

	/**
	 * Les animaux et végétaux en terre (3112 à 3115) n'entrent dans aucune rotation (R83) : un 3113 seul laisse les
	 * trois natures sans stock.
	 */
	public function testLivingStock(): void {

		$this->reset(\financialYear\FinancialYear::ACCRUAL, ['2024-01-01' => FALSE]);

		$this->write('achats', [['601', 'debit', 4000.0], ['512', 'credit', 4000.0]]);
		$this->write('inventaire des animaux', [['3113', 'debit', 1000.0], ['6031', 'credit', 1000.0]]);

		$rotations = ManagementFileLib::computeFinancialYear($this->getFinancialYear())['rotations'];

		foreach(['supplies', 'products', 'goods'] as $nature) {
			$this->assertFalse($rotations[$nature]['hasStock'], $nature);
		}

	}

	/**
	 * Un solde sur un compte de stock retiré du plan compte par sa racine (CL-107) : 1 000 au 3200 contre le 6032,
	 * 3 000 achetés au 601, puis le 3200 retiré. Stock moyen 500, consommation 3 000 - 1 000 = 2 000,
	 * 500 / 2 000 × 365 = 91,25.
	 */
	public function testDeletedAccount(): void {

		$this->reset(\financialYear\FinancialYear::ACCRUAL, ['2024-01-01' => FALSE]);

		$this->write('achats', [['601', 'debit', 3000.0], ['512', 'credit', 3000.0]]);
		$this->write('inventaire', [['3200', 'debit', 1000.0], ['6032', 'credit', 1000.0]]);

		$this->assertTrue(\account\Account::model()->whereClass('3200')->count() > 0, 'le compte est au plan avant d\'en être retiré');

		// Sans le Lib : le produit refuse de retirer un compte qui porte des écritures, et c'est l'état que le cas éprouve ; le rollback le remet
		\account\Account::model()->whereClass('3200')->delete();

		$supplies = ManagementFileLib::computeFinancialYear($this->getFinancialYear())['rotations']['supplies'];

		$this->assertTrue($supplies['hasStock'], 'le stock compte');
		$this->assertEquals(91.25, round($supplies['days'], 2), 'par sa racine');

	}

	/**
	 * Un bilan de clôture sans aucun montant retire le graphique (R89, CL-138) ; un seul montant le garde.
	 */
	public function testEmptyBalance(): void {

		$this->reset(\financialYear\FinancialYear::ACCRUAL, ['2024-01-01' => FALSE]);

		$this->assertTrue(ManagementFileLib::computeFinancialYear($this->getFinancialYear())['closing']['isEmpty'], 'sans écriture');

		// Les soldes d'un exercice sans écriture sont mis à zéro, production vendue comprise : la rotation des produits la lit
		$values = ManagementFileLib::computeFinancialYear($this->getFinancialYear());

		$this->assertEquals(0.0, $values['customers']['flow'], 'sans écriture, aucun flux clients');
		$this->assertEquals(['days' => NULL, 'hasStock' => FALSE], $values['rotations']['products'], 'sans écriture, aucune rotation des produits');

		$this->write('apport', [['512', 'debit', 100.0], ['101', 'credit', 100.0]]);

		$this->assertFalse(ManagementFileLib::computeFinancialYear($this->getFinancialYear())['closing']['isEmpty'], 'avec un apport');

	}

	/**
	 * Une écriture d'ouverture qui porte sur un même compte une ligne de report et une autre ligne (point 16 du plan,
	 * `getMovements()`) laisse les gardes du tableau à zéro (R18, R30), et son hash lu par le tableau.
	 */
	public function testGroupingKeepsGaps(): void {

		$this->reset(\financialYear\FinancialYear::ACCRUAL, ['2024-01-01' => TRUE]);

		$hash = $this->write('ouverture', [
			['512', 'debit', 1000.0, TRUE],
			['101', 'credit', 1000.0, TRUE],
			['411', 'debit', 120.0],
			['512', 'credit', 120.0],
		], opening: TRUE);

		$this->write('vente', [['411', 'debit', 600.0], ['706', 'credit', 500.0], ['44571', 'credit', 100.0]]);

		$gaps = ManagementFileLib::computeFinancialYear($this->getFinancialYear())['gaps'];

		foreach(['financing', 'treasury', 'opening', 'closing', 'result'] as $key) {
			$this->assertEquals(0.0, round($gaps[$key], 2), $key);
		}

		$this->assertFalse(array_key_exists($hash, $gaps['hashes']), 'l\'écriture d\'ouverture est lue par le tableau');

	}

	private function computeBalance(): array {

		$eFinancialYear = $this->getFinancialYear();
		$vatPeriods = ManagementFileLib::getVatPeriods($this->eStructure, $eFinancialYear);

		return ManagementFileLib::compute(new \Collection([$eFinancialYear['id'] => $eFinancialYear]), ManagementFileLib::PAGE_BALANCE, $vatPeriods)[$eFinancialYear['id']];

	}

	/**
	 * L'exercice du jour en comptabilité, dans la tenue du cas, sans écriture, et l'assujettissement du cas. Les jours
	 * de l'exercice sont vérifiés avant que le cas s'en serve.
	 */
	private function reset(string $accountingType, array $vatHistory, int $days = self::DAYS): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType($accountingType);
		$this->setVatHistory($vatHistory);

		$eFinancialYear = $this->getFinancialYear();

		// Sans le Lib : le cas repart d'un exercice vide à chaque tour, ce que le produit ne fait que par la remise à zéro de toute la comptabilité ; le rollback rend les écritures
		\journal\Operation::model()->whereFinancialYear($eFinancialYear)->delete();

		$this->assertEquals($days, ManagementFileLib::computeFinancialYear($eFinancialYear)['days'], 'jours de l\'exercice');

	}

	private function round(array $values): array {
		return array_map(fn(float $value) => round($value, 2), $values);
	}

	/**
	 * L'écriture sous un seul hash, au jour du test ; une écriture d'ouverture se date du premier jour de l'exercice
	 * sous la lettre des à-nouveaux, comme `ManagementFileTest::write()`. Une ligne dont le quatrième élément est vrai
	 * est une ligne du report des soldes. Écrite dans un autre exercice que celui du jour, l'écriture se date de son
	 * premier jour.
	 */
	private function write(string $name, array $lines, bool $opening = FALSE, \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): string {

		if($eFinancialYear->empty()) {
			$eFinancialYear = $this->getFinancialYear();
		}

		$date = ($opening or \Clock::date() < $eFinancialYear['startDate'] or \Clock::date() > $eFinancialYear['endDate']) ? $eFinancialYear['startDate'] : \Clock::date();

		$hash = \journal\OperationLib::generateHash($opening ? \journal\JournalSetting::HASH_LETTER_RETAINED : \journal\JournalSetting::HASH_LETTER_WRITE);

		foreach($lines as $line) {

			[$class, $type, $amount] = $line;

			$this->openAccount($class, 'Compte '.$class.' du décor');

			$eOperation = \journal\OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'date' => $date,
				'paymentDate' => NULL,
				'description' => 'TEST '.$name,
				'document' => 'TEST-'.$class,
				'amount' => $amount,
				'type' => match($type) {
					'debit' => \journal\Operation::DEBIT,
					'credit' => \journal\Operation::CREDIT,
				},
				'vatRate' => 0,
			]);

			if($line[3] ?? FALSE) {
				// Sans build() : seul le report des soldes de l'ouverture pose `isOpening`, aucun formulaire ne le porte ; le rollback le défait
				\journal\Operation::model()->update($eOperation, ['isOpening' => TRUE]);
			}

		}

		return $hash;

	}

	/**
	 * En trésorerie, la clôture constate la facture restée due au dernier jour, cochée comme l'utilisateur la coche,
	 * par `ClosingAccrualLib::writeEntry()`, comme `EntryBalanceSettlementTest::closePreviousYear()`. Puis l'exercice
	 * est clos et ses écritures numérotées.
	 */
	private function closeCash(\financialYear\FinancialYear $eFinancialYear, \selling\Invoice $eInvoice): void {

		$eStructure = $this->getStructureAccounting();
		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);

		$candidates = array_values(array_filter(
			\financialYear\ClosingAccrualLib::getCandidates($eStructure, $eFinancialYear, $cAccount),
			fn(array $candidate) => $candidate['source'] === \financialYear\ClosingAccrualLib::SOURCE_INVOICE and $candidate['id'] === $eInvoice['id']
		));

		$this->assertEquals(1, count($candidates), 'la clôture en trésorerie propose la facture restée due');

		$candidates[0]['isChecked'] = TRUE;

		$eReconciliation = \financialYear\ReconciliationLib::getEntryHolder($eFinancialYear, \financialYear\ReconciliationLib::CHECK_ACCRUAL, \financialYear\ReconciliationLib::CHECK_ACCRUAL);

		\financialYear\ClosingAccrualLib::writeEntry($eFinancialYear, $eReconciliation, $candidates, \financialYear\ClosingAccrualLib::getEntryLines($candidates, $cAccount, $eFinancialYear), 'Créances du décor');

		\journal\OperationLib::setNumbers($eFinancialYear);

		// La clôture passe les refus de `ClosingLib::CLOSE_REFUSALS`, que ce décor n'a pas à rejouer : seuls comptent l'état clos, que l'ouverture et `FecLib` lisent
		\financialYear\FinancialYear::model()->update($eFinancialYear, ['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => \Clock::date()]);
		$eFinancialYear['status'] = \financialYear\FinancialYear::CLOSE;
		$eFinancialYear['closeDate'] = \Clock::date();

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Le règlement de la facture, du jour, par un virement rapproché d'un mouvement bancaire du jour. */
	private function payInvoice(\selling\Invoice $eInvoice, float $amount): void {

		$this->createPayment($eInvoice, $amount, $this->getMethodTransfer());

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);

		$ePayment = \payment\PaymentTransactionLib::getAll($eInvoice, \payment\Payment::getSelection() + ['invoice' => \selling\Invoice::getSelection()])
			->find(fn($ePayment) => $ePayment['cashflow']->empty(), limit: 1, default: new \payment\Payment());

		\bank\ReconciliationLib::create(new \bank\Reconciliation([
			'cashflow' => $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, $amount, 'Virement du décor', \Clock::date()),
			'source' => \bank\Reconciliation::INVOICE,
			'payment' => $ePayment,
			'invoice' => $eInvoice,
			'amount' => $amount,
		]));

	}

	/**
	 * L'historique de l'assujettissement, écrit hors build() comme `ManagementFileTest::setVatHistory()` : le cas a
	 * besoin de dates d'effet passées, que le formulaire vérifierait contre le jour.
	 */
	private function setVatHistory(array $history): void {

		\structure\ConfigurationHistory::model()
			->whereStructure($this->eStructure)
			->whereField('hasVat')
			->delete();

		foreach($history as $effectiveAt => $hasVat) {

			$eConfigurationHistory = new \structure\ConfigurationHistory([
				'structure' => $this->eStructure,
				'field' => 'hasVat',
				'value' => ['hasVat' => $hasVat],
				'effectiveAt' => $effectiveAt,
			]);

			\structure\ConfigurationHistory::model()->insert($eConfigurationHistory);

		}

	}

	/**
	 * L'assujettissement du jour écrit sans `build()`, comme `ManagementFileTest::setHasVat()` : le test pose l'état
	 * dont la facture du décor a besoin, que le formulaire de la configuration n'a pas à valider ici.
	 */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

	}

}
?>
