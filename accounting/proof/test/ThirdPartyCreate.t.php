<?php
namespace proof;

/**
 * Le tiers d'un justificatif (R-61 et R-61b, revue des justificatifs du 20/10). Créé depuis la fiche, il
 * s'y pose comme un choix fait à la main ; créé depuis la saisie des écritures, il remplit le champ sans
 * toucher au justificatif, qui reçoit à l'enregistrement le tiers unique des écritures. Tout tiers créé,
 * par quelque chemin que ce soit, se pose sur les justificatifs déjà lus que la lecture lui aurait rendus.
 *
 * Lancement : dev/test package=proof file=ThirdPartyCreate
 */
class ThirdPartyCreateTest extends ProofFixtureTest {

	public function setUp(): void {

		parent::setUp();

		$this->connectAuthor();

	}

	public function testCreatedFromTheProof(): void {

		$eProof = $this->depositRead('Fournil R61 '.uniqid());

		$action = $this->createThirdParty('proof', $eProof['thirdPartyName'], $eProof);

		$eProof = $this->reload($eProof);

		$this->assertEquals(':doCreateProof', $this->getPath($action), 'la fiche se recharge');
		$this->assertTrue($this->isReadThirdParty($eProof), 'le tiers créé est porté par le justificatif');
		$this->assertTrue($eProof['edited']->value(Proof::THIRD_PARTY), 'comme un choix fait sur la fiche');

	}

	public function testCreatedFromTheProofWithoutProof(): void {

		$name = 'Fournil sans justificatif R61 '.uniqid();

		try {
			$this->runPage('doCreate', 'POST', ['origin' => 'proof', 'name' => $name], 'thirdParty/index');
		} catch(\Throwable) {
		}

		$this->assertTrue(\thirdParty\ThirdPartyLib::getByName($name)->empty(), 'sans justificatif, la création depuis la fiche est refusée avant d\'écrire');

	}

	public function testCreatedFromTheWriting(): void {

		$eProof = $this->depositRead('Fournil R61 '.uniqid());

		$action = $this->createThirdParty('panel', 'Autre fournil R61 '.uniqid(), $eProof);

		$this->assertEquals(NULL, $this->getPath($action), 'le panneau se referme sur le champ de la saisie');
		$this->assertTrue($this->reload($eProof)['thirdParty']->empty(), 'un autre nom que le nom lu ne touche pas au justificatif');

		$this->createThirdParty('panel', $eProof['thirdPartyName'], $eProof);

		$eProof = $this->reload($eProof);

		$this->assertTrue($this->isReadThirdParty($eProof), 'le nom lu se rapproche, comme à la lecture');
		$this->assertFalse($eProof['edited']->value(Proof::THIRD_PARTY), 'sans passer pour un choix fait sur la fiche');

		$eProofCorrected = $this->depositRead('Fournil R61 '.uniqid());
		$this->createThirdParty('proof', $eProofCorrected['thirdPartyName'], $eProofCorrected);

		$action = $this->createThirdParty('panel', 'Fournil saisi R61 '.uniqid(), $this->reload($eProofCorrected));

		$this->assertEquals(NULL, $this->getPath($action), 'un justificatif qui a déjà son tiers pré-remplit encore la création depuis la saisie');

	}

	/**
	 * Avant toute saisie, l'entrée de création de l'autocomplétion nomme le nom lu ; elle ne se propose
	 * plus quand un tiers le porte déjà.
	 */
	public function testTheWritingProposesTheReadName(): void {

		$eProof = $this->depositRead('Fournil R61 '.uniqid());

		$data = $this->query('', $eProof);

		$this->assertEquals([$eProof['thirdPartyName'], TRUE, 'panel'], [$data->name, $data->hasNew, $data->origin], 'le nom lu, à créer, depuis la saisie');
		$this->assertEquals('Coop R61', $this->query('Coop R61', $eProof)->name, 'une saisie passe devant le nom lu');

		$this->createThirdPartyByName($eProof['thirdPartyName']);

		$this->assertFalse($this->query('', $eProof)->hasNew, 'un tiers porte déjà le nom lu');

	}

