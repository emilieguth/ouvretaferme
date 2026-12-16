<?php
namespace proof;

/**
 * G2-4 : les listes à la main du rattachement ne montrent par défaut que ce qui reste à traiter, dans
 * le sens attendu ; la liste élargie y ajoute ce qui est déjà traité ou va dans l'autre sens, avec sa
 * mention, et la recherche montre tout. Le solde initial d'un cahier n'est jamais proposé.
 *
 * Sans recherche, une liste ne garde que ce qui ressemble au justificatif (NC-2,
 * `CandidateConfidence.t.php`) : chaque justificatif du cas porte donc la date et le montant de ses
 * cibles, ce qui les note au seuil.
 *
 * Les opérations et les lignes de caisse se retrouvent par un libellé propre à chaque cas : la
 * structure du décor en porte d'autres, que la borne de `ProofSetting::CANDIDATES` peut faire passer
 * devant celles du cas dans une liste sans recherche.
 *
 * Lancement : dev/test package=proof file=Candidate
 */
class CandidateTest extends ProofFixtureTest {

	public function testSign(): void {

		$eProof = $this->reload($this->depositOk());

		$this->assertEquals(NULL, CandidateLib::getSign($eProof), 'sans valeurs, aucun sens');

		$this->assertEquals(-1, CandidateLib::getSign($this->setValues($eProof, Proof::IN, 24.0)), 'un achat se paie par un débit');
		$this->assertEquals(1, CandidateLib::getSign($this->setValues($eProof, Proof::IN, -24.0)), 'son avoir se rembourse par un crédit');
		$this->assertEquals(1, CandidateLib::getSign($this->setValues($eProof, Proof::OUT, 24.0)), 'une vente s\'encaisse par un crédit');
		$this->assertEquals(-1, CandidateLib::getSign($this->setValues($eProof, Proof::OUT, -24.0)), 'son avoir se rembourse par un débit');
		$this->assertEquals(NULL, CandidateLib::getSign($this->setValues($eProof, Proof::IN, 0.0)), 'un montant nul ne dit aucun sens');

	}

