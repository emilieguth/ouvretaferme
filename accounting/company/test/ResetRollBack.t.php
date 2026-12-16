<?php
namespace company;

/**
 * Les deux façons dont `ResetLib::reset()` annule sa propre transaction par `rollBack()`, qui remet la
 * pile du serveur à 0 quel que soit l'étage (`framework/core/Module.php`) : une raison de refus
 * apparue depuis le refus lu par la page, et une panne après les écritures de la base commune. La
 * transaction du test et son décor sont défaits avec elle : chaque cas lève en dernier, et ne lit plus
 * ensuite que ce qui aurait dû ne pas survivre. D'où `CLOSED_BY_TEST`, et la classe à part (précédent :
 * `accounting/asset/test/SaleRollBack.t.php`).
 *
 * Un troisième cas lève la même panne après la coupure d'un cahier gardé, dont les signatures sont sur la
 * même pile. Un quatrième la lève après le retrait des numéros de compte, dont une partie s'écrit en base
 * commune.
 *
 * Le refus passe aussi par la route : un `POST` forgé sur une structure dont le geste n'a jamais été
 * ouvert reçoit le même refus, par la même relecture.
 *
 * La panne vient de la dernière écriture du geste, son journal de sécurité, que le cas redirige vers
 * la base commune (`\ModuleModel::redirectModules()`), qui n'a pas de table `securingLog` : elle lève
 * une fois toutes les autres écritures passées, la mise à l'écart des médias comprise, sans point
 * d'injection dans le code produit. Si le journal cessait d'être la dernière écriture, le cas ne le
 * verrait pas : c'est l'ordre de `ResetLib::reset()` qui le garantit.
 *
 * Lancement : dev/test package=company file=ResetRollBack
 */
class ResetRollBackTest extends \proof\ProofFixtureTest {

	const CLOSED_BY_TEST = TRUE;

	const STRUCTURE = \structure\FixtureLib::F7;

