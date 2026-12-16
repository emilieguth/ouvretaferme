<?php
namespace financialYear;

/**
 * L'étape Banque, caisse de l'import d'un FEC, avant toute écriture : le relevé des lignes de banque
 * d'un fichier (ImportLib::countBankLines()) et son repli à la lecture du lot, ce que l'étape met en
 * regard sur chaque exercice (getLotBank()), l'étape dans le parcours, la réponse proposée
 * (getLotAnswers()) et sa validation (buildLotBank()), qui sert « Continuer » et le lancement.
 *
 * Le décor est posé dans la transaction du test, sur F5, qui ne porte ni opération bancaire ni import
 * FEC à elle. Libellés préfixés `zzBankStepAi`.
 *
 * Lancement : dev/test package=financialYear file=ImportBankStep
 */
class ImportBankStepTest extends \bank\BankFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const HEADER = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit";

	/** Les lignes de banque, à-nouveaux écartés, quel que soit leur sens. */
	public function testCountBankLines(): void {

		$content = self::HEADER."\n".implode("\n", [
			'AN|A nouveaux|1|20260101|51200000|Banque|||AN|20260101|zzBankStepAi solde|100,00|0,00',
			'AN|A nouveaux|1|20260101|10100000|Capital|||AN|20260101|zzBankStepAi capital|0,00|100,00',
			'VEN|Ventes|2|20260101|51200000|Banque|||V1|20260101|zzBankStepAi vente du premier jour|30,00|0,00',
			'VEN|Ventes|2|20260101|70100000|Ventes|||V1|20260101|zzBankStepAi produit|0,00|30,00',
			'ACH|Achats|3|20260310|51200001|Banque bis|||A1|20260310|zzBankStepAi achat|0,00|20,00',
			'ACH|Achats|3|20260310|60100000|Achats|||A1|20260310|zzBankStepAi charge|20,00|0,00',
			'OD|Opérations diverses|4|20260311|53000000|Caisse|||O1|20260311|zzBankStepAi caisse|5,00|0,00',
			'OD|Opérations diverses|4|20260311|58000000|Virements internes|||O1|20260311|zzBankStepAi transit|0,00|5,00',
		]);

		$this->assertEquals(2, ImportLib::countBankLines($content, '|', '2026-01-01'), 'un à-nouveau de banque ne compte pas, une vente du premier jour compte, la caisse non plus');
		$this->assertEquals(3, ImportLib::countBankLines($content, '|', '2025-01-01'), 'hors du premier jour de l\'exercice, la ligne du journal AN est un mouvement');

	}

	/** Un fichier déposé avant l'étape reçoit son relevé à la lecture du lot. */
	public function testLotFallback(): void {

		$eImport = $this->createFecImport([
			'VEN|Ventes|2|20260310|51200000|Banque|||V1|20260310|zzBankStepAi vente|30,00|0,00',
			'VEN|Ventes|2|20260310|70100000|Ventes|||V1|20260310|zzBankStepAi produit|0,00|30,00',
		]);

		$cImport = ImportLib::getLot();

		$this->assertEquals(['lignes' => 1], $cImport[$eImport['id']]['rules']['banque']);

	}

	/**
	 * Les opérations en attente datées dans l'exercice, sans lien, et les lignes de banque des fichiers
	 * plus celles d'un import FEC déjà écrit, sans lien, hors à-nouveaux.
	 */
	public function testLotBank(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->createBankCashflow(\bank\Cashflow::CREDIT, 41.10, 'zzBankStepAi en attente', '2026-03-10');
		$this->createBankCashflow(\bank\Cashflow::CREDIT, 41.20, 'zzBankStepAi hors exercice', '2025-06-10');

		$eCashflowAllocated = $this->createBankCashflow(\bank\Cashflow::CREDIT, 41.30, 'zzBankStepAi attribuée', '2026-03-11');

		// Sans CashflowLib : le statut seul suffit à sortir l'opération du compte
		\bank\Cashflow::model()->whereId($eCashflowAllocated['id'])->update(['status' => \bank\Cashflow::ALLOCATED]);

		$this->createBankLine($eFinancialYear, \journal\JournalSetting::HASH_LETTER_FEC_IMPORT, FALSE);
		$this->createBankLine($eFinancialYear, \journal\JournalSetting::HASH_LETTER_FEC_IMPORT, TRUE);
		$this->createBankLine($eFinancialYear, \journal\JournalSetting::HASH_LETTER_WRITE, FALSE);

		$bank = ImportLib::getLotBank(new \Collection([
			$this->lotImport($eFinancialYear, 3),
			$this->lotImport($eFinancialYear, 2),
		]));

		$this->assertEquals([$eFinancialYear['startDate']], array_keys($bank), 'un exercice, celui des deux fichiers');
		$this->assertEquals(1, $bank[$eFinancialYear['startDate']]['waiting'], 'l\'opération en attente de l\'exercice, ni celle d\'un autre exercice ni celle déjà attribuée');
		$this->assertEquals(6, $bank[$eFinancialYear['startDate']]['lines'], 'les cinq lignes des fichiers et la ligne d\'import FEC en base, ni l\'à-nouveau ni la saisie');

		$this->assertEquals([], ImportLib::getLotBank(new \Collection([$this->lotImport($this->financialYearByYear('2027'), 3)])), 'sans opération en attente, rien à rapprocher');
		$this->assertEquals([], ImportLib::getLotBank(new \Collection([new Import(['eFinancialYearTarget' => new FinancialYear(), 'rules' => ['banque' => ['lignes' => 3]]])])), 'un fichier sans exercice');

	}

	/** Sans ligne de banque, rien à rapprocher non plus, même avec des opérations en attente. */
	public function testLotBankWithoutLines(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->createBankCashflow(\bank\Cashflow::CREDIT, 42.10, 'zzBankStepAi en attente', '2026-03-10');

		$this->assertEquals([], ImportLib::getLotBank(new \Collection([$this->lotImport($eFinancialYear, 0)])));

	}

	/** « oui » posé d'avance ; la validation refuse ce que le formulaire ne pose pas. */
	public function testAnswer(): void {

		$this->assertTrue(ImportLib::getLotAnswers(new \Collection(), [], [], [], [], [], [])['bank'], 'oui sans réponse');
		$this->assertEquals(FALSE, ImportLib::getLotAnswers(new \Collection(), [], [], [], [], [], ['rapprochement' => '0'])['bank'], 'non posté');

		$bank = ['2026-01-01' => ['eFinancialYear' => new FinancialYear(), 'waiting' => 1, 'lines' => 1]];

		$cases = [
			'oui' => [$bank, ['rapprochement' => '1'], TRUE, 0],
			'non' => [$bank, ['rapprochement' => '0'], FALSE, 0],
			'sans réponse' => [$bank, [], FALSE, 1],
			'une autre valeur' => [$bank, ['rapprochement' => '2'], FALSE, 1],
			'un tableau forgé' => [$bank, ['rapprochement' => ['1']], FALSE, 1],
			'sans l\'étape, la réponse ne se lit pas' => [[], ['rapprochement' => '1'], FALSE, 0],
		];

		foreach($cases as $label => [$bankCase, $input, $expected, $fails]) {

			$fw = new \FailWatch();

			$this->assertEquals($expected, ImportLib::buildLotBank($bankCase, $input), $label);
			$this->assertEquals($fails, $fw->count(), $label.' : refus');

			if($fails > 0) {
				$this->assertTrue($fw->has('Import::bank.check'), $label.' : le refus de l\'étape');
			}

		}

	}

	/**
	 * La réponse s'écrit sur chaque fichier d'un exercice que l'étape a montré, et seulement sur eux : un
	 * fichier d'un exercice sans opération en attente ne demande rien, même sous « oui ».
	 */
	public function testLotWritesAnswer(): void {

		$this->createBankCashflow(\bank\Cashflow::CREDIT, 43.10, 'zzBankStepAi en attente', '2026-03-11');

		$eImport2026 = $this->deposit('2026');
		$eImport2027 = $this->deposit('2027');

		foreach(['1' => TRUE, '0' => FALSE] as $value => $expected) {

			$cImport = ImportLib::getLot();

			$this->assertEquals([$eImport2026['id'], $eImport2027['id']], $cImport->getIds(), 'le lot');

			$fw = new \FailWatch();
			ImportLib::buildLot(\structure\StructureLib::getById(self::STRUCTURE), $cImport, ['rapprochement' => (string)$value]);

			$this->assertFalse($fw->has('Import::bank.check'), 'la réponse '.$value.' est reçue');
			$this->assertEquals(['demande' => $expected], $cImport[$eImport2026['id']]['rules']['rapprochement'], 'la réponse '.$value.' sur le fichier de 2026');
			$this->assertEquals(['demande' => FALSE], $cImport[$eImport2027['id']]['rules']['rapprochement'], 'la réponse '.$value.' sur le fichier de 2027, sans opération en attente');

		}

	}

	/**
	 * La pesée dit le rapprochement une fois l'étape Banque, caisse atteinte, pas avant : le « oui » posé
	 * d'avance part avec le formulaire dès le dépôt des fichiers.
	 */
	public function testWeighOnceReached(): void {

		$this->createBankCashflow(\bank\Cashflow::CREDIT, 43.10, 'zzBankStepAi en attente', '2026-03-11');

		$this->deposit('2026');

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		$cases = [
			'avant l\'étape' => [['rapprochement' => '1'], FALSE],
			'l\'étape atteinte' => [['rapprochement' => '1', 'rapprochementAtteint' => '1'], TRUE],
			'l\'étape atteinte, « non » répondu' => [['rapprochement' => '0', 'rapprochementAtteint' => '1'], FALSE],
			'une autre valeur' => [['rapprochement' => '1', 'rapprochementAtteint' => ['1']], FALSE],
		];

		foreach($cases as $label => [$input, $expected]) {

			$lot = ImportLib::getLotContext($eStructure, $input);

			$this->assertEquals($expected, ($lot['answers']['bankReached'] and $lot['answers']['bank']), $label.' : la réponse lue');
			$this->assertEquals($expected, str_contains(new ImportUi()->getWeigh($lot), 'seront <b>rapprochées</b>'), $label.' : la pesée');

		}

	}

	/**
	 * Une étape apparue entre l'affichage du tunnel et « Importer », par une opération bancaire arrivée en
	 * attente : le formulaire n'a pas la question, le lancement rouvre le tunnel sur elle sans refus, et
	 * rien n'est écrit. Une réponse présente d'une autre forme reste refusée (testAnswer()).
	 */
	public function testStepAppearedAfterDisplay(): void {

		// Un journal que F5 n'a pas : l'étape Journaux précède, et l'étape Banque, caisse n'est pas celle qui
		// suit le dépôt, où le tunnel s'ouvre d'ordinaire
		$eImport = $this->deposit('2026', 'ZZB');

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);
		$eStructure['hasInvoicingIn'] = FALSE;

		$this->assertFalse(in_array('bank', ImportLib::getLotContext($eStructure, [])['steps']), 'à l\'affichage, sans opération en attente, pas d\'étape');

		// Le formulaire affiché : sans l'étape, ni la question ni le champ caché
		$input = [];

		$this->assertFalse(ImportLib::isBankStepAppeared(ImportLib::getLotBank(ImportLib::getLot()), $input), 'sans l\'étape, rien ne rouvre');

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, 43.10, 'zzBankStepAi arrivée pendant le tunnel', '2026-03-11');

		$fw = new \FailWatch();

		$cImport = ImportLib::getLot();

		$this->assertTrue(ImportLib::isBankStepAppeared(ImportLib::getLotBank($cImport), $input), 'l\'étape apparue, le lancement rouvre le tunnel');
		$this->assertFalse(ImportLib::isBankStepAppeared(ImportLib::getLotBank($cImport), ['rapprochement' => '2']), 'une réponse d\'une autre forme ne rouvre pas, elle est refusée');

		// Ce que doImport rend dans ce cas
		$lot = ImportLib::getLotContext($eStructure, $input);
		$lot['stepOpened'] = 'bank';

		$html = new ImportUi()->getContent($eStructure, $lot, [], TRUE, ImportLib::getImports(), FALSE);

		$step = array_search('bank', $lot['steps']) + 2;

		$this->assertTrue($step > 2, 'une étape précède celle de la banque');

		$this->assertEquals(1, preg_match('/id="fec-import-tunnel" class="onboarding" data-step="'.$step.'"/', $html), 'le tunnel s\'ouvre sur l\'étape Banque, caisse');
		$this->assertTrue($lot['answers']['bank'], 'avec « oui » posé d\'avance');
		$this->assertEquals(0, $fw->count(), 'sans refus, donc sans message');

		$this->assertEquals(Import::FEEDBACK_REQUESTED, Import::model()->select('status')->whereId($eImport['id'])->getValue('status'), 'le fichier attend toujours sa réponse');
		$this->assertFalse(array_key_exists('rapprochement', Import::model()->select('rules')->whereId($eImport['id'])->getValue('rules')), 'aucune réponse écrite');
		$this->assertEquals(\bank\Cashflow::WAITING, \bank\Cashflow::model()->select('status')->whereId($eCashflow['id'])->getValue('status'), 'l\'opération reste en attente');

	}

	private function deposit(string $year, string $journal = 'VEN'): Import {

		$eImport = new Import([
			'createdBy' => \user\User::model()
				->select(['id'])
				->whereId(\structure\Member::model()->select('user')->whereStructure(self::STRUCTURE)->getValue('user'))
				->get(),
		]);

		// Le dépôt demande les dix-huit colonnes de la norme
		$content = self::HEADER.'|EcritureLet|DateLet|ValidDate|Montantdevise|Idevise'."\n".implode("\n", [
			$journal.'|Ventes|1|'.$year.'0310|51200000|Banque|||V1|'.$year.'0310|zzBankStepAi vente|43,10|0,00|||||',
			$journal.'|Ventes|1|'.$year.'0310|70100000|Ventes|||V1|'.$year.'0310|zzBankStepAi produit|0,00|43,10|||||',
		]);

		$problems = ImportLib::read(\structure\StructureLib::getById(self::STRUCTURE), $eImport, 'zzBankStepAi-'.$year.'.txt', $content);

		$this->assertEquals([], $problems, 'le fichier du décor est lisible : '.json_encode($problems, JSON_UNESCAPED_UNICODE));

		ImportLib::create($eImport);

		return $eImport;

	}

	private function lotImport(FinancialYear $eFinancialYear, int $lines): Import {

		return new Import([
			'eFinancialYearTarget' => $eFinancialYear,
			'rules' => ['banque' => ['lignes' => $lines]],
		]);

	}

	private function createBankLine(FinancialYear $eFinancialYear, string $letter, bool $isOpening): void {

		$eOperation = \journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'date' => '2026-03-12',
			'accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS,
			'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::BANK_ACCOUNT_CLASS),
			'journalCode' => $this->getJournalCode(1.0)['id'],
			'hash' => \journal\OperationLib::generateHash($letter),
			'description' => 'zzBankStepAi ligne en base',
			'type' => \journal\Operation::DEBIT,
			'amount' => 12.00,
		]);

		// Sans OperationLib : un à-nouveau ne se saisit pas, il naît de l'ouverture, et le décor n'en reprend que la marque
		if($isOpening) {
			\journal\Operation::model()->whereId($eOperation['id'])->update(['isOpening' => TRUE]);
		}

	}

	/**
	 * Une banque dont le numéro n'est pas un compte de banque des FEC se voit proposer celui des FEC, recommandé
	 * quand elle est seule face à lui. Le choix se refuse hors des comptes proposés, et le lancement range les
	 * lignes du compte des FEC sur le compte que la banque prend.
	 */
	public function testLotBankAccounts(): void {

		$eBankAccount = $this->getBankAccount();

		$eImport = $this->createFecImport([
			'VEN|Ventes|2|20260310|51250000|Banque FEC|||V1|20260310|zzBankStepAi vente|30,00|0,00',
			'VEN|Ventes|2|20260310|70100000|Ventes|||V1|20260310|zzBankStepAi produit|0,00|30,00',
		]);

		$eImport['rules']['comptes'] = [
			'51250000' => ['account' => NULL, 'label' => 'Banque FEC'],
			'70100000' => ['account' => NULL, 'label' => 'Ventes'],
		];

		Import::model()->select(['rules'])->update($eImport);

		$cImport = ImportLib::getLot();

		$this->assertEquals(['5125'], ImportLib::getLotBankClasses($cImport), 'le compte de banque des FEC, à sa classe');

		$bankAccounts = ImportLib::getLotBankAccounts($cImport);

		$this->assertEquals(1, count($bankAccounts), 'une ligne par compte bancaire');
		$this->assertTrue($bankAccounts[0]['eBankAccount']->is($eBankAccount), 'la banque du décor');
		$this->assertEquals(['5125'], $bankAccounts[0]['choices'], 'le compte des FEC est proposé');
		$this->assertEquals('5125', $bankAccounts[0]['recommended'], 'seule face à lui, il est recommandé');
		$this->assertTrue($bankAccounts[0]['accept'], 'sans écriture validée, le numéro peut changer');

		$cases = [
			'sans réponse, la recommandation' => [[], [$eBankAccount['id'] => '5125'], 0],
			'pas de changement' => [['bankAccountNumber' => [$eBankAccount['id'] => '']], [], 0],
			'un compte non proposé' => [['bankAccountNumber' => [$eBankAccount['id'] => '5126']], [], 1],
			'un tableau forgé' => [['bankAccountNumber' => [$eBankAccount['id'] => ['5125']]], [], 1],
		];

		foreach($cases as $label => [$input, $expected, $fails]) {

			$fw = new \FailWatch();

			$this->assertEquals($expected, ImportLib::buildLotBankAccounts($bankAccounts, $input), $label);
			$this->assertEquals($fails, $fw->count(), $label.' : refus');

		}

		$built = ImportLib::buildLot(\structure\StructureLib::getById(self::STRUCTURE), $cImport, ['rapprochement' => '0']);

		$this->assertEquals([$eBankAccount['id'] => '5125'], $built['bankAccounts'], 'le lancement reçoit le numéro');
		$this->assertEquals('5125', $cImport[$eImport['id']]['rules']['comptes']['51250000']['account'], 'les lignes des FEC vont sur ce compte');
		$this->assertEquals(NULL, $cImport[$eImport['id']]['rules']['comptes']['70100000']['account'], 'les autres comptes ne bougent pas');

		$moved = \bank\BankAccountLib::getOperationsMoved($eBankAccount, $eBankAccount['accountNumber'])->count();

		// Le compte que la banque prend entre au plan, dont createdBy se lit sur l'utilisateur connecté
		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		try {
			ImportLib::importLot($cImport, $built['cJournalCode'], $built['cFinancialYear'], $built['cConfiguration'], $built['steps'], $built['bankAccounts']);
		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
		}

		$this->assertEquals('5125', \bank\BankAccount::model()->select(['accountNumber'])->whereId($eBankAccount['id'])->get()['accountNumber'], 'le lancement pose le numéro sur la banque');
		$this->assertTrue(\account\AccountLib::askByClass('5125', \financialYear\FinancialYearLib::getLastOpen())->notEmpty(), 'le compte entre au plan');

		// Ce que l'écran de fin d'import et le panneau de la banque disent du changement
		$number = Import::model()->select(['rules'])->whereId($eImport['id'])->get()['rules']['numeros'][0];
		ksort($number);
		$this->assertEquals(['after' => '5125', 'bankAccount' => $eBankAccount['id'], 'before' => $eBankAccount['accountNumber'], 'moved' => $moved], $number, 'l\'import garde le changement de numéro de la banque, avec les écritures qu\'il déplace');

		$eLog = \securing\LogLib::getByBankAccountNumber($eBankAccount, \bank\BankSetting::ACCOUNT_NUMBER_CHANGE_DAYS)->first();
		$this->assertEquals(['before' => $eBankAccount['accountNumber'], 'after' => '5125'], ['before' => $eLog['data']['before'], 'after' => $eLog['data']['after']], 'le journal garde la trace du changement');

	}

	/** Deux banques face à un compte des FEC : il se choisit, et une seule le prend. */
	public function testLotBankAccountsChosen(): void {

		$eBankAccount = $this->getBankAccount();
		$eBankAccountOther = \bank\BankFixtureTest::createBankAccount();

		$eImport = $this->createFecImport([
			'VEN|Ventes|2|20260310|51250000|Banque FEC|||V1|20260310|zzBankStepAi vente|30,00|0,00',
			'VEN|Ventes|2|20260310|70100000|Ventes|||V1|20260310|zzBankStepAi produit|0,00|30,00',
		]);

		$eImport['rules']['comptes'] = ['51250000' => ['account' => NULL, 'label' => 'Banque FEC']];

		Import::model()->select(['rules'])->update($eImport);

		$bankAccounts = ImportLib::getLotBankAccounts(ImportLib::getLot());

		$this->assertEquals(['shared', 'shared'], array_column($bankAccounts, 'reason'), 'deux banques sur 512 : leurs écritures ne se séparent pas');
		$this->assertEquals([FALSE, FALSE], array_column($bankAccounts, 'accept'), 'aucune ne change de numéro');

		// Le test pose le numéro sans build() : une banque d'avant la numérotation, sur sa propre subdivision
		\bank\BankAccount::model()->update($eBankAccountOther, ['accountNumber' => '51221']);

		$bankAccounts = ImportLib::getLotBankAccounts(ImportLib::getLot());

		$this->assertEquals(2, count($bankAccounts), 'deux comptes bancaires');
		$this->assertEquals([NULL, NULL], array_column($bankAccounts, 'reason'), 'chacune sur son numéro, toutes deux peuvent changer');
		$this->assertEquals([NULL, NULL], array_column($bankAccounts, 'recommended'), 'deux banques face à un compte, rien n\'est recommandé');
		$this->assertEquals([], ImportLib::buildLotBankAccounts($bankAccounts, []), 'sans réponse, aucune ne change');

		$fw = new \FailWatch();
		ImportLib::buildLotBankAccounts($bankAccounts, ['bankAccountNumber' => [$eBankAccount['id'] => '5125', $eBankAccountOther['id'] => '5125']]);
		$this->assertTrue($fw->has('Import::bankAccountNumber.duplicate'), 'deux banques ne prennent pas le même compte');

	}

	private function createFecImport(array $lines): Import {

		$eImport = new Import([
			'financialYear' => $this->financialYearByYear('2026'),
			'filename' => 'zzBankStepAi.txt',
			'status' => Import::FEEDBACK_REQUESTED,
			'financialYearStatus' => NULL,
			'content' => self::HEADER."\n".implode("\n", $lines),
			'rules' => ['journaux' => [], 'comptes' => [], 'paiements' => [], 'controles' => ['ecritures' => 1, 'desequilibrees' => ['count' => 0, 'items' => []]]],
			'warningOpening' => FALSE,
			'warningResume' => FALSE,
			'createdBy' => new \user\User(['id' => 1]),
		]);

		// Sans ImportLib::create() : le test pose les règles d'un fichier déposé avant l'étape, sans le relevé
		Import::model()->insert($eImport);

		return $eImport;

	}

}
?>
