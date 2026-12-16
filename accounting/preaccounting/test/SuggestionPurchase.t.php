<?php
namespace preaccounting;

/**
 * Un débit bancaire se voit suggérer la facture reçue qu'il règle.
 *
 * Le reste à payer d'une facture électronique est non signé : elle est stockée en positif, ses
 * règlements aussi (`PaymentTransactionLib::recalculate()` les additionne pour les comparer à
 * `Invoicing::getRequiredAmount()`, du signe du net, et les 24 règlements d'achat du dev le 11/09/2026 étaient tous positifs).
 * Le sens vient du rôle de la structure, un achat se règle par un débit.
 *
 * `calculateForCashflow()` rompait ce contrat de deux façons, et aucun débit ne se voyait jamais
 * suggérer une facture reçue :
 * - la requête des factures signait le reste à payer, que weightCashflow() signait une seconde fois ;
 * - la requête des règlements cherchait un règlement négatif face au débit, qui n'existe pas.
 *
 * Et la suggestion d'un achat, une fois produite, se validait mal : ReconciliationLib
 * ::createForSuggestion() rapprochait min(manquant du mouvement, reste de la facture), soit tout le
 * débit dès qu'il dépassait le reste, la facture passant alors trop payée. Même erreur sur l'avoir
 * de vente remboursé, dont le reste est négatif.
 *
 * Le chemin inverse, calculateForElement(), n'est pas éprouvé ici : il passe un reste non signé et
 * respectait déjà le contrat. Face à un mouvement signé, le montant exact que lit la garde de
 * createSuggestion() se compare sans signe et au centime (`SuggestionLib::isExactAmount()`, éprouvée
 * par SuggestionWithoutReference).
 *
 * Chaque cas se joue aussi sur une vente, qui marchait déjà : le témoin prouve que le test sait
 * produire une suggestion.
 *
 * Lancement : dev/test package=preaccounting file=SuggestionPurchase
 */
class SuggestionPurchaseTest extends \bank\BankFixtureTest {

	const AMOUNT = 123.47;

	/** Le débit de la suggestion témoin de testReconciliateDoesNotWaitOnAnotherSuggestion(), qu'aucune opération ne porte. */
	const WITNESS_CASHFLOW = 2000000000;

