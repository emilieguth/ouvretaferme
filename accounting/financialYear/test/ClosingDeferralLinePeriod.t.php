<?php
namespace financialYear;

/**
 * Les factures reçues dont les lignes portent leur propre période (BG-26) au point des charges constatées d'avance :
 * chaque ligne se reporte au prorata des jours de sa période d'après la clôture, une ligne sans période prend celle
 * de la facture, et sans l'une ni l'autre elle ne se reporte pas (`ClosingDeferralLib::getSupplierInvoices()`).
 *
 * Le décor ordinaire, à 20 %, tout en 607 : une ligne A de 100,00 HT sur 200 jours, du 99e jour avant la clôture au
 * 100e après, et une ligne B de 200,00 HT sur 400 jours, du même jour au 300e après. Posés à la main :
 * - par ligne, 100,00 × 100 / 200 = 50,00 et 200,00 × 300 / 400 = 150,00, soit 200,00 ; non assujettie, le TTC,
 *   60,00 et 180,00, soit 240,00 ;
 * - par la seule période de la facture, du 99e jour avant au 300e après, ce serait 300,00 × 300 / 400 = 225,00.
 *
 * Un fichier à part du point en trésorerie complète (`testCashAccountingDefersNoCharge()`), que `eachRegime()` ne
 * parcourt pas : il croise le mode et l'assujettissement, pas la tenue.
 *
 * Lancement : dev/test package=financialYear file=ClosingDeferralLinePeriod
 */
class ClosingDeferralLinePeriodTest extends \preaccounting\FecFixtureTest {

	const LEGAL_CATEGORY_GAEC = \structure\StructureSetting::CATEGORIE_GAEC;

	/** Les quatre régimes : à l'engagement la part de chaque ligne, du HT ou du TTC ; au livre des recettes, pas de point. */
	public function testLinePeriodsAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eInvoicing = $this->createInvoicingWithLines($this->getLinesAB(), $this->period(-99, 300));

