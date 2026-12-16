<?php
namespace proof;

/**
 * Une écriture passe à la validation et à la clôture avec sa pièce comptable ou son justificatif (lot
 * clôture du chantier pieces-justificatives, R-121 à R-137) :
 * - une écriture sans référence dont le groupe porte un justificatif n'est ni comptée au point de
 *   clôture, ni filtrée sous « sans pièce », ni refusée à la validation ; sans justificatif, elle l'est ;
 * - le justificatif compte qu'il soit rattaché au groupe, à l'opération bancaire ou à la ligne de caisse
 *   dont le groupe est issu ;
 * - la marque « sans justificatif requis » passe le point document, côté banque comme côté caisse,
 *   comme elle suffit au livre journal filtré sans justificatif (R-123 révisée, R-128) ;
 * - « Justificatif perdu » le passe aussi, sur le groupe, l'opération bancaire ou la ligne de caisse,
 *   sans valoir pièce, quand les marques d'attente, pas reçu ou autre motif, le laissent (R-51) ;
 * - le filtre `hasDocument=0` rend la population que compte le point de clôture, et `hasDocument=1`
 *   les seules écritures qui ont une pièce comptable, un justificatif ou cette marque : une écriture
 *   verrouillée sans aucun des trois n'est dans aucun des deux filtres (R-133 révisée) ;
 * - la clôture ne se refuse plus faute de pièce (R-134 révisée le 2026-11-12), et le contrôle du FEC compte ce qui manque et
 *   renvoie au filtre (R-132, R-135, R-137).
 *
 * Le paiement lettré avec un achat justifié (R-131) s'éprouve dans `JustifiedLettering`, qui en
 * monte le décor.
 *
 * La règle d'avant les justificatifs, sur la seule référence, ne s'éprouve pas ici : ils sont ouverts
 * à toute structure comptable.
 *
 * Lancement : dev/test package=proof file=MissingDocument
 */
class MissingDocumentTest extends ProofFixtureTest {

	const AMOUNT = 42.17;

	public function setUp(): void {

		parent::setUp();

		$this->connectAs(\structure\Role::FULL);

	}

	public function testProofOnTheGroupIsADocument(): void {

		if($this->requireEmptyDecor() === FALSE) {
			return;
		}

		$hash = $this->createOperationGroup(self::AMOUNT, 'Écriture sans référence du décor');

		$this->assertEquals(2, \journal\OperationLib::countMissingDocuments($this->eStructure, $this->getFinancialYear()), 'sans justificatif, les deux lignes du groupe manquent de pièce');
		$this->assertTrue($this->isListed($hash, 0), 'le filtre « sans pièce » les montre');
		$this->assertFalse($this->isListed($hash, 1), 'et « avec pièce » ne les montre pas');
		$this->assertTrue($this->validateLock()->has('Operation::validate.missingDocument'), 'la validation les refuse');

		$this->assertTrue($this->attachOperation($this->depositOk(), $hash)->ok(), 'le justificatif se rattache au groupe');

		$this->assertEquals(0, \journal\OperationLib::countMissingDocuments($this->eStructure, $this->getFinancialYear()), 'avec son justificatif, le groupe ne manque plus de pièce');
		$this->assertFalse($this->isListed($hash, 0), 'le filtre « sans pièce » ne le montre plus');
		$this->assertTrue($this->isListed($hash, 1), 'et « avec pièce » le montre');
		$this->assertTrue($this->validateLock()->ok(), 'la validation passe');

	}

	public function testProofOnTheSourceIsADocument(): void {

		if($this->requireEmptyDecor() === FALSE) {
			return;
		}

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -1 * self::AMOUNT, 'Opération bancaire justifiée du décor');
		$hashCashflow = $this->createOperationGroup(self::AMOUNT, 'Écriture issue de la banque');
		$this->linkCashflow($eCashflow, $hashCashflow);

		$eCash = $this->createCashForProof($this->createRegisterOpen(100.0), \cash\Cash::BUY_MANUAL, self::AMOUNT, 'Dépense justifiée du décor');
		$hashCash = $this->createOperationGroup(self::AMOUNT, 'Écriture issue de la caisse');
		$this->linkCash($eCash, $hashCash);

