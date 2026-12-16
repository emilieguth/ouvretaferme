<?php
namespace proof;

/**
 * Un justificatif dont une écriture porte la pièce se conserve (revue des justificatifs du 20/10) :
 * ni corbeille, ni suppression définitive, ni purge, ni retrait de sa dernière page, détaché compris.
 * La pièce se compare à `Proof::getDocument()`, par la collation de la colonne, sur les seules
 * écritures de l'exercice de la date du justificatif et du suivant, et sur les dettes de la clôture de
 * l'exercice précédent (décidé le 13/12), et sur toutes sans date ou pour une date qu'aucun exercice ne
 * contient.
 * Restaurer reste ouvert. Le justificatif sans numéro que le point des dettes cite par le nom de son fichier s'éprouve
 * dans `financialYear\ClosingAccrualProof`, qui en monte le décor. « Voir l'écriture » (R-53) se décide
 * sur le numéro et le tiers.
 *
 * Lancement : dev/test package=proof file=ProofDocumented
 */
class ProofDocumentedTest extends ProofFixtureTest {

	// Les refus que le menu affiche ne se posent qu'à qui pourrait supprimer
	public function setUp(): void {

		parent::setUp();

		$this->connectAs(\structure\Role::FULL);

	}

	public function testACitedProofIsKept(): void {

		$eProof = $this->depositNumbered('FA-Q1-'.uniqid());
		$hash = $this->cite($eProof);

		$this->assertEquals([$eProof['number']], $this->getDocuments($hash), 'contrôle du décor : le rattachement a écrit le numéro en pièce, puis s\'est retiré');

		$eProof = $this->reload($eProof);

		$this->assertTrue($eProof['documented'], 'cité par une écriture');
		$this->assertFalse($eProof['attached'], 'contrôle du décor : détaché');
		$this->assertFalse($eProof->acceptDelete(), 'il ne va pas à la corbeille');
		$this->assertEquals('documented', $eProof->getDeleteRefusal(), 'et le menu dit pourquoi');

		$fw = new \FailWatch();

		ProofLib::delete($eProof);

		$this->assertTrue($fw->has('Proof::delete.documented'), 'la suppression relit la pièce sous verrou : '.$fw);
		$this->assertEquals(Proof::ACTIVE, $this->reload($eProof)['status'], 'et le justificatif reste');

		ProofLib::deleteIfFree($eProof);

		$this->assertEquals(Proof::ACTIVE, $this->reload($eProof)['status'], 'ni la suppression d\'un justificatif libre ne le prend');

		// La relecture sous verrou de `FileLib::delete()` ne s'éprouve pas ici : son refus annule la transaction,
		// qui est aussi celle du décor
		$eFile = $this->getFile($eProof);
		$eFile['proof'] = $this->reload($eProof);

		$this->assertFalse($eFile->acceptDelete(), 'sa dernière page ne se retire pas');

	}

	/**
	 * Le rattachement passe après la pièce : détacher ne rouvrirait pas la suppression.
	 */
	public function testThePieceComesBeforeTheAttachment(): void {

		$eProof = $this->depositNumbered('FA-Q1-'.uniqid());
		$hash = $this->createOperationGroup(42.0, 'Écriture de ProofDocumented');

		$this->attachOperation($eProof, $hash);

		$eProof = $this->reload($eProof);

		$this->assertEquals([TRUE, TRUE], [$eProof['documented'], $eProof['attached']], 'contrôle du décor : rattaché et cité');
		$this->assertEquals('documented', $eProof->getDeleteRefusal(), 'la pièce passe en premier');

	}

