<?php
namespace proof;

/**
 * La note des listes à la main de la fiche (NC-1 à NC-5) : sans recherche, une liste ne garde que les
 * lignes que `SuggestionLib::getCriteria()` note au moins `CandidateLib::CONFIDENCE_MIN` et qui concordent
 * par le montant ou la référence, la plus sûre en tête puis la plus proche en date, et seulement dans la fenêtre de dates du justificatif
 * (`SuggestionLib::getWindow()`). La recherche trouve tout, sans seuil ni fenêtre, et note ce qu'elle
 * trouve pour que la pastille ait partout la même forme.
 *
 * Le seuil, l'ordre et la liste élargie se lisent sur des éléments composés à la main, comme
 * `ProposalConfidence.t.php` : ils ne dépendent que de ce que la liste a déjà chargé. La fenêtre et la
 * recherche se lisent sur le décor, une cible de chaque sorte.
 *
 * Lancement : dev/test package=proof file=CandidateConfidence
 */
class CandidateConfidenceTest extends ProofFixtureTest {

	const AMOUNT = 84.20;
	const NUMBER = 'FA-2026-0118';
	const THIRD_PARTY = 11;
	const DATE = '2026-10-15 10:00:00';
	const DATE_PROOF = '2026-10-01';

	public function testTheThresholdKeepsTheAmountWithinADay(): void {

		$cCashflow = $this->getCashflows([
			1 => ['2026-10-01', -self::AMOUNT],
			2 => ['2026-10-02', -self::AMOUNT],
			3 => ['2026-10-03', -self::AMOUNT],
			4 => ['2026-10-01', -12.0],
		]);

		CandidateLib::fillConfidence($this->getProof(), $cCashflow, Suggestion::CASHFLOW);

		$this->assertEquals([3, 3, 2, 2], array_values($cCashflow->makeArray(fn(\bank\Cashflow $eCashflow) => $eCashflow['eSuggestion']['confidence'])), 'la note est celle des propositions (`getCriteria()`)');
		$this->assertEquals([1, 2], CandidateLib::filterConfidence($cCashflow)->getKeys(), 'le montant à un jour près passe le seuil, ni deux jours après ni la date seule');

	}

	public function testTheSurestComesFirst(): void {

		$cCashflow = $this->getCashflows([
			1 => ['2026-10-02', -self::AMOUNT],
			2 => ['2026-10-01', -self::AMOUNT],
			3 => ['2026-10-02', -self::AMOUNT],
			4 => ['2026-10-02', -self::AMOUNT, new \thirdParty\ThirdParty(['id' => self::THIRD_PARTY])],
		]);

		CandidateLib::fillConfidence($this->getProof(), $cCashflow, Suggestion::CASHFLOW);

		$this->assertEquals([4, 2, 1, 3], CandidateLib::filterConfidence($cCashflow)->getKeys(), 'la note la plus haute, puis la date la plus proche, et à écart égal l\'ordre de la requête');

	}

	public function testEachTargetIsRated(): void {

		$eProof = $this->getProof();

		$cCash = new \Collection([
			1 => new \cash\Cash(['date' => '2026-10-01', 'amountIncludingVat' => self::AMOUNT, 'uncovered' => NULL, 'description' => 'Achat au comptoir', 'untreated' => TRUE]),
			2 => new \cash\Cash(['date' => '2026-10-01', 'amountIncludingVat' => 12.0, 'uncovered' => NULL, 'description' => 'Achat au comptoir', 'untreated' => TRUE]),
		]);

		CandidateLib::fillConfidence($eProof, $cCash, Suggestion::CASH);

		$this->assertEquals([1], CandidateLib::filterConfidence($cCash)->getKeys(), 'une ligne de caisse se note comme une opération');

		$cOperation = new \Collection([
			'a' => new \journal\Operation(['date' => '2026-10-01', 'description' => 'Achat fournisseur', 'amount' => self::AMOUNT, 'thirdPartyId' => NULL, 'untreated' => TRUE]),
			'b' => new \journal\Operation(['date' => '2026-10-01', 'description' => 'Achat fournisseur', 'amount' => 12.0, 'thirdPartyId' => NULL, 'untreated' => TRUE]),
		]);

		CandidateLib::fillConfidence($eProof, $cOperation, Suggestion::OPERATION);

		$this->assertEquals(['a'], CandidateLib::filterConfidence($cOperation)->getKeys(), 'un groupe d\'écritures aussi');

	}

