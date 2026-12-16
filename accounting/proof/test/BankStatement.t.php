<?php
namespace proof;

/**
 * Le relevé bancaire reçu en justificatif (chantier pieces-justificatives, lot releve-par-email) :
 * - il part dans les imports du compte actif dont l'IBAN s'imprime dans la couche de texte du PDF, ou du seul compte
 *   actif pour un dépôt d'un membre qui gère la comptabilité ; sinon rien ne part, et le justificatif le garde
 *   (`ACCOUNT`) : reçu par e-mail, déposé par clé d'API ou par un membre qui ne fait que déposer, ou sans couche de
 *   texte ;
 * - un relevé parti ne repart pas, et un fichier déjà importé sur le compte se rattache à son import sans repartir à
 *   la lecture ;
 * - un refus de l'import au dépôt reste lisible sur le justificatif ;
 * - parti, il sort de « Nouveaux » pour « Relevés » ; il ne se propose jamais au rapprochement et n'écrit rien ;
 * - l'écriture de la nature pousse l'envoi dans la file.
 *
 * Les comptes bancaires de la structure du décor se désactivent dans la transaction de chaque cas : le choix du
 * compte se lit sur les seuls comptes que le cas crée. Aucune lecture de relevé ne part : la file est jetée, et
 * l'import naît en lecture ou interrompu selon la lecture de l'installation, ce qui ne change rien à ce que le
 * justificatif garde. Le régime de la structure n'y joue pas : rien ne s'écrit au journal.
 *
 * Lancement : dev/test package=proof file=BankStatement
 */
class BankStatementTest extends ProofFixtureTest {

	const DATE = '2026-12-16 10:00:00';

	const IBAN = 'FR76 2157 0000 0112 3456 7890 100';

	const IBAN_OTHER = 'FR7630004000031234567890143';

