<?php
namespace proof;

/**
 * Le rapprochement d'un justificatif et d'une opération bancaire déjà attribuée (lot detacher-sous-validees du
 * chantier pieces-justificatives), dans chaque régime :
 * - les écritures de l'opération toutes passées avant le rapprochement ne viennent pas du justificatif : il
 *   s'annule, même quand elles sont validées, et l'annulation ne touche aucune d'elles ;
 * - une écriture passée depuis, ou à la seconde même du rapprochement, le retient, et la raison ne propose aucune
 *   suppression quand l'une d'elles est validée ;
 * - une écriture qui porte le justificatif le retient toujours, comme avant.
 *
 * `createdAt` vaut `NOW()` en base, que l'horloge du test ne fige pas : les cas datent eux-mêmes les écritures
 * et le rapprochement.
 *
 * Lancement : dev/test package=proof file=DetachAllocated
 */
class DetachAllocatedTest extends ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';

	const ATTACHED_AT = '2026-10-10 12:00:00';
	const BEFORE = '2026-08-12 15:12:31';
	const AFTER = '2026-10-12 09:00:00';

	public function setUp(): void {
		parent::setUp();
		$this->setClock(self::DATE);
	}

	public function testEachRegime(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->connectAuthor();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$accountingTypes = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS)
				? [\financialYear\FinancialYear::CASH]
				: [\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH];

			foreach($accountingTypes as $accountingType) {

				$this->setRegime($accountingMode, $accountingType, $hasVat);

				$this->checkRegime($accountingMode.', '.$accountingType.($hasVat ? ', assujettie' : ', non assujettie'));

			}

		});

	}

	/**
	 * Plusieurs rattachements mènent au même groupe d'écritures : leurs liens ouvrent la ligne grise, avant les
	 * comptes, pour que l'ellipse du téléphone ne les coupe pas. Sinon, la ligne grise s'ouvre sur la nature du rang,
	 * en texte (le 2026-12-01). Le rang est construit en mémoire, aucune base n'ayant plusieurs rattachements.
	 */
	public function testGreyLineLinksFirst(): void {

		$eFinancialYear = new \financialYear\FinancialYear(['id' => 1, 'startDate' => '2026-01-01', 'endDate' => '2026-12-31', 'accountingMode' => \financialYear\FinancialYear::ACCRUAL]);

		$cProofCashflow = new \Collection();

		foreach([[901, '2026-10-02'], [902, '2026-10-05']] as [$id, $date]) {
			$cProofCashflow[] = new Cashflow(['id' => $id, 'cashflow' => new \bank\Cashflow(['id' => $id, 'date' => $date])]);
		}

		$eOperationGroup = new \journal\Operation([
			'date' => '2026-10-02', 'description' => 'Engrais', 'accounts' => ['601', '401'], 'amount' => 120.0, 'number' => 2,
			'hash' => 'abc', 'eFinancialYear' => $eFinancialYear,
			'cProofCashflow' => $cProofCashflow, 'cProofCash' => new \Collection(), 'cProofOperation' => new \Collection(),
		]);

		$row = new \ReflectionMethod(ProofUi::class, 'getOperationGroupRow')->invoke(new ProofUi(), $eOperationGroup);
		$grey = mb_substr($row, mb_strpos($row, 'util-annotation'));

		$this->assertTrue(str_contains($grey, '/banque/operation/901') and str_contains($grey, '/banque/operation/902'), 'les deux liens sont dans la ligne grise');
		$this->assertTrue(mb_strpos($grey, '/banque/operation/901') < mb_strpos($grey, '601'), 'le premier lien passe avant les comptes');
		$this->assertTrue(mb_strpos($grey, '/banque/operation/902') < mb_strpos($grey, '601'), 'le second aussi');
		$this->assertTrue(str_contains($grey, s("Opération bancaire du {value}", \util\DateUi::numeric('2026-10-05', \util\DateUi::DATE))), 'une autre date que celle du rang se dit');
		$this->assertFalse(str_contains(mb_substr($row, 0, mb_strpos($row, 'util-annotation')), '/banque/operation/'), 'le libellé ne mène nulle part, deux rattachements l\'atteignant');
		$this->assertFalse(str_contains($grey, '</a> · '.s("Opération bancaire").' · '), 'les liens disent la nature, elle ne se redit pas en texte');

		$eOperationGroup['cProofCashflow'] = new \Collection([$cProofCashflow->first()]);
		$row = new \ReflectionMethod(ProofUi::class, 'getOperationGroupRow')->invoke(new ProofUi(), $eOperationGroup, 'Pièce F-12');
		$grey = mb_substr($row, mb_strpos($row, 'util-annotation'));

		$this->assertFalse(str_contains($grey, '/banque/operation/'), 'un seul rattachement : il est sur le libellé, pas dans la ligne grise');
		$this->assertTrue(str_contains($grey, '</span>'.s("Opération bancaire").' · 601'), 'la ligne grise s\'ouvre sur la nature, en texte, avant les comptes');
		$this->assertTrue(mb_strpos($grey, '601') < mb_strpos($grey, 'Pièce F-12'), 'la pièce reste après les comptes');

		$eOperationGroup['cProofCashflow'] = new \Collection();
		$row = new \ReflectionMethod(ProofUi::class, 'getOperationGroupRow')->invoke(new ProofUi(), $eOperationGroup, 'Pièce F-12');

		$this->assertTrue(str_contains($row, '</span>'.s("Écritures comptables").' · 601 · 401 · Pièce F-12'), 'sans rattachement bancaire ni de caisse, le rang se dit écritures comptables');

		$eOperationGroup['eFinancialYear'] = new \financialYear\FinancialYear(['id' => 1, 'startDate' => '2026-01-01', 'endDate' => '2026-12-31', 'accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS]);
		$row = new \ReflectionMethod(ProofUi::class, 'getOperationGroupRow')->invoke(new ProofUi(), $eOperationGroup);

		$this->assertTrue(str_contains($row, '</span>'.s("Écritures").' · 601'), 'au livre des recettes, le rang se dit écritures');

		$eOperationGroup['cProofCash'] = new \Collection([new Cash(['id' => 903, 'cash' => new \cash\Cash(['id' => 903, 'date' => '2026-10-02', 'position' => 1, 'register' => new \cash\Register(['id' => 1])])])]);
		$row = new \ReflectionMethod(ProofUi::class, 'getOperationGroupRow')->invoke(new ProofUi(), $eOperationGroup);

		$this->assertTrue(str_contains($row, '</span>'.s("Cahier de caisse").' · 601'), 'une seule ligne de caisse : le rang se dit cahier de caisse');
		$this->assertTrue(str_contains($row, '#cash-903'), 'et son libellé mène à la ligne');

	}

	private function checkRegime(string $regime): void {

		// Le cas de la structure : l'opération comptabilisée et validée bien avant, le justificatif rapproché par erreur
		[$eProof, $eCashflow, $hash] = $this->createAllocated(self::BEFORE, locked: TRUE);
		$eProofCashflow = $this->getProofCashflow($eProof, $eCashflow);

		$this->assertTrue($eProofCashflow->acceptDelete(), $regime.' : les écritures validées d\'avant le rapprochement le laissent annuler');

		$before = $this->getOperations($hash);
		$this->assertEquals([], $this->detach($eProof, $eCashflow), $regime.' : l\'action l\'annule');
		$this->assertFalse(CashflowLib::exists($eProof, $eCashflow), $regime.' : le lien a disparu');
		$this->assertEquals($before, $this->getOperations($hash), $regime.' : aucune écriture n\'a changé');
		$this->assertEquals(\bank\Cashflow::ALLOCATED, \bank\CashflowLib::getById($eCashflow['id'])['status'], $regime.' : l\'opération reste attribuée');

		// Libre, l'opération reçoit le bon justificatif
		$this->assertTrue($this->attachCashflow($this->depositOk(), $eCashflow)->ok(), $regime.' : l\'opération reçoit un autre justificatif');

		// Non validées, le rapprochement s'annule aussi
		[$eProofOpen, $eCashflowOpen] = $this->createAllocated(self::BEFORE, locked: FALSE);
		$this->assertTrue($this->getProofCashflow($eProofOpen, $eCashflowOpen)->acceptDelete(), $regime.' : les écritures d\'avant non validées le laissent annuler');

		// Passées depuis le rapprochement : elles peuvent venir de lui
		[$eProofAfter, $eCashflowAfter] = $this->createAllocated(self::AFTER, locked: FALSE);
		$eProofCashflowAfter = $this->getProofCashflow($eProofAfter, $eCashflowAfter);
		$this->assertEquals([FALSE, FALSE, FALSE], [$eProofCashflowAfter->acceptDelete(), $eProofCashflowAfter->isWrittenAfterLocked(), $eProofCashflowAfter->isDeleteLocked()], $regime.' : des écritures passées depuis le retiennent, la raison propose de les supprimer');
		$this->checkGear($regime.', passées depuis', $eProofCashflowAfter, detach: TRUE);
		$this->assertEquals(['Cashflow::delete.written'], $this->delete($eProofCashflowAfter), $regime.' : delete() relit la règle sous verrou');
		$this->assertTrue(CashflowLib::exists($eProofAfter, $eCashflowAfter), $regime.' : le lien reste');

		// Passées depuis et validées : aucune suppression à proposer
		[$eProofLocked, $eCashflowLocked] = $this->createAllocated(self::AFTER, locked: TRUE);
		$eProofCashflowLocked = $this->getProofCashflow($eProofLocked, $eCashflowLocked);
		$this->assertEquals([FALSE, TRUE, TRUE], [$eProofCashflowLocked->acceptDelete(), $eProofCashflowLocked->isWrittenAfterLocked(), $eProofCashflowLocked->isDeleteLocked()], $regime.' : des écritures validées passées depuis le retiennent, sans geste proposé');
		$this->checkGear($regime.', validées passées depuis', $eProofCashflowLocked, detach: FALSE);
		$this->assertEquals(['Cashflow::delete.writtenLocked'], $this->delete($eProofCashflowLocked), $regime.' : delete() refuse sous verrou par la même raison');

		// À la seconde du rapprochement, rien ne dit lequel est venu d'abord
		[$eProofSame, $eCashflowSame] = $this->createAllocated(self::ATTACHED_AT, locked: FALSE);
		$this->assertFalse($this->getProofCashflow($eProofSame, $eCashflowSame)->acceptDelete(), $regime.' : une écriture à la seconde du rapprochement le retient');

		// Une seule ligne du groupe passée depuis suffit, même hors du lien à l'opération
		[$eProofGroup, $eCashflowGroup, $hashGroup] = $this->createAllocated(self::BEFORE, locked: FALSE);
		$cOperationCharge = \journal\Operation::model()->select('id')->whereHash($hashGroup)->whereType(\journal\Operation::DEBIT)->getCollection();

		// Par le modèle : en trésorerie, l'attribution ne rattache à l'opération que la contrepartie de banque d'une charge
		// réglée en plusieurs fois, ce que `linkCashflow()` ne monte pas
		\journal\OperationCashflow::model()->whereCashflow($eCashflowGroup)->whereOperation('IN', $cOperationCharge)->delete();

		$this->setCreatedAt($cOperationCharge, self::AFTER);
		$this->assertFalse($this->getProofCashflow($eProofGroup, $eCashflowGroup)->acceptDelete(), $regime.' : une ligne du groupe passée depuis le retient');

		// Une écriture qui porte le justificatif le retient toujours, même d'avant
		[$eProofCarried, $eCashflowCarried, $hashCarried] = $this->createAllocated(self::BEFORE, locked: FALSE);

		// Par le modèle : le rattachement à un groupe que porte déjà une opération bancaire, refusé à l'écran
		// en trésorerie (`OperationLib::applyAttachable()`), est l'état que laissent les écritures d'avant ce lot
		$eProofOperation = new Operation(['proof' => $eProofCarried, 'hash' => $hashCarried]);
		Operation::model()->insert($eProofOperation);

		$eProofCashflowCarried = $this->getProofCashflow($eProofCarried, $eCashflowCarried);
		$this->assertEquals([FALSE, FALSE, FALSE], [$eProofCashflowCarried->acceptDelete(), $eProofCashflowCarried->isWrittenLocked(), $eProofCashflowCarried->isDeleteLocked()], $regime.' : une écriture qui porte le justificatif le retient, la raison propose de la supprimer');
		$this->checkGear($regime.', portée par le justificatif', $eProofCashflowCarried, detach: TRUE);

		// Validée, l'écriture qui porte le justificatif ne se supprime plus : la raison ne propose aucun geste
		[$eProofCarriedLocked, $eCashflowCarriedLocked, $hashCarriedLocked] = $this->createAllocated(self::BEFORE, locked: TRUE);

		$eProofOperationLocked = new Operation(['proof' => $eProofCarriedLocked, 'hash' => $hashCarriedLocked]);
		Operation::model()->insert($eProofOperationLocked);

		$eProofCashflowCarriedLocked = $this->getProofCashflow($eProofCarriedLocked, $eCashflowCarriedLocked);
		$this->assertEquals([FALSE, TRUE, TRUE], [$eProofCashflowCarriedLocked->acceptDelete(), $eProofCashflowCarriedLocked->isWrittenLocked(), $eProofCashflowCarriedLocked->isDeleteLocked()], $regime.' : une écriture validée qui porte le justificatif le retient, sans geste proposé');
		$this->checkGear($regime.', validée portée par le justificatif', $eProofCashflowCarriedLocked, detach: FALSE);

		// Le numéro du justificatif reste sur les écritures validées : le panneau les nomme avant l'annulation
		$this->checkDocumentKept($regime, locked: TRUE, expected: 2);
		$this->checkDocumentKept($regime, locked: FALSE, expected: 0);

	}

	/** Les écritures d'un groupe charge contre banque qui portent le numéro du justificatif, et que l'annulation laisserait. */
	private function checkDocumentKept(string $regime, bool $locked, int $expected): void {

		[$eProof, $eCashflow, $hash] = $this->createAllocated(self::BEFORE, locked: $locked);

		$document = 'PJ'.mt_rand(100000, 999999);

		// Par le modèle : le numéro d'un justificatif est lu sur sa pièce, et une écriture validée refuse toute écriture
		Proof::model()->update($eProof, ['number' => $document]);
		\journal\Operation::model()->whereHash($hash)->update(['document' => $document]);

		$cOperationKept = CashflowLib::getDocumentKept($this->getProofCashflow($eProof, $eCashflow), [$hash]);

		$this->assertEquals($expected, $cOperationKept->count(), $regime.' : '.($locked ? 'les écritures validées gardent le numéro' : 'les écritures modifiables perdent le numéro'));

		// Le panneau dit vrai tant que les deux lectures partagent les écritures du groupe : l'annulation efface l'une, le panneau nomme l'autre
		$this->assertEquals(2, $cOperationKept->count() + WritingLib::getCopiedDocuments($eProof, [$hash])->count(), $regime.' : ce que l\'annulation efface et ce qu\'elle laisse couvrent le groupe');

	}

	/**
	 * Une opération bancaire attribuée à un groupe charge contre banque passé à `$writtenAt`, puis un justificatif
	 * rapproché d'elle à `ATTACHED_AT`. Le groupe est validé quand `$locked`.
	 *
	 * @return array{Proof, \bank\Cashflow, string}
	 */
	private function createAllocated(string $writtenAt, bool $locked): array {

		$amount = round(300 + mt_rand(1, 99999) / 100, 2);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'PRLV DETACHER '.uniqid());

		$hash = $this->createPurchaseGroup($amount);
		$this->linkCashflow($eCashflow, $hash);

		// Sans CashflowLib : l'attribution écrirait ses propres écritures, et seul compte ici le statut qu'elle pose
		\bank\Cashflow::model()->update($eCashflow, ['status' => \bank\Cashflow::ALLOCATED]);

		$cOperation = \journal\Operation::model()->select('id')->whereHash($hash)->getCollection();
		$this->setCreatedAt($cOperation, $writtenAt);

		if($locked) {

			// Par le modèle : la validation numérote tout l'exercice, seul compte ici le numéro qu'elle pose
			foreach($cOperation as $eOperation) {
				\journal\Operation::model()->update($eOperation, ['number' => mt_rand(100000, 999999)]);
			}

		}

		$eProof = $this->depositOk();
		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'contrôle du décor : le justificatif se rapproche de l\'opération attribuée');

		// Par le modèle : `createdAt` est posé par `NOW()`, l'heure de la base et non celle du test
		Cashflow::model()
			->whereProof($eProof)
			->whereCashflow($eCashflow)
			->update(['createdAt' => self::ATTACHED_AT]);

		return [$eProof, \bank\CashflowLib::getById($eCashflow['id']), $hash];

	}

	private function setCreatedAt(\Collection $cOperation, string $createdAt): void {

		// Par le modèle : `createdAt` est posé par `NOW()`, l'heure de la base et non celle du test
		foreach($cOperation as $eOperation) {
			\journal\Operation::model()->update($eOperation, ['createdAt' => $createdAt]);
		}

	}

	private function getOperations(string $hash): array {

		$cOperation = \journal\Operation::model()
			->select(['id', 'number', 'document', 'thirdParty', 'amount', 'updatedAt'])
			->whereHash($hash)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$operations = [];

		foreach($cOperation as $eOperation) {
			$operations[] = [$eOperation['id'], $eOperation['number'], $eOperation['document'], $eOperation['thirdParty']->empty() ? NULL : $eOperation['thirdParty']['id'], $eOperation['amount'], $eOperation['updatedAt']];
		}

		return $operations;

	}

	/**
	 * La roue du rapprochement : l'entrée éteinte avec sa raison quand un geste peut le libérer, aucune
	 * entrée quand rien ne le libère (décidé le 2026-11-19), et alors aucune roue (le 2026-12-01), et la
	 * case du panneau de rattachement éteinte, avec sa raison ou le cadenas seul.
	 */
	private function checkGear(string $case, Cashflow $eProofCashflow, bool $detach): void {

		$eProofCashflow['eFinancialYear'] = ProofLib::getFinancialYear($eProofCashflow['cashflow']['date']);

		$gear = new ProofUi()->getLinkGear($eProofCashflow);

		// La roue ne porte plus que l'annulation, l'opération s'ouvrant par le libellé du rang (le 2026-12-01)
		$this->assertEquals($detach, $gear !== '', $case.' : la roue n\'est rendue qu\'avec son entrée d\'annulation');
		$this->assertEquals($detach, str_contains($gear, s("Annuler le rapprochement")), $case.' : l\'entrée d\'annulation');
		$this->assertEquals($detach, str_contains($gear, s("Supprimez d'abord")), $case.' : la raison propose un geste');

		$rows = new ProofUi()->getLinkedProofRows(new \Collection([$eProofCashflow]), $eProofCashflow['eFinancialYear'], new \util\FormUi(), NULL);

		$this->assertTrue(str_contains($rows, 'disabled'), $case.' : la case du panneau de rattachement est éteinte');
		$this->assertEquals($detach, str_contains($rows, s("Supprimez d'abord")), $case.' : la case dit la raison seulement quand un geste la libère');

	}

	private function getProofCashflow(Proof $eProof, \bank\Cashflow $eCashflow): Cashflow {

		return Cashflow::model()
			->select(Cashflow::getSelection())
			->whereProof($eProof)
			->whereCashflow($eCashflow)
			->get();

	}

	/** L'annulation du rapprochement par l'action de la page : les refus, vide quand elle passe. */
	private function detach(Proof $eProof, \bank\Cashflow $eCashflow): array {

		try {
			$action = $this->runPage('doDetachCashflow', 'POST', ['id' => (string)$this->getProofCashflow($eProof, $eCashflow)['id']], 'proof/proof');
		} catch(\NotExpectedAction) {
			return ['acceptDelete'];
		}

		return ($action instanceof \ReloadAction) ? [] : [get_class($action)];

	}

	/** `CashflowLib::delete()` seul, que la page appelle après avoir jugé : les refus qu'il lève sous verrou. */
	private function delete(Cashflow $eProofCashflow): array {

		$fw = new \FailWatch();

		CashflowLib::delete($eProofCashflow);

		return array_values(array_unique(array_map(fn(array $fail) => preg_replace('/^.*\\\\/', '', $fail[1]), $fw->get())));

	}

	private function requireDecor(): bool {

		return $this->requireAllocationDecor(-1.0, self::ACCOUNT_PURCHASE);

	}

	/**
	 * Le régime de l'exercice du décor, pour la durée de la transaction. Sans build() : l'écran de l'exercice refuserait
	 * de changer la tenue d'un exercice qui porte des écritures, et le décor passe d'un régime à l'autre.
	 */
	private function setRegime(string $accountingMode, string $accountingType, bool $hasVat): void {

		$eFinancialYear = $this->getFinancialYear();

		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => $accountingType,
		]);

		$eFinancialYear['accountingMode'] = $accountingMode;
		$eFinancialYear['accountingType'] = $accountingType;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->setStructureHasVat($hasVat);

	}

}
?>
