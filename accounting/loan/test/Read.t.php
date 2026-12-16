<?php
namespace loan;

/**
 * Le document de la banque déposé à la saisie d'un emprunt (lot 2 du prévisionnel, bout 5a) ou à son recalage
 * (bout 5b), du dépôt au formulaire prérempli : la lecture est simulée par ce que rendrait `ReaderLib::read()`,
 * tout le reste est celui du produit. Ce que la lecture tire du document est éprouvé à part, par
 * `reading/LoanRead`, et le rangement du document dans les justificatifs par ProofsByLoan.
 *
 * Lancement : dev/test package=loan file=Read
 */
class ReadTest extends ReadingFixtureTest {

	public function testDepositWaitsForReading(): void {

		$eReading = $this->deposit();

		$this->assertTrue($eReading->notEmpty(), 'le document est déposé');
		$this->assertEquals(Reading::PROCESSING, $eReading['status'], 'il attend sa lecture');
		$this->assertEquals('tableau.pdf', $eReading['filename'], 'il garde son nom');
		$this->assertTrue($eReading['loan']->empty(), 'aucun emprunt ne le garde encore');
		$this->assertEquals($this->pdf, ReadingLib::getContent($eReading), 'le PDF se relit tel qu\'il a été déposé');
		$this->assertEquals(\media\Media::ACTIVE, $this->getMediaStatus($eReading['hash']), 'le fichier est dans le stockage des médias');

		$this->assertEquals(1, \queue\Task::model()
			->whereReference(static::STRUCTURE)
			->whereElement($eReading['id'])
			->whereAction(ReadLib::TREAT)
			->count(), 'sa lecture attend dans la file');

	}

	public function testDepositRefusals(): void {

		$filepath = $this->writeFile(str_repeat('a', 10));
		$_FILES = ['document' => ['name' => 'vide.pdf', 'tmp_name' => $filepath, 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0]];
		$this->assertRefused('Reading::documentMissing', 'un envoi sans fichier');

		$refusals = [
			'Reading::documentSize' => '%PDF-'.str_repeat('a', LoanSetting::DOCUMENT_SIZE_MAX),
			'Reading::documentFormat' => base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='),
			'Reading::documentLocked' => self::getPdf(locked: TRUE),
			'Reading::documentUnreadable' => substr(self::getPdf(), 0, 60),
			'Reading::documentPages' => self::getPdf(LoanSetting::DOCUMENT_PAGES_MAX + 1),
		];

		foreach($refusals as $fail => $content) {
			$this->setFile($content);
			$this->assertRefused($fail, 'un dépôt refusé par '.$fail);
		}

		$this->assertEquals(0, Reading::model()->count(), 'aucun refus ne laisse de lecture');

		$this->setFile(self::getPdf(LoanSetting::DOCUMENT_PAGES_MAX));
		$this->assertTrue($this->depositFile()->notEmpty(), 'le plafond de pages lui-même passe');

	}

	public function testReadingsInProgressAreCapped(): void {

		$readings = [];

		for($deposit = 0; $deposit < LoanSetting::READING_MAX; $deposit++) {
			$readings[] = $this->deposit();
		}

		$this->setFile($this->getPdfOnce());
		$this->assertRefused('Reading::documentProcessing', 'une lecture de plus que le plafond');

		$this->treat($readings[0], fn() => $this->getValues());

		$this->assertTrue($this->deposit()->notEmpty(), 'une lecture finie libère une place');

	}

