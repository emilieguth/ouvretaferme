<?php
namespace financialYear;

/**
 * Le retrait d'un import terminé, depuis la page « Finir la reprise » (`ImportLib::withdraw()`) : ses lignes et
 * leurs liens partent, l'opération bancaire qu'elles rapprochaient redevient à rapprocher, l'import passe retiré et
 * l'exercice reste ouvert. Chaque raison de `ImportLib::getWithdrawRefusals()` ferme le geste sans rien écrire.
 *
 * Les fichiers sont écrits dans l'exercice 2026 de la structure de référence, dans la transaction du test, en
 * comptabilité à l'engagement comme en trésorerie, avec et sans TVA. Le livre des recettes n'a pas de page « Finir
 * la reprise » (`fec.p.php`, `fec:finish`) : il n'a pas de retrait. Libellés préfixés `zzWithdrawAi`.
 *
 * Lancement : dev/test package=financialYear file=ImportWithdraw
 */
class ImportWithdrawTest extends \bank\BankFixtureTest {

	const HEADER = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit";

	/** Le tour, qui décale les montants. */
	private int $round = 0;

	/** Le numéro de la dernière écriture des fichiers. */
	private int $entry = 0;

	/** Le retrait défait les rapprochements, supprime les lignes, retire l'import et laisse l'exercice ouvert. */
	public function testWithdraw(): void {

		$this->eachAccountingType(function(string $label) {

			$amount = $this->amount(10);

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzWithdrawAi virement', '2026-03-11');

			$eImport = $this->import([
				$this->sale('W1', '20260310', $amount),
				$this->sale('W2', '20260410', $this->amount(11)),
			], TRUE);

			ImportLib::attachByTask($this->getTask());

			$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflowStatus($eCashflow), $label.' : l\'opération est rapprochée');

			$cOperation = ImportLib::getOperations($eImport);
			$hashes = array_values(array_unique($cOperation->getColumn('hash')));

			$eFinancialYear = $this->financialYearByYear('2026');

			$withdrawal = ImportLib::getWithdrawal($eImport, $eFinancialYear);

			$this->assertEquals(['operations' => 4, 'cashflows' => 1, 'refusals' => []], $withdrawal, $label.' : ce que la page annonce');

			$stack = $this->getStack();

			$fw = new \FailWatch();

			$removed = ImportLib::withdraw(ImportLib::getById($eImport['id']), $cOperation);

			$this->assertTrue($fw->ok(), $label.' : accepté ('.$fw.')');
			$this->assertEquals($stack, $this->getStack(), $label.' : rend la main sans transaction ouverte');
			$this->assertEquals(4, $removed, $label.' : quatre lignes retirées');
			$this->assertEquals(0, \journal\Operation::model()->whereImport($eImport)->count(), $label.' : plus aucune ligne de l\'import');
			$this->assertEquals(0, \journal\Operation::model()->whereHash('IN', $hashes)->count(), $label.' : ni de ses groupes');
			$this->assertFalse(\journal\OperationCashflow::model()->whereCashflow($eCashflow)->exists(), $label.' : le lien est défait');
			$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflow), $label.' : l\'opération est de nouveau à rapprocher');
			$this->assertEquals(Import::WITHDRAWN, ImportLib::getById($eImport['id'])['status'], $label.' : l\'import est retiré, et non annulé');
			$this->assertEquals(FinancialYear::OPEN, FinancialYearLib::getById($eFinancialYear['id'])['status'], $label.' : l\'exercice reste ouvert');

			$eLog = \securing\Log::model()
				->select(['data'])
				->whereEvent(\securing\LogSetting::EVENT_FINANCIAL_YEAR_IMPORT_WITHDRAW)
				->sort(['id' => SORT_DESC])
				->get();

			$this->assertEquals([4, 1], [$eLog['data']['nOperation'], $eLog['data']['nCashflow']], $label.' : le journal de sécurité');

			// Le même geste rejoué
			$this->assertFalse(ImportLib::getById($eImport['id'])->acceptWithdraw(), $label.' : la page ne le repropose pas');

			$fw = new \FailWatch();

			$this->assertEquals(0, ImportLib::withdraw(ImportLib::getById($eImport['id']), $cOperation), $label.' : rejoué, rien n\'est retiré');
			$this->assertTrue($fw->has('Import::withdraw.refused'), $label.' : rejoué, refusé');

