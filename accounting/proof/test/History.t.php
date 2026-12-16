<?php
namespace proof;

/**
 * L'historique de la fiche d'un justificatif (`HistoryLib::getByProof()`) : chaque trace du journal des actions
 * et chaque « Garder les deux » y devient une ligne, la plus récente en tête. Les rapprochements faits d'un trait
 * tiennent sur une ligne, le rapprochement que porte un groupe d'écritures né du justificatif cède la place à la
 * ligne des écritures, et l'auteur n'est lu que pour qui gère la comptabilité. Les écritures qu'aucune trace ne
 * raconte, créées depuis l'opération bancaire ou la ligne de caisse qu'il rapproche, s'y lisent par leur date de
 * création, même antérieure au rapprochement, sauf un groupe qu'il a seulement rejoint et des écritures nées avant
 * son dépôt.
 *
 * Les traces se posent par les Lib qui les écrivent dans le produit (dépôt, rapprochement, corbeille), sauf
 * l'écriture et la correction, dont l'appel vit dans une page (`journal/operation`, `proof/proof`) : le cas les pose
 * par `LogLib::createByValues()`, avec les arguments que la page passe. Une correction reste au journal des actions
 * sans entrer dans l'historique, et ses cas lisent le journal. Le décor vit dans la transaction du test.
 *
 * Lancement : dev/test package=proof file=History
 */
class HistoryTest extends ProofFixtureTest {

	public function setUp(): void {

		parent::setUp();

		$this->connectAuthor();

	}

	public function testDepositAndReading(): void {

		$eProof = $this->depositOk();

		$rows = $this->getHistory($eProof, TRUE);

		$this->assertEquals(['create'], array_column($rows, 'type'), 'un justificatif déposé n\'a que son dépôt');
		$this->assertTrue($rows[0]['user']->is(\user\ConnectionLib::getOnline()), 'le dépôt porte son auteur');

		$eProof['reading'] = Proof::READ;
		$eProof['readAt'] = \Clock::datetime();

		ProofLib::update($eProof, ['reading', 'readAt']);

		$this->assertEquals(['read', 'create'], array_column($this->getHistory($eProof, TRUE), 'type'), 'la lecture finie vient au-dessus du dépôt');

	}

	public function testWithoutAuthor(): void {

		$eProof = $this->depositOk();
		$eProofOther = $this->depositOk();

		$this->keepBoth($eProof, $eProofOther);

		$rows = $this->getHistory($eProof, FALSE);

		$this->assertEquals(['distinctOriginal', 'create'], array_column($rows, 'type'), 'contrôle du décor');

		foreach($rows as $row) {
			$this->assertTrue($row['user']->empty(), 'sans la gestion de la comptabilité, aucune ligne ne nomme son auteur ('.$row['type'].')');
		}

	}

	public function testAttachesAtOnceShareALine(): void {

		$eProof = $this->depositOk();

		$this->attachOperation($eProof, $this->createOperationGroup(10.0, 'Première échéance'));
		$this->attachOperation($eProof, $this->createOperationGroup(10.0, 'Deuxième échéance'));

		$rows = $this->getHistory($eProof, TRUE);

		$this->assertEquals(['attach', 'create'], array_column($rows, 'type'), 'deux rapprochements faits d\'un trait tiennent sur une ligne');
		$this->assertEquals(2, $rows[0]['count'], 'la ligne les compte');

	}

	public function testAttachesApartAreTwoLines(): void {

		$eProof = $this->depositOk();

		$this->attachOperation($eProof, $this->createOperationGroup(10.0, 'Première échéance'));

		// Sans LogLib : le journal ne réécrit jamais une trace, et `doneAt` vaut l'heure de la base à l'écriture. Le
		// cas recule de deux minutes, l'écart que le regroupement ne franchit pas, le dépôt et le premier rapprochement.
		\securing\Log::model()
			->whereProof($eProof)
			->update(['doneAt' => new \Sql('NOW() - INTERVAL 2 MINUTE')]);

		$this->attachOperation($eProof, $this->createOperationGroup(10.0, 'Deuxième échéance'));

		$rows = $this->getHistory($eProof, TRUE);

		$this->assertEquals(['attach', 'attach', 'create'], array_column($rows, 'type'), 'deux rapprochements à deux minutes d\'écart font deux lignes');
		$this->assertEquals([1, 1], [$rows[0]['count'], $rows[1]['count']], 'chacune pour un');

	}