	/**
	 * Un achat par carte et un autre achat par carte le même jour : la date proche et le moyen notent 3
	 * sans rien dire du justificatif. Un autre paiement au même fournisseur dans la fenêtre non plus : le
	 * tiers note sans désigner. Le montant ou la référence doit concorder.
	 */
	public function testOnlyTheAmountOrTheReferenceKeepALine(): void {

		$eProof = $this->getProof();
		$eProof['paymentMethod'] = Proof::CARD;
		$eProof['number'] = self::NUMBER;

		$cCashflow = $this->getCashflows([
			1 => ['2026-10-01', -5.99],
			2 => ['2026-10-01', -self::AMOUNT],
			3 => ['2026-10-01', -5.99, new \thirdParty\ThirdParty(['id' => self::THIRD_PARTY])],
			4 => ['2026-10-01', -5.99],
		]);

		$cCashflow[4]['memo'] = 'CB '.self::NUMBER;

		foreach($cCashflow as $eCashflow) {
			$eCashflow['suggestedMethod'] = new \payment\Method(['fqn' => \payment\MethodLib::CARD]);
		}

		CandidateLib::fillConfidence($eProof, $cCashflow, Suggestion::CASHFLOW);

		$this->assertTrue($cCashflow[1]['eSuggestion']['confidence'] >= CandidateLib::CONFIDENCE_MIN, 'contrôle du décor : la date proche et la carte suffisent au seuil');
		$this->assertTrue($cCashflow[3]['eSuggestion']['reason']->value(\preaccounting\Suggestion::THIRD_PARTY), 'contrôle du décor : l\'opération 3 concorde par le tiers deviné par la banque');
		$this->assertEquals([2, 4], CandidateLib::filterConfidence($cCashflow)->getKeys(), 'montant faux, date et moyen justes : l\'opération sort, même avec le bon tiers ; le bon montant ou la référence la gardent');

		$eRegister = new \cash\Register(['paymentMethod' => new \payment\Method(['fqn' => \payment\MethodLib::CARD])]);

		$cCash = new \Collection([
			1 => new \cash\Cash(['date' => '2026-10-01', 'amountIncludingVat' => 5.99, 'uncovered' => NULL, 'register' => $eRegister, 'description' => 'Achat au comptoir', 'untreated' => TRUE]),
			2 => new \cash\Cash(['date' => '2026-10-01', 'amountIncludingVat' => 5.99, 'uncovered' => NULL, 'register' => $eRegister, 'description' => 'Achat '.self::NUMBER, 'untreated' => TRUE]),
		]);

		CandidateLib::fillConfidence($eProof, $cCash, Suggestion::CASH);

		$this->assertTrue($cCash[1]['eSuggestion']['confidence'] >= CandidateLib::CONFIDENCE_MIN, 'contrôle du décor : la ligne d\'un cahier par carte passe aussi le seuil');
		$this->assertEquals([2], CandidateLib::filterConfidence($cCash)->getKeys(), 'en caisse de même, et la référence dans la description la garde');

		$cOperation = new \Collection([
			'a' => new \journal\Operation(['date' => '2026-10-01', 'description' => 'Achat fournisseur', 'amount' => 5.99, 'thirdPartyId' => self::THIRD_PARTY, 'untreated' => TRUE]),
			'b' => new \journal\Operation(['date' => '2026-10-01', 'description' => 'Achat fournisseur', 'amount' => self::AMOUNT, 'thirdPartyId' => NULL, 'untreated' => TRUE]),
		]);

		CandidateLib::fillConfidence($eProof, $cOperation, Suggestion::OPERATION);

		$this->assertTrue($cOperation['a']['eSuggestion']['confidence'] >= CandidateLib::CONFIDENCE_MIN, 'contrôle du décor : la date proche et le tiers suffisent au seuil d\'un groupe d\'écritures');
		$this->assertEquals(['b'], CandidateLib::filterConfidence($cOperation)->getKeys(), 'un groupe du même tiers au mauvais montant sort, celui du bon montant reste');

	}