	/**
	 * Une pièce saisie en minuscules désigne le même justificatif : la comparaison est celle de la base.
	 */
	public function testThePieceIsComparedByTheDatabase(): void {

		$number = 'FA-Q1-'.uniqid();

		$eProof = $this->depositNumbered($number);
		$hash = $this->createOperationGroup(42.0, 'Écriture de ProofDocumented');

		$this->setDocument($hash, strtolower($number).' ');

		$this->assertTrue($this->reload($eProof)['documented'], 'une autre casse et une espace finale désignent la même pièce');

		$eProofOther = $this->depositNumbered('FA-Q1-'.uniqid());

		$this->assertFalse($this->reload($eProofOther)['documented'], 'un autre numéro, aucune écriture');

	}

	public function testACitedProofInTheTrashIsKept(): void {

		$eProof = $this->depositNumbered('FA-Q1-'.uniqid());

		ProofLib::delete($eProof);

		$hash = $this->createOperationGroup(42.0, 'Écriture de ProofDocumented');
		$this->setDocument($hash, $eProof['number']);

		$eProofDeleted = $this->reload($eProof);
		ProofLib::fillPurgeDates(new \Collection([$eProofDeleted]));

		$this->assertEquals(Proof::DELETED, $eProofDeleted['status'], 'contrôle du décor : à la corbeille avant que l\'écriture le cite');
		$this->assertFalse($eProofDeleted->acceptPurge(), 'il ne se supprime pas définitivement');
		$this->assertEquals('documented', $eProofDeleted->getPurgeRefusal(), 'et le menu dit pourquoi');
		$this->assertEquals(NULL, $eProofDeleted['purgeDate'], 'aucune date de suppression définitive');

		$fw = new \FailWatch();

		ProofLib::purge($eProofDeleted, \securing\LogSetting::EVENT_PROOF_DELETE);

		$this->assertTrue($fw->has('Proof::purge.documented'), 'la purge relit la pièce sous verrou : '.$fw);

		$this->setClock(date('Y-m-d H:i:s', \Clock::shift('+ '.(ProofSetting::TRASH_DAYS + 1).' day')));

		ProofLib::purgeTrash();

		$this->assertEquals(Proof::DELETED, $this->reload($eProof)['status'], 'le vidage de la corbeille le laisse');

		ProofLib::restore($this->reload($eProof));

		$this->assertEquals(Proof::ACTIVE, $this->reload($eProof)['status'], 'il se restaure');

	}

	public function testAFreeProofGoesToTheTrash(): void {

		$eProof = $this->reload($this->depositNumbered('FA-Q1-'.uniqid()));

		$this->assertEquals([FALSE, TRUE, NULL], [$eProof['documented'], $eProof->acceptDelete(), $eProof->getDeleteRefusal()], 'libre, il va à la corbeille');

		ProofLib::delete($eProof);

		$eProofDeleted = $this->reload($eProof);

		$this->assertEquals([TRUE, NULL], [$eProofDeleted->acceptPurge(), $eProofDeleted->getPurgeRefusal()], 'et se supprime définitivement');

	}

	/**
	 * Un numéro qui porte « , » s'écrit en pièce sans elle, à la création des écritures comme au report
	 * du numéro sur les écritures rattachées, et reste reconnu.
	 */
	public function testANumberWithACommaIsKept(): void {

		$eProof = $this->depositNumbered('FA, Q1 '.uniqid());
		$document = str_replace(', ', ' ', $eProof['number']);

		$hash = $this->createOperationGroup(42.0, 'Écriture de ProofDocumented');

		$this->attachOperation($eProof, $hash);

		$this->assertEquals([$document], $this->getDocuments($hash), 'le report écrit le numéro sans sa virgule');
		$this->assertTrue($this->reload($eProof)['documented'], 'et le justificatif est reconnu');

		$eProof = $this->reload($eProof);

		$cOperation = WritingLib::getOperations($eProof, WritingLib::AMOUNT_MISMATCH, 42.0, \journal\Operation::DEBIT, 'Écriture de ProofDocumented', NULL, $this->getFinancialYear());

		$this->assertEquals([$document], array_values(array_unique($cOperation->getColumn('document'))), 'la création écrit la même pièce');

	}