	public function testCashflows(): void {

		$this->connectAs(\structure\Role::FULL);

		$eCashflowFree = $this->createBankCashflow(\bank\Cashflow::DEBIT, -31.2, 'G2-4 libre');
		$eCashflowCredit = $this->createBankCashflow(\bank\Cashflow::CREDIT, 31.2, 'G2-4 crédit');
		$eCashflowMissing = $this->createBankCashflow(\bank\Cashflow::DEBIT, -31.2, 'G2-4 manquant');
		$eCashflowNotRequired = $this->createBankCashflow(\bank\Cashflow::DEBIT, -31.2, 'G2-4 sans justificatif requis');
		$eCashflowAttached = $this->createBankCashflow(\bank\Cashflow::DEBIT, -31.2, 'G2-4 rattachée');

		$this->assertTrue($this->markCashflow($eCashflowMissing, \bank\Cashflow::MISSING)->ok(), 'marquée justificatif manquant');
		$this->assertTrue($this->markCashflow($eCashflowNotRequired, \bank\Cashflow::NOT_REQUIRED)->ok(), 'marquée sans justificatif requis');
		$this->assertTrue($this->attachCashflow($this->depositOk(self::getImage('png'), 'facture-autre.png'), $eCashflowAttached)->ok(), 'rattachée à un autre justificatif');

		$eProof = $this->setValues($this->depositOk(), Proof::IN, 31.2, $eCashflowFree['date']);

		$cCashflow = $this->getCashflows($eProof, FALSE);

		$this->assertTrue($cCashflow->offsetExists($eCashflowFree['id']), 'un débit libre reste');
		$this->assertTrue($cCashflow->offsetExists($eCashflowMissing['id']), 'la marque « justificatif manquant » ne justifie pas, l\'opération reste');
		$this->assertFalse($cCashflow->offsetExists($eCashflowCredit['id']), 'le crédit, à l\'opposé d\'un achat, sort de la liste par défaut');
		$this->assertFalse($cCashflow->offsetExists($eCashflowNotRequired['id']), 'sans justificatif requis, elle est déjà traitée');
		$this->assertFalse($cCashflow->offsetExists($eCashflowAttached['id']), 'rattachée, elle est déjà traitée');
		$this->assertTrue(CandidateLib::hasHidden(CashflowLib::getCandidates($eProof, ProofLib::getSearch(''))), 'le bouton paraît');

		$cCashflow = $this->getCashflows($eProof, TRUE);

		$idsExpected = [$eCashflowFree['id'], $eCashflowMissing['id'], $eCashflowNotRequired['id'], $eCashflowAttached['id']];
		$ids = $cCashflow->getIds();

		sort($idsExpected);
		sort($ids);

		$this->assertEquals(
			$idsExpected,
			$ids,
			'élargie, la liste montre aussi ce qui est traité, mais pas le crédit, dont le montant signé n\'est pas celui d\'un achat'
		);
		$this->assertFalse($cCashflow[$eCashflowFree['id']]['opposite'], 'le débit n\'a pas de mention');
		$this->assertEquals(['facture-autre.png'], $cCashflow[$eCashflowAttached['id']]['cProofCashflow']->makeArray(fn($eProofCashflow) => $eProofCashflow['proof']['fileName']), 'la rattachée dit à quoi');
		$this->assertEquals(\bank\Cashflow::NOT_REQUIRED, $cCashflow[$eCashflowNotRequired['id']]['proofStatus'], 'la marque se lit pour la mention');

		$this->assertTrue(CashflowLib::getCandidates($eProof, ProofLib::getSearch('G2-4 rattachée'))->offsetExists($eCashflowAttached['id']), 'la recherche porte sur tout');
		$this->assertTrue(CashflowLib::getCandidates($eProof, ProofLib::getSearch('G2-4 crédit'))[$eCashflowCredit['id']]['opposite'], 'trouvé par la recherche, le crédit porte sa mention');

		$eProofWithout = $this->depositOk(self::getImage('png'));

		$this->assertTrue($this->getCashflows($eProofWithout, TRUE)->empty(), 'sans valeurs, rien ne se compare, la liste est vide');

	}

	public function testCashes(): void {

		$this->connectAs(\structure\Role::FULL);

		$eRegister = $this->createRegisterOpen(100.0);

		$eCashFree = $this->createCashForProof($eRegister, \cash\Cash::BUY_MANUAL, 9.5, 'G2-4 caisse libre');
		$eCashNotRequired = $this->createCashForProof($eRegister, \cash\Cash::BUY_MANUAL, 9.5, 'G2-4 caisse sans justificatif requis');
		$eCashAttached = $this->createCashForProof($eRegister, \cash\Cash::BUY_MANUAL, 9.5, 'G2-4 caisse rattachée');

		$this->assertTrue($this->markCash($eCashNotRequired, \cash\Cash::NOT_REQUIRED)->ok(), 'marquée sans justificatif requis');
		$this->assertTrue($this->attachCash($this->depositOk(self::getImage('png')), $eCashAttached)->ok(), 'rattachée à un autre justificatif');

		$eProof = $this->setValues($this->depositOk(), Proof::IN, 9.5, $eCashFree['date']);

		$cCash = $this->getCashes($eProof, $eRegister, FALSE);

		$this->assertEquals([$eCashFree['id']], $cCash->getIds(), 'par défaut, la seule dépense à traiter, sans le solde initial du cahier');
		$this->assertEquals(3, $this->getCashes($eProof, $eRegister, TRUE)->count(), 'élargie, les trois dépenses, sans le solde initial');
		$this->assertEquals(1, $this->getCashes($eProof, $eRegister, TRUE)[$eCashAttached['id']]['cProofCash']->count(), 'la rattachée porte son justificatif');

		$eProofSale = $this->setValues($this->depositOk(self::getImage('png')), Proof::OUT, 9.5, $eCashFree['date']);

		$this->assertEquals([], $this->getCashes($eProofSale, $eRegister, FALSE)->getIds(), 'une vente n\'appelle pas une dépense');
		$this->assertTrue($this->getCashes($eProofSale, $eRegister, TRUE)[$eCashFree['id']]['opposite'], 'la dépense porte sa mention dans la liste élargie');

		$cCashInitial = \cash\Cash::model()
			->select('id')
			->whereRegister($eRegister)
			->whereSource(\cash\Cash::INITIAL)
			->getCollection();

		$this->assertTrue($cCashInitial->notEmpty(), 'contrôle du décor : le cahier ouvert porte son solde initial');

		$cCashSearch = CashLib::getCandidates($eProof, ProofLib::getSearch('100'));

		foreach($cCashInitial as $eCashInitial) {
			$this->assertFalse($cCashSearch->offsetExists($eCashInitial['id']), 'le solde initial n\'est jamais proposé, même trouvé par son montant');
		}

	}

