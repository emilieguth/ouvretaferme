<?php
namespace financialYear;

/**
 * La ligne qui reprend en produit les acomptes d'une souscription, à l'écran de la clôture d'un exercice tenu en
 * trésorerie : la phrase qui dit ce que la laisser décochée fait du produit ne vient qu'avec sa case, et le
 * remboursement rendu à l'abonné sans être importé se lit encore quand les colonnes manquent, dans l'annotation sous
 * le tiers. Tant que l'exercice court, l'écran est une simulation sans case (`FinancialYear::acceptCheck()`) ; le
 * lendemain du dernier jour, la case paraît, cochée.
 *
 * Aucun chemin du produit ne date une souscription et ses livraisons avant le jour : le point se calcule dans
 * l'exercice, puis l'écran se rend au lendemain de son dernier jour sur ce point, comme `ClosingAccrualProof`.
 *
 * Lancement : dev/test package=financialYear file=ClosingAccrualPassDepositScreen
 */
class ClosingAccrualPassDepositScreenTest extends \preaccounting\FecFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/** Un utilisateur fictif, qu'aucune base ne porte : seul le cache des membres le connaît. */
	const USER = 910103;

	/** L'exercice terminé : la ligne de reprise porte sa case, cochée, et la phrase de la case. */
	public function testCheckboxAfterEnd(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$eSale = $this->createPassSaleWithDeposit();

		$eFinancialYear = $this->getFinancialYear();
		$check = $this->getScreenCheck();
		$key = $this->getDepositKey($check, $eSale);

		if($this->assertTrue($key !== NULL,'décor : la reprise des acomptes est candidate') === FALSE) {
			return;
		}

		$this->setClock($this->dayAfterEnd(1).' 10:00:00');

		$row = $this->getDepositRow($this->renderAsManager(fn() => new ClosingAccrualUi()->closeCheckDetail($this->getStructureAccounting(), $eFinancialYear, $check)));

		preg_match('/<input[^>]*value="'.preg_quote($key, '/').'"[^>]*>/', $row, $match);
		$this->assertTrue(str_contains($match[0] ?? '', 'checked="checked"'), 'la case de la reprise, cochée');
		$this->assertTrue(str_contains($row, $this->getUncheckedSentence()), 'la phrase de la case');

	}

	/**
	 * L'exercice en cours : aucune case, ni la phrase qui en parle. L'annotation sous le tiers, seule lue au téléphone,
	 * garde le montant repris et le remboursement absent des écritures.
	 */
	public function testSimulationWithoutCheckbox(): void {

		if($this->requireCashYear() === FALSE) {
			return;
		}

		$eSale = $this->createPassSaleWithDeposit();
		$this->createCreditNoteRefunded($eSale, 5.00);

		$eFinancialYear = $this->getFinancialYear();
		$check = $this->getScreenCheck();

		if($this->assertFalse($eFinancialYear->acceptCheck(), 'décor : l\'exercice court, l\'écran est une simulation') === FALSE) {
			return;
		}

		$row = $this->getDepositRow($this->renderAsManager(fn() => new ClosingAccrualUi()->closeCheckDetail($this->getStructureAccounting(), $eFinancialYear, $check)));

		$this->assertFalse(str_contains($row, '<input'), 'aucune case');
		$this->assertFalse(str_contains($row, $this->getUncheckedSentence()), 'aucune phrase sur une case absente');

		preg_match('/<div class="util-annotation hide-md-up">(.*?)<\/td>/s', $row, $match);
		$narrow = $match[1] ?? '';

		$this->assertTrue(str_contains($narrow, $this->getDepositLabel()), 'au téléphone, le montant repris');
		$this->assertTrue(str_contains($narrow, $this->getRefundSentence()), 'au téléphone, le remboursement absent des écritures');

	}

	/**
	 * Une souscription de 30,00 € à 5,5 % en 6 livraisons, 3 faites, et un acompte de 20,00 € importé : 15,00 € repris
	 * en produit au débit du 4191.
	 */
	private function createPassSaleWithDeposit(): \selling\Sale {

		$eSale = $this->createPassSale(6, 3, TRUE, [[30.00, 5.5]]);

		$eInvoice = $this->setInvoiceGenerated($this->createInvoiceDeposit($eSale, $this->createPaymentOnSubscription($eSale, 20.00, $this->getMethodTransfer())));

		$this->reconcileInvoicePayment($eInvoice, 20.00);

		$this->setAdminOnline();
		\preaccounting\ImportLib::do($this->getStructureAccounting(), 'invoice', substr(\Clock::date(), 0, 7).'-01', $this->getRegister(), \invoicing\Invoicing::OUT);

		return $eSale;

	}

	/**
	 * Le règlement d'un acompte sans la facture d'acompte que le produit génère en PDF, comme
	 * `ClosingAccrualPassDepositTest::createPaymentOnSubscription()`.
	 */
	private function createPaymentOnSubscription(\selling\Sale $eSale, float $amount, \payment\Method $eMethod): \payment\Payment {

		// Sans build() : la vente quitte son abonnement le temps du règlement, que `SaleLib::update()` lit pour facturer
		\selling\Sale::model()->update($eSale, ['pass' => new \pass\Pass()]);

		$ePayment = $this->createPayment(\selling\SaleLib::getById($eSale['id']), $amount, $eMethod);

		// Sans build() : la vente retrouve son abonnement, que la clôture lit
		\selling\Sale::model()->update($eSale, ['pass' => $eSale['pass']]);

		return $ePayment;

	}

	/**
	 * L'avoir d'une livraison annulée, de `$amount` TTC à 5,5 %, remboursé du jour sans import, comme
	 * `ClosingAccrualPassDepositTest::createCreditNoteRefunded()`.
	 */
	private function createCreditNoteRefunded(\selling\Sale $eSale, float $amount): void {

		$eSaleCredit = $this->createSaleWithItems([[$amount, 5.5]], withPayment: FALSE);

		// Sans build() : l'avoir d'une livraison annulée naît de `PassLib::refund()`, qui exige une structure ouverte aux
		// abonnements ; la comptabilité n'en lit que le montant négatif, l'origine et l'abonnement
		$credit = [
			'priceIncludingVat' => -$amount,
			'priceExcludingVat' => -round($amount / 1.055, 2),
			'duplicateOf' => $eSale,
			'pass' => $eSale['pass'],
		];

		\selling\Sale::model()->update($eSaleCredit, $credit);

		$this->createPayment(\selling\SaleLib::getById($eSaleCredit['id']), -$amount);

		// Sans build() : le règlement fait recalculer la vente depuis ses articles, positifs, et l'avoir retrouve son montant
		\selling\Sale::model()->update($eSaleCredit, $credit);

	}

	/** La ligne de la reprise dans le rendu : celle qui porte son libellé. */
	private function getDepositRow(string $html): string {

		foreach(explode('<tr', $html) as $row) {
			if(str_contains($row, $this->getDepositLabelEnd())) {
				return $row;
			}
		}

		return '';

	}

	private function getDepositKey(array $check, \selling\Sale $eSale): ?string {

		foreach($check['candidates'] as $candidate) {
			if($candidate['source'] === ClosingAccrualLib::SOURCE_PASS_DEPOSIT and $candidate['id'] === $eSale['id']) {
				return $candidate['key'];
			}
		}

		return NULL;

	}

	private function getDepositLabel(): string {
		return s("{amount} d'acomptes repris en produit", ['amount' => \util\TextUi::money(15.00)]);
	}

	private function getDepositLabelEnd(): string {
		return s("{amount} d'acomptes repris en produit", ['amount' => '']);
	}

	private function getUncheckedSentence(): string {
		return s("Si cette ligne reste décochée, le produit de ces livraisons n'entre qu'avec la facture finale.");
	}

	private function getRefundSentence(): string {
		return s("Le remboursement de {amount} fait à l'abonné n'est pas dans vos écritures. Ce montant reste en acompte au compte {account} tant que vous n'avez pas importé ce remboursement.", ['amount' => \util\TextUi::money(5.00), 'account' => \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS]);
	}

	/** L'exercice 2026 en trésorerie, en comptabilité, la structure assujettie, le jour posé en 2026. */
	private function requireCashYear(): bool {

		$this->setClock('2026-11-16 10:00:00');

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		$this->setAccountingMode(FinancialYear::ACCOUNTING);
		$this->setAccountingType(FinancialYear::CASH);

		// Sans build() : il vérifierait que l'assujettissement est posé et, pour un changement daté, la confirmation de
		// l'historique remplacé ; le décor l'écrit d'emblée, sans date d'effet ni historique à remplacer
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => TRUE]);

		\structure\Structure::getConnected()->conf()['hasVat'] = TRUE;

		return TRUE;

	}

	private function getScreenCheck(): array {

		FinancialYearLib::deleteCache($this->eStructure);

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		$checks = ClosingLib::getChecks($eStructure, $eFinancialYear, ClosingLib::getChecksData($eStructure, $eFinancialYear));
		$check = array_values(array_filter($checks, fn($check) => $check['key'] === 'accrual'))[0];

		return ClosingAccrualLib::getScreenData($eFinancialYear, $check) + $check;

	}

	/** Un jour compté depuis le dernier de l'exercice : 1 est le premier de l'exercice suivant. */
	private function dayAfterEnd(int $days): string {

		return date('Y-m-d', strtotime($this->getFinancialYear()['endDate'].' +'.$days.' days'));

	}

	/**
	 * L'écran tel qu'un membre qui gère la comptabilité le voit, comme `ClosingAccrualProofTest::renderAsManager()` : le
	 * membre fictif est posé dans le cache de `MemberLib`, que le rollback n'annule pas, et retiré avant de rendre la main.
	 */
	private function renderAsManager(\Closure $render): string {

		$eUserInitial = \user\ConnectionLib::getOnline();
		$property = new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
		$cMemberOnlineInitial = $property->getValue();

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			'role' => new \structure\Role([
				'admin' => FALSE,
				'accounting' => \structure\Role::FULL,
				'selling' => FALSE,
				'planning' => \structure\Role::DENIED,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		\user\ConnectionLib::setOnline(new \user\User(['id' => self::USER]));
		$property->setValue(NULL, [self::USER => new \Collection([$this->eStructure['id'] => $eMember])] + ($cMemberOnlineInitial ?? []));

		try {
			return $render();
		} finally {
			$property->setValue(NULL, $cMemberOnlineInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

}
?>
