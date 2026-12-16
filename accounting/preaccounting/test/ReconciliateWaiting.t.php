<?php
namespace preaccounting;

/**
 * Ce que la page unique des rapprochements, les marques des listes et les comptes des boutons lisent de
 * `ReconciliateLib` : une seule répartition, où chaque opération et chaque ligne de caisse reçoit au plus
 * un document et chaque document au plus une cible, sans groupe d'écritures ni proposition sous le
 * plancher, et dans l'ordre exact du plan. La marque d'un justificatif mène à la ligne que la page lui
 * donne, et le nombre de requêtes ne dépend pas du volume.
 *
 * Les propositions de justificatifs se calculent par `ProofLib::update()`, comme dans
 * `proof/test/SuggestionScreen.t.php`, dont ce fichier reprend la lecture écrite et le tirage des
 * montants. Les suggestions de la préaccounting se posent telles quelles, comme dans
 * `ReconciliateDeduplicate.t.php`, pour choisir leur indice et leur poids. Tout vit dans la transaction
 * du test, et les assertions ne lisent que les lignes du décor : la structure de référence peut porter
 * ses propres propositions.
 *
 * Lancement : dev/test package=preaccounting file=ReconciliateWaiting
 */
class ReconciliateWaitingTest extends \proof\ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';
	const DATE_PROOF = '2026-10-01';

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);
		$this->connectAs(\structure\Role::FULL);

	}

	/**
	 * Le cas dur : une facture et un justificatif sur la même opération, qui ne paraît qu'une fois, sous le
	 * plus sûr des deux. L'autre document n'a plus de place : il n'est ni sur la page ni marqué.
	 */
	public function testAnOperationTakesOneDocument(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat sur facture et justificatif', '2026-10-02');
		$eProof = $this->readProof($amount, 'facture-et-justificatif.pdf');
		$eSuggestion = $this->createSuggestion($eCashflow, confidence: 2, weight: 100);

		$confidence = $this->getProofConfidence($eProof);

		if($this->assertDecorPresent($confidence === 3, 'un justificatif proposé à l\'indice 3, montant et date du lendemain') === FALSE) {
			return;
		}

		$waiting = ReconciliateLib::getWaitingIds($this->getStructureFull());

		$this->assertEquals(3, $waiting['cashflow'][$eCashflow['id']] ?? NULL, 'l\'opération prend le plus sûr des deux, le justificatif');
		$this->assertEquals(['confidence' => 3, 'target' => 'cashflow-'.$eCashflow['id']], $waiting['proof'][$eProof['id']] ?? NULL, 'le justificatif est sur la page, à la ligne de l\'opération');
		$this->assertFalse(in_array($eSuggestion['id'], ReconciliateLib::getSuggestionIds($this->getStructureFull()), TRUE), 'la facture n\'a plus de place, et le bouton des ventes ne la compte pas');

		$cCashflow = ReconciliateLib::getWaiting($this->getStructureFull())['cCashflow'];

		$this->assertEquals(1, $cCashflow->find(fn(\bank\Cashflow $e) => $e->is($eCashflow))->count(), 'l\'opération ne paraît qu\'une fois');

		$eCashflowPage = $cCashflow[$eCashflow['id']];

		$this->assertEquals(3, $eCashflowPage['reconciliateConfidence'], 'la page lit le même indice que la marque');
		$this->assertTrue($eCashflowPage['cSuggestionPreaccounting']->empty(), 'la suggestion de la préaccounting n\'est pas sous l\'opération');
		$this->assertEquals([$eProof['id']], $eCashflowPage['cSuggestionProof']->getColumnCollection('proof')->getIds(), 'le justificatif seul l\'est');
		$this->assertEquals($amount, $eCashflowPage['cSuggestionProof']->first()['proof']['amount'], 'la proposition porte son justificatif entier, que la ligne de la page montre en vis-à-vis');

		$eSuggestionFour = $this->createSuggestion($eCashflow, confidence: 4, weight: 100);

		$waiting = ReconciliateLib::getWaitingIds($this->getStructureFull());

		$this->assertEquals(4, $waiting['cashflow'][$eCashflow['id']] ?? NULL, 'une facture plus sûre que le justificatif prend l\'opération');
		$this->assertFalse(array_key_exists($eProof['id'], $waiting['proof']), 'le justificatif évincé quitte la page et le bouton');

		$eCashflowPage = ReconciliateLib::getWaiting($this->getStructureFull())['cCashflow'][$eCashflow['id']];

		$this->assertEquals([$eSuggestionFour['id']], $eCashflowPage['cSuggestionPreaccounting']->getIds(), 'la facture la plus sûre est seule sous l\'opération');
		$this->assertTrue($eCashflowPage['cSuggestionProof']->empty(), 'le justificatif n\'y est plus');

	}

	/**
	 * Deux opérations de même montant et trois justificatifs qui leur vont à toutes deux : chaque opération
	 * reçoit un justificatif, chacun un autre, et le troisième reste sans place, donc sans marque.
	 */
	public function testThreeProofsForTwoOperations(): void {

		$amount = $this->getAmount();

		$eCashflowFirst = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Premier ticket', '2026-10-02');
		$eCashflowSecond = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Second ticket', '2026-10-02');

		$cProof = new \Collection();

		foreach(['ticket-1.pdf', 'ticket-2.pdf', 'ticket-3.pdf'] as $name) {
			$eProof = $this->readProof($amount, $name);
			$cProof[$eProof['id']] = $eProof;
		}

		$waiting = ReconciliateLib::getWaitingIds($this->getStructureFull());

		$targets = [];

		foreach($cProof as $eProof) {
			if(array_key_exists($eProof['id'], $waiting['proof'])) {
				$targets[] = $waiting['proof'][$eProof['id']]['target'];
			}
		}

		sort($targets);

		$expected = ['cashflow-'.$eCashflowFirst['id'], 'cashflow-'.$eCashflowSecond['id']];
		sort($expected);

		$this->assertEquals($expected, $targets, 'deux justificatifs sur la page, un par opération');

		\proof\ProofLib::fillList($cProof, \proof\ProofLib::getSearch(''), \proof\FolderLib::getAll(), $waiting['proof']);

		$this->assertEquals(1, $cProof->find(fn(\proof\Proof $e) => $e['reconciliateWaiting'] === NULL)->count(), 'le troisième justificatif n\'a pas de marque');

	}

	/**
	 * La page entière : un seul document par ligne, un document jamais sur deux lignes, et les lignes par
	 * indice décroissant, ce qui en fait des groupes de 5 à 2.
	 */
	public function testThePageGivesOneDocumentPerLine(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eRegister = $this->createRegisterOpen(1000.0);

		$this->createPairs($eRegister);
		$this->createPairs($eRegister);

		$page = ReconciliateLib::getWaiting($this->getStructureFull());

		$confidences = [];
		$documents = [];

		foreach([$page['cCashflow'], $page['cCash']] as $cElement) {

			foreach($cElement as $eElement) {

				$this->assertEquals(1, $eElement['cSuggestionPreaccounting']->count() + $eElement['cSuggestionProof']->count(), 'un seul document sous la ligne '.$eElement['id']);

				$confidences[] = $eElement['reconciliateConfidence'];

				foreach($eElement['cSuggestionPreaccounting'] as $eSuggestion) {
					$documents[] = SuggestionLib::getDocumentKey($eSuggestion);
				}

				foreach($eElement['cSuggestionProof'] as $eSuggestionProof) {
					$documents[] = 'proof-'.$eSuggestionProof['proof']['id'];
				}

			}

		}

		$this->assertEquals(count($documents), count(array_unique($documents)), 'aucun document sur deux lignes');

		$cashflowConfidences = array_slice($confidences, 0, $page['cCashflow']->count());
		$cashflowSorted = $cashflowConfidences;
		rsort($cashflowSorted);

		$this->assertEquals($cashflowSorted, $cashflowConfidences, 'les opérations vont par indice décroissant');
		$this->assertTrue($confidences === [] or (min($confidences) >= SuggestionLib::CONFIDENCE_MIN and max($confidences) <= 5), 'les indices vont de 5 à 2');

	}

	/**
	 * Les onglets de la page : chacun ne charge que ses lignes, ventes ou justificatifs, et tous se comptent
	 * sur la même répartition, quel que soit l'onglet ouvert.
	 */
	public function testEachSourceLoadsItsLines(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eRegister = $this->createRegisterOpen(1000.0);

		$this->createPairs($eRegister);

		$all = ReconciliateLib::getWaiting($this->getStructureFull());
		$sale = ReconciliateLib::getWaiting($this->getStructureFull(), 'sale');
		$purchase = ReconciliateLib::getWaiting($this->getStructureFull(), 'purchase');
		$proof = ReconciliateLib::getWaiting($this->getStructureFull(), 'proof');

		$this->assertEquals($all['counts'], $sale['counts'], 'les comptes ne dépendent pas de l\'onglet ouvert');
		$this->assertEquals($all['counts'], $purchase['counts'], 'ni sur les achats');
		$this->assertEquals($all['counts'], $proof['counts'], 'ni sur les justificatifs');
		$this->assertEquals($all['counts']['all'], $all['counts']['sale'] + $all['counts']['purchase'] + $all['counts']['proof'], 'tout, ce sont les ventes, les achats et les justificatifs');
		$this->assertEquals($all['counts']['all'], $all['cCashflow']->count() + $all['cCash']->count(), 'une ligne par paire');

		$this->assertEquals($all['counts']['sale'], $sale['cCashflow']->count() + $sale['cCash']->count(), 'les ventes chargent leurs lignes');
		$this->assertEquals(0, $sale['cCash']->count(), 'aucune ligne de caisse sous les ventes');
		$this->assertTrue($sale['cCashflow']->find(fn(\bank\Cashflow $e) => $e['cSuggestionProof']->notEmpty())->empty(), 'aucun justificatif sous les ventes');
		$this->assertTrue($sale['cCashflow']->find(fn(\bank\Cashflow $e) => $e['cSuggestionPreaccounting']->first()->isPurchase())->empty(), 'aucun achat sous les ventes');

		$this->assertEquals($all['counts']['purchase'], $purchase['cCashflow']->count() + $purchase['cCash']->count(), 'les achats chargent leurs lignes');
		$this->assertEquals(0, $purchase['cCash']->count(), 'aucune ligne de caisse sous les achats');
		$this->assertTrue($purchase['cCashflow']->find(fn(\bank\Cashflow $e) => $e['cSuggestionProof']->notEmpty() or $e['cSuggestionPreaccounting']->first()->isPurchase() === FALSE)->empty(), 'rien que des achats sous les achats');

		$this->assertEquals($all['counts']['proof'], $proof['cCashflow']->count() + $proof['cCash']->count(), 'les justificatifs chargent leurs lignes');
		$this->assertTrue($proof['cCashflow']->find(fn(\bank\Cashflow $e) => $e['cSuggestionPreaccounting']->notEmpty())->empty(), 'ni vente ni achat sous les justificatifs');

		$this->assertTrue($all['counts']['sale'] > 0 and $all['counts']['purchase'] > 0 and $all['counts']['proof'] > 0, 'contrôle du décor : une vente, un achat et des justificatifs');

	}

	/** Une suggestion que l'arbitrage écarte, parce que son document va à une opération plus sûre. */
	public function testAnArbitratedSuggestionDoesNotCome(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing();

		$eCashflowHigh = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$this->getAmount(), 'Paiement retenu', '2026-10-02');
		$eCashflowLow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$this->getAmount(), 'Paiement écarté', '2026-10-02');

		$this->createSuggestion($eCashflowHigh, confidence: 3, weight: 100, eInvoicing: $eInvoicing);
		$this->createSuggestion($eCashflowLow, confidence: 2, weight: 100, eInvoicing: $eInvoicing);

		$waiting = ReconciliateLib::getWaitingIds($this->getStructureFull());

		$this->assertEquals(3, $waiting['cashflow'][$eCashflowHigh['id']] ?? NULL, 'l\'opération retenue par l\'arbitrage est sur la page');
		$this->assertFalse(array_key_exists($eCashflowLow['id'], $waiting['cashflow']), 'l\'opération dont le document va ailleurs n\'y est pas');
		$this->assertFalse(ReconciliateLib::getWaiting($this->getStructureFull())['cCashflow']->offsetExists($eCashflowLow['id']), 'ni dans la page');

	}

	/**
	 * Sous l'indice 2, une proposition n'est pas faite (tranché le 28/10) : ni l'opération ni le
	 * justificatif n'ont de clé. Un groupe d'écritures n'a pas d'opération pour pivot : il reste sur la
	 * fiche.
	 */
	public function testNeitherAProposalUnderTheFloorNorAGroupComes(): void {

		$amountFloor = $this->getAmount();
		$amountGroup = $this->getAmount();

		// Vingt jours plus tard, la date ne compte plus : seul le montant donne son point
		$eCashflowFloor = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountFloor, 'Achat lointain', '2026-10-21');
		$eProofFloor = $this->readProof($amountFloor, 'sous-le-plancher.pdf');

		$this->createOperationGroup($amountGroup, 'Achat saisi à la main', '2026-10-03');
		$eProofGroup = $this->readProof($amountGroup, 'groupe.pdf');

		$cProof = new \Collection([$eProofFloor['id'] => $eProofFloor, $eProofGroup['id'] => $eProofGroup]);
		\proof\SuggestionLib::fillProofs($cProof);

		if(
			$this->assertDecorPresent($eProofFloor['cSuggestion']->count() === 1 and $eProofFloor['cSuggestion']->first()['confidence'] < SuggestionLib::CONFIDENCE_MIN, 'une opération proposée sous l\'indice 2') === FALSE or
			$this->assertDecorPresent($eProofGroup['cSuggestion']->contains(fn(\proof\Suggestion $e) => $e['source'] === \proof\Suggestion::OPERATION), 'un groupe d\'écritures proposé') === FALSE
		) {
			return;
		}

		$waiting = ReconciliateLib::getWaitingIds($this->getStructureFull());

		$this->assertFalse(array_key_exists($eCashflowFloor['id'], $waiting['cashflow']), 'une opération dont la seule proposition est sous 2 n\'a pas de clé');
		$this->assertFalse(array_key_exists($eProofFloor['id'], $waiting['proof']), 'son justificatif non plus');
		$this->assertFalse(array_key_exists($eProofGroup['id'], $waiting['proof']), 'un justificatif proposé à un groupe d\'écritures n\'est pas sur la page');

	}

	/**
	 * Une facture électronique d'achat reçue a sa suggestion comme une vente, mais va sous son propre
	 * onglet, ni parmi les ventes ni parmi les justificatifs : l'onglet des ventes et le bouton de la liste
	 * des factures ne montrent que des ventes. Le décor : une vente réglée par un paiement de facture, une
	 * facture électronique émise et une facture électronique d'achat, chacune sur son opération.
	 */
	public function testAPurchaseInvoicingHasItsOwnTab(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$countBefore = SuggestionLib::countWaiting($this->getStructureFull());
		$countsBefore = ReconciliateLib::getWaiting($this->getStructureFull())['counts'];

		$amountSale = $this->getAmount();
		$eCashflowSale = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amountSale, 'Règlement d\'une vente', '2026-10-02');
		$eSuggestionSale = $this->createSuggestionForInvoice($eCashflowSale, $this->createSellingInvoice($amountSale));

		$eCashflowInvoicingSale = $this->createBankCashflow(\bank\Cashflow::CREDIT, $this->getAmount(), 'Règlement d\'une facture émise', '2026-10-02');
		$eSuggestionInvoicingSale = $this->createSuggestion($eCashflowInvoicingSale, confidence: 3, weight: 100, eInvoicing: $this->createInvoicing(\invoicing\Invoicing::OUT));

		$eCashflowPurchase = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$this->getAmount(), 'Prélèvement d\'un fournisseur', '2026-10-02');
		$eSuggestionPurchase = $this->createSuggestion($eCashflowPurchase, confidence: 5, weight: 100, eInvoicing: $this->createInvoicing(\invoicing\Invoicing::IN));

		$all = ReconciliateLib::getWaiting($this->getStructureFull());
		$sale = ReconciliateLib::getWaiting($this->getStructureFull(), 'sale');
		$purchase = ReconciliateLib::getWaiting($this->getStructureFull(), 'purchase');
		$proof = ReconciliateLib::getWaiting($this->getStructureFull(), 'proof');

		foreach([$eCashflowSale, $eCashflowInvoicingSale, $eCashflowPurchase] as $eCashflow) {
			if($this->assertDecorPresent($all['cCashflow']->offsetExists($eCashflow['id']), 'l\'opération '.$eCashflow['memo'].' sur la page') === FALSE) {
				return;
			}
		}

		$this->assertEquals([$eSuggestionSale['id']], $sale['cCashflow'][$eCashflowSale['id']]['cSuggestionPreaccounting']->getIds(), 'le paiement d\'une vente est sous les ventes');
		$this->assertEquals([$eSuggestionInvoicingSale['id']], $sale['cCashflow'][$eCashflowInvoicingSale['id']]['cSuggestionPreaccounting']->getIds(), 'la facture électronique émise est sous les ventes');
		$this->assertFalse($sale['cCashflow']->offsetExists($eCashflowPurchase['id']), 'la facture électronique d\'achat n\'est pas sous les ventes');

		$this->assertEquals([$eSuggestionPurchase['id']], $purchase['cCashflow']->offsetExists($eCashflowPurchase['id']) ? $purchase['cCashflow'][$eCashflowPurchase['id']]['cSuggestionPreaccounting']->getIds() : [], 'elle est sous les achats');
		$this->assertFalse($purchase['cCashflow']->offsetExists($eCashflowSale['id']) or $purchase['cCashflow']->offsetExists($eCashflowInvoicingSale['id']), 'aucune vente sous les achats');
		$this->assertFalse($proof['cCashflow']->offsetExists($eCashflowPurchase['id']), 'ni sous les justificatifs');

		$this->assertEquals($countsBefore['sale'] + 2, $all['counts']['sale'], 'l\'onglet des ventes compte les deux ventes');
		$this->assertEquals($countsBefore['purchase'] + 1, $all['counts']['purchase'], 'l\'onglet des achats compte l\'achat');
		$this->assertEquals($countsBefore['proof'], $all['counts']['proof'], 'l\'onglet des justificatifs ne le compte pas');
		$this->assertEquals($countBefore + 2, SuggestionLib::countWaiting($this->getStructureFull()), 'le bouton des factures compte les deux ventes, et non l\'achat');
		$this->assertEquals($all['counts']['sale'], SuggestionLib::countWaiting($this->getStructureFull()), 'le bouton des factures et l\'onglet des ventes disent le même nombre');
		$this->assertEquals(3, count(array_intersect([$eSuggestionSale['id'], $eSuggestionInvoicingSale['id'], $eSuggestionPurchase['id']], ReconciliateLib::getSuggestionIds($this->getStructureFull()))), 'la notification d\'un relevé compte ventes et achats');

	}

	/** Une structure sans justificatifs garde la page de la préaccounting seule (PU-7). */
	public function testWithoutProofsOnlyThePreaccountingComes(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$amount = $this->getAmount();

		$eCashflowProof = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat justifié', '2026-10-02');
		$this->readProof($amount, 'sans-acces.pdf');

		$eCashflowInvoice = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$this->getAmount(), 'Paiement de facture', '2026-10-02');
		$this->createSuggestion($eCashflowInvoice, confidence: 3, weight: 100);

		if($this->assertDecorPresent(array_key_exists($eCashflowProof['id'], ReconciliateLib::getWaitingIds($this->getStructureFull())['cashflow']), 'avec les justificatifs, l\'opération justifiée est sur la page') === FALSE) {
			return;
		}

		$this->connectAs(\structure\Role::DENIED);

		if($this->assertDecorPresent($this->getStructureFull()->canProof() === FALSE, 'un membre sans accès aux justificatifs') === FALSE) {
			return;
		}

		$waiting = ReconciliateLib::getWaitingIds($this->getStructureFull());

		$this->assertEquals([], $waiting['proof'], 'aucun justificatif');
		$this->assertEquals([], $waiting['cash'], 'aucune ligne de caisse, que seuls les justificatifs proposent');
		$this->assertFalse(array_key_exists($eCashflowProof['id'], $waiting['cashflow']), 'l\'opération proposée à un justificatif seulement n\'y est pas');
		$this->assertEquals(3, $waiting['cashflow'][$eCashflowInvoice['id']] ?? NULL, 'l\'opération de la préaccounting y est');

	}

	/**
	 * Le compte du bouton de la banque et celui des justificatifs sont ceux des entrées de la page, et la
	 * marque d'un justificatif sur sa ligne (`fillListAfterLinks()`) lit la règle de la page.
	 */
	public function testTheCountsAndTheMarksReadThePage(): void {

		$eRegister = $this->createRegisterOpen(1000.0);

		$amountCashflow = $this->getAmount();
		$amountCash = $this->getAmount();
		$amountFloor = $this->getAmount();

		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountCashflow, 'Achat de la page', '2026-10-02');
		$this->createCash($eRegister, $amountCash, '2026-10-02');
		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amountFloor, 'Achat lointain', '2026-10-21');

		$cProof = new \Collection();

		foreach([
			[$amountCashflow, 'page-banque.pdf'],
			[$amountCash, 'page-caisse.pdf'],
			[$amountFloor, 'sous-le-plancher.pdf'],
			[$this->getAmount(), 'sans-proposition.pdf'],
		] as [$amount, $name]) {
			$eProof = $this->readProof($amount, $name);
			$cProof[$eProof['id']] = $eProof;
		}

		$waiting = ReconciliateLib::getWaitingIds($this->getStructureFull());

		\proof\ProofLib::fillList($cProof, \proof\ProofLib::getSearch(''), \proof\FolderLib::getAll(), $waiting['proof']);

		$this->assertEquals(2, $cProof->find(fn(\proof\Proof $e) => $e['reconciliateWaiting'] !== NULL)->count(), 'contrôle du décor : deux justificatifs marqués, sur une opération et sur une ligne de caisse');

		$page = ReconciliateLib::getWaiting($this->getStructureFull());

		foreach($cProof as $eProof) {

			if($eProof['reconciliateWaiting'] === NULL) {
				continue;
			}

			[$type, $id] = explode('-', $eProof['reconciliateWaiting']['target']);
			$cElement = ($type === 'cashflow') ? $page['cCashflow'] : $page['cCash'];

			$this->assertTrue(
				$cElement->offsetExists((int)$id) and $cElement[(int)$id]['cSuggestionProof']->getColumnCollection('proof')->getIds() === [$eProof['id']],
				'la marque de '.$eProof['fileName'].' mène à la ligne de la page qui le porte'
			);

		}

		$proofs = [];

		foreach([$page['cCashflow'], $page['cCash']] as $cElement) {
			foreach($cElement as $eElement) {
				$proofs = array_merge($proofs, $eElement['cSuggestionProof']->getColumnCollection('proof')->getIds());
			}
		}

		$this->assertEquals(count($waiting['cashflow']), $page['cCashflow']->count(), 'le bouton de la banque compte les opérations de la page');
		$this->assertEquals(count($waiting['cash']), $page['cCash']->count(), 'les lignes de caisse de la page sont celles qui portent la marque');
		$this->assertEquals(count($waiting['proof']), count(array_unique($proofs)), 'le bouton des justificatifs compte les justificatifs distincts de la page');

	}

	/**
	 * Un justificatif rangé garde ses propositions, qui servent à sa fiche, mais n'attend plus rien : ni
	 * marque sur sa ligne, ni place sur la page, ni compte sur le bouton.
	 */
	public function testAStoredProofLeavesThePage(): void {

		$amount = $this->getAmount();

		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat rangé', '2026-10-02');

		$eProof = $this->readProof($amount, 'range.pdf');

		if($this->assertDecorPresent($this->getProofConfidence($eProof) !== NULL, 'contrôle du décor : le justificatif a une proposition avant d\'être rangé') === FALSE) {
			return;
		}

		\proof\ProofLib::updateFolderBatch(\proof\ProofLib::getByIds([$eProof['id']], index: 'id'), ['folder' => \proof\Proof::INSURANCE]);

		$this->assertTrue($this->getProofConfidence($eProof) !== NULL, 'rangé, il garde sa proposition');

		$cProof = \proof\ProofLib::getByIds([$eProof['id']], index: 'id');

		\proof\ProofLib::fillList($cProof, \proof\ProofLib::getSearch(''), \proof\FolderLib::getAll(), ReconciliateLib::getWaitingIds($this->getStructureFull())['proof']);

		$this->assertEquals(NULL, $cProof[$eProof['id']]['reconciliateWaiting'], 'sa ligne ne porte pas de marque');
		$this->assertFalse(array_key_exists($eProof['id'], ReconciliateLib::getWaitingIds($this->getStructureFull())['proof']), 'la page et le bouton l\'écartent');

	}

	/**
	 * Sorti de son dossier, le justificatif retrouve ses propositions : la réponse du geste lui rend sa
	 * marque et redonne au bouton son contenu, ce qui suppose un bouton rendu même à zéro.
	 */
	public function testAProofTakenOutOfItsFolderComesBack(): void {

		$amount = $this->getAmount();

		$this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat sorti du dossier', '2026-10-02');

		$eProof = $this->readProof($amount, 'sorti.pdf');

		if($this->assertDecorPresent($this->getProofConfidence($eProof) !== NULL, 'contrôle du décor : le justificatif a une proposition') === FALSE) {
			return;
		}

		\proof\ProofLib::updateFolderBatch(\proof\ProofLib::getByIds([$eProof['id']], index: 'id'), ['folder' => \proof\Proof::INSURANCE]);

		$waitingBefore = ReconciliateLib::getWaitingIds($this->getStructureFull());

		\proof\ProofLib::updateFolderBatch(\proof\ProofLib::getByIds([$eProof['id']], index: 'id'), ['folder' => '']);

		$waitingAfter = ReconciliateLib::getWaitingIds($this->getStructureFull());

		$this->assertTrue(array_key_exists($eProof['id'], $waitingAfter['proof']), 'sorti de son dossier, il revient dans la répartition');

		$refresh = [];

		foreach(\preaccounting\ReconciliateUi::getRefresh($this->getStructureFull(), $waitingBefore, $waitingAfter) as [$selector, $html]) {
			$refresh[$selector] = $html;
		}

		$this->assertTrue(($refresh['#reconciliate-tag-proof-'.$eProof['id']] ?? NULL) !== NULL, 'la réponse remplit sa marque');
		$this->assertTrue(($refresh['#reconciliate-link-proof'] ?? NULL) !== NULL, 'la réponse remplit le bouton, qu\'elle démasque');

	}

	/**
	 * Indice décroissant, puis la préaccounting par poids décroissant, puis les justificatifs par écart de
	 * dates croissant : un poids et un écart ne se comparent jamais.
	 */
	public function testThePageFollowsTheExactOrder(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eCashflowFour = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$this->getAmount(), 'Facture à 4', '2026-10-02');
		$eCashflowHeavy = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$this->getAmount(), 'Facture à 3, lourde', '2026-10-02');
		$eCashflowLight = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$this->getAmount(), 'Facture à 3, légère', '2026-10-02');
		$eCashflowTwo = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$this->getAmount(), 'Facture à 2', '2026-10-02');

		$this->createSuggestion($eCashflowFour, confidence: 4, weight: 0);
		$this->createSuggestion($eCashflowHeavy, confidence: 3, weight: 200);
		$this->createSuggestion($eCashflowLight, confidence: 3, weight: 100);
		$this->createSuggestion($eCashflowTwo, confidence: 2, weight: 10);

		// Le lendemain, montant et date doublée : 3 ; à deux et cinq jours, montant et date : 2
		$eCashflowProofThree = $this->createProposedCashflow('2026-10-02');
		$eCashflowProofNear = $this->createProposedCashflow('2026-10-03');
		$eCashflowProofFar = $this->createProposedCashflow('2026-10-06');

		$expected = [
			$eCashflowFour['id'] => 4,
			$eCashflowHeavy['id'] => 3,
			$eCashflowLight['id'] => 3,
			$eCashflowProofThree['id'] => 3,
			$eCashflowTwo['id'] => 2,
			$eCashflowProofNear['id'] => 2,
			$eCashflowProofFar['id'] => 2,
		];

		$cCashflow = ReconciliateLib::getWaiting($this->getStructureFull())['cCashflow'];

		$order = [];

		foreach($cCashflow as $eCashflow) {
			if(array_key_exists($eCashflow['id'], $expected)) {
				$order[$eCashflow['id']] = $eCashflow['reconciliateConfidence'];
			}
		}

		$this->assertEquals($expected, $order, '4, puis à 3 la facture la plus lourde, la plus légère et le justificatif, puis à 2 la facture, le justificatif le plus proche en date et le plus lointain');

	}

	/** Le nombre de requêtes de la page et de sa lecture légère ne grandit pas avec les propositions. */
	public function testTheQueriesDoNotGrowWithTheProposals(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eRegister = $this->createRegisterOpen(1000.0);

		$this->createPairs($eRegister);

		// Lue avant de compter : sa première lecture n'est pas une requête de la page
		$eStructure = $this->getStructureFull();

		$idsOne = $this->countQueries(fn() => ReconciliateLib::getWaitingIds($eStructure));
		$pageOne = $this->countQueries(fn() => ReconciliateLib::getWaiting($eStructure));

		foreach(range(1, 4) as $pair) {
			$this->createPairs($eRegister);
		}

		$idsFive = $this->countQueries(fn() => ReconciliateLib::getWaitingIds($eStructure));
		$pageFive = $this->countQueries(fn() => ReconciliateLib::getWaiting($eStructure));

		$this->assertEquals($idsOne, $idsFive, 'la lecture légère, '.$idsOne.' requêtes pour un jeu de propositions, '.$idsFive.' pour cinq');
		$this->assertEquals($pageOne, $pageFive, 'la page, '.$pageOne.' requêtes pour un jeu de propositions, '.$pageFive.' pour cinq');

	}

	/** Un jeu de propositions de chaque sorte : une facture, un justificatif sur une opération, un autre sur une ligne de caisse. */
	private function createPairs(\cash\Register $eRegister): void {

		$this->createSuggestion($this->createBankCashflow(\bank\Cashflow::CREDIT, $this->getAmount(), 'Paiement du volume', '2026-10-02'), confidence: 3, weight: 100, eInvoicing: $this->createInvoicing(\invoicing\Invoicing::OUT));
		$this->createSuggestion($this->createBankCashflow(\bank\Cashflow::DEBIT, -$this->getAmount(), 'Prélèvement du volume', '2026-10-02'), confidence: 3, weight: 100, eInvoicing: $this->createInvoicing(\invoicing\Invoicing::IN));

		$this->createProposedCashflow('2026-10-02');

		$amount = $this->getAmount();
		$this->createCash($eRegister, $amount, '2026-10-02');
		$this->readProof($amount, 'volume-caisse.pdf');

	}

	/** Une opération bancaire proposée à un justificatif lu, à la date donnée. */
	private function createProposedCashflow(string $date): \bank\Cashflow {

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'Achat proposé', $date);

		$this->readProof($amount, 'propose-'.$date.'.pdf');

		return $eCashflow;

	}

	/** L'indice de la meilleure proposition du justificatif, comme la fiche le calcule. */
	private function getProofConfidence(\proof\Proof $eProof): ?int {

		$cProof = new \Collection([$eProof['id'] => $this->reload($eProof)]);

		\proof\SuggestionLib::fillProofs($cProof);

		return $cProof->first()['cSuggestion']->empty() ? NULL : $cProof->first()['cSuggestion']->first()['confidence'];

	}

	/**
	 * Une suggestion posée telle quelle, sur sa propre facture électronique sauf à en donner une : le
	 * calcul qui la produirait d'ordinaire pèse des libellés et des dates, et ne permettrait pas de choisir
	 * l'indice et le poids que chaque cas demande.
	 */
	private function createSuggestion(\bank\Cashflow $eCashflow, int $confidence, int $weight, \invoicing\Invoicing $eInvoicing = new \invoicing\Invoicing()): Suggestion {

		$eSuggestion = new Suggestion([
			'cashflow' => $eCashflow,
			'payment' => new \payment\Payment(),
			'invoice' => new \selling\Invoice(),
			'invoicing' => $eInvoicing->empty() ? $this->createInvoicing() : $eInvoicing,
			'source' => Suggestion::INVOICING,
			'paymentMethod' => $this->getMethod(),
			'status' => Suggestion::WAITING,
			'reason' => new \Set([Suggestion::AMOUNT => TRUE]),
			'confidence' => $confidence,
			'weight' => $weight,
			'createdAt' => \Clock::datetime(),
		]);

		// Sans build() : une suggestion n'a pas de formulaire, seul le calcul de la préaccounting l'écrit
		Suggestion::model()->insert($eSuggestion);

		return $eSuggestion;

	}

	/** La suggestion d'une facture de vente, que la page met sous sa facture (`Suggestion::INVOICE`). */
	private function createSuggestionForInvoice(\bank\Cashflow $eCashflow, \selling\Invoice $eInvoice): Suggestion {

		$eSuggestion = new Suggestion([
			'cashflow' => $eCashflow,
			'payment' => new \payment\Payment(),
			'invoice' => $eInvoice,
			'invoicing' => new \invoicing\Invoicing(),
			'source' => Suggestion::INVOICE,
			'paymentMethod' => $this->getMethod(),
			'status' => Suggestion::WAITING,
			'reason' => new \Set([Suggestion::AMOUNT => TRUE]),
			'confidence' => 3,
			'weight' => 100,
			'createdAt' => \Clock::datetime(),
		]);

		// Sans build() : une suggestion n'a pas de formulaire, seul le calcul de la préaccounting l'écrit
		Suggestion::model()->insert($eSuggestion);

		return $eSuggestion;

	}

	/** Une facture électronique reçue, dont la structure est l'acheteur, ou émise, quand elle vend (`OUT`). */
	private function createInvoicing(string $direction = \invoicing\Invoicing::IN): \invoicing\Invoicing {

		$partnerId = 990000000 + mt_rand(0, 9999999);
		$amount = $this->getAmount();

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => $direction,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'PAGE-'.$partnerId,
			'type' => 380,
			'date' => \Clock::date(),
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => new \thirdParty\ThirdParty(),
			'buyer' => new \thirdParty\ThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => $amount,
			'priceIncludingVat' => $amount,
			'netPriceIncludingVat' => $amount,
			'paymentAmount' => NULL,
			'paymentStatus' => NULL,
			'hasVat' => FALSE,
			'vat' => 0.0,
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_APPROVED,
			'createdAt' => \Clock::datetime(),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		return $eInvoicing;

	}

	private function readProof(float $amount, string $name): \proof\Proof {

		$eProof = $this->depositOk(name: $name);

		$eProof['reading'] = \proof\Proof::READ;
		$eProof['amount'] = $amount;
		$eProof['date'] = self::DATE_PROOF;
		$eProof['currency'] = 'EUR';
		$eProof['thirdParty'] = new \thirdParty\ThirdParty();

		\proof\ProofLib::update($eProof, ['reading', 'amount', 'date', 'currency', 'thirdParty']);

		return $this->reload($eProof);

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

	/**
	 * Chaque entrée vers la page dit l'écran d'où l'on vient, que la page suit pour son menu et son retour :
	 * la banque, le cahier avec son registre, la liste des justificatifs, les factures. Une origine qui
	 * n'est pas un de ces écrans ne se lit pas.
	 */
	public function testEachEntryNamesItsScreen(): void {

		$cashflowTag = ReconciliateUi::getTag(new \bank\Cashflow(['id' => 1, 'reconciliateConfidence' => 4]));
		$cashTag = ReconciliateUi::getTag(new \cash\Cash(['id' => 1, 'register' => new \cash\Register(['id' => 3]), 'reconciliateConfidence' => 4]));

		$this->assertTrue(str_contains($cashflowTag, 'href="'.\bank\CashflowUi::url(new \bank\Cashflow(['id' => 1])).'#bank-cashflow-suggestion"'), 'la flamme de la banque mène à la suggestion de la page de son opération, et non à la page : '.$cashflowTag);
		$this->assertTrue(str_contains($cashTag, '&origin=cash&register=3#reconciliate-cash-1"'), 'la marque du cahier nomme son registre : '.$cashTag);

		// Le bouton de la banque compte toutes les opérations, ventes et justificatifs : il ouvre tous les onglets
		foreach(['bank' => ['payment', '&origin=bank&source=all"'], 'proof' => ['proof', '&origin=proof"'], 'invoice' => ['payment', '&origin=invoice"']] as $origin => [$target, $expected]) {
			$link = PreaccountingUi::getLinkToReconciliate($this->getStructureFull(), 2, 'btn-secondary', $origin, target: $target);
			$this->assertTrue(str_contains($link, $expected), 'le bouton depuis '.$origin.' : '.$link);
		}

		$_GET['origin'] = 'selling';
		$this->assertEquals('', GET('origin', ReconciliateLib::ORIGINS, ''), 'une origine inconnue se lit comme un lien direct');
		unset($_GET['origin']);

	}

	private function createCash(\cash\Register $eRegister, float $amount, string $date): \cash\Cash {

		$eCash = new \cash\Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => \cash\Cash::DEBIT,
			'source' => \cash\Cash::BUY_MANUAL,
			'amountIncludingVat' => $amount,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
			'description' => 'Ligne du décor de la page des rapprochements',
		]);

		\cash\CashLib::create($eCash); // Sans build() : il demanderait les comptes et la TVA d'un achat saisi, que le cas n'éprouve pas.

		return $eCash;

	}

}
?>