	public function testOperations(): void {

		$this->connectAs(\structure\Role::FULL);

		$hashFree = $this->createOperationGroup(14.0, 'G2-4 écriture libre');
		$hashAttached = $this->createOperationGroup(14.0, 'G2-4 écriture rattachée');

		$this->assertTrue($this->attachOperation($this->depositOk(self::getImage('png'), 'facture-autre.png'), $hashAttached)->ok(), 'rattachée à un autre justificatif');

		$eProof = $this->setValues($this->depositOk(), Proof::OUT, 14.0, $this->getFinancialYear()['startDate']);

		$cOperation = CandidateLib::filterUntreated(OperationLib::getCandidates($eProof, ProofLib::getSearch('')), FALSE);

		$this->assertTrue($cOperation->offsetExists($hashFree), 'le groupe libre reste, quel que soit le sens');
		$this->assertFalse($cOperation->offsetExists($hashAttached), 'le groupe justifié sort de la liste par défaut');

		$cOperation = CandidateLib::filterUntreated(OperationLib::getCandidates($eProof, ProofLib::getSearch('')), TRUE);

		$this->assertTrue($cOperation->offsetExists($hashAttached), 'élargie, la liste le montre');
		$this->assertEquals(['facture-autre.png'], $cOperation[$hashAttached]['cProofOperation']->makeArray(fn($eProofOperation) => $eProofOperation['proof']['fileName']), 'avec le justificatif qui le porte');

	}

	public function testProofsFromCashflow(): void {

		$this->connectAs(\structure\Role::FULL);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -18.0, 'G2-4 depuis l\'opération');

		$eProofPurchase = $this->setValues($this->depositOk(), Proof::IN, 18.0);
		$eProofSale = $this->setValues($this->depositOk(self::getImage('png')), Proof::OUT, 18.0);
		$eProofCredit = $this->setValues($this->depositOk(self::getImage('png')), Proof::IN, -18.0);
		$eProofRefund = $this->setValues($this->depositOk(self::getImage('png')), Proof::OUT, -18.0);
		$eProofWithout = $this->depositOk(self::getImage('png'));
		$eProofAttached = $this->depositOk(self::getImage('png'));

		$this->assertTrue($this->attachCashflow($eProofAttached, $this->createBankCashflow(\bank\Cashflow::DEBIT, -5.0, 'G2-4 autre opération'))->ok(), 'rattaché ailleurs');

		$ids = [$eProofPurchase['id'], $eProofSale['id'], $eProofCredit['id'], $eProofRefund['id'], $eProofWithout['id'], $eProofAttached['id']];

		$cProof = CashflowLib::getProofs($eCashflow, ProofLib::getSearch('ticket'), expanded: FALSE);

		$this->assertTrue($cProof->offsetExists($eProofPurchase['id']), 'un achat se rattache à un débit');
		$this->assertTrue($cProof->offsetExists($eProofWithout['id']), 'sans valeurs, il reste');
		$this->assertFalse($cProof->offsetExists($eProofSale['id']), 'une vente sort de la liste par défaut d\'un débit');
		$this->assertFalse($cProof->offsetExists($eProofCredit['id']), 'un avoir d\'achat se rembourse par un crédit');
		$this->assertTrue($cProof->offsetExists($eProofRefund['id']), 'une vente remboursée se paie par un débit');
		$this->assertFalse($cProof->offsetExists($eProofAttached['id']), 'un justificatif rattaché ailleurs est déjà traité');
		$this->assertTrue(CandidateLib::hasHiddenProofs(CashflowLib::getLinkedSql($eCashflow), ProofLib::getSearch('ticket'), [], -1), 'le bouton paraît');

