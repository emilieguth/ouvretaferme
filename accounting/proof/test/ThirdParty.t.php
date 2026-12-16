<?php
namespace proof;

/**
 * L2d, bout 4 : le tiers d'un justificatif.
 *
 * - Création depuis la fiche (TA) : la page des tiers lit le justificatif, préremplit le tiers par
 *   `ProofLib::fillThirdParty()`, puis rattache le tiers créé par `build()` sur `thirdParty`, ce qui
 *   le marque corrigé. Le test rejoue ces trois temps comme `thirdParty/page/index.p.php` les mène.
 * - Proposition D6 (R-11b) : `ProofLib::getThirdPartyRetained()` rend le tiers retenu à la main pour
 *   un autre justificatif au même nom lu, et ne pose rien.
 *
 * Les lectures se posent par `ProofLib::update()`, le chemin de `ReadLib::write()`, sans modèle.
 *
 * Lancement : dev/test package=proof file=ThirdParty
 */
class ThirdPartyTest extends ProofFixtureTest {

	const NAME = 'Quenouille Ardoisière';

	public function setUp(): void {

		parent::setUp();

		$this->connectAuthor();

	}

	public function testFillingTakesWhatWasRead(): void {

		$siren = $this->getSiren();
		$vatNumber = ReadLib::getVatNumberBySiren($siren);

		$eProof = $this->readAs(self::NAME, $siren, $vatNumber);

		$eThirdParty = new \thirdParty\ThirdParty(['name' => NULL]);

		ProofLib::fillThirdParty($eProof, $eThirdParty, fn(array $params) => NULL);

		$this->assertEquals(self::NAME, $eThirdParty['name'], 'l\'annuaire muet, le nom lu préremplit le tiers');
		$this->assertEquals($siren, $eThirdParty['siren'], 'le SIREN lu aussi');
		$this->assertEquals($vatNumber, $eThirdParty['vatNumber'], 'et le numéro de TVA');
		$this->assertTrue($this->reload($eProof)['thirdParty']->empty(), 'rien n\'est écrit sur le justificatif');

		$eThirdParty = new \thirdParty\ThirdParty(['name' => NULL]);

		ProofLib::fillThirdParty($this->readAs(self::NAME, $this->getSirenWrong($siren)), $eThirdParty, fn(array $params) => throw new \Exception('l\'annuaire ne s\'appelle pas sans SIREN sûr'));

		$this->assertEquals([self::NAME, NULL], [$eThirdParty['name'], $eThirdParty['siren']], 'un SIREN à clé fausse ne préremplit rien et n\'appelle pas l\'annuaire');

	}

