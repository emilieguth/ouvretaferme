<?php
namespace preaccounting;

/**
 * La TVA d'un acompte d'achat à l'engagement. La TVA d'une facture d'acompte attend son paiement, quels que soient la
 * nature annoncée et le code : pour un bien, la taxe d'un acompte est exigible à son encaissement, à concurrence du
 * montant encaissé (CGI, art. 269, 2, a), et pour une prestation aussi, sauf option du fournisseur pour les débits
 * (CGI, art. 269, 2, c). Le droit à déduction naît à cette exigibilité (CGI, art. 271, I, 2). Sous l'option pour les
 * débits, la taxe d'un acompte de prestation est exigible dès le débit : OTF attend tout de même son paiement, ce qui
 * retarde la déduction sans jamais l'avancer. L'import de l'acompte met donc sa TVA en attente au 44589, et chaque
 * règlement en bascule sa part au 44566 dans le mois du règlement.
 *
 * Ce qui attend encore quand la finale arrive suit la nature de la finale (`FecLib::getPurchaseDepositVatLeft()`) : un
 * bien passe au 44566 à la date de la finale, qui tient lieu de livraison (CGI, art. 289, I, 3), et son transport le
 * suit ; une prestation passe avec le règlement de la finale, au prorata de ce qu'il paie. La TVA d'un acompte passée
 * au 44566 ne dépasse jamais sa TVA, même réglé après sa finale, et quel que soit l'ordre dans lequel les pièces
 * entrent au journal.
 *
 * Chaque cas passe par l'import de l'écran de précomptabilité, mois par mois, et lit le journal. Les montants sont
 * posés à la main : un acompte de 100,00 HT et 20,00 de TVA à 20 %, 120,00 TTC ; une finale de 200,00 HT et 40,00 de
 * TVA qui le reprend, net de 120,00, dont 20,00 de TVA à elle. Hors de la comptabilité complète assujettie, rien
 * n'attend au 44589.
 *
 * Lancement : dev/test package=preaccounting file=FecInvoicingDepositVat
 */
class FecInvoicingDepositVatTest extends FecFixtureTest {

	private const ACCOUNT_SERVICE = '615';
	private const ACCOUNT_TRANSPORT = '6241';

	private const PENDING = \account\AccountSetting::VAT_BUY_PENDING_CLASS;
	private const DEDUCTIBLE = \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT;

	private const DEPOSIT_DATE = '2026-09-15';
	private const DEPOSIT_PAID_DATE = '2026-10-10';
	private const FINAL_DATE = '2026-11-05';
	private const FINAL_PAID_DATE = '2026-12-03';
	private const DEPOSIT_LATE_DATE = '2026-12-01';

	private int $marker = 0;

	/** Les factures et les règlements du cas : les écritures se lisent par leurs empreintes, l'import d'un mois prenant aussi ce qu'un régime précédent du même cas a laissé. */
	private array $invoicingIds = [];
	private array $paymentIds = [];
	private array $cashIds = [];