	/**
	 * L'IBAN et la banque lus retrouvent le compte et le tiers de la structure, dont seuls les identifiants
	 * sont gardés (règle de `ReadLib`), et préremplissent le formulaire.
	 */
	public function testTheReadingFindsTheBankAccountAndTheBank(): void {

		$eBankAccount = new \bank\BankAccount([
			'description' => 'Compte des prélèvements',
			'status' => \bank\BankAccount::ACTIVE,
			'iban' => 'FR7630006000011234567890189',
			'aspspName' => 'Banque connectée',
		]);
		// Sans build() : le compte n'est que le décor du cas
		\bank\BankAccountLib::create($eBankAccount);

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'Banque des emprunts']);
		// Sans build() : il ne vérifierait que le nom, requis et unique, que le cas choisit hors du décor
		\thirdParty\ThirdPartyLib::create($eThirdParty);

		$eReading = $this->read($this->getValues(['iban' => 'fr76 3000 6000 0112 3456 7890 189', 'banque' => 'banque des emprunts']));

		$this->assertEquals($eBankAccount['id'], $eReading['values']['bankAccount'], 'l\'IBAN lu, avec ses espaces, retrouve le compte');
		$this->assertEquals($eThirdParty['id'], $eReading['values']['thirdParty'], 'le nom de la banque retrouve le tiers');
		$this->assertFalse(str_contains(json_encode($eReading['values']), '3000') or str_contains(mb_strtolower(json_encode($eReading['values'])), 'banque'), 'ni l\'IBAN ni le nom ne sont gardés');

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'loan/index:create', ['reading' => $eReading['id']], $dataView), 'le formulaire s\'ouvre sur la lecture');
		$this->assertEquals([$eBankAccount['id'], TRUE], [$dataView->e['bankAccount']['id'], $dataView->e['bankAccountRead']], 'avec le compte, dit lu sur le document');
		$this->assertEquals([$eThirdParty['id'], TRUE], [$dataView->e['thirdParty']['id'], $dataView->e['thirdPartyRead']], 'et la banque');

		$eReading = $this->read($this->getValues(['iban' => 'FR7630006000019999999999999', 'banque' => 'Banque inconnue']));
		$this->assertEquals([NULL, NULL], [$eReading['values']['bankAccount'], $eReading['values']['thirdParty']], 'un IBAN et une banque inconnus ne retrouvent rien');

		$eThirdPartyConnected = new \thirdParty\ThirdParty(['name' => 'Banque connectée']);
		// Sans build() : comme le tiers plus haut
		\thirdParty\ThirdPartyLib::create($eThirdPartyConnected);

		$eReading = $this->read($this->getValues(['iban' => 'FR7630006000011234567890189']));
		$this->assertEquals($eThirdPartyConnected['id'], $eReading['values']['thirdParty'], 'sans nom lu, la banque du compte connecté retrouve le tiers');

		$eBankAccountTwin = new \bank\BankAccount([
			'description' => 'Compte jumeau',
			'status' => \bank\BankAccount::ACTIVE,
			'iban' => 'FR76 3000 6000 0112 3456 7890 189',
		]);
		// Sans build() : comme le compte plus haut, dont il reprend l'IBAN, écrit avec ses espaces
		\bank\BankAccountLib::create($eBankAccountTwin);

		$eReading = $this->read($this->getValues(['iban' => 'FR7630006000011234567890189', 'banque' => 'Banque des emprunts']));
		$this->assertEquals([NULL, $eThirdParty['id']], [$eReading['values']['bankAccount'], $eReading['values']['thirdParty']], 'deux comptes du même IBAN laissent le compte vide, sans retenir l\'un au hasard');

		// Le tiers ne peut pas hésiter : son nom est unique (`thirdParty.yml`), casse comprise
		$eThirdPartyTwin = new \thirdParty\ThirdParty(['name' => 'BANQUE DES EMPRUNTS']);
		// Sans le Lib, dont la transaction resterait ouverte sur le refus : seule l'unicité de la base est éprouvée ici
		$isDuplicate = FALSE;
		try {
			\thirdParty\ThirdParty::model()->insert($eThirdPartyTwin);
		} catch(\DuplicateException) {
			$isDuplicate = TRUE;
		}
		$this->assertTrue($isDuplicate, 'un second tiers du même nom ne s\'écrit pas');

		$eReading = $this->read($this->getValues(['iban' => NULL, 'banque' => str_repeat('Banque des emprunts ', 20)]));
		$this->assertEquals([Reading::READ, NULL], [$eReading['status'], $eReading['values']['thirdParty']], 'un nom hors des bornes du tiers ne se cherche pas, et la lecture aboutit');

		$this->withoutAccounting(function() {
			$eReading = $this->read($this->getValues(['iban' => 'FR7630006000011234567890189', 'banque' => 'Banque des emprunts']));
			$this->assertEquals([NULL, NULL], [$eReading['values']['bankAccount'], $eReading['values']['thirdParty']], 'sans comptabilité, rien n\'est rapproché');
		});

	}

	/** Une lecture ne garde que les propriétés que la saisie préremplit, quoi que rende la lecture déclarée. */
	public function testOnlyTheValuesOfTheGestureAreKept(): void {

		$eReading = $this->read($this->getValues(['nom' => 'MARTIN', 'iban' => 'FR7630006000011234567890189']));

		$this->assertEquals(Reading::READ, $eReading['status'], 'le document est lu');
		$this->assertFalse(array_key_exists('nom', $eReading['values']) or array_key_exists('iban', $eReading['values']), 'sans une valeur que l\'emprunt n\'a pas, ni l\'IBAN');

		$eReading = $this->read($this->getRealignValues(['iban' => 'FR7630006000011234567890189', 'banque' => 'Banque des emprunts']), Reading::REALIGN);

		$keys = array_keys($eReading['values']);
		sort($keys);

		$this->assertEquals(['capital', 'date', 'dues', 'rate'], $keys, 'un recalage ne garde que ses quatre valeurs, ni l\'IBAN ni la banque');

	}

	public function testLastTryInterrupts(): void {

		$eReading = $this->deposit();

		$thrown = FALSE;

		try {
			$this->treat($eReading, fn() => throw new \Exception('lecture indisponible'), tries: \queue\QueueLib::TRIES - 1);
		} catch(\Exception) {
			$thrown = TRUE;
		}

		$this->assertTrue($thrown, 'l\'échec remonte à la file');
		$this->assertEquals(Reading::INTERRUPTED, ReadingLib::getById($eReading['id'])['status'], 'la lecture est interrompue');

		$eReading = $this->deposit();

		try {
			$this->treat($eReading, fn() => throw new \Exception('lecture indisponible'), tries: 0);
		} catch(\Exception) {
		}

		$this->assertEquals(Reading::PROCESSING, ReadingLib::getById($eReading['id'])['status'], 'avant le dernier essai, le document attend le suivant');

	}

	public function testCancelDeletesTheFile(): void {

		$eReading = $this->deposit();

		ReadingLib::cancel($eReading);

		$this->assertTrue(ReadingLib::getById($eReading['id'])->empty(), 'la lecture annulée part');
		$this->assertEquals(\media\Media::DELETED, $this->getMediaStatus($eReading['hash']), 'avec son fichier');

		$this->treat($eReading, fn() => throw new \Exception('la lecture annulée ne se lit pas'));
		$this->assertTrue(ReadingLib::getById($eReading['id'])->empty(), 'la file n\'a plus rien à lire');

	}

	public function testReplaceDeletesTheUnreadable(): void {

		$eReadingUnreadable = $this->read(NULL);

		$this->setFile($this->getPdfOnce());
		$eReading = $this->depositFile($eReadingUnreadable);

		$this->assertTrue($eReading->notEmpty(), 'un autre fichier part');
		$this->assertTrue(ReadingLib::getById($eReadingUnreadable['id'])->empty(), 'à la place du document illisible');
		$this->assertEquals(\media\Media::DELETED, $this->getMediaStatus($eReadingUnreadable['hash']), 'dont le fichier part');

	}

	public function testAbandonedReadingsAreDeleted(): void {

		$eReadingAbandoned = $this->read($this->getValues());

		// Sans build() : la date de création ne se poste pas, le test pose une lecture vieille d'un jour et une seconde
		Reading::model()->update($eReadingAbandoned, ['createdAt' => date('Y-m-d H:i:s', \Clock::timestamp() - LoanSetting::READING_ABANDONED - 1)]);

		$eReadingRecent = $this->read($this->getValues());

		$this->deposit();

		$this->assertTrue(ReadingLib::getById($eReadingAbandoned['id'])->empty(), 'une lecture qu\'aucun emprunt n\'a gardée depuis un jour part au dépôt suivant');
		$this->assertEquals(\media\Media::DELETED, $this->getMediaStatus($eReadingAbandoned['hash']), 'avec son fichier');
		$this->assertTrue(ReadingLib::getById($eReadingRecent['id'])->notEmpty(), 'une lecture récente reste');

	}

	/** Sans comptabilité, le document reste dans le stockage des médias : ProofsByLoan éprouve l'autre voie. */
	public function testTheLoanKeepsItsDocument(): void {
		$this->withoutAccounting(fn() => $this->checkTheLoanKeepsItsDocument());
	}

	private function checkTheLoanKeepsItsDocument(): void {

		$eReading = $this->read($this->getValues());

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/index:doCreate', $this->input(['reading' => $eReading['id']])), 'l\'emprunt se crée depuis la lecture');

		$eReading = ReadingLib::getById($eReading['id']);

		$this->assertTrue($eReading['loan']->notEmpty(), 'il garde le document');

		$eLoan = LoanLib::getById($eReading['loan']['id']);

		$this->assertEquals($eReading['id'], ReadingLib::getByLoan($eLoan)['id'], 'que sa fiche propose de télécharger');
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('GET', 'loan/index:create', ['reading' => $eReading['id']]), 'une lecture gardée ne crée pas un second emprunt');
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'loan/reading:doCancel', ['id' => $eReading['id']]), 'ni ne s\'annule');

		LoanLib::delete($eLoan);

		$this->assertTrue(ReadingLib::getById($eReading['id'])->empty(), 'l\'emprunt supprimé emporte sa lecture');
		$this->assertEquals(\media\Media::DELETED, $this->getMediaStatus($eReading['hash']), 'et son fichier');

	}

	public function testAReadingInProgressIsNotAttached(): void {

		$eReading = $this->deposit();

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/index:doCreate', $this->input(['reading' => $eReading['id']])), 'l\'emprunt se crée pendant la lecture, depuis un autre onglet');
		$this->assertTrue(ReadingLib::getById($eReading['id'])['loan']->empty(), 'sans prendre le document en cours de lecture');

	}

	/**
	 * Une lecture remplacée ne se perd qu'au-delà de la transaction du test, qui annulerait aussi son effacement :
	 * le cas annule celle du décor, écrit pour de bon une lecture qu'il efface à la fin, puis rouvre la transaction
	 * pour que tearDown() annule encore la suite.
	 */
	public function testAFailedDepositKeepsTheReplacedReading(): void {

		$this->getTransactionModel()->rollBack();

		$eReadingReplaced = $this->read(NULL);

		$actions = new \ReflectionProperty(\queue\QueueLib::class, 'actions');

		try {

			$actions->setValue(NULL, []);

			try {
				$this->setFile($this->getPdfOnce());
				$this->depositFile($eReadingReplaced);
				$this->assertTrue(FALSE, 'le dépôt échoue quand la file refuse la tâche');
			} catch(\Exception) {
			}

			$actions->setValue(NULL, NULL);

			$this->assertEquals(Reading::UNREADABLE, ReadingLib::getById($eReadingReplaced['id'])['status'], 'un dépôt qui échoue garde la lecture qu\'il devait remplacer');
			$this->assertEquals(\media\Media::ACTIVE, $this->getMediaStatus($eReadingReplaced['hash']), 'avec son fichier');
			$this->assertEquals($this->pdf, ReadingLib::getContent($eReadingReplaced), 'toujours sur le disque');

		} finally {
			$actions->setValue(NULL, NULL);
			ReadingLib::delete($eReadingReplaced);
			$this->getTransactionModel()->beginTransaction();
		}

	}

	public function testCancelRelocksTheGuard(): void {
		$this->withoutAccounting(fn() => $this->checkCancelRelocksTheGuard());
	}

	private function checkCancelRelocksTheGuard(): void {

		$eReading = $this->read($this->getValues());

		// L'élément qu'une page a chargé avant la création de l'emprunt depuis un autre onglet
		$eReadingStale = ReadingLib::getById($eReading['id']);

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/index:doCreate', $this->input(['reading' => $eReading['id']])), 'l\'emprunt se crée depuis la lecture');

		$this->assertWriteRefused(fn() => ReadingLib::cancel($eReadingStale), 'l\'annulation relit sous verrou la lecture qu\'un emprunt vient de prendre');

		$this->assertTrue(ReadingLib::getById($eReading['id'])['loan']->notEmpty(), 'la lecture reste avec l\'emprunt');
		$this->assertEquals(\media\Media::ACTIVE, $this->getMediaStatus($eReading['hash']), 'et son fichier aussi');

	}

	public function testAStalledReadingIsInterrupted(): void {

		$eReadingStalled = $this->deposit();
		$eReadingForgotten = $this->deposit();

		// Sans build() : la date de création ne se poste pas, le test pose deux lectures que la file a perdues
		foreach([$eReadingStalled, $eReadingForgotten] as $eReading) {
			Reading::model()->update($eReading, ['createdAt' => date('Y-m-d H:i:s', \Clock::timestamp() - LoanSetting::getReadingStalled() - 1)]);
		}

		$eReadingStalled = ReadingLib::getById($eReadingStalled['id']);

		$this->assertTrue($eReadingStalled->isInterrupted(), 'une lecture encore en cours passé le délai de la file se montre interrompue');
		$this->assertFalse($eReadingStalled->isProcessing(), 'elle n\'est plus en cours');
		$this->assertEquals(0, ReadingLib::countProcessing(), 'ni comptée sous le plafond');
		$this->assertEquals(\ReloadLayerAction::class, $this->executePage('GET', 'loan/reading:check', ['id' => $eReadingStalled['id']]), 'le panneau qui la relit se recharge');

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/index:doCreate', $this->input(['reading' => $eReadingStalled['id']])), 'l\'emprunt se saisit à la main');
		$this->assertTrue(ReadingLib::getById($eReadingStalled['id'])['loan']->notEmpty(), 'et garde le document, comme après une lecture interrompue');

		$this->deposit();

		$this->assertTrue(ReadingLib::getById($eReadingForgotten['id'])->empty(), 'celle qu\'aucun emprunt ne garde part au dépôt suivant');
		$this->assertEquals(\media\Media::DELETED, $this->getMediaStatus($eReadingForgotten['hash']), 'avec son fichier');

	}

	public function testCheckStopsWhenTheReadingIsGone(): void {

		$eReading = $this->deposit();

		ReadingLib::cancel($eReading);

		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'loan/reading:check', ['id' => $eReading['id']]), 'une lecture annulée depuis un autre onglet arrête la relecture');

		$eReading = $this->read($this->getValues());

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/index:doCreate', $this->input(['reading' => $eReading['id']])), 'l\'emprunt se crée depuis un autre onglet');
		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'loan/reading:check', ['id' => $eReading['id']]), 'une lecture rattachée aussi');

	}

	public function testAFailedDepositLeavesNoFile(): void {

		$directory = \storage\DriverLib::directory().'/loan-document';
		$filesBefore = glob($directory.'/*');

		$actions = new \ReflectionProperty(\queue\QueueLib::class, 'actions');
		$actions->setValue(NULL, []);

		try {
			$this->deposit();
			$this->assertTrue(FALSE, 'le dépôt échoue quand la file refuse la tâche');
		} catch(\Exception) {
		} finally {
			$actions->setValue(NULL, NULL);
		}

		// Le rollBack() du dépôt a annulé la transaction du test avec la sienne, la pile repartant de zéro :
		// elle se rouvre pour que tearDown() annule ce qui suit
		$this->getTransactionModel()->beginTransaction();

		$this->assertEquals($filesBefore, glob($directory.'/*'), 'sans laisser son fichier sur le disque');

	}

	public function testThePages(): void {

		$eReading = $this->deposit();

		$this->assertEquals(\VoidAction::class, $this->executePage('GET', 'loan/reading:check', ['id' => $eReading['id']]), 'pendant la lecture, rien ne se recharge');

		$this->treat($eReading, fn() => $this->getValues());

		$this->assertEquals(\ReloadLayerAction::class, $this->executePage('GET', 'loan/reading:check', ['id' => $eReading['id']]), 'à sa fin, le panneau se recharge');
		$this->assertEquals(\DataAction::class, $this->executePage('GET', 'loan/reading:pdf', ['id' => $eReading['id']]), 'le document se télécharge');

		$this->connectAs(\structure\Role::LIMITED);
		$this->assertEquals(\DataAction::class, $this->executePage('GET', 'loan/reading:pdf', ['id' => $eReading['id']]), 'un comptable en lecture le télécharge');
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('POST', 'loan/reading:doCancel', ['id' => $eReading['id']]), 'sans l\'annuler');
		$this->setFile($this->getPdfOnce());
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('POST', 'loan/reading:doCreate', []), 'ni déposer');

		$this->connectAs(\structure\Role::DENIED);
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('GET', 'loan/reading:pdf', ['id' => $eReading['id']]), 'un membre sans la comptabilité ne le télécharge pas');

		$this->connectAuthor();

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/reading:doCancel', ['id' => $eReading['id']]), 'l\'annulation');
		$this->assertTrue(ReadingLib::getById($eReading['id'])->empty(), 'la lecture est partie');

		$this->setFile($this->getPdfOnce());
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/reading:doCreate', []), 'le dépôt');
		$this->setFile('pas un PDF');
		$this->assertEquals(\FailAction::class, $this->executePage('POST', 'loan/reading:doCreate', []), 'le dépôt refusé');

		$eReadingNew = Reading::model()->select(Reading::getSelection())->sort(['id' => SORT_DESC])->get();
		$this->hashes[] = $eReadingNew['hash'];

		$this->setFile($this->getPdfOnce());
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/reading:doCreate', ['replace' => $eReadingNew['id']]), 'un nouveau dépôt remplace');
		$this->assertTrue(ReadingLib::getById($eReadingNew['id'])->empty(), 'la lecture précédente');

		$eReadingLast = Reading::model()->select(Reading::getSelection())->sort(['id' => SORT_DESC])->get();
		$this->hashes[] = $eReadingLast['hash'];

	}


	public function testTruncatedPdfIsRefused(): void {

		// Des octets ajoutés après la fin du fichier repoussent `%%EOF` hors de sa fin : Ghostscript le compte encore
		$this->setFile(self::getPdf().str_repeat(' ', 2048));
		$this->assertRefused('Reading::documentUnreadable', 'un PDF coupé avant sa fin, que les justificatifs refuseraient');

	}

	public function testRealignDeposit(): void {

		$eLoan = $this->createLoan();

		$this->setFile($this->getPdfOnce());
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/reading:doCreate', ['loan' => $eLoan['id']]), 'le nouveau tableau se dépose au recalage');

		$eReading = Reading::model()->select(Reading::getSelection())->sort(['id' => SORT_DESC])->get();
		$this->hashes[] = $eReading['hash'];

		$this->assertEquals(Reading::REALIGN, $eReading['purpose'], 'pour un recalage');
		$this->assertTrue($eReading['loan']->empty(), 'sans emprunt jusqu\'au recalage');

		$eLoanPlanned = $this->createLoan(['name' => 'Prêt envisagé', 'status' => Loan::PLANNED, 'accountLabel' => '']);

		$this->setFile($this->getPdfOnce());
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'loan/reading:doCreate', ['loan' => $eLoanPlanned['id']]), 'un emprunt envisagé ne se recale pas');

		$eLoanSettled = $this->createLoan(['name' => 'Prêt soldé', 'accountLabel' => '']);
		$this->assertEquals(\ReloadAction::class, $this->executePage('POST', 'loan/index:doSettle', ['id' => $eLoanSettled['id'], 'endedAt' => '2026-01-15']), 'l\'emprunt se solde');

		$this->setFile($this->getPdfOnce());
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'loan/reading:doCreate', ['loan' => $eLoanSettled['id']]), 'ni un emprunt soldé');

		$this->assertEquals(1, Reading::model()->wherePurpose(Reading::REALIGN)->count(), 'aucun refus ne laisse de lecture');

		$this->setFile($this->getPdfOnce());
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'loan/reading:doCreate', ['replace' => $eReading['id']]), 'une lecture de recalage ne se remplace pas par un contrat');

	}

	/** Une date lue que l'envoi refuserait se dit dès l'ouverture, par le même refus que la date saisie. */
	public function testARefusedReadDateIsSaidAtOpening(): void {

		$eLoan = $this->createLoan(['accountLabel' => '']);

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/realignment:doCreate', ['loan' => $eLoan['id'], 'date' => '2026-10-20', 'capital' => '11000', 'rate' => '4', 'dues' => '']), 'un recalage après la ligne que la banque retiendra');

		$eReading = $this->read($this->getRealignValues(), Reading::REALIGN);

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'loan/realignment:create', ['loan' => $eLoan['id'], 'reading' => $eReading['id']], $dataView), 'le recalage s\'ouvre sur la lecture');

		$this->assertTrue($dataView->fwDate instanceof \FailWatch, 'avec le refus de sa date');
		$this->assertTrue($dataView->fwDate->has('Realignment::date.afterLast'), 'qui ne vient pas après le dernier recalage');
		$this->assertEquals(['2026-10-15', 11400.0, 3.9, 30], [$dataView->e['date'], $dataView->e['capital'], $dataView->e['rate'], $dataView->e['dues']], 'les valeurs lues restent à corriger');
		$this->assertEquals([NULL, []], [$dataView->e['remaining'], $dataView->e['payment']], 'et rien ne se calcule à la date refusée');

	}

	public function testReadingsServeTheirOwnGesture(): void {

		$eLoan = $this->createLoan(['accountLabel' => '']);

		$eReadingRealign = $this->read($this->getRealignValues(), Reading::REALIGN);
		$eReadingCreate = $this->read($this->getValues());

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('GET', 'loan/index:create', ['reading' => $eReadingRealign['id']]), 'une lecture de recalage ne crée pas d\'emprunt');
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('GET', 'loan/realignment:create', ['loan' => $eLoan['id'], 'reading' => $eReadingCreate['id']]), 'une lecture de contrat ne recale pas');

		$this->assertTrue(ReadingLib::attach($eReadingRealign, $eLoan), 'la lecture de recalage se rattache à l\'emprunt');
		$this->assertFalse(ReadingLib::attach($eReadingRealign, $eLoan), 'une lecture déjà prise ne se rattache pas une seconde fois');
		$this->assertTrue(ReadingLib::getByLoan(LoanLib::getById($eLoan['id']))->empty(), 'et la fiche ne la prend pas pour le contrat');

	}

	public function testCheckAndCancelARealignReading(): void {

		$eLoan = $this->createLoan(['accountLabel' => '']);

		$eReading = $this->deposit(Reading::REALIGN);

		$this->assertEquals(\VoidAction::class, $this->executePage('GET', 'loan/reading:check', ['id' => $eReading['id'], 'loan' => $eLoan['id']]), 'pendant la lecture, rien ne se recharge');

		$this->treat($eReading, fn() => $this->getRealignValues());

		$this->assertEquals(\ReloadLayerAction::class, $this->executePage('GET', 'loan/reading:check', ['id' => $eReading['id'], 'loan' => $eLoan['id']]), 'à sa fin, le panneau du recalage se recharge');

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/reading:doCancel', ['id' => $eReading['id'], 'loan' => $eLoan['id']], $dataView), 'l\'annulation');
		$this->assertEquals($eLoan['id'], $dataView->eLoan['id'], 'repart sur le recalage de l\'emprunt');
		$this->assertTrue(ReadingLib::getById($eReading['id'])->empty(), 'la lecture est partie');

		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'loan/reading:check', ['id' => $eReading['id'], 'loan' => $eLoan['id']], $dataView), 'une lecture annulée arrête la relecture');
		$this->assertEquals($eLoan['id'], $dataView->eLoan['id'], 'qui propose de recaler l\'emprunt manuellement');

	}

	public function testTheRealignmentKeepsItsReading(): void {

		$this->withoutAccounting(function() {

			$eLoan = $this->createLoan(['accountLabel' => '']);

			$eReading = $this->read($this->getRealignValues(), Reading::REALIGN);

			$eRealignment = $this->realignFromReading($eLoan, $eReading);

			$this->assertEquals($eReading['id'], $eRealignment['reading']['id'], 'le recalage garde sa lecture');
			$this->assertEquals($eLoan['id'], ReadingLib::getById($eReading['id'])['loan']['id'], 'rattachée à l\'emprunt');
			$this->assertTrue(ReadingLib::getByLoan(LoanLib::getById($eLoan['id']))->empty(), 'sans prendre la place du contrat sur la fiche');
			$this->assertEquals(\media\Media::ACTIVE, $this->getMediaStatus($eReading['hash']), 'le document reste dans le stockage des médias');

			$eRealignment = RealignmentLib::getById($eRealignment['id']);
			$eRealignment['loan'] = LoanLib::getById($eLoan['id']);

			RealignmentLib::delete($eRealignment);

			$this->assertTrue(ReadingLib::getById($eReading['id'])->empty(), 'le recalage supprimé emporte sa lecture');
			$this->assertEquals(\media\Media::DELETED, $this->getMediaStatus($eReading['hash']), 'et son fichier');

		});

	}

	public function testTheProposalGivesTheCurrentTable(): void {

		$eLoan = $this->createLoan(['accountLabel' => '']);

		$fw = new \FailWatch();

		$eRealignment = new Realignment(['id' => NULL, 'loan' => $eLoan]);
		$eRealignment->build(RealignmentLib::getPropertiesCreate(), ['date' => '2025-06-15', 'capital' => '15000', 'rate' => '', 'dues' => '']);

		$fw->validate();

		RealignmentLib::create($eRealignment);

		$eLoan = LoanLib::getById($eLoan['id']);

		$eRealignmentNext = new Realignment(['id' => NULL, 'loan' => $eLoan, 'date' => '2026-10-15']);

		$table = ScheduleLib::computeTable($eLoan, $eLoan['cRealignment']);

		$this->assertEquals(ScheduleLib::getRemainingAt($eLoan, $table, '2026-10-15'), RealignmentLib::getProposal($eRealignmentNext)['remaining'], 'le tableau actuel est celui du recalage déjà posé');
		$this->assertTrue(RealignmentLib::getProposal($eRealignmentNext)['remaining'] !== ScheduleLib::getRemainingAt($eLoan, ScheduleLib::computeTable($eLoan, new \Collection()), '2026-10-15'), 'et non celui du contrat');

	}

}
?>