	/** Le cas du 06/11 : un en-tête pâle se lit mal, le SIREN et le numéro de TVA bien. */
	public function testFillingTakesTheOfficialName(): void {

		$siren = $this->getSiren();
		$eProof = $this->readAs('S.A.S. Eleguard Bionolein', $siren, ReadLib::getVatNumberBySiren($siren));

		$this->assertTrue(MatchLib::getThirdParty($eProof, $this->eStructure)->empty(), 'contrôle du décor : aucun tiers à reconnaître');

		$requested = [];
		$request = function(array $params) use($siren, &$requested): string {
			$requested[] = $params['q'];
			return $this->getCompanyApiResponse($siren, 'QUENOUILLE DISTRIBUTION');
		};

		$eThirdParty = new \thirdParty\ThirdParty(['name' => NULL]);
		ProofLib::fillThirdParty($eProof, $eThirdParty, $request);

		$this->assertEquals([$siren], $requested, 'l\'annuaire est interrogé sur le SIREN');
		$this->assertEquals(['Quenouille Distribution', 'Quenouille Distribution', $siren], [$eThirdParty['name'], $eThirdParty['legalName'], $eThirdParty['siren']], 'le nom de l\'annuaire remplace le nom lu, comme nom et comme raison sociale');

		$eThirdParty = new \thirdParty\ThirdParty(['name' => NULL]);
		ProofLib::fillThirdParty($eProof, $eThirdParty, fn(array $params) => $this->getCompanyApiResponse($this->getSiren(), 'AUTRE SOCIETE'));

		$this->assertEquals('S.A.S. Eleguard Bionolein', $eThirdParty['name'], 'une réponse pour une autre société ne nomme pas le tiers');

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'Nom tapé']);
		ProofLib::fillThirdParty($eProof, $eThirdParty, fn(array $params) => throw new \Exception('l\'annuaire ne s\'appelle pas sur un nom tapé'));

		$this->assertEquals('Nom tapé', $eThirdParty['name'], 'un nom tapé dans l\'autocomplétion reste');

	}

	/**
	 * Le nom lu que rien n'a confirmé préremplit la création quand il n'y a rien de mieux (décidé le
	 * 2026-11-13), et ne passe ni devant le nom lu confirmé, ni devant celui de l'annuaire, ni devant un
	 * nom tapé. Le justificatif n'en garde aucune trace.
	 */
	public function testFillingTakesTheDoubtfulNameLast(): void {

		$siren = $this->getSiren();
		$fail = fn(array $params) => throw new \Exception('l\'annuaire ne s\'appelle pas sans SIREN sûr');

		$eProof = $this->readAs(NULL, nameDoubtful: 'Joulia Chevalard');

		$eThirdParty = new \thirdParty\ThirdParty(['name' => NULL, 'legalName' => NULL]);
		ProofLib::fillThirdParty($eProof, $eThirdParty, $fail);

		$this->assertEquals(['Joulia Chevalard', NULL, NULL, NULL], [$eThirdParty['name'], $eThirdParty['legalName'], $eThirdParty['siren'], $eThirdParty['vatNumber']], 'seul, le nom incertain préremplit le nom, et rien d\'autre');
		$eProofReloaded = $this->reload($eProof);
		$this->assertEquals([NULL, 'Joulia Chevalard'], [$eProofReloaded['thirdPartyName'], $eProofReloaded['thirdPartyNameDoubtful']], 'le justificatif reste tel qu\'il a été lu');

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'Nom tapé']);
		ProofLib::fillThirdParty($eProof, $eThirdParty, $fail);

		$this->assertEquals('Nom tapé', $eThirdParty['name'], 'un nom tapé passe devant');

		$eThirdParty = new \thirdParty\ThirdParty(['name' => NULL]);
		ProofLib::fillThirdParty($this->readAs(self::NAME, nameDoubtful: 'Joulia Chevalard'), $eThirdParty, $fail);

		$this->assertEquals(self::NAME, $eThirdParty['name'], 'le nom lu confirmé passe devant');

		$eThirdParty = new \thirdParty\ThirdParty(['name' => NULL]);
		ProofLib::fillThirdParty($this->readAs(NULL, $siren, nameDoubtful: 'Joulia Chevalard'), $eThirdParty, fn(array $params) => $this->getCompanyApiResponse($siren, 'QUENOUILLE DISTRIBUTION'));

		$this->assertEquals(['Quenouille Distribution', $siren], [$eThirdParty['name'], $eThirdParty['siren']], 'le nom de l\'annuaire passe devant');

		$eThirdParty = new \thirdParty\ThirdParty(['name' => NULL]);
		ProofLib::fillThirdParty($this->readAs(NULL, $siren, nameDoubtful: 'Joulia Chevalard'), $eThirdParty, fn(array $params) => NULL);

		$this->assertEquals(['Joulia Chevalard', $siren], [$eThirdParty['name'], $eThirdParty['siren']], 'l\'annuaire muet, le nom incertain revient, avec le SIREN sûr');

	}

	/** « Choisir le tiers » se propose dès que la lecture a de quoi préremplir la création, nom incertain compris (13/11). */
	public function testCreatingIsOfferedWhenSomethingWasRead(): void {

		$siren = $this->getSiren();

		$this->assertTrue($this->readAs(NULL, nameDoubtful: 'Joulia Chevalard')->acceptCreateThirdParty(), 'un nom incertain seul suffit');
		$this->assertTrue($this->readAs(self::NAME)->acceptCreateThirdParty(), 'un nom lu confirmé aussi');
		$this->assertTrue($this->readAs(NULL, $siren)->acceptCreateThirdParty(), 'un SIREN sûr aussi');
		$this->assertFalse($this->readAs(NULL, $this->getSirenWrong($siren))->acceptCreateThirdParty(), 'un SIREN à clé fausse ne suffit pas');
		$this->assertFalse($this->readAs(NULL)->acceptCreateThirdParty(), 'rien de lu, rien à créer');

		$eProof = $this->readAs(NULL, nameDoubtful: 'Joulia Chevalard');
		$eProof['thirdParty'] = $this->createThirdPartyByName(self::NAME);

		$this->assertFalse($eProof->acceptCreateThirdParty(), 'un justificatif qui a son tiers n\'en propose pas d\'autre');

	}

	/**
	 * Le SIREN se pose sur le tiers que l'utilisateur choisit (arbitrage (a) du 06/11), s'il n'en a
	 * aucun et qu'aucun autre tiers ne le porte.
	 */
	public function testChoosingAThirdPartyGivesItTheSiren(): void {

		$siren = $this->getSiren();

		$eThirdParty = $this->createThirdPartyByName(self::NAME);
		$eThirdPartyRead = $this->createThirdPartyByName('Ardoisière du Causse');

		$eProof = $this->readAs(self::NAME, $siren);
		$eProof['thirdParty'] = $eThirdPartyRead;

		// Posé sans `build()`, comme la lecture qui reconnaît le tiers
		ProofLib::update($eProof, ['thirdParty']);

		$this->assertEquals(NULL, $this->getThirdPartySiren($eThirdPartyRead), 'un tiers reconnu par la lecture ne reçoit pas le SIREN');

		$this->choose($eProof, $eThirdPartyRead);

		$this->assertEquals(NULL, $this->getThirdPartySiren($eThirdPartyRead), 'ni gardé tel quel sur la fiche, ce qui ne construit rien');

		$this->choose($eProof, $eThirdParty);

		$this->assertEquals($siren, $this->getThirdPartySiren($eThirdParty), 'choisi sur la fiche, le tiers reçoit le SIREN du justificatif');

		$this->assertEquals($eThirdParty['id'], $this->readAsMatched('Autre nom lu', $siren)['id'], 'les justificatifs suivants le reconnaissent par lui');

	}

	/**
	 * « Retenir » ne pose pas le SIREN (arbitrage du 06/11) : le tiers retenu ne vient que du nom lu,
	 * qui peut être celui du client.
	 */
	public function testRetainingDoesNotGiveTheSiren(): void {

		$siren = $this->getSiren();

		$eThirdParty = $this->createThirdPartyByName(self::NAME);
		$this->choose($this->readAs(self::NAME), $eThirdParty);

		$eProof = $this->readAs(self::NAME, $siren);

		$this->assertEquals($eThirdParty['id'], ProofLib::getThirdPartyRetained($this->reload($eProof))['id'], 'contrôle du décor : le tiers est proposé');

		$this->retain($eProof, $eThirdParty);

		$this->assertTrue($this->reload($eProof)['thirdParty']->is($eThirdParty), 'retenu, le tiers est posé');
		$this->assertEquals(NULL, $this->getThirdPartySiren($eThirdParty), 'sans recevoir le SIREN');

	}

	/**
	 * Les justificatifs suivants suivent un tiers retenu (étape (iii)), et un autre tiers choisi sur la
	 * fiche, qui reçoit le SIREN, l'emporte ensuite (étape (i), arbitrage D1 du 06/11).
	 */
	public function testACorrectionAfterRetainingLeadsTheNextProofs(): void {

		$siren = $this->getSiren();

		$eThirdPartyRetained = $this->createThirdPartyByName(self::NAME);
		$this->choose($this->readAs(self::NAME), $eThirdPartyRetained);

		$this->retain($this->readAs(self::NAME, $siren), $eThirdPartyRetained);

		$eProof = $this->readAs('Autre nom lu', $siren);
		$eProof['thirdParty'] = MatchLib::getThirdParty($eProof, $this->eStructure);

		$this->assertTrue($eProof['thirdParty']->is($eThirdPartyRetained), 'le justificatif suivant du SIREN suit le tiers retenu');

		// Posé sans `build()`, comme la lecture qui reconnaît le tiers
		ProofLib::update($eProof, ['thirdParty']);

		$eThirdParty = $this->createThirdPartyByName('Brimbelle Voltaïque');
		$this->choose($eProof, $eThirdParty);

		$this->assertEquals($siren, $this->getThirdPartySiren($eThirdParty), 'corrigé, l\'autre tiers reçoit le SIREN');
		$this->assertEquals($eThirdParty['id'], $this->readAsMatched(self::NAME, $siren)['id'], 'et le justificatif suivant va au tiers corrigé, même au nom du tiers retenu');

	}

	public function testChoosingAThirdPartyKeepsItsSiren(): void {

		$siren = $this->getSiren();
		$sirenOther = $this->getSiren();

		$eThirdPartySiret = $this->createThirdPartyByName(self::NAME, siret: $sirenOther.'00017');
		$this->choose($this->readAs(self::NAME, $siren), $eThirdPartySiret);

		$this->assertEquals(NULL, $this->getThirdPartySiren($eThirdPartySiret), 'un tiers qui a un SIRET ne reçoit pas d\'autre SIREN');

		$eThirdPartyHolder = $this->createThirdPartyByName('Ardoisière du Causse', siren: $siren);
		$eThirdParty = $this->createThirdPartyByName('Brimbelle Voltaïque');

		$this->choose($this->readAs(self::NAME, $siren), $eThirdParty);

		$this->assertEquals(NULL, $this->getThirdPartySiren($eThirdParty), 'un SIREN qu\'un autre tiers porte déjà ne se pose pas');
		$this->assertEquals($siren, $this->getThirdPartySiren($eThirdPartyHolder), 'et reste au tiers qui le porte');

		$eThirdPartyWrong = $this->createThirdPartyByName('Zéphyrine Pommeraie');

		$this->choose($this->readAs(self::NAME, $this->getSirenWrong($this->getSiren())), $eThirdPartyWrong);

		$this->assertEquals(NULL, $this->getThirdPartySiren($eThirdPartyWrong), 'un SIREN à clé fausse ne se pose pas');

	}

	public function testACreatedThirdPartyIsAttachedAndMarked(): void {

		$eProof = $this->readAs(self::NAME);

		$this->assertTrue($eProof->acceptCorrect(), 'contrôle du décor : le justificatif se corrige');

		$eThirdParty = $this->createThirdPartyByName(self::NAME);

		$fw = new \FailWatch();

		$l = new \PropertyList('update');
		$eProof->build(['thirdParty'], ['thirdParty' => $eThirdParty['id']], $l);

		$this->assertTrue($fw->ok(), 'le tiers créé se rattache : '.$fw);

		ProofLib::update($eProof, $l->getBuilt());

		$eProof = $this->reload($eProof);

		$this->assertEquals($eThirdParty['id'], $eProof['thirdParty']['id'], 'le justificatif porte le tiers créé');
		$this->assertTrue($eProof['edited']->value(Proof::THIRD_PARTY), 'marqué corrigé, la relecture ne le repose pas');

	}

	public function testAnAttachedProofKeepsItsThirdParty(): void {

		$eProof = $this->reload($this->readAs(self::NAME));
		$eProof['attached'] = TRUE;

		$this->assertTrue($eProof->acceptCorrectProperty('thirdParty'), 'rattaché avec un nom lu seulement, il crée encore son tiers depuis sa fiche');

		$eProof['thirdParty'] = $this->createThirdPartyByName(self::NAME);

		$this->assertFalse($eProof->acceptCorrectProperty('thirdParty'), 'son tiers posé, il ne change plus');

	}

	public function testTheRetainedThirdPartyIsProposedNotSet(): void {

		$eThirdParty = $this->createThirdPartyByName(self::NAME);

		$eProofRetained = $this->readAs(self::NAME);
		$this->choose($eProofRetained, $eThirdParty);

		$eProof = $this->readAs(self::NAME);

		$this->assertEquals($eThirdParty['id'], ProofLib::getThirdPartyRetained($eProof)['id'], 'le tiers retenu pour le même nom lu est proposé');
		$this->assertTrue($this->reload($eProof)['thirdParty']->empty(), 'sans être posé');

		$this->choose($eProof, $eThirdParty);

		$this->assertTrue(ProofLib::getThirdPartyRetained($this->reload($eProof))->empty(), 'retenu à son tour, il n\'est plus proposé');

	}

	public function testNothingIsProposedWithoutARetainedThirdParty(): void {

		// Un tiers à un autre nom que le nom lu : à son nom, il se proposerait par le nom de personne
		// (`ProofLib::getThirdPartyByPersonName()`), et ce test éprouve le tiers retenu seul
		$eThirdParty = $this->createThirdPartyByName('Ardoisière du Causse');

		$eProofRead = $this->readAs(self::NAME);
		$eProofRead['thirdParty'] = $eThirdParty;

		// Posé sans `build()` : c'est le tiers que la lecture reconnaît, qui ne marque rien
		ProofLib::update($eProofRead, ['thirdParty']);

		$this->assertTrue(ProofLib::getThirdPartyRetained($this->readAs(self::NAME))->empty(), 'un tiers reconnu par la lecture n\'est pas un tiers retenu');
		$this->assertTrue(ProofLib::getThirdPartyRetained($this->readAs('Autre nom lu'))->empty(), 'ni un justificatif à un autre nom lu');
		$this->assertTrue(ProofLib::getThirdPartyRetained($this->readAs(NULL))->empty(), 'ni un justificatif sans nom lu');

	}

	public function testAProofCorrectedByHandIsNotProposed(): void {

		$eThirdParty = $this->createThirdPartyByName(self::NAME);
		$eThirdPartyOther = $this->createThirdPartyByName('Ardoisière du Causse');

		$this->choose($this->readAs(self::NAME), $eThirdParty);

		$eProof = $this->readAs(self::NAME);
		$this->choose($eProof, $eThirdPartyOther);

		$this->assertTrue(ProofLib::getThirdPartyRetained($this->reload($eProof))->empty(), 'un tiers choisi à la main n\'est jamais remis en question');

	}

	public function testAThirdPartyRecognizedBySirenIsNotProposed(): void {

		$eThirdParty = $this->createThirdPartyByName(self::NAME);
		$siren = $this->getSiren();
		$eThirdPartySiren = $this->createThirdPartyByName('Ardoisière du Causse', $siren);

		$this->choose($this->readAs(self::NAME), $eThirdParty);

		$eProof = $this->readAs(self::NAME, $siren);
		$eProof['thirdParty'] = $eThirdPartySiren;

		// Posé sans `build()`, comme la lecture qui reconnaît le tiers par son SIREN (`MatchLib::getThirdParty()`)
		ProofLib::update($eProof, ['thirdParty']);

		$this->assertTrue(ProofLib::getThirdPartyRetained($this->reload($eProof))->empty(), 'le SIREN lu prime sur le tiers retenu pour le nom');

	}

	/** Le cas du 06/11 : le nom lu est celui du client, le SIREN celui du fournisseur. */
	public function testASirenRecognitionIsNotChallengedByAName(): void {

		$siren = $this->getSiren();

		$eThirdPartyStarter = $this->createThirdPartyByName('Quenouille Starter');
		$eThirdPartyVoltz = $this->createThirdPartyByName('Brimbelle Voltaïque');

		$this->choose($this->readAs('START TER'), $eThirdPartyStarter);

		$eProof = $this->readAs('START TER', NULL, ReadLib::getVatNumberBySiren($siren));
		$eProof['thirdParty'] = $eThirdPartyVoltz;

		// Posé sans `build()`, comme la lecture qui reconnaît le tiers par les autres justificatifs du SIREN
		ProofLib::update($eProof, ['thirdParty']);

		$this->assertTrue(ProofLib::getThirdPartyRetained($this->reload($eProof))->empty(), 'un justificatif au SIREN sûr qui a son tiers ne se voit pas proposer le tiers retenu pour son nom');

		$eProof = $this->readAs('START TER', $siren);

		$this->assertEquals($eThirdPartyStarter['id'], ProofLib::getThirdPartyRetained($eProof)['id'], 'sans tiers, le tiers retenu pour le nom reste proposé');

		$eThirdPartyStarter['siren'] = $this->getSiren();
		\thirdParty\ThirdPartyLib::update($eThirdPartyStarter, ['siren']);

		$this->assertTrue(ProofLib::getThirdPartyRetained($eProof)->empty(), 'sauf s\'il porte un autre SIREN (D4)');

	}

	public function testTheLatestRetainedThirdPartyIsProposed(): void {

		$eThirdParty = $this->createThirdPartyByName(self::NAME);
		$eThirdPartyLatest = $this->createThirdPartyByName('Ardoisière du Causse');

		$this->choose($this->readAs(self::NAME), $eThirdParty);
		$this->choose($this->readAs(self::NAME), $eThirdPartyLatest);

		$this->assertEquals($eThirdPartyLatest['id'], ProofLib::getThirdPartyRetained($this->readAs(self::NAME))['id'], 'deux tiers retenus : celui du justificatif déposé le plus tard');

	}

	public function testADeletedProofDoesNotPropose(): void {

		// À un autre nom que le nom lu, pour la même raison que dans `testNothingIsProposedWithoutARetainedThirdParty()`
		$eThirdParty = $this->createThirdPartyByName('Ardoisière du Causse');

		$eProofRetained = $this->readAs(self::NAME);
		$this->choose($eProofRetained, $eThirdParty);

		$this->assertEquals($eThirdParty['id'], ProofLib::getThirdPartyRetained($this->readAs(self::NAME))['id'], 'un justificatif actif propose ce qu\'on y a retenu');

		ProofLib::delete($this->reload($eProofRetained));

		$this->assertTrue(ProofLib::getThirdPartyRetained($this->readAs(self::NAME))->empty(), 'un justificatif supprimé ne propose plus rien');

	}

	/**
	 * Le tiers choisi sur la fiche se pose sur chaque autre justificatif actif sans tiers au nom lu exactement
	 * le même, douteux compris, sans le marquer corrigé (décidé le 2026-12-12). Ni un nom qui diffère d'un
	 * caractère ou par la casse, ni un justificatif qui a son tiers, ni un SIREN sûr autre que celui du tiers
	 * (D4), ni la corbeille, ni un tiers retiré à la main ne le reçoivent.
	 */
	public function testAChoiceSpreadsToTheSameNameOnly(): void {

		$siren = $this->getSiren();

		$eThirdParty = $this->createThirdPartyByName('Ardoisière du Causse', $siren);
		$eThirdPartyOther = $this->createThirdPartyByName('Brimbelle Voltaïque');

		$eProof = $this->readAs(self::NAME);

		$eProofSame = $this->readAs(self::NAME);
		$eProofDoubtful = $this->readAs(NULL, nameDoubtful: self::NAME);
		$eProofSameSiren = $this->readAs(self::NAME, $siren);
		$eProofCharacter = $this->readAs('Quenouille Ardoisièra');
		$eProofUpper = $this->readAs(mb_strtoupper(self::NAME));
		$eProofSiren = $this->readAs(self::NAME, $this->getSiren());
		$eProofDeleted = $this->readAs(self::NAME);
		$eProofOther = $this->readAs(self::NAME);
		$eProofRemoved = $this->readAs(self::NAME);

		ProofLib::delete($this->reload($eProofDeleted));

		// Posés sans `build()`, comme la lecture qui reconnaît un tiers
		ProofLib::update(new Proof(['id' => $eProofOther['id'], 'thirdParty' => $eThirdPartyOther]), ['thirdParty']);
		ProofLib::update(new Proof(['id' => $eProofRemoved['id'], 'thirdParty' => $eThirdPartyOther]), ['thirdParty']);

		// Retiré par `build()`, comme sur la fiche
		$eProofRemoved = $this->reload($eProofRemoved);
		$l = new \PropertyList('update');
		$eProofRemoved->build(['thirdParty'], ['thirdParty' => ''], $l);
		ProofLib::update($eProofRemoved, $l->getBuilt());

		$this->assertTrue($this->reload($eProofRemoved)['edited']->value(Proof::THIRD_PARTY), 'contrôle du décor : un tiers retiré à la main');

		$this->choose($eProof, $eThirdParty);

		foreach(['même nom lu' => $eProofSame, 'même nom resté douteux' => $eProofDoubtful, 'même SIREN que le tiers' => $eProofSameSiren] as $case => $eProofSpread) {
			$eProofSpread = $this->reload($eProofSpread);
			$this->assertTrue($eProofSpread['thirdParty']->is($eThirdParty), $case.' : le tiers est posé');
			$this->assertFalse($eProofSpread['edited']->value(Proof::THIRD_PARTY), $case.' : sans être marqué corrigé');
		}

		$this->assertTrue($this->reload($eProofCharacter)['thirdParty']->empty(), 'pas un nom qui diffère d\'un caractère');
		$this->assertTrue($this->reload($eProofUpper)['thirdParty']->empty(), 'ni par la casse');
		$this->assertTrue($this->reload($eProofSiren)['thirdParty']->empty(), 'ni un SIREN sûr autre que celui du tiers');
		$this->assertTrue($this->reload($eProofDeleted)['thirdParty']->empty(), 'ni un justificatif à la corbeille');
		$this->assertTrue($this->reload($eProofOther)['thirdParty']->is($eThirdPartyOther), 'un justificatif qui a son tiers le garde');
		$this->assertTrue($this->reload($eProofRemoved)['thirdParty']->empty(), 'un tiers retiré à la main ne se repose pas');

	}

	/** Un tiers sans SIREN ne contredit aucun SIREN sûr : il se pose aussi sur un justificatif qui en porte un. */
	public function testAThirdPartyWithoutSirenSpreadsToASiren(): void {

		$eThirdParty = $this->createThirdPartyByName('Ardoisière du Causse');

		$eProof = $this->readAs(self::NAME);
		$eProofSiren = $this->readAs(self::NAME, $this->getSiren());

		$this->choose($eProof, $eThirdParty);

		$this->assertEquals(NULL, $this->getThirdPartySiren($eThirdParty), 'contrôle du décor : le tiers reste sans SIREN');
		$this->assertTrue($this->reload($eProofSiren)['thirdParty']->is($eThirdParty), 'le justificatif au SIREN sûr reçoit le tiers');

	}

	/** Un tiers posé sans geste de la main, par la lecture, ne se propage pas. */
	public function testARecognizedThirdPartyDoesNotSpread(): void {

		$eThirdParty = $this->createThirdPartyByName('Ardoisière du Causse');

		$eProof = $this->readAs(self::NAME);
		$eProofSame = $this->readAs(self::NAME);

		// Posé sans `build()`, comme la lecture qui reconnaît un tiers
		ProofLib::update(new Proof(['id' => $eProof['id'], 'thirdParty' => $eThirdParty]), ['thirdParty']);

		$this->assertEquals(0, ProofLib::propagateThirdParty($eProof), 'rien ne se propage');
		$this->assertTrue($this->reload($eProofSame)['thirdParty']->empty(), 'l\'autre justificatif reste sans tiers');

	}

	/** « Corriger le justificatif » propage le tiers choisi comme la fiche. */
	public function testACorrectionSpreadsTheThirdParty(): void {

		$eThirdParty = $this->createThirdPartyByName('Ardoisière du Causse');

		$eProof = $this->readAs(self::NAME);
		$eProofSame = $this->readAs(self::NAME);

		$action = $this->runPage('doComplete', 'POST', ['id' => (string)$eProof['id'], 'thirdParty' => (string)$eThirdParty['id']], 'proof/proof');

		$this->assertFalse($action instanceof \FailAction, 'contrôle du décor : la correction passe');
		$this->assertTrue($this->reload($eProof)['thirdParty']->is($eThirdParty), 'contrôle du décor : le tiers est posé');
		$this->assertTrue($this->reload($eProofSame)['thirdParty']->is($eThirdParty), 'l\'autre justificatif au même nom le reçoit');

	}

	/** Le tiers créé depuis la fiche se propage comme un tiers choisi. */
	public function testACreatedThirdPartySpreads(): void {

		$eProof = $this->readAs(self::NAME);
		$eProofSame = $this->readAs(self::NAME);

		$action = $this->runPage('doCreate', 'POST', ['origin' => 'proof', 'proof' => (string)$eProof['id'], 'name' => 'Ardoisière du Causse'], 'thirdParty/index');

		$this->assertFalse($action instanceof \FailAction, 'contrôle du décor : la création passe');

		$eThirdParty = $this->reload($eProof)['thirdParty'];

		$this->assertTrue($eThirdParty->notEmpty(), 'contrôle du décor : le tiers créé est posé');
		$this->assertTrue($this->reload($eProofSame)['thirdParty']->is($eThirdParty), 'l\'autre justificatif au même nom le reçoit');

	}

	private function getThirdPartySiren(\thirdParty\ThirdParty $eThirdParty): ?string {
		return \thirdParty\ThirdPartyLib::getById($eThirdParty['id'], ['siren'])['siren'];
	}

	/** Le tiers que la lecture reconnaît à un justificatif lu sous ce nom et ce SIREN. */
	private function readAsMatched(?string $name, ?string $siren): \thirdParty\ThirdParty {
		return MatchLib::getThirdParty($this->readAs($name, $siren), $this->eStructure);
	}

	/** La réponse de l'annuaire des entreprises pour une société, réduite à ce que la lecture en prend. */
	private function getCompanyApiResponse(string $siren, string $name): string {

		return json_encode(['results' => [[
			'siren' => $siren,
			'nom_raison_sociale' => $name,
			'nom_complet' => $name,
			'siege' => ['siret' => $siren.'00017'],
		]]]);

	}

	private function readAs(?string $name, ?string $siren = NULL, ?string $vatNumber = NULL, ?string $nameDoubtful = NULL): Proof {

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['thirdPartyName'] = $name;
		$eProof['thirdPartyNameDoubtful'] = $nameDoubtful;
		$eProof['siren'] = $siren;
		$eProof['vatNumber'] = $vatNumber;

		// Posé sans `build()`, comme `ReadLib::write()` qui écrit ce que la lecture a relevé
		ProofLib::update($eProof, ['reading', 'thirdPartyName', 'thirdPartyNameDoubtful', 'siren', 'vatNumber']);

		return ProofLib::getById($eProof['id'], Proof::getSelection());

	}

	/** Le tiers choisi dans la fiche, par la route du quick. */
	private function choose(Proof $eProof, \thirdParty\ThirdParty $eThirdParty): void {

		$this->runQuickThirdParty($eProof, $eThirdParty, []);

	}

	/** « Retenir … », la même route avec la marque de son geste. */
	private function retain(Proof $eProof, \thirdParty\ThirdParty $eThirdParty): void {

		$this->runQuickThirdParty($eProof, $eThirdParty, ['retained' => '1']);

	}

	private function runQuickThirdParty(Proof $eProof, \thirdParty\ThirdParty $eThirdParty, array $input): void {

		$action = $this->runPage('/@module/proof/Proof/doQuick', 'POST', [
			'id' => (string)$eProof['id'],
			'property' => 'thirdParty',
			'thirdParty' => (string)$eThirdParty['id'],
		] + $input, 'proof/proof');

		if($action instanceof \ReloadLayerAction === FALSE) {
			throw new \Exception('choix du tiers refusé : '.get_class($action));
		}

	}

	/**
	 * G3-14 : l'autocomplétion du tiers ne propose de créer que ce qu'elle n'a pas trouvé, sous le nom tapé,
	 * qui préremplit le formulaire de création.
	 */
	public function testCreateIsProposedOnlyForAnUnknownName(): void {

		$cThirdParty = new \Collection([
			new \thirdParty\ThirdParty(['name' => self::NAME]),
			new \thirdParty\ThirdParty(['name' => 'Coopérative du Val']),
		]);

		$this->assertTrue(\thirdParty\ThirdPartyLib::hasName($cThirdParty, self::NAME), 'un résultat porte le nom tapé');
		$this->assertTrue(\thirdParty\ThirdPartyLib::hasName($cThirdParty, '  quenouille ARDOISIÈRE '), 'casse et espaces autour ignorés');
		$this->assertTrue(\thirdParty\ThirdPartyLib::hasName($cThirdParty, 'Coopérative  du   Val'), 'espaces entre les mots ignorés');
		$this->assertFalse(\thirdParty\ThirdPartyLib::hasName($cThirdParty, 'Quenouille'), 'un nom qui commence pareil n\'est pas le même');
		$this->assertFalse(\thirdParty\ThirdPartyLib::hasName(new \Collection(), self::NAME), 'aucun résultat, aucun nom');

		$eProof = $this->depositOk();

		$create = \thirdParty\ThirdPartyUi::getAutocompleteCreate($eProof, 'Ravel & fils', 'proof');

		$this->assertTrue(str_contains($create['itemHtml'], 'Ravel &amp; fils'), 'le libellé nomme le tiers tapé');
		$this->assertTrue(str_ends_with($create['link'], '&proof='.$eProof['id'].'&name=Ravel+%26+fils'), 'le lien le porte au formulaire de création');

		$create = \thirdParty\ThirdPartyUi::getAutocompleteCreate($eProof, '', 'proof');

		$this->assertFalse(str_contains($create['link'], '&name='), 'sans saisie, le lien ne porte aucun nom');

	}

}
?>