	public function testWritingAbsorbsItsAttach(): void {

		$eProof = $this->depositOk();

		$hash = $this->createOperationGroup(25.0, 'Achat de graines');
		$this->attachOperation($eProof, $hash);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_WRITE, ['proof' => $eProof, 'hash' => $hash, 'nOperation' => 2]);

		$rows = $this->getHistory($eProof, TRUE);

		$this->assertEquals(['write', 'create'], array_column($rows, 'type'), 'le rapprochement du groupe né du justificatif ne se dit pas deux fois');
		$this->assertEquals($hash, $rows[0]['data']['operationGroup']['hash'], 'la ligne des écritures mène à leur groupe');
		$this->assertTrue($rows[0]['eFinancialYear']->notEmpty(), 'dans l\'exercice de leur date');

		$this->attachOperation($eProof, $this->createOperationGroup(25.0, 'Autre groupe'));

		$this->assertEquals(['attach', 'write', 'create'], array_column($this->getHistory($eProof, TRUE), 'type'), 'un autre groupe garde son rapprochement');

	}

	public function testWritingOfAnAttachedCashflowWithoutTrace(): void {

		$eProof = $this->depositOk();
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -25.0, 'Achat de graines');

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'contrôle du décor : le rapprochement passe');

		// Les écritures créées depuis l'opération bancaire, après le rapprochement : aucune trace « proof-write »
		$hash = $this->createOperationGroup(25.0, 'Achat de graines');
		$this->linkCashflow($eCashflow, $hash);

		$rows = $this->getHistory($eProof, TRUE);

		$this->assertEquals(['write', 'attach', 'create'], array_column($rows, 'type'), 'les écritures de l\'opération rapprochée paraissent');
		$this->assertEquals($hash, $rows[0]['data']['operationGroup']['hash'], 'la ligne mène à leur groupe');
		$this->assertEquals(2, $rows[0]['data']['nOperation'], 'et compte ses écritures');
		$this->assertTrue($rows[0]['eFinancialYear']->notEmpty(), 'dans l\'exercice de leur date');
		$this->assertTrue($rows[0]['user']->is(\user\ConnectionLib::getOnline()), 'l\'auteur des écritures signe la ligne');

		$this->assertTrue($this->getHistory($eProof, FALSE)[0]['user']->empty(), 'sans la gestion de la comptabilité, la ligne ne nomme personne');

	}

	public function testWritingByAnotherAuthor(): void {

		$eProof = $this->depositOk();
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -25.0, 'Achat de graines');

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'contrôle du décor : le rapprochement passe');

		$hash = $this->createOperationGroup(25.0, 'Achat de graines');
		$this->linkCashflow($eCashflow, $hash);

		$eUserOther = \user\User::model()
			->select(['id', 'firstName', 'lastName'])
			->whereEmail('decor.f1.comptable@example.org')
			->get();

		if($this->assertDecorPresent($eUserOther->notEmpty(), 'un compte du décor autre que l\'auteur du dépôt') === FALSE) {
			return;
		}

		// Sans OperationLib : `createdBy` n'est pas une saisie. Les écritures sont d'une personne que le journal du
		// justificatif ne nomme pas
		\journal\Operation::model()
			->whereHash($hash)
			->update(['createdBy' => $eUserOther]);

		$rows = $this->getHistory($eProof, TRUE);

		$this->assertEquals(['write', 'attach', 'create'], array_column($rows, 'type'), 'contrôle du décor');
		$this->assertEquals($eUserOther->getName(), $rows[0]['user']->getName(), 'la ligne nomme l\'auteur des écritures');

	}

	public function testWritingOfTwoAuthorsTakesTheFirst(): void {

		$eProof = $this->depositOk();
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -50.0, 'Achat de graines');

		$hash = $this->createOperationGroup(25.0, 'Achat de graines', lines: [
			[self::ACCOUNT_SALARY, \journal\Operation::DEBIT],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT],
			[self::ACCOUNT_SALARY, \journal\Operation::DEBIT],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT],
		]);
		$this->linkCashflow($eCashflow, $hash);

		$this->backdate($eProof, $hash);

		$eUserOther = \user\User::model()
			->select(['id', 'firstName', 'lastName'])
			->whereEmail('decor.f1.comptable@example.org')
			->get();

		if($this->assertDecorPresent($eUserOther->notEmpty(), 'un compte du décor autre que l\'auteur du dépôt') === FALSE) {
			return;
		}

		$cOperation = \journal\Operation::model()
			->select(['id'])
			->whereHash($hash)
			->sort(['id' => SORT_ASC])
			->getCollection();

		[$operationFirst, , $operationLater, $operationOther] = $cOperation->getIds();

		// Sans OperationLib : ni `createdAt` ni `createdBy` ne sont des saisies. Les deux premières écritures, nées il y a
		// cinq minutes, sont de l'auteur du dépôt, qui en ajoute une il y a une minute ; l'autre compte écrit entre les
		// deux. La plus récente de chaque auteur et le dernier auteur venu ne sont pas la première écriture du groupe
		\journal\Operation::model()
			->whereId($operationLater)
			->update(['createdAt' => new \Sql('NOW() - INTERVAL 1 MINUTE')]);

		\journal\Operation::model()
			->whereId($operationOther)
			->update(['createdAt' => new \Sql('NOW() - INTERVAL 3 MINUTE'), 'createdBy' => $eUserOther]);

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'contrôle du décor : le rapprochement passe');

		$rows = $this->getHistory($eProof, TRUE);

		$this->assertEquals(['attach', 'write', 'create'], array_column($rows, 'type'), 'contrôle du décor : une seule ligne pour le groupe');
		$this->assertEquals(4, $rows[1]['data']['nOperation'], 'qui compte les écritures des deux auteurs');
		$this->assertEquals(\journal\Operation::model()->select(['createdAt'])->whereId($operationFirst)->get()['createdAt'], $rows[1]['date'], 'à la date de la première écriture du groupe');
		$this->assertTrue($rows[1]['user']->is(\user\ConnectionLib::getOnline()), 'signée de l\'auteur de la première écriture');

	}

	public function testWritingWithItsTraceIsOneLine(): void {

		$eProof = $this->depositOk();
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -25.0, 'Achat de graines');

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'contrôle du décor : le rapprochement passe');

		$hash = $this->createOperationGroup(25.0, 'Achat de graines');
		$this->linkCashflow($eCashflow, $hash);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_WRITE, ['proof' => $eProof, 'hash' => $hash, 'nOperation' => 2]);

		$this->assertEquals(['write', 'attach', 'create'], array_column($this->getHistory($eProof, TRUE), 'type'), 'le groupe que la trace raconte n\'a qu\'une ligne');

	}

	public function testJoinedGroupIsNotWritten(): void {

		$eProof = $this->depositOk();

		$this->attachOperation($eProof, $this->createOperationGroup(25.0, 'Achat de graines'));

		$this->assertEquals(['attach', 'create'], array_column($this->getHistory($eProof, TRUE), 'type'), 'un groupe rejoint par un rapprochement n\'a que sa ligne « Rapproché des écritures »');

	}

	public function testWritingBeforeTheProofIsNotWritten(): void {

		$hash = $this->createOperationGroup(25.0, 'Achat de graines');

		// Sans OperationLib : `createdAt` n'est pas une saisie. Les écritures reculent d'un jour, nées avant le dépôt
		\journal\Operation::model()
			->whereHash($hash)
			->update(['createdAt' => new \Sql('NOW() - INTERVAL 1 DAY')]);

		$eProof = $this->depositOk();
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -25.0, 'Achat de graines');
		$this->linkCashflow($eCashflow, $hash);

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'contrôle du décor : le rapprochement passe');

		$this->assertEquals(['attach', 'create'], array_column($this->getHistory($eProof, TRUE), 'type'), 'des écritures créées avant le dépôt ne se racontent pas comme nées du justificatif');

	}

	public function testWritingBeforeTheAttachIsWritten(): void {

		$eProof = $this->depositOk();
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -25.0, 'Achat de graines');

		$hash = $this->createOperationGroup(25.0, 'Achat de graines');
		$this->linkCashflow($eCashflow, $hash);

		$this->backdate($eProof, $hash);

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'contrôle du décor : le rapprochement passe');

		$rows = $this->getHistory($eProof, TRUE);

		$this->assertEquals(['attach', 'write', 'create'], array_column($rows, 'type'), 'des écritures que l\'opération portait avant le rapprochement paraissent, sous lui');
		$this->assertEquals($hash, $rows[1]['data']['operationGroup']['hash'], 'la ligne mène à leur groupe');
		$this->assertTrue($rows[1]['date'] < $rows[0]['date'], 'à la date de leur création');

	}

	public function testWritingOfAnAttachedCash(): void {

		$eProof = $this->depositOk();
		$eCash = $this->createCashForProof($this->createRegisterOpen(100.0), \cash\Cash::BUY_MANUAL, 25.0);

		$hash = $this->createOperationGroup(25.0, 'Achat de ficelle');
		$this->linkCash($eCash, $hash);

		$this->backdate($eProof, $hash);

		$this->assertTrue($this->attachCash($eProof, $eCash)->ok(), 'contrôle du décor : le rapprochement passe');

		$rows = $this->getHistory($eProof, TRUE);

		$this->assertEquals(['attach', 'write', 'create'], array_column($rows, 'type'), 'les écritures de la ligne de caisse rapprochée paraissent');
		$this->assertEquals($hash, $rows[1]['data']['operationGroup']['hash'], 'la ligne mène à leur groupe');
		$this->assertEquals(2, $rows[1]['data']['nOperation'], 'et compte ses écritures');

	}

	public function testTrashAndRestore(): void {

		$eProof = $this->depositOk();

		ProofLib::delete(new Proof(['id' => $eProof['id']]));

		$this->assertEquals(['trash', 'create'], array_column($this->getHistory($this->reload($eProof), TRUE), 'type'), 'la mise à la corbeille');

		ProofLib::restore($this->reload($eProof));

		$this->assertEquals(['untrash', 'trash', 'create'], array_column($this->getHistory($this->reload($eProof), TRUE), 'type'), 'puis sa restauration');

	}

	public function testKeepBothOnEitherSide(): void {

		$eProof = $this->depositOk();
		$eProofOther = $this->depositOk();

		$this->keepBoth($eProof, $eProofOther);

		$this->assertEquals(['distinctOriginal', 'create'], array_column($this->getHistory($eProof, TRUE), 'type'), 'le premier déposé dit qu\'on a gardé son doublon');
		$this->assertEquals(['distinctDuplicate', 'create'], array_column($this->getHistory($eProofOther, TRUE), 'type'), 'le doublon dit qu\'on l\'a gardé');

	}

	/**
	 * Une correction reste au journal des actions, et l'historique de la fiche ne la raconte pas (décidé le 2026-11-29).
	 */
	public function testCorrectionIsNotInTheHistory(): void {

		$eProof = $this->depositOk();

		$eProofOld = clone $eProof;
		$eProofOld['amount'] = 12.5;
		$eProofOld['payer'] = NULL;

		$eProof['amount'] = 15.0;
		$eProof['payer'] = Proof::STRUCTURE;

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_CORRECT, ['proof' => $eProof, 'eOld' => $eProofOld, 'properties' => ['amount', 'payer']]);

		$this->assertEquals(1, $this->getCorrections($eProof)->count(), 'contrôle du décor : la correction est au journal');
		$this->assertEquals(['create'], array_column($this->getHistory($eProof, TRUE), 'type'), 'l\'historique ne la raconte pas');

	}

	/**
	 * La correction menée par la page (`doQuick`) : le numéro corrigé se journalise avec sa valeur d'avant, le même
	 * numéro reposté ne laisse aucune trace, et un rangement n'est pas une correction.
	 */
	public function testQuickCorrectionThroughThePage(): void {

		$eProof = $this->depositOk();

		$eProof['number'] = 'F-001';
		ProofLib::update($eProof, ['number']);

		$this->quick($eProof, ['property' => 'number', 'number' => 'F-002']);

		$cLog = $this->getCorrections($eProof);

		$this->assertEquals(1, $cLog->count(), 'le numéro corrigé se journalise');
		$this->assertEquals(['number'], array_keys($cLog->first()['data']['properties']), 'seul ce qui a changé');
		$this->assertEquals(['F-001', 'F-002'], [$cLog->first()['data']['properties']['number']['before'], $cLog->first()['data']['properties']['number']['after']], 'avec sa valeur d\'avant');

		$this->quick($eProof, ['property' => 'number', 'number' => 'F-002']);

		$this->assertEquals(1, $this->getCorrections($eProof)->count(), 'le même numéro reposté ne laisse rien');

		$this->quick($eProof, ['property' => 'folder', 'folder' => Proof::INSURANCE]);

		$this->assertEquals(1, $this->getCorrections($eProof)->count(), 'un rangement n\'est pas une correction');

	}

	/**
	 * Le montant reposté tel quel par la saisie rapide, sa TVA relue en base dans un autre ordre de clés que celui que
	 * `build()` reconstruit : rien n'a changé, rien ne s'écrit.
	 */
	public function testSameVatReposted(): void {

		$eProof = $this->depositOk();

		$input = ['property' => 'amount', 'amount' => '172.8', 'currency' => 'EUR', 'vatAutoLiquidation' => '0', 'vatByRate' => [['rate' => '20', 'amount' => '28.8']]];

		$this->quick($eProof, $input);

		$this->assertEquals(1, $this->getCorrections($eProof)->count(), 'contrôle du décor : le montant posé sur un justificatif qui n\'en avait pas');

		$this->quick($eProof, $input);

		$this->assertEquals(1, $this->getCorrections($eProof)->count(), 'le même montant et la même TVA repostés ne laissent rien');

		$this->quick($eProof, ['vatByRate' => [['rate' => '20', 'amount' => '28.9']]] + $input);

		$this->assertEquals(2, $this->getCorrections($eProof)->count(), 'une TVA changée se journalise');

	}

	/**
	 * Le TTC corrigé par « Corriger » vide le reste à régler : sur une facture, la correction ne journalise pas ce
	 * vidage, sur un relevé de versements elle journalise le versé, qui seul se corrige à la main.
	 */
	public function testAmountDueIsLoggedForAPayoutStatementOnly(): void {

		foreach([
			'une facture' => [Proof::INVOICE, FALSE],
			'un relevé de versements' => [Proof::PAYOUT_STATEMENT, TRUE],
		] as $case => [$nature, $logged]) {

			$eProof = $this->depositOk();

			$eProof['nature'] = $nature;
			$eProof['amount'] = 558.85;
			$eProof['amountDueForPayment'] = 549.05;
			ProofLib::update($eProof, ['nature', 'amount', 'amountDueForPayment']);

			$this->runPage('doComplete', 'POST', [
				'id' => (string)$eProof['id'],
				'origin' => 'proof',
				'amount' => '560',
				'currency' => 'EUR',
			], 'proof/proof');

			$this->assertTrue($this->reload($eProof)['amountDueForPayment'] === NULL, $case.' : contrôle du décor, le TTC corrigé vide le reste à régler');

			$cLog = $this->getCorrections($eProof);

			$this->assertEquals(1, $cLog->count(), $case.' : contrôle du décor, la correction se journalise');
			$this->assertTrue(in_array('amount', array_keys($cLog->first()['data']['properties']), TRUE), $case.' : le montant se journalise');
			$this->assertEquals($logged, in_array('amountDueForPayment', array_keys($cLog->first()['data']['properties']), TRUE), $case.' : le reste à régler '.($logged ? 'se journalise, en versé' : 'ne se journalise pas'));

		}

		// Une facture corrigée en relevé sans versé posté : son reste à régler se vide sans se journaliser
		$eProof = $this->depositOk();

		$eProof['nature'] = Proof::INVOICE;
		$eProof['amount'] = 558.85;
		$eProof['amountDueForPayment'] = 549.05;
		ProofLib::update($eProof, ['nature', 'amount', 'amountDueForPayment']);

		$this->runPage('doComplete', 'POST', [
			'id' => (string)$eProof['id'],
			'origin' => 'proof',
			'nature' => Proof::PAYOUT_STATEMENT,
		], 'proof/proof');

		$this->assertTrue($this->reload($eProof)['amountDueForPayment'] === NULL, 'contrôle du décor : la facture passée en relevé perd son reste à régler');

		$cLog = $this->getCorrections($eProof);

		$this->assertEquals(1, $cLog->count(), 'contrôle du décor : la nature corrigée se journalise');
		$this->assertEquals(['nature'], array_keys($cLog->first()['data']['properties']), 'une facture passée en relevé : seule la nature se journalise');

	}

	public function testOtherProofStaysOut(): void {

		$eProof = $this->depositOk();
		$eProofOther = $this->depositOk();

		$this->attachOperation($eProofOther, $this->createOperationGroup(10.0, 'Groupe de l\'autre'));
		ProofLib::delete(new Proof(['id' => $eProofOther['id']]));

		$this->assertEquals(['create'], array_column($this->getHistory($eProof, TRUE), 'type'), 'les traces d\'un autre justificatif n\'y entrent pas');

	}

	/**
	 * Le dépôt recule de dix minutes, les écritures de cinq : elles naissent entre le dépôt et le rapprochement qui suit.
	 */
	private function backdate(Proof $eProof, string $hash): void {

		// Sans ProofLib, OperationLib ni LogLib : ni le dépôt, ni la création des écritures, ni l'heure d'une trace ne
		// sont des saisies
		Proof::model()
			->whereId($eProof)
			->update(['createdAt' => new \Sql('NOW() - INTERVAL 10 MINUTE')]);

		\securing\Log::model()
			->whereProof($eProof)
			->whereEvent(\securing\LogSetting::EVENT_PROOF_CREATE)
			->update(['doneAt' => new \Sql('NOW() - INTERVAL 10 MINUTE')]);

		\journal\Operation::model()
			->whereHash($hash)
			->update(['createdAt' => new \Sql('NOW() - INTERVAL 5 MINUTE')]);

	}

	private function quick(Proof $eProof, array $input): void {
		$this->runPage('/@module/proof/Proof/doQuick', 'POST', ['id' => (string)$eProof['id'], 'origin' => 'proof'] + $input, 'proof/proof');
	}

	private function getCorrections(Proof $eProof): \Collection {

		return \securing\Log::model()
			->select(['data'])
			->whereProof($eProof)
			->whereEvent(\securing\LogSetting::EVENT_PROOF_CORRECT)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	private function getHistory(Proof $eProof, bool $withAuthor): array {

		$eProof = $this->reload($eProof);
		ProofLib::fillOperationGroups($eProof);
		ProofLib::fillSales(new \Collection([$eProof]));

		return HistoryLib::getByProof($eProof, $withAuthor);

	}

	private function keepBoth(Proof $eProof, Proof $eProofOther): void {

		// Sans DistinctLib::createByProof(), qui demande un doublon signalé : la paire est ce que l'historique lit, pas
		// le signalement qui la précède (éprouvé par Distinct.t.php)
		DistinctLib::create(new Distinct([
			'proof' => $eProof,
			'other' => $eProofOther,
			'source' => Distinct::PROOF,
		]));

	}

}
?>
