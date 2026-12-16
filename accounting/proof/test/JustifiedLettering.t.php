<?php
namespace proof;

/**
 * Le paiement d'un achat passé à l'engagement est justifié par la facture de l'achat (lot 3 du
 * chantier pieces-justificatives, L3c, L3-15, planche 10 scène f3) :
 * - une opération bancaire dont l'écriture se lettre en entier avec un achat justifié est justifiée,
 *   n'est plus proposée à un autre justificatif, ne compte plus parmi les écritures sans pièce et passe
 *   la validation et la clôture (R-131) ;
 * - la liste des opérations bancaires lui montre le justificatif de l'achat ;
 * - une lettre partielle ne justifie rien, ni une lettre d'un exercice tenu en trésorerie ;
 * - le délettrage rend l'opération à justifier ;
 * - les recherches « Opérations à justifier » et « Opérations justifiées » partagent la population des
 *   débits qui appellent une pièce, et chacune de ses opérations est dans une seule des deux : le
 *   paiement lettré passe de la première à la seconde, « Justificatif perdu » aussi, « pas reçu » reste
 *   à justifier (R-60). Le cas vit ici pour le décor à l'engagement du paiement lettré.
 *
 * Les deux groupes d'écritures sont montés comme une saisie les laisse, l'achat au crédit du 401 du
 * tiers, le paiement au débit du même 401, et le lettrage passe par `LetteringLib`, comme la vue
 * du tiers le fait (L3-18).
 *
 * Lancement : dev/test package=proof file=JustifiedLettering
 */
class JustifiedLetteringTest extends ProofFixtureTest {

	const ACCOUNT_SUPPLIER = '401';

	const AMOUNT = 137.43;

	public function testLetteredPaymentIsJustified(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eProof, $hashPurchase, $hashPayment, $eCashflow] = $this->createPurchaseAndPayment(self::AMOUNT);

		$eProofOther = $this->createReadProof(self::AMOUNT);
		SuggestionLib::matchProof($eProofOther);

		$this->assertFalse($this->isJustified($eCashflow), 'avant le lettrage, le paiement est à justifier');
		$this->assertTrue($this->isMissingDocument($hashPayment), 'et ses écritures manquent de pièce à la clôture');
		$this->assertTrue(in_array($eCashflow['id'], $this->getProposed($eProofOther), TRUE), 'et il est proposé à un justificatif du même montant');

		$lettering = $this->letter($hashPurchase, $hashPayment);

		$this->assertTrue($lettering !== NULL and $lettering === mb_strtoupper($lettering), 'le paiement solde l\'achat, la lettre est complète');
		$this->assertTrue($this->isJustified($eCashflow), 'lettré avec l\'achat justifié, le paiement est justifié');
		$this->assertFalse($this->isWithoutProof($hashPayment), 'ses écritures ne sont plus sans pièce');
		$this->assertTrue($this->isJustifiedInList($hashPayment), 'et la liste des écritures le dit');
		$this->assertFalse($this->isMissingDocument($hashPayment), 'la clôture et la validation le tiennent aussi pour justifié (R-131)');

		SuggestionLib::matchProof($eProofOther);
		$this->assertFalse(in_array($eCashflow['id'], $this->getProposed($eProofOther), TRUE), 'il n\'est plus proposé à un autre justificatif');

