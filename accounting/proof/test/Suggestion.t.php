<?php
namespace proof;

/**
 * Les opérations bancaires et les lignes de caisse proposées pour un justificatif lu (`SuggestionLib`,
 * lot 2 L2c, R-13 à R-16) : le montant au centime, la fenêtre de dates, le sens d'un avoir, le tiers qui
 * départage, le rejet qui tient, la purge au rattachement, le retour au détachement, les propositions
 * uniques, le reste d'une opération couverte en partie et la recomparaison par la tâche `proof.match`.
 *
 * La lecture n'est pas simulée : ses valeurs s'écrivent par `ProofLib::update()`, le chemin
 * d'une lecture comme d'une correction à la main. Les montants sont tirés au hasard parmi ceux qu'aucune
 * opération ni aucune ligne de caisse de la structure du décor ne porte, pour qu'aucune de ses vraies
 * lignes ne soit proposée à la place de celles du test. Tout vit dans la transaction du test.
 *
 * Lancement : dev/test package=proof file=Suggestion
 */
class SuggestionTest extends ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';
	const DATE_PROOF = '2026-10-01';

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);

	}

	public function testTheAmountMatchesToTheCent(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat au centime', '2026-10-03');
		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount + 0.01, 'Achat à un centime près', '2026-10-03');

		$eProof = $this->readProof($amount);

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'le débit du montant exact est proposé, celui qui diffère d\'un centime ne l\'est pas');

	}

	public function testTheDateWindow(): void {

		$this->assertWindowEnds('2026-09-24', '2026-09-23', 'la fenêtre commence sept jours avant la date du justificatif, borne comprise');
		$this->assertWindowEnds('2026-10-31', '2026-11-01', 'elle finit trente jours après pour une nature inconnue (R-13b)');
		$this->assertWindowEnds('2026-10-31', '2026-11-01', 'comme pour une facture', nature: Proof::INVOICE);
		$this->assertWindowEnds('2026-10-31', '2026-11-01', 'et pour un avoir', nature: Proof::CREDIT_NOTE, sign: -1);
		$this->assertWindowEnds('2026-10-11', '2026-10-12', 'dix jours après pour un ticket, payé au passage en caisse (R-13a)', nature: Proof::RECEIPT);
		$this->assertWindowEnds('2026-10-11', '2026-10-12', 'comme pour un retrait d\'espèces, fait au guichet', nature: Proof::CASH_WITHDRAWAL);

	}

	public function testTheDueDateExtendsTheWindow(): void {

		$this->assertWindowEnds('2026-11-17', '2026-11-18', 'une échéance au 10/11 porte la fin à sept jours après elle', nature: Proof::INVOICE, dueDate: '2026-11-10');
		$this->assertWindowEnds('2026-11-17', '2026-11-18', 'une nature inconnue suit son échéance comme une facture', dueDate: '2026-11-10');
		$this->assertWindowEnds('2026-10-31', '2026-11-01', 'une échéance qui tombe avant les trente jours ne raccourcit rien', nature: Proof::INVOICE, dueDate: '2026-10-10');
		$this->assertWindowEnds('2026-10-11', '2026-10-12', 'un ticket ignore son échéance', nature: Proof::RECEIPT, dueDate: '2026-11-10');
		$this->assertWindowEnds('2027-01-06', '2027-01-07', 'une échéance quatre-vingt-dix jours après la date est retenue (R-13f)', nature: Proof::INVOICE, dueDate: '2026-12-30');
		$this->assertWindowEnds('2026-10-31', '2026-11-01', 'à quatre-vingt-onze jours, elle est tenue pour mal lue', nature: Proof::INVOICE, dueDate: '2026-12-31');
		$this->assertWindowEnds('2026-10-31', '2026-11-01', 'une échéance antérieure à la date est ignorée', nature: Proof::INVOICE, dueDate: '2026-09-15');
		$this->assertWindowEnds('2026-10-31', '2027-10-08', 'une année mal lue n\'ouvre pas une fenêtre d\'un an', nature: Proof::INVOICE, dueDate: '2027-10-01');

	}

	public function testAnEnteredDueDateEscapesTheBound(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Règlement à l\'échéance', '2027-02-05');

		$eProof = $this->readProof($amount, nature: Proof::INVOICE, dueDate: '2027-01-29');
		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASHFLOW), 'une échéance lue cent vingt jours après la date est tenue pour mal lue (R-13f)');

		$eProof['edited']->value(Proof::DUE_DATE, TRUE);
		ProofLib::update($eProof, ['edited']);

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'la même échéance saisie à la main est retenue, sa fenêtre court jusqu\'à sept jours après elle');

	}

	/**
	 * Une facture du 01/09 à échéance au 30/09, payée le 30/09 : l'échéance du jour rend les deux points
	 * de la date (R-13e), la même lecture sans nature aussi.
	 */
	public function testTheDueDateGivesTheDatePoints(): void {

		foreach([Proof::INVOICE, NULL] as $nature) {

			$amount = $this->getAmount();

			$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Règlement à l\'échéance', '2026-09-30');

			$eProof = $this->readProof($amount, date: '2026-09-01', nature: $nature, dueDate: '2026-09-30');

			SuggestionLib::fillProofs(new \Collection([$eProof['id'] => $eProof]));

			$eSuggestion = $eProof['cSuggestion']->first();

			$this->assertTrue($eSuggestion['reason']->value(\preaccounting\Suggestion::DATE), 'la date compte à l\'échéance, nature '.($nature ?? 'inconnue'));
			$this->assertTrue($eSuggestion['dateClose'], 'et à un jour près, nature '.($nature ?? 'inconnue'));

		}

	}

	/**
	 * Une fenêtre resserrée retire au recalcul les propositions en attente qu'elle n'admet plus, et ne
	 * touche ni un rejet ni un rattachement (R-13d). `countProposedOutOfWindow()` compte ce que la
	 * reprise du parc doit recalculer, et pas un justificatif rangé, que la tâche ne recalcule pas.
	 */
	public function testANarrowerWindowWithdrawsOnlyThePending(): void {

		$amountProposed = $this->getAmount();
		$amountRejected = $this->getAmount();
		$amountAttached = $this->getAmount();
		$amountFiled = $this->getAmount();

		$eCashflowProposed = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountProposed, 'Achat proposé', '2026-10-25');
		$eCashflowRejected = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountRejected, 'Achat rejeté', '2026-10-25');
		$eCashflowAttached = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountAttached, 'Achat rattaché', '2026-10-25');
		$eCashflowFiled = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountFiled, 'Achat rangé', '2026-10-25');

		$eProofProposed = $this->readProof($amountProposed, nature: Proof::INVOICE);
		$eProofRejected = $this->readProof($amountRejected, nature: Proof::INVOICE);
		$eProofAttached = $this->readProof($amountAttached, nature: Proof::INVOICE);
		$eProofFiled = $this->readProof($amountFiled, nature: Proof::INVOICE);

		$this->assertEquals([$eCashflowProposed['id']], $this->getProposed($eProofProposed, Suggestion::CASHFLOW), 'contrôle du décor : vingt-quatre jours après, la facture se voit proposer l\'opération');

		SuggestionLib::reject(SuggestionLib::getByProof($eProofRejected)->first());
		$this->assertTrue($this->attachCashflow($eProofAttached, $eCashflowAttached)->ok(), 'contrôle du décor : le rattachement passe');

		$eProofFiled['folder'] = Proof::INSURANCE;
		ProofLib::update($eProofFiled, ['folder']); // Sans build() : le rangement a ses propres tests (Folder), seul l'état compte ici.

		$this->assertEquals([$eCashflowFiled['id']], $this->getProposed($eProofFiled, Suggestion::CASHFLOW), 'contrôle du décor : rangé, le justificatif garde sa proposition');

		$outOfWindow = SuggestionLib::countProposedOutOfWindow();

		// Sans ProofLib : son update() recalculerait aussitôt, et c'est la proposition restée d'une fenêtre plus large, comme sur le parc avant la reprise, que le compte doit voir
		Proof::model()->whereId('IN', [$eProofProposed['id'], $eProofRejected['id'], $eProofAttached['id'], $eProofFiled['id']])->update(['nature' => Proof::RECEIPT]);

		$this->assertEquals($outOfWindow + 1, SuggestionLib::countProposedOutOfWindow(), 'devenue un ticket, la facture porte une proposition hors de sa fenêtre, et ni le rejet ni le justificatif rangé ne sont comptés');

		$this->match();

		$this->assertEquals($outOfWindow, SuggestionLib::countProposedOutOfWindow(), 'le recalcul la retire');
		$this->assertEquals([], $this->getProposed($eProofProposed, Suggestion::CASHFLOW), 'la proposition en attente disparaît');

		$cSuggestion = SuggestionLib::getByProof($eProofRejected);

		$this->assertEquals(1, $cSuggestion->count(), 'le rejet reste');
		$this->assertEquals(Suggestion::REJECTED, $cSuggestion->first()['status'], 'et reste un rejet');
		$this->assertTrue(CashflowLib::exists($eProofAttached, $eCashflowAttached), 'le rattachement reste');
		$this->assertEquals([$eCashflowFiled['id']], $this->getProposed($eProofFiled, Suggestion::CASHFLOW), 'le justificatif rangé garde sa proposition jusqu\'à sa prochaine correction');

	}

	/**
	 * Une règle d'indice changée ne réécrit que la répartition : `countProposedToReassign()` compte les
	 * justificatifs dont les propositions en attente ne sont plus celles que la répartition retient, et
	 * la tâche les réécrit sans toucher un rejet ni une proposition acceptée.
	 */
	public function testTheReassignCountFollowsTheDistribution(): void {

		$amountProposed = $this->getAmount();
		$amountRejected = $this->getAmount();
		$amountAttached = $this->getAmount();

		$eCashflowNamed = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountProposed, 'VIR QUENOUILLARD', '2026-10-04');
		$eCashflowOther = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountProposed, 'VIR AILLEURS', '2026-10-04');
		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountRejected, 'VIR QUENOUILLARD', '2026-10-04');
		$eCashflowAttached = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountAttached, 'VIR QUENOUILLARD', '2026-10-04');

		$eProofProposed = $this->readProof($amountProposed, nature: Proof::INVOICE);
		$eProofRejected = $this->readProof($amountRejected, nature: Proof::INVOICE);
		$eProofAttached = $this->readProof($amountAttached, nature: Proof::INVOICE);

		$this->assertEquals([$eCashflowNamed['id'], $eCashflowOther['id']], $this->getProposed($eProofProposed, Suggestion::CASHFLOW), 'contrôle du décor : sans nom lu, les deux opérations sont à égalité');

		SuggestionLib::reject(SuggestionLib::getByProof($eProofRejected)->first());
		$this->assertTrue($this->attachCashflow($eProofAttached, $eCashflowAttached)->ok(), 'contrôle du décor : le rattachement passe');

		$this->match();

		$reassign = SuggestionLib::countProposedToReassign();

		// Sans ProofLib : son update() recalculerait aussitôt, et c'est la répartition restée de la règle d'avant, comme sur le parc avant la reprise, que le compte doit voir
		Proof::model()->whereId('IN', [$eProofProposed['id'], $eProofRejected['id'], $eProofAttached['id']])->update(['thirdPartyName' => 'Quenouillard']);

		$this->assertEquals($reassign + 1, SuggestionLib::countProposedToReassign(), 'le nom lu départage les deux opérations, et ni le rejet ni le rattachement ne sont comptés');

		$this->match();

		$this->assertEquals(0, SuggestionLib::countProposedToReassign(), 'la tâche réécrit la répartition');
		$this->assertEquals([$eCashflowNamed['id']], $this->getProposed($eProofProposed, Suggestion::CASHFLOW), 'l\'opération qui porte le nom reste seule');

		$cSuggestion = SuggestionLib::getByProof($eProofRejected);

		$this->assertEquals(1, $cSuggestion->count(), 'le rejet reste seul');
		$this->assertEquals(Suggestion::REJECTED, $cSuggestion->first()['status'], 'et reste un rejet, même mieux noté');

		$cSuggestion = SuggestionLib::getByProof($eProofAttached);

		$this->assertEquals(1, $cSuggestion->count(), 'la proposition acceptée reste seule');
		$this->assertEquals(Suggestion::ACCEPTED, $cSuggestion->first()['status'], 'et reste acceptée');
		$this->assertTrue(CashflowLib::exists($eProofAttached, $eCashflowAttached), 'le rattachement reste');

	}

	public function testCorrectingTheNameRecomparesTheProof(): void {

		$amount = $this->getAmount();

		$eCashflowNamed = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'VIR QUENOUILLARD', '2026-10-04');
		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'VIR AILLEURS', '2026-10-04');

		$eProof = $this->readProof($amount, nature: Proof::INVOICE);

		$this->assertEquals(2, count($this->getProposed($eProof, Suggestion::CASHFLOW)), 'contrôle du décor : sans nom lu, les deux opérations sont proposées');

		$eProof['thirdPartyName'] = 'Quenouillard';
		ProofLib::update($eProof, ['thirdPartyName']); // Sans build() : le nom vient de la lecture, qu'aucun formulaire ne poste ; seule compte ici la recomparaison.

		$this->assertEquals([$eCashflowNamed['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'corriger le nom lu recompare le justificatif sans attendre la tâche');

	}

	public function testTheCountReadsTheCashAndTheEntries(): void {

		$amountCash = $this->getAmount();
		$amountOperation = $this->getAmount();

		$eCash = $this->createCash($this->createRegisterOpen(1000.0), \cash\Cash::BUY_MANUAL, \cash\Cash::DEBIT, $amountCash, '2026-10-25');
		$hash = $this->createOperationGroup($amountOperation, 'Achat saisi à la main', '2026-10-25');

		$eProofCash = $this->readProof($amountCash, nature: Proof::INVOICE);
		$eProofOperation = $this->readProof($amountOperation, nature: Proof::INVOICE);

		$this->assertEquals([$eCash['id']], $this->getProposed($eProofCash, Suggestion::CASH), 'contrôle du décor : la facture se voit proposer la ligne de caisse');
		$this->assertEquals([$hash], $this->getProposed($eProofOperation, Suggestion::OPERATION), 'contrôle du décor : la facture se voit proposer le groupe d\'écritures');

		$outOfWindow = SuggestionLib::countProposedOutOfWindow();

		// Sans ProofLib, pour la même raison que dans testANarrowerWindowWithdrawsOnlyThePending()
		Proof::model()->whereId('IN', [$eProofCash['id'], $eProofOperation['id']])->update(['nature' => Proof::RECEIPT]);

		$this->assertEquals($outOfWindow + 2, SuggestionLib::countProposedOutOfWindow(), 'le compte lit la date d\'une ligne de caisse comme celle d\'un groupe d\'écritures');

	}

	public function testCorrectingTheNatureRecomparesTheProof(): void {

		$amount = $this->getAmount();

		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat', '2026-10-25');

		$eProof = $this->readProof($amount, nature: Proof::INVOICE);

		$this->assertEquals(1, count($this->getProposed($eProof, Suggestion::CASHFLOW)), 'contrôle du décor : la facture se voit proposer l\'opération');

		$eProof['nature'] = Proof::RECEIPT;
		ProofLib::update($eProof, ['nature']);

		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASHFLOW), 'corriger la nature recompare le justificatif sans attendre la tâche');

	}

	/**
	 * Le dernier jour de la fenêtre et le suivant, chacun sur son propre décor : un justificatif ne garde
	 * que son meilleur indice (R-V2a-6), une opération dans la fenêtre cacherait celle d'à côté.
	 */
	private function assertWindowEnds(string $dateIn, string $dateOut, string $message, ?string $nature = NULL, ?string $dueDate = NULL, int $sign = 1): void {

		foreach([[$dateIn, TRUE], [$dateOut, FALSE]] as [$date, $proposed]) {

			$amount = $this->getAmount();

			$eCashflow = ($sign > 0) ?
				$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Opération du '.$date, $date) :
				$this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'Opération du '.$date, $date);

			$eProof = $this->readProof($sign * $amount, nature: $nature, dueDate: $dueDate);

			$this->assertEquals($proposed ? [$eCashflow['id']] : [], $this->getProposed($eProof, Suggestion::CASHFLOW), $message.($proposed ? ', borne comprise' : ', le jour suivant hors fenêtre'));

		}

	}

	public function testACreditNoteLooksForACredit(): void {

		$amount = $this->getAmount();

		$eRegister = $this->createRegisterOpen(1000.0);

		$eCashflowCredit = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'Remboursement', '2026-10-02');
		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat', '2026-10-02');
		$this->createCash($eRegister, \cash\Cash::OTHER, \cash\Cash::CREDIT, $amount, '2026-10-02');
		$eCashDebit = $this->createCash($eRegister, \cash\Cash::BUY_MANUAL, \cash\Cash::DEBIT, $amount, '2026-10-02');

		$eProofCreditNote = $this->readProof(-$amount);

		$this->assertEquals([$eCashflowCredit['id']], $this->getProposed($eProofCreditNote, Suggestion::CASHFLOW), 'un avoir cherche un crédit en banque');
		$this->assertEquals([], $this->getProposed($eProofCreditNote, Suggestion::CASH), 'un avoir ne cherche rien en caisse, l\'entrée au même montant n\'a pas de tiers pour départager (R-16b)');

		$eProofInvoice = $this->readProof($amount);

		$this->assertEquals([$eCashDebit['id']], $this->getProposed($eProofInvoice, Suggestion::CASH), 'une facture cherche une dépense en caisse, jamais une entrée (R-16b)');

	}

	public function testAProofWithoutCurrencyCountsAsEuro(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat', '2026-10-02');

		$eProof = $this->readProof($amount, currency: NULL);

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'une devise que la lecture n\'a pas trouvée vaut euro (R-16b)');

	}

	public function testAProofThatCannotBeProposed(): void {

		$amount = $this->getAmount();

		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat', '2026-10-02');

		$eProof = $this->readProof($amount, currency: 'USD');
		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASHFLOW), 'un justificatif hors euro n\'est pas proposé (CL-17)');

		$eProof = $this->readProof($amount, date: NULL);
		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASHFLOW), 'un justificatif sans date n\'est pas proposé (CL-21)');

		$eProof = $this->readProof($amount, date: '2025-10-14');
		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASHFLOW), 'un justificatif daté de plus d\'un an avant son dépôt n\'est pas proposé (CL-22)');

		$eProof = $this->readProof($amount, date: '2025-10-15');
		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASHFLOW), 'contrôle du décor : l\'opération est hors de la fenêtre d\'un justificatif daté d\'un an');
		$this->assertTrue(SuggestionLib::isCandidate($this->getCandidate($eProof)), 'un justificatif daté d\'un an jour pour jour avant son dépôt reste candidat');

	}

	public function testAnEnteredDateIsKeptWhateverItsDistance(): void {

		$amount = $this->getAmount();

		// Soixante jours après la pièce : hors de sa fenêtre, dans celle de son numéro (`isInNumberWindow()`)
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Règlement FA20250901', '2025-10-31');

		$eProof = $this->readProof($amount, date: '2025-09-01');
		$eProof['number'] = 'FA20250901';
		ProofLib::update($eProof, ['number']);

		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASHFLOW), 'une date lue treize mois avant le dépôt n\'est pas retenue, et seul un paiement exact dans sa fenêtre la confirme (CL-22)');

		$eProof['edited']->value(Proof::DATE, TRUE);
		ProofLib::update($eProof, ['edited']);

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'la même date saisie à la main est retenue : la structure rattrape un exercice passé (G3-5)');

	}

	public function testAnExactPaymentConfirmsTheYearRead(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat de l\'exercice passé', '2025-09-01');

		$eProof = $this->readProof($amount, date: '2025-09-01');
		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'une date lue treize mois avant le dépôt, payée au centime le même jour, est confirmée par son paiement');

		$this->match();
		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'la tâche la garde');

		$amountPaid = $this->getAmount();
		$eCashflowPaid = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountPaid, 'Virement du salaire', '2025-09-30');

		$eProofPayslip = $this->readProof(round($amountPaid * 1.3, 2), date: '2025-09-30', nature: Proof::PAYSLIP);
		$eProofPayslip['amountDueForPayment'] = $amountPaid;
		ProofLib::update($eProofPayslip, ['amountDueForPayment']);

		$this->assertEquals([$eCashflowPaid['id']], $this->getProposed($eProofPayslip, Suggestion::CASHFLOW), 'un bulletin de l\'an passé est confirmé par le virement de son net, son montant dû');

	}

	public function testThePaymentOfTheThirdPartyDoesNotHideTheConfirmingOne(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$eCashflowSameDay = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat du jour', '2025-09-01');

		// Hors de la fenêtre de la pièce, qui commence le 2025-08-25, dans celle de son tiers
		$eCashflowThirdParty = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Acompte au tiers', '2025-08-10');
		$eCashflowThirdParty['suggestedThirdParty'] = $eThirdParty;
		\bank\CashflowLib::update($eCashflowThirdParty, ['suggestedThirdParty']);

		$eProof = $this->readProof($amount, date: '2025-09-01', eThirdParty: $eThirdParty);
		$this->assertEquals([$eCashflowSameDay['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'l\'opération du tiers, qui ne confirme pas l\'année lue, ne cache pas celle du jour au montant exact (R-13 après CL-22)');

		$this->match();
		$this->assertEquals([$eCashflowSameDay['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'la tâche la garde');

	}

	public function testAnInexactPaymentDoesNotConfirmTheYearRead(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount - 0.01, 'Achat à un centime près', '2026-10-02');
		$eCashflow['suggestedThirdParty'] = $eThirdParty;
		\bank\CashflowLib::update($eCashflow, ['suggestedThirdParty']);

		$eProof = $this->readProof($amount, eThirdParty: $eThirdParty);
		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'contrôle du décor : à une date retenue, l\'opération du tiers à un centime est proposée');

		$eCashflowLate = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount - 0.01, 'Achat à un centime près, l\'an passé', '2025-09-01');
		$eCashflowLate['suggestedThirdParty'] = $eThirdParty;
		\bank\CashflowLib::update($eCashflowLate, ['suggestedThirdParty']);

		$eProofLate = $this->readProof($amount, date: '2025-09-01', eThirdParty: $eThirdParty);
		$this->assertEquals([], $this->getProposed($eProofLate, Suggestion::CASHFLOW), 'lue treize mois avant le dépôt, la même pièce n\'est pas confirmée par un montant qui diffère d\'un centime (CL-22)');

		$this->match();
		$this->assertEquals([], $this->getProposed($eProofLate, Suggestion::CASHFLOW), 'la tâche ne la propose pas davantage');

	}

	public function testASaleLooksForACredit(): void {

		$amount = $this->getAmount();

		$eRegister = $this->createRegisterOpen(1000.0);

		$eCashflowCredit = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'Virement du client', '2026-10-02');
		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat', '2026-10-02');
		$this->createCash($eRegister, \cash\Cash::OTHER, \cash\Cash::CREDIT, $amount, '2026-10-02');
		$this->createCash($eRegister, \cash\Cash::BUY_MANUAL, \cash\Cash::DEBIT, $amount, '2026-10-02');

		$eProof = $this->depositOk();
		$eProof['direction'] = Proof::OUT;
		ProofLib::update($eProof, ['direction']);

		$this->writeReading($eProof, $amount, self::DATE_PROOF);

		$this->assertEquals([$eCashflowCredit['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'une vente cherche un crédit en banque (G3-5)');
		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASH), 'une vente ne cherche rien en caisse, les ventes du comptoir au même montant n\'ont pas de tiers pour départager (R-16b)');

	}

	public function testAJustifiedCashflowIsNotProposed(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat déjà justifié', '2026-10-02');

		$this->assertTrue($this->attachCashflow($this->depositOk(), $eCashflow)->ok(), 'contrôle du décor : un autre justificatif est rattaché à l\'opération');

		$eProof = $this->readProof($amount);

		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASHFLOW), 'une opération qui porte déjà un justificatif n\'est pas proposée (CL-07)');

	}

	public function testReconciliatingAReceivedInvoicingPurgesAndCancellingProposesAgain(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Virement de la facture reçue', '2026-10-02');

		$eProof = $this->readProof($amount);

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'contrôle du décor : l\'opération est proposée au justificatif du même montant');

		$this->deleteTask();

		$eReconciliation = new \bank\Reconciliation([
			'cashflow' => \bank\CashflowLib::getById($eCashflow['id']),
			'source' => \bank\Reconciliation::INVOICING,
			'invoicing' => $this->createInvoicingReceived(\journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE), $amount),
			'paymentMethod' => \bank\BankFixtureTest::createTransferMethod($this->eStructure),
			'amount' => -$amount,
		]);

		\bank\ReconciliationLib::create($eReconciliation);

		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASHFLOW), 'l\'opération rapprochée d\'une facture reçue n\'est plus proposée au justificatif');
		$this->assertTrue($this->hasTask(), 'le rapprochement pousse la tâche, qui cherche une autre opération au justificatif');

		$this->match();

		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASHFLOW), 'la tâche ne la propose pas de nouveau');
		// Par le Lib, sans build() : une proposition restée d'avant le rapprochement, qu'aucun formulaire ne pose
		SuggestionLib::create(new Suggestion([
			'proof' => $eProof,
			'source' => Suggestion::CASHFLOW,
			'cashflow' => $eCashflow,
			'cash' => new \cash\Cash(),
			'hash' => NULL,
		]));

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'contrôle du décor : la proposition restée est en base');

		$this->match();

		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASHFLOW), 'la tâche retire une proposition restée sur une opération déjà rapprochée');

		$this->assertEquals([], $this->getProposed($this->readProof($amount), Suggestion::CASHFLOW), 'un justificatif lu après le rapprochement ne la reçoit pas non plus');

		$this->deleteTask();

		\bank\ReconciliationLib::delete(
			\bank\Reconciliation::model()
				->select(\bank\Reconciliation::getSelection())
				->whereCashflow($eCashflow)
				->get()
		);

		$this->assertTrue($this->hasTask(), 'l\'annulation du rapprochement pousse la tâche');

		$this->match();

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'l\'opération que la facture ne justifie plus est proposée de nouveau');

	}

	public function testANotRequiredLineIsNotProposed(): void {

		$amount = $this->getAmount();

		$eRegister = $this->createRegisterOpen(1000.0);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat sans justificatif requis', '2026-10-02');
		$eCash = $this->createCash($eRegister, \cash\Cash::BUY_MANUAL, \cash\Cash::DEBIT, $amount, '2026-10-02');

		$eProof = $this->readProof($amount);

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'contrôle du décor : l\'opération est proposée');
		$this->assertEquals([$eCash['id']], $this->getProposed($eProof, Suggestion::CASH), 'contrôle du décor : la dépense est proposée');

		$this->assertTrue($this->markCashflow($eCashflow, \bank\Cashflow::NOT_REQUIRED)->ok(), 'contrôle du décor : l\'opération est marquée');
		$this->assertTrue($this->markCash($eCash, \cash\Cash::NOT_REQUIRED)->ok(), 'contrôle du décor : la dépense est marquée');

		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASHFLOW), 'marquer l\'opération sans justificatif requis retire sa proposition sans attendre la tâche (R-16b)');
		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASH), 'marquer la dépense sans justificatif requis retire sa proposition sans attendre la tâche (R-16b)');

		$this->match();

		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASHFLOW), 'la tâche ne repropose pas une opération justifiée (R-17)');
		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASH), 'la tâche ne repropose pas une dépense justifiée (R-17)');

		$this->assertTrue($this->markCashflow($eCashflow, \bank\Cashflow::MISSING)->ok(), 'contrôle du décor : l\'opération est marquée « justificatif manquant »');

		$this->match();

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'une opération marquée « justificatif manquant » redevient une cible');

	}

	/**
	 * Un retrait d'espèces cherche un débit et une remise un crédit, quel que soit leur sens d'achat ou de
	 * vente. Sans tiers, c'est l'opération qui se dit elle-même retrait ou remise, dans le bon sens, qui
	 * tient la place du tiers dans la confiance, et départage comme lui ; le tiers lu avant que la nature
	 * ne change ne compte plus.
	 */
	public function testACashMovementLooksForItsBankMovement(): void {

		$cases = [
			Proof::CASH_WITHDRAWAL => [\bank\Cashflow::DEBIT, -1, 'RETRAIT DAB 01/10 GUICHET', 'remise'],
			Proof::CASH_DEPOSIT => [\bank\Cashflow::CREDIT, 1, 'VERSEMENT ESPECES 01/10', 'retrait'],
		];

		foreach($cases as $nature => [$type, $sign, $memo, $other]) {

			$amount = $this->getAmount();

			$eCashflowMovement = $this->createBankCashflow($type, $sign * $amount, $memo, '2026-10-02');
			$eCashflowLabel = $this->createBankCashflow($type, $sign * $amount, 'Achat ailleurs', '2026-10-02');
			$this->createBankCashflow(($type === \bank\Cashflow::DEBIT) ? \bank\Cashflow::CREDIT : \bank\Cashflow::DEBIT, -$sign * $amount, $memo, '2026-10-02');

			foreach([Proof::IN, Proof::OUT] as $direction) {

				$eProof = $this->readProof($amount, nature: $nature);
				$eProof['direction'] = $direction;
				ProofLib::update($eProof, ['direction']);

				$this->assertEquals($sign, CandidateLib::getSign($this->reload($eProof)), $nature.' '.$direction.' : le sens du mouvement, pas celui de l\'achat');

				$this->assertEquals(
					[$eCashflowMovement['id']],
					$this->getProposed($this->reload($eProof), Suggestion::CASHFLOW),
					$nature.' '.$direction.' : l\'opération du mouvement l\'emporte sur l\'achat au même montant, et la '.$other.' dans l\'autre sens n\'est jamais proposée'
				);

			}

			$this->assertTrue($this->hasThirdPartyReason($eProof, $eCashflowMovement), $nature.' : l\'opération qui se dit elle-même le mouvement tient la place du tiers');
			$this->assertFalse($this->hasThirdPartyReason($eProof, $eCashflowLabel), $nature.' : une autre opération non');

			// Le tiers reconnu avant que la nature ne change reste en base, sans compter
			$eThirdParty = $this->createThirdParty();
			$eCashflowLabel['suggestedThirdParty'] = $eThirdParty;
			\bank\CashflowLib::update($eCashflowLabel, ['suggestedThirdParty']);
			$eProof['thirdParty'] = $eThirdParty;
			ProofLib::update($eProof, ['thirdParty']);

			$this->assertFalse($this->hasThirdPartyReason($eProof, $eCashflowLabel), $nature.' : le tiers masqué ne compte pas');

			$eProof['nature'] = Proof::RECEIPT;
			ProofLib::update($eProof, ['nature']);

			$this->assertTrue($this->hasThirdPartyReason($eProof, $eCashflowLabel), $nature.' : rendu ticket, le tiers compte de nouveau');

		}

	}

	/**
	 * Un avis de versement est une recette : il se propose au crédit du même montant, jamais au débit, même lu
	 * d'abord en achat (le cas d'origine, une aide versée lue comme un autre document d'achat). Le montant et
	 * les dates suffisent, sans tiers d'un côté ni de l'autre. La suggestion ne lit pas le régime de la
	 * structure (ni `hasVat`, ni `accountingMode` dans `SuggestionLib` et `CandidateLib`) : un régime suffit.
	 */
	public function testAPaymentNoticeLooksForACredit(): void {

		$amount = $this->getAmount();

		$eCashflowCredit = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'VIR AIDE PAC', '2026-10-02');
		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat au même montant', '2026-10-02');

		$eProof = $this->readProof($amount);

		$this->assertEquals(-1, CandidateLib::getSign($eProof), 'contrôle du décor : lu en achat, il cherche un débit');

		$this->writeReading($eProof, $amount, self::DATE_PROOF, nature: Proof::PAYMENT_NOTICE);
		$eProof = $this->reload($eProof);

		$this->assertEquals(Proof::OUT, $eProof['direction'], 'corrigé en avis de versement, une recette');
		$this->assertEquals(1, CandidateLib::getSign($eProof), 'qui cherche un crédit');
		$this->assertEquals([$eCashflowCredit['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'le crédit du même montant est proposé, jamais le débit');

	}

	/** La raison du tiers de l'opération face au justificatif, comme la note la liste à la main (`CandidateLib::fillConfidence()`). */
	private function hasThirdPartyReason(Proof $eProof, \bank\Cashflow $eCashflow): bool {

		$eCashflow = \bank\CashflowLib::getById($eCashflow['id']);
		$eCashflow['uncovered'] = NULL;

		$eSuggestion = new Suggestion(['source' => Suggestion::CASHFLOW, 'cashflow' => $eCashflow]);

		return SuggestionLib::getCriteria($this->reload($eProof), $eSuggestion)['reason']->value(\preaccounting\Suggestion::THIRD_PARTY);

	}

	public function testTheThirdPartySettles(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$eCashflowThirdParty = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat chez le tiers', '2026-10-02');
		$eCashflowOther = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat ailleurs', '2026-10-02');

		$eProof = $this->readProof($amount);

		$this->assertEquals([$eCashflowThirdParty['id'], $eCashflowOther['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'sans tiers d\'un côté ni de l\'autre, toutes les opérations restent proposées');

		$eCashflowThirdParty['suggestedThirdParty'] = $eThirdParty;
		\bank\CashflowLib::update($eCashflowThirdParty, ['suggestedThirdParty']);

		$eProof = $this->readProof($amount, eThirdParty: $eThirdParty);

		$this->assertEquals([$eCashflowThirdParty['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'l\'opération du tiers du justificatif l\'emporte (R-13)');

	}

	public function testARejectionHolds(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat rejeté', '2026-10-02');

		$eProof = $this->readProof($amount);

		$eSuggestion = SuggestionLib::getByProof($eProof)->first();

		$this->assertEquals($eCashflow['id'], $eSuggestion['cashflow']['id'], 'contrôle du décor : l\'opération est proposée');

		SuggestionLib::reject($eSuggestion);

		$this->writeReading($eProof, $amount, '2026-10-02');
		$this->match();

		$cSuggestion = SuggestionLib::getByProof($eProof);

		$this->assertEquals(1, $cSuggestion->count(), 'ni la correction ni la tâche ne recréent la proposition rejetée');
		$this->assertEquals(Suggestion::REJECTED, $cSuggestion->first()['status'], 'le rejet tient à la recomparaison');

	}

	/**
	 * La dernière proposition rejetée depuis la fiche la laisse sur ses rapprochements, même sans
	 * proposition ni rattachement : qui vient d'écarter une proposition cherche à la main
	 * (décidé le 2026-10-31).
	 */
	public function testARejectionFromTheProofRedrawsTheTabs(): void {

		$amount = $this->getAmount();

		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat rejeté depuis la fiche', '2026-10-02');

		$eProof = $this->readProof($amount);

		$eSuggestion = SuggestionLib::getByProof($eProof)->first();

		$this->connectAuthor();

		$action = $this->runPage('doReject', 'POST', ['id' => (string)$eProof['id'], 'suggestion' => (string)$eSuggestion['id'], 'origin' => 'read'], 'proof/proof');

		$this->assertTrue($action instanceof \ViewAction, 'le rejet aboutit');

		$data = \Closure::bind(fn() => $this->data, $action, \ViewAction::class)();

		$this->assertTrue($data->e['cSuggestion']->empty(), 'contrôle du décor : plus aucune proposition');
		$this->assertEquals(0, $data->e['linked'], 'contrôle du décor : aucun rattachement');
		$this->assertTrue($data->links, 'la section des rapprochements reste pour le rapprochement manuel');
		$this->assertTrue($data->e['attachOpen'], 'sans rien de rapproché, le rapprochement manuel est ouvert');
		$this->assertTrue($data->e->assertAttach(), 'le justificatif se rattache encore, par le rapprochement manuel');

	}

	/**
	 * Rattaché depuis la fiche, le justificatif relu montre ses rattachements (CL-69). L'opération
	 * bancaire n'a pas encore d'écriture : elle attend l'import, sans groupe d'écritures.
	 */
	public function testAnAttachFromTheProofOpensTheLinks(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat rattaché depuis la fiche', '2026-10-02');

		$eProof = $this->readProof($amount);

		$this->connectAuthor();

		$action = $this->runPage('doAttach', 'POST', ['id' => (string)$eProof['id'], 'cashflow' => [(string)$eCashflow['id']]], 'proof/proof');

		$this->assertTrue($action instanceof \ViewAction, 'le rattachement aboutit');

		$data = \Closure::bind(fn() => $this->data, $action, \ViewAction::class)();

		$this->assertEquals(1, $data->e['linked'], 'le justificatif relu porte son rattachement');
		$this->assertTrue($data->links, 'la fiche porte la section de ses rapprochements');
		$this->assertTrue($data->e['cOperationGroup']->empty(), 'aucune écriture : l\'opération n\'est pas encore importée');
		$this->assertEquals([$eCashflow['id']], $data->e['cProofCashflowPending']->getColumnCollection('cashflow')->getIds(), 'l\'opération attend l\'import');
		$this->assertTrue($data->e['attachOpen'], 'le rapprochement manuel reste ouvert après un rapprochement fait depuis lui');

		foreach([[[], FALSE, 'rapproché, le justificatif s\'ouvre avec le rapprochement manuel fermé'], [['attach' => '1'], TRUE, 'le lien sous les rapprochements rouvre le rapprochement manuel']] as [$input, $open, $message]) {

			$action = $this->runPage('index', 'GET', ['id' => (string)$eProof['id']] + $input, 'proof/proof');
			$data = \Closure::bind(fn() => $this->data, $action, \ViewAction::class)();

			$this->assertEquals($open, $data->e['attachOpen'], $message);

		}

	}

	public function testAttachingPurgesAndDetachingRejects(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat disputé', '2026-10-02');

		$eProof = $this->readProof($amount);
		$eProofOther = $this->readProof($amount);

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProofOther, Suggestion::CASHFLOW), 'contrôle du décor : l\'opération est proposée aux deux justificatifs');

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'contrôle du décor : le rattachement passe');

		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASHFLOW), 'un justificatif rattaché n\'a plus de proposition');
		$this->assertEquals([], $this->getProposed($eProofOther, Suggestion::CASHFLOW), 'l\'opération justifiée n\'est plus proposée aux autres justificatifs');

		\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->delete();

		CashflowLib::delete(CashflowLib::getByCashflow($eCashflow)->first());

		$cSuggestion = SuggestionLib::getByProof($eProof);

		$this->assertEquals(1, $cSuggestion->count(), 'le détachement laisse une seule trace du couple');
		$this->assertEquals(Suggestion::REJECTED, $cSuggestion->first()['status'], 'détacher à la main vaut « Ignorer » pour ce couple (R-16b)');
		$this->assertTrue(\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->whereElement($this->eStructure['id'])->exists(), 'le détachement pousse la tâche, qui rendra l\'opération aux autres justificatifs');

		$this->match();

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProofOther, Suggestion::CASHFLOW), 'la tâche rend l\'opération détachée aux autres justificatifs');
		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASHFLOW), 'le couple rejeté ne revient pas à la recomparaison');

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'le couple rejeté se rattache toujours à la main');

	}

	public function testOnlyTheUniqueProposalsAttach(): void {

		$amountUnique = $this->getAmount();
		$amountDisputed = $this->getAmount();
		$amountDuplicate = $this->getAmount();

		$eCashflowUnique = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountUnique, 'Achat unique', '2026-10-02');
		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountDisputed, 'Achat disputé', '2026-10-02');
		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountDuplicate, 'Achat du doublon', '2026-10-02');

		$eProofUnique = $this->readProof($amountUnique);
		$eProofDisputed = $this->readProof($amountDisputed);
		$eProofDisputedOther = $this->readProof($amountDisputed);

		$eProofDuplicate = $this->readProof($amountDuplicate);
		$eProofDuplicate['duplicateOf'] = $eProofUnique;
		ProofLib::update($eProofDuplicate, ['duplicateOf']);

		$this->assertEquals([$eCashflowUnique['id']], $this->getProposed($eProofUnique, Suggestion::CASHFLOW), 'contrôle du décor : l\'opération unique est proposée');
		$this->assertEquals([$eProofUnique['id']], $this->getAttachable([$eProofUnique, $eProofDisputed, $eProofDisputedOther, $eProofDuplicate]), 'seule la proposition unique sur une opération proposée à son seul justificatif se rattache d\'un geste ; un doublon signalé attend (D1)');

	}

	/**
	 * G4-7 : une opération qu'un justificatif ne couvre qu'en partie se propose au justificatif qui
	 * couvre son reste, au centime, sans jamais se rattacher d'un geste.
	 */
	public function testTheRestIsProposed(): void {

		$rest = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -($rest + 80.0), 'Achat couvert en partie', '2026-10-02');

		\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->delete();

		$this->assertTrue($this->attachCashflow($this->readProof(80.0), $eCashflow)->ok(), 'contrôle du décor : un justificatif de 80 € rattaché');
		$this->assertTrue(\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->whereElement($this->eStructure['id'])->exists(), 'le rattachement pousse la tâche, qui ouvre le reste aux justificatifs déjà lus');

		$eProofRest = $this->readProof($rest);
		$eProofCent = $this->readProof($rest - 0.01);

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProofRest, Suggestion::CASHFLOW), 'le justificatif du reste exact est proposé');
		$this->assertEquals([], $this->getProposed($eProofCent, Suggestion::CASHFLOW), 'celui qui diffère d\'un centime ne l\'est pas');

		$this->assertEquals([], $this->getAttachable([$eProofRest]), 'seule pour son justificatif, la proposition sur un reste ne se rattache pas d\'un geste');

	}

	public function testAttachBatchSkipsTheRefused(): void {

		$amountAccepted = $this->getAmount();
		$amountRefused = $this->getAmount();

		$eCashflowAccepted = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountAccepted, 'Achat rattaché', '2026-10-02');
		$eCashflowRefused = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountRefused, 'Achat supprimé', '2026-10-02');

		$eProofAccepted = $this->readProof($amountAccepted);
		$eProofRefused = $this->readProof($amountRefused);

		// Sans CashflowLib : la suppression d'une opération passe par ses contrôles de rapprochement, qui
		// ne sont pas l'objet du cas ; seule compte la cible devenue non attachable entre la proposition et
		// le geste, ce que la tâche n'a pas encore vu.
		\bank\Cashflow::model()->update($eCashflowRefused, ['status' => \bank\Cashflow::DELETED]);

		$result = SuggestionLib::attachBatch([$eProofAccepted['id'], $eProofRefused['id']]);

		$this->assertEquals(1, $result['refused'], 'la cible devenue non attachable écarte son seul justificatif');
		$this->assertEquals([$eProofAccepted['id']], $result['attached'], 'l\'autre justificatif se rattache');
		$this->assertTrue(CashflowLib::exists($eProofAccepted, $eCashflowAccepted), 'le rattachement accepté est en base');
		$this->assertFalse($this->reload($eProofRefused)['attached'], 'le justificatif écarté reste à rattacher');

	}

	public function testTheTaskRecomparesNewLines(): void {

		$amount = $this->getAmount();

		$eProof = $this->readProof($amount);

		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASHFLOW), 'contrôle du décor : rien à proposer avant l\'import');

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat importé', '2026-10-02');

		\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->delete();

		BankObserverLib::cashflowImported($this->eStructure, new \Collection([$eCashflow]));

		$this->assertTrue(\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->whereElement($this->eStructure['id'])->exists(), 'l\'import pousse la tâche');

		$this->match();

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'la tâche propose l\'opération arrivée après la lecture (R-14)');

		$eRegister = $this->createRegisterOpen(1000.0);

		\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->delete();

		$eCash = $this->createCash($eRegister, \cash\Cash::BUY_MANUAL, \cash\Cash::DEBIT, $amount, '2026-10-02');

		$this->assertTrue(\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->whereElement($this->eStructure['id'])->exists(), 'la saisie d\'une ligne de caisse pousse la tâche');

		$this->match();

		$this->assertEquals([$eCash['id']], $this->getProposed($eProof, Suggestion::CASH), 'la tâche propose la ligne de caisse saisie après la lecture');

	}

	public function testTheTrashWithdrawsAndRestoreProposesAgain(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat de la corbeille', '2026-10-03');

		$eProof = $this->readProof($amount);

		ProofLib::delete($eProof);

		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASHFLOW), 'mis à la corbeille, le justificatif n\'est plus proposé');

		ProofLib::restore($this->reload($eProof));

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'sorti de la corbeille, il est proposé de nouveau');

	}

	public function testACashflowMirrorIsNotProposed(): void {

		$amount = $this->getAmount();

		$eRegister = $this->createRegisterOpen(1000.0);

		$this->createCash($eRegister, \cash\Cash::BANK_CASHFLOW, \cash\Cash::DEBIT, $amount, '2026-10-02');
		$eCash = $this->createCash($eRegister, \cash\Cash::BUY_MANUAL, \cash\Cash::DEBIT, $amount, '2026-10-02');

		$eProof = $this->readProof($amount);

		$this->assertEquals([$eCash['id']], $this->getProposed($eProof, Suggestion::CASH), 'le reflet d\'une opération bancaire n\'est pas proposé, l\'opération elle-même l\'est');

	}

	public function testAnOperationGroupIsProposed(): void {

		$amount = $this->getAmount();

		$hash = $this->createOperationGroup($amount, 'Achat saisi à la main', '2026-10-03');
		$this->createOperationGroup($amount + 0.01, 'Achat à un centime près', '2026-10-03');
		$this->createOperationGroup($amount, 'Achat trop ancien', '2026-09-23');
		$hashSale = $this->createOperationGroup($amount, 'Vente saisie à la main', '2026-10-03', [[self::ACCOUNT_SALE, \journal\Operation::CREDIT], [\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::DEBIT]]);

		$eProof = $this->readProof($amount);

		$this->assertEquals([$hash], $this->getProposed($eProof, Suggestion::OPERATION), 'un achat cherche un groupe débité sur sa charge, au centime et dans la fenêtre de dates (R-16d)');

		SuggestionLib::fillProofs(new \Collection([$eProof]));

		$eOperation = $eProof['cSuggestion']->first()['eOperation'];

		$this->assertEquals([$hash, '2026-10-03', 'Achat saisi à la main', $amount, -1, -$amount], [$eOperation['hash'], $eOperation['date'], $eOperation['description'], $eOperation['amount'], $eOperation['sign'], $eOperation['signedAmount']], 'la fiche lit le groupe proposé, son sens et son montant signé compris');

		$eProofCreditNote = $this->readProof(-$amount);

		$this->assertEquals([$hashSale], $this->getProposed($eProofCreditNote, Suggestion::OPERATION), 'un avoir d\'achat cherche un groupe crédité sur son compte de produit ou de charge');

		$eProofSale = $this->depositOk();
		$eProofSale['direction'] = Proof::OUT;
		ProofLib::update($eProofSale, ['direction']);

		$this->writeReading($eProofSale, $amount, self::DATE_PROOF);

		$this->assertEquals([$hashSale], $this->getProposed($eProofSale, Suggestion::OPERATION), 'une vente cherche un groupe crédité sur son compte de produit');

	}

	/**
	 * Le formulaire du journal passe par `prepareOperations()`, qui pousse la recomparaison : une écriture
	 * saisie après la lecture d'un justificatif lui est proposée sans attendre l'import suivant.
	 */
	public function testAnEntryPushesTheComparison(): void {

		$amount = $this->getAmount();

		if($this->requireAllocationDecor(-$amount) === FALSE) {
			return;
		}

		\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->delete();

		$this->createAllocatedCashflow(-$amount, description: 'Achat saisi au journal');

		$this->assertTrue(\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->whereElement($this->eStructure['id'])->exists(), 'la saisie au journal pousse la recomparaison');

	}

	/**
	 * Les écritures se lisent sur les seuls exercices qui croisent la fenêtre d'un justificatif. Le groupe
	 * du cas est daté dans la fenêtre et rangé dans un exercice qui ne la croise pas : seule la borne
	 * l'écarte.
	 */
	public function testAFinancialYearOutsideTheWindowIsNotRead(): void {

		$amount = $this->getAmount();

		$eFinancialYearOld = \financialYear\FinancialYear::model()
			->select(['id'])
			->whereEndDate('<', '2026-09-24')
			->sort(['endDate' => SORT_DESC])
			->get();

		$this->assertTrue($eFinancialYearOld->notEmpty(), 'contrôle du décor : la structure '.static::STRUCTURE.' porte un exercice clos avant la fenêtre');

		$hash = $this->createOperationGroup($amount, 'Achat rangé dans un ancien exercice', '2026-10-03');

		$this->assertEquals([$hash], $this->getProposed($this->readProof($amount), Suggestion::OPERATION), 'contrôle du décor : rangé dans l\'exercice du décor, le groupe est proposé');

		\journal\Operation::model()->whereHash($hash)->update(['financialYear' => $eFinancialYearOld]); // Sans OperationLib : il refuserait une date hors de l'exercice, que le cas pose exprès pour que seule la borne écarte le groupe.

		$this->assertEquals([], $this->getProposed($this->readProof($amount), Suggestion::OPERATION), 'un groupe d\'un exercice hors de la fenêtre n\'est pas lu');

	}

	public function testAProposedGroupLeavesTheManualList(): void {

		$amount = $this->getAmount();

		// Le lendemain du justificatif, le groupe passe aussi le seuil de la liste à la main, que deux jours d'écart ne passent pas
		$hash = $this->createOperationGroup($amount, 'Achat proposé et choisi à la main', '2026-10-02');

		$eProof = $this->readProof($amount);

		$this->assertEquals([$hash], $this->getProposed($eProof, Suggestion::OPERATION), 'contrôle du décor : le groupe est proposé');
		$this->assertTrue(OperationLib::getCandidates($eProof, ProofLib::getSearch(''))->offsetExists($hash), 'contrôle du décor : sans exclusion, la liste à la main le porte');
		$this->assertFalse(OperationLib::getCandidates($eProof, ProofLib::getSearch(''), [$hash])->offsetExists($hash), 'le groupe proposé sort de la liste à la main, il est déjà au-dessus');
		$this->assertFalse(CandidateLib::filterUntreated(OperationLib::getCandidates($eProof, ProofLib::getSearch(''), [$hash]), TRUE)->offsetExists($hash), 'élargie, la liste ne le rend pas non plus');

	}

	/** Une proposition donne à la fiche la section de ses rapprochements, qui la porte (décidé le 2026-10-31). */
	public function testAProposalShowsTheLinks(): void {

		$amount = $this->getAmount();

		$hash = $this->createOperationGroup($amount, 'Achat proposé, fiche ouverte', '2026-10-03');

		$eProof = $this->readProof($amount);

		$this->assertEquals([$hash], $this->getProposed($eProof, Suggestion::OPERATION), 'contrôle du décor : le groupe est proposé');

		$this->connectAuthor();

		ProofLib::fillLinks(new \Collection([$eProof]));
		SuggestionLib::fillProofs(new \Collection([$eProof]));

		$this->assertTrue(ProofLib::hasReadLinks($eProof), 'proposé, la fiche porte ses rapprochements');

	}

	public function testAnOperationGroupOfMixedSignIsNotProposed(): void {

		$amount = $this->getAmount();

		$this->createOperationGroup($amount, 'Achat et vente mêlés', '2026-10-03', [[self::ACCOUNT_SALARY, \journal\Operation::DEBIT], [self::ACCOUNT_SALE, \journal\Operation::CREDIT]]);

		$this->assertEquals([], $this->getProposed($this->readProof($amount), Suggestion::OPERATION), 'un groupe débité et crédité hors des classes 4 et 5 n\'a pas de sens, il n\'est proposé à personne');
		$this->assertEquals([], $this->getProposed($this->readProof(-$amount), Suggestion::OPERATION), 'pas plus à un avoir');

	}

	public function testAJustifiedOperationGroupIsNotProposed(): void {

		$amount = $this->getAmount();

		$hash = $this->createOperationGroup($amount, 'Achat déjà justifié', '2026-10-03');

		$this->assertTrue($this->attachOperation($this->depositOk(), $hash)->ok(), 'contrôle du décor : un autre justificatif est rattaché au groupe');

		$this->assertEquals([], $this->getProposed($this->readProof($amount), Suggestion::OPERATION), 'un groupe qui porte déjà un justificatif n\'est pas proposé, même pour son reste');

	}

	public function testAGroupFromACashflowIsNotProposed(): void {

		$amount = $this->getAmount();

		if($this->requireAllocationDecor(-$amount) === FALSE) {
			return;
		}

		$eCashflow = $this->createAllocatedCashflow(-$amount, description: 'Achat ventilé depuis la banque');

		$eProof = $this->readProof($amount, '2026-10-15');

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'contrôle du décor : l\'opération bancaire est proposée');
		$this->assertEquals([], $this->getProposed($eProof, Suggestion::OPERATION), 'le groupe issu de l\'opération bancaire ne l\'est pas, l\'opération le justifie');

	}

	public function testTheThirdPartySettlesBetweenOperationGroups(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$hashThirdParty = $this->createOperationGroup($amount, 'Achat chez le tiers', '2026-10-03');
		$hashOther = $this->createOperationGroup($amount, 'Achat ailleurs', '2026-10-03');

		$expected = [$hashThirdParty, $hashOther];
		sort($expected);

		$eProof = $this->readProof($amount, eThirdParty: $eThirdParty);

		$this->assertEquals($expected, $this->getProposed($eProof, Suggestion::OPERATION), 'sans tiers sur les groupes, les deux restent proposés');

		\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->delete();

		$cOperation = \journal\Operation::model()
			->select(['id', 'hash'])
			->whereHash($hashThirdParty)
			->getCollection();

		\journal\OperationLib::updateByHash($cOperation, ['thirdParty'], ['thirdParty' => $eThirdParty['id']]);

		$this->assertTrue(\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->whereElement($this->eStructure['id'])->exists(), 'changer le tiers d\'un groupe pousse la recomparaison');

		$this->match();

		$this->assertEquals([$hashThirdParty], $this->getProposed($eProof, Suggestion::OPERATION), 'le groupe du tiers du justificatif l\'emporte (R-13)');

	}

	public function testAttachingAGroupPurgesAndDetachingRejects(): void {

		$amount = $this->getAmount();

		$hash = $this->createOperationGroup($amount, 'Achat disputé', '2026-10-03');

		$eProof = $this->readProof($amount);
		$eProofOther = $this->readProof($amount);

		$this->assertEquals([$hash], $this->getProposed($eProofOther, Suggestion::OPERATION), 'contrôle du décor : le groupe est proposé aux deux justificatifs');

		$eSuggestion = SuggestionLib::getByProof($eProof)->find(fn(Suggestion $e) => $e['source'] === Suggestion::OPERATION)->first();

		$this->connectAuthor();

		$action = $this->runPage('doAccept', 'POST', ['id' => (string)$eProof['id'], 'suggestion' => (string)$eSuggestion['id'], 'origin' => 'read'], 'proof/proof');

		$this->assertTrue($action instanceof \ViewAction, '« Rattacher » sur la proposition aboutit');

		$data = \Closure::bind(fn() => $this->data, $action, \ViewAction::class)();

		$this->assertFalse($data->e['attachOpen'], 'rapproché depuis une proposition, le justificatif garde le rapprochement manuel fermé');
		$this->assertEquals([$eProof['id']], OperationLib::getByHash($hash)->getColumnCollection('proof')->getIds(), 'le justificatif est rattaché au groupe proposé');
		$this->assertEquals([], $this->getProposed($eProof, Suggestion::OPERATION), 'un justificatif rattaché n\'a plus de proposition');
		$this->assertEquals([], $this->getProposed($eProofOther, Suggestion::OPERATION), 'le groupe justifié n\'est plus proposé aux autres justificatifs');

		\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->delete();

		OperationLib::delete(OperationLib::getByHash($hash)->first());

		$cSuggestion = SuggestionLib::getByProof($eProof);

		$this->assertEquals(1, $cSuggestion->count(), 'le détachement laisse une seule trace du couple');
		$this->assertEquals(Suggestion::REJECTED, $cSuggestion->first()['status'], 'détacher à la main vaut « Ignorer » pour ce couple');

		$this->match();

		$this->assertEquals([$hash], $this->getProposed($eProofOther, Suggestion::OPERATION), 'la tâche rend le groupe détaché aux autres justificatifs');
		$this->assertEquals([], $this->getProposed($eProof, Suggestion::OPERATION), 'le couple rejeté ne revient pas à la recomparaison');

	}

	/**
	 * Une correction recrée le groupe sous un autre hash : propositions et rejets le suivent. Supprimé,
	 * il n'est plus une cible, et ce qui le désignait part avec lui.
	 */
	public function testAProposalFollowsTheGroup(): void {

		$amount = $this->getAmount();

		$hash = $this->createOperationGroup($amount, 'Achat corrigé', '2026-10-03');

		$eProof = $this->readProof($amount);
		$eProofRejected = $this->readProof($amount);

		SuggestionLib::reject(SuggestionLib::getByProof($eProofRejected)->first());

		$hashNew = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		\journal\Operation::model()->whereHash($hash)->update(['hash' => $hashNew]); // Sans OperationLib : le cas n'éprouve que le report du hash, que replaceAccountingHash() fait ensuite.
		\journal\OperationLib::replaceAccountingHash($hash, $hashNew);

		$this->assertEquals([$hashNew], $this->getProposed($eProof, Suggestion::OPERATION), 'la proposition suit le groupe recréé');
		$this->assertEquals([$hashNew], SuggestionLib::getByProof($eProofRejected)->getColumn('hash'), 'le rejet le suit aussi, et tient');

		\journal\OperationLib::replaceAccountingHash($hashNew, NULL);

		$this->assertEquals(0, SuggestionLib::getByProof($eProof)->count() + SuggestionLib::getByProof($eProofRejected)->count(), 'un groupe supprimé emporte ses propositions et ses rejets');

	}

	public function testTheUniqueGroupProposalAttaches(): void {

		$amountAccepted = $this->getAmount();
		$amountRefused = $this->getAmount();

		$hashAccepted = $this->createOperationGroup($amountAccepted, 'Achat unique saisi à la main', '2026-10-03');
		$hashRefused = $this->createOperationGroup($amountRefused, 'Achat unique supprimé', '2026-10-03');

		$eProofAccepted = $this->readProof($amountAccepted);
		$eProofRefused = $this->readProof($amountRefused);

		$this->assertEquals([$eProofAccepted['id'], $eProofRefused['id']], $this->getAttachable([$eProofAccepted, $eProofRefused]), 'la proposition d\'un seul groupe à un seul justificatif se rattache d\'un geste');

		// Sans OperationLib : le groupe devient non attachable entre la proposition et le geste, ce que ni
		// la tâche ni replaceAccountingHash() n'ont vu ; c'est le cas que le rattachement doit refuser.
		\journal\Operation::model()->whereHash($hashRefused)->delete();

		$result = SuggestionLib::attachBatch([$eProofAccepted['id'], $eProofRefused['id']]);

		$this->assertEquals(1, $result['refused'], 'le groupe disparu écarte son seul justificatif (R-16c)');
		$this->assertEquals([$eProofAccepted['id']], $result['attached'], 'l\'autre justificatif se rattache');
		$this->assertEquals([$eProofAccepted['id']], OperationLib::getByHash($hashAccepted)->getColumnCollection('proof')->getIds(), 'le rattachement en une fois rattache le groupe');
		$this->assertFalse($this->reload($eProofRefused)['attached'], 'le justificatif écarté reste à rattacher');

	}

	/** Capture #39 : un justificatif ne garde que les propositions de son meilleur indice (R-V2a-6). */
	public function testOnlyTheBestConfidenceStays(): void {

		$amount = $this->getAmount();

		$eCashflowClose = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat du jour', '2026-10-01');
		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat quatre jours après', '2026-10-05');

		$eProof = $this->readProof($amount);

		$this->assertEquals([$eCashflowClose['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'l\'opération du jour, à 3, écarte celle à quatre jours, à 2');

	}

	/** R-V2a-9 : une opération disputée va au justificatif le plus sûr, l'autre garde sa meilleure restante. */
	public function testADisputedOperationGoesToTheSurest(): void {

		[$eProof, $eProofOther, $eCashflow, $eCashflowOther] = $this->createDispute();

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProofOther, Suggestion::CASHFLOW), 'contrôle du décor : avant la tâche, l\'opération du 01/10 est proposée aux deux justificatifs');

		$this->match();

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'l\'opération du jour va au justificatif du même jour');
		$this->assertEquals([$eCashflowOther['id']], $this->getProposed($eProofOther, Suggestion::CASHFLOW), 'l\'autre justificatif garde sa meilleure restante, même à 2');

	}

	public function testARejectionGivesTheOperationBack(): void {

		[$eProof, $eProofOther, $eCashflow, $eCashflowOther] = $this->createDispute();

		$this->match();

		\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->delete();

		SuggestionLib::reject(SuggestionLib::getByProof($eProof)->first());

		$this->assertTrue(\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->whereElement($this->eStructure['id'])->exists(), 'le rejet pousse la tâche');

		$this->match();

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProofOther, Suggestion::CASHFLOW), 'l\'opération rejetée revient à l\'autre justificatif');
		$this->assertEquals([$eCashflowOther['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'qui lui cède la sienne');

	}

	/**
	 * Un rejet tombé entre la répartition et son écriture : la proposition retenue ne se recrée pas, et
	 * la tâche se refait. Le calcul et l'écriture se jouent séparément pour y glisser le rejet.
	 */
	public function testARejectionDuringTheTaskRedoesIt(): void {

		[$eProof, $eProofOther, $eCashflow] = $this->createDispute();

		$this->match();

		$cProof = Proof::model()
			->select(['id', 'createdAt', 'folder', 'attached' => ProofLib::getAttachedSql(), ...SuggestionLib::PROPERTIES])
			->whereId('IN', [$eProof['id'], $eProofOther['id']])
			->getCollection(index: 'id');

		$pairs = new \ReflectionMethod(SuggestionLib::class, 'getPairs')->invoke(NULL, $cProof, new \ReflectionMethod(SuggestionLib::class, 'getCashflows')->invoke(NULL, $cProof), new \Collection(), new \Collection());
		$retained = new \ReflectionMethod(SuggestionLib::class, 'assign')->invoke(NULL, $pairs);

		SuggestionLib::reject(SuggestionLib::getByProof($eProof)->first());

		$this->assertEquals(NULL, new \ReflectionMethod(SuggestionLib::class, 'write')->invoke(NULL, $cProof[$eProof['id']], $retained[$eProof['id']]), 'l\'écriture trouve rejetée la cible qu\'elle retient, et demande de refaire la répartition');
		$this->assertEquals([], $this->getProposed($eProof, Suggestion::CASHFLOW), 'la cible rejetée ne se recrée pas');

		$this->match();

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProofOther, Suggestion::CASHFLOW), 'la tâche suivante rend l\'opération à l\'autre justificatif');

	}

	/** Capture #38 : deux justificatifs et deux opérations identiques se répartissent une à une. */
	public function testIdenticalProofsShareIdenticalOperations(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat', '2026-10-01');
		$eCashflowOther = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat', '2026-10-01');

		$eProof = $this->readProof($amount);

		$this->assertEquals([$eCashflow['id'], $eCashflowOther['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'seul, un justificatif garde ses deux ex aequo, que rien ne départage');

		$this->match();

		$this->assertEquals([$eCashflow['id'], $eCashflowOther['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'la tâche les lui laisse');

		$eProofOther = $this->readProof($amount);

		$this->match();

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'à deux justificatifs, chacun reçoit une opération');
		$this->assertEquals([$eCashflowOther['id']], $this->getProposed($eProofOther, Suggestion::CASHFLOW), 'et une opération ne va qu\'à un seul');

	}

	/** Une opération rejetée par l'un ne se perd pas en ex aequo chez l'autre. */
	public function testARejectedTwinStaysForTheOther(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat', '2026-10-01');
		$eCashflowOther = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat', '2026-10-01');

		$eProof = $this->readProof($amount);
		$eProofOther = $this->readProof($amount);

		$this->match();

		$cSuggestionOther = SuggestionLib::getByProof($eProofOther);
		$this->assertEquals([$eCashflowOther['id']], $cSuggestionOther->getColumnCollection('cashflow')->getIds(), 'contrôle du décor : une opération chacun');

		SuggestionLib::reject($cSuggestionOther->first());

		$this->match();

		$this->assertEquals([$eCashflowOther['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'l\'opération rejetée par l\'un va à l\'autre');
		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProofOther, Suggestion::CASHFLOW), 'qui cède celle que l\'autre peut prendre');

	}

	public function testAProposalWrittenDuringTheTaskRedoesIt(): void {

		$this->createDispute();

		$lastSuggestion = SuggestionLib::getLastSuggestion();

		// Un justificatif lu pendant la tâche écrit ses propositions par matchProof()
		$this->createDispute();

		$this->assertFalse(SuggestionLib::matchStructure($lastSuggestion), 'une proposition écrite après la lecture du témoin, et pas par la tâche, la fait refaire');
		$this->assertTrue(SuggestionLib::matchStructure(SuggestionLib::getLastSuggestion()), 'témoin : sans écriture extérieure, la répartition tient');

	}

	public function testThePurchaseDateOfTheLabelDecides(): void {

		$amount = $this->getAmount();

		$eCashflowPurchase = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'CB SUPER U 01/10', '2026-10-05');
		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'PRLV SUPER U', '2026-10-03');

		$eProof = $this->readProof($amount);

		$this->assertEquals([$eCashflowPurchase['id']], $this->getProposed($eProof, Suggestion::CASHFLOW), 'l\'achat du 01/10 débité le 05/10 passe devant le prélèvement du 03/10 (R-V2a-8)');

	}

	/**
	 * Deux justificatifs du même montant, le premier du 01/10, le second du 02/10, et deux opérations,
	 * du 01/10 et du 06/10 : l'opération du 01/10 vaut 3 pour les deux, celle du 06/10 vaut 2.
	 */
	private function createDispute(): array {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat du 01/10', '2026-10-01');
		$eCashflowOther = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat du 06/10', '2026-10-06');

		$eProof = $this->readProof($amount);
		$eProofOther = $this->readProof($amount, date: '2026-10-02');

		return [$eProof, $eProofOther, $eCashflow, $eCashflowOther];

	}

	/** Un justificatif déposé puis lu avec ces valeurs. */
	private function readProof(float $amount, ?string $date = self::DATE_PROOF, ?string $currency = 'EUR', \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty(), ?string $nature = NULL, ?string $dueDate = NULL): Proof {

		$eProof = $this->depositOk();

		$this->writeReading($eProof, $amount, $date, $currency, $eThirdParty, $nature, $dueDate);

		return $this->reload($eProof);

	}

	private function writeReading(Proof $eProof, float $amount, ?string $date, ?string $currency = 'EUR', \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty(), ?string $nature = NULL, ?string $dueDate = NULL): void {

		$eProof['reading'] = Proof::READ;
		$eProof['nature'] = $nature;
		$eProof['amount'] = $amount;
		$eProof['date'] = $date;
		$eProof['dueDate'] = $dueDate;
		$eProof['currency'] = $currency;
		$eProof['thirdParty'] = $eThirdParty;

		ProofLib::update($eProof, ['reading', 'nature', 'amount', 'date', 'dueDate', 'currency', 'thirdParty']);

	}

	private function deleteTask(): void {
		\queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->delete();
	}

	private function hasTask(): bool {
		return \queue\Task::model()->whereReference($this->eStructure['id'])->whereAction(MatchLib::TREAT)->whereElement($this->eStructure['id'])->exists();
	}

	private function getCandidate(Proof $eProof): Proof {

		return Proof::model()
			->select(['id', 'createdAt', 'folder', 'attached' => ProofLib::getAttachedSql(), ...SuggestionLib::PROPERTIES])
			->whereId($eProof)
			->get();

	}

	/** Les cibles proposées au justificatif, triées. */
	private function getProposed(Proof $eProof, string $source): array {

		$ids = [];

		foreach(SuggestionLib::getByProof($eProof) as $eSuggestion) {

			if(
				$eSuggestion['status'] === Suggestion::PROPOSED and
				$eSuggestion['source'] === $source
			) {
				$ids[] = match($source) {
					Suggestion::CASHFLOW => $eSuggestion['cashflow']['id'],
					Suggestion::CASH => $eSuggestion['cash']['id'],
					Suggestion::OPERATION => $eSuggestion['hash'],
				};
			}

		}

		sort($ids);

		return $ids;

	}

	/** Parmi ces justificatifs, ceux dont la proposition se rattache d'un geste, triés. */
	private function getAttachable(array $proofs): array {

		$cProof = new \Collection();

		foreach($proofs as $eProof) {
			$cProof[$eProof['id']] = $this->reload($eProof);
		}

		SuggestionLib::fillProofs($cProof);

		$ids = $cProof->find(fn(Proof $eProof) => $eProof['attachable'])->getIds();
		sort($ids);

		return $ids;

	}

	/** Un montant qu'aucune opération, aucune ligne de caisse ni aucune écriture de la structure ne porte, au signe près. */
	private function getAmount(): float {

		do {
			$amount = random_int(100000, 999999) / 100;
		} while(
			\bank\Cashflow::model()->whereAmount('IN', [$amount, -$amount])->exists() or
			\cash\Cash::model()->whereAmountIncludingVat($amount)->exists() or
			\journal\Operation::model()->whereAmount($amount)->exists()
		);

		return $amount;

	}

	private function createThirdParty(): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty();

		$fw = new \FailWatch();

		$eThirdParty->build(\thirdParty\ThirdPartyLib::getPropertiesCreate(), ['name' => 'Quenouille Proposée '.random_int(1000, 9999)]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('tiers du décor refusé : '.json_encode($fw->get())));

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	private function createCash(\cash\Register $eRegister, string $source, string $type, float $amount, string $date): \cash\Cash {

		$eCash = new \cash\Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => $type,
			'source' => $source,
			'amountIncludingVat' => $amount,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
			'description' => 'Ligne du décor des propositions',
		]);

		\cash\CashLib::create($eCash); // Sans build() : il vérifierait le type selon la source et le reflet d'une opération, que le cas pose exprès pour vérifier qu'il n'est jamais proposé.

		return \cash\CashLib::getById($eCash['id']);

	}

	private function match(): void {

		MatchLib::treatByTask(new \queue\Task([
			'reference' => $this->eStructure['id'],
			'element' => $this->eStructure['id'],
			'tries' => 0,
		]));

	}

}
?>