	/**
	 * Un avoir garde le nom de son fournisseur : la saisie de son remboursement le propose et le crée
	 * comme pour une facture.
	 */
	public function testACreditNoteProposesItsReadName(): void {

		$eProof = $this->depositRead('Fournil avoir R61 '.uniqid());

		// Sans build() : la lecture pose la nature et le montant négatif d'un avoir, que le formulaire ne saisit pas ensemble
		Proof::model()->update($eProof, ['nature' => Proof::CREDIT_NOTE, 'amount' => -42.0]);

		$eProof = $this->reload($eProof);

		$this->assertTrue($this->query('', $eProof)->hasNew, 'le nom lu de l\'avoir est proposé à la création');

		$this->createThirdParty('panel', $eProof['thirdPartyName'], $eProof);

		$this->assertTrue($this->isReadThirdParty($this->reload($eProof)), 'et le tiers créé se pose sur l\'avoir');

	}

	public function testTheWritingReportsItsThirdParty(): void {

		$eThirdParty = $this->createThirdPartyByName('Fournil écrit R61 '.uniqid());
		$eThirdPartyOther = $this->createThirdPartyByName('Autre fournil écrit R61 '.uniqid());

		$eProof = $this->reload($this->depositOk());
		$this->attachOperation($eProof, $this->createOperationGroup(42.0, 'Écriture de ThirdPartyCreate', eThirdParty: $eThirdParty));

		$eProof = $this->reload($eProof);

		$this->assertTrue($eProof['thirdParty']->is($eThirdParty), 'le tiers des écritures revient sur le justificatif');
		$this->assertFalse($eProof['edited']->value(Proof::THIRD_PARTY), 'sans passer pour un choix fait sur la fiche');

		$eProofTwo = $this->reload($this->depositOk());
		$hash = $this->createOperationGroup(42.0, 'Écriture de ThirdPartyCreate', eThirdParty: $eThirdParty);

		// Sans OperationLib : le cas ne lit que la colonne, et deux tiers sous un hash ne viennent pas du décor
		\journal\Operation::model()
			->whereHash($hash)
			->whereAccountLabel(\account\AccountLabelLib::pad(\account\AccountSetting::BANK_ACCOUNT_CLASS))
			->update(['thirdParty' => $eThirdPartyOther]);

		$this->attachOperation($eProofTwo, $hash);

		$this->assertTrue($this->reload($eProofTwo)['thirdParty']->empty(), 'deux tiers, aucun');

		$eProofKept = $this->reload($this->depositOk());
		$eProofKept['thirdParty'] = $eThirdPartyOther;
		ProofLib::update($eProofKept, ['thirdParty']);

		$this->attachOperation($this->reload($eProofKept), $this->createOperationGroup(42.0, 'Écriture de ThirdPartyCreate', eThirdParty: $eThirdParty));

		$this->assertTrue($this->reload($eProofKept)['thirdParty']->is($eThirdPartyOther), 'un tiers déjà porté ne change pas');

		$eProofRemoved = $this->removeThirdParty($this->reload($this->depositOk()));

		$this->attachOperation($eProofRemoved, $this->createOperationGroup(42.0, 'Écriture de ThirdPartyCreate', eThirdParty: $eThirdParty));

		$this->assertTrue($this->reload($eProofRemoved)['thirdParty']->empty(), 'un tiers retiré à la main reste retiré');

	}

	public function testACreatedThirdPartyMatchesTheReadProofs(): void {

		$name = 'Fournil lu R61b '.uniqid();

		$eProof = $this->depositRead($name);

		$eThirdPartyOther = $this->createThirdPartyByName('Autre fournil R61b '.uniqid());

		$eProofKept = $this->depositRead($name);
		$eProofKept['thirdParty'] = $eThirdPartyOther;
		ProofLib::update($eProofKept, ['thirdParty']);

		$eProofRemoved = $this->removeThirdParty($this->depositRead($name));

		$eThirdParty = $this->createThirdPartyByName($name);

		$this->assertTrue($this->reload($eProof)['thirdParty']->is($eThirdParty), 'le tiers créé depuis la liste rapproche le justificatif déjà lu');
		$this->assertFalse($this->reload($eProof)['edited']->value(Proof::THIRD_PARTY), 'comme à la lecture');
		$this->assertTrue($this->reload($eProofKept)['thirdParty']->is($eThirdPartyOther), 'un justificatif qui avait un autre tiers reste tel quel');
		$this->assertTrue($this->reload($eProofRemoved)['thirdParty']->empty(), 'un tiers retiré à la main reste retiré');

		$eProofUpdated = $this->depositRead('Fournil renommé R61b '.uniqid());

		$eThirdPartyOther['name'] = $eProofUpdated['thirdPartyName'];
		\thirdParty\ThirdPartyLib::update($eThirdPartyOther, ['name']);

		$this->assertTrue($this->reload($eProofUpdated)['thirdParty']->empty(), 'la modification d\'un tiers ne rapproche rien');

	}

