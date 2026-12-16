<?php
namespace financialYear;

/**
 * La clôture d'un exercice qui porte une souscription d'abonnement réglée par la cagnotte du client (offre `WALLET`).
 *
 * La souscription n'a ni facture ni acompte : chaque livraison faite débite sa part de la cagnotte
 * (`\pass\PassLib::debitWallet()`), et l'import des règlements par la cagnotte fait de ce débit un produit à sa date.
 * Ce que la clôture lit de la souscription est donc net du débité :
 * - la part livrée et non débitée est un produit de l'exercice de la livraison (CGI, art. 38, 2 bis), constaté au 4181 ;
 * - le débité au-delà du livré, par un règlement noté d'avance, est un produit des livraisons à faire, reporté au 487
 *   (PCG 1214-48 et 323-9) ;
 * - rien d'autre : aucun 4191, la cagnotte ne versant aucun acompte.
 *
 * Le livre des recettes n'a ni constatation ni report : il ne propose rien.
 *
 * L'abonnement est posé en base par `createPassSale()` du décor FEC, son offre passée en `WALLET`, et la part se débite
 * par le chemin du produit, `\payment\WalletLib::debitSale()`, sur une cagnotte créditée à la main.
 *
 * Lancement : dev/test package=financialYear file=ClosingAccrualPassWallet
 */