		$this->assertTrue($this->isMissing($hashCashflow) and $this->isMissing($hashCash), 'sans justificatif, les deux groupes manquent de pièce');

		$this->assertTrue($this->attachCashflow($this->depositOk(), $eCashflow)->ok(), 'un justificatif se rattache à l\'opération bancaire');
		$this->assertTrue($this->attachCash($this->depositOk(self::getImage('png')), $eCash)->ok(), 'un autre à la ligne de caisse');

		$this->assertFalse($this->isMissing($hashCashflow), 'le justificatif de l\'opération bancaire vaut pièce pour le groupe qui en est issu');
		$this->assertFalse($this->isMissing($hashCash), 'celui de la ligne de caisse aussi');
		$this->assertEquals(0, \journal\OperationLib::countMissingDocuments($this->eStructure, $this->getFinancialYear()), 'et le point de clôture ne compte plus rien');

	}

	public function testNotRequiredPassesTheDocumentPoint(): void {

		if($this->requireEmptyDecor() === FALSE) {
			return;
		}

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -1 * self::AMOUNT, 'Opération bancaire sans justificatif requis');
		$hashCashflow = $this->createOperationGroup(self::AMOUNT, 'Écriture issue de la banque, marquée');
		$this->linkCashflow($eCashflow, $hashCashflow);

		$eCash = $this->createCashForProof($this->createRegisterOpen(100.0), \cash\Cash::BUY_MANUAL, self::AMOUNT, 'Dépense sans justificatif requis');
		$hashCash = $this->createOperationGroup(self::AMOUNT, 'Écriture issue de la caisse, marquée');
		$this->linkCash($eCash, $hashCash);

		$this->assertTrue($this->markCashflow($eCashflow, \bank\Cashflow::NOT_REQUIRED)->ok(), 'l\'opération bancaire se marque sans justificatif requis');
		$this->assertTrue($this->markCash($eCash, \cash\Cash::NOT_REQUIRED)->ok(), 'la ligne de caisse aussi');

		$this->assertFalse($this->isWithoutProof($hashCashflow) or $this->isWithoutProof($hashCash), 'le livre journal filtré sans justificatif tient les deux groupes pour justifiés (R-128)');

		$this->assertFalse($this->isMissing($hashCashflow), 'la marque de l\'opération bancaire passe le point document (R-123)');
		$this->assertFalse($this->isMissing($hashCash), 'celle de la ligne de caisse aussi');
		$this->assertTrue($this->isListed($hashCashflow, 1) and $this->isListed($hashCash, 1), 'les deux groupes sont filtrés avec pièce comptable, justificatif ou sans justificatif requis');
		$this->assertEquals(0, \journal\OperationLib::countMissingDocuments($this->eStructure, $this->getFinancialYear()), 'le point de clôture ne compte rien');
		$this->assertTrue($this->validateLock()->ok(), 'et la validation passe');

	}

	public function testOtherMarksDoNotPass(): void {

		if($this->requireEmptyDecor() === FALSE) {
			return;
		}

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -1 * self::AMOUNT, 'Opération bancaire au justificatif manquant');
		$hashCashflow = $this->createOperationGroup(self::AMOUNT, 'Écriture issue de la banque, justificatif manquant');
		$this->linkCashflow($eCashflow, $hashCashflow);

		$eCash = $this->createCashForProof($this->createRegisterOpen(100.0), \cash\Cash::BUY_MANUAL, self::AMOUNT, 'Dépense au justificatif manquant');
		$hashCash = $this->createOperationGroup(self::AMOUNT, 'Écriture issue de la caisse, justificatif manquant');
		$this->linkCash($eCash, $hashCash);

		$this->assertTrue($this->markCashflow($eCashflow, \bank\Cashflow::MISSING)->ok(), 'l\'opération bancaire se marque justificatif manquant');
		$this->assertTrue($this->markCash($eCash, \cash\Cash::MISSING)->ok(), 'la ligne de caisse aussi');

		$this->assertTrue($this->isMissing($hashCashflow), 'la marque de l\'opération bancaire ne passe pas le point document');
		$this->assertTrue($this->isMissing($hashCash), 'celle de la ligne de caisse non plus');
		$this->assertEquals(4, \journal\OperationLib::countMissingDocuments($this->eStructure, $this->getFinancialYear()), 'le point de clôture compte les quatre lignes');
		$this->assertTrue($this->validateLock()->has('Operation::validate.missingDocument'), 'et la validation les refuse');

	}

	/**
	 * La structure qui marque un justificatif perdu a dit qu'il n'y en aura pas : rien ne reste à faire
	 * pour la clôture. Une marque d'attente laisse le point bloqué.
	 */
	public function testLostPassesTheDocumentPoint(): void {

		if($this->requireEmptyDecor() === FALSE) {
			return;
		}

		$eRegister = $this->createRegisterOpen(100.0);

		foreach([\bank\Cashflow::LOST, \bank\Cashflow::NOT_RECEIVED] as $reason) {

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -1 * self::AMOUNT, 'Opération bancaire du décor, '.$reason);
			$hashCashflow = $this->createOperationGroup(self::AMOUNT, 'Écriture issue de la banque, '.$reason);
			$this->linkCashflow($eCashflow, $hashCashflow);

			$eCash = $this->createCashForProof($eRegister, \cash\Cash::BUY_MANUAL, self::AMOUNT, 'Dépense du décor, '.$reason);
			$hashCash = $this->createOperationGroup(self::AMOUNT, 'Écriture issue de la caisse, '.$reason);
			$this->linkCash($eCash, $hashCash);

			$hashGroup = $this->createPurchaseGroup(self::AMOUNT);

			$this->assertTrue($this->markMissing($eCashflow, $reason)->ok(), 'l\'opération bancaire se marque '.$reason);
			$this->assertTrue($this->markMissing($eCash, $reason)->ok(), 'la ligne de caisse aussi');
			$this->assertTrue($this->markGroup($hashGroup, $reason)->ok(), 'et le groupe saisi à la main');

			$isMissing = ($reason === \bank\Cashflow::NOT_RECEIVED);

			foreach(['banque' => $hashCashflow, 'caisse' => $hashCash, 'groupe' => $hashGroup] as $family => $hash) {

				$this->assertEquals($isMissing, $this->isMissing($hash), $reason.' côté '.$family.' : le point document '.($isMissing ? 'reste' : 'passe'));
				$this->assertEquals($isMissing, $this->isWithoutProof($hash), 'le livre journal filtré sans justificatif dit de même');
				$this->assertEquals($isMissing === FALSE, $this->isLabelledJustified($hash), 'et l\'étiquette du livre journal suit');

			}

			if($isMissing === FALSE) {

				$this->assertEquals(0, \journal\OperationLib::countMissingDocuments($this->eStructure, $this->getFinancialYear()), 'le point de clôture ne compte rien');
				$this->assertTrue($this->validateLock()->ok(), 'la validation passe');
				$this->assertFalse(\journal\Operation::model()->where(OperationLib::getProofSql())->whereHash('IN', [$hashCashflow, $hashCash, $hashGroup])->exists(), 'et aucune des trois ne vaut pièce (R-117)');

			}

		}

		$this->assertTrue($this->validateLock()->has('Operation::validate.missingDocument'), 'les marques « pas reçu » bloquent la validation');

	}

	public function testFilterMatchesTheCount(): void {

		if($this->requireEmptyDecor() === FALSE) {
			return;
		}

		$this->createOperationGroup(self::AMOUNT, 'Écriture sans pièce du décor');

		$hashProof = $this->createOperationGroup(self::AMOUNT, 'Écriture justifiée du décor');
		$this->assertTrue($this->attachOperation($this->depositOk(), $hashProof)->ok(), 'le justificatif se rattache');

		$hashDocument = $this->createOperationGroup(self::AMOUNT, 'Écriture avec référence du décor');
		$hashLocked = $this->createOperationGroup(self::AMOUNT, 'Écriture verrouillée sans pièce du décor');

		// Sans OperationLib : la référence se saisit avec l'écriture, et le numéro se pose par la
		// validation, que le décor monte sans le formulaire ; seule compte ici une valeur posée sur les
		// deux lignes du groupe.
		\journal\Operation::model()
			->whereHash($hashDocument)
			->update(['document' => 'FA-DECOR']);

		\journal\Operation::model()
			->whereHash($hashLocked)
			->update(['number' => 999001]);

		$missing = $this->getListed(0);
		$present = $this->getListed(1);

		$locked = \journal\Operation::model()
			->select('id')
			->whereHash($hashLocked)
			->getCollection()
			->getIds();

		$all = \journal\Operation::model()
			->select('id')
			->whereFinancialYear($this->getFinancialYear())
			->getCollection()
			->getIds();

		$this->assertEquals(2, count($missing), 'seul le groupe sans pièce ni justificatif est filtré');
		$this->assertEquals(\journal\OperationLib::countMissingDocuments($this->eStructure, $this->getFinancialYear()), count($missing), 'le filtre rend le nombre du point de clôture');
		$this->assertEquals(4, count($present), 'le groupe justifié et le groupe avec référence ont une pièce');
		$this->assertEquals([], array_values(array_intersect($missing, $present)), 'aucune écriture n\'est des deux côtés');
		$this->assertEquals([], array_values(array_intersect($locked, array_merge($missing, $present))), 'le groupe verrouillé sans pièce n\'est dans aucun des deux filtres');

		sort($all);
		$every = array_merge($missing, $present, $locked);
		sort($every);

		$this->assertEquals($all, $every, 'les deux filtres et le groupe verrouillé couvrent tout l\'exercice');

	}

	/**
	 * La carte du point de clôture (R-51) liste par groupe ce que compte le point : une écriture sans
	 * hash est son propre groupe, un groupe marqué perdu n'y est pas.
	 */
	public function testGroupsMatchTheCount(): void {

		if($this->requireEmptyDecor() === FALSE) {
			return;
		}

		$hashPlain = $this->createOperationGroup(self::AMOUNT, 'Écriture sans pièce du décor');
		$hashSplit = $this->createOperationGroup(self::AMOUNT, 'Écriture dont une ligne perd son hash');

		// Sans OperationLib : aucun chemin du produit n'écrit plus une ligne sans hash, que seul un import
		// ancien a laissée ; la valeur se pose donc à la main, sur la ligne de crédit.
		\journal\Operation::model()
			->whereHash($hashSplit)
			->whereType(\journal\Operation::CREDIT)
			->update(['hash' => NULL]);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -1 * self::AMOUNT, 'Opération bancaire du décor, perdue');
		$hashLost = $this->createOperationGroup(self::AMOUNT, 'Écriture issue de la banque, perdue');
		$this->linkCashflow($eCashflow, $hashLost);
		$this->assertTrue($this->markMissing($eCashflow, \bank\Cashflow::LOST)->ok(), 'l\'opération bancaire se marque perdue');

		$cOperation = \journal\OperationLib::getMissingDocumentGroups($this->eStructure, $this->getFinancialYear(), 10);

		$groups = [];
		foreach($cOperation as $eOperation) {
			$groups[] = [$eOperation['hash'], $eOperation['nMissing'], $eOperation['groupAmount']];
		}

		$this->assertEquals([
			[$hashPlain, 2, self::AMOUNT],
			[$hashSplit, 1, self::AMOUNT],
			[NULL, 1, self::AMOUNT],
		], $groups, 'trois groupes dans l\'ordre de saisie, la ligne de crédit sans hash à part et à son montant, le groupe perdu absent');
		$this->assertEquals(\journal\OperationLib::countMissingDocuments($this->eStructure, $this->getFinancialYear()), array_sum(array_column($groups, 1)), 'les groupes comptent les écritures du point de clôture');

		$idsPlain = \journal\Operation::model()
			->select('id')
			->whereHash($hashPlain)
			->getColumn('id');

		$this->assertEquals(min($idsPlain), $cOperation->first()['id'], 'un groupe se représente par sa plus petite écriture');
		$this->assertEquals([$hashPlain, $hashSplit], \journal\OperationLib::getMissingDocumentGroups($this->eStructure, $this->getFinancialYear(), 2)->getColumn('hash'), 'la limite garde les plus anciens');

	}

	/**
	 * Au livre des recettes, une recette s'écrit en une seule ligne au crédit, sous son hash et sans
	 * contrepartie : la carte doit montrer son montant, et non le débit du groupe, qui vaut zéro.
	 */
	public function testACreditOnlyGroupShowsItsAmount(): void {

		if($this->requireEmptyDecor() === FALSE) {
			return;
		}

		$hash = $this->createOperationGroup(self::AMOUNT, 'Recette du livre des recettes');

		// Sans OperationLib : le décor du paquet monte une écriture en partie double, et seule compte ici la
		// forme d'une recette au livre des recettes, une ligne au crédit sous son hash.
		\journal\Operation::model()
			->whereHash($hash)
			->whereType(\journal\Operation::DEBIT)
			->delete();

		$cOperation = \journal\OperationLib::getMissingDocumentGroups($this->eStructure, $this->getFinancialYear(), 10);

		$this->assertEquals([$hash], $cOperation->getColumn('hash'), 'la recette est un groupe à elle seule');
		$this->assertEquals(self::AMOUNT, $cOperation->first()['groupAmount'], 'à son montant, pas à 0,00 €');

	}

	public function testTheGroupShowsTheDateThatSortsIt(): void {

		if($this->requireEmptyDecor() === FALSE) {
			return;
		}

		$start = $this->getFinancialYear()['startDate'];
		$day = fn(int $days) => date('Y-m-d', strtotime($start.' +'.$days.' days'));

		$hashEarly = $this->createOperationGroup(self::AMOUNT, 'Groupe dont la ligne de crédit est la plus ancienne', $day(10));
		$hashMiddle = $this->createOperationGroup(self::AMOUNT, 'Groupe daté entre les deux', $day(5));

		// Sans OperationLib, comme `createOperationGroup()` : seul compte ici que la ligne qui représente le
		// groupe, la plus petite, ne soit pas celle qui le classe.
		\journal\Operation::model()
			->whereHash($hashEarly)
			->whereType(\journal\Operation::CREDIT)
			->update(['date' => $day(1)]);

		$cOperation = \journal\OperationLib::getMissingDocumentGroups($this->eStructure, $this->getFinancialYear(), 10);

		$this->assertEquals([$hashEarly, $hashMiddle], $cOperation->getColumn('hash'), 'les groupes se classent par leur plus ancienne écriture');
		$this->assertEquals($day(10), $cOperation->first()['date'], 'la ligne qui représente le groupe garde sa date');
		$this->assertEquals([$day(1), $day(5)], $cOperation->getColumn('groupDate'), 'la date affichée est celle qui classe le groupe');

	}

	/** Une écriture sans pièce n'empêche plus la clôture : le point avertit, et l'exercice se clôture. */
	public function testClosingIsNotRefused(): void {

		if($this->requireEmptyDecor() === FALSE) {
			return;
		}

		$this->createOperationGroup(self::AMOUNT, 'Écriture sans pièce avant la clôture');

		$fw = new \FailWatch();
		$this->assertTrue(\financialYear\ClosingLib::closeFinancialYear($this->eStructure, $this->getFinancialYear()), 'la clôture n\'est pas refusée faute de pièce comptable ou de justificatif');
		$this->assertFalse($fw->has('FinancialYear::notClosedDocument'), 'aucun refus pour la pièce');

	}

	public function testFecCountsWhatIsMissing(): void {

		if($this->requireEmptyDecor() === FALSE) {
			return;
		}

		$hash = $this->createOperationGroup(self::AMOUNT, 'Écriture sans pièce avant le FEC');

		[$data, $h] = $this->checkFec();

		$this->assertEquals(2, $data['noDocument'], 'le contrôle du FEC compte les deux lignes du groupe (R-132)');
		$this->assertTrue(str_contains($h, 'livre-journal?hasDocument=0'), 'avec le lien vers le filtre');

		$this->assertTrue($this->attachOperation($this->depositOk(), $hash)->ok(), 'le justificatif se rattache au groupe');

		[$data] = $this->checkFec();

		$this->assertEquals(0, $data['noDocument'], 'avec son justificatif, le groupe ne compte plus');

	}

	/**
	 * Les nombres attendus partent d'un exercice où rien ne manque de pièce : celui de la structure du
	 * décor, qui ne reçoit d'écritures que des tests, annulées avec leur transaction.
	 */
	private function requireEmptyDecor(): bool {

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		return $this->assertEquals(0, \journal\OperationLib::countMissingDocuments($this->eStructure, $this->getFinancialYear()), 'l\'exercice du décor ne porte aucune écriture sans pièce avant le cas');

	}

	private function isMissing(string $hash): bool {

		return \journal\Operation::model()
			->whereHash($hash)
			->where(\journal\OperationLib::getMissingDocumentSql($this->eStructure))
			->exists();

	}

	private function markGroup(string $hash, string $reason): \FailWatch {

		$fw = new \FailWatch();

		$eOperationMissing = new OperationMissing(['hash' => $hash]);

		$this->assertTrue($eOperationMissing->acceptCreate(), 'contrôle du décor : le groupe se marque');

		$eOperationMissing->build(OperationMissingLib::getPropertiesCreate(), ['reason' => $reason, 'reasonText' => '']);

		if($fw->ok()) {
			OperationMissingLib::create($eOperationMissing);
		}

		return $fw;

	}

	/** Ce que `fillOperations()` pose sur chaque ligne du groupe, qui doit suivre le filtre. */
	private function isLabelledJustified(string $hash): bool {

		$cOperation = \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereHash($hash)
			->getCollection();

		OperationLib::fillOperations($cOperation);

		return array_values(array_unique($cOperation->getColumn('isJustified'))) === [TRUE];

	}

	private function isWithoutProof(string $hash): bool {

		return OperationLib::applyWithoutProof(\journal\Operation::model())
			->whereHash($hash)
			->exists();

	}

	/** Le livre journal sous `hasDocument`, par le même chemin que l'écran. */
	private function getListed(int $hasDocument): array {

		return \journal\OperationLib::applySearch(new \Search([
				'financialYear' => $this->getFinancialYear(),
				'hasDocument' => $hasDocument,
			]))
			->select('id')
			->getCollection()
			->getIds();

	}

	private function isListed(string $hash, int $hasDocument): bool {

		$ids = \journal\Operation::model()
			->select('id')
			->whereHash($hash)
			->getCollection()
			->getIds();

		return array_intersect($ids, $this->getListed($hasDocument)) === $ids;

	}

	/**
	 * Le contrôle du FEC, tel que la page `fec:view` le prépare et le dessine. Le tableau des points
	 * de vérification est privé à `FecUi::getView()`, qui l'entoure d'un panneau.
	 */
	private function checkFec(): array {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($this->eStructure['id'])
			->get();

		$eStructure['eFinancialYear'] = $this->getFinancialYear();

		$data = \financialYear\FecLib::checkDataForFec($eStructure, $this->getFinancialYear());
		$data['cJournalCode'] = \journal\JournalCodeLib::deferred();

		$h = new \ReflectionMethod(\financialYear\FecUi::class, 'nonComplianceCheck')->invoke(new \financialYear\FecUi(), $eStructure, $this->getFinancialYear(), $data);

		return [$data, $h];

	}

	/** La validation demandée jusqu'au premier jour de l'exercice, où le décor pose ses écritures. */
	private function validateLock(): \FailWatch {

		$fw = new \FailWatch();

		\journal\OperationLib::validateLockUntil(new \journal\Operation([
			'date' => $this->getFinancialYear()['startDate'],
			'financialYear' => $this->getFinancialYear(),
		]));

		return $fw;

	}

}
?>
