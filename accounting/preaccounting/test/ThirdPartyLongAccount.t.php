<?php
namespace preaccounting;

/**
 * Le numéro propre d'un tiers de 9 ou 10 caractères (`ThirdParty::customerAccountNumber`, décidé le
 * 2026-11-07), sur tout son parcours : posé par `build()` sur la fiche, il sort entier des lignes FEC de la
 * précomptabilité, entre au journal, s'y lettre avec son règlement, ressort entier de l'export FEC du
 * journal et a sa propre ligne dans la balance détaillée, sans se fondre avec un voisin qui partage ses 8
 * premiers caractères. Au livre des recettes, la pièce porte le collectif et le numéro propre n'apparaît
 * pas.
 *
 * Ailleurs, rien ne change : la contrepartie suivie du numéro de client reste ramenée à 8 caractères,
 * quelle que soit la longueur de ce numéro.
 *
 * Lancement : dev/test package=preaccounting file=ThirdPartyLongAccount
 */
class ThirdPartyLongAccountTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];
	private const ITEMS_NO_VAT = [[120.00, 0.0]];

	public function testALongCustomerAccountCrossesTheChainAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$items = $hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT;

			// Deux numéros de 10 qui partagent leurs 8 premiers caractères, que rien d'autre ne porte
			$common = strtoupper(substr(uniqid(), -5));
			$accountLabel = \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS.$common.'EF';
			$accountLabelNeighbour = \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS.$common.'XY';

			$eCustomer = $this->createCustomerOnAccount($common.'EF');
			$eCustomerNeighbour = $this->createCustomerOnAccount($common.'XY');

			$this->assertEquals($accountLabel, \thirdParty\ThirdPartyLib::getById($eCustomer['thirdParty']['id'])['customerAccountNumber'], $label.' : la fiche porte le numéro de 10');

			$this->setRegime($accountingMode);

			[$eInvoice, $ePayment] = $this->createInvoiceReconciledForCustomer($eCustomer, $items);
			$this->createInvoiceReconciledForCustomer($eCustomerNeighbour, $items);

			$this->import('invoice', $this->getDocumentMonth());
			$this->import('invoice', $this->getPaymentMonth());

			$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];
			$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

			$this->assertDiffer(NULL, $paymentHash, $label.' : le règlement est importé');

			$eFinancialYear = $this->getFinancialYear();
			$fecLabels = array_column(\financialYear\FecLib::generate($eFinancialYear), 4);
			$balance = \journal\TrialBalanceLib::extractByAccounts(new \Search(['precision' => \journal\TrialBalanceLib::getPrecisionDetailed()]), $eFinancialYear);

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {

				$this->assertEquals(10, \journal\TrialBalanceLib::getPrecisionDetailed(), $label.' : la balance détaillée va jusqu\'à 10 caractères');

				$fecInvoice = $this->generateInvoice($this->getInvoiceForFec($eInvoice['id']));
				$name = \thirdParty\ThirdPartyLib::getById($eCustomer['thirdParty']['id'])['name'];

				$this->assertEquals(
					[$accountLabel, $accountLabel],
					$this->getReceivableLabels($fecInvoice),
					$label.' : les lignes FEC de la précomptabilité portent le numéro entier'
				);

				// Forme décidée le 2026-11-08 : le nom du tiers en CompteLib, CompAuxNum et CompAuxLib vides
				$this->assertEquals(
					[$name],
					array_values(array_unique(array_column(array_filter($fecInvoice, fn(array $line) => $line[FecLib::FEC_COLUMN_ACCOUNT_LABEL] === $accountLabel), FecLib::FEC_COLUMN_ACCOUNT_DESCRIPTION))),
					$label.' : la précomptabilité donne au numéro le nom du tiers'
				);

				$document = $this->aggregateOperations($invoiceHash);
				$payment = $this->aggregateOperations($paymentHash);

				$this->assertEquals(120.00, $document[$accountLabel] ?? 0.0, $label.' : la facture débite le numéro de 10 au journal : '.implode(', ', array_keys($document)));
				$this->assertEquals(-120.00, $payment[$accountLabel] ?? 0.0, $label.' : le règlement le crédite : '.implode(', ', array_keys($payment)));

				$this->assertLettered([$invoiceHash, $paymentHash], $label);

				$this->assertEquals(TRUE, in_array($accountLabel, $fecLabels, TRUE), $label.' : l\'export FEC du journal sort le numéro entier');
				$this->assertEquals(
					[$name],
					array_values(array_unique(array_column(array_filter(\financialYear\FecLib::generate($eFinancialYear), fn(array $line) => $line[4] === $accountLabel), 5))),
					$label.' : et lui donne le nom du tiers en CompteLib'
				);

				$this->assertEquals([120.00, 120.00], [$balance[$accountLabel]['debit'] ?? 0.0, $balance[$accountLabel]['credit'] ?? 0.0], $label.' : la balance détaillée a sa ligne, sans le voisin');
				$this->assertEquals(TRUE, isset($balance[$accountLabelNeighbour]), $label.' : le voisin a la sienne');

				// La même balance à 8 fond les deux : c'est ce que la précision de 10 évite
				$balanceAt8 = \journal\TrialBalanceLib::extractByAccounts(new \Search(['precision' => 8]), $eFinancialYear);
				$this->assertEquals(240.00, $balanceAt8[mb_substr($accountLabel, 0, 8)]['debit'] ?? 0.0, $label.' : à 8 caractères, les deux numéros se confondent');

			} else {

				$labels = array_keys($this->aggregateOperations($paymentHash));

				$this->assertEquals(FALSE, in_array($accountLabel, $labels, TRUE), $label.' : le livre des recettes n\'écrit pas le numéro propre : '.implode(', ', $labels));
				$this->assertEquals([], array_values(array_filter($labels, fn($accountLabel) => mb_strlen($accountLabel) !== \account\AccountLabelLib::ACCOUNT_LABEL_SIZE)), $label.' : tous ses comptes ont 8 caractères');
				$this->assertEquals(FALSE, in_array($accountLabel, $fecLabels, TRUE), $label.' : ni l\'export FEC du journal');

			}

		});

	}

	/** Au-delà de 8, seule la balance détaillée a un sens : 9 tronquerait un numéro de 10. */
	public function testThePrecisionAboveEightIsTheDetailedOne(): void {

		$this->assertEquals(8, \journal\TrialBalanceLib::getPrecision(new \Search(['precision' => 8])), '8 reste 8');
		$this->assertEquals(10, \journal\TrialBalanceLib::getPrecision(new \Search(['precision' => 9])), '9 devient 10');
		$this->assertEquals(10, \journal\TrialBalanceLib::getPrecision(new \Search(['precision' => 12])), '12 devient 10');
		$this->assertEquals('10', \journal\TrialBalanceLib::getFilters(new \Search(['precision' => '9']))['precision'], 'la pastille dit la précision appliquée, 10 pour 9');
		$this->assertEquals('5', \journal\TrialBalanceLib::getFilters(new \Search(['precision' => '5']))['precision'], 'et la précision demandée quand elle s\'applique telle quelle');

	}

	/** Un numéro de client de 6 chiffres derrière la contrepartie fait 9 caractères : il reste ramené à 8, comme avant. */
	public function testTheCounterpartWithCustomerNumberStaysAtEight(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$eSale = $this->getSaleForFec($this->createSaleWithItems(self::ITEMS_VAT)['id']);

		// Posés en mémoire, comme dans FecCounterpart : ce que le cas éprouve est la longueur du numéro que lit
		// l'export, pas la numérotation des clients ni le geste qui règle à moitié
		$eSale['customer']['document'] = 987654;
		$eSale['cPayment']->first()['amountIncludingVat'] = 60.00;
		$eSale['paymentAmount'] = 60.00;

		[$fec, ] = new FecSaleLib($this->getAccounts(), eStructure: $this->eStructure, eSale: $eSale)->generate(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS);

		$labels = $this->getReceivableLabels($fec);

		$this->assertDiffer([], $labels, 'la vente a une contrepartie au 411');
		$this->assertEquals(['41198765'], array_values(array_unique($labels)), 'le 411 suivi du numéro 987654 est ramené à 8 : '.implode(', ', $labels));

	}

	/** Un client du décor dont le tiers reçoit ce numéro par build(), comme le formulaire de la fiche. */
	private function createCustomerOnAccount(string $suffix): \selling\Customer {

		$eCustomer = $this->createCustomerWithThirdParty();

		$fw = new \FailWatch();

		$eThirdParty = new \thirdParty\ThirdParty(['id' => $eCustomer['thirdParty']['id']]);
		$eThirdParty->build(['customerAccountNumber'], ['customerAccountNumber' => $suffix], new \PropertyList('update'));

		$this->assertEquals(TRUE, $fw->ok(), 'le numéro '.$suffix.' passe build()');

		\thirdParty\ThirdPartyLib::update($eThirdParty, ['customerAccountNumber']);

		return $eCustomer;

	}

	/** @return array{0: \selling\Invoice, 1: \payment\Payment} */
	private function createInvoiceReconciledForCustomer(\selling\Customer $eCustomer, array $items): array {

		$eSale = $this->createSaleWithItems($items, ['customer' => $eCustomer, 'type' => $eCustomer['type']], withPayment: FALSE);
		$eInvoice = $this->createInvoice($eSale);

		\selling\Invoice::model()->update($eInvoice, ['date' => $this->getFinancialYear()['startDate']]);

		return [$eInvoice, $this->addPaymentReconciled($eInvoice, 120.00)];

	}

	/** Le mois du document : le premier de l'exercice, échu par construction. */
	private function getDocumentMonth(): string {

		return substr($this->getFinancialYear()['startDate'], 0, 7).'-01';

	}

	/** Le mois du mouvement bancaire : celui du jour. */
	private function getPaymentMonth(): string {

		return substr(\Clock::date(), 0, 7).'-01';

	}

	private function import(string $type, string $from): bool {

		$this->setAdminOnline();

		return ImportLib::do($this->getStructureAccounting(), $type, $from, $this->getRegister(), \invoicing\Invoicing::OUT);

	}

	/** Les comptes de la classe des clients que portent ces lignes FEC, dans l'ordre des lignes. */
	private function getReceivableLabels(array $fec): array {

		return array_values(array_filter(
			array_column($fec, FecLib::FEC_COLUMN_ACCOUNT_LABEL),
			fn($label) => \account\AccountLabelLib::isFromClass((string)$label, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS)
		));

	}

	/** Les lignes de tiers de ces groupes partagent une lettre, datée du jour du mouvement qui a soldé. */
	private function assertLettered(array $hashes, string $label): void {

		$letterings = \journal\Operation::model()
			->select(['lettering', 'letteredAt'])
			->whereHash('IN', $hashes)
			->whereLettering('!=', NULL)
			->getCollection()
			->getColumn('lettering');

		$this->assertEquals(2, count($letterings), $label.' : la facture et son règlement sont lettrés');
		$this->assertEquals(1, count(array_unique($letterings)), $label.' : d\'une seule lettre');

	}

}
?>