	/**
	 * « Voir l'écriture » (R-53) demande le numéro et un tiers, quand la conservation se décide sans le
	 * tiers.
	 */
	public function testTheWrittenOperationAlsoMatchesTheThirdParty(): void {

		$eThirdParty = $this->createThirdParty('Fournil du décor '.uniqid());
		$eThirdPartyOther = $this->createThirdParty('Autre fournil du décor '.uniqid());

		$eProof = $this->depositNumbered('FA-R53-'.uniqid());
		$hash = $this->createOperationGroup(42.0, 'Écriture de ProofDocumented');

		$this->setDocument($hash, $eProof['number']);

		$this->assertTrue(WritingLib::getOperationByNumber($this->reload($eProof))->empty(), 'sans tiers des deux côtés, aucune : le numéro seul ne désigne pas l\'écriture du justificatif');
		$this->assertTrue($this->reload($eProof)['documented'], 'qui reste conservé, la pièce suffisant à la conservation');

		$this->setThirdParty($hash, $eThirdPartyOther);

		$this->assertTrue(WritingLib::getOperationByNumber($this->reload($eProof))->empty(), 'l\'écriture d\'un tiers, le justificatif sans tiers : aucune');

		$eProof['thirdParty'] = $eThirdParty;
		ProofLib::update($eProof, ['thirdParty']);

		$this->assertTrue(WritingLib::getOperationByNumber($this->reload($eProof))->empty(), 'un autre tiers : aucune');
		$this->assertTrue($this->reload($eProof)['documented'], 'alors que le justificatif reste conservé');

		$this->setThirdParty($hash, $eThirdParty);

		$this->assertEquals(min($this->getIds($hash)), WritingLib::getOperationByNumber($this->reload($eProof))['id'], 'le même tiers : l\'écriture');

		$eProofWithoutNumber = $this->reload($this->depositOk());

		$this->assertTrue(WritingLib::getOperationByNumber($eProofWithoutNumber)->empty(), 'sans numéro : aucune');

	}

	/**
	 * Le doublon mis à la corbeille, puis retenu par l'écriture créée depuis son jumeau, montre sur sa fiche
	 * les écritures qui le retiennent (`ProofLib::fillOperationsDocumented()`), et sa fiche existe pour
	 * cela (`ProofLib::hasReadLinks()`). Le jumeau, qui y est rattaché, ne les reprend pas : ses
	 * rattachements les portent déjà.
	 */
	public function testTheTrashedTwinShowsWhatKeepsIt(): void {

		$number = 'FA-Q1-'.uniqid();

		$eProof = $this->depositNumbered($number);
		$eProofTwin = $this->depositNumbered($number);
		$eProofFree = $this->depositNumbered('FA-Q1-'.uniqid());

		ProofLib::delete($eProofTwin);

		$hash = $this->createOperationGroup(42.0, 'Écriture de ProofDocumented');
		$this->attachOperation($eProof, $hash);

		$hashOther = $this->createOperationGroup(18.0, 'Autre écriture de ProofDocumented');
		$this->setDocument($hashOther, strtolower($number).' ');

		// Comme la fiche les lit (`$prepareLinks` de `proof.p.php`)
		$read = function(Proof $eProof): Proof {
			$eProof = $this->reload($eProof);
			ProofLib::fillOperationGroups($eProof);
			ProofLib::fillOperationsDocumented($eProof);
			return $eProof;
		};

		$eProofTwin = $read($eProofTwin);

		$this->assertEquals([Proof::DELETED, TRUE], [$eProofTwin['status'], $eProofTwin['documented']], 'contrôle du décor : le doublon est à la corbeille, retenu par la pièce');
		$this->assertEquals(0, $eProofTwin['linked'], 'contrôle du décor : sans rattachement à lui');
		$this->assertTrue(ProofLib::hasReadLinks($eProofTwin), 'à la corbeille, sa fiche porte la section qui montre les écritures');

		$hashes = $eProofTwin['cOperationDocumented']->getKeys();
		sort($hashes);
		$expected = [$hash, $hashOther];
		sort($expected);

		$this->assertEquals($expected, $hashes, 'le doublon montre les deux groupes qui portent sa pièce, l\'autre casse comprise');
		$this->assertEquals('Écriture de ProofDocumented', $eProofTwin['cOperationDocumented'][$hash]['description'], 'chaque groupe porte son résumé');
		$this->assertTrue($eProofTwin['cOperationDocumented'][$hash]['eFinancialYear']->notEmpty(), 'et son exercice, que le lien du livre journal demande');
		$this->assertEquals(count($this->getIds($hash)), $eProofTwin['cOperationDocumented'][$hash]['number'], 'et son nombre d\'écritures, que la colonne Comptabilité dit');

		$this->assertEquals([$hashOther], $read($eProof)['cOperationDocumented']->getKeys(), 'le jumeau ne reprend pas le groupe qui lui est rattaché');
		$this->assertTrue($read($eProofFree)['cOperationDocumented']->empty(), 'un justificatif libre n\'en montre aucun');

	}