	/** L'import de l'acompte : 44589 au débit pour sa TVA, rien au 44566, l'avance et le 44587 comme avant. */
	public function testTheDepositImportWaits(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $this->start($accountingMode, $hasVat);

			$this->createDeposit();
			$this->import('2026-09');

			$ops = $this->getOperations();

			if($this->isWaiting($accountingMode, $hasVat)) {
				$this->assertEquals(
					[20.00, 0.0, 120.00, -20.00],
					[$this->balance($ops, self::PENDING), $this->balance($ops, self::DEDUCTIBLE), $this->balance($ops, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS), $this->balance($ops, \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS)],
					$label.'44589 D 20, 44566 0, 409 D 120, 44587 C 20, lu : '.json_encode($ops)
				);
			} else {
				$this->assertEquals(0.0, $this->balance($ops, self::PENDING), $label.'rien au 44589');
			}

		});

	}

	/** Un règlement entier, puis un partiel de 60,00 : 20,00 puis 10,00 passent du 44589 au 44566, datés du règlement. */
	public function testTheDepositPaymentMovesItsShare(): void {

		foreach([[120.00, 20.00], [60.00, 10.00]] as [$paid, $vat]) {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($paid, $vat) {

				$label = $this->start($accountingMode, $hasVat).'règlement de '.$paid.' : ';

				$eInvoicingDeposit = $this->createDeposit();
				$this->import('2026-09');
				$this->pay($eInvoicingDeposit, $paid, self::DEPOSIT_PAID_DATE);
				$this->import('2026-10');

				$ops = $this->getOperations();

				if($this->isWaiting($accountingMode, $hasVat)) {
					$this->assertEquals([-$vat, $vat], [$this->balance($ops, self::PENDING, '2026-10'), $this->balance($ops, self::DEDUCTIBLE, '2026-10')], $label.'la part payée bascule le mois du règlement, lu : '.json_encode($ops));
					$this->assertEquals(0.0, $this->balance($ops, self::DEDUCTIBLE, '2026-09'), $label.'rien n\'est déduit le mois de l\'acompte');
					$this->assertEquals(round(20.00 - $vat, 2), $this->balance($ops, self::PENDING), $label.'le reste attend');
				} else {
					$this->assertEquals(0.0, $this->balance($ops, self::PENDING), $label.'rien au 44589');
				}

			});

		}

	}

	/** L'acompte réglé, puis la finale d'un bien et son règlement : 44589, 44587 et 409 soldés, 40,00 au 44566 sur la chaîne. */
	public function testTheFinalAfterAFullPayment(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $this->start($accountingMode, $hasVat);

			$this->runChain(depositPaid: 120.00, lines: [self::ACCOUNT_PURCHASE => 200.00]);

			$ops = $this->getOperations();

			$this->assertEquals(0.0, $this->balance($ops, self::PENDING), $label.'le 44589 soldé, lu : '.json_encode($ops));

			if($this->isWaiting($accountingMode, $hasVat)) {
				$this->assertEquals(
					[0.0, 0.0, 40.00, 20.00, 20.00, 0.0],
					[$this->balance($ops, \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS), $this->balance($ops, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS), $this->balance($ops, self::DEDUCTIBLE), $this->balance($ops, self::DEDUCTIBLE, '2026-10'), $this->balance($ops, self::DEDUCTIBLE, '2026-11'), $this->balance($ops, self::DEDUCTIBLE, '2026-12')],
					$label.'44587 et 409 soldés, 40 au 44566 : 20 au règlement de l\'acompte, 20 à la finale'
				);
			}

		});

	}

	/**
	 * L'acompte jamais réglé. Pour un bien, sa TVA passe à la date de la finale, et celle d'un transport sur achats
	 * de la même finale aussi : 20 de l'acompte et 15 de la marchandise en novembre, les 5 du transport de la finale
	 * attendant son règlement. Pour une prestation, elle passe au règlement de la finale avec la TVA de la finale.
	 */
	public function testANeverPaidDeposit(): void {

		foreach([
			'bien et transport' => [[self::ACCOUNT_PURCHASE => 150.00, self::ACCOUNT_TRANSPORT => 50.00], 35.00, 5.00],
			'prestation' => [[self::ACCOUNT_SERVICE => 200.00], 0.0, 40.00],
		] as $nature => [$lines, $november, $december]) {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($nature, $lines, $november, $december) {

				$label = $this->start($accountingMode, $hasVat).$nature.' : ';

				$this->runChain(depositPaid: NULL, lines: $lines);

				$ops = $this->getOperations();

				$this->assertEquals(0.0, $this->balance($ops, self::PENDING), $label.'le 44589 soldé, lu : '.json_encode($ops));

				if($this->isWaiting($accountingMode, $hasVat)) {
					$this->assertEquals([0.0, $november, $december], [$this->balance($ops, self::DEDUCTIBLE, '2026-10'), $this->balance($ops, self::DEDUCTIBLE, '2026-11'), $this->balance($ops, self::DEDUCTIBLE, '2026-12')], $label.'le 44566 d\'octobre, novembre et décembre');
				}

			});

		}

	}

	/** Un bien payé en partie, 60,00, puis livré : les 10,00 qui attendent passent à la date de la finale, en entier. */
	public function testGoodsPartlyPaidThenDelivered(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $this->start($accountingMode, $hasVat);

			$this->runChain(depositPaid: 60.00, lines: [self::ACCOUNT_PURCHASE => 200.00]);

			$ops = $this->getOperations();

			$this->assertEquals(0.0, $this->balance($ops, self::PENDING), $label.'le 44589 soldé, lu : '.json_encode($ops));

			if($this->isWaiting($accountingMode, $hasVat)) {
				$this->assertEquals([10.00, 30.00, 0.0], [$this->balance($ops, self::DEDUCTIBLE, '2026-10'), $this->balance($ops, self::DEDUCTIBLE, '2026-11'), $this->balance($ops, self::DEDUCTIBLE, '2026-12')], $label.'10 au règlement partiel, 10 de reliquat et 20 de la finale à sa date, rien à son règlement');
			}

		});

	}

	/**
	 * Le même bien, sous une ligne de groupe en 615 qui reprend sa somme (règle BR-FREXT-CO-13 de la norme XP Z12-012,
	 * annexe A V1.2) : le groupe ne prend aucune part du reliquat, qui passe en entier à la date de la finale, ni de la
	 * reprise de l'acompte, et rien ne s'écrit en 615.
	 */
	public function testAGroupLineTakesNoShare(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $this->start($accountingMode, $hasVat);

			$this->runChain(depositPaid: 60.00, lines: [self::ACCOUNT_PURCHASE => 200.00], groups: [self::ACCOUNT_SERVICE => 200.00]);

			$ops = $this->getOperations();

			$this->assertEquals(0.0, $this->balance($ops, self::PENDING), $label.'le 44589 soldé, lu : '.json_encode($ops));
			$this->assertEquals(0.0, $this->balance($ops, self::ACCOUNT_SERVICE), $label.'rien en 615, lu : '.json_encode($ops));

			if($this->isWaiting($accountingMode, $hasVat)) {
				$this->assertEquals([10.00, 30.00, 0.0], [$this->balance($ops, self::DEDUCTIBLE, '2026-10'), $this->balance($ops, self::DEDUCTIBLE, '2026-11'), $this->balance($ops, self::DEDUCTIBLE, '2026-12')], $label.'10 au règlement partiel, 10 de reliquat et 20 de la finale à sa date, rien à son règlement');
			}

		});

	}

	/** Une prestation dans le même cas : les 10,00 qui attendent passent au règlement de la finale, avec les 20,00 de la finale. */
	public function testAServicePartlyPaid(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $this->start($accountingMode, $hasVat);

			$this->runChain(depositPaid: 60.00, lines: [self::ACCOUNT_SERVICE => 200.00]);

			$ops = $this->getOperations();

			$this->assertEquals(0.0, $this->balance($ops, self::PENDING), $label.'le 44589 soldé, lu : '.json_encode($ops));

			if($this->isWaiting($accountingMode, $hasVat)) {
				$this->assertEquals([10.00, 0.0, 30.00], [$this->balance($ops, self::DEDUCTIBLE, '2026-10'), $this->balance($ops, self::DEDUCTIBLE, '2026-11'), $this->balance($ops, self::DEDUCTIBLE, '2026-12')], $label.'10 au règlement partiel, puis 30 au règlement de la finale');
			}

		});

	}

	/**
	 * L'acompte réglé après sa finale, le 1er décembre, la finale réglée le 3. Pour un bien, la finale a tout passé en
	 * novembre et le règlement tardif ne bascule rien. Pour une prestation, le règlement tardif bascule la part de
	 * l'acompte, et celui de la finale ne bascule plus que la sienne. L'acompte ne passe jamais plus que ses 20,00.
	 */
	public function testADepositPaidAfterItsFinal(): void {

		foreach([
			'bien' => [self::ACCOUNT_PURCHASE, [40.00, 0.0, 0.0]],
			'prestation' => [self::ACCOUNT_SERVICE, [0.0, 20.00, 20.00]],
		] as $nature => [$account, $expected]) {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($nature, $account, $expected) {

				$label = $this->start($accountingMode, $hasVat).$nature.' : ';

				$eInvoicingDeposit = $this->createDeposit();
				$this->import('2026-09');

				$eInvoicingFinal = $this->createFinal($eInvoicingDeposit, [$account => 200.00]);
				$this->import('2026-11');

				$ePaymentLate = $this->pay($eInvoicingDeposit, 120.00, self::DEPOSIT_LATE_DATE);
				$ePaymentFinal = $this->pay($eInvoicingFinal, 120.00, self::FINAL_PAID_DATE);
				$this->import('2026-12');

				$ops = $this->getOperations();

				$this->assertEquals(0.0, $this->balance($ops, self::PENDING), $label.'le 44589 soldé, lu : '.json_encode($ops));

				if($this->isWaiting($accountingMode, $hasVat)) {
					$this->assertEquals(
						$expected,
						[$this->balance($ops, self::DEDUCTIBLE, '2026-11'), $this->balanceOf($ops, self::DEDUCTIBLE, $ePaymentLate), $this->balanceOf($ops, self::DEDUCTIBLE, $ePaymentFinal)],
						$label.'le 44566 de la finale, du règlement tardif de l\'acompte, du règlement de la finale'
					);
					$this->assertEquals(40.00, $this->balance($ops, self::DEDUCTIBLE), $label.'40 sur la chaîne, dont 20 pour l\'acompte');
				}

			});

		}

	}

	/**
	 * L'import écrit chaque pièce une fois, dans l'ordre où les pièces arrivent et non dans celui de leurs dates. Pour un
	 * bien, la borne tient dans les deux ordres : la finale importée avant un règlement de l'acompte qui la précède, puis
	 * un règlement déjà importé avant une finale datée d'avant lui. Les 20,00 de l'acompte ne passent qu'une fois.
	 */
	public function testTheImportOrderKeepsTheBound(): void {

		foreach(['finale avant le règlement', 'règlement avant la finale'] as $order) {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($order) {

				$label = $this->start($accountingMode, $hasVat).$order.' : ';

				$eInvoicingDeposit = $this->createDeposit();
				$this->import('2026-09');

				if($order === 'finale avant le règlement') {

					$this->createFinal($eInvoicingDeposit, [self::ACCOUNT_PURCHASE => 200.00]);
					$this->import('2026-11');

					$this->pay($eInvoicingDeposit, 120.00, self::DEPOSIT_PAID_DATE);
					$this->import('2026-10');

				} else {

					$this->pay($eInvoicingDeposit, 120.00, self::DEPOSIT_PAID_DATE);
					$this->import('2026-10');

					$this->createFinal($eInvoicingDeposit, [self::ACCOUNT_PURCHASE => 200.00], '2026-10-05');
					$this->import('2026-10');

				}

				$ops = $this->getOperations();

				$this->assertEquals(0.0, $this->balance($ops, self::PENDING), $label.'le 44589 soldé, lu : '.json_encode($ops));

				if($this->isWaiting($accountingMode, $hasVat)) {
					$this->assertEquals(40.00, $this->balance($ops, self::DEDUCTIBLE), $label.'40 sur la chaîne, dont 20 pour l\'acompte');
				}

			});

		}

	}

	/**
	 * Les mêmes ordres d'import, l'acompte réglé au cahier de caisse le 10 octobre. L'acompte porte deux taux, 50,00 HT à
	 * 20 % et 100,00 HT à 10 %, soit 20,00 de TVA et 170,00 TTC : le cahier le règle en une ligne par taux, chacune sous
	 * sa propre empreinte, quand le règlement ne garde que celle de la dernière. Le plafond lit les pièces des lignes.
	 * La finale, 200,00 HT à 20 % et 100,00 HT à 10 %, porte 50,00 de TVA, qui ne passent qu'une fois.
	 */
	public function testTheImportOrderKeepsTheBoundInCash(): void {

		foreach(['finale avant la caisse', 'caisse avant la finale'] as $order) {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($order) {

				$label = $this->start($accountingMode, $hasVat).$order.' : ';

				$eInvoicingDeposit = $this->createInvoicingTwoRates(self::DEPOSIT_DATE, [[20.0, 50.00, 10.00], [10.0, 100.00, 10.00]], [
					'profile' => \invoicing\Invoicing::DEPOSIT,
					'type' => 386,
				]);
				$this->import('2026-09');

				$createFinal = fn(string $date) => $this->createInvoicingTwoRates($date, [[20.0, 200.00, 40.00], [10.0, 100.00, 10.00]], [
					'deposits' => [$eInvoicingDeposit['id']],
					'netPriceIncludingVat' => 180.00,
					'paymentAmount' => 180.00,
				]);

				if($order === 'finale avant la caisse') {

					$createFinal(self::FINAL_DATE);
					$this->import('2026-11');

					$this->settleInRegister($eInvoicingDeposit, 170.00, self::DEPOSIT_PAID_DATE);

				} else {

					$this->settleInRegister($eInvoicingDeposit, 170.00, self::DEPOSIT_PAID_DATE);

					$createFinal('2026-10-05');
					$this->import('2026-10');

				}

				if($hasVat) {
					$this->assertEquals(2, count($this->cashIds), $label.'le cahier règle l\'acompte en une ligne par taux');
				}

				$ops = $this->getOperations();

				$this->assertEquals(0.0, $this->balance($ops, self::PENDING), $label.'le 44589 soldé, lu : '.json_encode($ops));

				if($this->isWaiting($accountingMode, $hasVat)) {
					$this->assertEquals(50.00, $this->balance($ops, self::DEDUCTIBLE), $label.'50 sur la chaîne, dont 20 pour l\'acompte');
				}

			});

		}

	}

	/** Une facture reçue sur deux taux, une ligne au compte d'achat par taux ($rates : taux, HT, TVA). */
	private function createInvoicingTwoRates(string $date, array $rates, array $properties): \invoicing\Invoicing {

		$this->setClock($date.' 10:00:00');

		$excludingVat = round(array_sum(array_column($rates, 1)), 2);
		$vat = round(array_sum(array_column($rates, 2)), 2);

		$eInvoicing = $this->createInvoicingIn(round($excludingVat + $vat, 2), 20.0, $properties + [
			'date' => $date,
			'priceExcludingVat' => $excludingVat,
			'vat' => $vat,
			'vatByRate' => array_map(fn(array $rate) => ['vatRate' => $rate[0], 'amount' => $rate[1], 'vat' => $rate[2]], $rates),
		]);

		$this->invoicingIds[] = $eInvoicing['id'];

		return $eInvoicing;

	}

	/** La TVA n'attend au 44589 qu'en comptabilité complète assujettie, tenue à l'engagement par `setRegime()`. */
	private function isWaiting(string $accountingMode, bool $hasVat): bool {

		return ($accountingMode === \financialYear\FinancialYear::ACCOUNTING and $hasVat);

	}

	/**
	 * Le décor d'un régime, posé dans la transaction du cas : le mode et la tenue de l'exercice, l'assujettissement
	 * et l'exigibilité de la structure sur les débits, qui ne doit pas décider pour un achat.
	 */
	private function start(string $accountingMode, bool $hasVat): string {

		$this->setClock(self::DEPOSIT_DATE.' 10:00:00');
		$this->setRegime($accountingMode);
		$this->setHasVat($hasVat);
		$this->setVatChargeability(\structure\Configuration::DEBIT);
		$this->setAdminOnline();

		$this->marker = (int)\journal\Operation::model()->getValue(new \Sql('MAX(id)'));
		$this->invoicingIds = [];
		$this->paymentIds = [];
		$this->cashIds = [];

		return $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA').' : ';

	}

	/** L'acompte, réglé de $depositPaid ou jamais, sa finale sur $lines et $groups, et le règlement de son net. */
	private function runChain(?float $depositPaid, array $lines, array $groups = []): void {

		$eInvoicingDeposit = $this->createDeposit();
		$this->import('2026-09');

		if($depositPaid !== NULL) {
			$this->pay($eInvoicingDeposit, $depositPaid, self::DEPOSIT_PAID_DATE);
			$this->import('2026-10');
		}

		$eInvoicingFinal = $this->createFinal($eInvoicingDeposit, $lines, groups: $groups);
		$this->import('2026-11');

		$this->pay($eInvoicingFinal, 120.00, self::FINAL_PAID_DATE);
		$this->import('2026-12');

	}

	private function createDeposit(): \invoicing\Invoicing {

		$eInvoicingDeposit = $this->createInvoicingIn(120.00, 20.0, [
			'profile' => \invoicing\Invoicing::DEPOSIT,
			'type' => 386,
			'date' => self::DEPOSIT_DATE,
		]);

		$this->invoicingIds[] = $eInvoicingDeposit['id'];

		return $eInvoicingDeposit;

	}

	/**
	 * La finale : 200,00 HT et 40,00 de TVA ventilés sur $lines (compte => HT), nette des 120,00 de l'acompte, datée du
	 * 5 novembre sauf $date. $groups (compte => HT) ajoute des lignes de groupe (BT-X-8), qui reprennent la somme de
	 * lignes de détail et n'entrent pas dans les totaux.
	 */
	private function createFinal(\invoicing\Invoicing $eInvoicingDeposit, array $lines, string $date = self::FINAL_DATE, array $groups = []): \invoicing\Invoicing {

		$this->setClock($date.' 10:00:00');

		$eInvoicingFinal = $this->createInvoicingIn(240.00, 20.0, [
			'date' => $date,
			'deposits' => [$eInvoicingDeposit['id']],
			'netPriceIncludingVat' => 120.00,
			'paymentAmount' => 120.00,
		]);

		// Les lignes du décor, posées sans build() : leurs comptes et montants sont ceux que la synchronisation écrirait
		\invoicing\Line::model()->whereInvoicing($eInvoicingFinal)->delete();

		$position = 0;

		$linesFinal = array_merge(
			array_map(fn($account, float $amount) => [$account, $amount, NULL], array_keys($lines), $lines),
			array_map(fn($account, float $amount) => [$account, $amount, \invoicing\Line::GROUP], array_keys($groups), $groups)
		);

		foreach($linesFinal as [$account, $amount, $subtype]) {

			\invoicing\LineLib::createIgnore(new \invoicing\Line([
				'invoicing' => $eInvoicingFinal,
				'identifier' => (string)++$position,
				'subtype' => $subtype,
				'name' => 'Ligne du compte '.$account,
				'description' => '',
				'netPriceExcludingVat' => $amount,
				'netPriceIncludingVat' => round($amount * 1.2, 2),
				'vatRate' => 20.0,
				'accountNumber' => (string)$account,
			]));

		}

		$this->invoicingIds[] = $eInvoicingFinal['id'];

		return $eInvoicingFinal;

	}

	private function pay(\invoicing\Invoicing $eInvoicing, float $amount, string $date): \payment\Payment {

		$this->setClock($date.' 10:00:00');

		$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, $amount, 'Virement fournisseur du décor', $date);

		$ePayment = $this->createPaymentOnInvoicing($eInvoicing, $amount, $eCashflow, ['paidAt' => $date]);

		$this->paymentIds[] = $ePayment['id'];

		return $ePayment;

	}

	/**
	 * Le règlement au cahier de caisse, du jour $date, validé puis importé avec le cahier de son mois, comme le geste
	 * de l'écran du cahier (`CashInvoicingTest::settleInRegister()`).
	 */
	private function settleInRegister(\invoicing\Invoicing $eInvoicing, float $amount, string $date): void {

		$this->setClock($date.' 10:00:00');

		// Un apport du même montant d'abord : le solde initial du cahier ne couvre pas les sorties de toutes les passes
		$this->createCash(\cash\Cash::PRIVATE, \cash\Cash::CREDIT, $amount, ['accountNumber' => $this->getAssociateAccount()['class']]);

		$eRegister = \cash\RegisterLib::getById($this->getRegister()['id']);

		$ePayment = $this->createPaymentOnInvoicing($eInvoicing, $amount, new \bank\Cashflow(), [
			'method' => $this->getMethod(),
			'methodName' => $this->getMethod()['name'],
			'paidAt' => $date,
		]);

		$this->setAdminOnline();

		\cash\SuggestionLib::import($eRegister, \cash\Cash::INVOICING, $ePayment['id']);
		\cash\CashLib::validateUntilDate($eRegister, \Clock::date());

		$this->cashIds = array_merge($this->cashIds, \cash\Cash::model()->wherePayment($ePayment)->getColumn('id'));

		$this->importCash();

	}

	/** L'import du mois par l'écran de précomptabilité, à la fin du mois. */
	private function import(string $month): void {

		$this->setClock(date('Y-m-t', strtotime($month.'-01')).' 10:00:00');

		ImportLib::do($this->getStructureAccounting(), 'invoicing', $month.'-01', new \cash\Register(), \invoicing\Invoicing::IN);

	}

	/** Les écritures que l'import a écrites depuis le début du cas pour ses factures et ses règlements. */
	private function getOperations(): array {

		$hashes = array_merge(
			\invoicing\Invoicing::model()->whereId('IN', $this->invoicingIds)->getColumn('accountingHash'),
			($this->paymentIds === []) ? [] : \payment\Payment::model()->whereId('IN', $this->paymentIds)->getColumn('accountingHash'),
			($this->cashIds === []) ? [] : \cash\Cash::model()->whereId('IN', $this->cashIds)->getColumn('accountingHash'),
		);

		return \journal\Operation::model()
			->select(['accountLabel', 'type', 'amount', 'date', 'hash'])
			->where('id > '.$this->marker)
			->whereHash('IN', array_values(array_filter($hashes)))
			->getCollection()
			->getArrayCopy();

	}

	/** Le solde signé (débit positif) d'une classe de comptes, sur un mois ou sur tout le cas. */
	private function balance(array $ops, string $class, ?string $month = NULL): float {

		$balance = 0.0;

		foreach($ops as $eOperation) {

			if(
				\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], $class) and
				($month === NULL or str_starts_with($eOperation['date'], $month))
			) {
				$balance += ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * $eOperation['amount'];
			}

		}

		return round($balance, 2);

	}

	/** Le solde signé d'une classe sur la pièce d'un règlement, retrouvée par l'empreinte que l'import lui a donnée. */
	private function balanceOf(array $ops, string $class, \payment\Payment $ePayment): float {

		$hash = \payment\Payment::model()->select('accountingHash')->whereId($ePayment['id'])->getValue('accountingHash');

		return $this->balance(array_filter($ops, fn($eOperation) => $eOperation['hash'] === $hash), $class);

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
