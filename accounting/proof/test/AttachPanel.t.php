<?php
namespace proof;

/**
 * Ce que prépare le panneau « Rapprocher un justificatif » d'une opération bancaire, d'une ligne de
 * caisse ou d'un groupe d'écritures (demande du 2026-10-15) : sans recherche, il ne liste que
 * les suggestions de la lecture (PA-1) ; le bouton qui élargit la liste ne sert qu'à une recherche
 * (PA-2) ; sans ligne, rien à regarder (PA-3) ni à rattacher (PA-5) ; une recherche sans résultat le
 * dit (PA-4) ; un rattachement retenu n'est pas une sélection.
 *
 * Les pages s'exécutent pour de vrai, et leur donnée se lit sur l'action levée. Tout vit dans la
 * transaction du test.
 *
 * Lancement : dev/test package=proof file=AttachPanel
 */
class AttachPanelTest extends ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';
	const DATE_PROOF = '2026-10-01';

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);

	}

	public function testWithoutSearchOnlyTheProposalsAreListed(): void {

		$amount = $this->getAmount();

		$eCashflowProposed = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'PA-1 opération proposée', '2026-10-02');
		$eCashflowAlone = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$this->getAmount(), 'PA-1 opération sans proposition', '2026-10-02');

		$eProofProposed = $this->readProof($amount, 'pa-propose.pdf');
		$eProofOther = $this->readProof($this->getAmount(), 'pa-autre.pdf');

		$this->connectAuthor();

		$data = $this->open('attachCashflow', ['cashflow' => $eCashflowProposed['id']]);

		$this->assertEquals([$eProofProposed['id']], $data->cSuggestion->getColumnCollection('proof')->getIds(), 'la suggestion de la lecture se propose, et le bouton qui la rattache paraît avec elle (PA-5)');
		$this->assertTrue($data->cProof->empty(), 'aucun autre justificatif ne se propose sans recherche (PA-1)');
		$this->assertFalse($data->hidden, 'sans recherche, pas de bouton pour élargir (PA-2)');
		$this->assertFalse($data->none, 'sans recherche, rien à dire d\'une absence de résultat');

		$data = $this->open('attachCashflow', ['cashflow' => $eCashflowAlone['id']]);

		$this->assertTrue($data->cSuggestion->empty(), 'contrôle du décor : rien de proposé');
		$this->assertTrue($data->cProof->empty(), 'sans suggestion ni recherche, aucune ligne, donc rien à regarder (PA-2, PA-3)');
		$this->assertTrue($data->cLink->empty(), 'rien de rattaché non plus : aucune ligne à cocher, donc pas de bouton (PA-5)');

		$data = $this->open('searchCashflow', ['cashflow' => $eCashflowAlone['id'], 'search' => 'pa-autre']);

		$this->assertEquals([$eProofOther['id']], $data->cProof->getIds(), 'la recherche liste le justificatif cherché');
		$this->assertFalse($data->none, 'un résultat, pas de message');

		$data = $this->open('searchCashflow', ['cashflow' => $eCashflowAlone['id'], 'search' => 'pa-introuvable']);

		$this->assertTrue($data->cProof->empty(), 'contrôle du décor : rien ne correspond');
		$this->assertTrue($data->none, 'une recherche sans résultat le dit (PA-4)');

		$data = $this->open('searchCashflow', ['cashflow' => $eCashflowAlone['id'], 'search' => '']);

		$this->assertTrue($data->cProof->empty(), 'la recherche vidée ne liste plus rien');
		$this->assertFalse($data->none, 'la recherche vidée n\'a plus de message');

	}

	public function testTheSameOnACashLineAndAGroup(): void {

		$eRegister = $this->createRegisterOpen(1000.0);
		$eCash = $this->createCashForProof($eRegister, \cash\Cash::BUY_MANUAL, $this->getAmount(), 'PA-1 ligne de caisse');
		$hash = $this->createOperationGroup($this->getAmount(), 'PA-1 écritures saisies');

		$eProof = $this->readProof($this->getAmount(), 'pa-jumeaux.pdf');

		$this->connectAuthor();

		foreach([
			['attachCash', 'searchCash', ['cash' => $eCash['id']]],
			['attachOperation', 'searchOperation', ['hash' => $hash]],
		] as [$attach, $search, $input]) {

			$data = $this->open($attach, $input);

			$this->assertTrue($data->cProof->empty(), $attach.' : aucun justificatif sans recherche (PA-1)');
			$this->assertFalse($data->hidden, $attach.' : pas de bouton sans recherche (PA-2)');

			$data = $this->open($search, $input + ['search' => 'pa-jumeaux']);

			$this->assertEquals([$eProof['id']], $data->cProof->getIds(), $search.' : la recherche le trouve');

			$data = $this->open($search, $input + ['search' => 'pa-introuvable']);

			$this->assertTrue($data->none, $search.' : une recherche sans résultat le dit (PA-4)');

		}

	}

	public function testTheExpandButtonServesASearch(): void {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$this->getAmount(), 'PA-2 opération', '2026-10-02');

		$eProofAttached = $this->depositOk(name: 'pa-ailleurs.pdf');
		$this->assertTrue($this->attachCashflow($eProofAttached, $this->createBankCashflow(\bank\Cashflow::DEBIT, -$this->getAmount(), 'PA-2 autre opération', '2026-10-02'))->ok(), 'contrôle du décor : rattaché ailleurs');

		$this->connectAuthor();

		$data = $this->open('attachCashflow', ['cashflow' => $eCashflow['id']]);

		$this->assertFalse($data->hidden, 'sans recherche, pas de bouton, même avec un justificatif rattaché ailleurs');

		$data = $this->open('searchCashflow', ['cashflow' => $eCashflow['id'], 'search' => 'pa-ailleurs']);

		$this->assertFalse($data->cProof->offsetExists($eProofAttached['id']), 'la recherche écarte le justificatif rattaché ailleurs');
		$this->assertTrue($data->hidden, 'et le bouton le fait paraître (PA-2)');

		$data = $this->open('searchCashflow', ['cashflow' => $eCashflow['id'], 'search' => 'pa-ailleurs', 'expanded' => '1']);

		$this->assertTrue($data->cProof->offsetExists($eProofAttached['id']), 'élargie, la recherche le montre');
		$this->assertFalse($data->hidden, 'élargie, plus rien de masqué');

	}

	/**
	 * Un rattachement retenu (lot case-verrouillee, signalé le 2026-12-11) reste en tête, coché et éteint, mais sa case
	 * ne poste rien : ce n'est pas une sélection. Le pied ne le compte pas et, sans autre case, n'offre pas un envoi
	 * que la page refuserait (`Proof::attach.empty`). Libre, le même rattachement se compte.
	 *
	 * `createdAt` vaut `NOW()` en base, que l'horloge du test ne fige pas : le cas date lui-même les écritures et le
	 * rapprochement, comme `DetachAllocated.t.php`.
	 */
	public function testALockedLinkIsNotASelection(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Opération au rapprochement retenu', '2026-10-02');

		$eProof = $this->depositOk(name: 'pa-retenu.pdf');
		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'contrôle du décor : le justificatif se rapproche de l\'opération');

		$this->connectAuthor();

		$data = $this->open('attachCashflow', ['cashflow' => $eCashflow['id']]);

		$this->assertEquals(1, $data->cLink->count(), 'libre : la ligne porte le justificatif');
		$this->assertEquals([$eProof['id']], $data->cLinkDetachable->getColumnCollection('proof')->getIds(), 'libre : il se décoche, le pied le compte');

		// Une écriture passée sur l'opération depuis le rapprochement le retient (`Cashflow::acceptDeleteWritten()`)
		$hash = $this->createPurchaseGroup($amount);
		$this->linkCashflow($eCashflow, $hash);

		// Sans CashflowLib : l'attribution écrirait ses propres écritures, et seul compte ici le statut qu'elle pose
		\bank\Cashflow::model()->update($eCashflow, ['status' => \bank\Cashflow::ALLOCATED]);

		// Par le modèle, toutes les lignes du groupe d'un coup : `createdAt` est posé par `NOW()`, l'heure de la base et
		// non celle du test
		\journal\Operation::model()->whereHash($hash)->update(['createdAt' => '2026-10-12 09:00:00']);
		Cashflow::model()->whereProof($eProof)->whereCashflow($eCashflow)->update(['createdAt' => '2026-10-10 12:00:00']);

		$data = $this->open('attachCashflow', ['cashflow' => $eCashflow['id']]);

		$this->assertFalse($data->cLink->first()->acceptDelete(), 'contrôle du décor : l\'écriture passée depuis retient le rapprochement');
		$this->assertEquals(1, $data->cLink->count(), 'retenu : il reste en tête du panneau');
		$this->assertTrue($data->cLinkDetachable->empty(), 'retenu : ce n\'est pas une sélection, le pied ne le compte pas');
		$this->assertTrue($data->cSuggestionChecked->empty(), 'aucune proposition cochée d\'office : rien à envoyer à l\'ouverture');

	}

	private function open(string $page, array $input): \stdClass {

		$action = $this->runPage($page, 'GET', array_map(fn($value) => (string)$value, $input), 'proof/proof');

		$this->assertTrue($action instanceof \ViewAction, $page.' aboutit');

		return \Closure::bind(fn() => $this->data, $action, \ViewAction::class)();

	}

	private function readProof(float $amount, string $name): Proof {

		$eProof = $this->depositOk(name: $name);

		$eProof['reading'] = Proof::READ;
		$eProof['amount'] = $amount;
		$eProof['date'] = self::DATE_PROOF;
		$eProof['currency'] = 'EUR';
		$eProof['thirdParty'] = new \thirdParty\ThirdParty();

		ProofLib::update($eProof, ['reading', 'amount', 'date', 'currency', 'thirdParty']); // Sans build() : la lecture écrite d'un justificatif lu, comme la lecture la pose, que le décor reprend telle quelle.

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

}
?>