	/**
	 * Les pièces se renumérotent d'un exercice à l'autre : la même pièce, écrite sur l'exercice qui précède
	 * celui de la date du justificatif, ne le montre ni ne le retient. Écrite sur le même exercice ou sur le
	 * suivant, où le produit écrit la pièce d'un exercice clos, elle le montre et le retient. Sur l'exercice
	 * précédent, seule la dette de sa clôture compte, qui cite une facture reçue après (hash en
	 * `HASH_LETTER_ACCRUAL`), pas une autre écriture de son dernier jour. Sans date, ou pour une date
	 * qu'aucun exercice ne contient, toutes les écritures comptent.
	 */
	public function testOnlyTheFinancialYearOfTheDateCounts(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$eFinancialYearBefore = \financialYear\FinancialYearLib::getAll()
			->find(fn(\financialYear\FinancialYear $e) => $e['endDate'] < $eFinancialYear['startDate'])
			->first() ?? new \financialYear\FinancialYear();

		if($this->assertDecorPresent($eFinancialYearBefore->notEmpty(), 'un exercice avant l\'exercice ouvert de la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$number = 'A90-'.uniqid();

		$eProof = $this->depositNumbered($number);
		$this->setDate($eProof, $eFinancialYear['startDate']);

		$hashBefore = $this->createOperationGroup(23.90, 'Écriture de l\'exercice précédent', $eFinancialYearBefore['endDate']);
		$this->setDocument($hashBefore, $number);
		$this->setFinancialYear($hashBefore, $eFinancialYearBefore);

		$read = function(Proof $eProof): Proof {
			$eProof = $this->reload($eProof);
			ProofLib::fillOperationGroups($eProof);
			ProofLib::fillOperationsDocumented($eProof);
			return $eProof;
		};

		$eProofRead = $read($eProof);

		$this->assertFalse($eProofRead['documented'], 'la pièce de l\'exercice précédent ne retient pas le justificatif');
		$this->assertTrue($eProofRead->acceptDelete(), 'qui va à la corbeille');
		$this->assertTrue($eProofRead['cOperationDocumented']->empty(), 'et dont la fiche ne la montre pas');

		$numberNext = 'FA-NEXT-'.uniqid();

		$eProofNext = $this->depositNumbered($numberNext);
		$this->setDate($eProofNext, $eFinancialYearBefore['endDate']);

		$this->assertEquals([$eFinancialYearBefore['id'], $eFinancialYear['id']], ProofLib::getDocumentFinancialYears($this->reload($eProofNext))->getIds(), 'contrôle du décor : l\'exercice ouvert suit celui de la date');

		$hashNext = $this->createOperationGroup(23.90, 'Écriture de l\'exercice suivant');
		$this->setDocument($hashNext, $numberNext);

		$eProofRead = $read($eProofNext);

		$this->assertTrue($eProofRead['documented'], 'la pièce de l\'exercice suivant retient le justificatif');
		$this->assertEquals('documented', $eProofRead->getDeleteRefusal(), 'qui ne va pas à la corbeille');
		$this->assertEquals([$hashNext], $eProofRead['cOperationDocumented']->getKeys(), 'et dont la fiche la montre');

		// Une facture reçue le 10 janvier pour un service de l'exercice précédent, écrite en dette à sa clôture
		// sous son numéro, et son justificatif au même numéro, non rattaché
		$numberAccrual = 'FA-FNP-'.uniqid();

		$eProofAccrual = $this->depositNumbered($numberAccrual);
		$this->setDate($eProofAccrual, date('Y-m-d', strtotime($eFinancialYear['startDate'].' + 9 day')));

		$hashOrdinary = $this->createOperationGroup(23.90, 'Écriture ordinaire du dernier jour', $eFinancialYearBefore['endDate']);
		$this->setDocument($hashOrdinary, $numberAccrual);
		$this->setFinancialYear($hashOrdinary, $eFinancialYearBefore);

		$this->assertFalse($read($eProofAccrual)['documented'], 'une écriture ordinaire du dernier jour de l\'exercice précédent ne le retient pas');

		$hashAccrual = $this->createOperationGroup(23.90, 'Facture non parvenue', $eFinancialYearBefore['endDate'], letter: \journal\JournalSetting::HASH_LETTER_ACCRUAL);
		$this->setDocument($hashAccrual, $numberAccrual);
		$this->setFinancialYear($hashAccrual, $eFinancialYearBefore);

		$eProofRead = $read($eProofAccrual);

		$this->assertTrue($eProofRead['documented'], 'la dette de la clôture précédente le retient');
		$this->assertEquals('documented', $eProofRead->getDeleteRefusal(), 'il ne va pas à la corbeille');
		$this->assertEquals([$hashAccrual], $eProofRead['cOperationDocumented']->getKeys(), 'et sa fiche montre la dette, sans l\'écriture ordinaire');

		$eProofUndated = $this->depositNumbered($number);
		$eProofOutside = $this->depositNumbered($number);
		$this->setDate($eProofOutside, '1990-06-15');

		// Les trois dans la même lecture, chacun sous sa borne
		$cProof = new \Collection([
			$eProof['id'] => ProofLib::getById($eProof['id']),
			$eProofUndated['id'] => ProofLib::getById($eProofUndated['id']),
			$eProofOutside['id'] => ProofLib::getById($eProofOutside['id']),
		]);
		ProofLib::fillDocumented($cProof);

		$this->assertEquals([FALSE, TRUE, TRUE], $cProof->getColumn('documented'), 'daté de l\'exercice ouvert, non retenu ; sans date, retenu ; daté hors de tout exercice, retenu');
		$this->assertEquals([$hashBefore], $read($eProofUndated)['cOperationDocumented']->getKeys(), 'sans date, la fiche montre l\'écriture de l\'exercice précédent');

		$hash = $this->createOperationGroup(23.90, 'Écriture du même exercice');
		$this->setDocument($hash, strtolower($number));

		$eProofRead = $read($eProof);

		$this->assertTrue($eProofRead['documented'], 'la pièce du même exercice le retient');
		$this->assertEquals('documented', $eProofRead->getDeleteRefusal(), 'il ne va plus à la corbeille');
		$this->assertEquals([$hash], $eProofRead['cOperationDocumented']->getKeys(), 'et sa fiche ne montre que l\'écriture du même exercice');

	}

	/**
	 * Le doublon d'un jumeau actif qui porte la même pièce n'est plus retenu par elle (décidé le 13/12) : le
	 * jumeau, retenu, la conserve, et le doublon va à la corbeille. Le régime ne change ni la pièce écrite ni la
	 * règle, les quatre le prouvent.
	 */
	public function testADuplicateOfACitedTwinGoesToTheTrash(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->setRegime($accountingMode, $hasVat);

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			[$eProofTwin, $eProofDuplicate] = $this->depositTwins();

			$hash = $this->createOperationGroup(92.36, 'Écriture du jumeau');
			$this->attachOperation($eProofTwin, $hash);

			$this->assertEquals([$eProofTwin['number']], $this->getDocuments($hash), $regime.', contrôle du décor : le rattachement du jumeau a écrit sa pièce');

			$eProofTwin = $this->reload($eProofTwin);
			$eProofDuplicate = $this->reload($eProofDuplicate);

			$this->assertTrue($eProofTwin['documented'], $regime.' : le jumeau rattaché reste retenu par la pièce');
			$this->assertFalse($eProofDuplicate['documented'], $regime.' : le doublon ne l\'est plus, le jumeau conserve la pièce');
			$this->assertEquals([TRUE, NULL], [$eProofDuplicate->acceptDelete(), $eProofDuplicate->getDeleteRefusal()], $regime.' : le doublon va à la corbeille');

			$fw = new \FailWatch();

			ProofLib::delete($eProofDuplicate);

			$this->assertTrue($fw->ok(), $regime.' : la relecture sous verrou l\'accepte : '.$fw);
			$this->assertEquals(Proof::DELETED, $this->reload($eProofDuplicate)['status'], $regime.' : le doublon est à la corbeille');

			$eProofDeleted = $this->reload($eProofDuplicate);

			$this->assertEquals([TRUE, 'documented'], [$eProofDeleted['documented'], $eProofDeleted->getPurgeRefusal()], $regime.' : à la corbeille, sans jumeau, la pièce le retient de nouveau et il ne se purge pas');
			$this->assertEquals([Proof::ACTIVE, TRUE], [$this->reload($eProofTwin)['status'], $this->reload($eProofTwin)['documented']], $regime.' : le jumeau reste, retenu');

		});

	}