	public function testTheExpandedListShowsWhatIsTreated(): void {

		$cCashflow = $this->getCashflows([
			1 => ['2026-10-01', -self::AMOUNT],
			2 => ['2026-10-01', -self::AMOUNT, new \thirdParty\ThirdParty(), FALSE],
			3 => ['2026-10-01', -12.0, new \thirdParty\ThirdParty(), FALSE],
		]);

		CandidateLib::fillConfidence($this->getProof(), $cCashflow, Suggestion::CASHFLOW);

		$cCashflow = CandidateLib::filterConfidence($cCashflow);

		$this->assertTrue(CandidateLib::hasHidden($cCashflow), 'une ligne traitée passe le seuil, le bouton paraît');
		$this->assertEquals([1], CandidateLib::filterUntreated($cCashflow, FALSE)->getKeys(), 'par défaut, ce qui reste à traiter');
		$this->assertEquals([1, 2], CandidateLib::filterUntreated($cCashflow, TRUE)->getKeys(), 'élargie, aussi ce qui est traité, et toujours sous le seuil rien');

		$cCashflow->offsetUnset(2);

		$this->assertFalse(CandidateLib::hasHidden($cCashflow), 'une ligne traitée sous le seuil ne fait pas paraître le bouton');

	}

	public function testTheListIsCutAfterTheFilter(): void {

		$targets = [];

		for($id = 1; $id <= ProofSetting::CANDIDATES; $id++) {
			$targets[$id] = ['2026-10-01', -self::AMOUNT, new \thirdParty\ThirdParty(), FALSE];
		}

		$targets[ProofSetting::CANDIDATES + 1] = ['2026-10-01', -self::AMOUNT];

		$cCashflow = $this->getCashflows($targets);

		CandidateLib::fillConfidence($this->getProof(), $cCashflow, Suggestion::CASHFLOW);

		$cCashflow = CandidateLib::filterConfidence($cCashflow);

		$this->assertEquals([ProofSetting::CANDIDATES + 1], CandidateLib::filterUntreated($cCashflow, FALSE)->getKeys(), 'la ligne à traiter reste, derrière autant de lignes traitées que la liste en montre');
		$this->assertEquals(ProofSetting::CANDIDATES, CandidateLib::filterUntreated($cCashflow, TRUE)->count(), 'élargie, la liste reste bornée');

	}

	public function testAProofWithoutDateOrSignIsNotRated(): void {

		$eProof = $this->getProof();

		$this->assertTrue(CandidateLib::isRatable($eProof), 'témoin : daté, avec un montant et un sens, le justificatif se note');

		foreach([
			'date' => [NULL, 'sans date'],
			'amount' => [0.0, 'avec un montant nul, qui ne dit aucun sens'],
			'reading' => [Proof::READING, 'en cours de lecture, sans montant saisi'],
		] as $property => [$value, $label]) {

			$eProofUnrated = clone $eProof;
			$eProofUnrated[$property] = $value;

			$cCashflow = $this->getCashflows([1 => ['2026-10-01', -self::AMOUNT]]);

			CandidateLib::fillConfidence($eProofUnrated, $cCashflow, Suggestion::CASHFLOW);

			$this->assertFalse(CandidateLib::isRatable($eProofUnrated), $label.', rien ne se compare');
			$this->assertTrue($cCashflow[1]['eSuggestion']->empty(), $label.', la ligne n\'a pas de note');
			$this->assertTrue(CandidateLib::filterConfidence($cCashflow)->empty(), $label.', la liste est vide');

		}

		$this->connectAs(\structure\Role::FULL);

		$eProofDeposited = $this->depositOk();

		$this->assertTrue(CashflowLib::getCandidates($eProofDeposited, ProofLib::getSearch(''))->empty(), 'déposé sans valeurs, aucune opération bancaire');
		$this->assertTrue(CashLib::getCandidates($eProofDeposited, ProofLib::getSearch(''))->empty(), 'aucune ligne de caisse');
		$this->assertTrue(OperationLib::getCandidates($eProofDeposited, ProofLib::getSearch(''))->empty(), 'aucune écriture');

	}