	/** Créé sous le nom de l'annuaire, le tiers ne ressemble pas au nom lu : le SIREN le rapproche. */
	public function testACreatedThirdPartyMatchesTheProofsOfItsSiren(): void {

		$siren = $this->getSiren();

		$eProof = $this->depositRead('S.A.S. Eleguard Bionolein '.uniqid(), $siren);
		$eProofVatNumber = $this->depositRead(NULL, NULL, ReadLib::getVatNumberBySiren($siren));
		$eProofWrong = $this->depositRead('S.A.S. Eleguard Bionolein '.uniqid(), $this->getSirenWrong($siren));
		$eProofRemoved = $this->removeThirdParty($this->depositRead('S.A.S. Eleguard Bionolein '.uniqid(), $siren));

		$action = $this->createThirdParty('proof', 'Quenouille Distribution R61b '.uniqid(), $eProof, $siren);

		$this->assertEquals(':doCreateProof', $this->getPath($action), 'contrôle du décor : la création depuis la fiche aboutit');

		$eThirdParty = $this->reload($eProof)['thirdParty'];

		$this->assertTrue($eThirdParty->notEmpty(), 'le justificatif d\'où il est créé porte le tiers');
		$this->assertEquals($siren, \thirdParty\ThirdPartyLib::getById($eThirdParty['id'])['siren'], 'avec le SIREN prérempli');
		$this->assertTrue($this->reload($eProofVatNumber)['thirdParty']->is($eThirdParty), 'un justificatif sans nom lu, au numéro de TVA de ce SIREN, le reçoit aussi');
		$this->assertTrue($this->reload($eProofWrong)['thirdParty']->empty(), 'pas celui dont le SIREN a une clé fausse');
		$this->assertTrue($this->reload($eProofRemoved)['thirdParty']->empty(), 'ni celui dont le tiers a été retiré à la main');

	}

	/**
	 * Un SIREN vidé dans le formulaire est respecté (arbitrage du 06/11) : le tiers n'en reçoit aucun, et
	 * aucun autre justificatif ne s'y rattache par lui.
	 */
	public function testACreatedThirdPartyKeepsAClearedSiren(): void {

		$siren = $this->getSiren();

		$eProof = $this->depositRead('S.A.S. Eleguard Bionolein '.uniqid(), $siren);
		$eProofVatNumber = $this->depositRead(NULL, NULL, ReadLib::getVatNumberBySiren($siren));

		$action = $this->createThirdParty('proof', 'Quenouille Distribution R61b '.uniqid(), $eProof);

		$this->assertEquals(':doCreateProof', $this->getPath($action), 'contrôle du décor : la création depuis la fiche aboutit');

		$eThirdParty = $this->reload($eProof)['thirdParty'];

		$this->assertTrue($eThirdParty->notEmpty(), 'le justificatif d\'où il est créé porte le tiers');
		$this->assertEquals(NULL, \thirdParty\ThirdPartyLib::getById($eThirdParty['id'])['siren'], 'sans le SIREN vidé');
		$this->assertTrue($this->reload($eProofVatNumber)['thirdParty']->empty(), 'et le justificatif de ce SIREN ne s\'y rattache pas');

	}