	/** Les relevés que l'import a rangés dans ses médias, que l'annulation de la transaction ne défait pas. */
	private array $hashes = [];

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);
		$this->connectAuthor();

		\queue\QueueLib::setDiscard(TRUE);

		// Hors de `build()`, qui ne connaît pas de geste qui désactive tous les comptes : le cas ne lit que ses comptes
		\bank\BankAccount::model()
			->whereStatus(\bank\BankAccount::ACTIVE)
			->update(['status' => \bank\BankAccount::INACTIVE]);

	}

	public function tearDown(): void {

		\queue\QueueLib::setDiscard(FALSE);

		foreach($this->hashes as $hash) {
			\media\MediaSetting::$mediaDriver->delete('bank-statement/'.$hash.'.'.\media\MediaUi::getExtension($hash));
		}

		$this->hashes = [];

		parent::tearDown();

	}

	public function testIbansAreReadInTheText(): void {

		$text = "La Nef\nIBAN : ".self::IBAN."\nBIC : NEFIFRPP\nAncien solde 5 248,30";

		$this->assertEquals(['FR7621570000011234567890100'], BankStatementLib::getIbans($text), 'groupé par quatre');
		$this->assertEquals(['FR7630004000031234567890143', 'FR7621570000011234567890100'], BankStatementLib::getIbans(self::IBAN_OTHER."\n".$text), 'd\'un seul tenant aussi, dans leur ordre');
		$this->assertEquals([], BankStatementLib::getIbans('Facture F-2026-12 du 01/12/2026'), 'aucun dans une facture');
		$this->assertEquals([], BankStatementLib::getIbans(NULL), 'ni sans texte');

	}

	public function testTheAccountIsTheOneWithTheIban(): void {

		$eBankAccountOther = $this->createAccount(self::IBAN_OTHER);
		$eBankAccount = $this->createAccount(self::IBAN);
		$this->createAccount(NULL);

		// Reçu par e-mail : seul l'IBAN désigne le compte
		$eProof = new Proof(['email' => new Email(['id' => 1]), 'createdBy' => new \user\User()]);

		$this->assertTrue(BankStatementLib::getBankAccount($this->eStructure, $eProof, self::getPdfWithPage(['IBAN '.self::IBAN]))->is($eBankAccount), 'l\'IBAN de la couche de texte désigne le compte');
		$this->assertTrue(BankStatementLib::getBankAccount($this->eStructure, $eProof, self::getPdfWithPage(['IBAN '.self::IBAN_OTHER]))->is($eBankAccountOther), 'd\'un seul tenant aussi');
		$this->assertTrue(BankStatementLib::getBankAccount($this->eStructure, $eProof, self::getPdfWithPage(['Releve de compte']))->empty(), 'sans IBAN, trois comptes ne désignent rien');
		$this->assertTrue(BankStatementLib::getBankAccount($this->eStructure, $eProof, self::getPdfWithPage())->empty(), 'ni une page sans couche de texte');

		$eBankAccountConnected = $this->createAccount(NULL);
		$eBankAccountConnected['enableBankingIban'] = 'FR7610107001011234567890129';
		\bank\BankAccount::model()->select(['enableBankingIban'])->update($eBankAccountConnected);

		$this->assertTrue(BankStatementLib::getBankAccount($this->eStructure, $eProof, self::getPdfWithPage(['IBAN FR76 1010 7001 0112 3456 7890 129']))->is($eBankAccountConnected), 'l\'IBAN de la connexion bancaire désigne aussi le compte');

	}

	public function testTwoAccountsWithTheIbanWaitForAChoice(): void {

		$this->createAccount(self::IBAN);
		$eBankAccountConnected = $this->createAccount(NULL);

		// Sans `build()`, qui refuse un IBAN déjà porté : une connexion bancaire écrit le sien sans lui
		$eBankAccountConnected['enableBankingIban'] = self::IBAN;
		\bank\BankAccount::model()->select(['enableBankingIban'])->update($eBankAccountConnected);

		$eProof = new Proof(['email' => new Email(['id' => 1]), 'createdBy' => new \user\User()]);

		$this->assertTrue(BankStatementLib::getBankAccount($this->eStructure, $eProof, self::getPdfWithPage(['IBAN '.self::IBAN]))->empty(), 'deux comptes actifs portent l\'IBAN du relevé : aucun ne le reçoit, il attend le choix du compte');

		// Seuls les comptes actifs comptent : l'autre désactivé, le relevé repart vers celui qui reste
		$eBankAccountConnected['status'] = \bank\BankAccount::INACTIVE;
		\bank\BankAccount::model()->select(['status'])->update($eBankAccountConnected);

		$this->assertTrue(BankStatementLib::getBankAccount($this->eStructure, $eProof, self::getPdfWithPage(['IBAN '.self::IBAN]))->notEmpty(), 'le seul compte actif qui porte l\'IBAN le reçoit');

	}

	public function testTheOnlyAccountReceivesTheStatement(): void {

		$eBankAccount = $this->createAccount(NULL);

		$eProof = $this->createStatement();

		$logs = \securing\Log::model()->whereEvent(\securing\LogSetting::EVENT_BANK_ACCOUNT_IMPORT)->count();

		BankStatementLib::send($this->eStructure, $eProof);

		$eProof = $this->reload($eProof);

		$this->assertTrue($eProof['bankImport']->notEmpty(), 'le relevé est parti');
		$this->assertEquals($logs + 1, \securing\Log::model()->whereEvent(\securing\LogSetting::EVENT_BANK_ACCOUNT_IMPORT)->count(), 'l\'import s\'écrit au journal de sécurité, comme depuis la banque');
		$this->assertEquals(NULL, $eProof['bankImportRefusal'], 'sans refus');

		$eImport = $this->readImport($eProof);

		$this->assertTrue($eImport['account']->is($eBankAccount), 'sur le seul compte actif, sans IBAN');
		$this->assertEquals(\bank\Import::PDF, $eImport['source'], 'un relevé PDF');
		$this->assertEquals('releve-nef.pdf', $eImport['filename'], 'au nom du fichier déposé');

		$this->assertFalse($eProof->isTodo(), 'parti, il n\'est plus à traiter');
		$this->assertFalse(ProofLib::applyTab(new ProofModel(), 'todo')->whereId($eProof)->exists(), 'ni dans « Nouveaux »');
		$this->assertTrue(ProofLib::applyTab(new ProofModel(), 'statements')->whereId($eProof)->exists(), 'il est dans « Relevés »');
		$this->assertFalse(ProofLib::applyTab(new ProofModel(), 'attached')->whereId($eProof)->exists(), 'pas dans « Rapprochés »');
		$this->assertEquals('statements', ProofLib::getTab($eProof), 'sa fiche le range dans « Relevés »');
		$this->assertFalse(Proof::model()->select(['isAttached' => ProofLib::getAttachedOrAssetSql()])->whereId($eProof)->get()['isAttached'], 'il ne compte pas parmi les rattachés de la couverture et du dépôt');

		$counts = ProofLib::countByTab(ProofLib::getSearch(''));
		$this->assertEquals(ProofLib::applyTab(new ProofModel(), 'todo')->count(), $counts['todo'], 'le compte de « Nouveaux » suit l\'onglet');
		$this->assertEquals(ProofLib::applyTab(new ProofModel(), 'statements')->count(), $counts['statements'], 'le compte de « Relevés » suit l\'onglet');
		$this->assertEquals(ProofLib::applyTab(new ProofModel(), 'attached')->count(), $counts['attached'], 'le compte de « Rapprochés » suit l\'onglet, sans le relevé');

	}

	/**
	 * Sans IBAN qui désigne un compte, le seul compte actif ne reçoit que le relevé déposé par un membre qui gère la
	 * comptabilité ; reçu par e-mail, déposé par un membre qui ne fait que déposer ou par une clé d'API, il attend le
	 * choix du compte. Un IBAN imprimé désigne son compte quel que soit le dépôt, sauf sans couche de texte.
	 */
	public function testWithoutIbanOnlyAManagerDepositGoesToTheOnlyAccount(): void {

		$eBankAccount = $this->createAccount(self::IBAN);

		$pdf = self::getPdfWithPage(['Releve de compte', 'La Nef']);
		$pdfIban = self::getPdfWithPage(['Releve de compte', 'IBAN '.self::IBAN]);

		$eUserAuthor = \user\ConnectionLib::getOnline();

		$this->assertTrue($this->eStructure->isRoleBy($eUserAuthor, 'accounting', \structure\Role::FULL), 'contrôle du décor : l\'auteur gère la comptabilité');

		$eProofDeposited = new Proof(['email' => new Email(), 'createdBy' => $eUserAuthor]);
		$eProofEmail = new Proof(['email' => new Email(['id' => 1]), 'createdBy' => $eUserAuthor]);
		$eProofApi = new Proof(['email' => new Email(), 'createdBy' => new \user\User(['id' => \user\UserSetting::$apiUserId])]);

		$this->assertTrue(BankStatementLib::getBankAccount($this->eStructure, $eProofDeposited, $pdf)->is($eBankAccount), 'déposé par qui gère la comptabilité');
		$this->assertTrue(BankStatementLib::getBankAccount($this->eStructure, $eProofEmail, $pdf)->empty(), 'reçu par e-mail, il attend');
		$this->assertTrue(BankStatementLib::getBankAccount($this->eStructure, $eProofApi, $pdf)->empty(), 'déposé par une clé d\'API, il attend');

		$this->assertTrue(BankStatementLib::getBankAccount($this->eStructure, $eProofEmail, $pdfIban)->is($eBankAccount), 'reçu par e-mail avec l\'IBAN du compte, il part');
		$this->assertTrue(BankStatementLib::getBankAccount($this->eStructure, $eProofDeposited, self::getPdfWithPage())->empty(), 'sans couche de texte, rien ne part, même déposé par qui gère');

		// Connecté, le membre qui ne fait que déposer porte son rôle : la question se pose sur lui
		$this->connectAs(\structure\Role::DENIED, accountingProof: TRUE);
		$eBankAccountDepositor = BankStatementLib::getBankAccount($this->eStructure, new Proof(['email' => new Email(), 'createdBy' => \user\ConnectionLib::getOnline()]), $pdf);
		$this->connectAuthor();

		$this->assertTrue($eBankAccountDepositor->empty(), 'déposé par un membre qui ne fait que déposer, il attend');

	}

	public function testASentStatementIsNotSentAgain(): void {

		$eBankAccount = $this->createAccount(NULL);

		$eProof = $this->createStatement();

		BankStatementLib::send($this->eStructure, $eProof);
		$eProof = $this->reload($eProof);

		$this->readImport($eProof);

		$imports = $this->countImports($eBankAccount);

		BankStatementLib::send($this->eStructure, $eProof);
		BankStatementLib::send($this->eStructure, $eProof, $eBankAccount);

		$this->assertEquals($imports, $this->countImports($eBankAccount), 'aucun import de plus');
		$this->assertTrue($this->reload($eProof)['bankImport']->is($eProof['bankImport']), 'le même import');
		$this->assertTrue(BankStatementLib::isSent($this->reload($eProof)), 'la fiche ne propose plus l\'envoi');

	}

	public function testAFileAlreadyImportedLinksToItsImport(): void {

		$eBankAccount = $this->createAccount(NULL);

		$content = self::getPdfWithPage(['Releve de compte', 'La Nef']);

		$filepath = tempnam(sys_get_temp_dir(), 'pdf');
		file_put_contents($filepath, $content);

		$eImportBefore = \bank\ImportLib::importStatement($this->eStructure, $eBankAccount, $filepath, 'depose-dans-la-banque.pdf');
		unlink($filepath);

		if($this->assertDecorPresent($eImportBefore->notEmpty(), 'le relevé déposé dans la banque') === FALSE) {
			return;
		}

		$this->hashes[] = $eImportBefore['hash'];

		$imports = $this->countImports($eBankAccount);

		$eProof = $this->createStatement($content);

		BankStatementLib::send($this->eStructure, $eProof);

		$eProof = $this->reload($eProof);

		$this->assertTrue($eProof['bankImport']->is($eImportBefore), 'le justificatif se rattache à l\'import du même fichier');
		$this->assertEquals($imports, $this->countImports($eBankAccount), 'sans nouvel import ni nouvelle lecture');

	}

	public function testSeveralAccountsWithoutIbanWaitForAChoice(): void {

		$this->createAccount(NULL);
		$eBankAccount = $this->createAccount(NULL);

		$eProof = $this->createStatement();

		BankStatementLib::send($this->eStructure, $eProof);

		$eProof = $this->reload($eProof);

		$this->assertTrue($eProof['bankImport']->empty(), 'rien ne part');
		$this->assertEquals(Proof::ACCOUNT, $eProof['bankImportRefusal'], 'faute de compte désigné');
		$this->assertTrue($eProof->isTodo(), 'il reste à traiter');
		$this->assertTrue($eProof->acceptBankStatement(), 'la fiche propose le choix du compte');
		$this->assertFalse($eProof->isToReconciliate(), 'sans rien annoncer à rapprocher');

		BankStatementLib::send($this->eStructure, $eProof, $eBankAccount);

		$eProof = $this->reload($eProof);

		$this->assertEquals(NULL, $eProof['bankImportRefusal'], 'choisi, le compte reçoit le relevé');
		$this->assertTrue($this->readImport($eProof)['account']->is($eBankAccount), 'celui qui a été choisi');

	}

	/**
	 * Un fichier que l'import ne sait pas compter (`\bank\ImportLib::countPages()`) est refusé au dépôt : le refus
	 * reste sur le justificatif, qui peut repartir. Sans couche de texte, il ne part qu'au compte choisi.
	 */
	public function testARefusalOfTheImportIsKept(): void {

		$eBankAccount = $this->createAccount(NULL);

		$eProof = $this->createStatement(self::getPdf());

		$imports = $this->countImports($eBankAccount);

		BankStatementLib::send($this->eStructure, $eProof, $eBankAccount);

		$eProof = $this->reload($eProof);

		$this->assertTrue($eProof['bankImport']->empty(), 'rien ne part');
		$this->assertEquals(Proof::UNREADABLE, $eProof['bankImportRefusal'], 'le refus de l\'import');
		$this->assertEquals($imports, $this->countImports($eBankAccount), 'aucun import');
		$this->assertTrue($eProof->acceptBankStatement(), 'il peut repartir');

	}

	/**
	 * Le choix du compte passe par la page : fermé au rôle limité, qui ne tient pas la comptabilité, sans rien envoyer ;
	 * ouvert au rôle complet, qui envoie le relevé au compte posté.
	 */
	public function testTheChoiceOfTheAccountNeedsTheAccounting(): void {

		$this->createAccount(NULL);
		$eBankAccount = $this->createAccount(NULL);

		$eProof = $this->createStatement();
		BankStatementLib::send($this->eStructure, $eProof);

		$this->assertEquals(Proof::ACCOUNT, $this->reload($eProof)['bankImportRefusal'], 'contrôle du décor : le relevé attend son compte');

		$input = ['id' => $eProof['id'], 'bankAccount' => $eBankAccount['id']];

		$this->connectAs(\structure\Role::LIMITED);
		$refused = $this->runPageRolledBack('doBankStatement', 'POST', $input, 'proof/proof');
		$this->connectAuthor();

		$this->assertFalse($refused instanceof \ReloadAction, 'le rôle limité ne choisit pas le compte');

		// Un refus de la page peut annuler la transaction du test : le cas s'arrête là
		if($this->assertDecorPresent($this->getTransactionModel()->pdo()->inTransaction(), 'la transaction du test, que le refus de la page laisse ouverte') === FALSE) {
			return;
		}

		$this->assertTrue($this->reload($eProof)['bankImport']->empty(), 'rien n\'est parti');

		$this->connectAs(\structure\Role::FULL);
		$sent = $this->runPage('doBankStatement', 'POST', $input, 'proof/proof');
		$this->connectAuthor();

		$this->assertTrue($sent instanceof \ReloadAction, 'le rôle complet choisit le compte');
		$this->assertTrue($this->readImport($this->reload($eProof))['account']->is($eBankAccount), 'le relevé part au compte posté');

		$eProofOther = $this->createStatement();
		BankStatementLib::send($this->eStructure, $eProofOther);

		$this->connectAs(\structure\Role::FULL);
		$unknown = $this->runPage('doBankStatement', 'POST', ['id' => $eProofOther['id'], 'bankAccount' => 999999999], 'proof/proof');
		$this->connectAuthor();

		$this->assertTrue($unknown instanceof \FailAction, 'un compte que la structure n\'a pas est refusé');
		$this->assertTrue($this->reload($eProofOther)['bankImport']->empty(), 'sans rien envoyer');

	}

	/** Un relevé parti puis corrigé en facture redevient à traiter : son import reste, il ne dit plus rien de la pièce. */
	public function testAStatementCorrectedIntoAnInvoiceIsTodoAgain(): void {

		$this->createAccount(NULL);

		$eProof = $this->createStatement();
		BankStatementLib::send($this->eStructure, $eProof);

		$eProof = $this->reload($eProof);
		$this->readImport($eProof);

		$this->assertEquals('statements', ProofLib::getTab($eProof), 'contrôle du décor : parti, le relevé est dans « Relevés »');

		$eProof['nature'] = Proof::INVOICE;
		ProofLib::update($eProof, ['nature']);

		$eProof = $this->reload($eProof);

		$this->assertTrue($eProof['bankImport']->notEmpty(), 'contrôle du décor : l\'import reste posé');
		$this->assertTrue($eProof->isTodo(), 'la facture est à traiter');
		$this->assertEquals('todo', ProofLib::getTab($eProof), 'dans « Nouveaux »');
		$this->assertTrue(ProofLib::applyTab(new ProofModel(), 'todo')->whereId($eProof)->exists(), 'que la liste montre');

	}

	/** Un import que la banque refuse après la lecture laisse le relevé repartir vers un autre compte. */
	public function testARefusedImportLetsTheStatementLeaveAgain(): void {

		$eBankAccountFirst = $this->createAccount(NULL);

		$eProof = $this->createStatement();
		BankStatementLib::send($this->eStructure, $eProof);

		$eProof = $this->reload($eProof);
		$eImport = $this->readImport($eProof);

		$this->assertTrue($eImport['account']->is($eBankAccountFirst), 'contrôle du décor : parti au seul compte');
		$this->assertTrue(BankStatementLib::isSent($eProof), 'parti');

		// Hors de `build()` : le refus vient de la lecture du relevé par la banque, que le cas ne joue pas
		\bank\Import::model()->update($eImport, ['status' => \bank\Import::REFUSED, 'refusal' => \bank\Import::ACCOUNT]);

		$this->assertFalse(BankStatementLib::isSent($eProof), 'refusé, il n\'est plus parti');

		$eBankAccountOther = $this->createAccount(NULL);

		BankStatementLib::send($this->eStructure, $eProof, $eBankAccountOther);

		$eProof = $this->reload($eProof);

		$this->assertFalse($eProof['bankImport']->is($eImport), 'un autre import');
		$this->assertTrue($this->readImport($eProof)['account']->is($eBankAccountOther), 'sur le compte choisi');

	}

	public function testAStatementIsNeverProposedNorWritten(): void {

		$this->createAccount(NULL);
		$this->createAccount(NULL);

		$eProof = $this->createStatement();
		$eProof = $this->reload($eProof);

		$eProof['attached'] = FALSE;

		$this->assertFalse(SuggestionLib::isCandidate($eProof), 'jamais proposé au rapprochement');
		$this->assertFalse(CandidateLib::isRatable($eProof), 'ni noté');
		$this->assertFalse(WritingLib::isWritable($this->eStructure, $eProof, $this->eStructure['eFinancialYear']), 'aucune écriture ne s\'en tire');

		$eProofRead = $this->reload($eProof);
		SuggestionLib::fillProofs(new \Collection([$eProofRead['id'] => $eProofRead]));

		$this->assertFalse(ProofLib::hasReadLinks($eProofRead), 'sa fiche n\'ouvre pas les rapprochements');

	}

	public function testWritingTheNaturePushesTheSending(): void {

		\queue\QueueLib::setDiscard(FALSE);

		$eProof = $this->depositOk(name: 'releve-nef.pdf');
		$elements = [$eProof['id']];

		try {

			$eProof['nature'] = Proof::BANK_STATEMENT;
			ProofLib::update($eProof, ['nature']);

			$cTask = \queue\TaskLib::getByElements($this->eStructure['id'], BankStatementLib::TREAT, [$eProof['id']]);

			$this->assertTrue($cTask->offsetExists($eProof['id']), 'l\'envoi attend dans la file');
			$this->assertFalse(array_key_exists('iban', $cTask[$eProof['id']]['payload'] ?? []), 'la tâche ne porte aucun IBAN');
			$this->assertEquals(Proof::IN, $this->reload($eProof)['direction'], 'le sens reste celui d\'un document sans sens fixé');

			$eProofInvoice = $this->depositOk(name: 'facture.pdf');
			$elements[] = $eProofInvoice['id'];
			$eProofInvoice['nature'] = Proof::INVOICE;
			ProofLib::update($eProofInvoice, ['nature']);

			$this->assertTrue(\queue\TaskLib::getByElements($this->eStructure['id'], BankStatementLib::TREAT, [$eProofInvoice['id']])->empty(), 'une autre nature ne pousse rien');

		} finally {

			// La file vit dans la base commune : ce que le cas y a poussé s'efface à la main
			\queue\Task::model()
				->whereReference($this->eStructure['id'])
				->whereAction('IN', [BankStatementLib::TREAT, ReadLib::TREAT])
				->whereElement('IN', $elements)
				->delete();

		}

	}

	private function createAccount(?string $iban): \bank\BankAccount {

		$eBankAccount = \bank\BankFixtureTest::createBankAccount();

		if($iban !== NULL) {
			// Hors de `build()`, qui demanderait le BIC d'une demande de remboursement : le cas ne pose que l'IBAN
			$eBankAccount['iban'] = BankStatementLib::normalizeIban($iban);
			\bank\BankAccount::model()->select(['iban'])->update($eBankAccount);
		}

		return $eBankAccount;

	}

	/** Un relevé déposé et lu comme tel, le chemin d'une lecture, sans `build()` : le cas pose la nature qu'il éprouve. */
	private function createStatement(?string $content = NULL): Proof {

		$eProof = $this->depositOk($content ?? self::getPdfWithPage(['Releve de compte', 'La Nef']), 'releve-nef.pdf');

		$eProof['reading'] = Proof::READ;
		$eProof['nature'] = Proof::BANK_STATEMENT;
		$eProof['text'] = "Relevé de compte\nLa Nef";

		ProofLib::update($eProof, ['reading', 'nature', 'text']);

		return $this->reload($eProof);

	}

	private function readImport(Proof $eProof): \bank\Import {

		$eImport = \bank\ImportLib::getById($eProof['bankImport']['id']);

		if($eImport['hash'] !== NULL) {
			$this->hashes[] = $eImport['hash'];
		}

		return $eImport;

	}

	private function countImports(\bank\BankAccount $eBankAccount): int {
		return \bank\Import::model()->whereAccount($eBankAccount)->count();
	}

}
?>