			$check = $this->getCheck();

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $check, $label.' : pas de point au livre des recettes');
				return;
			}

			[$partA, $partB] = $hasVat ? [50.00, 150.00] : [60.00, 180.00];

			$candidate = $this->findCandidate($check['candidates'], $eInvoicing);

			$this->assertEquals(
				['cca-invoicing-'.$eInvoicing['id'], round($partA + $partB, 2), $this->dayAfterEnd(-99), $this->dayAfterEnd(300), NULL, NULL, 2],
				[$candidate['key'], $candidate['amountExcludingVat'], $candidate['periodStartDate'], $candidate['periodEndDate'], $candidate['daysDeferred'], $candidate['daysTotal'], count($candidate['periods'])],
				$label.' : une candidate pour la facture, la somme des parts de ses lignes, l\'enveloppe de ses périodes, sans compte de jours'
			);

			$this->assertEquals(
				[
					[$this->prepaid(), \journal\Operation::DEBIT, round($partA + $partB, 2), NULL],
					[$this->purchase(), \journal\Operation::CREDIT, $partA, $this->dayAfterEnd(100)],
					[$this->purchase(), \journal\Operation::CREDIT, $partB, $this->dayAfterEnd(300)],
				],
				$this->getLines($check, $eInvoicing),
				$label.' : le 486 au débit pour le tout, le compte de charge une fois par période'
			);

		});

	}

	/** En trésorerie complète, une facture reçue ne reporte aucune charge (lecture de l'article 74, a, du CGI). */
	public function testCashAccountingDefersNoCharge(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(FinancialYear::ACCOUNTING);
		$this->setAccountingType(FinancialYear::CASH);
		$this->setHasVat(TRUE);

		$eInvoicing = $this->createInvoicingWithLines($this->getLinesAB(), $this->period(-99, 300));

		$this->assertEquals(NULL, $this->findCandidate($this->getCandidates(), $eInvoicing), 'aucune charge reportée en trésorerie complète');

	}

	/**
	 * Ce qui fait la période d'une ligne : la sienne, sinon celle de la facture, sinon rien. Une ligne au-delà de la
	 * période de la facture l'emporte, une ligne finie à la clôture ne reporte rien, une ligne commencée après se
	 * reporte entière.
	 */
	public function testLinePeriodOrHeader(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		// La facture seule, comme avant : 300,00 × 300 / 400, et les jours se disent
		$eInvoicing = $this->createInvoicingWithLines([[100.00, NULL], [200.00, NULL]], $this->period(-99, 300));
		$candidate = $this->findCandidate($this->getCandidates(), $eInvoicing);

		$this->assertEquals([225.00, 300, 400, 1], [$candidate['amountExcludingVat'], $candidate['daysDeferred'], $candidate['daysTotal'], count($candidate['periods'])], 'la période de la facture pour toutes ses lignes, 300 jours sur 400');

		// B sans période prend celle de la facture : 50,00 + 150,00
		$eInvoicing = $this->createInvoicingWithLines([[100.00, $this->period(-99, 100)], [200.00, NULL]], $this->period(-99, 300));

		$this->assertEquals(200.00, $this->findCandidate($this->getCandidates(), $eInvoicing)['amountExcludingVat'], 'la ligne sans période prend celle de la facture');

		// Sans période de facture, A seule se reporte, et la facture se propose par elle
		$eInvoicing = $this->createInvoicingWithLines([[100.00, $this->period(-99, 100)], [200.00, NULL]], $this->period(NULL, NULL));
		$candidate = $this->findCandidate($this->getCandidates(), $eInvoicing);

		$this->assertEquals([300.00, 50.00, [$this->purchase() => 50.00]], [$candidate['amountTotal'], $candidate['amountExcludingVat'], $candidate['accounts']], 'sans période de facture, la ligne qui en porte une se reporte seule');

		// Aucune période nulle part
		$eInvoicing = $this->createInvoicingWithLines([[100.00, NULL], [200.00, NULL]], $this->period(NULL, NULL));

		$this->assertEquals(NULL, $this->findCandidate($this->getCandidates(), $eInvoicing), 'aucune période, rien à reporter');

		// La facture finie avant la clôture, sa ligne A au-delà : A l'emporte, B prend la période finie de la facture
		$eInvoicing = $this->createInvoicingWithLines([[100.00, $this->period(-99, 100)], [200.00, NULL]], $this->period(-99, -10));
		$candidate = $this->findCandidate($this->getCandidates(), $eInvoicing);

		$this->assertEquals([50.00, $this->dayAfterEnd(-99), $this->dayAfterEnd(100), 100, 200], [$candidate['amountExcludingVat'], $candidate['periodStartDate'], $candidate['periodEndDate'], $candidate['periods'][0]['daysDeferred'], $candidate['periods'][0]['daysTotal']], 'la période de la ligne au-delà de celle de la facture l\'emporte');
		$this->assertEquals([NULL, NULL], [$candidate['daysDeferred'], $candidate['daysTotal']], 'deux périodes sur la facture, pas de compte de jours');

		// A finie la veille de la clôture, B commencée le lendemain : B entière, l'enveloppe est la sienne
		$eInvoicing = $this->createInvoicingWithLines([[100.00, $this->period(-99, -1)], [200.00, $this->period(1, 100)]], $this->period(NULL, NULL));
		$candidate = $this->findCandidate($this->getCandidates(), $eInvoicing);

		$this->assertEquals([200.00, $this->dayAfterEnd(1), $this->dayAfterEnd(100), 1], [$candidate['amountExcludingVat'], $candidate['periodStartDate'], $candidate['periodEndDate'], count($candidate['periods'])], 'la ligne finie ne reporte rien, celle d\'après se reporte entière');

	}

	/**
	 * Une facture sans période dont la ligne A, en 607, porte la sienne et la ligne B, en 606, n'en porte pas : la
	 * facture ne reporte que A. Son import passe une écriture par compte sous la même empreinte. Une ligne s'ajoute à la
	 * main sur l'écriture de B, que rien ne reporte, et se refuse sur celle de A, que la facture reporte déjà.
	 */
	public function testManualRowOnAccountNotDeferred(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eFinancialYear = $this->getFinancialYear();
			$eInvoicing = $this->createInvoicingWithLines([[100.00, $this->period(-99, 100)], [200.00, NULL, '606']], $this->period(NULL, NULL));

			$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
			$eOperationA = $this->createOperation($hash, self::ACCOUNT_PURCHASE, $hasVat ? 100.00 : 120.00, $eInvoicing['number']);
			$eOperationB = $this->createOperation($hash, '606', $hasVat ? 200.00 : 240.00, $eInvoicing['number']);
			\invoicing\InvoicingLib::updateAccountingHash($eInvoicing, $hash);

			$check = $this->getCheck();

			$input = fn(\journal\Operation $eOperation) => [
				'manual' => [0 => '1'],
				'family' => [0 => ClosingDeferralLib::FAMILY_CHARGE],
				'operation' => [0 => (string)$eOperation['id']],
				'endDate' => [0 => $this->dayAfterEnd(100)],
				'amount' => [0 => '10'],
			];

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([[], []], [$check, ClosingDeferralLib::getManualRows($eFinancialYear, $input($eOperationB), [])], $label.' : ni point ni ligne saisie au livre des recettes');
				return;
			}

			$this->assertEquals([$this->purchase()], array_map(strval(...), array_keys($this->findCandidate($check['candidates'], $eInvoicing)['accounts'])), $label.' : la facture ne reporte que le compte de A');

			$fw = new \FailWatch();
			$manualCandidates = ClosingDeferralLib::getManualCandidates($eFinancialYear, ClosingDeferralLib::getManualRows($eFinancialYear, $input($eOperationB), $check['candidates']), isPreview: FALSE);

			$this->assertEquals([TRUE, 1, $eOperationB['id']], [$fw->ok(), count($manualCandidates), $manualCandidates[0]['eOperation']['id'] ?? NULL], $label.' : la ligne sur l\'écriture de B s\'ajoute');

			$fw = new \FailWatch();
			$manualCandidates = ClosingDeferralLib::getManualCandidates($eFinancialYear, ClosingDeferralLib::getManualRows($eFinancialYear, $input($eOperationA), $check['candidates']), isPreview: FALSE);

			$this->assertEquals([TRUE, []], [$fw->has('Reconciliation::deferralOperationProposed'), $manualCandidates], $label.' : la ligne sur l\'écriture de A se refuse');

		});

	}

	/**
	 * Une ligne avec période et une ligne sans période sur le même compte, que l'import passe en une seule écriture :
	 * la facture cochée prend la ligne avec période, et la ligne saisie se calcule sur ce qui reste de l'écriture.
	 */
	public function testManualRowOnSharedOperation(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eFinancialYear = $this->getFinancialYear();
			$eInvoicing = $this->createInvoicingWithLines([[100.00, $this->period(-99, 100)], [200.00, NULL]], $this->period(NULL, NULL));

			$amountA = $hasVat ? 100.00 : 120.00;
			$amountB = $hasVat ? 200.00 : 240.00;

			$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
			$eOperation = $this->createOperation($hash, self::ACCOUNT_PURCHASE, $amountA + $amountB, $eInvoicing['number']);
			\invoicing\InvoicingLib::updateAccountingHash($eInvoicing, $hash);

			$input = [
				'manual' => [0 => '1'],
				'family' => [0 => ClosingDeferralLib::FAMILY_CHARGE],
				'operation' => [0 => (string)$eOperation['id']],
				'endDate' => [0 => $this->dayAfterEnd(100)],
			];

			$check = $this->getCheck();

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([[], []], [$check, ClosingDeferralLib::getManualRows($eFinancialYear, $input, [])], $label.' : ni point ni ligne saisie au livre des recettes');
				return;
			}

			$candidate = $this->findCandidate($check['candidates'], $eInvoicing);
			$partA = round($amountA * 100 / 200, 2);

			$this->assertEquals($partA, $candidate['amountExcludingVat'], $label.' : la facture reporte la part de A, 100 jours sur 200');

			$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input, $check['candidates']);

			$daysTotal = (int)round((strtotime($this->dayAfterEnd(100)) - strtotime($eFinancialYear['startDate'])) / 86400) + 1;
			$partB = round($amountB * 100 / $daysTotal, 2);

			$this->assertEquals([$amountB, $partB], [$rows[0]['base'], $rows[0]['amount']], $label.' : la ligne saisie se calcule sur ce que la facture laisse, B');

			$fw = new \FailWatch();
			$manualCandidates = ClosingDeferralLib::getManualCandidates($eFinancialYear, $rows, isPreview: FALSE);

			$this->assertEquals([TRUE, 1], [$fw->ok(), count($manualCandidates)], $label.' : la ligne saisie se construit');

			$debit = array_sum(array_column(array_filter(
				ClosingDeferralLib::getEntryLines(ClosingDeferralLib::getSelected($check['candidates'], $manualCandidates), $this->getAccountPlan(), $eFinancialYear),
				fn($line) => $line['document'] === $eInvoicing['number'] and $line['accountLabel'] === $this->prepaid()
			), 'amount'));

			$this->assertEquals(round($partA + $partB, 2), round($debit, 2), $label.' : le 486 porte la part de A et celle de B, une fois chacune');

			// Au-delà de ce que la facture laisse, la part se refuse
			$fw = new \FailWatch();
			$manualCandidates = ClosingDeferralLib::getManualCandidates($eFinancialYear, ClosingDeferralLib::getManualRows($eFinancialYear, $input + ['amount' => [0 => (string)($amountB + 0.01)]], $check['candidates']), isPreview: FALSE);

			$this->assertEquals([TRUE, []], [$fw->has('Reconciliation::deferralAmountLeft'), $manualCandidates], $label.' : une part au-delà du reste refusée');

		});

	}

	/**
	 * Deux lignes saisies sur la même écriture se partagent ce que la pièce cochée en laisse, dans l'ordre de l'écran : la
	 * charge ne se constate d'avance qu'une fois (PCG 1214-48). Une part saisie prend sa part, une part laissée vide prend
	 * tout le reste, au prorata de ce reste (arbitrage du 2026-12-07). La ligne qui arrive sur un reste nul se refuse sur
	 * son écriture, celle dont la part saisie dépasse le reste sur sa part. Décochée, la pièce laisse toute l'écriture.
	 *
	 * Les chiffres, posés à la main. La période courte va du 16e jour avant la clôture au 15e après : 32 jours, dont 15
	 * après. Reste de l'écriture : 200,00 (pièce cochée, TVA), 240,00 (cochée, sans TVA), 300,00 (décochée, TVA), 360,00
	 * (décochée, sans TVA). Une part vide sur tout le reste : 200 × 15 / 32 = 93,75 ; 240 → 112,50 ; 300 → 140,625, soit
	 * 140,63 ; 360 → 168,75. La moitié saisie, puis une part vide sur l'autre moitié : 100 × 15 / 32 = 46,875, soit
	 * 46,88 ; 120 → 56,25 ; 150 → 70,3125, soit 70,31 ; 180 → 84,375, soit 84,38. La part entière saisie, puis une part
	 * vide sur ce qu'elle laisse : 106,25 × 15 / 32 = 49,80 ; 127,50 → 59,77 ; 159,37 → 74,70 ; 191,25 → 89,65.
	 */
	public function testManualRowsCumulatedOnSharedOperation(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eFinancialYear = $this->getFinancialYear();
			$eInvoicing = $this->createInvoicingWithLines([[100.00, $this->period(-99, 100)], [200.00, NULL]], $this->period(NULL, NULL));

			$amountA = $hasVat ? 100.00 : 120.00;
			$amountB = $hasVat ? 200.00 : 240.00;

			$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
			$eOperation = $this->createOperation($hash, self::ACCOUNT_PURCHASE, $amountA + $amountB, $eInvoicing['number']);
			\invoicing\InvoicingLib::updateAccountingHash($eInvoicing, $hash);

			// Deux lignes sur l'écriture, d'index 4 puis 1 : l'ordre de l'écran n'est pas l'ordre des index. Une part à '' est
			// laissée vide ; `amountComputed` est la copie qu'un aperçu rend avec une part calculée.
			$input = fn(string $first, string $second, string $computedFirst = '') => [
				'manual' => [4 => '1', 1 => '1'],
				'family' => [4 => ClosingDeferralLib::FAMILY_CHARGE, 1 => ClosingDeferralLib::FAMILY_CHARGE],
				'operation' => [4 => (string)$eOperation['id'], 1 => (string)$eOperation['id']],
				'startDate' => [4 => $this->dayAfterEnd(-16), 1 => $this->dayAfterEnd(-16)],
				'endDate' => [4 => $this->dayAfterEnd(15), 1 => $this->dayAfterEnd(15)],
				'amount' => [4 => $first, 1 => $second],
				'amountComputed' => [4 => $computedFirst, 1 => ''],
			];

			$check = $this->getCheck();

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([[], []], [$check, ClosingDeferralLib::getManualRows($eFinancialYear, $input('10', '10'), [])], $label.' : ni point ni ligne saisie au livre des recettes');
				return;
			}

			$partA = round($amountA * 100 / 200, 2);

			// Le reste, la part vide sur tout le reste, la moitié saisie puis la part vide sur l'autre moitié
			$cases = [
				'pièce cochée' => [$check['candidates'], $partA, $hasVat ? [200.00, 93.75, 100.00, 46.88, 49.80] : [240.00, 112.50, 120.00, 56.25, 59.77]],
				'pièce décochée' => [ClosingDeferralLib::applySelection($check['candidates'], []), 0.0, $hasVat ? [300.00, 140.63, 150.00, 70.31, 74.70] : [360.00, 168.75, 180.00, 84.38, 89.65]],
			];

			foreach($cases as $case => [$candidates, $partPiece, [$base, $whole, $half, $halfRest, $wholeRest]]) {

				$label2 = $label.', '.$case;

				$first = round($base * 0.6, 2);

				$scenarios = [
					// [première part, seconde part, copie calculée de la première, bases attendues, refus attendus, parts construites]
					'la même part saisie deux fois' => [(string)$first, (string)$first, '', [$base, round($base - $first, 2)], ['Reconciliation::deferralAmountShared amount[1]'], [$first]],
					'une seconde part saisie un centime au-delà du reste' => [(string)$first, (string)round($base - $first + 0.01, 2), '', [$base, round($base - $first, 2)], ['Reconciliation::deferralAmountShared amount[1]'], [$first]],
					'deux parts saisies qui font juste le reste' => [(string)$first, (string)round($base - $first, 2), '', [$base, round($base - $first, 2)], [], [$first, round($base - $first, 2)]],
					'deux parts vides sur une période courte' => ['', '', '', [$base, 0.0], ['Reconciliation::deferralOperationTaken operation[1]'], [$whole]],
					'une part vide puis une part saisie' => ['', '10', '', [$base, 0.0], ['Reconciliation::deferralOperationTaken operation[1]'], [$whole]],
					'la moitié saisie puis une part vide' => [(string)$half, '', '', [$base, $half], [], [$half, $halfRest]],
					'la part calculée rendue par l\'aperçu, puis une part vide' => [(string)$whole, '', (string)$whole, [$base, 0.0], ['Reconciliation::deferralOperationTaken operation[1]'], [$whole]],
				];

				foreach($scenarios as $scenario => [$amountFirst, $amountSecond, $computedFirst, $bases, $refusals, $parts]) {

					$fw = new \FailWatch();
					$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input($amountFirst, $amountSecond, $computedFirst), $candidates);
					$manualCandidates = ClosingDeferralLib::getManualCandidates($eFinancialYear, $rows, isPreview: FALSE);

					$this->assertEquals(
						[$bases, $refusals, $parts],
						[[$rows[4]['base'], $rows[1]['base']], array_map(fn(array $fail) => $fail[1].' '.$fail[3], $fw->get()), array_column($manualCandidates, 'amountExcludingVat')],
						$label2.', '.$scenario.' : le reste de chaque ligne, les refus, les parts construites'
					);

					$debit = array_sum(array_column(array_filter(
						ClosingDeferralLib::getEntryLines(ClosingDeferralLib::getSelected($candidates, $manualCandidates), $this->getAccountPlan(), $eFinancialYear),
						fn($line) => $line['document'] === $eInvoicing['number'] and $line['accountLabel'] === $this->prepaid()
					), 'amount'));

					$this->assertEquals(round($partPiece + array_sum($parts), 2), round($debit, 2), $label2.', '.$scenario.' : le 486 ne porte l\'écriture qu\'une fois');

				}

				// La part calculée rendue telle quelle n'a pas à rendre sa ligne de nouveau ; corrigée, elle devient une part saisie
				$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input((string)$whole, '', (string)$whole), $candidates);
				$this->assertEquals([FALSE, $whole], [$rows[4]['isFilled'], $rows[4]['amountComputed']], $label2.' : la part calculée revient à l\'identique, sa ligne ne se rend pas de nouveau');

				$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input((string)$half, '', (string)$whole), $candidates);
				$this->assertEquals([$half, NULL, TRUE, $half], [$rows[4]['amount'], $rows[4]['amountComputed'], $rows[4]['isFilled'], $rows[1]['base']], $label2.' : la part calculée corrigée devient une part saisie, sa ligne revient sans copie, la ligne d\'après a l\'autre moitié');

				// Le geste entier : calculée, corrigée, puis ramenée à la valeur calculée, la ligne revenue sans copie. La part
				// reste saisie et ne prend que sa valeur : 200 − 93,75 = 106,25, × 15 / 32 = 49,80 ; 240 − 112,50 → 59,77 ;
				// 300 − 140,63 = 159,37 → 74,70 ; 360 − 168,75 → 89,65.
				$fw = new \FailWatch();
				$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input((string)$whole, '', ''), $candidates);
				$manualCandidates = ClosingDeferralLib::getManualCandidates($eFinancialYear, $rows, isPreview: FALSE);

				$this->assertEquals(
					[[$base, round($base - $whole, 2)], [], [$whole, $wholeRest]],
					[[$rows[4]['base'], $rows[1]['base']], array_map(fn(array $fail) => $fail[1].' '.$fail[3], $fw->get()), array_column($manualCandidates, 'amountExcludingVat')],
					$label2.' : la part ramenée à la valeur calculée reste saisie, la ligne d\'après se calcule sur le reste'
				);

			}

		});

	}

	/**
	 * Une remise sur la période reportée, seule sur son compte : la facture cochée la prend, en négatif, et son écriture,
	 * positive, ne laisse rien à saisir.
	 */
	public function testManualRowOnDiscountOperation(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eFinancialYear = $this->getFinancialYear();
			$eInvoicing = $this->createInvoicingWithLines([[100.00, $this->period(-99, 100)], [-20.00, $this->period(-99, 100), '606']], $this->period(NULL, NULL));

			$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
			$this->createOperation($hash, self::ACCOUNT_PURCHASE, $hasVat ? 100.00 : 120.00, $eInvoicing['number']);
			$eOperationDiscount = $this->createOperation($hash, '606', $hasVat ? 20.00 : 24.00, $eInvoicing['number']);
			\invoicing\InvoicingLib::updateAccountingHash($eInvoicing, $hash);

			$input = [
				'manual' => [0 => '1'],
				'family' => [0 => ClosingDeferralLib::FAMILY_CHARGE],
				'operation' => [0 => (string)$eOperationDiscount['id']],
				'endDate' => [0 => $this->dayAfterEnd(100)],
				'amount' => [0 => '5'],
			];

			$check = $this->getCheck();

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([[], []], [$check, ClosingDeferralLib::getManualRows($eFinancialYear, $input, [])], $label.' : ni point ni ligne saisie au livre des recettes');
				return;
			}

			$fw = new \FailWatch();
			$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input, $check['candidates']);
			$manualCandidates = ClosingDeferralLib::getManualCandidates($eFinancialYear, $rows, isPreview: FALSE);

			$this->assertEquals([0.0, TRUE, []], [$rows[0]['base'], $fw->has('Reconciliation::deferralOperationProposed'), $manualCandidates], $label.' : la remise prise par la facture cochée, rien ne reste sur son écriture');

		});

	}

	/** Une écriture de charge de l'exercice sous une empreinte donnée, comme l'import la passe. Sans build() : le décor pose ce qu'un import aurait écrit, aucun formulaire ne la saisit. */
	private function createOperation(string $hash, string $accountNumber, float $amount, string $document): \journal\Operation {

		$eFinancialYear = $this->getFinancialYear();

		$eOperation = \journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => $hash,
			'accountNumber' => $accountNumber,
			'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => 'TEST '.$document,
			'document' => $document,
			'amount' => $amount,
			'type' => \journal\Operation::DEBIT,
			'vatRate' => 0,
		]);

		return \journal\OperationLib::getById($eOperation['id']);

	}

	/**
	 * Une ligne sans compte se montre sans compte, pour que la structure la saisisse à la main, et n'entre pas dans
	 * l'écriture : 100,00 × 100 / 200 = 50,00 en 607, 200,00 × 300 / 400 = 150,00 sans compte.
	 */
	public function testPartWithoutAccountIsShown(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eInvoicing = $this->createInvoicingWithLines([[100.00, $this->period(-99, 100)], [200.00, $this->period(-99, 300), NULL]], $this->period(-99, 300));
		$check = $this->getCheck();
		$candidate = $this->findCandidate($check['candidates'], $eInvoicing);

		$this->assertEquals([200.00, [$this->purchase() => 50.00, '' => 150.00]], [$candidate['amountExcludingVat'], $candidate['accounts']], 'la part sans compte se montre');
		$this->assertEquals([], $this->getLines($check, $eInvoicing), 'et la facture n\'entre pas dans l\'écriture');

	}

	/**
	 * Des lignes qui s'annulent sur une période n'y reportent rien : 100,00 en 607 et une remise de 100,00 en 6063 sur
	 * A, 200,00 en 607 sur B. Seule B se reporte, 200,00 × 300 / 400 = 150,00. Sans B, la facture n'est pas proposée.
	 */
	public function testPeriodCancelledOut(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eInvoicing = $this->createInvoicingWithLines([[100.00, $this->period(-99, 100)], [-100.00, $this->period(-99, 100), '6063'], [200.00, $this->period(-99, 300)]], $this->period(-99, 300));
		$candidate = $this->findCandidate($this->getCandidates(), $eInvoicing);

		$this->assertEquals([150.00, [[$this->dayAfterEnd(-99), $this->dayAfterEnd(300)]], [$this->purchase() => 150.00]], [$candidate['amountExcludingVat'], array_map(fn(array $period) => [$period['periodStartDate'], $period['periodEndDate']], $candidate['periods']), $candidate['accounts']], 'la période qui s\'annule ne se reporte pas');

		$eInvoicing = $this->createInvoicingWithLines([[100.00, $this->period(-99, 100)], [-100.00, $this->period(-99, 100), '6063'], [50.00, NULL]], $this->period(NULL, NULL));

		$this->assertEquals(NULL, $this->findCandidate($this->getCandidates(), $eInvoicing), 'rien à reporter, la facture n\'est pas proposée');

	}

	/**
	 * Un avoir à deux périodes vaut en négatif, période par période. Une remise de 40,00 HT sur une autre période
	 * que l'abonnement de 200,00 HT : 200,00 × 100 / 200 = 100,00 et −40,00 × 300 / 400 = −30,00, soit 70,00, et la
	 * ligne de la remise passe au sens contraire.
	 */
	public function testCreditNoteAndDiscount(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eInvoicing = $this->createInvoicingWithLines($this->getLinesAB(), $this->period(-99, 300) + ['type' => 381]);
		$check = $this->getCheck();
		$candidate = $this->findCandidate($check['candidates'], $eInvoicing);

		$this->assertEquals([-300.00, -200.00, [-50.00, -150.00]], [$candidate['amountTotal'], $candidate['amountExcludingVat'], array_column($candidate['periods'], 'amountExcludingVat')], 'l\'avoir en négatif, période par période');
		$this->assertEquals(
			[
				[$this->prepaid(), \journal\Operation::CREDIT, 200.00, NULL],
				[$this->purchase(), \journal\Operation::DEBIT, 50.00, $this->dayAfterEnd(100)],
				[$this->purchase(), \journal\Operation::DEBIT, 150.00, $this->dayAfterEnd(300)],
			],
			$this->getLines($check, $eInvoicing),
			'les lignes de l\'avoir du côté opposé'
		);

		$eInvoicing = $this->createInvoicingWithLines([[200.00, $this->period(-99, 100)], [-40.00, $this->period(-99, 300)]], $this->period(-99, 300));
		$check = $this->getCheck();

		$this->assertEquals(70.00, $this->findCandidate($check['candidates'], $eInvoicing)['amountExcludingVat'], 'la remise retire sa part de sa période');
		$this->assertEquals(
			[
				[$this->prepaid(), \journal\Operation::DEBIT, 70.00, NULL],
				[$this->purchase(), \journal\Operation::CREDIT, 100.00, $this->dayAfterEnd(100)],
				[$this->purchase(), \journal\Operation::DEBIT, 30.00, $this->dayAfterEnd(300)],
			],
			$this->getLines($check, $eInvoicing),
			'la part de la remise au sens contraire'
		);

	}

	/**
	 * L'écriture passée : un report par ligne de charge, chacun sur la période de sa ligne. Le point relu propose la
	 * facture une fois, cochée, sans rien de divergent ; la facture disparue revient de ses reports, ses deux parts du
	 * même compte gardées, et se réécrit à l'identique.
	 */
	public function testWriteKeepsLinePeriods(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eFinancialYear = $this->getFinancialYear();

		$eInvoicing = $this->createInvoicingWithLines($this->getLinesAB(), $this->period(-99, 300));

		$check = $this->getCheck();
		$check = ClosingDeferralLib::getEntryData(ClosingDeferralLib::applySelection($check['candidates'], ['cca-invoicing-'.$eInvoicing['id']]), [], $check['cOperationWritten'], $this->getAccountPlan(), $eFinancialYear) + $check;

		$this->write(ClosingDeferralLib::applySelection($check['candidates'], ['cca-invoicing-'.$eInvoicing['id']]));

		$this->assertEquals([
			[$this->dayAfterEnd(-99), $this->dayAfterEnd(100), 50.00],
			[$this->dayAfterEnd(-99), $this->dayAfterEnd(300), 150.00],
		], $this->getDeferrals($eFinancialYear), 'un report par ligne de charge, sur la période de sa ligne');

		$check = $this->getCheck();
		$candidate = $this->findCandidate($check['candidates'], $eInvoicing);

		$this->assertEquals([TRUE, [], FALSE, 200.00], [$candidate['isChecked'], $check['manualCandidates'], $check['isDiverging'], $check['amount']], 'relue, la facture est cochée une fois, ni saisie ni divergente');

		// La facture disparue revient de ses reports, sous sa pièce
		\invoicing\Line::model()->whereInvoicing($eInvoicing)->delete();
		\invoicing\Invoicing::model()->delete($eInvoicing);

		$check = $this->getCheck();
		$written = array_values(array_filter($check['candidates'], fn($candidate) => $candidate['document'] === $eInvoicing['number']));

		$this->assertEquals([1, ClosingDeferralLib::SOURCE_DEFERRAL, [$this->purchase() => 200.00], 2, FALSE], [count($written), $written[0]['source'], $written[0]['accounts'], count($written[0]['periods']), $check['isDiverging']], 'relue de ses reports, avec ses deux parts du même compte');

		$this->write($check['candidates']);

		$this->assertEquals([
			[$this->dayAfterEnd(-99), $this->dayAfterEnd(100), 50.00],
			[$this->dayAfterEnd(-99), $this->dayAfterEnd(300), 150.00],
		], $this->getDeferrals($eFinancialYear), 'réécrite, chaque report garde sa période');

	}

	/**
	 * Une facture reçue et une vente sous le même numéro : chaque pièce ne pose ses reports que sur les comptes de sa
	 * classe, la charge sur le 607, le produit sur le 707, jamais l'un sur l'autre.
	 */
	public function testDeferralsFollowTheFamily(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eFinancialYear = $this->getFinancialYear();

		$this->write([
			$this->candidate(ClosingDeferralLib::FAMILY_CHARGE, ClosingDeferralLib::SOURCE_INVOICING, [$this->purchase() => 10.00]),
			$this->candidate(ClosingDeferralLib::FAMILY_PRODUCT, ClosingDeferralLib::SOURCE_SALE, [\account\AccountLabelLib::pad(self::ACCOUNT_SALE) => 20.00]),
		]);

		$cDeferral = \journal\DeferralLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals(
			[[\journal\Deferral::CHARGE, $this->purchase(), 10.00], [\journal\Deferral::PRODUCT, \account\AccountLabelLib::pad(self::ACCOUNT_SALE), 20.00]],
			array_map(fn($eDeferral) => [$eDeferral['type'], $eDeferral['operation']['accountLabel'], $eDeferral['amount']], array_values($cDeferral->getArrayCopy())),
			'deux reports, chacun sur le compte de sa famille'
		);

	}

	/**
	 * Deux exercices qui se suivent, 1930 et 1931. Une facture du 30/06/1930 porte une ligne A de 365,00 HT sur un
	 * an, du 01/07/1930 au 30/06/1931, et une ligne B de 731,00 HT sur deux ans, jusqu'au 30/06/1932. En 1930, A reporte
	 * 365,00 × 181 / 365 = 181,00 et B 731,00 × 547 / 731 = 547,00. En 1931, seule B déborde encore : 547,00 × 182 /
	 * 547 = 182,00. Un report posé sur la période de la facture entière aurait reproposé A, pour 181,00 × 182 / 547.
	 */
	public function testRemainderNextYear(): void {

		$cFinancialYear = $this->createYears([1930, 1931]);

		try {

			$eStructure = $this->getStructureAccounting();

			$eInvoicing = $this->createInvoicingWithLines([
				[365.00, ['1930-07-01', '1931-06-30']],
				[731.00, ['1930-07-01', '1932-06-30']],
			], ['date' => '1930-06-30', 'periodStartDate' => '1930-07-01', 'periodEndDate' => '1932-06-30']);

			$candidate = $this->findCandidate(ClosingDeferralLib::getCandidates($eStructure, $cFinancialYear[1930], \account\AccountLib::deferred($eStructure, $cFinancialYear[1930])), $eInvoicing);

			$this->assertEquals([728.00, [181.00, 547.00]], [$candidate['amountExcludingVat'], array_column($candidate['periods'], 'amountExcludingVat')], '1930 : 181,00 et 547,00');

			$this->writeFor($cFinancialYear[1930], [$candidate]);

			$this->assertEquals([
				['1930-07-01', '1931-06-30', 181.00],
				['1930-07-01', '1932-06-30', 547.00],
			], $this->getDeferrals($cFinancialYear[1930]), 'chaque report sur la période de sa ligne');

			$candidates = ClosingDeferralLib::getCandidates($eStructure, $cFinancialYear[1931], \account\AccountLib::deferred($eStructure, $cFinancialYear[1931]));

			$this->assertEquals(
				[[ClosingDeferralLib::SOURCE_DEFERRAL, '1932-06-30', 182.00]],
				array_map(fn($candidate) => [$candidate['source'], $candidate['periodEndDate'], $candidate['amountExcludingVat']], $candidates),
				'1931 : seule la part de B déborde encore, 182 jours sur 547'
			);

		} finally {
			$this->deleteYears($cFinancialYear);
		}

	}

	/**
	 * Deux parts d'une même facture qui débordent deux clôtures, chacune relue de son report. La facture du 30/06/1930
	 * porte une ligne A de 365,00 HT jusqu'au 31/12/1932, 915 jours, et une ligne B de 731,00 HT jusqu'au 30/06/1933,
	 * 1 096 jours. En 1930, A reporte 365,00 × 731 / 915 = 291,60 et B 731,00 × 912 / 1 096 = 608,28. En 1931, deux
	 * reports relus de la même pièce : 291,60 × 366 / 731 = 146,00 et 608,28 × 547 / 912 = 364,83, écrits chacun sur sa
	 * période et pour sa part, autant de reports que de candidates, leur somme au 486. En 1932, seule B déborde
	 * encore : 364,83 × 181 / 547 = 120,72.
	 */
	public function testRemaindersOfOneDocumentKeepTheirShare(): void {

		$cFinancialYear = $this->createYears([1930, 1931, 1932]);

		try {

			$eStructure = $this->getStructureAccounting();

			$this->createInvoicingWithLines([
				[365.00, ['1930-07-01', '1932-12-31']],
				[731.00, ['1930-07-01', '1933-06-30']],
			], ['date' => '1930-06-30', 'periodStartDate' => '1930-07-01', 'periodEndDate' => '1933-06-30']);

			$getCandidates = fn(int $year) => ClosingDeferralLib::getCandidates($eStructure, $cFinancialYear[$year], \account\AccountLib::deferred($eStructure, $cFinancialYear[$year]));

			$this->writeFor($cFinancialYear[1930], $getCandidates(1930));

			$candidates = $getCandidates(1931);

			$this->assertEquals([146.00, 364.83], array_column($candidates, 'amountExcludingVat'), '1931 : deux reports relus de la même pièce');

			$this->writeFor($cFinancialYear[1931], $candidates);

			$this->assertEquals([
				['1930-07-01', '1932-12-31', 146.00],
				['1930-07-01', '1933-06-30', 364.83],
			], $this->getDeferrals($cFinancialYear[1931]), '1931 : un report par candidate, chacun sur sa période et pour sa part');

			$this->assertEquals(510.83, $this->getPrepaid($cFinancialYear[1931]), '1931 : le 486 porte la somme des reports');

			$this->assertEquals(
				[[ClosingDeferralLib::SOURCE_DEFERRAL, '1933-06-30', 120.72]],
				array_map(fn($candidate) => [$candidate['source'], $candidate['periodEndDate'], $candidate['amountExcludingVat']], $getCandidates(1932)),
				'1932 : seule la part de B déborde encore, 181 jours sur 547'
			);

		} finally {
			$this->deleteYears($cFinancialYear);
		}

	}

	/** Des exercices civils qui se suivent, à l'engagement, pour un report d'une année sur l'autre. */
	private function createYears(array $years): \Collection {

		$eUser = \user\User::model()
			->select(['id'])
			->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
			->get();

		\user\ConnectionLib::setOnline($eUser);

		$this->setHasVat(TRUE);

		$cFinancialYear = new \Collection();

		foreach($years as $year) {

			$eFinancialYear = FinancialYearLib::initializeFirst($this->eStructure, [
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE,
				'accountingMode' => FinancialYear::ACCOUNTING,
				'accountingType' => FinancialYear::ACCRUAL,
				'plan' => FinancialYear::AGRICULTURAL,
				'legalCategory' => self::LEGAL_CATEGORY_GAEC,
			], origin: 'onboarding');

			$cFinancialYear[$year] = FinancialYear::model()->select(FinancialYear::getSelection())->whereId($eFinancialYear['id'])->get();

		}

		return $cFinancialYear;

	}

	private function deleteYears(\Collection $cFinancialYear): void {

		\journal\Deferral::model()->whereFinancialYear('IN', $cFinancialYear)->delete();
		\journal\Operation::model()->whereFinancialYear('IN', $cFinancialYear)->delete();
		Reconciliation::model()->whereFinancialYear('IN', $cFinancialYear)->delete();
		FinancialYear::model()->whereId('IN', $cFinancialYear)->delete();
		FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Le solde débiteur du 486 que l'exercice a écrit. */
	private function getPrepaid(FinancialYear $eFinancialYear): float {

		$cOperation = \journal\Operation::model()
			->select(['type', 'amount'])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel($this->prepaid())
			->getCollection();

		$sum = 0.0;

		foreach($cOperation as $eOperation) {
			$sum = round($sum + (($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount']), 2);
		}

		return $sum;

	}

	/** Les lignes A et B du décor ordinaire. */
	private function getLinesAB(): array {

		return [
			[100.00, $this->period(-99, 100)],
			[200.00, $this->period(-99, 300)],
		];

	}

	/** Une période comptée en jours depuis le dernier de l'exercice, ou aucune. */
	private function period(?int $start, ?int $end): array {

		if($start === NULL) {
			return ['periodStartDate' => NULL, 'periodEndDate' => NULL];
		}

		return ['periodStartDate' => $this->dayAfterEnd($start), 'periodEndDate' => $this->dayAfterEnd($end)];

	}

	/**
	 * Une facture reçue à 20 %, datée de dix jours avant la clôture sauf mention, dont chaque ligne porte son HT, sa
	 * période, ou NULL, et son compte, 607 sauf mention. Sans build() : la réception pose les deux colonnes ensemble, le
	 * décor les écrit.
	 *
	 * @param list<array{0: float, 1: ?array, 2?: ?string}> $lines
	 */
	private function createInvoicingWithLines(array $lines, array $properties): \invoicing\Invoicing {

		$amountExcludingVat = round(array_sum(array_column($lines, 0)), 2);

		$eInvoicing = $this->createInvoicingIn(round($amountExcludingVat * 1.2, 2), 20.0, $properties + ['date' => $this->dayAfterEnd(-10)]);

		// Sans LineLib::delete() : les lignes du décor sont remplacées, rien d'autre n'en dépend
		\invoicing\Line::model()->whereInvoicing($eInvoicing)->delete();

		foreach($lines as $position => $line) {

			[$amount, $period] = $line;
			$accountNumber = array_key_exists(2, $line) ? $line[2] : self::ACCOUNT_PURCHASE;

			[$startDate, $endDate] = ($period === NULL) ? [NULL, NULL] : array_values($period);

			\invoicing\LineLib::createIgnore(new \invoicing\Line([
				'invoicing' => $eInvoicing,
				'identifier' => (string)($position + 1),
				'name' => 'Ligne '.($position + 1),
				'description' => '',
				'netPriceExcludingVat' => $amount,
				'netPriceIncludingVat' => round($amount * 1.2, 2),
				'vatRate' => 20.0,
				'accountNumber' => $accountNumber,
				'periodStartDate' => $startDate,
				'periodEndDate' => $endDate,
			]));

		}

		return $eInvoicing;

	}

	/** Une candidate posée à la main sous une pièce que les deux familles partagent. */
	private function candidate(string $family, string $source, array $accounts): array {

		$amount = round(array_sum($accounts), 2);

		$candidate = [
			'family' => $family,
			'source' => $source,
			'id' => 1,
			'eInvoicing' => ($source === ClosingDeferralLib::SOURCE_INVOICING) ? new \invoicing\Invoicing(['seller' => $this->getThirdParty()]) : new \invoicing\Invoicing(),
			'eSale' => ($source === ClosingDeferralLib::SOURCE_SALE) ? new \selling\Sale(['customer' => new \selling\Customer(['thirdParty' => $this->getThirdParty()])]) : new \selling\Sale(),
			'eDeferral' => new \journal\Deferral(),
			'eOperation' => new \journal\Operation(),
			'name' => 'Coopérative du décor',
			'document' => 'F-MEME-NUMERO',
			'documentDate' => $this->dayAfterEnd(-10),
			'deliveredAt' => ($source === ClosingDeferralLib::SOURCE_SALE) ? $this->dayAfterEnd(10) : NULL,
			'periodStartDate' => ($source === ClosingDeferralLib::SOURCE_SALE) ? NULL : $this->dayAfterEnd(-9),
			'periodEndDate' => ($source === ClosingDeferralLib::SOURCE_SALE) ? NULL : $this->dayAfterEnd(20),
			'daysDeferred' => NULL,
			'daysTotal' => NULL,
			'periods' => NULL,
			'amountTotal' => $amount,
			'amountExcludingVat' => $amount,
			'accounts' => $accounts,
			'isChecked' => TRUE,
			'isNew' => FALSE,
		];

		$candidate['key'] = ClosingDeferralLib::getKey($candidate);

		return $candidate;

	}

	private function findCandidate(array $candidates, \invoicing\Invoicing $eInvoicing): ?array {

		foreach($candidates as $candidate) {
			if($candidate['source'] === ClosingDeferralLib::SOURCE_INVOICING and $candidate['id'] === $eInvoicing['id']) {
				return $candidate;
			}
		}

		return NULL;

	}

	/** Les lignes d'écriture d'une facture : compte, sens, montant, et la fin de la période que la ligne porte. */
	private function getLines(array $check, \invoicing\Invoicing $eInvoicing): array {

		$lines = array_values(array_filter($check['entry'], fn($line) => $line['document'] === $eInvoicing['number']));

		return array_map(fn($line) => [$line['accountLabel'], $line['type'], $line['amount'], $line['periodEndDate']], $lines);

	}

	/** Les reports de l'exercice, par période puis montant. */
	private function getDeferrals(FinancialYear $eFinancialYear): array {

		$deferrals = array_map(fn($eDeferral) => [$eDeferral['startDate'], $eDeferral['endDate'], $eDeferral['amount']], array_values(\journal\DeferralLib::getByFinancialYear($eFinancialYear)->getArrayCopy()));

		sort($deferrals);

		return $deferrals;

	}

	private function getCandidates(): array {

		FinancialYearLib::deleteCache($this->eStructure);

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		return ClosingDeferralLib::getCandidates($eStructure, $eFinancialYear, \account\AccountLib::deferred($eStructure, $eFinancialYear));

	}

	/** Le point tel que l'écran de clôture le lit, vide là où il n'existe pas. */
	private function getCheck(): array {

		FinancialYearLib::deleteCache($this->eStructure);

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		$checks = ClosingLib::getChecks($eStructure, $eFinancialYear, ClosingLib::getChecksData($eStructure, $eFinancialYear));

		$checks = array_values(array_filter($checks, fn($check) => $check['key'] === ReconciliationLib::CHECK_DEFERRAL));

		return ($checks === []) ? [] : $checks[0];

	}

	private function getAccountPlan(): \Collection {

		return \account\AccountLib::deferred($this->getStructureAccounting(), $this->getFinancialYear());

	}

	/** Ce que fait l'action doWriteReconciliationEntry pour ce point, sur les candidates cochées. */
	private function write(array $candidates): void {

		$this->writeFor($this->getFinancialYear(), ClosingDeferralLib::getSelected($candidates, []));

	}

	private function writeFor(FinancialYear $eFinancialYear, array $selected): void {

		$cAccount = \account\AccountLib::deferred($this->getStructureAccounting(), $eFinancialYear);

		ClosingDeferralLib::writeEntry(
			$eFinancialYear,
			ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_DEFERRAL, ReconciliationLib::CHECK_DEFERRAL),
			$selected,
			ClosingDeferralLib::getEntryLines($selected, $cAccount, $eFinancialYear),
			FinancialYearUi::getReconciliationDescription(ReconciliationLib::CHECK_DEFERRAL, $eFinancialYear)
		);

	}

	private function prepaid(): string {
		return \account\AccountLabelLib::pad(\account\AccountSetting::PREPAID_EXPENSE_CLASS);
	}

	private function purchase(): string {
		return \account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE);
	}

	/** Un jour compté depuis le dernier de l'exercice : 0 est ce dernier jour, 1 le premier de l'exercice suivant. */
	private function dayAfterEnd(int $days): string {

		return date('Y-m-d', strtotime($this->getFinancialYear()['endDate'].' +'.$days.' days'));

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