		$this->assertEquals([$eProof['id']], $this->getLetteredProofs($eCashflow), 'la liste des opérations bancaires lui montre le justificatif de l\'achat (f3)');

	}

	public function testPartialLetteringJustifiesNothing(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[, $hashPurchase, $hashPayment, $eCashflow] = $this->createPurchaseAndPayment(self::AMOUNT, self::AMOUNT - 37.43);

		$lettering = $this->letter($hashPurchase, $hashPayment);

		$this->assertTrue($lettering !== NULL and $lettering === mb_strtolower($lettering), 'un paiement partiel pose une lettre partielle');
		$this->assertFalse($this->isJustified($eCashflow), 'une lettre partielle ne justifie pas le paiement');
		$this->assertEquals([], $this->getLetteredProofs($eCashflow), 'et la liste ne lui montre aucun justificatif');

	}

	public function testCashAccountingJustifiesNothing(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[, $hashPurchase, $hashPayment, $eCashflow] = $this->createPurchaseAndPayment(self::AMOUNT);

		$this->letter($hashPurchase, $hashPayment);
		$this->assertTrue($this->isJustified($eCashflow), 'à l\'engagement, le paiement lettré est justifié');

		// Comme l'import d'un FEC, qui pose ses lettres sur un exercice tenu en trésorerie
		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$this->assertFalse($this->isJustified($eCashflow), 'en trésorerie, la même lettre ne justifie rien');
		$this->assertEquals([], $this->getLetteredProofs($eCashflow), 'et la liste ne montre aucun justificatif');

	}

	public function testUnletteringGivesThePaymentBack(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[, $hashPurchase, $hashPayment, $eCashflow] = $this->createPurchaseAndPayment(self::AMOUNT);

		$lettering = $this->letter($hashPurchase, $hashPayment);
		$this->assertTrue($this->isJustified($eCashflow), 'lettré, le paiement est justifié');

		$cOperation = \journal\Operation::model()
			->select(['id', 'lettering'])
			->whereFinancialYear($this->getFinancialYear())
			->whereLettering($lettering)
			->getCollection();

		$this->assertTrue(\journal\LetteringLib::unletter($this->getFinancialYear(), $cOperation, $lettering), 'la lettre se retire');
		$this->assertFalse($this->isJustified($eCashflow), 'délettré, le paiement est de nouveau à justifier');

	}

	public function testDetachingFromALetteredPayment(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->checkDetaching('lettré', isLettered: TRUE);

	}

	public function testDetachingFromAnUnletteredPayment(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->checkDetaching('non lettré', isLettered: FALSE);

	}

	public function testToJustifyAndJustifiedSplitThePopulation(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eCashflowWithout = $this->createBankCashflow(\bank\Cashflow::DEBIT, -71.0, 'Débit du décor sans écriture');

		$eCashflowNotReceived = $this->createBankCashflow(\bank\Cashflow::DEBIT, -72.0, 'Débit du décor pas reçu');
		$this->assertTrue($this->markMissing($eCashflowNotReceived, \bank\Cashflow::NOT_RECEIVED)->ok(), 'l\'opération se marque « pas reçu »');

		$eCashflowLost = $this->createBankCashflow(\bank\Cashflow::DEBIT, -73.0, 'Débit du décor perdu');
		$this->assertTrue($this->markMissing($eCashflowLost, \bank\Cashflow::LOST)->ok(), 'l\'opération se marque « perdu »');

		$eCashflowNotRequired = $this->createBankCashflow(\bank\Cashflow::DEBIT, -74.0, 'Débit du décor sans justificatif requis');
		$this->assertTrue($this->markCashflow($eCashflowNotRequired, \bank\Cashflow::NOT_REQUIRED)->ok(), 'l\'opération se marque « sans justificatif requis »');

		$eCashflowProof = $this->createBankCashflow(\bank\Cashflow::DEBIT, -75.0, 'Débit du décor justifié');
		$this->assertTrue($this->attachCashflow($this->depositOk(), $eCashflowProof)->ok(), 'le justificatif se rattache');

		// Le paiement porte une charge, sans quoi son écriture ne toucherait que le 401 et n'appellerait pas de pièce (R-86)
		[, $hashPurchase, $hashPayment, $eCashflowLettered] = $this->createPurchaseAndPayment(self::AMOUNT, withCharge: TRUE);

		$eCashflowSupplier = $this->createBankCashflow(\bank\Cashflow::DEBIT, -77.0, 'Paiement du décor au seul 401');
		$this->linkCashflow($eCashflowSupplier, $this->createOperationGroup(77.0, 'Paiement du décor au seul 401', lines: [
			[self::ACCOUNT_SUPPLIER, \journal\Operation::DEBIT],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT],
		]));

		$eCashflowCredit = $this->createBankCashflow(\bank\Cashflow::CREDIT, 76.0, 'Crédit du décor');

		$cashflows = [
			'sans écriture' => $eCashflowWithout,
			'pas reçu' => $eCashflowNotReceived,
			'perdu' => $eCashflowLost,
			'sans justificatif requis' => $eCashflowNotRequired,
			'justificatif' => $eCashflowProof,
			'paiement lettré' => $eCashflowLettered,
			'paiement du seul 401' => $eCashflowSupplier,
			'crédit' => $eCashflowCredit,
		];

		$this->assertEquals([
			'sans écriture' => 'todo',
			'pas reçu' => 'todo',
			'perdu' => 'done',
			'sans justificatif requis' => 'done',
			'justificatif' => 'done',
			'paiement lettré' => 'todo',
			'paiement du seul 401' => NULL,
			'crédit' => NULL,
		], $this->getSearches($cashflows), 'avant le lettrage, chaque débit qui appelle une pièce est dans une seule des deux recherches, et les autres dans aucune');

		$this->letter($hashPurchase, $hashPayment);

		$this->assertEquals('done', $this->getSearches($cashflows)['paiement lettré'], 'lettré avec l\'achat justifié, le paiement passe dans « Opérations justifiées » (L3-15)');

	}

	/**
	 * Le panneau d'annulation d'un rattachement annonce une opération de nouveau à justifier : il le dit
	 * comme la liste des opérations à justifier le verra une fois le justificatif détaché.
	 */
	private function checkDetaching(string $name, bool $isLettered): void {

		// Le paiement porte une charge, sans quoi il n'appellerait pas de pièce (R-86)
		[, $hashPurchase, $hashPayment, $eCashflow] = $this->createPurchaseAndPayment(self::AMOUNT, withCharge: TRUE);

		$this->assertTrue($this->attachCashflow($this->createReadProof(self::AMOUNT), $eCashflow)->ok(), $name.' : contrôle du décor, un justificatif se rapproche du paiement');

		if($isLettered) {
			$this->letter($hashPurchase, $hashPayment);
		}

		$eProofCashflow = CashflowLib::getByCashflow($eCashflow)->first();
		$remainsJustified = CashflowLib::remainsJustified($eProofCashflow);

		CashflowLib::delete($eProofCashflow);

		$this->assertEquals($isLettered, $remainsJustified, $name.' : le panneau annonce ce que le lettrage avec l\'achat justifié laisse');
		$this->assertEquals($remainsJustified, $this->isJustified($eCashflow), $name.' : une fois détaché, le paiement est justifié comme le panneau l\'annonçait');

	}

	/**
	 * La recherche qui retient chaque opération, `todo` ou `done`, ou `NULL` hors de leur population.
	 *
	 * @param array<string, \bank\Cashflow> $cashflows
	 * @return array<string, ?string>
	 */
	private function getSearches(array $cashflows): array {

		$ids = array_map(fn(\bank\Cashflow $eCashflow) => $eCashflow['id'], $cashflows);

		$todo = CashflowLib::applyToJustify(new \bank\CashflowModel())
			->whereId('IN', $ids)
			->getColumn('id');

		$done = CashflowLib::applyJustified(new \bank\CashflowModel())
			->whereId('IN', $ids)
			->getColumn('id');

		$searches = [];

		foreach($ids as $name => $id) {

			$isToJustify = in_array($id, $todo);
			$isJustified = in_array($id, $done);

			$this->assertFalse($isToJustify and $isJustified, $name.' : jamais dans les deux recherches');

			if($isToJustify) {
				$searches[$name] = 'todo';
			} else if($isJustified) {
				$searches[$name] = 'done';
			} else {
				$searches[$name] = NULL;
			}

		}

		return $searches;

	}

	private function requireDecor(): bool {

		if($this->requireAccount(self::ACCOUNT_SUPPLIER) === FALSE) {
			return FALSE;
		}

		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);

		return $this->assertTrue($this->getFinancialYear()->isAccrualEnabled(), 'la porte de l\'engagement est ouverte sur l\'exercice du décor');

	}

	/**
	 * L'achat justifié, charge au débit et 401 du tiers au crédit, et son paiement, 401 du tiers au
	 * débit et banque au crédit, issu d'une opération bancaire ; avec `$withCharge`, le paiement porte
	 * aussi une charge réglée par la même opération, comme des frais bancaires.
	 *
	 * @return array{Proof, string, string, \bank\Cashflow, \thirdParty\ThirdParty}
	 */
	private function createPurchaseAndPayment(float $amount, ?float $paid = NULL, bool $withCharge = FALSE): array {

		$paid ??= $amount;

		$eThirdParty = $this->createThirdPartyByName('Fournisseur du lettrage');

		$hashPurchase = $this->createOperationGroup($amount, 'Achat lettré du décor', lines: [
			[self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT],
			[self::ACCOUNT_SUPPLIER, \journal\Operation::CREDIT],
		], eThirdParty: $eThirdParty);

		$linesPayment = [
			[self::ACCOUNT_SUPPLIER, \journal\Operation::DEBIT],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT],
		];

		if($withCharge) {
			$linesPayment[] = [self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT];
			$linesPayment[] = [\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT];
		}

		$hashPayment = $this->createOperationGroup($paid, 'Paiement lettré du décor', lines: $linesPayment, eThirdParty: $eThirdParty);

		$eProof = $this->createReadProof($amount);
		$this->assertTrue($this->attachOperation($eProof, $hashPurchase)->ok(), 'le justificatif se rattache à l\'achat');

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -1 * $paid, 'Paiement du fournisseur du lettrage');
		$this->linkCashflow($eCashflow, $hashPayment);

		return [$eProof, $hashPurchase, $hashPayment, $eCashflow, $eThirdParty];

	}

	/** Un justificatif lu au montant donné, daté du jour comme l'opération bancaire du décor. */
	private function createReadProof(float $amount): Proof {

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['date'] = \Clock::date();
		$eProof['amount'] = $amount;
		$eProof['currency'] = 'EUR';

		ProofLib::update($eProof, ['reading', 'date', 'amount', 'currency']);

		return $this->reload($eProof);

	}

	/** Le geste de la vue du tiers : les deux lignes de 401, lues comme elle les lit, puis le lettrage. */
	private function letter(string $hashPurchase, string $hashPayment): ?string {

		$cOperation = \journal\Operation::model()
			->select(['id', 'accountLabel', 'date', 'amount', 'type', 'lettering'])
			->whereHash('IN', [$hashPurchase, $hashPayment])
			->whereAccountLabel(\account\AccountLabelLib::pad(self::ACCOUNT_SUPPLIER))
			->getCollection();

		$lettering = \journal\LetteringLib::letter($this->getFinancialYear(), $cOperation, $cOperation->getIds());

		if($lettering === NULL) {
			return NULL;
		}

		return \journal\Operation::model()
			->whereHash($hashPayment)
			->whereLettering('!=', NULL)
			->getValue('lettering');

	}

	private function isJustified(\bank\Cashflow $eCashflow): bool {

		return \bank\Cashflow::model()
			->whereId($eCashflow)
			->where(CashflowLib::getJustifiedSql('m1.id', 's'))
			->exists();

	}

	private function isWithoutProof(string $hash): bool {

		return OperationLib::applyWithoutProof(\journal\Operation::model())
			->whereHash($hash)
			->exists();

	}

	private function isMissingDocument(string $hash): bool {

		return \journal\Operation::model()
			->whereHash($hash)
			->where(\journal\OperationLib::getMissingDocumentSql($this->eStructure))
			->exists();

	}

	private function isJustifiedInList(string $hash): bool {

		$cOperation = \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereHash($hash)
			->getCollection();

		OperationLib::fillOperations($cOperation);

		foreach($cOperation as $eOperation) {
			if($eOperation['isJustified'] === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	/** @return int[] */
	private function getProposed(Proof $eProof): array {

		$ids = [];

		foreach(SuggestionLib::getByProof($eProof) as $eSuggestion) {
			if($eSuggestion['status'] === Suggestion::PROPOSED and $eSuggestion['source'] === Suggestion::CASHFLOW) {
				$ids[] = $eSuggestion['cashflow']['id'];
			}
		}

		return $ids;

	}

	/** @return int[] */
	private function getLetteredProofs(\bank\Cashflow $eCashflow): array {

		$cCashflow = new \Collection([$eCashflow['id'] => $eCashflow]);

		CashflowLib::fillCashflows($cCashflow);

		return $cCashflow->first()['cProofOperationLettered']->getColumnCollection('proof')->getIds();

	}

}
?>