	/**
	 * Sans jumeau actif, le doublon retrouve la pièce : le jumeau à la corbeille avant l'écriture ne la conserve
	 * plus. Restauré, il redevient le jumeau qui la conserve.
	 */
	public function testADuplicateIsKeptWithoutItsTwin(): void {

		[$eProofTwin, $eProofDuplicate] = $this->depositTwins();

		ProofLib::delete($eProofTwin);

		$hash = $this->createOperationGroup(92.36, 'Écriture du doublon');
		$this->setDocument($hash, $eProofDuplicate['number']);

		$eProofDuplicate = $this->reload($eProofDuplicate);

		$this->assertTrue($eProofDuplicate['duplicateOf']->empty(), 'contrôle du décor : le jumeau à la corbeille n\'est plus celui du doublon');
		$this->assertTrue($eProofDuplicate['documented'], 'le doublon est retenu par la pièce');
		$this->assertEquals('documented', $eProofDuplicate->getDeleteRefusal(), 'il ne va pas à la corbeille');

		$fw = new \FailWatch();

		ProofLib::delete($eProofDuplicate);

		$this->assertTrue($fw->has('Proof::delete.documented'), 'la relecture sous verrou le refuse : '.$fw);

		ProofLib::restore($this->reload($eProofTwin));

		$eProofDuplicate = $this->reload($eProofDuplicate);

		$this->assertTrue($eProofDuplicate['duplicateOf']->is($eProofTwin), 'contrôle du décor : restauré, le jumeau redevient celui du doublon');
		$this->assertEquals([TRUE, FALSE], [$this->reload($eProofTwin)['documented'], $eProofDuplicate['documented']], 'le jumeau conserve la pièce, le doublon est libre');

	}