		$cProof = CashflowLib::getProofs($eCashflow, ProofLib::getSearch('ticket'), expanded: TRUE);

		foreach($ids as $id) {
			$this->assertTrue($cProof->offsetExists($id), 'élargie, la liste montre tous les justificatifs actifs');
		}

		$this->assertTrue($cProof[$eProofSale['id']]['opposite'], 'une vente face à un débit est de l\'autre sens');
		$this->assertTrue($cProof[$eProofCredit['id']]['opposite'], 'un avoir d\'achat face à un débit est de l\'autre sens');
		$this->assertFalse($cProof[$eProofPurchase['id']]['opposite'], 'un achat face à un débit est dans le sens');
		$this->assertFalse($cProof[$eProofWithout['id']]['opposite'], 'sans valeurs, rien ne dit son sens');
		$this->assertEquals(1, $cProof[$eProofAttached['id']]['linked'], 'le rattachement ailleurs est compté');
		$this->assertEquals('G2-4 autre opération', $cProof[$eProofAttached['id']]['cProofCashflow']->first()['cashflow']->getMemo(), 'la mention nomme l\'opération du rattachement');
		$this->assertEquals(0, $cProof[$eProofPurchase['id']]['linked'], 'rien à mentionner sur un justificatif à traiter');

		ProofLib::fillFiles($cProof);
		ProofLib::fillExcerpts($cProof, ProofLib::getSearch(''));