	const DATE = '2026-10-15 10:00:00';

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);

	}

	/**
	 * La page a lu un refus vide, puis une raison apparaît avant que le geste ne commence : la relecture
	 * du geste la trouve, et il refuse sans rien effacer. Un cas par entrée du refus, chacune pouvant
	 * seule fermer le geste. Le verrou de cette relecture ne s'éprouve pas ici, faute d'une seconde
	 * connexion.
	 */
	public function testAValidatedOperationAppearedSinceThePageRefuses(): void {

		$this->assertRefusedOnceAppeared(function() {

			$hash = $this->createOperationGroup(12.0, 'Écriture validée pendant la pesée');

			// Sans `build()` ni la validation des écritures, qui passe tout le contrôle de la pièce : seul
			// compte ici le numéro, que le refus lit
			\journal\Operation::model()
				->whereHash($hash)
				->update(['number' => 1]);

		}, 'cFinancialYear');

	}

	/**
	 * La levée des écritures validées (`migration/2026-11-19-reinitialisation-2756.md`) relit aussi sous verrou : un exercice
	 * clos depuis la lecture ferme le geste, ses écritures validées n'y comptant plus.
	 */
	public function testAClosedFinancialYearStillRefusesWhenTheValidatedOperationsAreLifted(): void {

		$this->assertRefusedOnceAppeared(function() {

			$hash = $this->createOperationGroup(12.0, 'Écriture validée avant la clôture');

			// Sans la validation ni `ClosingLib::closeFinancialYear()`, qui passent tout le contrôle de la pièce et
			// toute la clôture : seuls comptent ici le numéro et la date de clôture, que le refus lit
			\journal\Operation::model()
				->whereHash($hash)
				->update(['number' => 1]);

			\financialYear\FinancialYear::model()
				->whereId($this->getFinancialYear()['id'])
				->update(['closeDate' => '2026-12-31']);

		}, 'cFinancialYear', withValidatedOperations: TRUE);

	}

	public function testAWithdrawnDepositWithoutItsFinancialYearAppearedSinceThePageRefuses(): void {

		$this->assertRefusedOnceAppeared(function() {

			$eUser = new \user\User(['id' => self::USER]);

			// L'exercice du dépôt est un identifiant qu'aucun exercice ne porte, comme celui d'un exercice
			// supprimé après le dépôt
			$idMissing = \financialYear\FinancialYear::model()
				->select(['max' => new \Sql('MAX(id)', 'int')])
				->get()['max'] + 1;

			// Sans `build()` : le dépôt d'une liasse porte une photo de la liasse, et seule son existence compte ici
			$eDeposit = new \taxReturn\Deposit([
				'financialYear' => new \financialYear\FinancialYear(['id' => $idMissing]),
				'depositedOn' => '2026-10-01',
				'photo' => [],
				'withdrawnAt' => '2026-10-02 10:00:00',
				'createdAt' => self::DATE,
				'createdBy' => $eUser,
				'updatedAt' => self::DATE,
				'updatedBy' => $eUser,
			]);

			\taxReturn\Deposit::model()->insert($eDeposit);

		}, 'depositsOutside');

	}

	public function testAHelpInProgressAppearedSinceThePageRefuses(): void {

		$this->assertRefusedOnceAppeared(function() {

			// Sans `build()` : la demande passe en traitement par le geste de l'équipe, et seul son état compte ici
			$eAccountingHelp = new AccountingHelp([
				'structure' => $this->eStructure,
				'user' => new \user\User(['id' => self::USER]),
				'status' => AccountingHelp::PROCESSING,
				'createdAt' => self::DATE,
				'updatedAt' => self::DATE,
			]);

			AccountingHelp::model()->insert($eAccountingHelp);

		}, 'help');

	}

	public function testAFecImportAppearedSinceThePageRefuses(): void {

		$this->assertRefusedOnceAppeared(function() {

			// Sans `build()` : un import de FEC naît du fichier déposé, et seul son état compte ici
			$eImport = new \financialYear\Import([
				'filename' => 'decor.txt',
				'status' => \financialYear\Import::WAITING,
				'content' => '',
				'createdAt' => self::DATE,
				'updatedAt' => self::DATE,
				'createdBy' => new \user\User(['id' => self::USER]),
			]);

			\financialYear\Import::model()->insert($eImport);

		}, 'import');

	}

	public function testARunningTaskAppearedSinceThePageRefuses(): void {

		$this->assertRefusedOnceAppeared(function() {

			// Par le modèle et non par `QueueLib::push()` : seul compte ici l'état de la tâche, réservée par un runner
			$eTask = new \queue\Task([
				'reference' => $this->eStructure['id'],
				'action' => \proof\ReadLib::TREAT,
				'element' => NULL,
				'payload' => [],
				'status' => \queue\Task::RUNNING,
				'tries' => 0,
				'runAt' => self::DATE,
				'createdAt' => self::DATE,
			]);

			\queue\Task::model()->insert($eTask);

		}, 'task');

	}

	/**
	 * Une liasse déposée ferme le geste dès l'affichage, qui ne propose donc aucun bouton. Un `POST` forgé
	 * sur la route trouve la raison par la même relecture que le geste, et reçoit le même message.
	 */
	public function testTheWriteRouteRefusesAGestureThatWasNeverOpen(): void {

		$decor = $this->getDecor();

		if($this->assertDecorPresent($decor['financialYear'] > 0 and $decor['hasFinancialYears'], 'F7 porte ses exercices et sa comptabilité commencée') === FALSE) {
			return;
		}

		$this->connectAs(\structure\Role::FULL);

		$eUser = new \user\User(['id' => self::USER]);

		// Sans `build()` : le dépôt d'une liasse porte une photo de la liasse, et seule son existence compte ici
		$eDeposit = new \taxReturn\Deposit([
			'financialYear' => \financialYear\FinancialYear::model()
				->select('id')
				->sort(['startDate' => SORT_ASC])
				->get(),
			'depositedOn' => '2026-10-01',
			'photo' => [],
			'withdrawnAt' => NULL,
			'createdAt' => self::DATE,
			'createdBy' => $eUser,
			'updatedAt' => self::DATE,
			'updatedBy' => $eUser,
		]);

		\taxReturn\Deposit::model()->insert($eDeposit);

		$action = $this->runPageRolledBack('doReset', 'POST', ['id' => (string)$this->eStructure['id'], 'keepConfiguration' => '1'], 'company/configuration');

		if($this->assertTrue($action instanceof \FailAction, 'la route laisse répondre le geste') === FALSE) {
			return;
		}

		$this->assertEquals('company\\Reset::closed', new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action), 'le geste refuse par la chaîne d\'erreur');
		$this->assertFalse(\journal\Operation::model()->inTransaction(), 'le geste a annulé sa transaction');
		$this->assertEquals($decor, $this->getDecor(), 'les exercices, les comptes et l\'activation de la comptabilité sont intacts');

	}

	public function testAFailureUndoesEverything(): void {

		$decor = $this->getDecor();

		if($this->assertDecorPresent($decor['financialYear'] > 0 and $decor['hasFinancialYears'], 'F7 porte ses exercices et sa comptabilité commencée') === FALSE) {
			return;
		}

		$eProof = $this->depositOk();
		$cFile = \proof\FileLib::getByProof($eProof);

		$mLog = \securing\Log::model();
		$baseCommon = \structure\Structure::model()->getDatabase();

		if($this->assertDecorPresent($mLog->pdo()->manager->hasTable($baseCommon, $mLog->getTable()) === FALSE, 'la base commune ne porte pas de table '.$mLog->getTable()) === FALSE) {
			return;
		}

		$this->assertFailure(fn() => ResetLib::reset(\structure\StructureLib::getById($this->eStructure['id']), [\account\Configuration::class]));

		$this->assertFalse(\journal\Operation::model()->inTransaction(), 'le geste n\'a pas annulé sa transaction');
		$this->assertEquals($decor, $this->getDecor(), 'les exercices, les comptes et l\'activation de la comptabilité ont survécu à la panne');

		// La mise à l'écart du média a gardé son hash pour l'effacement qui suit le COMMIT. Le média est né
		// dans la transaction défaite, donc sa ligne n'existe plus : l'appel montre qu'un statut annulé ne
		// laisse rien à effacer, le fichier restant sur le disque
		\media\MediaLib::deleteFiles();

		$this->assertEquals([TRUE], $this->getOnDisk($cFile), 'le fichier du justificatif reste sur le disque');

	}

	/**
	 * La panne arrive après la coupure d'un cahier gardé, dont `CashLib::detachCashflow()` signe chaque ligne :
	 * la signature est sur la même pile que le geste, et l'annulation l'emporte avec lui. Le cahier, né dans
	 * la transaction du test, disparaît aussi : ce qui se lit après, c'est la chaîne de la caisse revenue à
	 * son état d'avant le cas.
	 */
	public function testAFailureAfterTheCutUndoesTheSignatures(): void {

		$decor = $this->getDecor();

		if($this->assertDecorPresent($decor['financialYear'] > 0 and $decor['hasFinancialYears'], 'F7 porte ses exercices et sa comptabilité commencée') === FALSE) {
			return;
		}

		$countSignatures = fn() => \securing\Signature::model()
			->whereSource(\securing\Signature::CASH)
			->count();

		$nSignature = $countSignatures();

		$eRegister = $this->createRegisterOpen(10.0);
		$eCash = $this->createCashForProof($eRegister, \cash\Cash::BUY_MANUAL, 4.0);
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -4.0, 'Retrait du décor');

		// Sans `SuggestionLib`, dont le rapprochement demande une ligne et un mouvement compatibles : seul compte
		// ici le lien, que la coupure signe
		\cash\Cash::model()->update($eCash, ['cashflow' => $eCashflow]);

		$nSignatureCut = $countSignatures();

		$this->assertFailure(fn() => ResetLib::reset(\structure\StructureLib::getById($this->eStructure['id']), [\account\Configuration::class]));

		$this->assertFalse(\journal\Operation::model()->inTransaction(), 'le geste n\'a pas annulé sa transaction');
		$this->assertTrue($nSignatureCut > $nSignature, 'le décor a signé ses lignes avant le geste');
		$this->assertEquals($nSignature, $countSignatures(), 'la signature de la coupure est défaite avec le geste');
		$this->assertEquals(0, \cash\Cash::model()->whereId($eCash['id'])->count(), 'et la ligne avec la transaction du test');

	}

	/**
	 * La panne arrive après le retrait des numéros de compte, dont une partie s'écrit en base commune : le
	 * retrait est sur la même pile que le geste, et l'annulation l'emporte avec lui. Le produit, né dans la
	 * transaction du test, disparaît aussi : ce qui se lit après, c'est que plus aucune ligne de la base
	 * commune ne porte ce que le cas y a écrit, retrait compris.
	 */
	public function testAFailureAfterTheRemovalUndoesTheCommonBase(): void {

		$decor = $this->getDecor();

		if($this->assertDecorPresent($decor['financialYear'] > 0 and $decor['hasFinancialYears'], 'F7 porte ses exercices et sa comptabilité commencée') === FALSE) {
			return;
		}

		$eProduct = new \product\Product([
			'name' => 'Produit de la panne',
			'profile' => \product\Product::OTHER,
			'structure' => $this->eStructure,
			'vat' => 1,
			'organic' => \product\Product::NO,
			'qualities' => new \Set(),
			'privateAccountNumber' => '70118',
			'proAccountNumber' => NULL,
			'status' => \product\Product::ACTIVE,
		]);

		// Sans `build()` : le formulaire du produit vérifierait que son compte existe dans l'exercice, et le
		// cas pose justement un numéro que le plan perdra
		\product\Product::model()->insert($eProduct);

		$this->assertFailure(fn() => ResetLib::reset(\structure\StructureLib::getById($this->eStructure['id']), [\account\Configuration::class]));

		$this->assertFalse(\product\Product::model()->inTransaction(), 'le geste n\'a pas annulé la transaction de la base commune');
		$this->assertEquals(0, \product\Product::model()->whereId($eProduct['id'])->count(), 'le produit et son retrait sont défaits avec le geste');
		$this->assertEquals($decor, $this->getDecor(), 'les exercices, les comptes et l\'activation de la comptabilité ont survécu à la panne');

	}

	/**
	 * Le geste rencontre la panne de son journal de sécurité, redirigé vers la base commune qui n'en a pas
	 * la table.
	 */
	private function assertFailure(\Closure $reset): void {

		$mLog = \securing\Log::model();
		$baseCommon = \structure\Structure::model()->getDatabase();

		\ModuleModel::redirectModules(['securing\\Log' => $baseCommon]);

		try {

			$reset();

			$this->assertFail('le geste n\'a pas rencontré la panne');

		} catch(\ModuleException $e) {
			$this->assertTrue(str_contains($e->getMessage(), $baseCommon.'.'.$mLog->getTable()), 'la panne vient du journal du geste, sa dernière écriture');
		} finally {
			\ModuleModel::redirectModules([]);
		}

	}

	/**
	 * La page lit le geste ouvert, `$appear` pose la raison, et le geste refuse par cette seule entrée.
	 */
	private function assertRefusedOnceAppeared(\Closure $appear, string $refusal, bool $withValidatedOperations = FALSE): void {

		$decor = $this->getDecor();

		if($this->assertDecorPresent($decor['financialYear'] > 0 and $decor['hasFinancialYears'], 'F7 porte ses exercices et sa comptabilité commencée') === FALSE) {
			return;
		}

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		ResetLib::fillRefusals($eStructure);

		$this->assertEquals([], $eStructure['accountingResetRefusals'], 'la page voit le geste ouvert');

		$appear();

		ResetLib::fillRefusals($eStructure, withValidatedOperations: $withValidatedOperations);

		$this->assertEquals([$refusal], array_keys($eStructure['accountingResetRefusals']), 'la raison posée est la seule');

		try {

			ResetLib::reset($eStructure, [\account\Configuration::class], withValidatedOperations: $withValidatedOperations);

			$this->assertFail('le geste n\'a pas refusé');

		} catch(\FailAction $e) {
			$this->assertEquals('company\\Reset::closed', new \ReflectionProperty(\FailAction::class, 'fail')->getValue($e), 'le geste refuse par la chaîne d\'erreur');
		}

		$this->assertFalse(\journal\Operation::model()->inTransaction(), 'le geste n\'a pas annulé sa transaction');
		$this->assertEquals($decor, $this->getDecor(), 'les exercices, les comptes et l\'activation de la comptabilité sont intacts');

	}

	/**
	 * Le décor de F7 est en base hors de la transaction du test : il survit à l'annulation, et c'est lui
	 * qui dit ce que le geste aurait effacé pour de bon.
	 */
	private function getDecor(): array {

		return [
			'financialYear' => \financialYear\FinancialYear::model()->count(),
			'account' => \account\Account::model()->count(),
			'hasFinancialYears' => \structure\Feature::model()->select(['hasFinancialYears'])->whereStructure($this->eStructure)->get()['hasFinancialYears'],
		];

	}

}
?>