	/** Deux dépôts du même vendeur au même numéro : le second est le doublon du premier (`MatchLib::match()`). */
	private function depositTwins(): array {

		$eThirdParty = $this->createThirdPartyByName('Fournisseur du doublon '.uniqid());
		$number = 'FA-DBL-'.uniqid();

		$cProof = new \Collection();

		foreach([0, 1] as $position) {

			$eProof = $this->depositOk();
			$eProof['number'] = $number;
			$eProof['thirdParty'] = $eThirdParty;

			ProofLib::update($eProof, ['number', 'thirdParty']);

			$cProof[$position] = $this->reload($eProof);

		}

		$this->assertTrue($cProof[1]['duplicateOf']->is($cProof[0]), 'contrôle du décor : le second dépôt est le doublon du premier');

		return [$cProof[0], $cProof[1]];

	}

	private function setRegime(string $accountingMode, bool $hasVat): void {

		// Sans FinancialYearLib : le cas ne lit que la tenue, que le formulaire de l'exercice change avec d'autres réglages
		\financialYear\FinancialYear::model()->update($this->getFinancialYear(), [
			'accountingMode' => $accountingMode,
		]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->setStructureHasVat($hasVat);

	}

	private function setDate(Proof $eProof, string $date): void {

		$eProof['date'] = $date;

		ProofLib::update($eProof, ['date']);

	}

	private function setFinancialYear(string $hash, \financialYear\FinancialYear $eFinancialYear): void {

		// Sans OperationLib, pour la même raison que setDocument() : le cas ne lit que l'exercice
		\journal\Operation::model()
			->whereHash($hash)
			->update(['financialYear' => $eFinancialYear]);

	}

	private function createThirdParty(string $name): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty(['name' => $name]);

		\thirdParty\ThirdPartyLib::create($eThirdParty); // Sans build() : il ne vérifierait que le nom, requis et unique, que uniqid() rend unique.

		return $eThirdParty;

	}

