<?php
namespace proof;

/**
 * Ce que les écrans lisent des propositions (lot 2 L2d, bout 2) : les propositions posées sur la liste
 * et sur la fiche, l'indice de la marque d'une opération et d'une ligne de caisse vers la page des
 * rapprochements, les cibles proposées qui sortent de la recherche à la main, le rejet borné au justificatif, et les lignes de la
 * liste qui se rattachent d'un geste.
 *
 * Les propositions se calculent par `ProofLib::update()`, comme dans `Suggestion.t.php`, dont ce
 * fichier reprend la lecture écrite et le tirage des montants. Tout vit dans la transaction du test.
 *
 * Lancement : dev/test package=proof file=SuggestionScreen
 */
class SuggestionScreenTest extends ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';
	const DATE_PROOF = '2026-10-01';

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);

	}

	public function testTheScreensReadTheProposals(): void {

		$amount = $this->getAmount();
		$amountAlone = $this->getAmount();

		$eRegister = $this->createRegisterOpen(1000.0);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat proposé à l\'écran', '2026-10-02');
		$eCash = $this->createCash($eRegister, $amount);

		$eProof = $this->readProof($amount, 'propose-ecran.pdf');
		$eProofAlone = $this->readProof($amountAlone, 'sans-proposition.pdf');

		$cProof = new \Collection([$eProof, $eProofAlone]);
		SuggestionLib::fillProofs($cProof);

		$this->assertEquals(2, $eProof['cSuggestion']->count(), 'la fiche et la liste lisent l\'opération et la ligne de caisse proposées');
		$this->assertEquals(0, $eProofAlone['cSuggestion']->count(), 'un justificatif sans proposition porte une collection vide');

		$eSuggestion = $eProof['cSuggestion']->find(fn(Suggestion $e) => $e['source'] === Suggestion::CASHFLOW)->first();
		$this->assertEquals('Achat proposé à l\'écran', $eSuggestion['cashflow']['memo'], 'le libellé de l\'opération est chargé pour la ligne de la liste');

		$this->assertEquals([$eCashflow['id']], SuggestionLib::getTargetIds($eProof['cSuggestion'], Suggestion::CASHFLOW), 'l\'opération proposée est la cible bancaire');
		$this->assertEquals([$eCash['id']], SuggestionLib::getTargetIds($eProof['cSuggestion'], Suggestion::CASH), 'la ligne de caisse proposée est la cible de caisse');

		$this->assertTrue(SuggestionLib::getChecked($eProof['cSuggestion'])->empty(), 'deux propositions se disputent le montant : aucune n\'est cochée à l\'ouverture');
		$this->assertEquals(1, SuggestionLib::getChecked(SuggestionLib::getProposedByCashflow($eCashflow))->count(), 'une proposition seule est cochée à l\'ouverture');

		$this->connectAs(\structure\Role::FULL);

		$confidences = [];

		foreach($eProof['cSuggestion'] as $eSuggestionProof) {
			$confidences[$eSuggestionProof['source']] = $eSuggestionProof['confidence'];
		}

		$waiting = \preaccounting\ReconciliateLib::getWaitingIds($this->getStructureFull());

		$this->assertTrue(min($confidences) >= \preaccounting\SuggestionLib::CONFIDENCE_MIN, 'contrôle du décor : les deux propositions passent le plancher de la page des rapprochements');

		// Un document n'a qu'une cible sur la page : le justificatif marque l'une des deux, sous l'indice que la fiche lui montre
		$marks = array_filter([
			Suggestion::CASHFLOW => $waiting['cashflow'][$eCashflow['id']] ?? NULL,
			Suggestion::CASH => $waiting['cash'][$eCash['id']] ?? NULL,
		], fn(?int $confidence) => $confidence !== NULL);

		$this->assertEquals(1, count($marks), 'une seule des deux cibles porte la marque');
		$this->assertEquals($confidences[array_key_first($marks)], reset($marks), 'sous l\'indice que la fiche montre pour elle');
		$this->assertEquals(max($confidences), reset($marks), 'et c\'est la plus sûre des deux');
		$this->assertEquals(array_key_first($marks).'-'.(array_key_first($marks) === Suggestion::CASHFLOW ? $eCashflow['id'] : $eCash['id']), $waiting['proof'][$eProof['id']]['target'] ?? NULL, 'la marque du justificatif mène à cette ligne');

		$this->assertEquals([$eProof['id']], SuggestionLib::getProposedByCashflow($eCashflow)->getColumnCollection('proof')->getIds(), 'le panneau ouvert depuis l\'opération lit son justificatif proposé');

	}

	public function testTheProposedLeaveTheSearchByHand(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat sorti de la recherche', '2026-10-02');

		$eProof = $this->readProof($amount, 'sorti-recherche.pdf');

		$search = ProofLib::getSearch('Achat sorti de la recherche');

		$this->assertTrue(CashflowLib::getCandidates($eProof, $search)->offsetExists($eCashflow['id']), 'contrôle du décor : sans exclusion, la recherche trouve l\'opération');
		$this->assertFalse(CashflowLib::getCandidates($eProof, $search, [$eCashflow['id']])->offsetExists($eCashflow['id']), 'l\'opération proposée sort de la recherche à la main de la fiche');

		$this->assertTrue(CashflowLib::getProofs($eCashflow, ProofLib::getSearch('sorti-recherche'))->offsetExists($eProof['id']), 'contrôle du décor : sans exclusion, la recherche trouve le justificatif');
		$this->assertFalse(CashflowLib::getProofs($eCashflow, ProofLib::getSearch('sorti-recherche'), [$eProof['id']])->offsetExists($eProof['id']), 'le justificatif proposé sort de la recherche à la main du panneau de l\'opération');

	}

	public function testARejectionIsBoundedToItsProof(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat rejeté', '2026-10-02');

		$eProof = $this->readProof($amount, 'rejete.pdf');
		$eProofOther = $this->readProof($this->getAmount(), 'autre.pdf');

		$eSuggestion = SuggestionLib::getProposedByCashflow($eCashflow)->first();

		$this->assertTrue(SuggestionLib::getProposedById($eProofOther, $eSuggestion['id'])->empty(), 'une proposition ne se rejette pas depuis un autre justificatif');
		$this->assertTrue(SuggestionLib::getProposedById($eProof, $eSuggestion['id'])->notEmpty(), 'contrôle du décor : elle se lit depuis le sien');

		SuggestionLib::reject(SuggestionLib::getProposedById($eProof, $eSuggestion['id']));

		$this->assertTrue(SuggestionLib::getProposedById($eProof, $eSuggestion['id'])->empty(), 'une proposition rejetée ne se rejette pas deux fois');
		$this->assertEquals(0, SuggestionLib::getProposedByCashflow($eCashflow)->count(), 'l\'opération n\'a plus de justificatif proposé');

	}

	public function testOnlyASoleProposalAttachesFromTheList(): void {

		$amountUnique = $this->getAmount();
		$amountSeveral = $this->getAmount();

		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountUnique, 'Achat de la liste', '2026-10-02');
		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountSeveral, 'Achat partagé un', '2026-10-02');
		// Le même jour : à des dates différentes, seule la plus proche resterait proposée (R-V2a-6)
		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountSeveral, 'Achat partagé deux', '2026-10-02');

		$eProofUnique = $this->readProof($amountUnique, 'liste.pdf');
		$eProofSeveral = $this->readProof($amountSeveral, 'plusieurs.pdf');
		$eProofAlone = $this->readProof($this->getAmount(), 'sans-proposition.pdf');

		$this->assertEquals([$eProofUnique['id']], $this->getAttachable([$eProofUnique, $eProofSeveral, $eProofAlone]), 'seul le justificatif à une proposition porte la case et le bouton ; deux opérations possibles se choisissent sur la fiche');

	}

	public function testTwoProofsSharingATargetDoNotAttachFromTheList(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat disputé', '2026-10-02');

		$eProofFirst = $this->readProof($amount, 'dispute-un.pdf');
		$eProofSecond = $this->readProof($amount, 'dispute-deux.pdf');

		$this->assertEquals(2, SuggestionLib::getProposedByCashflow($eCashflow)->count(), 'contrôle du décor : l\'opération est proposée aux deux justificatifs');
		$this->assertEquals([], $this->getAttachable([$eProofFirst, $eProofSecond]), 'une opération disputée ne se rattache pas d\'un geste');

		$result = SuggestionLib::attachBatch([$eProofFirst['id'], $eProofSecond['id']]);

		$this->assertEquals([], $result['attached'], 'un POST qui les nomme quand même ne rattache rien');
		$this->assertEquals(2, $result['refused'], 'et les compte comme écartés');

		$this->assertTrue($this->attachCashflow($eProofFirst, $eCashflow)->ok(), 'contrôle du décor : le premier se rattache à la main');
		$this->assertEquals([], $this->getAttachable([$eProofSecond]), 'l\'opération justifiée ne se rattache plus d\'un geste au second');

	}

	public function testAnAttachedProofDoesNotAttachFromTheList(): void {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat déjà justifié ailleurs', '2026-10-02');
		$eCashflowOther = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$this->getAmount(), 'Autre achat', '2026-10-02');

		$eProof = $this->readProof($amount, 'deja-rattache.pdf');

		$this->assertTrue($this->attachCashflow($eProof, $eCashflowOther)->ok(), 'contrôle du décor : le justificatif est rattaché à une autre opération');

		// Sans build() : le rattachement purge les propositions du justificatif, et seule une écriture
		// directe pose l'état que le cas éprouve, une proposition restée sur un justificatif rattaché.
		$eSuggestion = new Suggestion([
			'proof' => $eProof,
			'source' => Suggestion::CASHFLOW,
			'cashflow' => $eCashflow,
			'cash' => new \cash\Cash(),
			'status' => Suggestion::PROPOSED,
		]);

		Suggestion::model()->insert($eSuggestion);

		$this->assertEquals([], $this->getAttachable([$eProof]), 'un justificatif déjà rattaché ne se rattache pas une seconde fois d\'un geste');

	}

	/**
	 * La barre de sélection de la page des rapprochements prend les justificatifs cochés par leur
	 * proposition : chacun se rapproche de l'opération que la page lui donne, ou s'écarte.
	 */
	public function testTheReconciliationBatchAttachesAndRejectsProposals(): void {

		$amountAttached = $this->getAmount();
		$amountRejected = $this->getAmount();

		$eCashflowAttached = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountAttached, 'Achat rapproché en lot', '2026-10-02');
		$eCashflowRejected = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountRejected, 'Achat écarté en lot', '2026-10-02');

		$eProofAttached = $this->readProof($amountAttached, 'lot-rapproche.pdf');
		$eProofRejected = $this->readProof($amountRejected, 'lot-ecarte.pdf');

		$eSuggestionAttached = SuggestionLib::getProposedByCashflow($eCashflowAttached)->first();
		$eSuggestionRejected = SuggestionLib::getProposedByCashflow($eCashflowRejected)->first();

		$cSuggestion = SuggestionLib::getProposedByIds([$eSuggestionAttached['id']]);

		[$cProofCashflow, $cProofCash, $cProofOperation] = SuggestionLib::buildLinks($cSuggestion);

		$this->assertEquals([$eCashflowAttached['id']], $cProofCashflow->getColumnCollection('cashflow')->getIds(), 'la proposition cochée demande le rattachement de son opération');
		$this->assertTrue($cProofCash->empty() and $cProofOperation->empty(), 'et rien d\'autre');

		ProofLib::attach($cProofCashflow, $cProofCash, $cProofOperation);

		$this->assertTrue(Cashflow::model()->whereProof($eProofAttached)->whereCashflow($eCashflowAttached)->exists(), 'le justificatif est rapproché de son opération');

		SuggestionLib::rejectCollection(SuggestionLib::getProposedByIds([$eSuggestionRejected['id']]));

		$this->assertEquals(0, SuggestionLib::getProposedByCashflow($eCashflowRejected)->count(), 'l\'opération écartée n\'a plus de justificatif proposé');
		$this->assertFalse(Cashflow::model()->whereProof($eProofRejected)->exists(), 'et rien ne s\'est rattaché');

		$this->assertTrue(SuggestionLib::getProposedByIds([$eSuggestionAttached['id'], $eSuggestionRejected['id']])->empty(), 'une proposition fermée ne repasse pas par la barre');
		$this->assertTrue(SuggestionLib::getProposedByIds([])->empty(), 'une barre sans justificatif coché n\'en lit aucun');

	}

	/**
	 * Un rattachement que la recherche avait proposé garde sa proposition, marquée acceptée, qu'il vienne
	 * de « Rattacher » ou du panneau ; un rattachement à une autre cible l'efface comme avant. Détacher
	 * l'opération refuse la proposition acceptée, comme une proposition jamais acceptée.
	 */
	public function testAnAcceptedProposalStaysUntilDetached(): void {

		$amountAccepted = $this->getAmount();
		$amountPanel = $this->getAmount();
		$amountManual = $this->getAmount();

		$eCashflowAccepted = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountAccepted, 'Achat accepté', '2026-10-02');
		$eCashflowPanel = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountPanel, 'Achat coché au panneau', '2026-10-02');
		$eCashflowManual = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountManual, 'Achat proposé, non retenu', '2026-10-02');
		$eCashflowOther = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$this->getAmount(), 'Achat choisi à la main', '2026-10-02');

		$eProofAccepted = $this->readProof($amountAccepted, 'propose-accepte.pdf');
		$eProofPanel = $this->readProof($amountPanel, 'propose-panneau.pdf');
		$eProofManual = $this->readProof($amountManual, 'propose-main.pdf');

		$cSuggestion = SuggestionLib::getProposedByIds([SuggestionLib::getProposedByCashflow($eCashflowAccepted)->first()['id']]);

		[$cProofCashflow, $cProofCash, $cProofOperation] = SuggestionLib::buildLinks($cSuggestion);
		ProofLib::attach($cProofCashflow, $cProofCash, $cProofOperation);

		$this->attachCashflow($eProofPanel, $eCashflowPanel)->validate();
		$this->attachCashflow($eProofManual, $eCashflowOther)->validate();

		$this->assertEquals([Suggestion::ACCEPTED], SuggestionLib::getByProof($eProofAccepted)->getColumn('status'), 'la proposition acceptée reste, et elle seule');
		$this->assertEquals([Suggestion::ACCEPTED], SuggestionLib::getByProof($eProofPanel)->getColumn('status'), 'cochée au panneau, aussi');
		$this->assertTrue(SuggestionLib::getByProof($eProofManual)->empty(), 'rattachée ailleurs à la main, la proposition s\'efface comme avant');

		foreach([$eProofAccepted, $eProofPanel, $eProofManual] as $eProof) {
			\company\ProofRegisterLib::synchronizeStructure($this->eStructure, $eProof['id']);
		}

		$this->assertTrue($this->getSuggestionAccepted($eProofAccepted), 'le registre dit le rattachement fait en acceptant');
		$this->assertFalse($this->getSuggestionAccepted($eProofManual), 'et pas celui fait à la main');

		CashflowLib::delete(Cashflow::model()
			->select(['id', 'proof', 'cashflow'])
			->whereProof($eProofAccepted)
			->get());

		$this->assertEquals([Suggestion::REJECTED], SuggestionLib::getByProof($eProofAccepted)->getColumn('status'), 'détachée, la proposition acceptée est refusée');

		\company\ProofRegisterLib::synchronizeStructure($this->eStructure, $eProofAccepted['id']);

		$this->assertFalse($this->getSuggestionAccepted($eProofAccepted), 'et le registre ne la compte plus');

	}

	private function getSuggestionAccepted(Proof $eProof): bool {

		return \company\ProofRegister::model()
			->select('suggestionAccepted')
			->whereStructure($this->eStructure)
			->whereProof($eProof['id'])
			->getValue('suggestionAccepted');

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

	private function readProof(float $amount, string $name): Proof {

		$eProof = $this->depositOk(name: $name);

		$eProof['reading'] = Proof::READ;
		$eProof['amount'] = $amount;
		$eProof['date'] = self::DATE_PROOF;
		$eProof['currency'] = 'EUR';
		$eProof['thirdParty'] = new \thirdParty\ThirdParty();

		ProofLib::update($eProof, ['reading', 'amount', 'date', 'currency', 'thirdParty']);

		return $this->reload($eProof);

	}

	/** Un montant qu'aucune opération ni aucune ligne de caisse de la structure ne porte, au signe près. */
	private function getAmount(): float {

		do {
			$amount = random_int(100000, 999999) / 100;
		} while(
			\bank\Cashflow::model()->whereAmount('IN', [$amount, -$amount])->exists() or
			\cash\Cash::model()->whereAmountIncludingVat($amount)->exists()
		);

		return $amount;

	}

	private function createCash(\cash\Register $eRegister, float $amount): \cash\Cash {

		$eCash = new \cash\Cash([
			'register' => $eRegister,
			'date' => '2026-10-02',
			'type' => \cash\Cash::DEBIT,
			'source' => \cash\Cash::BUY_MANUAL,
			'amountIncludingVat' => $amount,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
			'description' => 'Ligne du décor des écrans de proposition',
		]);

		\cash\CashLib::create($eCash); // Sans build() : il demanderait les comptes et la TVA d'un achat saisi, que le cas n'éprouve pas.

		return $eCash;

	}

}
?>