class ClosingAccrualPassWalletTest extends \preaccounting\FecFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/**
	 * 3 livraisons faites sur 6 d'une souscription de 30,00 €, 10,00 € débités : à l'engagement, 5,00 € TTC au 4181, la
	 * part livrée moins le débité, et aucun report.
	 */
	public function testAccrualDeliveredMinusDebited(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSaleWallet(3, $hasVat, 10.0);

			$candidates = $this->getPassCandidates($eSale);
			$deferrals = $this->getPassDeferrals($eSale);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $candidates, $label.' : rien au livre des recettes');
				$this->assertEquals([], $deferrals, $label.' : aucun report au livre des recettes');
				return;
			}

			$this->assertEquals(
				[[ClosingAccrualLib::SOURCE_PASS, \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS), 5.0]],
				array_map(fn(array $candidate) => [$candidate['source'], $candidate['counterpartLabel'], $candidate['amountIncludingVat']], $candidates),
				$label.' : la part livrée moins le débité au 4181'
			);

			$this->assertEquals([], $deferrals, $label.' : aucun report, le débité ne dépasse pas le livré');

		});

	}

	/** Livraisons faites toutes débitées : la cagnotte a tout fait entrer en produit, rien à constater ni à reporter. */
	public function testAccrualDeliveredAllDebited(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSaleWallet(2, $hasVat, 10.0);

			$this->assertEquals([], $this->getPassCandidates($eSale), $label.' : rien au 4181');
			$this->assertEquals([], $this->getPassDeferrals($eSale), $label.' : rien au 487');

		});

	}

	/**
	 * 1 livraison faite sur 6, 10,00 € débités d'avance : à l'engagement, rien au 4181, et l'excédent de 5,00 € TTC
	 * reporté au 487 en hors taxe, 4,74 € à 5,5 %, 5,00 € sans TVA.
	 */
	public function testAccrualDebitedBeyondDelivered(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSaleWallet(1, $hasVat, 10.0);

			$candidates = $this->getPassCandidates($eSale);
			$deferrals = $this->getPassDeferrals($eSale);

			$this->assertEquals([], $candidates, $label.' : rien au 4181, le débité couvre le livré');

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $deferrals, $label.' : aucun report au livre des recettes');
				return;
			}

			$this->assertEquals(
				[[$hasVat ? 4.74 : 5.0, 5, 6]],
				array_map(fn(array $candidate) => [$candidate['amountExcludingVat'], $candidate['deliveriesRemaining'], $candidate['deliveriesTotal']], $deferrals),
				$label.' : l\'excédent du débité sur le livré au 487'
			);

		});

	}

	/**
	 * En trésorerie, 3 livraisons faites sur 6, 10,00 € débités : la créance au 4181 est la part livrée moins le débité,
	 * 5,00 € TTC. Le débit est déjà retiré de la part livrée : la créance ne le retire pas une seconde fois comme un
	 * règlement.
	 */
	public function testCashDeliveredMinusDebited(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSaleWallet(3, $hasVat, 10.0);

			$candidates = $this->getPassCandidates($eSale);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $candidates, $label.' : rien au livre des recettes');
				return;
			}

			$this->assertEquals(
				[[ClosingAccrualLib::SOURCE_PASS, \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS), 5.0]],
				array_map(fn(array $candidate) => [$candidate['source'], $candidate['counterpartLabel'], $candidate['amountIncludingVat']], $candidates),
				$label.' : la part livrée moins le débité au 4181, rien au 4191'
			);

		});

	}

	/**
	 * 3 livraisons faites sur 6, 10,00 € débités le lendemain du dernier jour de l'exercice : la créance au 4181 reste la
	 * part livrée entière, 15,00 € TTC. Livré et débité se comptent au dernier jour, et le débit d'après est un
	 * encaissement de l'exercice suivant (avis du 05/12/2026).
	 */
	public function testAccrualDebitAfterClosingKeepsTheReceivable(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$endDate = $this->getFinancialYear()['endDate'];

			$eSale = $this->createPassSaleWallet(3, $hasVat, 10.0, date('Y-m-d', strtotime($endDate.' + 1 day')));

			$this->assertEquals(10.0, $this->getDebited($eSale), $label.' : décor, 10,00 € débités après l\'exercice');

			$candidates = $this->getPassCandidates($eSale);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $candidates, $label.' : rien au livre des recettes');
				return;
			}

			$this->assertEquals(
				[15.0],
				array_column($candidates, 'amountIncludingVat'),
				$label.' : la part livrée entière au 4181, le débit d\'après ne la réduit pas'
			);

			$this->assertEquals([], $this->getPassDeferrals($eSale), $label.' : rien au 487');

		});

	}

	/**
	 * Deux taux, 18,00 € à 5,5 % et 12,00 € à 20 %, 1 livraison faite sur 6. Le report vaut, taux par taux, le plus petit
	 * de l'excédent hors taxe et des parts restantes hors taxe (avis du 05/12/2026) :
	 * - 10,00 € débités, 5,00 € d'excédent : 2,84 € à 5,5 % et 1,67 € à 20 %, l'excédent ;
	 * - 30,00 € débités, 25,00 € d'excédent, toutes les parts restantes : 14,22 € et 8,33 €, ces parts, jamais plus.
	 */
	public function testAccrualDeferralIsTheLesserByRate(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		foreach([[10.0, [2.84, 1.67]], [30.0, [14.22, 8.33]]] as [$debited, $expected]) {

			$eSale = $this->createPassSaleWallet(1, TRUE, $debited, rates: [[18.00, 5.5], [12.00, 20.0]]);

			$this->assertEquals($expected, array_values($this->getPassSale($eSale)['remainingExcludingVat'] ?? []), $debited.' € débités : le restant taux par taux');
			$this->assertEquals([round(array_sum($expected), 2)], array_column($this->getPassDeferrals($eSale), 'amountExcludingVat'), $debited.' € débités : le report');

		}

	}

	/**
	 * En trésorerie complète, 1 livraison faite sur 6, 10,00 € débités et le débit importé : l'excédent de 5,00 € TTC est
	 * entré en produit au journal, et se reporte au 487 comme à l'engagement, 4,74 € à 5,5 %, 5,00 € sans TVA (avis du
	 * 05/12/2026). Sans import, rien n'est entré et rien ne se reporte.
	 */
	public function testCashDebitedBeyondDelivered(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSaleWallet(1, $hasVat, 10.0, import: FALSE);

			$this->assertEquals([], $this->getPassDeferrals($eSale), $label.' : débit non importé, rien au 487');

			$this->importWallet(substr(\Clock::date(), 0, 7).'-01');

			$isImported = \payment\Payment::model()
				->whereSale($eSale)
				->whereMethodWallet('!=', NULL)
				->whereAccountingHash('!=', NULL)
				->exists();

			if($this->assertTrue($isImported, $label.' : décor, le débit est importé') === FALSE) {
				return;
			}

			$deferrals = $this->getPassDeferrals($eSale);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $deferrals, $label.' : aucun report au livre des recettes');
				return;
			}

			$this->assertEquals(
				[[$hasVat ? 4.74 : 5.0, 5, 6]],
				array_map(fn(array $candidate) => [$candidate['amountExcludingVat'], $candidate['deliveriesRemaining'], $candidate['deliveriesTotal']], $deferrals),
				$label.' : débit importé, l\'excédent du débité sur le livré au 487'
			);

		});

	}

	/**
	 * En trésorerie complète, 1 livraison faite sur 6, 5,00 € débités le 20/11 puis 5,00 € le 05/12. Seul novembre importé,
	 * le journal porte 5,00 € TTC de produit, la part de la livraison faite : rien n'est entré au-delà du livré, et rien
	 * ne se reporte, bien que la cagnotte ait débité 5,00 € de plus. Décembre importé, l'excédent entre et se reporte,
	 * 4,74 € à 5,5 %, 5,00 € sans TVA. Le livré que le report retire du produit entré est la part de la livraison faite,
	 * débitée ou non : le journal porte aussi le débit de cette part.
	 */
	public function testCashDeferralCappedByImportedBeyondDelivered(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSaleWallet(1, $hasVat, 5.0, '2026-11-20', import: FALSE);
			$this->debitWallet($eSale, 5.0);

			$this->importWallet('2026-11-01');

			if($this->assertEquals(1, $this->countImported($eSale), $label.' : décor, le débit de novembre seul importé') === FALSE) {
				return;
			}

			$this->assertEquals([], $this->getPassDeferrals($eSale), $label.' : novembre importé, rien d\'entré au-delà du livré, rien au 487');

			$this->importWallet('2026-12-01');

			if($this->assertEquals(2, $this->countImported($eSale), $label.' : décor, les deux débits importés') === FALSE) {
				return;
			}

			$expected = match($accountingMode) {
				FinancialYear::ACCOUNTING => [$hasVat ? 4.74 : 5.0],
				FinancialYear::CASH_RECEIPTS => [],
			};

			$this->assertEquals($expected, array_column($this->getPassDeferrals($eSale), 'amountExcludingVat'), $label.' : décembre importé, l\'excédent au 487');

		});

	}

	/**
	 * Le règlement que `\payment\WalletLib::debitSale()` écrit porte la vente de la souscription et passe payé : c'est par
	 * lui que l'import fait entrer le débit en produit, et que le report en trésorerie le lit (`getEnteredInJournal()`).
	 */
	public function testDebitPaymentCarriesTheSale(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eSale = $this->createPassSaleWallet(1, TRUE, 10.0, import: FALSE);

		$cPayment = \payment\Payment::model()
			->select(['sale', 'status', 'amountIncludingVat', 'methodWallet'])
			->whereSale($eSale)
			->getCollection();

		$this->assertEquals(
			[[$eSale['id'], \payment\Payment::PAID, 10.0, TRUE]],
			array_values($cPayment->makeArray(fn(\payment\Payment $ePayment) => [$ePayment['sale']['id'], $ePayment['status'], $ePayment['amountIncludingVat'], $ePayment['methodWallet']->notEmpty()])),
			'un règlement de 10,00 €, payé par la cagnotte, sur la vente'
		);

	}

	/**
	 * Une souscription réglée sans cagnotte, 3 livraisons faites sur 6 : le livré entier et le livré sont le même, taux par
	 * taux, et le report en trésorerie lit donc ce qu'il lisait avant `sharesDeliveredExcludingVat`.
	 */
	public function testSharesDeliveredEqualsDeliveredWithoutWallet(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSale(6, 3, $hasVat, [[18.00, 5.5], [12.00, 20.0]]);
			$passSale = $this->getPassSale($eSale);

			$this->assertFalse($passSale['isWallet'] ?? NULL, $label.' : décor, sans cagnotte');
			$this->assertTrue(($passSale['deliveredExcludingVat'] ?? []) !== [], $label.' : décor, du livré');
			$this->assertEquals($passSale['deliveredExcludingVat'] ?? NULL, $passSale['sharesDeliveredExcludingVat'] ?? NULL, $label.' : le livré entier vaut le livré');

		});

	}

	/**
	 * En trésorerie complète, deux taux, 18,00 € à 5,5 % et 12,00 € à 20 %, 1 livraison faite sur 6, 10,00 € débités et
	 * importés : 4,51 € au 487, 2,84 € et 1,67 €, l'excédent de 5,00 € TTC hors taxe taux par taux.
	 */
	public function testCashDebitedBeyondDeliveredTwoRates(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(FinancialYear::ACCOUNTING);
		$this->setAccountingType(FinancialYear::CASH);
		$this->setHasVat(TRUE);

		$eSale = $this->createPassSaleWallet(1, TRUE, 10.0, rates: [[18.00, 5.5], [12.00, 20.0]]);

		if($this->assertEquals(1, $this->countImported($eSale), 'décor, le débit importé') === FALSE) {
			return;
		}

		$this->assertEquals([2.84, 1.67], array_values($this->getPassSale($eSale)['remainingExcludingVat'] ?? []), 'l\'excédent taux par taux');
		$this->assertEquals([4.51], array_column($this->getPassDeferrals($eSale), 'amountExcludingVat'), 'au 487');

	}

	/**
	 * Un exercice sans régime de TVA confirmé (`vatSystem` à NULL) n'est pas lu comme le régime général : la clôture
	 * d'une souscription réglée par la cagnotte ne lit pas le régime, et rend au centime la même chose sous NULL, au réel
	 * normal et au simplifié agricole, 5,00 € TTC au 4181 pour 3 livraisons faites et 10,00 € débités, 4,74 € au 487 pour
	 * 1 livraison faite et 10,00 € débités (avis du 05/12/2026).
	 */
	public function testVatSystemNotRead(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		foreach([NULL, FinancialYear::REEL_NORMAL, FinancialYear::SIMPLIFIE_AGRICOLE] as $vatSystem) {

			$label = $vatSystem ?? 'NULL';

			// Sans build() : l'écran du régime demande avec lui la fréquence et la confirmation, que la clôture ne lit pas
			FinancialYear::model()
				->whereStartDate('<=', \Clock::date())
				->whereEndDate('>=', \Clock::date())
				->update(['vatSystem' => $vatSystem]);

			$eSaleReceivable = $this->createPassSaleWallet(3, TRUE, 10.0);
			$eSaleDeferred = $this->createPassSaleWallet(1, TRUE, 10.0);

			$this->assertEquals([5.0], array_column($this->getPassCandidates($eSaleReceivable), 'amountIncludingVat'), $label.' : 4181');
			$this->assertEquals([4.74], array_column($this->getPassDeferrals($eSaleDeferred), 'amountExcludingVat'), $label.' : 487');

		}

	}

	/**
	 * Une souscription de 30,00 € en 6 livraisons dont `$done` faites, son offre réglée par la cagnotte, et `$debited`
	 * débité de la cagnotte de son client, créditée d'autant juste avant, le jour `$debitedAt` ou à défaut le jour posé.
	 */
	/**
	 * 3 livraisons faites sur 6, 10,00 € débités et importés : le débit s'importe seul, sans attendre la vente de la
	 * souscription, qui n'entre jamais comme pièce (`preaccounting\FecPaymentLib::isPassWalletShare()`). Il porte une fois
	 * le produit et la TVA de sa part, 9,48 € et 0,52 € à 5,5 %, 10,00 € sans TVA, contre le compte client de la
	 * cagnotte, et le 4181 n'en garde que le reste, 5,00 € TTC (avis du 06/12/2026).
	 */
	public function testImportedDebitCarriesProductOnce(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSaleWallet(3, $hasVat, 10.0);

			if($this->assertEquals(1, $this->countImported($eSale), $label.' : décor, le débit importé') === FALSE) {
				return;
			}

			$journal = $this->getDebitJournal($eSale);

			$this->assertEquals($hasVat ? 9.48 : 10.0, $journal['product'], $label.' : le produit de la part, une fois');
			$this->assertEquals($hasVat ? 0.52 : 0.0, $journal['vat'], $label.' : sa TVA, une fois');

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $this->getPassCandidates($eSale), $label.' : rien au livre des recettes');
				return;
			}

			$this->assertEquals(10.0, $journal['wallet'], $label.' : contre le compte client de la cagnotte');
			$this->assertEquals([5.0], array_column($this->getPassCandidates($eSale), 'amountIncludingVat'), $label.' : le 4181 réduit du débit importé');

		});

	}

	/**
	 * 3 livraisons faites sur 6, 10,00 € débités et pas encore importés à la clôture : le débit n'a porté aucun produit,
	 * et le 4181 garde la part livrée entière, 15,00 € TTC (CGI, art. 38, 2 bis ; PCG, compte 418).
	 */
	public function testDebitNotImportedKeepsTheReceivable(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSaleWallet(3, $hasVat, 10.0, import: FALSE);

			$this->assertEquals(10.0, $this->getDebited($eSale), $label.' : décor, 10,00 € débités');
			$this->assertEquals(0, $this->countImported($eSale), $label.' : décor, rien d\'importé');

			$expected = match($accountingMode) {
				FinancialYear::ACCOUNTING => [15.0],
				FinancialYear::CASH_RECEIPTS => [],
			};

			$this->assertEquals($expected, array_column($this->getPassCandidates($eSale), 'amountIncludingVat'), $label.' : la part livrée entière au 4181');

		});

	}

	/**
	 * 2 livraisons faites sur 6, deux parts de 5,00 € débitées chacune sur un crédit de 5,00 €, importées : la cagnotte du
	 * client revient au solde d'avant le second crédit, et son compte client ne reçoit que les deux débits, 10,00 €. Importer ensuite les ventes, les factures et
	 * de nouveau la cagnotte du mois n'écrit rien : la vente de la souscription n'entre par aucun autre chemin, et un
	 * débit importé ne s'importe pas deux fois.
	 */
	public function testWalletBalanceAndNoDoubleEntry(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSaleWallet(2, $hasVat, 5.0, import: FALSE);

			$balance = $this->getWalletBalance($eSale);

			$this->debitWallet($eSale, 5.0);

			$this->assertEquals($balance, $this->getWalletBalance($eSale), $label.' : la cagnotte revient à son solde');

			$from = substr(\Clock::date(), 0, 7).'-01';

			$this->importWallet($from);

			if($this->assertEquals(2, $this->countImported($eSale), $label.' : décor, les deux débits importés') === FALSE) {
				return;
			}

			$journal = $this->getDebitJournal($eSale);

			$this->assertEquals($hasVat ? 9.48 : 10.0, $journal['product'], $label.' : le produit des deux parts');
			$this->assertEquals(($accountingMode === FinancialYear::ACCOUNTING) ? 10.0 : 0.0, $journal['wallet'], $label.' : le compte client ne reçoit que les deux débits');

			$operations = \journal\Operation::model()->count();

			\preaccounting\ImportLib::do($this->getStructureAccounting(), 'sale', $from, $this->getRegister());
			\preaccounting\ImportLib::do($this->getStructureAccounting(), 'invoice', $from, $this->getRegister());
			$this->importWallet($from);

			$this->assertEquals($operations, \journal\Operation::model()->count(), $label.' : aucune écriture de plus');
			$this->assertEquals(NULL, \selling\SaleLib::getById($eSale['id'])['accountingHash'], $label.' : la vente de la souscription n\'entre pas');

		});

	}

	/**
	 * Un débit de la cagnotte laissé hors de l'import fait compter le point accrualImport de la clôture, comme un document
	 * à importer : la part livrée qu'aucun débit importé ne porte se constate au 4181, que l'ouverture suivante extourne,
	 * et le débit n'entre plus dans l'exercice clos. Importé, il n'y compte plus. En trésorerie le 4181 se constate aussi,
	 * et le point naît du seul débit ; le livre des recettes n'a ni 4181 ni point.
	 */
	public function testDebitNotImportedCountsAtClosing(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$accountingTypes = ($accountingMode === FinancialYear::ACCOUNTING) ? [FinancialYear::ACCRUAL, FinancialYear::CASH] : [FinancialYear::CASH];

			foreach($accountingTypes as $accountingType) {

				$label = $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$this->setAccountingMode($accountingMode);
				$this->setAccountingType($accountingType);
				$this->setHasVat($hasVat);

				$before = $this->countAccrualImport();

				$eSale = $this->createPassSaleWallet(3, $hasVat, 10.0, import: FALSE);

				if($accountingMode === FinancialYear::CASH_RECEIPTS) {
					$this->assertEquals(NULL, $before, $label.' : pas de point au livre des recettes');
					$this->assertEquals(NULL, $this->countAccrualImport(), $label.' : le débit n\'en fait pas naître');
					continue;
				}

				$this->assertEquals(($before ?? 0) + 1, $this->countAccrualImport(), $label.' : le débit non importé compte au point, la souscription non');

				// La souscription n'est pas une pièce, même sans aucun débit importé
				\preaccounting\ImportLib::do($this->getStructureAccounting(), 'sale', substr(\Clock::date(), 0, 7).'-01', $this->getRegister());
				$this->assertEquals(NULL, \selling\Sale::model()->whereId($eSale)->getValue('accountingHash'), $label.' : l\'import des ventes n\'écrit pas la souscription');

				$this->importWallet(substr(\Clock::date(), 0, 7).'-01');

				$this->assertEquals(1, $this->countImported($eSale), $label.' : le débit importé');
				$this->assertEquals($before, $this->countAccrualImport(), $label.' : importé, il ne compte plus');

			}

		});

	}

	/**
	 * 1 livraison faite sur 6 et sa part de 5,00 € débitée et importée en N, puis la livraison remise à livrer en N+1,
	 * qui rend la part à la cagnotte (`\pass\DeliveryLib::undo()`), son retour importé en N+1. La clôture lit l'état
	 * des livraisons au jour où elle se calcule, et le produit refuse le geste sur une livraison d'un exercice clos
	 * (`\pass\DeliveryLib::isFrozen()`) :
	 * - avant le geste, N ne constate ni ne reporte rien, la part livrée est débitée ;
	 * - après le geste, N n'a plus de livraison faite et reporte au 487 la part débitée, 4,74 € à 5,5 %, 5,00 € sans
	 *   TVA, à l'engagement comme en trésorerie complète ;
	 * - N+1 ne constate ni ne reporte rien : le débit de N et son retour se compensent, au journal comme au débité que
	 *   lit la clôture.
	 * Le livre des recettes n'a ni constatation ni report.
	 */
	public function testUndoInNextYearReturnsTheShare(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$nextDate = date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 10 days'));

		if($this->assertTrue(FinancialYearLib::getFinancialYearForDate($nextDate, FinancialYearLib::getAll())->notEmpty(), 'la structure '.static::STRUCTURE.' porte l\'exercice qui suit celui du jour') === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($nextDate) {

			$accountingTypes = ($accountingMode === FinancialYear::ACCOUNTING) ? [FinancialYear::ACCRUAL, FinancialYear::CASH] : [FinancialYear::CASH];

			foreach($accountingTypes as $accountingType) {

				$label = $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$datetime = \Clock::datetime();

				$this->setAccountingMode($accountingMode);
				$this->setAccountingType($accountingType);
				$this->setHasVat($hasVat);

				$eSale = $this->createPassSaleWallet(1, $hasVat, 5.0);

				$this->assertEquals(1, $this->countImported($eSale), $label.' : décor, le débit importé en N');
				$this->assertEquals([[], []], [$this->getPassCandidates($eSale), $this->getPassDeferrals($eSale)], $label.' : N avant le geste, rien au 4181 ni au 487');

				$this->setClock($nextDate.' 10:00:00');
				$this->setAccountingMode($accountingMode);
				$this->setAccountingType($accountingType);

				$this->assertTrue($this->undoDelivery($eSale), $label.' : la livraison remise à livrer en N+1');
				$this->assertEquals(0.0, $this->getDebited($eSale), $label.' : la part revient à la cagnotte');

				$this->importWallet(substr(\Clock::date(), 0, 7).'-01');

				$this->assertEquals(2, $this->countImported($eSale), $label.' : le retour importé en N+1');
				$this->assertEquals(0.0, $this->getDebitJournal($eSale)['product'], $label.' : au journal, le retour de N+1 compense le produit du débit de N');

				$this->assertEquals([[], []], [$this->getPassCandidates($eSale), $this->getPassDeferrals($eSale)], $label.' : N+1, rien au 4181 ni au 487');

				$this->setClock($datetime);

				$this->assertEquals([], $this->getPassCandidates($eSale), $label.' : N après le geste, rien au 4181');

				$expected = match($accountingMode) {
					FinancialYear::ACCOUNTING => [$hasVat ? 4.74 : 5.0],
					FinancialYear::CASH_RECEIPTS => [],
				};

				$this->assertEquals($expected, array_column($this->getPassDeferrals($eSale), 'amountExcludingVat'), $label.' : N après le geste, la part débitée au 487');

			}

		});

	}

	/** « Remettre à livrer » sur la livraison faite de la vente, la structure ouverte aux abonnements le temps du geste. */
	private function undoDelivery(\selling\Sale $eSale): bool {

		$eDelivery = \pass\Delivery::model()
			->select(\pass\Delivery::getSelection() + ['pass' => \pass\Pass::getSelection()])
			->wherePass($eSale['pass'])
			->whereStatus(\pass\Delivery::DONE)
			->get();

		$structures = \pass\PassSetting::$structures;
		\pass\PassSetting::$structures = [$this->eStructure['id']];

		try {
			return \pass\DeliveryLib::undo($eDelivery);
		} finally {
			\pass\PassSetting::$structures = $structures;
		}

	}

	/** Le nombre que compte le point accrualImport de la clôture de l'exercice du jour, NULL sans point. */
	private function countAccrualImport(): ?int {

		FinancialYearLib::deleteCache($this->eStructure);

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		$checks = array_values(array_filter(
			ClosingLib::getChecks($eStructure, $eFinancialYear, ClosingLib::getChecksData($eStructure, $eFinancialYear)),
			fn(array $check) => $check['key'] === 'accrualImport'
		));

		return ($checks === []) ? NULL : $checks[0]['count'];

	}

	private function createPassSaleWallet(int $done, bool $hasVat, float $debited, ?string $debitedAt = NULL, array $rates = [[30.00, 5.5]], bool $import = TRUE): \selling\Sale {

		$eSale = $this->createPassSale(6, $done, $hasVat, $rates);

		$datetime = \Clock::datetime();

		if($debitedAt !== NULL) {
			$this->setClock($debitedAt.' 10:00:00');
		}

		$ePass = \pass\Pass::model()
			->select(['offer'])
			->whereSale($eSale)
			->get();

		// Sans build() : `createPassSale()` pose l'offre sans catalogue, le mode se pose de même
		\pass\Offer::model()->update($ePass['offer'], ['paymentMode' => \pass\Offer::WALLET]);

		$this->debitWallet($eSale, $debited);

		if($import) {
			$this->importWallet(substr(\Clock::date(), 0, 7).'-01');
		}

		$this->setClock($datetime);

		return \selling\SaleLib::getById($eSale['id']);

	}

	/** `$debited` débité de la cagnotte du client de la vente, le jour posé, créditée d'autant juste avant. */
	private function debitWallet(\selling\Sale $eSale, float $debited): void {

		\payment\WalletLib::create(new \payment\Wallet([
			'customer' => $eSale['customer'],
			'structure' => $this->getStructureFull(),
			'source' => \payment\Wallet::IN_MANUAL,
			'amount' => $debited,
		]));

		$this->assertTrue(\payment\WalletLib::debitSale(\selling\SaleLib::getById($eSale['id']), $debited, TRUE), 'le débit de '.$debited.' € passe');

	}

	/** L'import des règlements par la cagnotte du mois de `$from`, sur le compte de cagnotte que l'import demande. */
	private function importWallet(string $from): void {

		$this->setWalletCustomerAccountNumber(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS);
		$this->setAdminOnline();

		\preaccounting\ImportLib::do($this->getStructureAccounting(), 'wallet', $from, $this->getRegister());

	}

	/**
	 * Ce que les écritures des débits importés de la vente portent, au crédit des produits, au crédit de la TVA collectée et
	 * au débit du compte client de la cagnotte.
	 *
	 * @return array{product: float, vat: float, wallet: float}
	 */
	private function getDebitJournal(\selling\Sale $eSale): array {

		$hashes = \payment\Payment::model()
			->whereSale($eSale)
			->whereMethodWallet('!=', NULL)
			->whereAccountingHash('!=', NULL)
			->getColumn('accountingHash');

		$journal = ['product' => 0.0, 'vat' => 0.0, 'wallet' => 0.0];

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'amount', 'type'])
			->whereHash('IN', $hashes)
			->getCollection();

		foreach($cOperation as $eOperation) {

			$sign = ($eOperation['type'] === \journal\Operation::CREDIT) ? 1 : -1;

			if(str_starts_with($eOperation['accountLabel'], (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS)) {
				$journal['product'] += $sign * $eOperation['amount'];
			} else if(str_starts_with($eOperation['accountLabel'], \account\AccountSetting::VAT_SELL_CLASS_PREFIX)) {
				$journal['vat'] += $sign * $eOperation['amount'];
			} else if(str_starts_with($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS)) {
				$journal['wallet'] -= $sign * $eOperation['amount'];
			}

		}

		return array_map(fn(float $amount) => round($amount, 2), $journal);

	}

	private function getWalletBalance(\selling\Sale $eSale): float {

		return (float)\selling\Customer::model()
			->whereId($eSale['customer'])
			->getValue('wallet');

	}

	private function countImported(\selling\Sale $eSale): int {

		return \payment\Payment::model()
			->whereSale($eSale)
			->whereMethodWallet('!=', NULL)
			->whereAccountingHash('!=', NULL)
			->count();

	}

	private function getDebited(\selling\Sale $eSale): float {

		return round(\payment\Payment::model()
			->select(['amountIncludingVat'])
			->whereSale($eSale)
			->whereStatus(\payment\Payment::PAID)
			->whereMethodWallet('!=', NULL)
			->getCollection()
			->sum('amountIncludingVat'), 2);

	}

	// La ligne de la souscription que lit la clôture, vide si elle n'en a pas
	private function getPassSale(\selling\Sale $eSale): array {

		FinancialYearLib::deleteCache($this->eStructure);

		foreach(ClosingAccrualLib::getPassSales($this->getStructureAccounting(), $this->getFinancialYear()) as $passSale) {
			if($passSale['eSale']['id'] === $eSale['id']) {
				return $passSale;
			}
		}

		return [];

	}

	private function getPassCandidates(\selling\Sale $eSale): array {

		FinancialYearLib::deleteCache($this->eStructure);

		return array_values(array_filter(
			ClosingAccrualLib::getCandidates($this->getStructureAccounting(), $this->getFinancialYear(), $this->getAccountPlan()),
			fn(array $candidate) => $candidate['id'] === $eSale['id'] and in_array($candidate['source'], [ClosingAccrualLib::SOURCE_PASS, ClosingAccrualLib::SOURCE_PASS_DEPOSIT], TRUE)
		));

	}

	private function getPassDeferrals(\selling\Sale $eSale): array {

		FinancialYearLib::deleteCache($this->eStructure);

		return array_values(array_filter(
			ClosingDeferralLib::getCandidates($this->getStructureAccounting(), $this->getFinancialYear(), $this->getAccountPlan()),
			fn(array $candidate) => $candidate['source'] === ClosingDeferralLib::SOURCE_PASS and $candidate['id'] === $eSale['id']
		));

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		// Sans build() : il vérifierait que l'assujettissement est posé et, pour un changement daté, la confirmation de
		// l'historique remplacé ; le décor l'écrit d'emblée, sans date d'effet ni historique à remplacer
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	private function getAccountPlan(): \Collection {

		return \account\AccountLib::deferred($this->getStructureAccounting(), $this->getFinancialYear());

	}

}
?>