		$this->assertTrue(new ProofUi()->getProofRows(new \Collection([$cProof[$eProofAttached['id']]])) !== '', 'la ligne du justificatif rattaché ailleurs est rendue');

	}

	/**
	 * Depuis une opération, un mouvement d'espèces se cherche dans le sens du mouvement, quel que soit son sens
	 * d'achat ou de vente, comme `CandidateLib::getSign()` le dit depuis le justificatif : une remise lue en
	 * achat se propose à un crédit, un retrait lu en vente à un débit. Un avis de versement lu en achat
	 * devient une recette et se propose à un crédit.
	 */
	public function testAMovementFromItsCashflowFollowsItsNature(): void {

		$this->connectAs(\structure\Role::FULL);

		$eCashflowDebit = $this->createBankCashflow(\bank\Cashflow::DEBIT, -19.0, 'G2-4 débit du mouvement');
		$eCashflowCredit = $this->createBankCashflow(\bank\Cashflow::CREDIT, 19.0, 'G2-4 crédit du mouvement');

		$cases = [
			[Proof::CASH_DEPOSIT, Proof::IN, $eCashflowCredit, $eCashflowDebit, 'une remise lue en achat'],
			[Proof::CASH_WITHDRAWAL, Proof::OUT, $eCashflowDebit, $eCashflowCredit, 'un retrait lu en vente'],
			[Proof::PAYMENT_NOTICE, Proof::IN, $eCashflowCredit, $eCashflowDebit, 'un avis de versement lu en achat'],
		];

		foreach($cases as [$nature, $direction, $eCashflowSame, $eCashflowOpposite, $case]) {

			$eProof = $this->setNature($this->setValues($this->depositOk(self::getImage('png')), $direction, 19.0), $nature);

			$this->assertEquals(CandidateLib::getCashflowSign($eCashflowSame), CandidateLib::getSign($eProof), $case.' : le sens du mouvement depuis le justificatif');
			$this->assertTrue(CashflowLib::getProofs($eCashflowSame, ProofLib::getSearch('ticket'))->offsetExists($eProof['id']), $case.' : proposé à l\'opération du mouvement');
			$this->assertFalse(CashflowLib::getProofs($eCashflowOpposite, ProofLib::getSearch('ticket'))->offsetExists($eProof['id']), $case.' : jamais à celle de l\'autre sens');

			ProofLib::delete($eProof);

		}

	}

	public function testExpand(): void {

		$ui = new ProofUi();

		$this->assertEquals('<div data-expanded="0"></div>', $ui->getExpand('cashflow', FALSE, FALSE, FALSE), 'rien d\'écarté, pas de bouton');
		$this->assertTrue(str_contains($ui->getExpand('cashflow', FALSE, TRUE, FALSE), 'ProofAttach.expand(this)'), 'des opérations écartées, le bouton');
		$this->assertTrue(str_contains($ui->getExpand('proof', TRUE, FALSE, TRUE), 'ProofAttach.expand(this)'), 'élargie, le bouton la referme');
		$this->assertEquals('<div data-expanded="1"></div>', $ui->getExpand('cash', TRUE, TRUE, TRUE), 'pendant une recherche, pas de bouton, et l\'état élargi reste');

	}

	public function testTheMostRelevantFirst(): void {

		$this->connectAs(\structure\Role::FULL);

		$this->createBankCashflow(\bank\Cashflow::DEBIT, -47.13, 'G2-4 même montant, hors de la fenêtre', '2026-03-01');
		$this->createBankCashflow(\bank\Cashflow::DEBIT, -47.13, 'G2-4 même montant, deux jours après', '2026-05-12');
		$eCashflowNext = $this->createBankCashflow(\bank\Cashflow::DEBIT, -47.13, 'G2-4 même montant, le lendemain', '2026-05-11');
		$eCashflowSame = $this->createBankCashflow(\bank\Cashflow::DEBIT, -47.13, 'G2-4 même montant, même jour', '2026-05-10');
		$this->createBankCashflow(\bank\Cashflow::DEBIT, -12.0, 'G2-4 autre montant, même jour', '2026-05-10');

		$eProof = $this->setValues($this->depositOk(), Proof::IN, 47.13, '2026-05-10');

		$this->assertEquals(
			[$eCashflowSame['id'], $eCashflowNext['id']],
			$this->getCashflows($eProof, FALSE)->getKeys(),
			'le montant à un jour près passe le seuil, la date la plus proche d\'abord (G3-5), et rien d\'autre ne reste'
		);

	}

	public function testTheMostRelevantProofFirst(): void {

		$this->connectAs(\structure\Role::FULL);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -47.13, 'G2-4 depuis l\'opération', '2026-05-10');

		$eProofSameNear = $this->setValues($this->depositOk(), Proof::IN, 47.13, '2026-05-12');
		$eProofSameFar = $this->setValues($this->depositOk(self::getImage('png')), Proof::IN, 47.13, '2026-03-01');
		$eProofOtherSameDay = $this->setValues($this->depositOk(self::getImage('png')), Proof::IN, 12.0, '2026-05-10');

		$expected = [$eProofSameNear['id'], $eProofSameFar['id'], $eProofOtherSameDay['id']];

		$this->assertEquals(
			$expected,
			array_values(array_intersect(CashflowLib::getProofs($eCashflow, ProofLib::getSearch('ticket'))->getKeys(), $expected)),
			'depuis une opération bancaire, le TTC égal au montant d\'abord, puis la date la plus proche'
		);

		$eRegister = $this->createRegisterOpen(100.0);
		$eCash = $this->createCashForProof($eRegister, \cash\Cash::BUY_MANUAL, 9.5, 'G2-4 caisse');
		$far = date('Y-m-d', strtotime($eCash['date'].' -60 days'));

		$eProofSameNear = $this->setValues($this->depositOk(self::getImage('png')), Proof::IN, 9.5, $eCash['date']);
		$eProofSameFar = $this->setValues($this->depositOk(self::getImage('png')), Proof::IN, 9.5, $far);
		$eProofOtherSameDay = $this->setValues($this->depositOk(self::getImage('png')), Proof::IN, 30.0, $eCash['date']);

		$expected = [$eProofSameNear['id'], $eProofSameFar['id'], $eProofOtherSameDay['id']];

		$this->assertEquals(
			$expected,
			array_values(array_intersect(CashLib::getProofs($eCash, ProofLib::getSearch('ticket'))->getKeys(), $expected)),
			'depuis une ligne de caisse, le même ordre'
		);

	}

	public function testPartlyCoveredStays(): void {

		$this->connectAs(\structure\Role::FULL);

		$eCashflowPart = $this->createBankCashflow(\bank\Cashflow::DEBIT, -240.0, 'G2-4 couverte en partie');
		$eCashflowFull = $this->createBankCashflow(\bank\Cashflow::DEBIT, -240.0, 'G2-4 couverte en entier');
		$eCashflowUnread = $this->createBankCashflow(\bank\Cashflow::DEBIT, -240.0, 'G2-4 justificatif sans valeurs');

		$eProofPart = $this->setValues($this->depositOk(), Proof::IN, 96.0);

		$this->attachCashflow($eProofPart, $eCashflowPart)->validate();
		$this->attachCashflow($this->setValues($this->depositOk(), Proof::IN, 96.0), $eCashflowFull)->validate();
		$this->attachCashflow($this->setValues($this->depositOk(), Proof::IN, 144.0), $eCashflowFull)->validate();
		$this->attachCashflow($this->depositOk(self::getImage('png')), $eCashflowUnread)->validate();

		$eProof = $this->setValues($this->depositOk(), Proof::IN, 144.0, $eCashflowPart['date']);

		$cCashflow = $this->getCashflows($eProof, FALSE);

		$this->assertEquals([$eCashflowPart['id']], $cCashflow->getIds(), 'seule l\'opération couverte en partie reste à traiter (G3-7)');
		$this->assertEquals(144.0, $cCashflow[$eCashflowPart['id']]['uncovered'], 'avec ce qui n\'est pas couvert');

		// Leur reste n'est plus le montant du justificatif : seule la recherche les montre
		$cCashflow = CashflowLib::getCandidates($eProof, ProofLib::getSearch('G2-4'));

		$this->assertEquals([NULL, NULL], [$cCashflow[$eCashflowFull['id']]['uncovered'], $cCashflow[$eCashflowUnread['id']]['uncovered']], 'couverte, ou couverte par un justificatif qui ne dit pas son montant, rien n\'est mentionné');

		$eProofPart = $this->reload($eProofPart);
		ProofLib::fillLinks(new \Collection([$eProofPart]));

		$this->assertEquals(['amount' => 96.0, 'total' => 240.0], CandidateLib::getCoverage($eProofPart), 'la fiche dit ce que le justificatif couvre');

		$eRegister = $this->createRegisterOpen(300.0);
		$eCashPart = $this->createCashForProof($eRegister, \cash\Cash::BUY_MANUAL, 240.0, 'G2-4 caisse couverte en partie');

		$this->attachCash($this->setValues($this->depositOk(), Proof::IN, 96.0), $eCashPart)->validate();

		$eProofCash = $this->setValues($this->depositOk(), Proof::IN, 144.0, $eCashPart['date']);

		$this->assertEquals([$eCashPart['id']], $this->getCashes($eProofCash, $eRegister, FALSE)->getIds(), 'une ligne de caisse couverte en partie reste aussi');

	}

	/** Les valeurs comme « Compléter » les pose : `build()` puis `update()`, le montant marqué corrigé. */
	private function setValues(Proof $eProof, string $direction, float $amount, ?string $date = NULL): Proof {

		$fw = new \FailWatch();

		$eProof = $this->reload($eProof);

		$values = ['direction' => $direction, 'amount' => $amount, 'currency' => 'EUR'];

		if($date !== NULL) {
			$values['date'] = $date;
		}

		$l = new \PropertyList('update');
		$eProof->build(array_keys($values), $values, $l);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('valeurs refusées : '.json_encode($fw->get())));

		ProofLib::update($eProof, $l->getBuilt());

		return $this->reload($eProof);

	}

	/** La nature comme « Corriger » la pose : `build()` puis `update()`. */
	private function setNature(Proof $eProof, string $nature): Proof {

		$fw = new \FailWatch();

		$l = new \PropertyList('update');
		$eProof->build(['nature'], ['nature' => $nature], $l);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('nature refusée : '.json_encode($fw->get())));

		ProofLib::update($eProof, $l->getBuilt());

		return $this->reload($eProof);

	}

	/**
	 * Les lignes cochées que la fiche reprend au retour d'un élément ouvert d'ici (`$kept`, `ProofAttach.restore()`)
	 * viennent en tête, avec ou sans recherche, une seule fois, et seulement si elles sont encore proposées.
	 */
	public function testKeptLinesComeFirst(): void {

		$this->connectAs(\structure\Role::FULL);

		$eCashflowFree = $this->createBankCashflow(\bank\Cashflow::DEBIT, -31.2, 'G2-4 libre');
		$eCashflowKept = $this->createBankCashflow(\bank\Cashflow::DEBIT, -77.7, 'G2-4 cochée');
		$eCashflowAttached = $this->createBankCashflow(\bank\Cashflow::DEBIT, -31.2, 'G2-4 déjà rattachée ici');

		$eProof = $this->setValues($this->depositOk(), Proof::IN, 31.2, $eCashflowFree['date']);

		$this->assertTrue($this->attachCashflow($eProof, $eCashflowAttached)->ok(), 'rattachée au justificatif');

		$eProof = $this->reload($eProof);

		$this->assertFalse($this->getCashflows($eProof, FALSE)->offsetExists($eCashflowKept['id']), 'sans être cochée, l\'opération d\'un autre montant n\'est pas proposée par défaut');

		$cCashflow = CandidateLib::filterUntreated(CashflowLib::getCandidates($eProof, ProofLib::getSearch(''), [], [$eCashflowKept['id'], $eCashflowAttached['id']]), FALSE);

		$this->assertEquals($eCashflowKept['id'], $cCashflow->first()['id'], 'cochée, elle revient en tête de la liste par défaut');
		$this->assertFalse($cCashflow->offsetExists($eCashflowAttached['id']), 'déjà rattachée au justificatif, elle n\'est plus proposée');

		$cCashflow = CashflowLib::getCandidates($eProof, ProofLib::getSearch('G2-4 libre'), [], [$eCashflowKept['id'], $eCashflowFree['id']]);

		$idsFirst = array_slice($cCashflow->getIds(), 0, 2);
		$idsExpected = [$eCashflowKept['id'], $eCashflowFree['id']];

		sort($idsFirst);
		sort($idsExpected);

		$this->assertEquals($idsExpected, $idsFirst, 'les deux lignes cochées en tête d\'une recherche');
		$this->assertEquals(1, count(array_keys($cCashflow->getIds(), $eCashflowFree['id'])), 'la ligne trouvée et cochée une seule fois');

		$this->assertFalse(CashflowLib::getCandidates($eProof, ProofLib::getSearch(''), [$eCashflowKept['id']], [$eCashflowKept['id']])->offsetExists($eCashflowKept['id']), 'écartée de la liste, elle ne revient pas');

		$hashKept = $this->createOperationGroup(88.0, 'G2-4 écriture cochée');

		$eProofOperation = $this->setValues($this->depositOk(self::getImage('png')), Proof::OUT, 14.0, $this->getFinancialYear()['startDate']);

		$cOperation = CandidateLib::filterUntreated(OperationLib::getCandidates($eProofOperation, ProofLib::getSearch(''), [], [$hashKept]), FALSE);

		$this->assertEquals($hashKept, $cOperation->getKeys()[0], 'un groupe coché revient en tête, par son hash');

	}

	/**
	 * Les opérations du cas, comme la page les montre (`proof.p.php`) : la recherche bornerait à tort la
	 * liste par défaut, d'où le filtre après coup.
	 */
	private function getCashflows(Proof $eProof, bool $expanded): \Collection {

		return CandidateLib::filterUntreated(CashflowLib::getCandidates($eProof, ProofLib::getSearch('')), $expanded)
			->find(fn(\bank\Cashflow $eCashflow) => str_starts_with($eCashflow->getMemo(), 'G2-4'));

	}

	private function getCashes(Proof $eProof, \cash\Register $eRegister, bool $expanded): \Collection {

		return CandidateLib::filterUntreated(CashLib::getCandidates($eProof, ProofLib::getSearch('')), $expanded)
			->find(fn(\cash\Cash $eCash) => $eCash['register']->is($eRegister));

	}

}
?>
