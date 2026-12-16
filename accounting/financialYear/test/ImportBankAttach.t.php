<?php
namespace financialYear;

/**
 * Le rapprochement qu'un import FEC demande à l'étape Banque, caisse : la tâche que writeImport() pousse
 * une fois par exercice, et ce que son consommateur (ImportLib::attachByTask()) écrit, servi dans le même
 * processus que l'import, comme la file le sert.
 *
 * Les fichiers sont écrits dans l'exercice 2026 de la structure de référence, dans la transaction du
 * test, en comptabilité à l'engagement comme en trésorerie, avec et sans TVA. Chaque tour prend ses
 * montants à part, pour ne pas apparier ce qu'un tour précédent a laissé en attente. Libellés préfixés
 * `zzBankAttachAi`.
 *
 * Lancement : dev/test package=financialYear file=ImportBankAttach
 */
class ImportBankAttachTest extends \bank\BankFixtureTest {

	const HEADER = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit";

	/** L'en-tête à dix-huit colonnes, qui porte la date de validation de chaque ligne. */
	const HEADER_VALIDATED = self::HEADER."|EcritureLet|DateLet|ValidDate|Montantdevise|Idevise";

	/** Le tour, qui décale les montants. */
	private int $round = 0;

	/** Le numéro de la dernière écriture des fichiers : sans numéro, deux ventes du même jour feraient une écriture. */
	private int $entry = 0;