	private function setThirdParty(string $hash, \thirdParty\ThirdParty $eThirdParty): void {

		// Sans OperationLib, pour la même raison que setDocument()
		\journal\Operation::model()
			->whereHash($hash)
			->update(['thirdParty' => $eThirdParty]);

	}

	private function getIds(string $hash): array {

		return \journal\Operation::model()
			->select('id')
			->whereHash($hash)
			->getColumn('id');

	}

	private function depositNumbered(string $number): Proof {

		$eProof = $this->depositOk();
		$eProof['number'] = $number;

		ProofLib::update($eProof, ['number']);

		return $eProof;

	}

	/** Une écriture rattachée au justificatif puis détachée, dont la pièce est ensuite saisie au numéro du justificatif. */
	private function cite(Proof $eProof): string {

		$hash = $this->createOperationGroup(42.0, 'Écriture de ProofDocumented');

		$this->attachOperation($eProof, $hash);

		$documents = $this->getDocuments($hash);

		$eProofOperation = Operation::model()
			->select(['id', 'proof', 'hash'])
			->whereProof($eProof)
			->whereHash($hash)
			->get();

		OperationLib::delete($eProofOperation);

		// Le détachement efface le numéro qu'il avait recopié (`DocumentFill`), la pièce citée est donc saisie
		// de nouveau sur les écritures, comme à la main
		$this->setDocument($hash, $documents[0]);

		return $hash;

	}

	private function setDocument(string $hash, string $document): void {

		// Sans OperationLib : la pièce s'écrit par la saisie de l'écriture, qui demande le formulaire entier, et
		// le cas ne lit que la colonne
		\journal\Operation::model()
			->whereHash($hash)
			->update(['document' => $document]);

	}

	private function getDocuments(string $hash): array {

		return array_values(array_unique(\journal\Operation::model()
			->select('document')
			->whereHash($hash)
			->getColumn('document')));

	}

}
?>