	public function init(): void {

		parent::init();

		// Les suggestions lisent la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	/**
	 * Le tiers vendeur ou acheteur des factures posées, monté par le test et chargé en entier : les
	 * suggestions pèsent son nom contre le libellé du mouvement, quand le décor ne charge du premier
	 * tiers de la structure que son identifiant.
	 */
	protected function getThirdParty(): \thirdParty\ThirdParty {

		return $this->once('thirdPartySuggestion', function() {

			$eThirdParty = new \thirdParty\ThirdParty([
				'name' => 'Tiers des suggestions '.uniqid(),
			]);

			\thirdParty\ThirdPartyLib::create($eThirdParty);

			return \thirdParty\ThirdPartyLib::getById($eThirdParty['id']);

		});

	}

	private function createInvoicing(string $direction, array $values = []): \invoicing\Invoicing {

		$partnerId = 990000000 + mt_rand(0, 9999999);

		$eInvoicing = new \invoicing\Invoicing($values + [
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => $direction,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'AI-'.$partnerId,
			'type' => 380,
			'date' => date('Y-m-d'),
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => match($direction) {
				\invoicing\Invoicing::IN => $this->getThirdParty(),
				\invoicing\Invoicing::OUT => new \thirdParty\ThirdParty(),
			},
			'buyer' => match($direction) {
				\invoicing\Invoicing::IN => new \thirdParty\ThirdParty(),
				\invoicing\Invoicing::OUT => $this->getThirdParty(),
			},
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => self::AMOUNT,
			'priceIncludingVat' => self::AMOUNT,
			'netPriceIncludingVat' => self::AMOUNT,
			'paymentAmount' => NULL,
			'paymentStatus' => NULL,
			'hasVat' => FALSE,
			'vat' => 0.0,
			'vatByRate' => [['vatRate' => 0.0, 'amount' => self::AMOUNT, 'vat' => 0.0]],
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_APPROVED,
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		return $eInvoicing;

	}

	/** Un règlement saisi à la main, en positif dans les deux sens comme en production. */
	private function createPayment(\invoicing\Invoicing $eInvoicing): \payment\Payment {

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::INVOICING,
			'invoicing' => $eInvoicing,
			'structure' => $this->eStructure,
			'amountIncludingVat' => self::AMOUNT,
			'method' => $this->getMethod(),
			'methodName' => $this->getMethod()['name'],
			'status' => \payment\Payment::PAID,
			'paidAt' => date('Y-m-d'),
		]);

		\payment\Payment::model()->insert($ePayment);

		return $ePayment;

	}

	/** Un mouvement en attente, du sens que le rôle de la facture impose. */
	private function createInvoicingCashflow(\invoicing\Invoicing $eInvoicing, string $memo): \bank\Cashflow {

		[$type, $amount] = match($eInvoicing['direction']) {
			\invoicing\Invoicing::IN => [\bank\Cashflow::DEBIT, -1 * self::AMOUNT],
			\invoicing\Invoicing::OUT => [\bank\Cashflow::CREDIT, self::AMOUNT],
		};

		$eCashflow = new \bank\Cashflow([
			'date' => date('Y-m-d'),
			'type' => $type,
			'amount' => $amount,
			'memo' => $memo,
			'import' => $this->getImport(),
			'account' => $this->getBankAccount(),
			'status' => \bank\Cashflow::WAITING,
			'cashStatus' => \bank\Cashflow::WAITING,
			'isSuggestionCalculated' => FALSE,
			'isSuggestedMethodEdited' => FALSE,
			'createdAt' => date('Y-m-d H:i:s'),
			'updatedAt' => date('Y-m-d H:i:s'),
		]);

		\bank\Cashflow::model()->insert($eCashflow);

		// Ce que getReconciliationMissing() retranche : rien, le mouvement vient d'être posé
		$eCashflow['cReconciliation'] = new \Collection();
		$eCashflow['cOperationCashflow'] = new \Collection();

		return $eCashflow;

	}

	/**
	 * Un libellé qui ne porte ni le numéro de la facture ni le nom du tiers : seul le montant parle.
	 * Sans chiffre, parce que la comparaison des références est approchée et que des chiffres pris
	 * au hasard y ressemblaient assez au numéro pour faire naître la suggestion à la place du montant.
	 */
	private function getAnonymousMemo(): string {
		return 'OPERATION DIVERSE';
	}

	private function hasSuggestion(\bank\Cashflow $eCashflow, \invoicing\Invoicing $eInvoicing, \payment\Payment $ePayment = new \payment\Payment()): bool {

		return Suggestion::model()
			->whereCashflow($eCashflow)
			->whereInvoicing($eInvoicing)
			->wherePayment($ePayment, if: $ePayment->notEmpty())
			->exists();

	}

	/** Une facture sans règlement, que le libellé du mouvement désigne par son numéro. */
	private function isInvoicingSuggestedByCashflow(string $direction): bool {

		$eInvoicing = $this->createInvoicing($direction);
		$eCashflow = $this->createInvoicingCashflow($eInvoicing, 'VIR '.$eInvoicing['number']);

		SuggestionLib::calculateForCashflow($this->eStructure, $eCashflow, TRUE);

		return $this->hasSuggestion($eCashflow, $eInvoicing);

	}

	/**
	 * Une facture déjà réglée à la main, dont le règlement attend son mouvement. Elle est posée
	 * soldée pour que seule la branche des règlements puisse la proposer.
	 */
	private function isPaymentSuggestedByCashflow(string $direction): bool {

		$eInvoicing = $this->createInvoicing($direction, [
			'paymentAmount' => self::AMOUNT,
			'paymentStatus' => \invoicing\Invoicing::PAID,
		]);
		$ePayment = $this->createPayment($eInvoicing);
		$eCashflow = $this->createInvoicingCashflow($eInvoicing, 'VIR '.$eInvoicing['number']);

		SuggestionLib::calculateForCashflow($this->eStructure, $eCashflow, TRUE);

		return $this->hasSuggestion($eCashflow, $eInvoicing, $ePayment);

	}

	/** Sans référence ni tiers : seuls le montant et la date désignent la facture. */
	private function isInvoicingSuggestedByAmount(string $direction): bool {

		$eInvoicing = $this->createInvoicing($direction);
		$eCashflow = $this->createInvoicingCashflow($eInvoicing, $this->getAnonymousMemo());

		SuggestionLib::calculateForCashflow($this->eStructure, $eCashflow, TRUE);

		return $this->hasSuggestion($eCashflow, $eInvoicing);

	}

	public function testCashflowSuggestsReceivedInvoice(): void {

		$this->assertTrue($this->isInvoicingSuggestedByCashflow(\invoicing\Invoicing::OUT), 'un crédit se voit suggérer la facture émise');
		$this->assertTrue($this->isInvoicingSuggestedByCashflow(\invoicing\Invoicing::IN), 'un débit se voit suggérer la facture reçue');

	}

	public function testCashflowSuggestsReceivedInvoicePayment(): void {

		$this->assertTrue($this->isPaymentSuggestedByCashflow(\invoicing\Invoicing::OUT), 'un crédit se voit suggérer le règlement d\'une facture émise');
		$this->assertTrue($this->isPaymentSuggestedByCashflow(\invoicing\Invoicing::IN), 'un débit se voit suggérer le règlement d\'une facture reçue');

	}

	public function testCashflowAmountAloneSuggestsReceivedInvoice(): void {

		$this->assertTrue($this->isInvoicingSuggestedByAmount(\invoicing\Invoicing::OUT), 'sans référence ni tiers, un crédit du bon montant se voit suggérer la facture émise');
		$this->assertTrue($this->isInvoicingSuggestedByAmount(\invoicing\Invoicing::IN), 'sans référence ni tiers, un débit du bon montant se voit suggérer la facture reçue');

	}

	/**
	 * Deux débits, deux factures reçues, deux suggestions cochées puis « Rapprocher » : les deux se
	 * rapprochent. SuggestionLib::invalidate() écartait les suggestions de la même facture par
	 * `whereInvoice()`, or une suggestion d'achat ne porte pas de facture de vente : l'élément vide
	 * devenait `invoice IS NULL`, et la première validée écartait toutes les suggestions d'achat de la
	 * structure. La seconde, passée en OUT, était sautée par reconciliateCollection() sans rien dire, et
	 * ne revenait plus : la clé unique (cashflow, invoicing) refusait de la recréer. Signalé le
	 * 06/10/2026 (deux virements « irrigation » de 111,66 € et 370,66 €).
	 *
	 * Le témoin est une suggestion d'achat sur un troisième débit, sans rapport avec les deux autres :
	 * elle doit rester en attente.
	 */
	public function testBatchReconciliateKeepsEveryPurchase(): void {

		$cSuggestion = new \Collection();

		foreach([1, 2, 3] as $position) {

			$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN);
			$eCashflow = $this->createInvoicingCashflow($eInvoicing, 'VIR '.$eInvoicing['number']);

			SuggestionLib::calculateForCashflow($this->eStructure, $eCashflow, TRUE);

			$eSuggestion = Suggestion::model()
				->select(['id', 'cashflow'])
				->whereCashflow($eCashflow)
				->whereInvoicing($eInvoicing)
				->get();

			$this->assertTrue($eSuggestion->notEmpty(), 'le débit '.$position.' se voit suggérer sa facture reçue');

			$cSuggestion[$position] = $eSuggestion;

		}

		SuggestionLib::reconciliateCollection(new \Collection([$cSuggestion[1], $cSuggestion[2]]));

		foreach([1 => Suggestion::VALIDATED, 2 => Suggestion::VALIDATED, 3 => Suggestion::WAITING] as $position => $status) {

			$eSuggestion = SuggestionLib::getById($cSuggestion[$position]['id']);

			$this->assertEquals($status, $eSuggestion['status'], match($position) {
				1 => 'la première suggestion cochée est rapprochée',
				2 => 'la seconde aussi, au lieu d\'être écartée par la première',
				3 => 'la suggestion d\'achat non cochée reste proposée',
			});

		}

		$this->assertEquals(1, \bank\Reconciliation::model()->whereCashflow($cSuggestion[2]['cashflow'])->count(), 'le second débit porte son rapprochement');

	}