	/**
	 * Hors de la fenêtre, le tiers, la référence et le montant suffiraient au seuil : seule la fenêtre
	 * écarte la cible. Une ligne de caisse n'a pas de tiers et ne monte pas à 3 sans la date, la fenêtre
	 * n'y écarte donc rien que le seuil ne retirerait.
	 */
	public function testTheWindowBoundsTheList(): void {

		$this->setClock(self::DATE);
		$this->connectAs(\structure\Role::FULL);

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdPartyByName('Quenouille Notée '.random_int(1000, 9999));

		// Avant la fenêtre, et vingt jours après, dans la fenêtre (trente jours). L'opération bancaire au montant
		// exact et au tiers du justificatif a la fenêtre du tiers (`SuggestionLib::DAYS_THIRD_PARTY`) : elle
		// tombe trente et un jours avant, le groupe d'écritures huit jours avant
		$eCashflowBefore = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'PRLV '.self::NUMBER.' avant', '2026-08-31');
		$eCashflowInside = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'PRLV '.self::NUMBER.' dedans', '2026-10-21');

		foreach([$eCashflowBefore, $eCashflowInside] as $eCashflow) {
			$eCashflow['suggestedThirdParty'] = $eThirdParty;
			\bank\CashflowLib::update($eCashflow, ['suggestedThirdParty']);
		}

		$hashBefore = $this->createOperationGroup($amount, 'Facture '.self::NUMBER.' avant', '2026-09-23', eThirdParty: $eThirdParty);
		$hashInside = $this->createOperationGroup($amount, 'Facture '.self::NUMBER.' dedans', '2026-10-21', eThirdParty: $eThirdParty);

		$eProof = $this->writeProof($this->depositOk(), $amount, $eThirdParty);

		$cCashflow = CashflowLib::getCandidates($eProof, ProofLib::getSearch(''));

		$this->assertTrue($cCashflow->offsetExists($eCashflowInside['id']), 'contrôle du décor : sans la date, l\'opération du tiers et de la référence passe le seuil');
		$this->assertFalse($cCashflow->offsetExists($eCashflowBefore['id']), 'hors de la fenêtre, elle sort de la liste');

		$cOperation = OperationLib::getCandidates($eProof, ProofLib::getSearch(''));

		$this->assertTrue($cOperation->offsetExists($hashInside), 'contrôle du décor : le groupe du tiers et de la référence passe le seuil');
		$this->assertFalse($cOperation->offsetExists($hashBefore), 'hors de la fenêtre, il sort de la liste');

		$this->assertTrue(CashflowLib::getCandidates($eProof, ProofLib::getSearch(self::NUMBER.' avant'))->offsetExists($eCashflowBefore['id']), 'la recherche n\'a pas de fenêtre');
		$this->assertTrue(OperationLib::getCandidates($eProof, ProofLib::getSearch(self::NUMBER.' avant'))->offsetExists($hashBefore), 'pour les écritures non plus');

	}

	public function testTheSearchHasNoThreshold(): void {

		$this->setClock(self::DATE);
		$this->connectAs(\structure\Role::FULL);

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -12.0, 'Achat sans ressemblance', '2026-10-01');

		$eRegister = $this->createRegisterOpen(100.0);
		$eCash = $this->createCashForProof($eRegister, \cash\Cash::BUY_MANUAL, 12.0, 'Achat sans ressemblance');

		$hash = $this->createOperationGroup(12.0, 'Achat sans ressemblance', '2026-10-01');

		$eProof = $this->writeProof($this->depositOk(), $amount);

		$this->assertFalse(CashflowLib::getCandidates($eProof, ProofLib::getSearch(''))->offsetExists($eCashflow['id']), 'contrôle du décor : sans recherche, l\'opération est sous le seuil');

		$cCashflow = CashflowLib::getCandidates($eProof, ProofLib::getSearch('sans ressemblance'));

		$this->assertTrue($cCashflow->offsetExists($eCashflow['id']), 'la recherche la trouve');
		$this->assertEquals(2, $cCashflow[$eCashflow['id']]['eSuggestion']['confidence'], 'avec sa note, la date sans le montant');

		$cCash = CashLib::getCandidates($eProof, ProofLib::getSearch('sans ressemblance'));

		$this->assertTrue($cCash->offsetExists($eCash['id']), 'la ligne de caisse aussi, hors de la fenêtre');
		$this->assertTrue($cCash[$eCash['id']]['eSuggestion']->notEmpty(), 'et notée');

		$cOperation = OperationLib::getCandidates($eProof, ProofLib::getSearch('sans ressemblance'));

		$this->assertTrue($cOperation->offsetExists($hash), 'le groupe d\'écritures aussi');
		$this->assertTrue($cOperation[$hash]['eSuggestion']->notEmpty(), 'et noté');

	}

	/**
	 * Les opérations du cas, dans l'ordre que la requête leur donnerait, chacune `[date, montant, tiers,
	 * à traiter]`. `uncovered` reste vide : le reste d'une opération est éprouvé par
	 * `ProposalConfidence.t.php`.
	 */
	private function getCashflows(array $targets): \Collection {

		$cCashflow = new \Collection();

		foreach($targets as $id => $target) {

			[$date, $amount] = $target;

			$cCashflow[$id] = new \bank\Cashflow([
				'id' => $id,
				'date' => $date,
				'amount' => $amount,
				'uncovered' => NULL,
				'memo' => 'PRLV FOURNISSEUR',
				'name' => NULL,
				'suggestedThirdParty' => $target[2] ?? new \thirdParty\ThirdParty(),
				'untreated' => $target[3] ?? TRUE,
			]);

		}

		return $cCashflow;

	}

	/** Un achat sans référence lue, pour que la note ne tienne qu'au montant, à la date et au tiers. */
	private function getProof(): Proof {

		return new Proof([
			'reading' => Proof::READ,
			'edited' => new \Set(),
			'direction' => Proof::IN,
			'nature' => NULL,
			'amount' => self::AMOUNT,
			'amountDueForPayment' => NULL,
			'installments' => NULL,
			'date' => self::DATE_PROOF,
			'dueDate' => NULL,
			'number' => NULL,
			'thirdParty' => new \thirdParty\ThirdParty(['id' => self::THIRD_PARTY]),
			'thirdPartyName' => NULL,
			'paymentMethod' => NULL,
		]);

	}

	/** Un achat lu, au numéro `NUMBER` : la référence compte dans le libellé des cibles qui le portent. */
	private function writeProof(Proof $eProof, float $amount, \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty()): Proof {

		$eProof['reading'] = Proof::READ;
		$eProof['direction'] = Proof::IN;
		$eProof['amount'] = $amount;
		$eProof['currency'] = 'EUR';
		$eProof['date'] = self::DATE_PROOF;
		$eProof['number'] = self::NUMBER;
		$eProof['thirdParty'] = $eThirdParty;

		// Sans build() : il vérifierait chaque valeur comme « Compléter » la saisit, ce que `Complete.t.php` éprouve ; le cas veut une lecture faite, avec son tiers et son numéro.
		ProofLib::update($eProof, ['reading', 'direction', 'amount', 'currency', 'date', 'number', 'thirdParty']);

		return $this->reload($eProof);

	}

	/** Un montant que rien d'autre ne porte dans la structure du décor. */
	private function getAmount(): float {

		do {
			$amount = random_int(100000, 999999) / 100;
		} while(\bank\Cashflow::model()->whereAmount(-$amount)->exists());

		return $amount;

	}

}
?>