	public function testImportedThirdPartiesMatchTheReadProofs(): void {

		$names = ['Fournil importé R61b '.uniqid(), 'Moulin importé R61b '.uniqid()];
		$proofs = array_map(fn(string $name) => $this->depositRead($name), $names);

		$eStructure = \structure\Structure::getConnected();

		\Cache::redis()->set(\thirdParty\CsvLib::getKey($eStructure), \thirdParty\CsvLib::convertThirdParties([['name'], [$names[0]], [$names[1]]]));
		$preview = \thirdParty\CsvLib::getThirdParties($eStructure);

		$this->assertEquals(2, \thirdParty\CsvLib::importThirdParties($eStructure, $preview['import']), 'les deux tiers du fichier sont créés');
		$this->assertTrue($this->reload($proofs[0])['thirdParty']->empty(), 'l\'import ne rapproche rien lui-même');

		$eTask = \queue\Task::model()
			->select(\queue\Task::getSelection())
			->whereReference($eStructure['id'])
			->whereAction(MatchLib::THIRD_PARTIES)
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertEquals(2, count($eTask['payload']['thirdParties']), 'une tâche porte les deux tiers créés');

		MatchLib::matchCreatedThirdPartiesByTask($eTask);

		foreach($proofs as $eProof) {
			$this->assertTrue($this->isReadThirdParty($this->reload($eProof)), 'chaque tiers importé rapproche le justificatif déjà lu à son nom');
		}

	}

	public function testAClosedProofIsNotMatched(): void {

		$name = 'Fournil clos R61b '.uniqid();

		$eProof = $this->depositRead($name);
		$this->attachOperation($eProof, $this->createOperationGroup(42.0, 'Écriture de ThirdPartyCreate'));

		// Sans FinancialYearLib : la clôture demande ses contrôles et ses écritures, et le cas ne lit que le statut
		\financialYear\FinancialYear::model()->update($this->getFinancialYear(), ['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => \Clock::date()]);
		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

		$this->createThirdPartyByName($name);

		$this->assertTrue($this->reload($eProof)['thirdParty']->empty(), 'la fiche refusant de corriger un justificatif d\'un exercice clos, le tiers créé ne s\'y pose pas');

	}

	/** Le justificatif porte le tiers créé à son nom lu ; `is()` tiendrait aussi pour deux tiers vides. */
	private function isReadThirdParty(Proof $eProof): bool {

		$eThirdParty = \thirdParty\ThirdPartyLib::getByName($eProof['thirdPartyName']);

		return ($eThirdParty->notEmpty() and $eProof['thirdParty']->is($eThirdParty));

	}

	/** Un justificatif lu au nom de `$name`, sans tiers reconnu. */
	private function depositRead(?string $name, ?string $siren = NULL, ?string $vatNumber = NULL): Proof {

		$eProof = $this->depositOk();

		// Sans build() : la lecture pose le nom, le SIREN et le numéro de TVA lus, que le formulaire ne saisit pas
		Proof::model()->update($eProof, ['thirdPartyName' => $name, 'siren' => $siren, 'vatNumber' => $vatNumber, 'reading' => Proof::READ]);

		return $this->reload($eProof);

	}

	/** Le tiers retiré sur la fiche, comme `build()` le marque. */
	private function removeThirdParty(Proof $eProof): Proof {

		$eProof['thirdParty'] = new \thirdParty\ThirdParty();
		$eProof['edited']->value(Proof::THIRD_PARTY, TRUE);

		ProofLib::update($eProof, ['thirdParty', 'edited']);

		return $this->reload($eProof);

	}

	private function createThirdParty(string $origin, string $name, Proof $eProof, string $siren = ''): \Action {

		return $this->runPage('doCreate', 'POST', [
			'origin' => $origin,
			'proof' => (string)$eProof['id'],
			'name' => $name,
			'legalName' => '', 'siret' => '', 'siren' => $siren, 'vatNumber' => '', 'country' => '',
			'supplierAccountNumber' => '', 'customerAccountNumber' => '',
			'contactName' => '', 'contactEmail' => '', 'contactPhone' => '',
		], 'thirdParty/index');

	}

	private function query(string $query, Proof $eProof): \stdClass {

		$action = $this->runPage('query', 'POST', [
			'query' => $query,
			'origin' => 'panel',
			'proof' => (string)$eProof['id'],
		], 'thirdParty/index');

		// L'entrée de création se rend avec le lien vers le justificatif, qui doit porter son id. Le rendu
		// s'écrit sur la sortie, que le test n'a pas à imprimer.
		ob_start();
		$action->run();
		ob_end_clean();

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	private function getPath(\Action $action): ?string {

		$this->assertTrue($action instanceof \ViewAction, 'la création aboutit');

		return new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action);

	}

}
?>