	/**
	 * Une facture déjà réglée arrive pendant que le débit porte encore les écritures saisies à la main :
	 * calculateForElement() ne cherche que parmi les mouvements en attente et ne le voit pas. Retirer
	 * ensuite les écritures depuis l'opération bancaire, en les supprimant comme en les dissociant, doit
	 * recalculer ses suggestions, comme le fait la suppression depuis le livre journal. unlinkCashflow()
	 * effaçait les liens avant deleteByHash(), qui ne trouvait alors plus de mouvement à recalculer
	 * (vu le 11/11/2026 sur une facture de 6,02 € reçue après la saisie de son prélèvement).
	 */
	public function testRemovingEntriesFromCashflowRecalculatesSuggestions(): void {

		if($this->requireAllocationDecor(-self::AMOUNT) === FALSE) {
			return;
		}

		foreach(['delete', 'dissociate'] as $action) {

			// Une écriture ne se dissocie de son opération qu'en trésorerie (Operation::acceptCashflowLinkEdit())
			if($action === 'dissociate') {
				$this->setAccountingType(\financialYear\FinancialYear::CASH);
			}

			$eCashflow = $this->createAllocatedCashflow(-self::AMOUNT);

			$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, [
				'paymentAmount' => self::AMOUNT,
				'paymentStatus' => \invoicing\Invoicing::PAID,
			]);
			$ePayment = $this->createPayment($eInvoicing);

			SuggestionLib::calculateForElement($this->eStructure, \invoicing\InvoicingLib::getById($eInvoicing['id']));

			$this->assertFalse($this->hasSuggestion($eCashflow, $eInvoicing, $ePayment), $action.' : un mouvement qui porte ses écritures ne se voit rien suggérer');

			\journal\OperationLib::unlinkCashflow(\bank\CashflowLib::getById($eCashflow['id']), $action);

			$this->assertEquals(\bank\Cashflow::WAITING, \bank\CashflowLib::getById($eCashflow['id'])['status'], $action.' : le mouvement est de nouveau en attente');
			$this->assertTrue($this->hasSuggestion($eCashflow, $eInvoicing, $ePayment), $action.' : le mouvement se voit suggérer le règlement de la facture arrivée entre-temps');

		}

	}

	/**
	 * Rapprocher une suggestion n'attend pas une suggestion sans rapport qu'un autre rapprochement tient sous
	 * verrou. L'invalidation des suggestions concurrentes filtrait par le document, qui n'a pas d'index : son
	 * UPDATE parcourait toute la table et en verrouillait chaque ligne, et deux rapprochements simultanés se
	 * bloquaient l'un l'autre (deadlock vu en production le 10/12 sur doReconciliate).
	 *
	 * Une seconde connexion valide une suggestion témoin, puis la garde sous verrou pendant le rapprochement.
	 */
	public function testReconciliateDoesNotWaitOnAnotherSuggestion(): void {

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN);
		$eCashflow = $this->createInvoicingCashflow($eInvoicing, 'VIR '.$eInvoicing['number']);

		SuggestionLib::calculateForCashflow($this->eStructure, $eCashflow, TRUE);

		$eSuggestion = Suggestion::model()
			->select(['id'])
			->whereCashflow($eCashflow)
			->whereInvoicing($eInvoicing)
			->get();

		$this->assertTrue($eSuggestion->notEmpty(), 'le débit se voit suggérer sa facture reçue');

		$mSuggestion = Suggestion::model();
		$table = '`'.$mSuggestion->getDatabase().'`.`'.$mSuggestion->getTable().'`';

		// Hors du Lib : la ligne témoin doit être validée par une autre connexion, qu'un Lib n'atteint pas, et
		// verrouillée par elle. Elle ne désigne ni le débit ni la facture du cas.
		$database = new \Database('preaccounting');
		$database->exec('SET SESSION innodb_lock_wait_timeout = 1');

		// Un processus tué avant le finally laisse son témoin, que son débit inexistant désigne
		$database->exec('DELETE FROM '.$table.' WHERE cashflow = '.self::WITNESS_CASHFLOW);
		$database->exec('INSERT INTO '.$table.' (`cashflow`, `status`, `reason`, `source`, `weight`, `createdAt`) VALUES ('.self::WITNESS_CASHFLOW.', '.$database->quote(Suggestion::WAITING).', 0, '.$database->quote(Suggestion::INVOICING).', 0, '.$database->quote(\Clock::datetime()).')');
		$witnessId = (int)$database->lastInsertId();

		$timeout = $mSuggestion->pdo()->query('SELECT @@SESSION.innodb_lock_wait_timeout')->fetchAll()[0][0];

		try {

			$database->beginTransaction();
			$database->query('SELECT id FROM '.$table.' WHERE id = '.$witnessId.' FOR UPDATE')->fetchAll();

			$mSuggestion->pdo()->exec('SET SESSION innodb_lock_wait_timeout = 1');

			$this->assertTrue(SuggestionLib::reconciliate($eSuggestion), 'le rapprochement passe sans attendre la suggestion témoin');
			$this->assertEquals(Suggestion::VALIDATED, SuggestionLib::getById($eSuggestion['id'])['status'], 'et la suggestion est rapprochée');

		} finally {

			$mSuggestion->pdo()->exec('SET SESSION innodb_lock_wait_timeout = '.(int)$timeout);

			$database->rollBack();
			$database->exec('DELETE FROM '.$table.' WHERE id = '.$witnessId);

		}

	}

	/**
	 * Valider la suggestion rapproche le plus petit des deux montants, du signe du mouvement. Pour un
	 * achat, min() comparait un débit négatif à un reste positif et rendait tout le débit : une facture
	 * de 123,47 € suggérée à un débit de 124,00 € se retrouvait rapprochée de 124 €, donc trop payée.
	 */
	public function testSuggestionReconciliatesTheSmallerAmount(): void {

		$this->assertEquals(123.47, \bank\ReconciliationLib::getReconciliatedAmount(124.0, 123.47), 'un crédit plus large que la vente ne rapproche que son reste');
		$this->assertEquals(-100.0, \bank\ReconciliationLib::getReconciliatedAmount(-100.0, 123.47), 'un débit plus court que l\'achat se rapproche en entier');
		$this->assertEquals(-123.47, \bank\ReconciliationLib::getReconciliatedAmount(-124.0, 123.47), 'un débit plus large que l\'achat ne rapproche que son reste');
		$this->assertEquals(-45.0, \bank\ReconciliationLib::getReconciliatedAmount(-50.0, -45.0), 'un débit plus large que l\'avoir remboursé ne rapproche que l\'avoir');

	}

	private function setAccountingType(string $accountingType): void {

		$eFinancialYear = $this->getFinancialYear();

		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update(['accountingType' => $accountingType]);

		$eFinancialYear['accountingType'] = $accountingType;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

}
?>