	/** « oui » rapproche, et la réponse garde ce qui a été rapproché. */
	public function testYesAttaches(): void {

		$this->eachAccountingType(function(string $label) {

			$amount = $this->amount(10);

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi virement', '2026-03-11');

			$eImport = $this->import([$this->sale('V1', '20260310', $amount)], TRUE);

			$eTask = $this->getTask();

			$this->assertTrue($eTask->notEmpty(), $label.' : une tâche');
			$this->assertEquals(['import' => $eImport['id']], $eTask['payload'], $label.' : la tâche porte l\'import qui l\'a poussée');

			$stack = $this->getStack();

			ImportLib::attachByTask($eTask);

			$this->assertEquals($stack, $this->getStack(), $label.' : la tâche rend la main sans transaction ouverte');
			$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflowStatus($eCashflow), $label.' : l\'opération est attribuée');
			$this->assertEquals([$eCashflow['id']], $this->getLinkedCashflows($eImport), $label.' : la ligne 512 du fichier lui est liée');
			$this->assertEquals(['demande' => TRUE, 'egalites' => 0, 'rapprochees' => 1], $this->getResult($eImport), $label.' : la réponse et son résultat');

		});

	}

	/** « non » et un fichier sans la réponse ne poussent rien. */
	public function testNoPushesNothing(): void {

		$this->eachAccountingType(function(string $label) {

			$amount = $this->amount(11);

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi virement', '2026-03-11');

			$this->import([$this->sale('V1', '20260310', $amount)], FALSE);
			$this->assertTrue($this->getTask()->empty(), $label.' : « non »');

			$this->import([$this->sale('V2', '20260310', $amount)], NULL);
			$this->assertTrue($this->getTask()->empty(), $label.' : un import d\'avant l\'étape');

			$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflow), $label.' : l\'opération reste en attente');

		});

	}

	/** La réponse se relit dans l'import : une tâche poussée par un import qui a répondu « non » ne fait rien. */
	public function testTaskReadsItsImport(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, TRUE, FinancialYear::CASH);

		$amount = $this->amount(12);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi virement', '2026-03-11');

		$eImport = $this->import([$this->sale('V1', '20260310', $amount)], FALSE);

		ImportLib::attachByTask($this->createTask($eImport));

		$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflow));

	}

	/** Deux fichiers du même exercice : une tâche, poussée par le dernier écrit. */
	public function testTwoFilesOneTask(): void {

		$this->setRegime(FinancialYear::ACCOUNTING, TRUE, FinancialYear::CASH);

		$amount1 = $this->amount(13);
		$amount2 = $this->amount(14);

		$eCashflow1 = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount1, 'zzBankAttachAi virement 1', '2026-03-11');
		$eCashflow2 = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount2, 'zzBankAttachAi virement 2', '2026-04-11');

		$eImport1 = $this->insertImport([$this->sale('V1', '20260310', $amount1)], TRUE, 'zzBankAttachAi-1.txt');
		$eImport2 = $this->insertImport([$this->sale('V2', '20260410', $amount2)], TRUE, 'zzBankAttachAi-2.txt');

		$this->treat($eImport1);
		$this->assertTrue($this->getTask()->empty(), 'le premier fichier écrit attend le second');

		$this->treat($eImport2);

		$cTask = \queue\TaskLib::getByElements(self::STRUCTURE, ImportLib::ATTACH, [$this->financialYearByYear('2026')['id']]);

		$this->assertEquals(1, $cTask->count(), 'une tâche pour l\'exercice');

		ImportLib::attachByTask($cTask->first());

		$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflowStatus($eCashflow1), 'les lignes du premier fichier');
		$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflowStatus($eCashflow2), 'les lignes du second');

	}

	/**
	 * Une paire jumelle, deux opérations et deux écritures du même montant au même écart, reste entière en
	 * attente ; l'appariement d'à côté se fait.
	 */
	public function testTwinsLeftWaiting(): void {

		// Les égalités se comptent sur l'exercice : les paires des tours d'avant y restent en attente
		$twins = 0;

		$this->eachAccountingType(function(string $label) use(&$twins) {

			$twins++;

			$amountTwin = $this->amount(15);
			$amount = $this->amount(16);

			$eCashflowTwin1 = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amountTwin, 'zzBankAttachAi jumelle 1', '2026-05-10');
			$eCashflowTwin2 = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amountTwin, 'zzBankAttachAi jumelle 2', '2026-05-12');
			$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi seule', '2026-05-11');

			$eImport = $this->import([
				$this->sale('J1', '20260511', $amountTwin),
				$this->sale('J2', '20260511', $amountTwin),
				$this->sale('S1', '20260511', $amount),
			], TRUE);

			ImportLib::attachByTask($this->getTask());

			$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflowTwin1), $label.' : première jumelle');
			$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflowTwin2), $label.' : seconde jumelle');
			$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflowStatus($eCashflow), $label.' : l\'opération seule');
			$this->assertEquals(['demande' => TRUE, 'egalites' => 2 * $twins, 'rapprochees' => 1], $this->getResult($eImport), $label.' : chaque paire de l\'exercice compte ses deux opérations');

		});

	}

	/**
	 * Une opération et deux écritures du même montant à un jour d'elle, l'une avant, l'autre après, que
	 * rien d'autre ne prend : l'écart ne choisit pas, l'opération reste en attente.
	 */
	public function testFreeLineTie(): void {

		// Les égalités se comptent sur l'exercice : les opérations des tours d'avant y restent en attente
		$ties = 0;

		$this->eachAccountingType(function(string $label) use(&$ties) {

			$ties++;

			$amount = $this->amount(17);

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi deux lignes', '2026-06-11');

			$eImport = $this->import([
				$this->sale('L1', '20260610', $amount),
				$this->sale('L2', '20260612', $amount),
			], TRUE);

			ImportLib::attachByTask($this->getTask());

			$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflow), $label.' : l\'opération');
			$this->assertEquals(['demande' => TRUE, 'egalites' => $ties, 'rapprochees' => 0], $this->getResult($eImport), $label.' : chaque opération de l\'exercice compte une fois');

			// La page « Finir la reprise » désigne les opérations à égalité, pour mener à elles
			$tiesFinish = ImportLib::getFinish($this->eStructure, $this->financialYearByYear('2026'))['bank']['ties'];
			$this->assertEquals($ties, count($tiesFinish), $label.' : la page compte les mêmes égalités');
			$this->assertTrue(in_array($eCashflow['id'], $tiesFinish, TRUE), $label.' : la page désigne l\'opération à égalité');

		});

	}

	/**
	 * Une chaîne : deux écritures du même montant, le 10 et le 12, et trois opérations, le 9, le 11 et le 13,
	 * chacune à un jour d'une écriture. Les deux appariements possibles rapprochent deux couples à un jour,
	 * seul l'ordre des ids choisit : les trois opérations restent en attente.
	 */
	public function testChainTie(): void {

		$ties = 0;

		$this->eachAccountingType(function(string $label) use(&$ties) {

			$ties += 2;

			$amount = $this->amount(20);

			$cashflows = [
				$this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi chaîne 9', '2026-09-09'),
				$this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi chaîne 11', '2026-09-11'),
				$this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi chaîne 13', '2026-09-13'),
			];

			$eImport = $this->import([
				$this->sale('K1', '20260910', $amount),
				$this->sale('K2', '20260912', $amount),
			], TRUE);

			ImportLib::attachByTask($this->getTask());

			foreach($cashflows as $position => $eCashflow) {
				$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflow), $label.' : opération '.($position + 1).' de la chaîne');
			}

			// Les deux couples retenus comptent, l'opération restée sans écriture non
			$this->assertEquals(['demande' => TRUE, 'egalites' => $ties, 'rapprochees' => 0], $this->getResult($eImport), $label.' : les deux couples de la chaîne');

		});

	}

	/**
	 * Le témoin : une opération le 10 prend l'écriture du 10 à zéro jour, l'autre opération, le 11, prend
	 * celle du 13. Sans le premier couple, la seconde opération prendrait l'écriture du 10 à un jour et la
	 * première celle du 13 à trois : l'appariement retenu est plus court, les deux couples se rapprochent.
	 */
	public function testShorterMatchingSure(): void {

		$this->eachAccountingType(function(string $label) {

			$amount = $this->amount(21);

			$eCashflowFirst = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi témoin 10', '2026-09-10');
			$eCashflowSecond = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi témoin 11', '2026-09-11');

			$eImport = $this->import([
				$this->sale('W1', '20260910', $amount),
				$this->sale('W2', '20260913', $amount),
			], TRUE);

			ImportLib::attachByTask($this->getTask());

			$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflowStatus($eCashflowFirst), $label.' : l\'opération du 10');
			$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflowStatus($eCashflowSecond), $label.' : celle du 11');
			$this->assertEquals(['demande' => TRUE, 'egalites' => 0, 'rapprochees' => 2], $this->getResult($eImport), $label.' : aucune égalité');

		});

	}

	/**
	 * Le second témoin : deux opérations, le 9 et le 11, à un jour de l'écriture du 10 ; celle du 11 est aussi
	 * à trois jours de l'écriture du 14, celle du 9 à cinq. L'autre appariement rapproche autant de couples,
	 * mais son second écart est plus long : les deux couples se rapprochent.
	 */
	public function testEqualFirstGapSure(): void {

		$this->eachAccountingType(function(string $label) {

			$amount = $this->amount(23);

			$eCashflowFirst = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi témoin 9', '2026-07-09');
			$eCashflowSecond = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi témoin 11', '2026-07-11');

			$eImport = $this->import([
				$this->sale('T1', '20260710', $amount),
				$this->sale('T2', '20260714', $amount),
			], TRUE);

			ImportLib::attachByTask($this->getTask());

			$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflowStatus($eCashflowFirst), $label.' : l\'opération du 9');
			$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflowStatus($eCashflowSecond), $label.' : celle du 11');
			$this->assertEquals(['demande' => TRUE, 'egalites' => 0, 'rapprochees' => 2], $this->getResult($eImport), $label.' : aucune égalité');

		});

	}

	/**
	 * Quatre opérations, le 1, le 1, le 11 et le 9, et cinq écritures, le 14, le 10, le 6, le 6 et le 3. La
	 * passe gloutonne donne l'écriture du 10 à l'opération du 11 ; l'opération du 9 la prendrait aussi bien,
	 * en laissant celle du 14 à l'opération du 11, aux mêmes écarts. Le couple est au milieu de cet autre
	 * appariement, et les quatre opérations restent en attente.
	 */
	public function testMiddleCoupleTie(): void {

		$ties = 0;

		$this->eachAccountingType(function(string $label) use(&$ties) {

			$ties += 4;

			$amount = $this->amount(24);

			$cashflows = [];

			foreach(['2026-03-01', '2026-03-01', '2026-03-11', '2026-03-09'] as $date) {
				$cashflows[] = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi milieu '.$date, $date);
			}

			$eImport = $this->import([
				$this->sale('M1', '20260314', $amount),
				$this->sale('M2', '20260310', $amount),
				$this->sale('M3', '20260306', $amount),
				$this->sale('M4', '20260306', $amount),
				$this->sale('M5', '20260303', $amount),
			], TRUE);

			ImportLib::attachByTask($this->getTask());

			foreach($cashflows as $position => $eCashflow) {
				$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflow), $label.' : opération '.($position + 1));
			}

			$this->assertEquals(['demande' => TRUE, 'egalites' => $ties, 'rapprochees' => 0], $this->getResult($eImport), $label.' : les quatre couples');

		});

	}

	/**
	 * Deux opérations, le 10 et le 12, à un jour de l'écriture du 11 ; l'écriture du 8 est à deux jours de la
	 * première et à quatre de la seconde. La passe gloutonne donne l'écriture du 11 à la première opération,
	 * créée avant, et laisse à la seconde celle du 8 : un et quatre jours. L'autre appariement fait mieux, un et
	 * deux jours : les deux couples retenus ne doivent leur choix qu'à l'ordre de la passe, et restent en
	 * attente.
	 */
	public function testDominatedGreedyTie(): void {

		$ties = 0;

		$this->eachAccountingType(function(string $label) use(&$ties) {

			$ties += 2;

			$amount = $this->amount(25);

			$eCashflowFirst = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi dominé 10', '2026-04-10');
			$eCashflowSecond = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi dominé 12', '2026-04-12');

			$eImport = $this->import([
				$this->sale('N1', '20260411', $amount),
				$this->sale('N2', '20260408', $amount),
			], TRUE);

			ImportLib::attachByTask($this->getTask());

			$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflowFirst), $label.' : l\'opération du 10');
			$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflowSecond), $label.' : celle du 12');
			$this->assertEquals(['demande' => TRUE, 'egalites' => $ties, 'rapprochees' => 0], $this->getResult($eImport), $label.' : les deux couples retenus');

		});

	}

	/**
	 * Vingt opérations du même montant, une par semaine, chacune avec son écriture deux jours après : chaque
	 * opération touche aussi l'écriture de la semaine d'avant, à cinq jours. La descente coupe les branches qui
	 * laissent une opération sans écriture, et la chaîne entière se rapproche.
	 */
	public function testWeeklyChainSure(): void {

		$this->eachAccountingType(function(string $label) {

			$amount = $this->amount(28);

			$cashflows = [];
			$entries = [];

			for($week = 0; $week < 20; $week++) {
				$cashflows[] = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi semaine '.($week + 1), date('Y-m-d', strtotime('2026-05-04 +'.(7 * $week).' days')));
				$entries[] = $this->sale('W'.($week + 1), date('Ymd', strtotime('2026-05-06 +'.(7 * $week).' days')), $amount);
			}

			$eImport = $this->import($entries, TRUE);

			ImportLib::attachByTask($this->getTask());

			foreach($cashflows as $position => $eCashflow) {
				$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflowStatus($eCashflow), $label.' : semaine '.($position + 1));
			}

			$this->assertEquals(['demande' => TRUE, 'egalites' => 0, 'rapprochees' => 20], $this->getResult($eImport), $label.' : aucune égalité');

		});

	}

	/**
	 * Neuf opérations et neuf écritures du même montant, une par jour, chaque opération le jour de son
	 * écriture : la descente passe la borne, la composante reste entière en attente et ses couples comptent
	 * parmi les égalités. Énumérée en entier, elle se rapprocherait : aucun autre appariement n'y égale neuf
	 * couples à zéro jour.
	 */
	public function testComponentBeyondBound(): void {

		$ties = 0;

		$this->eachAccountingType(function(string $label) use(&$ties) {

			$ties += 9;

			$amount = $this->amount(27);

			$cashflows = [];
			$entries = [];

			for($position = 1; $position <= 9; $position++) {
				$cashflows[] = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi borne '.$position, '2026-02-1'.$position);
				$entries[] = $this->sale('E'.$position, '2026021'.$position, $amount);
			}

			$eImport = $this->import($entries, TRUE);

			ImportLib::attachByTask($this->getTask());

			foreach($cashflows as $position => $eCashflow) {
				$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflow), $label.' : opération '.($position + 1));
			}

			$this->assertEquals(['demande' => TRUE, 'egalites' => $ties, 'rapprochees' => 0], $this->getResult($eImport), $label.' : les neuf couples retenus');

		});

	}

	/**
	 * Deux opérations du même montant, la veille et le lendemain d'une seule écriture : l'écart ne choisit
	 * pas entre elles, les deux restent en attente.
	 */
	public function testFreeCashflowTie(): void {

		// Les égalités se comptent sur l'exercice : l'écriture des tours d'avant y reste en attente
		$ties = 0;

		$this->eachAccountingType(function(string $label) use(&$ties) {

			$ties++;

			$amount = $this->amount(18);

			$eCashflowBefore = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi veille', '2026-08-10');
			$eCashflowAfter = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi lendemain', '2026-08-12');

			$eImport = $this->import([$this->sale('O1', '20260811', $amount)], TRUE);

			ImportLib::attachByTask($this->getTask());

			$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflowBefore), $label.' : l\'opération de la veille');
			$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflowAfter), $label.' : celle du lendemain');
			$this->assertEquals(['demande' => TRUE, 'egalites' => $ties, 'rapprochees' => 0], $this->getResult($eImport), $label.' : l\'écriture compte une fois');

		});

	}

	/**
	 * Une ligne liée entre l'appariement et son couple est refusée avant toute écriture du couple ; la
	 * tâche rejouée finit, sans la reprendre.
	 */
	public function testAlreadyLinkedRefused(): void {

		$this->setRegime(FinancialYear::ACCOUNTING, TRUE, FinancialYear::CASH);

		$amount = $this->amount(17);
		$amountOther = $this->amount(18);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi virement', '2026-06-11');
		$eCashflowOther = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amountOther, 'zzBankAttachAi autre', '2026-06-12');
		$eCashflowScreen = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amountOther, 'zzBankAttachAi écran', '2026-06-20');

		$eImport = $this->import([
			$this->sale('L1', '20260610', $amount),
			$this->sale('L2', '20260612', $amountOther),
		], TRUE);

		$eFinancialYear = $this->financialYearByYear('2026');

		$matching = \bank\FecAttachLib::match($eFinancialYear);

		$this->assertEquals([$eCashflow['id'], $eCashflowOther['id']], array_keys($matching['matched']), 'deux couples');

		// L'écran lie la seconde ligne à une autre opération pendant que la tâche tourne
		$eOperationOther = $matching['matched'][$eCashflowOther['id']]['eOperation'];
		\bank\CashflowLib::attach($eCashflowScreen, \journal\OperationLib::getOperationsForAttach([$eOperationOther['id']]), new \thirdParty\ThirdParty(), createBankOperation: FALSE);

		$this->assertWriteRefused(fn() => \bank\FecAttachLib::attach($matching), 'une ligne déjà liée');

		$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflowStatus($eCashflow), 'le premier couple est acquis');
		$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflowOther), 'le second n\'a rien écrit');
		$this->assertEquals(1, \journal\OperationCashflow::model()->whereOperation($eOperationOther)->count(), 'la ligne garde son seul lien');

		ImportLib::attachByTask($this->getTask());

		$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflowOther), 'rejouée, la tâche ne reprend pas la ligne prise');
		$this->assertEquals(['demande' => TRUE, 'egalites' => 0, 'rapprochees' => 0], $this->getResult($eImport), 'l\'essai qui aboutit');

	}

	/**
	 * Rien n'est écrit sur une ligne d'un exercice clos : ni sa date de règlement, ni sa date de mise à
	 * jour, ni son groupe. En trésorerie, l'export FEC de l'exercice reste le même. Le rapprochement suit
	 * la clôture que l'import vient de faire, dans le même processus.
	 */
	public function testClosedFinancialYearUntouched(): void {

		$this->eachAccountingType(function(string $label) {

			$this->checkClosed($label, FALSE);

		});

	}

	/**
	 * Une clôture faite à l'écran une fois la file lancée : l'appariement et la liste des exercices ouverts
	 * ont été lus avant elle, et le couple ne réécrit pourtant aucune ligne de l'exercice clos.
	 */
	public function testClosingDuringTask(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = $this->financialYearByYear('2026');

			$amount = $this->amount(22);

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi clôture en cours', '2026-10-11');

			$this->import([$this->sale('D1', '20261010', $amount)], TRUE);

			$matching = \bank\FecAttachLib::match($eFinancialYear);
			$cFinancialYearOpenBefore = FinancialYearLib::getOpenFinancialYears();

			$this->assertTrue(in_array($eFinancialYear['id'], $cFinancialYearOpenBefore->getIds(), TRUE), $label.' : l\'exercice est ouvert à la lecture');

			// Sans ClosingLib : la clôture demanderait ses documents, et le cas n'éprouve que la liste lue d'avant
			FinancialYear::model()
				->whereId($eFinancialYear['id'])
				->update(['status' => FinancialYear::CLOSE]);

			new \ReflectionProperty(FinancialYearLib::class, 'cOpenFinancialYearByStructure')->setValue(NULL, [self::STRUCTURE => $cFinancialYearOpenBefore]);

			$before = $this->getLines($eFinancialYear);

			// Une seconde plus tard : une date de mise à jour écrite par le rapprochement se verrait
			sleep(1);

			\bank\FecAttachLib::attach(['matched' => array_filter($matching['matched'], fn(array $match) => $match['tie'] === FALSE)]);

			$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflowStatus($eCashflow), $label.' : l\'opération est rapprochée');
			$this->assertEquals($before, $this->getLines($eFinancialYear), $label.' : les lignes de l\'exercice clos');

		});

	}

	/** La même chose quand aucun exercice ne reste ouvert. */
	public function testNoOpenFinancialYear(): void {

		$this->eachAccountingType(function(string $label) {

			$this->checkClosed($label, TRUE);

		});

	}

	/**
	 * Le rapprochement ne remplace ni une date de validation ni une date de règlement venues du fichier :
	 * la date de la banque ne s'écrit que sur une ligne qui n'a ni l'une ni l'autre. Une ligne laissée telle
	 * quelle garde sa date de mise à jour et son groupe, et chacune des quatre est liée à son opération.
	 */
	public function testPaymentDateFromFileKept(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = $this->financialYearByYear('2026');

			// ValidDate, DateRglt, et la date de règlement attendue après la tâche
			$cases = [
				'ValidDate et DateRglt' => ['P1', '20261105', '2026-11-03', '2026-11-03'],
				'ValidDate seule' => ['P2', '20261105', NULL, NULL],
				'DateRglt seule' => ['P3', '', '2026-11-03', '2026-11-03'],
				'ni ValidDate ni DateRglt' => ['P4', '', NULL, '2026-11-12'],
			];

			$entries = [];
			$cCashflow = [];
			$position = 0;

			foreach($cases as $case => [$piece, $validDate]) {

				$amount = $this->amount(30 + $position++);

				$cCashflow[$case] = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi règlement '.$piece, '2026-11-12');
				$entries[] = $this->saleValidated($piece, '20261111', $amount, $validDate);

			}

			$eImport = $this->import($entries, TRUE, header: self::HEADER_VALIDATED);

			$lines = [];

			foreach($cases as $case => [$piece, $validDate, $dateRglt]) {

				// Sans OperationLib : l'import ne lit pas DateRglt (ImportLib::extractLineElements() s'arrête à
				// la dix-huitième colonne), le décor pose donc lui-même la date de règlement que la ligne porte
				if($dateRglt !== NULL) {

					\journal\Operation::model()
						->whereImport($eImport)
						->whereDocument($piece)
						->update(['paymentDate' => $dateRglt]);

				}

				$lines[$case] = $this->getBankLine($eImport, $piece);

				$this->assertEquals($validDate !== '', $lines[$case]['validatedAt'] !== NULL, $label.', '.$case.' : la date de validation du fichier');

			}

			$fecBefore = FecLib::generate(FinancialYearLib::getById($eFinancialYear['id']));

			// Une seconde plus tard : une date de mise à jour écrite par le rapprochement se verrait
			sleep(1);

			ImportLib::attachByTask($this->getTask());

			foreach($cases as $case => [$piece, , , $paymentDate]) {

				$after = $this->getBankLine($eImport, $piece);

				$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflowStatus($cCashflow[$case]), $label.', '.$case.' : l\'opération est rapprochée');
				$this->assertTrue(in_array($cCashflow[$case]['id'], $this->getLinkedCashflows($eImport), TRUE), $label.', '.$case.' : la ligne lui est liée');
				$this->assertEquals($paymentDate, $after['paymentDate'], $label.', '.$case.' : la date de règlement');
				$this->assertEquals($lines[$case]['hash'], $after['hash'], $label.', '.$case.' : le groupe');

				if($paymentDate === $lines[$case]['paymentDate']) {
					$this->assertEquals($lines[$case], $after, $label.', '.$case.' : la ligne ne change pas');
				}

			}

			// En trésorerie, seule la DateRglt de la pièce sans aucune date change au FEC, sur ses deux lignes ; à
			// l'engagement, rien
			$fecExpected = $fecBefore;

			if(FinancialYearLib::getById($eFinancialYear['id'])->isCashAccounting()) {

				$columnPiece = array_search('PieceRef', $fecBefore[0], TRUE);
				$columnPayment = array_search('DateRglt', $fecBefore[0], TRUE);

				foreach($fecExpected as $position => $row) {

					if($row[$columnPiece] === 'P4') {
						$fecExpected[$position][$columnPayment] = '20261112';
					}

				}

			}

			$this->assertEquals($fecExpected, FecLib::generate(FinancialYearLib::getById($eFinancialYear['id'])), $label.' : l\'export FEC');

		});

	}

	/**
	 * Un tiers passé par l'appelant suit la même règle que la date : il ne s'écrit pas sur une ligne
	 * validée, et s'écrit sur une ligne qui n'a aucune des deux dates. FecAttachLib n'en passe aucun, le cas
	 * appelle donc le rattachement sans contrepartie directement.
	 */
	public function testThirdPartyFollowsPaymentDate(): void {

		$this->eachAccountingType(function(string $label) {

			$eThirdParty = new \thirdParty\ThirdParty(['name' => 'zzBankAttachAi tiers '.$this->round]);
			\thirdParty\ThirdPartyLib::create($eThirdParty);

			$cases = [
				'ValidDate seule' => ['T1', '20261105', NULL],
				'ni ValidDate ni DateRglt' => ['T2', '', $eThirdParty['id']],
			];

			$position = 0;

			foreach($cases as $case => [$piece, $validDate, $thirdPartyExpected]) {

				$amount = $this->amount(40 + $position++);

				$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi tiers '.$piece, '2026-11-12');
				$eImport = $this->import([$this->saleValidated($piece, '20261111', $amount, $validDate)], FALSE, header: self::HEADER_VALIDATED);

				$before = $this->getBankLine($eImport, $piece);

				$this->assertEquals(NULL, $before['thirdParty'], $label.', '.$case.' : la ligne n\'a pas de tiers');

				\bank\CashflowLib::attach(\bank\CashflowLib::getById($eCashflow['id']), \journal\OperationLib::getOperationsForAttach([$before['id']]), $eThirdParty, createBankOperation: FALSE);

				$after = $this->getBankLine($eImport, $piece);

				$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflowStatus($eCashflow), $label.', '.$case.' : l\'opération est rapprochée');
				$this->assertEquals($thirdPartyExpected, $after['thirdParty'], $label.', '.$case.' : le tiers');

				if($thirdPartyExpected === NULL) {
					$this->assertEquals($before, $after, $label.', '.$case.' : la ligne ne change pas');
				}

			}

		});

	}

	/**
	 * Une clôture faite à l'écran refuse tant que la tâche n'a pas rapproché l'opération en attente. Le test
	 * ne prouve que ce refus : le harnais tient tout dans une transaction et ne joue ni la course entre la
	 * clôture et un couple, ni la refermeture, ni la clôture par un import, que tient le verrou de
	 * l'exercice posé par FecAttachLib::attach(). Le livre des recettes, que closeCashReceipts() clôt sans
	 * lire la banque, est écarté.
	 */
	public function testClosingRefusedWhileTaskPending(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = FinancialYearLib::getById($this->financialYearByYear('2026')['id']);

			if($eFinancialYear->isCashReceipts()) {
				return;
			}

			$amount = $this->amount(45);

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi clôture refusée', '2026-11-12');

			$this->import([$this->sale('R1', '20261111', $amount)], TRUE);

			$this->assertTrue($this->getTask()->notEmpty(), $label.' : la tâche attend');
			$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflow), $label.' : l\'opération attend');

			$fw = new \FailWatch();

			$this->assertFalse(ClosingLib::closeFinancialYear($this->eStructure, $eFinancialYear), $label.' : la clôture est refusée');
			$this->assertTrue($fw->has('FinancialYear::notClosedBankCashflow'), $label.' : pour l\'opération en attente');
			$this->assertEquals(FinancialYear::OPEN, FinancialYearLib::getById($eFinancialYear['id'])['status'], $label.' : l\'exercice reste ouvert');

		});

	}

	/**
	 * Une ligne retirée entre l'appariement et l'écriture (le retrait d'un import validé pendant que la tâche
	 * tourne) : le couple se referme sans rien écrire, l'opération bancaire reste en attente et ne compte pas.
	 */
	public function testAttachSkipsWithdrawnLine(): void {

		$this->eachAccountingType(function(string $label) {

			$amount = $this->amount(25);

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi ligne retirée', '2026-08-11');

			$eImport = $this->import([$this->sale('R1', '20260810', $amount)], FALSE);

			$matching = \bank\FecAttachLib::match($this->financialYearByYear('2026'));
			$matched = array_filter($matching['matched'], fn(array $match) => $match['eCashflow']->is($eCashflow));

			$this->assertEquals(1, count($matched), $label.' : le couple est apparié');

			// Sans OperationLib::delete() : le retrait de l'import n'existe pas encore (L4-3), et le cas n'éprouve
			// que la ligne disparue sous le verrou d'attach()
			\journal\Operation::model()
				->whereId($this->getBankLine($eImport, 'R1')['id'])
				->delete();

			$this->assertEquals(0, \bank\FecAttachLib::attach(['matched' => $matched]), $label.' : aucun couple écrit');
			$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflow), $label.' : l\'opération bancaire reste en attente');

		});

	}

	/** Un second passage de la tâche sur le même import ajoute ses rapprochées à celles du premier. */
	public function testAttachedAccumulates(): void {

		$this->eachAccountingType(function(string $label) {

			$amountFirst = $this->amount(26);
			$amountSecond = $this->amount(27);

			$this->createBankCashflow(\bank\Cashflow::CREDIT, $amountFirst, 'zzBankAttachAi premier passage', '2026-09-11');

			$eImport = $this->import([
				$this->sale('S1', '20260910', $amountFirst),
				$this->sale('S2', '20260912', $amountSecond),
			], TRUE);

			ImportLib::attachByTask($this->getTask());

			$this->assertEquals(1, $this->getResult($eImport)['rapprochees'], $label.' : premier passage');

			$this->createBankCashflow(\bank\Cashflow::CREDIT, $amountSecond, 'zzBankAttachAi second passage', '2026-09-13');

			ImportLib::attachByTask($this->createTask($eImport));

			$this->assertEquals(2, $this->getResult($eImport)['rapprochees'], $label.' : les deux passages');

		});

	}

	/**
	 * Le geste « Rapprocher » de la page de fin : il pose la demande et pousse la tâche sur un import terminé,
	 * et refuse un import qui ne l'est plus et le livre des recettes, sans rien pousser.
	 */
	public function testRequestAttach(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = $this->financialYearByYear('2026');

			$amount = $this->amount(28);

			$eImport = $this->import([$this->sale('Q1', '20261110', $amount)], FALSE);

			$this->assertTrue($this->getTask()->empty(), $label.' : « non » ne pousse rien');

			$fw = new \FailWatch();

			ImportLib::requestAttach($this->eStructure, $eImport);

			if($eFinancialYear->isCashReceipts()) {

				$this->assertTrue($fw->has('Import::attach.notDone'), $label.' : refusé au livre des recettes');
				$this->assertTrue($this->getTask()->empty(), $label.' : aucune tâche');

				return;

			}

			$this->assertTrue($fw->ok(), $label.' : accepté ('.$fw.')');
			$this->assertTrue($this->getResult($eImport)['demande'], $label.' : la demande est posée');
			$this->assertEquals(['import' => $eImport['id']], $this->getTask()['payload'], $label.' : la tâche porte l\'import');

			// Sans TaskLib : la file seule passe une tâche en cours, que le cas éprouve
			\queue\Task::model()->update($this->getTask(), ['status' => \queue\Task::RUNNING]);

			$fw = new \FailWatch();

			ImportLib::requestAttach($this->eStructure, $eImport);

			$this->assertTrue($fw->has('Import::attach.running'), $label.' : refusé tant que la tâche tourne');

			// Rendue à la file, que deleteByReference() vide : il laisse une tâche en cours
			\queue\Task::model()->update($this->getTask(), ['status' => \queue\Task::PENDING]);

			\queue\TaskLib::deleteByReference(self::STRUCTURE, ImportLib::ATTACH);

			// Sans ImportLib::withdraw(), qui retirerait aussi les lignes : le cas éprouve le refus
			// d'un import qui ne l'est plus, relu sous verrou
			Import::model()->update($eImport, ['status' => Import::CANCELLED]);

			$fw = new \FailWatch();

			ImportLib::requestAttach($this->eStructure, $eImport);

			$this->assertTrue($fw->has('Import::attach.notDone'), $label.' : refusé sur un import qui n\'est plus terminé');
			$this->assertTrue($this->getTask()->empty(), $label.' : aucune tâche');

		});

	}

	/**
	 * La donnée de la page « Finir la reprise » : le couple sûr à rapprocher, l'opération bancaire sans écriture,
	 * puis le rapprochement en cours tant que la tâche attend, et rien sans import terminé.
	 */
	public function testFinish(): void {

		$this->assertEquals([], ImportLib::getFinish($this->eStructure, $this->financialYearByYear('2026')), 'rien sans import terminé');

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = FinancialYearLib::getById($this->financialYearByYear('2026')['id']);

			$amount = $this->amount(29);

			$this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi fin couple', '2026-06-11');

			$eImport = $this->import([$this->sale('F1', '20260610', $amount)], FALSE);

			$before = ImportLib::getFinish($this->eStructure, $eFinancialYear);

			$this->createBankCashflow(\bank\Cashflow::CREDIT, $this->amount(30), 'zzBankAttachAi fin sans écriture', '2026-06-09');

			$finish = ImportLib::getFinish($this->eStructure, $eFinancialYear);

			$this->assertTrue($finish['eImport']->is($eImport), $label.' : le dernier import terminé');
			$this->assertTrue($finish['bank']['matched'] >= 1, $label.' : le couple sûr est à rapprocher');
			$this->assertEquals($before['bank']['unmatched'] + 1, $finish['bank']['unmatched'], $label.' : l\'opération sans écriture');
			$this->assertEquals($before['bank']['attached'], $finish['bank']['attached'], $label.' : rien de plus de rapproché');
			$this->assertFalse($finish['bank']['running'], $label.' : rien en cours');
			$this->assertTrue($finish['eFinancialYearNext']->empty(), $label.' : pas d\'exercice suivant sur un exercice ouvert');
			$this->assertEquals(1, $finish['journals'], $label.' : un journal');
			$this->assertEquals(2, $finish['accounts'], $label.' : deux comptes');
			$this->assertTrue(in_array('vatRule', $this->getCodes($finish['sections']), TRUE), $label.' : le contrôle de TVA tourne');
			$this->assertFalse(in_array('waitingAccount', $this->getCodes($finish['sections']), TRUE), $label.' : pas de contrôle d\'attente sur un exercice ouvert');

			if($eFinancialYear->isCashReceipts()) {
				return;
			}

			ImportLib::requestAttach($this->eStructure, $eImport);

			$this->assertTrue(ImportLib::getFinish($this->eStructure, $eFinancialYear)['bank']['running'], $label.' : en cours tant que la tâche attend');

			ImportLib::attachByTask($this->getTask());
			\queue\TaskLib::deleteByReference(self::STRUCTURE, ImportLib::ATTACH);

			$after = ImportLib::getFinish($this->eStructure, $eFinancialYear);

			$this->assertEquals($finish['bank']['attached'] + 1, $after['bank']['attached'], $label.' : le couple est rapproché');
			$this->assertEquals($finish['bank']['matched'] - 1, $after['bank']['matched'], $label.' : il ne reste plus à rapprocher');

		});

	}

	/** Le contrôle de TVA sait trouver : une ligne à taux sous une règle hors champ. */
	public function testVatRuleFinds(): void {

		$this->eachAccountingType(function(string $label) {

			$eImport = $this->import([$this->sale('T1', '20260410', $this->amount(31))], FALSE);

			$before = $this->getCheck('verifyVatRule', 'vatRule');

			// Sans OperationLib : l'état que l'import laisse quand le compte de TVA du cabinet remonte au 445 nu, que
			// l'écran refuse justement d'écrire
			\journal\Operation::model()
				->whereImport($eImport)
				->whereAccountLabel('LIKE', '7%')
				->update(['vatRate' => 5.5, 'vatRule' => \journal\Operation::VAT_HC]);

			$after = $this->getCheck('verifyVatRule', 'vatRule');

			$this->assertFalse($after['ok'], $label.' : relevé');
			$this->assertEquals($before['values']['lines'] + 1, $after['values']['lines'], $label.' : une ligne de plus');
			$this->assertEquals($after['values']['lines'], array_sum($after['values']['accounts']), $label.' : les lignes comptées par compte');

		});

	}

	/**
	 * Une ligne sans numéro de compte (`accountNumber` est nullable au schéma) compte parmi les comptes absents du
	 * plan, sous la clé vide, sans que PHP avertisse d'une clé nulle : l'avertissement, imprimé avant le doctype,
	 * faisait passer la page fec:finish en mode quirks. Un seul tour : verifyPlan() ne lit ni la tenue ni la TVA, et la
	 * ligne qu'un tour laisserait dans la transaction serait déjà sous la clé vide au tour suivant.
	 */
	public function testPlanLineWithoutAccount(): void {

		$eImport = $this->import([$this->sale('P1', '20260412', $this->amount(33))], FALSE);

		$before = $this->getPlanCheck();

		// Sans OperationLib : l'étape `notExists` de `accountNumber` refuse une ligne sans compte, que le contrôle
		// doit relever quand une écriture en base la porte quand même
		\journal\Operation::model()
			->whereImport($eImport)
			->whereAccountLabel('LIKE', '7%')
			->update(['accountNumber' => NULL]);

		$messages = [];

		set_error_handler(function(int $code, string $message) use (&$messages): bool {
			$messages[] = $message;
			return TRUE;
		});

		try {
			$after = $this->getPlanCheck();
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $messages, 'sans avertissement de PHP');
		$this->assertFalse(in_array('', $before['values']['accounts'], TRUE), 'aucune ligne sans compte avant');
		$this->assertFalse($after['ok'], 'relevé');

		$expected = array_merge($before['values']['accounts'], ['']);
		$found = $after['values']['accounts'];

		sort($expected);
		sort($found);

		$this->assertEquals($expected, $found, 'la ligne sans compte est relevée sous la clé vide');

	}

	/** Le contrôle des comptes d'attente sait trouver, sur un exercice clos seulement. */
	public function testWaitingAccountFinds(): void {

		$this->eachAccountingType(function(string $label) {

			$amount = $this->amount(32);
			$value = number_format($amount, 2, ',', '');
			$number = ++$this->entry;

			$this->import([[
				'VEN|Ventes|'.$number.'|20260510|51200000|Banque|||W1|20260510|zzBankAttachAi attente W1|'.$value.'|0,00',
				'VEN|Ventes|'.$number.'|20260510|47100000|Attente|||W1|20260510|zzBankAttachAi attente W1|0,00|'.$value,
			]], FALSE);

			$this->assertEquals([], $this->getCheck('verifyWaitingAccount', 'waitingAccount'), $label.' : aucun contrôle sur un exercice ouvert');

			// Sans ClosingLib : la clôture refuserait justement ce compte d'attente, que le contrôle doit trouver ;
			// la date de clôture est celle que l'import d'un exercice clos pose
			FinancialYear::model()
				->whereId($this->financialYearByYear('2026')['id'])
				->update(['status' => FinancialYear::CLOSE, 'closeDate' => '2026-12-31']);

			FinancialYearLib::deleteCache($this->eStructure);

			$check = $this->getCheck('verifyWaitingAccount', 'waitingAccount');

			$this->assertFalse($check['ok'], $label.' : relevé');
			$this->assertEquals([TRUE], array_unique(array_map(fn($accountLabel) => str_starts_with((string)$accountLabel, '47'), array_keys($check['values']['accounts']))), $label.' : sur un compte 47');

		});

	}

	/**
	 * Le contrôle des comptes d'attente s'arrête à ceux que vise le PCG, art. 1214-47 : un mali de fusion du 4781
	 * non soldé sur un exercice clos ne remonte pas, il garde son solde (PCG, art. 745-6 ; PCG, art. 745-7). Le 471
	 * posé à côté prouve que le contrôle cherche toujours.
	 */
	public function testWaitingAccountIgnoresMerger(): void {

		$this->eachAccountingType(function(string $label) {

			$merger = number_format($this->amount(33), 2, ',', '');
			$waiting = number_format($this->amount(34), 2, ',', '');
			$number = ++$this->entry;

			$this->import([[
				'VEN|Ventes|'.$number.'|20260512|51200000|Banque|||W2|20260512|zzBankAttachAi mali W2|0,00|'.$merger,
				'VEN|Ventes|'.$number.'|20260512|47810000|Mali de fusion|||W2|20260512|zzBankAttachAi mali W2|'.$merger.'|0,00',
				'VEN|Ventes|'.$number.'|20260512|51200000|Banque|||W2|20260512|zzBankAttachAi attente W2|'.$waiting.'|0,00',
				'VEN|Ventes|'.$number.'|20260512|47100000|Attente|||W2|20260512|zzBankAttachAi attente W2|0,00|'.$waiting,
			]], FALSE);

			// Sans ClosingLib : la clôture refuserait le 471, que le contrôle doit juger sur un exercice clos ;
			// la date de clôture est celle que l'import d'un exercice clos pose
			FinancialYear::model()
				->whereId($this->financialYearByYear('2026')['id'])
				->update(['status' => FinancialYear::CLOSE, 'closeDate' => '2026-12-31']);

			FinancialYearLib::deleteCache($this->eStructure);

			$accounts = array_map(strval(...), array_keys($this->getCheck('verifyWaitingAccount', 'waitingAccount')['values']['accounts']));

			$this->assertTrue(in_array('47100000', $accounts, TRUE), $label.' : le 471 remonte');
			$this->assertEquals([], array_values(array_filter($accounts, fn($accountLabel) => str_starts_with($accountLabel, '478'))), $label.' : le 4781 ne remonte pas');

		});

	}

	/**
	 * Les écritures entre lesquelles une opération à égalité se tranche : une opération et deux écritures à un
	 * jour d'elle ; deux opérations qu'un glouton dominé laisse à égalité, chacune avec les deux écritures ; une
	 * opération qui touche aussi la ligne d'un couple sûr, que son choix ne reprend pas ; une composante au-delà de
	 * la borne, où chaque opération garde toutes ses écritures à moins de cinq jours.
	 */
	public function testTieChoices(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = $this->financialYearByYear('2026');

			if($eFinancialYear->isCashReceipts()) {
				return;
			}

			// Une opération, deux écritures à un jour
			$amount = $this->amount(31);

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi choix simple', '2026-06-11');

			$eImport = $this->import([
				$this->sale('C1', '20260610', $amount),
				$this->sale('C2', '20260612', $amount),
			], FALSE);

			$this->assertEquals(
				[$this->getBankLine($eImport, 'C1')['id'], $this->getBankLine($eImport, 'C2')['id']],
				$this->getChoices($eFinancialYear, $eCashflow),
				$label.' : les deux écritures'
			);

			// Le glouton dominé : chaque opération peut prendre l'une ou l'autre écriture
			$amount = $this->amount(32);

			$eCashflowFirst = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi choix dominé 10', '2026-07-10');
			$eCashflowSecond = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi choix dominé 12', '2026-07-12');

			$eImport = $this->import([
				$this->sale('D1', '20260711', $amount),
				$this->sale('D2', '20260708', $amount),
			], FALSE);

			$lines = [$this->getBankLine($eImport, 'D1')['id'], $this->getBankLine($eImport, 'D2')['id']];
			sort($lines);

			$this->assertEquals($lines, $this->getChoices($eFinancialYear, $eCashflowFirst), $label.' : l\'opération du 10');
			$this->assertEquals($lines, $this->getChoices($eFinancialYear, $eCashflowSecond), $label.' : celle du 12');

			// Un couple sûr à zéro jour : sa ligne, à deux jours de l'opération à égalité, n'est pas l'un de ses choix
			$amount = $this->amount(33);

			$eCashflowSure = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi choix sûr', '2026-09-10');
			$eCashflowTie = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi choix voisin', '2026-09-12');

			$eImport = $this->import([
				$this->sale('S1', '20260910', $amount),
				$this->sale('S2', '20260911', $amount),
				$this->sale('S3', '20260913', $amount),
			], FALSE);

			$matching = \bank\FecAttachLib::match($eFinancialYear);

			$this->assertFalse($matching['matched'][$eCashflowSure['id']]['tie'], $label.' : le couple à zéro jour est sûr');
			$this->assertEquals([], $matching['matched'][$eCashflowSure['id']]['choices'], $label.' : un couple sûr n\'a pas de choix');

			$lines = [$this->getBankLine($eImport, 'S2')['id'], $this->getBankLine($eImport, 'S3')['id']];
			sort($lines);

			$this->assertEquals($lines, $this->getChoices($eFinancialYear, $eCashflowTie), $label.' : la ligne du couple sûr est écartée');

			// Au-delà de la borne : neuf opérations et neuf écritures, une par jour
			$amount = $this->amount(34);

			$cashflows = [];
			$entries = [];

			for($position = 1; $position <= 9; $position++) {
				$cashflows[$position] = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi choix borne '.$position, '2026-02-1'.$position);
				$entries[] = $this->sale('B'.$position, '2026021'.$position, $amount);
			}

			$this->import($entries, FALSE);

			$this->assertEquals(6, count($this->getChoices($eFinancialYear, $cashflows[1])), $label.' : la première opération, ses écritures du 11 au 16');
			$this->assertEquals(9, count($this->getChoices($eFinancialYear, $cashflows[5])), $label.' : celle du 15, les neuf');

		});

	}

	/**
	 * Ce que le panneau des égalités montre : pour chaque écriture possible sa pièce, et les comptes de sa contrepartie
	 * dans l'ordre de ses lignes ; le panneau se rend sans avertissement.
	 */
	public function testTies(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = $this->financialYearByYear('2026');

			if($eFinancialYear->isCashReceipts()) {
				return;
			}

			$amount = $this->amount(40);
			$value = number_format($amount, 2, ',', '');
			$number = ++$this->entry;

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi panneau', '2026-05-11');

			// Une pièce à trois comptes de contrepartie, à côté d'une vente simple
			$eImport = $this->import([
				$this->sale('P1', '20260510', $amount),
				[
					'VEN|Ventes|'.$number.'|20260512|51200000|Banque|||P2|20260512|zzBankAttachAi encaissement P2|'.$value.'|0,00',
					'VEN|Ventes|'.$number.'|20260512|70600000|Prestations|||P2|20260512|zzBankAttachAi prestation P2|0,00|10,00',
					'VEN|Ventes|'.$number.'|20260512|70800000|Annexes|||P2|20260512|zzBankAttachAi annexe P2|0,00|5,00',
					'VEN|Ventes|'.$number.'|20260512|70100000|Ventes|||P2|20260512|zzBankAttachAi vente P2|0,00|'.number_format($amount - 15, 2, ',', ''),
				],
			], FALSE);

			// Le libellé de l'opération se découpe avec les noms de la structure, que la page a chargés
			$eStructure = $this->getStructureFull();

			$ties = ImportLib::getTies($eStructure, $eFinancialYear);

			$this->assertTrue($eImport->is($ties['eImport']), $label.' : le dernier import');
			$this->assertFalse($ties['running'], $label.' : aucune tâche');

			$tie = array_values(array_filter($ties['ties'], fn(array $tie) => $tie['eCashflow']->is($eCashflow)));

			if($this->assertDecorPresent(count($tie) === 1, $label.' : l\'opération du panneau est à égalité') === FALSE) {
				return;
			}

			$choices = [];

			foreach($tie[0]['choices'] as $eOperation) {
				$choices[$eOperation['document']] = array_map(fn(array $counterpart) => $counterpart['account'], $eOperation['counterparts']);
			}

			$this->assertEquals(['P1', 'P2'], array_keys($choices), $label.' : les écritures par date');

			// match() rend les écritures de l'opération du 10 l'écart le plus faible d'abord, W1 du 11 avant W2 du 08
			$amountOrder = $this->amount(44);

			$eCashflowOrder = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amountOrder, 'zzBankAttachAi panneau ordre 10', '2026-07-10');
			$this->createBankCashflow(\bank\Cashflow::CREDIT, $amountOrder, 'zzBankAttachAi panneau ordre 12', '2026-07-12');

			$this->import([
				$this->sale('W1', '20260711', $amountOrder),
				$this->sale('W2', '20260708', $amountOrder),
			], FALSE);

			$tieOrder = array_values(array_filter(ImportLib::getTies($eStructure, $eFinancialYear)['ties'], fn(array $tie) => $tie['eCashflow']->is($eCashflowOrder)));

			$this->assertEquals(
				['W2', 'W1'],
				array_map(fn(\journal\Operation $eOperation) => $eOperation['document'], $tieOrder[0]['choices'] ?? []),
				$label.' : par date, et non par écart'
			);

			ksort($choices);

			$this->assertEquals([
				'P1' => ['70100000'],
				'P2' => ['70600000', '70800000', '70100000'],
			], $choices, $label.' : les pièces et leurs comptes de contrepartie');

			// L'abrégé « et 1 autre » et le formulaire réservé au droit de rapprocher n'existent que dans le rendu
			$html = new ImportUi()->getTies($eStructure, $eFinancialYear, $ties)->body;

			$this->assertTrue(str_contains($html, 'Pièce P2'), $label.' : la pièce est nommée');
			$this->assertTrue(str_contains($html, '70600000') and str_contains($html, '70800000') and str_contains($html, 'et 1 autre'), $label.' : deux comptes puis « et 1 autre »');
			$this->assertEquals($eStructure->canManageAccounting(), str_contains($html, 'doAttachTie'), $label.' : le formulaire suit le droit de rapprocher');

		});

	}

	/**
	 * Le geste qui tranche une égalité : le couple choisi est rapproché et lui seul ; un couple absent des choix,
	 * une opération qui n'est pas à égalité, une tâche en cours et un import qui n'est plus terminé sont refusés ;
	 * le livre des recettes aussi.
	 */
	public function testAttachTie(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = $this->financialYearByYear('2026');

			$amount = $this->amount(35);
			$amountSure = $this->amount(36);

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi égalité', '2026-11-11');
			$eCashflowSure = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amountSure, 'zzBankAttachAi sûre', '2026-11-11');

			$eImport = $this->import([
				$this->sale('T1', '20261110', $amount),
				$this->sale('T2', '20261112', $amount),
				$this->sale('T3', '20261111', $amountSure),
			], FALSE);

			$lineFirst = $this->getBankLine($eImport, 'T1')['id'];
			$lineSecond = $this->getBankLine($eImport, 'T2')['id'];
			$lineSure = $this->getBankLine($eImport, 'T3')['id'];

			if($eFinancialYear->isCashReceipts()) {

				$fw = new \FailWatch();

				ImportLib::attachTie($this->eStructure, $eImport, $eCashflow['id'], $lineSecond);

				$this->assertTrue($fw->has('Import::attachTie.notDone'), $label.' : refusé au livre des recettes');
				$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflow), $label.' : l\'opération reste en attente');

				return;

			}

			// Une ligne d'un autre montant, puis une opération dont le couple est sûr
			foreach([
				'une ligne hors des choix' => [$eCashflow['id'], $lineSure],
				'une opération qui n\'est pas à égalité' => [$eCashflowSure['id'], $lineSure],
				'une opération inconnue' => [0, $lineSecond],
			] as $case => [$cashflowId, $operationId]) {

				$fw = new \FailWatch();

				ImportLib::attachTie($this->eStructure, $eImport, $cashflowId, $operationId);

				$this->assertTrue($fw->has('Import::attachTie.choice'), $label.' : refusé, '.$case);

			}

			$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflowSure), $label.' : le couple sûr reste à la tâche');

			// Une tâche qui tourne : sans TaskLib, la file seule passe une tâche en cours, que le cas éprouve
			\queue\QueueLib::push(self::STRUCTURE, ImportLib::ATTACH, $eFinancialYear['id'], ['import' => $eImport['id']]);
			\queue\Task::model()->update($this->getTask(), ['status' => \queue\Task::RUNNING]);

			$fw = new \FailWatch();

			ImportLib::attachTie($this->eStructure, $eImport, $eCashflow['id'], $lineSecond);

			$this->assertTrue($fw->has('Import::attach.running'), $label.' : refusé tant que la tâche tourne');

			\queue\Task::model()->update($this->getTask(), ['status' => \queue\Task::PENDING]);
			\queue\TaskLib::deleteByReference(self::STRUCTURE, ImportLib::ATTACH);

			$before = $this->getResult($eImport)['rapprochees'] ?? 0;
			$stack = $this->getStack();

			$fw = new \FailWatch();

			$cCashflowAttached = ImportLib::attachTie($this->eStructure, $eImport, $eCashflow['id'], $lineSecond);

			$this->assertTrue($fw->ok(), $label.' : accepté ('.$fw.')');
			$this->assertEquals([$eCashflow['id']], $cCashflowAttached->getIds(), $label.' : aucune voisine nommée');
			$this->assertEquals($stack, $this->getStack(), $label.' : rend la main sans transaction ouverte');
			$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflowStatus($eCashflow), $label.' : l\'opération est attribuée');
			$this->assertEquals([$this->getBankLine($eImport, 'T2')['hash']], $this->getLinkedHashes($eCashflow), $label.' : liée à la seule pièce choisie');
			$this->assertFalse(\journal\OperationCashflow::model()->whereOperation($lineFirst)->exists(), $label.' : l\'autre écriture reste libre');
			$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflowSure), $label.' : rien d\'autre n\'est rapproché');
			$this->assertEquals($before + 1, $this->getResult($eImport)['rapprochees'], $label.' : le compte des rapprochées');

			// Le même geste rejoué : l'opération n'est plus à égalité
			$fw = new \FailWatch();

			ImportLib::attachTie($this->eStructure, $eImport, $eCashflow['id'], $lineFirst);

			$this->assertTrue($fw->has('Import::attachTie.choice'), $label.' : une opération rapprochée n\'a plus de choix');

			// Sans ImportLib::withdraw(), qui retirerait aussi les lignes
			Import::model()->update($eImport, ['status' => Import::CANCELLED]);

			$eCashflowLate = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi égalité tardive', '2026-11-11');

			$fw = new \FailWatch();

			ImportLib::attachTie($this->eStructure, $eImport, $eCashflowLate['id'], $lineFirst);

			$this->assertTrue($fw->has('Import::attachTie.notDone'), $label.' : refusé sur un import qui n\'est plus terminé');
			$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflowLate), $label.' : rien n\'est rapproché');

		});

	}

	/**
	 * Un choix qui ne laisse qu'une écriture à une opération voisine la rapproche dans le même geste, par le même
	 * chemin ; une voisine qui garde deux écritures reste à égalité, et un couple sûr d'avant le choix reste à la
	 * tâche.
	 */
	public function testAttachTieNeighbour(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = $this->financialYearByYear('2026');

			if($eFinancialYear->isCashReceipts()) {
				return;
			}

			// Le glouton dominé : chaque opération peut prendre l'une ou l'autre écriture
			$amount = $this->amount(41);

			$eCashflowFirst = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi voisine 10', '2026-07-10');
			$eCashflowSecond = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi voisine 12', '2026-07-12');

			// Deux opérations du même jour, une écriture la veille et deux le lendemain
			$amountOpen = $this->amount(42);

			$eCashflowOpen = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amountOpen, 'zzBankAttachAi voisine ouverte', '2026-08-10');
			$eCashflowOpenOther = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amountOpen, 'zzBankAttachAi voisine ouverte bis', '2026-08-10');

			$amountSure = $this->amount(43);

			$eCashflowSure = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amountSure, 'zzBankAttachAi voisine sûre', '2026-09-20');

			$eImport = $this->import([
				$this->sale('N1', '20260711', $amount),
				$this->sale('N2', '20260708', $amount),
				$this->sale('M1', '20260809', $amountOpen),
				$this->sale('M2', '20260811', $amountOpen),
				$this->sale('M3', '20260811', $amountOpen),
				$this->sale('Q1', '20260920', $amountSure),
			], FALSE);

			$this->assertEquals(2, count($this->getChoices($eFinancialYear, $eCashflowFirst)), $label.' : l\'opération du 10 hésite');

			$before = $this->getResult($eImport)['rapprochees'] ?? 0;
			$stack = $this->getStack();

			$fw = new \FailWatch();

			$cCashflowAttached = ImportLib::attachTie($this->eStructure, $eImport, $eCashflowSecond['id'], $this->getBankLine($eImport, 'N1')['id']);

			$this->assertTrue($fw->ok(), $label.' : accepté ('.$fw.')');
			$this->assertEquals($stack, $this->getStack(), $label.' : rend la main sans transaction ouverte');
			$this->assertEquals([$eCashflowSecond['id'], $eCashflowFirst['id']], $cCashflowAttached->getIds(), $label.' : le choix, puis la voisine');
			$this->assertEquals([$this->getBankLine($eImport, 'N1')['hash']], $this->getLinkedHashes($eCashflowSecond), $label.' : l\'opération du 12 liée au choix');
			$this->assertEquals([$this->getBankLine($eImport, 'N2')['hash']], $this->getLinkedHashes($eCashflowFirst), $label.' : celle du 10 à la seule écriture restante');
			$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflowStatus($eCashflowFirst), $label.' : la voisine est attribuée');
			$this->assertEquals($before + 2, $this->getResult($eImport)['rapprochees'], $label.' : deux rapprochées');
			$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflowOpen), $label.' : une égalité d\'un autre montant reste');
			$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflowSure), $label.' : le couple sûr reste à la tâche');

			// Le choix laisse deux écritures à la voisine : elle reste à égalité
			$fw = new \FailWatch();

			$cCashflowAttached = ImportLib::attachTie($this->eStructure, $eImport, $eCashflowOpen['id'], $this->getBankLine($eImport, 'M1')['id']);

			$this->assertTrue($fw->ok(), $label.' : accepté ('.$fw.')');
			$this->assertEquals([$eCashflowOpen['id']], $cCashflowAttached->getIds(), $label.' : le choix seul');
			$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflowOpenOther), $label.' : la voisine à deux écritures attend');

			$lines = [$this->getBankLine($eImport, 'M2')['id'], $this->getBankLine($eImport, 'M3')['id']];
			sort($lines);

			$this->assertEquals($lines, $this->getChoices($eFinancialYear, $eCashflowOpenOther), $label.' : ses deux écritures');
			$this->assertEquals(\bank\Cashflow::WAITING, $this->getCashflowStatus($eCashflowSure), $label.' : le couple sûr attend toujours');

		});

	}

	/**
	 * Un choix qui départage deux voisines : chacune garde une écriture plus lointaine, et les deux sont
	 * rapprochées dans le même geste, que le message nomme ensemble.
	 */
	public function testAttachTieNeighbours(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = $this->financialYearByYear('2026');

			if($eFinancialYear->isCashReceipts()) {
				return;
			}

			// L'opération du milieu prend la ligne du 04 ou celle du 06 ; chaque voisine prend alors l'autre, ou
			// sa ligne à deux jours : deux appariements valent autant, et les trois opérations sont à égalité
			$amount = $this->amount(46);

			$eCashflowBefore = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi voisines 03', '2026-06-03');
			$eCashflowMiddle = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi voisines 05', '2026-06-05');
			$eCashflowAfter = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi voisines 07', '2026-06-07');

			$eImport = $this->import([
				$this->sale('P1', '20260601', $amount),
				$this->sale('P4', '20260604', $amount),
				$this->sale('P6', '20260606', $amount),
				$this->sale('P9', '20260609', $amount),
			], FALSE);

			$this->assertEquals(3, count($this->getChoices($eFinancialYear, $eCashflowBefore)), $label.' : la voisine du 03 hésite entre trois écritures');
			$this->assertEquals(3, count($this->getChoices($eFinancialYear, $eCashflowAfter)), $label.' : la voisine du 07 aussi');

			$before = $this->getResult($eImport)['rapprochees'] ?? 0;

			$fw = new \FailWatch();

			$cCashflowAttached = ImportLib::attachTie($this->eStructure, $eImport, $eCashflowMiddle['id'], $this->getBankLine($eImport, 'P4')['id']);

			$this->assertTrue($fw->ok(), $label.' : accepté ('.$fw.')');
			$this->assertEquals([$eCashflowMiddle['id'], $eCashflowBefore['id'], $eCashflowAfter['id']], $cCashflowAttached->getIds(), $label.' : le choix, puis les deux voisines par date');
			$this->assertEquals([$this->getBankLine($eImport, 'P1')['hash']], $this->getLinkedHashes($eCashflowBefore), $label.' : celle du 03 à la ligne du 01, celle du 06 restant possible');
			$this->assertEquals([$this->getBankLine($eImport, 'P6')['hash']], $this->getLinkedHashes($eCashflowAfter), $label.' : celle du 07 à la ligne du 06, celle du 09 restant possible');
			$this->assertEquals($before + 3, $this->getResult($eImport)['rapprochees'], $label.' : trois rapprochées');

			// Le texte exact, faute d'autre sortie : la jointure des dates n'existe que dans ce message
			$this->assertEquals(
				"L'opération bancaire du 05/06/2026 est rapprochée de l'écriture choisie. Ce choix départage les écritures possibles des opérations du 03/06/2026 et du 07/06/2026, qui sont rapprochées elles aussi.",
				AlertUi::getSuccess('Import::attachTieNeighbourDone', ['dates' => array_values($cCashflowAttached->getColumn('date'))]),
				$label.' : le message au pluriel'
			);

		});

	}

	/**
	 * L'écart se compte en jours de calendrier : cinq jours qui enjambent le passage à l'heure d'été (29/03) ou à
	 * l'heure d'hiver (25/10) restent cinq, six jours sont écartés.
	 */
	public function testGapCalendarDays(): void {

		$this->eachAccountingType(function(string $label) {

			$eFinancialYear = $this->financialYearByYear('2026');

			if($eFinancialYear->isCashReceipts()) {
				return;
			}

			$amountSpring = $this->amount(37);
			$amountAutumn = $this->amount(38);
			$amountFar = $this->amount(39);

			$eCashflowSpring = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amountSpring, 'zzBankAttachAi heure d\'été', '2026-04-01');
			$eCashflowAutumn = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amountAutumn, 'zzBankAttachAi heure d\'hiver', '2026-10-28');
			$eCashflowFar = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amountFar, 'zzBankAttachAi six jours', '2026-10-29');

			$this->import([
				$this->sale('H1', '20260327', $amountSpring),
				$this->sale('H2', '20261023', $amountAutumn),
				$this->sale('H3', '20261023', $amountFar),
			], FALSE);

			$matched = \bank\FecAttachLib::match($eFinancialYear)['matched'];

			$this->assertEquals(5, $matched[$eCashflowSpring['id']]['gap'] ?? NULL, $label.' : du 27/03 au 01/04');
			$this->assertEquals(5, $matched[$eCashflowAutumn['id']]['gap'] ?? NULL, $label.' : du 23/10 au 28/10');
			$this->assertFalse(isset($matched[$eCashflowFar['id']]), $label.' : du 23/10 au 29/10');

		});

	}

	/** Les lignes entre lesquelles l'opération se tranche, par id croissant. */
	private function getChoices(FinancialYear $eFinancialYear, \bank\Cashflow $eCashflow): array {

		$match = \bank\FecAttachLib::match($eFinancialYear)['matched'][$eCashflow['id']];

		$this->assertTrue($match['tie'], 'l\'opération #'.$eCashflow['id'].' est à égalité');

		$ids = array_map(fn(\journal\Operation $eOperation) => $eOperation['id'], $match['choices']);
		sort($ids);

		return $ids;

	}

	/** Les pièces que l'opération rapproche : le rattachement lie chaque ligne de la pièce. */
	private function getLinkedHashes(\bank\Cashflow $eCashflow): array {

		$operations = \journal\OperationCashflow::model()
			->select(['operation'])
			->whereCashflow($eCashflow)
			->getCollection()
			->getColumnCollection('operation')
			->getIds();

		return \journal\Operation::model()
			->select(['hash'])
			->whereId('IN', $operations)
			->group('hash')
			->getColumn('hash');

	}

	/** Le contrôle d'une section de FecVerifyLib sur l'exercice 2026, relu en base, vide s'il ne tourne pas. */
	private function getCheck(string $method, string $code): array {

		$section = ['checks' => []];

		new \ReflectionMethod(FecVerifyLib::class, $method)
			->invokeArgs(NULL, [new \Collection([FinancialYearLib::getById($this->financialYearByYear('2026')['id'])]), &$section]);

		foreach($section['checks'] as $check) {

			if($check['code'] === $code) {
				return $check;
			}

		}

		return [];

	}

	/** Le contrôle des comptes au plan sur l'exercice 2026, relu en base : verifyPlan() prend aussi la structure. */
	private function getPlanCheck(): array {

		$section = ['checks' => []];

		new \ReflectionMethod(FecVerifyLib::class, 'verifyPlan')
			->invokeArgs(NULL, [$this->eStructure, new \Collection([FinancialYearLib::getById($this->financialYearByYear('2026')['id'])]), &$section]);

		return array_find($section['checks'], fn(array $check) => $check['code'] === 'planAccounts');

	}

	/** Les codes des contrôles rendus, toutes sections confondues. */
	private function getCodes(array $sections): array {
		return array_column(FecVerifyLib::getChecks($sections), 'code');
	}

	private function checkClosed(string $label, bool $isLastClosed): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		if($isLastClosed) {

			// Sans ClosingLib : la clôture de 2027 demanderait ses documents, et le cas n'éprouve que l'absence d'exercice ouvert
			FinancialYear::model()
				->whereId($this->financialYearByYear('2027')['id'])
				->update(['status' => FinancialYear::CLOSE]);

			FinancialYearLib::deleteCache($this->eStructure);

		}

		$amount = $this->amount(19);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, $amount, 'zzBankAttachAi virement', '2026-07-11');

		$cFinancialYearOpenBefore = FinancialYearLib::getOpenFinancialYears();

		$this->import([$this->sale('C1', '20260710', $amount)], TRUE, Import::CLOSED);

		$this->assertEquals(FinancialYear::CLOSE, FinancialYearLib::getById($eFinancialYear['id'])['status'], $label.' : l\'import a clos l\'exercice');
		$this->assertEquals($isLastClosed ? 0 : 1, FinancialYearLib::getOpenFinancialYears()->count(), $label.' : exercices ouverts');

		// Le processus de la file qui sert le rapprochement n'est pas forcément celui qui a servi l'import :
		// il a pu lire les exercices ouverts d'avant la clôture, à une tâche précédente de la structure
		new \ReflectionProperty(FinancialYearLib::class, 'cOpenFinancialYearByStructure')->setValue(NULL, [self::STRUCTURE => $cFinancialYearOpenBefore]);

		$before = $this->getLines($eFinancialYear);
		$fecBefore = FecLib::generate(FinancialYearLib::getById($eFinancialYear['id']));

		// Une seconde plus tard : une date de mise à jour écrite par le rapprochement se verrait
		sleep(1);

		ImportLib::attachByTask($this->getTask());

		$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflowStatus($eCashflow), $label.' : l\'opération est rapprochée de la ligne de l\'exercice clos');
		$this->assertEquals($before, $this->getLines($eFinancialYear), $label.' : les lignes de l\'exercice clos');
		$this->assertEquals($fecBefore, FecLib::generate(FinancialYearLib::getById($eFinancialYear['id'])), $label.' : l\'export FEC');

	}

	/**
	 * Engagement et trésorerie en comptabilité, avec et sans TVA, puis le livre des recettes, que la porte
	 * de l'import ferme mais que treatImport() ne lit pas.
	 */
	private function eachAccountingType(\Closure $scenario): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($scenario) {

			$accountingTypes = match($accountingMode) {
				FinancialYear::ACCOUNTING => [FinancialYear::ACCRUAL, FinancialYear::CASH],
				FinancialYear::CASH_RECEIPTS => [FinancialYear::CASH],
			};

			foreach($accountingTypes as $accountingType) {
				$scenario($this->setRegime($accountingMode, $hasVat, $accountingType));
			}

		});

	}

	/**
	 * Pose le régime du tour, rouvre 2026 qu'un tour d'avant a pu clore, et passe au tour suivant.
	 *
	 * @return string le libellé du tour, pour les messages
	 */
	private function setRegime(string $accountingMode, bool $hasVat, string $accountingType): string {

		$this->round++;

		// Sans build() : l'écran refuse de changer la tenue d'un exercice qui porte des écritures, et la
		// matrice des régimes la change sur l'exercice de la structure de référence ; la réouverture défait la
		// clôture qu'un tour d'avant a faite par l'import
		FinancialYear::model()
			->whereId($this->financialYearByYear('2026')['id'])
			->update(['accountingMode' => $accountingMode, 'accountingType' => $accountingType, 'status' => FinancialYear::OPEN]);

		FinancialYear::model()
			->whereId($this->financialYearByYear('2027')['id'])
			->update(['status' => FinancialYear::OPEN]);

		// Sans ConfigurationLib : la TVA se pose ici pour la matrice des régimes, pas comme un choix de la structure
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

		FinancialYearLib::deleteCache($this->eStructure);

		// La tâche d'un tour d'avant, que le test a servie sans la file
		\queue\TaskLib::deleteByReference(self::STRUCTURE, ImportLib::ATTACH);

		return $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA');

	}

	private function amount(int $base): float {
		return round($base * 100 + $this->round + 0.25, 2);
	}

	/** Une vente encaissée : la ligne 512 au débit, le produit au crédit. */
	private function sale(string $piece, string $date, float $amount): array {

		$value = number_format($amount, 2, ',', '');
		$number = ++$this->entry;

		return [
			'VEN|Ventes|'.$number.'|'.$date.'|51200000|Banque|||'.$piece.'|'.$date.'|zzBankAttachAi encaissement '.$piece.'|'.$value.'|0,00',
			'VEN|Ventes|'.$number.'|'.$date.'|70100000|Ventes|||'.$piece.'|'.$date.'|zzBankAttachAi vente '.$piece.'|0,00|'.$value,
		];

	}

	/** La même vente, avec la date de validation que le cabinet a portée sur ses deux lignes, vide pour une écriture non validée. */
	private function saleValidated(string $piece, string $date, float $amount, string $validDate): array {

		return array_map(
			fn(string $line) => $line.'|||'.$validDate.'||',
			$this->sale($piece, $date, $amount)
		);

	}

	/**
	 * Écrit un fichier comme la file l'écrit.
	 *
	 * @param ?bool $demande la réponse de l'étape, NULL pour un fichier d'avant l'étape
	 */
	private function import(array $entries, ?bool $demande, ?string $financialYearStatus = NULL, string $header = self::HEADER): Import {

		$eImport = $this->insertImport($entries, $demande, 'zzBankAttachAi.txt', $financialYearStatus, $header);

		$this->treat($eImport);

		return $eImport;

	}

	private function insertImport(array $entries, ?bool $demande, string $filename, ?string $financialYearStatus = NULL, string $header = self::HEADER): Import {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eImport = new Import([
			'financialYear' => $eFinancialYear,
			'filename' => $filename,
			'status' => Import::CREATED,
			'financialYearStatus' => $financialYearStatus,
			'content' => $header."\n".implode("\n", array_merge(...$entries)),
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

		return $eImport;

	}

	private function treat(Import $eImport): void {

		ImportLib::treatByTask(new \queue\Task([
			'reference' => self::STRUCTURE,
			'action' => ImportLib::TREAT,
			'element' => $eImport['id'],
			'payload' => [],
		]));

		$this->assertEquals(Import::DONE, ImportLib::getById($eImport['id'])['status'], 'le fichier est écrit');

	}

	private function getTask(): \queue\Task {

		$cTask = \queue\TaskLib::getByElements(self::STRUCTURE, ImportLib::ATTACH, [$this->financialYearByYear('2026')['id']]);

		return $cTask->empty() ? new \queue\Task() : $cTask->first();

	}

	/** La tâche que la file servirait pour cet import, qu'il l'ait poussée ou non. */
	private function createTask(Import $eImport): \queue\Task {

		return new \queue\Task([
			'reference' => self::STRUCTURE,
			'action' => ImportLib::ATTACH,
			'element' => $this->financialYearByYear('2026')['id'],
			'payload' => ['import' => $eImport['id']],
		]);

	}

	/** La réponse de l'étape et son résultat, dans un ordre fixe : les règles se relisent du JSON. */
	private function getResult(Import $eImport): array {

		$result = ImportLib::getById($eImport['id'])['rules']['rapprochement'];
		ksort($result);

		return $result;

	}

	/** La profondeur des transactions ouvertes, celle du test comprise. */
	private function getStack(): int {
		return array_sum(array_column(\ModuleModel::getTransactionStates(), 'stack'));
	}

	private function getCashflowStatus(\bank\Cashflow $eCashflow): string {

		return \bank\Cashflow::model()
			->select(['status'])
			->whereId($eCashflow['id'])
			->get()['status'];

	}

	private function getLinkedCashflows(Import $eImport): array {

		$operations = \journal\Operation::model()
			->whereImport($eImport)
			->whereAccountLabel('LIKE', \account\AccountSetting::BANK_ACCOUNT_CLASS.'%')
			->getColumn('id');

		return \journal\OperationCashflow::model()
			->select(['cashflow'])
			->whereOperation('IN', $operations)
			->getCollection()
			->getColumnCollection('cashflow')
			->getIds();

	}

	/** La ligne 512 d'une pièce du fichier, avec ce que le rapprochement peut lui écrire. */
	private function getBankLine(Import $eImport, string $piece): array {

		$eOperation = \journal\Operation::model()
			->select(['id', 'hash', 'paymentDate', 'validatedAt', 'thirdParty', 'updatedAt'])
			->whereImport($eImport)
			->whereDocument($piece)
			->whereAccountLabel('LIKE', \account\AccountSetting::BANK_ACCOUNT_CLASS.'%')
			->get();

		return [
			'id' => $eOperation['id'],
			'hash' => $eOperation['hash'],
			'paymentDate' => $eOperation['paymentDate'],
			'validatedAt' => $eOperation['validatedAt'],
			'thirdParty' => $eOperation['thirdParty']->empty() ? NULL : $eOperation['thirdParty']['id'],
			'updatedAt' => $eOperation['updatedAt'],
		];

	}

	/** Ce qu'un exercice clos garde de chaque ligne. */
	private function getLines(FinancialYear $eFinancialYear): array {

		return \journal\Operation::model()
			->select(['id', 'hash', 'paymentDate', 'updatedAt'])
			->whereFinancialYear($eFinancialYear)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id')
			->makeArray(fn(\journal\Operation $eOperation) => $eOperation->extracts(['hash', 'paymentDate', 'updatedAt']), preserveKeys: TRUE);

	}

}
?>