			// Une tâche de la file servie après le retrait ne réécrit pas le fichier
			$this->assertTrue(ImportLib::treatImport(\structure\Structure::getConnected(), ImportLib::getById($eImport['id'])), $label.' : la file passe l\'import retiré');
			$this->assertEquals(0, \journal\Operation::model()->whereImport($eImport)->count(), $label.' : la file n\'a rien réécrit');

		});

	}

	/**
	 * WITHDRAWN ne s'écrit que par le retrait, et depuis DONE seulement : fec:doCancel ne reçoit que CANCELLED
	 * (`Import::properties()`), et la garde de `ImportLib::update()` refuse WITHDRAWN sur un import sans écriture.
	 */
	public function testWithdrawnOnlyByWithdraw(): void {

		$this->eachAccountingType(function(string $label) {

			$eImport = $this->import([
				$this->sale('G1', '20260310', $this->amount(12)),
			], TRUE);

			$fw = new \FailWatch();

			$eImportBuilt = ImportLib::getById($eImport['id']);
			$eImportBuilt->build(['status'], ['status' => Import::WITHDRAWN]);

			$this->assertTrue($fw->has('Import::status.check'), $label.' : fec:doCancel refuse WITHDRAWN');

			// Hors de build(), dont ce cas éprouve la garde de update() qui vient après lui
			Import::model()->update($eImport, ['status' => Import::WAITING]);

			$fw = new \FailWatch();

			ImportLib::update(new Import(['id' => $eImport['id'], 'status' => Import::WITHDRAWN]), ['status']);

			$this->assertTrue($fw->has('Import::status.notCancellable'), $label.' : un import en attente ne se retire pas');
			$this->assertEquals(Import::WAITING, ImportLib::getById($eImport['id'])['status'], $label.' : il reste en attente');

			$this->assertEquals(0, ImportLib::withdraw(ImportLib::getById($eImport['id']), ImportLib::getOperations($eImport)), $label.' : withdraw() le refuse aussi');
			$this->assertEquals(Import::WAITING, ImportLib::getById($eImport['id'])['status'], $label.' : toujours en attente');

			// Hors de build() : le décor des cas suivants ne garde pas l'import du test
			Import::model()->update($eImport, ['status' => Import::CANCELLED]);

		});

	}

	/**
	 * L'opération bancaire libérée se voit reproposer la facture de son montant : le recalcul des propositions lit
	 * son reste à rapprocher sur les rapprochements qui restent (`Cashflow::getReconciliationMissing()`), donc il
	 * vient après la suppression des lignes et de leurs liens. Joué avant elle, il trouverait un reste nul et ne
	 * proposerait rien.
	 */
	public function testWithdrawReproposesInvoice(): void {

		$this->eachAccountingType(function(string $label) {

			$amount = $this->amount(30);

			$eInvoice = $this->createSellingInvoice($amount);

			$customerName = \selling\CustomerLib::getById($eInvoice['customer']['id'])->getLegalName();

			if($this->assertDecorPresent($eInvoice['netPriceIncludingVat'] === $amount and $customerName !== '', 'une facture de '.$amount.' € à un client nommé') === FALSE) {
				return;
			}

			// Par le modèle : le recalcul ne propose qu'une facture générée, et générer son document demanderait le PDF
			// entier ; la date suit celle de l'opération, que le recalcul compare
			\selling\Invoice::model()
				->whereId($eInvoice)
				->update(['status' => \selling\Invoice::GENERATED, 'date' => '2026-06-11']);

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzWithdrawAi virement '.$customerName, '2026-06-11');

			$eImport = $this->import([
				$this->sale('P1', '20260610', $amount),
			], TRUE);

			ImportLib::attachByTask($this->getTask());

			$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflowStatus($eCashflow), $label.' : l\'opération est rapprochée');
			$this->assertEquals(0, \preaccounting\Suggestion::model()->whereCashflow($eCashflow)->count(), $label.' : aucune proposition tant qu\'elle est rapprochée');

			$cOperation = ImportLib::getOperations($eImport);

			$this->assertEquals(2, ImportLib::withdraw(ImportLib::getById($eImport['id']), $cOperation), $label.' : retiré');

			$cSuggestion = \preaccounting\Suggestion::model()
				->select(['invoice'])
				->whereCashflow($eCashflow)
				->getCollection();

			$this->assertEquals([$eInvoice['id']], $cSuggestion->getColumnCollection('invoice')->getIds(), $label.' : l\'opération libérée se voit proposer la facture de son montant');

			// Le recalcul retient toute facture générée à 1 € près de son reste (SuggestionLib::calculateForCashflow()),
			// le montant ne monte que de 1 € par tour (amount()) et les tours précédents restent dans la transaction du
			// test : sans cette annulation, le tour suivant verrait celle-ci proposée en plus de la sienne. Par le
			// modèle, comme sa passe à GENERATED : InvoiceLib::updateStatus() annule comme le produit, ventes et
			// règlements dissociés, liens de paiement retirés, observateur de la banque et historique, dont le cas
			// n'a pas besoin pour sortir la facture des propositions
			\selling\Invoice::model()
				->whereId($eInvoice)
				->update(['status' => \selling\Invoice::CANCELED]);

		});

	}

	/**
	 * Chaque raison ferme le geste : la page la nomme, et un retrait demandé malgré elle ne retire rien. Une lettre
	 * que l'import partage avec lui-même ne ferme rien.
	 */
	public function testRefusals(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = $this->financialYearByYear('2026');
			$eFinancialYearNext = $this->financialYearByYear('2027');

			$cases = [
				'lettrage interne' => [NULL, fn(\Collection $cOperation) => \journal\Operation::model()
					->whereId('IN', $cOperation->getIds())
					->update(['lettering' => $this->getLettering()])],
				'lettrage partagé' => ['lettering', function(\Collection $cOperation) {
					\journal\Operation::model()->whereId($cOperation->first())->update(['lettering' => $this->getLettering()]);
					$this->createOperation(['lettering' => $this->getLettering()]);
				}],
				'écriture liée' => ['linked', fn(\Collection $cOperation) => $this->createOperation(['operation' => $cOperation->first()])],
				'groupe partagé' => ['groupShared', fn(\Collection $cOperation) => $this->createOperation(['hash' => $cOperation->first()['hash']])],
				'déclaration de TVA' => ['vatDeclaration', fn(\Collection $cOperation) => \journal\Operation::model()
					->whereId($cOperation->first())
					->update(['vatDeclaration' => new \vat\Declaration(['id' => 1])])],
				'justificatif' => ['proof', function(\Collection $cOperation) {
					$eProofOperation = new \proof\Operation([
						'proof' => new \proof\Proof(['id' => 1]),
						'hash' => $cOperation->first()['hash'],
					]);
					\proof\Operation::model()->insert($eProofOperation);
				}],
				// Les lignes qui suivent sont posées par le modèle : chaque cas ne veut que la ligne qui ferme le retrait, et
				// build() demanderait la fiche, la liasse, le portefeuille ou la pièce entière que ces écrans créent avec elle.
				'fiche d\'immobilisation' => ['asset', function(\Collection $cOperation) {
					$eOperationAsset = new \journal\OperationAsset([
						'operation' => $cOperation->first(),
						'asset' => new \asset\Asset(['id' => 1]),
						'amount' => 10.0,
					]);
					\journal\OperationAsset::model()->insert($eOperationAsset);
				}],
				'charge constatée d\'avance' => ['deferral', function(\Collection $cOperation) use($eFinancialYear) {
					$eDeferral = new \journal\Deferral([
						'type' => \journal\Deferral::PRODUCT,
						'operation' => $cOperation->first(),
						'startDate' => '2026-12-01',
						'endDate' => '2027-01-31',
						'amount' => 5.0,
						'financialYear' => $eFinancialYear,
						'status' => \journal\Deferral::RECORDED,
					]);
					\journal\Deferral::model()->insert($eDeferral);
				}],
				// Le refus compte les écritures, que la phrase nomme, et non les liens
				'deux fiches sur une écriture' => ['asset', function(\Collection $cOperation) {
					foreach([1, 2] as $assetId) {
						$eOperationAsset = new \journal\OperationAsset([
							'operation' => $cOperation->first(),
							'asset' => new \asset\Asset(['id' => $assetId]),
							'amount' => 10.0,
						]);
						\journal\OperationAsset::model()->insert($eOperationAsset);
					}
				}],
				'deux reports sur une écriture' => ['deferral', function(\Collection $cOperation) use($eFinancialYear) {
					foreach(['2027-01-31', '2027-02-28'] as $endDate) {
						$eDeferral = new \journal\Deferral([
							'type' => \journal\Deferral::PRODUCT,
							'operation' => $cOperation->first(),
							'startDate' => '2026-12-01',
							'endDate' => $endDate,
							'amount' => 5.0,
							'financialYear' => $eFinancialYear,
							'status' => \journal\Deferral::RECORDED,
						]);
						\journal\Deferral::model()->insert($eDeferral);
					}
				}],
				'opération bancaire partagée' => ['cashflowShared', function(\Collection $cOperation) {
					$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, $this->amount(60), 'zzWithdrawAi partagée', '2026-05-16');
					$eOperationOther = $this->createOperation(['accountLabel' => '51200000']);
					foreach([$cOperation->first(), $eOperationOther] as $eOperation) {
						$eOperationCashflow = new \journal\OperationCashflow(['operation' => $eOperation, 'cashflow' => $eCashflow, 'hash' => $eOperation['hash']]);
						\journal\OperationCashflow::model()->insert($eOperationCashflow);
					}
				}],
				'liasse déposée' => ['taxReturn', function() use($eFinancialYear) {
					$eDeposit = new \taxReturn\Deposit([
						'financialYear' => $eFinancialYear,
						'depositedOn' => '2027-04-15',
						'photo' => [],
						'createdBy' => new \user\User(['id' => 1]),
						'updatedBy' => new \user\User(['id' => 1]),
					]);
					\taxReturn\Deposit::model()->insert($eDeposit);
				}],
				'rapprochement passé en comptabilité' => ['accounted', function(\Collection $cOperation) {
					$eReconciliation = new \bank\Reconciliation([
						'cashflow' => $this->createBankCashflow(\bank\Cashflow::CREDIT, $this->amount(61), 'zzWithdrawAi rapprochement', '2026-05-16'),
						'source' => \bank\Reconciliation::CASH,
						'amount' => 10.0,
						'paidAt' => '2026-05-16',
						'accountingHash' => $cOperation->first()['hash'],
					]);
					\bank\Reconciliation::model()->insert($eReconciliation);
				}],
				'portefeuille passé en comptabilité' => ['accounted', fn(\Collection $cOperation) => $this->createWallet($this->eStructure, $cOperation->first()['hash'])],
				// Une autre structure peut porter le même hash dans la base commune : il ne ferme rien ici
				'portefeuille d\'une autre structure' => [NULL, fn(\Collection $cOperation) => $this->createWallet(new \structure\Structure(['id' => $this->eStructure['id'] + 1]), $cOperation->first()['hash'])],
				'à-nouveaux remplacés' => ['openingReplaced', fn(\Collection $cOperation) => Import::model()
					->whereId($this->eImportCase)
					->update(['openingAction' => Import::REPLACE])],
				'à-nouveaux de l\'exercice suivant' => ['nextOpening', fn() => $this->createOperation([
					'financialYear' => $eFinancialYearNext,
					'date' => $eFinancialYearNext['startDate'],
					'isOpening' => TRUE,
				])],
				'exercice clôturé puis rouvert' => ['closed', fn() => FinancialYear::model()
					->whereId($eFinancialYear)
					->update(['closeDate' => '2027-02-01'])],
				// La trace que laissent la page et l'API à chaque génération du fichier
				'FEC de l\'exercice exporté' => ['fecExported', fn() => \securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_FEC_GENERATION, FinancialYearLib::getById($eFinancialYear['id']))],
				'FEC d\'un autre exercice exporté' => [NULL, fn() => \securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_FEC_GENERATION, FinancialYearLib::getById($eFinancialYearNext['id']))],
				// Une archive garde dans OTF le contenu de ses documents à sa création
				'archive du FEC de l\'exercice' => ['archived', fn() => $this->createArchive($eFinancialYear, [ArchiveSetting::FEC])],
				'archive du journal et de la balance' => ['archived', fn() => $this->createArchive($eFinancialYear, [ArchiveSetting::JOURNAL, ArchiveSetting::BALANCE])],
				'archive du seul plan comptable et de la table de TVA' => ['archived', fn() => $this->createArchive($eFinancialYear, [ArchiveSetting::ACCOUNTING_PLAN, ArchiveSetting::VAT_TABLE])],
				'archive sans document' => ['archived', fn() => $this->createArchive($eFinancialYear, [])],
				'archive du FEC d\'un autre exercice' => [NULL, fn() => $this->createArchive($eFinancialYearNext, [ArchiveSetting::FEC])],
			];

			// Un envoi de la déclaration lui rattache ses écritures dès son départ (\vat\DeclarationLib::attachOperations()),
			// la déclaration restant à déposer tant que l'envoi n'a pas de réponse ; sans TVA, aucune déclaration
			if(\structure\Structure::getConnected()->conf()['hasVat']) {
				$cases['déclaration de TVA envoyée, sans réponse'] = ['vatDeclaration', fn(\Collection $cOperation) => \journal\Operation::model()
					->whereId($cOperation->first())
					->update(['vatDeclaration' => $this->createDeclarationSent()])];
			}

			foreach($cases as $case => [$code, $setUp]) {

				$amount = $this->amount(20 + count($this->seen));
				$this->seen[] = $case;

				$this->eImportCase = $this->import([$this->sale('R'.count($this->seen), '20260515', $amount)], NULL);

				$cOperation = ImportLib::getOperations($this->eImportCase);

				$setUp($cOperation);

				$withdrawal = ImportLib::getWithdrawal($this->eImportCase, FinancialYearLib::getById($eFinancialYear['id']));

				if($code === NULL) {

					$this->assertEquals([], $withdrawal['refusals'], $label.' : '.$case.', rien ne ferme le retrait');
					$this->assertEquals(2, ImportLib::withdraw(ImportLib::getById($this->eImportCase['id']), $cOperation), $label.' : '.$case.', retiré');

				} else {

					if($code === 'closed') {
						$this->assertEquals([], $withdrawal, $label.' : '.$case.', la page ne montre rien');
					} else {
						$this->assertEquals([$code => 1], $withdrawal['refusals'], $label.' : '.$case.', la raison nommée');
					}

					$fw = new \FailWatch();

					$this->assertEquals(0, ImportLib::withdraw(ImportLib::getById($this->eImportCase['id']), $cOperation), $label.' : '.$case.', rien n\'est retiré');
					$this->assertTrue($fw->has('Import::withdraw.refused'), $label.' : '.$case.', refusé');
					$this->assertEquals(2, \journal\Operation::model()->whereImport($this->eImportCase)->count(), $label.' : '.$case.', les lignes restent');
					$this->assertEquals(Import::DONE, ImportLib::getById($this->eImportCase['id'])['status'], $label.' : '.$case.', l\'import reste terminé');

					// Le cas suivant part d'un import qu'il retire : celui-ci, gardé, ne le gêne pas
					Import::model()->update($this->eImportCase, ['status' => Import::CANCELLED]);

				}

				FinancialYear::model()->whereId($eFinancialYear)->update(['closeDate' => NULL]);
				\taxReturn\Deposit::model()->whereFinancialYear($eFinancialYear)->delete();
				\journal\Operation::model()->whereDescription('LIKE', 'zzWithdrawAi saisie%')->delete();
				$this->deleteFecExports();
				$this->deleteArchives();

			}

		});

	}

	/** Une ligne lue par la page qui n'est plus celle de l'import ferme le geste : rien ne part d'après la liste de l'appelant. */
	public function testShownLinesCompared(): void {

		$this->eachAccountingType(function(string $label) {

			$eImport = $this->import([$this->sale('S1', '20260610', $this->amount(40))], NULL);

			$cOperation = ImportLib::getOperations($eImport);

			$cOperationShorter = clone $cOperation;
			$cOperationShorter->offsetUnset($cOperation->first()['id']);

			$fw = new \FailWatch();

			$this->assertEquals(0, ImportLib::withdraw(ImportLib::getById($eImport['id']), $cOperationShorter), $label.' : une ligne de moins');
			$this->assertTrue($fw->has('Import::withdraw.refused'), $label.' : refusé');
			$this->assertEquals(2, \journal\Operation::model()->whereImport($eImport)->count(), $label.' : les lignes restent');

		});

	}

	/**
	 * Une écriture saisie après l'import et validée par le verrouillage jusqu'à une date prend le numéro qui suit ceux
	 * de l'import (`OperationLib::getLastValidationNumber()`) : le retrait laisserait un trou dans la suite des
	 * numéros de l'exercice (LPF, art. A. 47 A-1 ; BOI-CF-IOR-60-40-20 § 40).
	 */
	public function testNumberedAfterLockUntilDate(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = $this->financialYearByYear('2026');

			$eImport = $this->import([$this->sale('NA', '20260310', $this->amount(50))], NULL);

			$eOperation = $this->createOperation([]);

			$this->assertEquals(1, \journal\OperationLib::lockUntilDate($eFinancialYear, $eFinancialYear['endDate'], NULL), $label.' : une écriture validée');
			$this->assertTrue($this->getNumber($eOperation) > max($this->getImportNumbers($eImport)), $label.' : son numéro suit ceux de l\'import');

			$this->assertWithdrawRefused($eImport, ['numberedAfter' => 1], $label);

		});

	}

	/** Une déclaration de TVA qui ne prend aucune ligne de l'import valide une écriture après lui : même trou. */
	public function testNumberedAfterVatDeclaration(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = $this->financialYearByYear('2026');

			$eImport = $this->import([$this->sale('NV', '20260310', $this->amount(51))], NULL);

			$eDeclaration = new \vat\Declaration(['id' => 1, 'to' => '2026-06-30']);

			$eOperation = $this->createOperation(['vatDeclaration' => $eDeclaration]);

			$this->assertEquals(1, \journal\OperationLib::lockByVatDeclaration($eFinancialYear, $eDeclaration), $label.' : une écriture validée');
			$this->assertEquals(0, \journal\Operation::model()->whereImport($eImport)->whereVatDeclaration('!=', NULL)->count(), $label.' : la déclaration ne prend aucune ligne de l\'import');
			$this->assertTrue($this->getNumber($eOperation) > max($this->getImportNumbers($eImport)), $label.' : son numéro suit ceux de l\'import');

			$this->assertWithdrawRefused($eImport, ['numberedAfter' => 1], $label);

		});

	}

	/**
	 * Des écritures validées par OTF avant l'import, l'import numéroté à leur suite parce que son numéro les
	 * rencontre (`ImportLib::renumber()`), d'autres validées après : le retrait laisserait un trou au milieu.
	 */
	public function testNumberedAfterGapInMiddle(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = $this->financialYearByYear('2026');

			$this->createOperation(['date' => '2026-02-01']);
			\journal\OperationLib::lockUntilDate($eFinancialYear, $eFinancialYear['endDate'], NULL);

			$numberBefore = max($this->getNumbers());

			$eImport = $this->import([$this->sale('NM', '20260310', $this->amount(52), (string)$numberBefore)], NULL);

			$this->assertEquals([$numberBefore + 1], array_values(array_unique($this->getImportNumbers($eImport))), $label.' : l\'import est numéroté à la suite');

			$eOperationAfter = $this->createOperation([]);
			\journal\OperationLib::lockUntilDate($eFinancialYear, $eFinancialYear['endDate'], NULL);

			$this->assertEquals($numberBefore + 2, $this->getNumber($eOperationAfter), $label.' : une écriture validée après lui');

			$this->assertWithdrawRefused($eImport, ['numberedAfter' => 1], $label);

		});

	}

	/**
	 * Des écritures validées par OTF avant l'import, l'import numéroté à leur suite, rien après : le retrait laisse
	 * la suite des numéros telle qu'elle était avant l'import, et reste ouvert.
	 */
	public function testNumberedBeforeKeepsWithdraw(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = $this->financialYearByYear('2026');

			$this->createOperation(['date' => '2026-02-01']);
			\journal\OperationLib::lockUntilDate($eFinancialYear, $eFinancialYear['endDate'], NULL);

			$numbersBefore = $this->getNumbers();
			$numberBefore = max($numbersBefore);

			$eImport = $this->import([$this->sale('NO', '20260310', $this->amount(53), (string)$numberBefore)], NULL);

			$this->assertEquals([$numberBefore + 1], array_values(array_unique($this->getImportNumbers($eImport))), $label.' : l\'import est numéroté à la suite');

			$cOperation = ImportLib::getOperations($eImport);

			$this->assertEquals([], ImportLib::getWithdrawal($eImport, FinancialYearLib::getById($eFinancialYear['id']))['refusals'], $label.' : rien ne ferme le retrait');
			$this->assertEquals(2, ImportLib::withdraw(ImportLib::getById($eImport['id']), $cOperation), $label.' : retiré');

			$this->assertEquals($numbersBefore, $this->getNumbers(), $label.' : la suite des numéros est celle d\'avant l\'import');
			$this->assertEquals(range(1, $numberBefore), $this->getSequence(), $label.' : sans trou');

		});

	}

	/**
	 * Une ligne de l'import arrivée sans numéro, puis numérotée par OTF : le retrait supprimerait un enregistrement
	 * que OTF a validé (PCG, art. 1031-3). Une ValidDate du fichier antérieure au dépôt ne ferme rien ; postérieure,
	 * elle ne se distingue pas d'une numérotation de OTF à minuit, et le doute ferme le retrait.
	 */
	public function testNumberedSince(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = $this->financialYearByYear('2026');

			// Arrivée sans numéro, numérotée par le verrouillage
			$eImport = $this->import([$this->sale('NS', '20260310', $this->amount(54), '')], NULL);

			$this->assertEquals([], $this->getImportNumbers($eImport), $label.' : la ligne arrive sans numéro');

			\journal\OperationLib::lockUntilDate($eFinancialYear, '2026-03-10', NULL);

			$this->assertEquals(2, count($this->getImportNumbers($eImport)), $label.' : ses deux lignes portent un numéro de OTF');

			$this->assertWithdrawRefused($eImport, ['numberedSince' => 1], $label);

			// Arrivée numérotée, avec la ValidDate du fichier, la veille du dépôt : l'import l'écrit à minuit
			// Le plus grand numéro de l'exercice, repris par le fichier, le fait numéroter à la suite
			$eImportPast = $this->import([$this->sale('NP', '20260311', $this->amount(55), (string)max($this->getNumbers()))], NULL);

			// Par le modèle : la ValidDate que l'import écrit, sans un fichier de plus qui la porte
			\journal\Operation::model()->whereImport($eImportPast)->update(['validatedAt' => $this->getMidnightAfter($eImportPast, -1)]);

			$this->assertEquals([], ImportLib::getWithdrawal($eImportPast, FinancialYearLib::getById($eFinancialYear['id']))['refusals'], $label.' : une ValidDate antérieure au dépôt ne ferme rien');
			$this->assertEquals(2, ImportLib::withdraw(ImportLib::getById($eImportPast['id']), ImportLib::getOperations($eImportPast)), $label.' : retiré');

			// Arrivée numérotée, avec une ValidDate postérieure au dépôt : le doute ferme
			$eImportFuture = $this->import([$this->sale('NF', '20260312', $this->amount(56), (string)max($this->getNumbers()))], NULL);

			\journal\Operation::model()->whereImport($eImportFuture)->update(['validatedAt' => $this->getMidnightAfter($eImportFuture, 1)]);

			$this->assertWithdrawRefused($eImportFuture, ['numberedSince' => 1], $label);

		});

	}

	/**
	 * Deux imports terminés dans l'exercice, le second numéroté au-dessus du premier : retirer le premier laisserait
	 * un trou sous le second, retirer le dernier laisse une suite continue.
	 */
	public function testNumberedAfterTwoImports(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = $this->financialYearByYear('2026');

			$eImportFirst = $this->import([$this->sale('T1', '20260310', $this->amount(57))], NULL);

			$numbersFirst = $this->getImportNumbers($eImportFirst);

			// Le numéro du premier, repris par le second, le fait numéroter à la suite de l'exercice
			$eImportLast = $this->import([$this->sale('T2', '20260410', $this->amount(58), (string)max($numbersFirst))], NULL);

			$numbersLast = $this->getImportNumbers($eImportLast);

			$this->assertTrue(min($numbersLast) > max($numbersFirst), $label.' : le second import est numéroté au-dessus du premier');

			$this->assertWithdrawRefused($eImportFirst, ['numberedAfter' => 1], $label);

			$numbers = $this->getNumbers();

			$this->assertEquals(2, ImportLib::withdraw(ImportLib::getById($eImportLast['id']), ImportLib::getOperations($eImportLast)), $label.' : le dernier est retiré');
			$this->assertEquals(array_diff($numbers, $numbersLast), $this->getNumbers(), $label.' : seuls ses numéros partent');

			$this->assertEquals([], ImportLib::getWithdrawal($eImportFirst, FinancialYearLib::getById($eFinancialYear['id']))['refusals'], $label.' : le premier redevient retirable');

		});

	}

	/**
	 * Un FEC exporté entre la lecture de la page et le retrait ferme le geste : withdraw() relit la trace sous verrou,
	 * et non sur la page.
	 */
	public function testFecExportedAfterPage(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = FinancialYearLib::getById($this->financialYearByYear('2026')['id']);

			$eImport = $this->import([$this->sale('X1', '20260710', $this->amount(62))], NULL);

			$cOperation = ImportLib::getOperations($eImport);

			$this->assertEquals([], ImportLib::getWithdrawal($eImport, $eFinancialYear)['refusals'], $label.' : la page offre le retrait');

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_FEC_GENERATION, $eFinancialYear);

			$fw = new \FailWatch();

			$this->assertEquals(0, ImportLib::withdraw(ImportLib::getById($eImport['id']), $cOperation), $label.' : rien n\'est retiré');
			$this->assertTrue($fw->has('Import::withdraw.refused'), $label.' : refusé');
			$this->assertEquals($cOperation->count(), \journal\Operation::model()->whereImport($eImport)->count(), $label.' : les lignes restent');
			$this->assertEquals(Import::DONE, ImportLib::getById($eImport['id'])['status'], $label.' : l\'import reste terminé');

			$this->deleteFecExports();

			// Le cas suivant part d'un import qu'il retire : celui-ci, gardé, ne le gêne pas
			Import::model()->update($eImport, ['status' => Import::CANCELLED]);

		});

	}

	/**
	 * Une archive créée entre la lecture de la page et le retrait ferme le geste : withdraw() relit les archives sous
	 * verrou, et non sur la page. Deux archives de l'exercice comptent deux.
	 */
	public function testArchivedAfterPage(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = FinancialYearLib::getById($this->financialYearByYear('2026')['id']);

			$eImport = $this->import([$this->sale('A1', '20260711', $this->amount(63))], NULL);

			$cOperation = ImportLib::getOperations($eImport);

			$this->assertEquals([], ImportLib::getWithdrawal($eImport, $eFinancialYear)['refusals'], $label.' : la page offre le retrait');

			$this->createArchive($eFinancialYear, [ArchiveSetting::FEC, ArchiveSetting::JOURNAL]);

			$fw = new \FailWatch();

			$this->assertEquals(0, ImportLib::withdraw(ImportLib::getById($eImport['id']), $cOperation), $label.' : rien n\'est retiré');
			$this->assertTrue($fw->has('Import::withdraw.refused'), $label.' : refusé');
			$this->assertEquals($cOperation->count(), \journal\Operation::model()->whereImport($eImport)->count(), $label.' : les lignes restent');
			$this->assertEquals(Import::DONE, ImportLib::getById($eImport['id'])['status'], $label.' : l\'import reste terminé');

			$this->createArchive($eFinancialYear, [ArchiveSetting::BALANCE]);

			$this->assertEquals(['archived' => 2], ImportLib::getWithdrawal(ImportLib::getById($eImport['id']), $eFinancialYear)['refusals'], $label.' : une raison par archive');

			$this->deleteArchives();

			// Le cas suivant part d'un import qu'il retire : celui-ci, gardé, ne le gêne pas
			Import::model()->update($eImport, ['status' => Import::CANCELLED]);

		});

	}

	/**
	 * Dans l'ordre du produit, sur une connexion : une archive créée avant le retrait garde les lignes de l'import et
	 * ferme le retrait, une archive créée après lui ne les lit plus. L'attente de l'une sur l'autre ne se voit qu'à
	 * deux connexions, sur le verrou de l'exercice que prennent `ArchiveLib::create()` et withdraw().
	 */
	public function testArchiveAroundWithdraw(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = FinancialYearLib::getById($this->financialYearByYear('2026')['id']);

			$eImport = $this->import([$this->sale('B1', '20260712', $this->amount(64))], NULL);

			$cOperation = ImportLib::getOperations($eImport);

			$this->createArchive($eFinancialYear, [ArchiveSetting::FEC]);

			$this->assertTrue(str_contains($this->getArchivedFec(), 'zzWithdrawAi vente B1'), $label.' : l\'archive d\'avant garde les lignes de l\'import');

			$fw = new \FailWatch();

			$this->assertEquals(0, ImportLib::withdraw(ImportLib::getById($eImport['id']), $cOperation), $label.' : l\'archive d\'avant ferme le retrait');
			$this->assertTrue($fw->has('Import::withdraw.refused'), $label.' : refusé');

			$this->deleteArchives();

			$this->assertEquals($cOperation->count(), ImportLib::withdraw(ImportLib::getById($eImport['id']), $cOperation), $label.' : sans archive, le retrait passe');

			$this->createArchive($eFinancialYear, [ArchiveSetting::FEC]);

			$this->assertFalse(str_contains($this->getArchivedFec(), 'zzWithdrawAi vente B1'), $label.' : l\'archive d\'après ne lit plus les lignes retirées');

			$this->deleteArchives();

		});

	}

	/**
	 * L'export CSV du FEC (`fec:downloadCsv`) ne laisse pas de trace et ne ferme pas le retrait : il sépare ses zones
	 * par une virgule, n'a pas la forme du fichier que l'administration reçoit et sert de vue de tableur (décidé le
	 * 2026-12-01). Le fichier à plat (`fec:download`) laisse la sienne et ferme le retrait. Les deux pages sont
	 * exécutées pour de vrai (\Page::execute), sous un administrateur de la structure.
	 */
	public function testCsvExportKeepsWithdraw(): void {

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		try {

			$this->eachAccountingType(function(string $label) {

				$eFinancialYear = FinancialYearLib::getById($this->financialYearByYear('2026')['id']);

				$eImport = $this->import([$this->sale('V1', '20260712', $this->amount(64))], NULL);

				$this->assertEquals('CsvAction', $this->runExport('downloadCsv', $eFinancialYear), $label.' : l\'export CSV est rendu');
				$this->assertEquals(0, $this->countFecExports(), $label.' : l\'export CSV ne laisse aucune trace');
				$this->assertEquals([], ImportLib::getWithdrawal(ImportLib::getById($eImport['id']), $eFinancialYear)['refusals'], $label.' : après l\'export CSV, la page offre le retrait');

				$this->assertEquals('DataAction', $this->runExport('download', $eFinancialYear), $label.' : le fichier à plat est rendu');
				$this->assertEquals(1, $this->countFecExports(), $label.' : le fichier à plat laisse sa trace');
				$this->assertEquals(['fecExported' => 1], ImportLib::getWithdrawal(ImportLib::getById($eImport['id']), $eFinancialYear)['refusals'], $label.' : après le fichier à plat, le retrait est fermé');

				$this->deleteFecExports();

				Import::model()->update($eImport, ['status' => Import::CANCELLED]);

			});

		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	/** La classe de l'action que lève l'export du FEC de l'exercice, ou le message de ce qui l'a interrompu. */
	private function runExport(string $name, FinancialYear $eFinancialYear): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST] = [['structure' => (string)self::STRUCTURE, 'id' => (string)$eFinancialYear['id']], []];
		$_REQUEST = $_GET;

		try {
			\Page::execute([['financialYear/fec', $name, [], NULL]], new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	private function countFecExports(): int {

		return \securing\Log::model()
			->whereEvent(\securing\LogSetting::EVENT_FINANCIAL_YEAR_FEC_GENERATION)
			->count();

	}

	/**
	 * La page retire le dernier import terminé et dit combien d'autres restent à l'exercice : l'écran nomme le fichier
	 * sous le bouton dès qu'il en reste un autre (`ImportUi::getFinishWithdraw()`). Une fois le dernier retiré, le
	 * précédent devient celui que la page retire, seul à l'exercice.
	 */
	public function testFinishNamesLastImport(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = FinancialYearLib::getById($this->financialYearByYear('2026')['id']);

			// La page n'offre le geste qu'à qui gère la comptabilité, un rôle que le décor ne donne pas au compte du test
			$eStructure = new class($this->eStructure->getArrayCopy()) extends \structure\Structure {

				public function canManageAccounting(): bool {
					return TRUE;
				}

			};

			$eImportFirst = $this->import([$this->sale('L1', '20260810', $this->amount(63))], NULL);

			$finish = ImportLib::getFinish($eStructure, $eFinancialYear);

			$this->assertEquals([$eImportFirst['id'], 0], [$finish['eImport']['id'], $finish['withdrawal']['importsOther']], $label.' : un seul import, aucun autre');

			$eImportLast = $this->import([$this->sale('L2', '20260910', $this->amount(64))], NULL);

			$finish = ImportLib::getFinish($eStructure, $eFinancialYear);

			$this->assertEquals([$eImportLast['id'], 1], [$finish['eImport']['id'], $finish['withdrawal']['importsOther']], $label.' : deux imports, le bouton retire le dernier');

			$this->assertEquals(2, ImportLib::withdraw(ImportLib::getById($eImportLast['id']), ImportLib::getOperations($eImportLast)), $label.' : le dernier est retiré');

			$finish = ImportLib::getFinish($eStructure, $eFinancialYear);

			$this->assertEquals([$eImportFirst['id'], 0], [$finish['eImport']['id'], $finish['withdrawal']['importsOther']], $label.' : le premier redevient seul');

			Import::model()->update($eImportFirst, ['status' => Import::CANCELLED]);

		});

	}

	/**
	 * Le livre des recettes n'a pas de retrait : la page ne montre rien, et un retrait demandé malgré elle, depuis un
	 * exercice affiché en comptabilité, ne retire rien.
	 */
	public function testCashReceiptsRefused(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			if($accountingMode !== FinancialYear::CASH_RECEIPTS) {
				return;
			}

			$label = $this->setRegime($accountingMode, $hasVat, FinancialYear::CASH);

			$eImport = $this->import([$this->sale('C1', '20260310', $this->amount(59))], NULL);

			$cOperation = ImportLib::getOperations($eImport);

			$this->assertEquals([], ImportLib::getWithdrawal($eImport, FinancialYearLib::getById($this->financialYearByYear('2026')['id'])), $label.' : la page ne montre rien');

			$fw = new \FailWatch();

			$this->assertEquals(0, ImportLib::withdraw(ImportLib::getById($eImport['id']), $cOperation), $label.' : rien n\'est retiré');
			$this->assertTrue($fw->has('Import::withdraw.refused'), $label.' : refusé');
			$this->assertEquals($cOperation->count(), \journal\Operation::model()->whereImport($eImport)->count(), $label.' : les lignes restent');
			$this->assertEquals(Import::DONE, ImportLib::getById($eImport['id'])['status'], $label.' : l\'import reste terminé');

		});

	}

	/**
	 * La page nomme la raison avec son nombre, le retrait demandé malgré elle ne retire rien, et aucun numéro de
	 * l'exercice ne change.
	 */
	private function assertWithdrawRefused(Import $eImport, array $refusals, string $label): void {

		$cOperation = ImportLib::getOperations($eImport);

		$this->assertEquals($refusals, ImportLib::getWithdrawal($eImport, FinancialYearLib::getById($this->financialYearByYear('2026')['id']))['refusals'], $label.' : la raison nommée avec son nombre');

		$numbers = $this->getNumbers();

		$fw = new \FailWatch();

		$this->assertEquals(0, ImportLib::withdraw(ImportLib::getById($eImport['id']), $cOperation), $label.' : rien n\'est retiré');
		$this->assertTrue($fw->has('Import::withdraw.refused'), $label.' : refusé');
		$this->assertEquals($cOperation->count(), \journal\Operation::model()->whereImport($eImport)->count(), $label.' : les lignes restent');
		$this->assertEquals(Import::DONE, ImportLib::getById($eImport['id'])['status'], $label.' : l\'import reste terminé');
		$this->assertEquals($numbers, $this->getNumbers(), $label.' : les numéros de l\'exercice sont inchangés');

	}

	/** Les numéros de l'exercice 2026, par ligne. */
	private function getNumbers(): array {

		return \journal\Operation::model()
			->select(['id', 'number'])
			->whereFinancialYear($this->financialYearByYear('2026'))
			->whereNumber('!=', NULL)
			->getCollection(NULL, NULL, 'id')
			->makeArray(fn($eOperation) => $eOperation['number'], preserveKeys: TRUE);

	}

	/** Les numéros distincts de l'exercice 2026, dans l'ordre. */
	private function getSequence(): array {

		$numbers = array_values(array_unique($this->getNumbers()));
		sort($numbers);

		return $numbers;

	}

	/** Les numéros des lignes d'un import, par ligne. */
	private function getImportNumbers(Import $eImport): array {

		return \journal\Operation::model()
			->select(['id', 'number'])
			->whereImport($eImport)
			->whereNumber('!=', NULL)
			->getCollection(NULL, NULL, 'id')
			->makeArray(fn($eOperation) => $eOperation['number'], preserveKeys: TRUE);

	}

	private function getNumber(\journal\Operation $eOperation): ?int {

		return \journal\Operation::model()
			->select(['number'])
			->whereId($eOperation['id'])
			->get()['number'];

	}

	/** Minuit, $days jours après la création de l'import : une ValidDate que l'import aurait écrite. */
	private function getMidnightAfter(Import $eImport, int $days): string {

		$createdAt = Import::model()->select(['createdAt'])->whereId($eImport)->get()['createdAt'];

		return date('Y-m-d', strtotime($createdAt.' +'.$days.' day')).' 00:00:00';

	}

	private Import $eImportCase;

	private array $seen = [];

	/** Engagement et trésorerie, avec et sans TVA ; le livre des recettes n'a pas de retrait. */
	private function eachAccountingType(\Closure $scenario): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($scenario) {

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				return;
			}

			foreach([FinancialYear::ACCRUAL, FinancialYear::CASH] as $accountingType) {
				$scenario($this->setRegime($accountingMode, $hasVat, $accountingType));
			}

		});

	}

	/** Pose le régime du tour, comme ImportBankAttachTest. */
	private function setRegime(string $accountingMode, bool $hasVat, string $accountingType): string {

		$this->round++;

		FinancialYear::model()
			->whereId($this->financialYearByYear('2026')['id'])
			->update(['accountingMode' => $accountingMode, 'accountingType' => $accountingType, 'status' => FinancialYear::OPEN, 'closeDate' => NULL]);

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

		FinancialYearLib::deleteCache($this->eStructure);

		\queue\TaskLib::deleteByReference(self::STRUCTURE, ImportLib::ATTACH);

		// Un export ou une archive laissés par la dev sur la structure du décor fermeraient chaque retrait du test
		$this->deleteFecExports();
		$this->deleteArchives();

		return $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA');

	}

	private function amount(int $base): float {
		return round($base * 100 + $this->round + 0.37, 2);
	}

	/**
	 * Une vente encaissée : la ligne 512 au débit, le produit au crédit.
	 *
	 * @param ?string $number l'EcritureNum, vide pour une écriture sans numéro ; par défaut le suivant des fichiers
	 */
	private function sale(string $piece, string $date, float $amount, ?string $number = NULL): array {

		$value = number_format($amount, 2, ',', '');
		$number ??= (string)++$this->entry;

		return [
			'VEN|Ventes|'.$number.'|'.$date.'|51200000|Banque|||'.$piece.'|'.$date.'|zzWithdrawAi encaissement '.$piece.'|'.$value.'|0,00',
			'VEN|Ventes|'.$number.'|'.$date.'|70100000|Ventes|||'.$piece.'|'.$date.'|zzWithdrawAi vente '.$piece.'|0,00|'.$value,
		];

	}

	/**
	 * Écrit un fichier comme la file l'écrit.
	 *
	 * @param ?bool $demande la réponse de l'étape Banque, caisse
	 */
	private function import(array $entries, ?bool $demande): Import {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eImport = new Import([
			'financialYear' => $eFinancialYear,
			'filename' => 'zzWithdrawAi.txt',
			'status' => Import::CREATED,
			'content' => self::HEADER."\n".implode("\n", array_merge(...$entries)),
			'rules' => [],
			'warningOpening' => FALSE,
			'warningResume' => FALSE,
			'createdBy' => new \user\User(['id' => 1]),
		]);

		// Sans ImportLib::create() : le test pose lui-même les règles que le lancement du lot aurait écrites
		Import::model()->insert($eImport);

		$rules = ImportLib::extractRules(\structure\StructureLib::getById(self::STRUCTURE), $eImport, $eFinancialYear);

		if($demande !== NULL) {
			$rules['rapprochement'] = ['demande' => $demande];
		}

		Import::model()->update($eImport, ['rules' => $rules]);

		ImportLib::treatByTask(new \queue\Task([
			'reference' => self::STRUCTURE,
			'action' => ImportLib::TREAT,
			'element' => $eImport['id'],
			'payload' => [],
		]));

		$this->assertEquals(Import::DONE, ImportLib::getById($eImport['id'])['status'], 'le fichier est écrit');

		return $eImport;

	}

	/** Une ligne saisie dans OTF, hors de tout import, par le modèle. */
	private function createOperation(array $values): \journal\Operation {

		$eFinancialYear = $values['financialYear'] ?? $this->financialYearByYear('2026');

		$eOperation = new \journal\Operation($values + [
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'financialYear' => $eFinancialYear,
			'accountLabel' => '41100000',
			'date' => '2026-05-20',
			'description' => 'zzWithdrawAi saisie',
			'amount' => 10.0,
			'type' => \journal\Operation::DEBIT,
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		return $eOperation;

	}

	private function createWallet(\structure\Structure $eStructure, string $hash): void {

		$eWallet = new \payment\Wallet([
			'customer' => new \selling\Customer(['id' => 1]),
			'structure' => $eStructure,
			'balance' => 10.0,
			'amount' => 10.0,
			'source' => \payment\Wallet::IN_MANUAL,
			'accountingHash' => $hash,
		]);

		\payment\Wallet::model()->insert($eWallet);

	}

	/**
	 * Une déclaration de TVA de l'exercice 2026 encore à déposer, comme pendant un envoi sans réponse. Sans `build()` :
	 * seul son état compte ici, et la page qui la crée demanderait le formulaire entier.
	 */
	private function createDeclarationSent(): \vat\Declaration {

		// Une par période : le tour suivant retrouve celle d'un tour d'avant, restée dans la transaction
		$eDeclaration = \vat\Declaration::model()
			->select('id')
			->whereFrom('2026-04-01')
			->whereTo('2026-06-30')
			->whereStatus(\vat\Declaration::DRAFT)
			->get();

		if($eDeclaration->notEmpty()) {
			return $eDeclaration;
		}

		$eUser = new \user\User(['id' => 1]);

		$eDeclaration = new \vat\Declaration([
			'from' => '2026-04-01',
			'to' => '2026-06-30',
			'limit' => '2026-08-04',
			'status' => \vat\Declaration::DRAFT,
			'cerfa' => \vat\Declaration::CA3,
			'expertMode' => FALSE,
			'financialYear' => $this->financialYearByYear('2026'),
			'createdBy' => $eUser,
			'updatedBy' => $eUser,
		]);

		\vat\Declaration::model()->insert($eDeclaration);

		return $eDeclaration;

	}

	/**
	 * Les traces d'export du FEC, par le modèle : le journal de sécurité n'a pas de suppression hors de sa purge, et
	 * une trace laissée par un cas fermerait le retrait de tous ceux qui le suivent dans la transaction.
	 */
	private function deleteFecExports(): void {

		\securing\Log::model()
			->whereEvent(\securing\LogSetting::EVENT_FINANCIAL_YEAR_FEC_GENERATION)
			->delete();

	}

	/**
	 * Une archive de l'exercice par le chemin du produit, qui génère ses documents et garde leur contenu, sous un
	 * administrateur de la structure : l'archive porte son auteur.
	 */
	private function createArchive(FinancialYear $eFinancialYear, array $documents): void {

		$eFinancialYear = FinancialYearLib::getById($eFinancialYear['id']);

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		try {
			ArchiveLib::create(new Archive([
				'financialYear' => $eFinancialYear,
				'from' => $eFinancialYear['startDate'],
				'to' => $eFinancialYear['endDate'],
				'documents' => $documents,
			]));
		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	/** Le FEC de la seule archive de l'exercice, tel que son document l'a gardé. */
	private function getArchivedFec(): string {

		return ArchiveDocument::model()
			->select(['csv'])
			->whereType(ArchiveSetting::FEC)
			->get()['csv'];

	}

	/**
	 * Les archives, par le modèle : aucune page ne supprime une archive, et une archive laissée par un cas fermerait le
	 * retrait de tous ceux qui le suivent dans la transaction.
	 */
	private function deleteArchives(): void {

		ArchiveDocument::model()->whereId('>', 0)->delete();
		Archive::model()->whereId('>', 0)->delete();

	}

	/** Une lettre par tour : les lignes d'un tour d'avant restent dans la transaction du test. */
	private function getLettering(): string {
		return 'ZZW'.$this->round;
	}

	private function getTask(): \queue\Task {

		$cTask = \queue\TaskLib::getByElements(self::STRUCTURE, ImportLib::ATTACH, [$this->financialYearByYear('2026')['id']]);

		return $cTask->first();

	}

	private function getStack(): int {
		return array_sum(array_column(\ModuleModel::getTransactionStates(), 'stack'));
	}

	private function getCashflowStatus(\bank\Cashflow $eCashflow): string {

		return \bank\Cashflow::model()
			->select(['status'])
			->whereId($eCashflow['id'])
			->get()['status'];

	}

}
?>
