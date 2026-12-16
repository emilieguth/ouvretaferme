<?php
namespace financialYear;

/**
 * Le sens d'un compte bancaire et de la TVA sur le bilan d'entrée qui suit un livre des recettes
 * (EntryBalanceLib::getBookProposal()), décidé le 2026-11-27 : la TVA sans déclaration à reprendre n'a aucun sens
 * coché, un montant de TVA sans sens est refusé, une ligne de TVA laissée vide ne s'écrit pas, un compte bancaire
 * à découvert s'écrit au crédit du 512 et se signale avant l'ouverture, un solde positif s'écrit au débit.
 *
 * Chaque cas se joue au passage au réel et resté au micro-BA, assujetti et non assujetti pour la banque. Décor à des
 * années lointaines sur F5, la transaction du harnais annulée après chaque méthode.
 *
 * Lancement : dev/test package=financialYear file=EntryBalanceBookSense
 */
class EntryBalanceBookSenseTest extends EntryBalanceBookFixtureTest {

	const TAX_SYSTEMS = [FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::MICRO_BA];

	/**
	 * Sans déclaration annuelle à reprendre, la TVA ne coche aucun sens, et le premier rendu n'en poste pas. Saisie
	 * à 300 sans sens, elle est refusée sous son choix par son propre message, sans rien écrire ; laissée vide, elle
	 * ne s'écrit pas. Avec « L'État vous doit de la TVA », elle s'écrit au débit du 44567.
	 */
	public function testVatSense(): void {

		$this->setAdminOnline();

		$year = 1950;

		foreach(self::TAX_SYSTEMS as $taxSystem) {

			[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createScreen($year, $taxSystem, hasVat: TRUE);
			$year += 3;

			$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);
			$eOperationVat = $cOperation->find(fn($eOperation) => $eOperation['entryRule'] === EntryBalanceLib::RULE_VAT)->first() ?? new \journal\Operation();

			if($this->assertDecorPresent($eOperationVat->notEmpty(), $taxSystem.' : F5 assujettie, une ligne de TVA de l\'année du livre') === FALSE) {
				return;
			}

			$this->assertEquals([NULL, NULL], [$eOperationVat['entryProposed'], $eOperationVat['entryType']], $taxSystem.' : sans déclaration, ni montant ni sens proposés');
			$this->assertFalse(array_key_exists(EntryBalanceLib::RULE_VAT, EntryBalanceLib::getBookInput($cOperation)['type']), $taxSystem.' : le premier rendu ne poste aucun sens de TVA');

			$screen = EntryBalanceLib::getBookScreen($cOperation, $eFinancialYearPrevious, $eFinancialYearNext, EntryBalanceLib::getBookInput($cOperation));

			$this->assertEquals([EntryBalanceLib::RULE_DEBT, \account\AccountLabelLib::pad(\account\AccountSetting::VAT_DEBIT_CLASS)], [$this->findGroup($screen['groups'], EntryBalanceLib::RULE_VAT), $this->findRow($screen['groups'], EntryBalanceLib::RULE_VAT)['accountLabel']], $taxSystem.' : sans sens, le premier rendu range la TVA dans les dettes, au compte 44551');

			$input = $this->getBankInput($cOperation);
			$input['amount'][EntryBalanceLib::RULE_VAT] = '300';

			$fw = new \FailWatch();

			try {
				EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input);
				$this->assertTrue(FALSE, $taxSystem.' : une TVA sans sens est acceptée');
			} catch(\FailAction) {
				$this->assertEquals([['EntryBalance::type.empty', 'type['.EntryBalanceLib::RULE_VAT.']']], array_map(fn(array $fail) => [$fail[0], $fail[2]], $fw->format()), $taxSystem.' : une TVA sans sens est refusée sous son choix, une seule fois');
			}

			// Une veille ouverte autour du recompte voit aussi ce qu'il consigne hors de la sienne : rien d'autre que le refus.
			$fw = new \FailWatch();

			$preview = EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $input);
			$eOperationVatPreview = $this->findRow($preview['groups'], EntryBalanceLib::RULE_VAT);

			$this->assertEquals([['EntryBalance::type.empty', 'type['.EntryBalanceLib::RULE_VAT.']']], array_map(fn(array $fail) => [$fail[0], $fail[2]], $preview['fw']->format()), $taxSystem.' : le recompte rend le même refus, une seule fois');
			$this->assertEquals($preview['fw']->format(), $fw->format(), $taxSystem.' : le recompte ne consigne rien hors de sa veille');
			$this->assertEquals([NULL, NULL, FALSE], [$eOperationVatPreview['entryType'], $eOperationVatPreview['entryWritten'], $preview['isOwnerKnown']], $taxSystem.' : sans sens, la TVA n\'écrit rien et le compte de l\'exploitant reste inconnu');

			$input['type'][EntryBalanceLib::RULE_VAT] = \journal\Operation::DEBIT;

			$preview = EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $input);
			$eOperationVatPreview = $this->findRow($preview['groups'], EntryBalanceLib::RULE_VAT);

			$this->assertEquals([\journal\Operation::DEBIT, \account\AccountLabelLib::pad(\account\AccountSetting::VAT_CREDIT_CLASS), EntryBalanceLib::RULE_RECEIVABLE, ['debit' => 300.00, 'credit' => 0.00]], [$eOperationVatPreview['entryType'], $eOperationVatPreview['accountLabel'], $this->findGroup($preview['groups'], EntryBalanceLib::RULE_VAT), $eOperationVatPreview['entryWritten']], $taxSystem.' : le sens coché devient celui de l\'écran, au compte 44567, rangé en créances');

			$corrections = EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input);

			$this->openFinancialYear($eFinancialYearPrevious, $eFinancialYearNext, $corrections);

			$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), $taxSystem.' : l\'exercice ouvert est équilibré');
			$this->assertEquals([300.00, 0.00], [$this->getBalance($eFinancialYearNext, '44567'), $this->getBalance($eFinancialYearNext, '44551')], $taxSystem.' : la TVA que l\'État doit au débit du 44567');

			// La ligne de TVA laissée vide, sans sens, ne s'écrit pas.
			[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createScreen($year, $taxSystem, hasVat: TRUE);
			$year += 3;

			$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);
			$corrections = EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $this->getBankInput($cOperation));

			$this->openFinancialYear($eFinancialYearPrevious, $eFinancialYearNext, $corrections);

			$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), $taxSystem.' : l\'exercice ouvert sans TVA saisie est équilibré');
			$this->assertEquals(0, $this->countLines($eFinancialYearNext, ['44551', '44567']), $taxSystem.' : la TVA laissée vide n\'écrit aucune ligne');

		}

	}

	/**
	 * Un livre non assujetti, suivi d'un exercice au réel ou resté au micro-BA, n'a pas de ligne de TVA : le premier
	 * rendu n'en poste ni montant ni sens, le recompte ne demande aucun sens de TVA, une TVA postée à la main est
	 * refusée comme toute ligne que l'écran ne propose pas (buildCorrections()), et l'ouverture n'écrit rien au 445.
	 */
	public function testNotSubjectToVat(): void {

		$this->setAdminOnline();

		$year = 1700;

		foreach(self::TAX_SYSTEMS as $taxSystem) {

			[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createScreen($year, $taxSystem, hasVat: FALSE);
			$year += 3;

			$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);

			$this->assertEquals(0, $cOperation->find(fn($eOperation) => $eOperation['entryRule'] === EntryBalanceLib::RULE_VAT)->count(), $taxSystem.' : aucune ligne de TVA');

			$bookInput = EntryBalanceLib::getBookInput($cOperation);

			$this->assertEquals([FALSE, FALSE], [array_key_exists(EntryBalanceLib::RULE_VAT, $bookInput['type']), array_key_exists(EntryBalanceLib::RULE_VAT, $bookInput['amount'])], $taxSystem.' : le premier rendu ne poste ni montant ni sens de TVA');

			$input = $this->getBankInput($cOperation);

			$preview = EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $input);

			$this->assertEquals([[], TRUE], [$preview['fw']->format(), $this->findRow($preview['groups'], EntryBalanceLib::RULE_VAT)->empty()], $taxSystem.' : sans TVA, le recompte ne demande aucun sens et n\'affiche aucune ligne de TVA');

			$inputForged = $input;
			$inputForged['amount'][EntryBalanceLib::RULE_VAT] = '300';

			try {
				EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $inputForged);
				$this->assertTrue(FALSE, $taxSystem.' : une TVA postée à la main est acceptée');
			} catch(\NotExpectedAction) {
				$this->assertTrue(TRUE, $taxSystem.' : une TVA postée à la main est refusée, comme toute ligne que l\'écran ne propose pas');
			}

			$this->openFinancialYear($eFinancialYearPrevious, $eFinancialYearNext, EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input));

			$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), $taxSystem.' : l\'exercice ouvert est équilibré');
			$this->assertEquals(0, $this->countLines($eFinancialYearNext, ['445']), $taxSystem.' : rien au 445');

		}

	}

	/**
	 * Une TVA saisie à zéro sans sens n'est pas refusée et n'écrit rien, comme la ligne laissée vide : avant le lot, le
	 * sens coché d'office laissait passer ce zéro.
	 */
	public function testVatZeroWithoutSense(): void {

		$this->setAdminOnline();

		$year = 1840;

		foreach(self::TAX_SYSTEMS as $taxSystem) {

			[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createScreen($year, $taxSystem, hasVat: TRUE);
			$year += 3;

			$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);

			$inputEmpty = $this->getBankInput($cOperation);

			$input = $inputEmpty;
			$input['amount'][EntryBalanceLib::RULE_VAT] = '0';

			$fw = new \FailWatch();

			try {
				$corrections = EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input);
			} catch(\FailAction) {
				$corrections = NULL;
			}

			$this->assertEquals([], $fw->format(), $taxSystem.' : une TVA à zéro sans sens n\'est pas refusée');

			if($corrections === NULL) {
				continue;
			}
			$this->assertEquals(EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $inputEmpty)[EntryBalanceLib::RULE_VAT], $corrections[EntryBalanceLib::RULE_VAT], $taxSystem.' : une TVA à zéro sans sens se lit comme la ligne laissée vide');
			$this->assertEquals([], EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $input)['fw']->format(), $taxSystem.' : le recompte ne refuse pas une TVA à zéro sans sens');

			$this->openFinancialYear($eFinancialYearPrevious, $eFinancialYearNext, $corrections);

			$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), $taxSystem.' : l\'exercice ouvert avec une TVA à zéro est équilibré');
			$this->assertEquals(0, $this->countLines($eFinancialYearNext, ['44551', '44567']), $taxSystem.' : la TVA à zéro sans sens n\'écrit aucune ligne');

		}

	}

	/**
	 * Un cahier de caisse sorti au-delà de son solde, de 200 au dernier jour du livre, n'a pas de choix de sens : le
	 * premier rendu n'en poste aucun, un sens posté à la main ne change rien, il ne se signale pas comme un découvert
	 * bancaire, et il s'écrit à son solde au crédit du 531, comme avant le lot.
	 */
	public function testCashRegisterWithoutSense(): void {

		$this->setAdminOnline();

		$year = 1830;

		foreach(self::TAX_SYSTEMS as $taxSystem) {

			[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createYears($year);

			FinancialYear::model()->update($eFinancialYearNext, ['taxSystem' => $taxSystem]);
			$eFinancialYearNext['taxSystem'] = $taxSystem;

			FinancialYearLib::deleteCache($this->eStructure);

			$eRegister = $this->createRegister($year.'-03-01', 100.00, $this->createMethod());

			// Sans build(), qui borne la saisie aux jours que le cahier n'a pas encore validés depuis l'écran : le décor
			// pose une sortie au dernier jour du livre, hors de toute saisie.
			\cash\CashLib::create(new \cash\Cash([
				'register' => $eRegister,
				'date' => $year.'-12-31',
				'type' => \cash\Cash::DEBIT,
				'source' => \cash\Cash::OTHER,
				'amountIncludingVat' => 300.00,
				'description' => 'Mouvement du décor',
			]));

			$this->closePreviousYear($eFinancialYearPrevious);

			$year += 3;

			$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);
			$eOperationRegister = $cOperation->find(fn($eOperation) => $eOperation['eRegister']->is($eRegister))->first() ?? new \journal\Operation();

			if($this->assertDecorPresent($eOperationRegister->notEmpty(), $taxSystem.' : le cahier du décor dans la proposition') === FALSE) {
				return;
			}

			$key = $eOperationRegister['entryKey'];
			$bookInput = EntryBalanceLib::getBookInput($cOperation);

			$this->assertEquals([\journal\Operation::CREDIT, 200.00, NULL, FALSE], [$eOperationRegister['type'], $eOperationRegister['amount'], $eOperationRegister['entryType'], array_key_exists($key, $bookInput['type'])], $taxSystem.' : le cahier à son solde au crédit, sans sens à choisir ni posté');

			$input = array_replace_recursive($bookInput, $this->getBankInput($cOperation));
			$input['type'][$key] = \journal\Operation::DEBIT;

			$preview = EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $input);

			$this->assertEquals([[], [], ['debit' => 0.00, 'credit' => 200.00]], [$preview['fw']->format(), $preview['overdrafts'], $this->findRow($preview['groups'], $key)['entryWritten']], $taxSystem.' : le cahier au crédit ne se signale pas comme un découvert et s\'écrit à son solde, malgré le sens posté');

			// Le cahier d'un tour précédent reste ouvert sur le même compte : le 531 ouvert porte la somme des cahiers proposés.
			$balance = $cOperation
				->find(fn($eOperation) => $eOperation['eRegister']->notEmpty())
				->reduce(fn($eOperation, float $balance) => $balance + (($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount']), 0.0);

			$this->openFinancialYear($eFinancialYearPrevious, $eFinancialYearNext, EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input));

			$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), $taxSystem.' : l\'exercice ouvert est équilibré');
			$this->assertEquals(round($balance, 2), $this->getBalance($eFinancialYearNext, \account\AccountSetting::CASH_SUB_ACCOUNT_CLASS), $taxSystem.' : les cahiers au 531 à leur solde, malgré le sens posté');

		}

	}

	/**
	 * La TVA que reprend la déclaration annuelle de l'année du livre (EntryBalanceLib::getBookVat()), une branche par
	 * cas : déposée et pas payée, son dû au crédit du 44551, sinon son crédit reporté (clé 8003) au débit du 44567,
	 * le sens coché d'office et posté par le premier rendu ; déposée et néant, payée, en brouillon, ou une CA3, rien
	 * n'est repris et aucun sens n'est coché. Une CA12 qui porte un total à payer ne propose rien, même avec un
	 * crédit reporté à côté.
	 */
	public function testVatFromDeclaration(): void {

		$this->setAdminOnline();

		$year = 1870;

		$due = \vat\Ca12a_2025Lib::TOTAL_DUE_FIELD;
		$carried = \vat\Ca12a_2025Lib::CARRIED_CREDIT_FIELD;

		$cases = [
			// [libellé, formulaire, données, déposée, payée, sens et montant repris, compte]
			['CA12A déposée, TVA due', \vat\Declaration::CA12A, [$due => 840, $carried => 0], TRUE, FALSE, [\journal\Operation::CREDIT, 840.00], \account\AccountSetting::VAT_DEBIT_CLASS],
			['CA12A déposée, crédit reporté', \vat\Declaration::CA12A, [$due => 0, $carried => 520], TRUE, FALSE, [\journal\Operation::DEBIT, 520.00], \account\AccountSetting::VAT_CREDIT_CLASS],
			['CA12 déposée, crédit reporté', \vat\Declaration::CA12, [$due => 0, $carried => 310], TRUE, FALSE, [\journal\Operation::DEBIT, 310.00], \account\AccountSetting::VAT_CREDIT_CLASS],
			// CerfaLib::TOTAL_DUE_FIELD est vide pour la CA12, donc getDue() y rend zéro : une CA12 qui porte un total à
			// payer à sa ligne 56 ne propose ni montant ni sens, que l'exploitant saisit, et pas davantage quand elle
			// porte aussi un crédit reporté, son total comptant les taxes assimilées.
			['CA12 déposée, TVA due', \vat\Declaration::CA12, [$due => 840, $carried => 0], TRUE, FALSE, [NULL, NULL], NULL],
			['CA12 déposée, crédit reporté et taxes assimilées à payer', \vat\Declaration::CA12, [$due => 90, $carried => 310], TRUE, FALSE, [NULL, NULL], NULL],
			['CA12A déposée, néant', \vat\Declaration::CA12A, [$due => 0, $carried => 0], TRUE, FALSE, [NULL, NULL], NULL],
			['CA12A déposée et payée', \vat\Declaration::CA12A, [$due => 840, $carried => 0], TRUE, TRUE, [NULL, NULL], NULL],
			['CA12A en brouillon', \vat\Declaration::CA12A, [$due => 840, $carried => 0], FALSE, FALSE, [NULL, NULL], NULL],
			['CA3 déposée', \vat\Declaration::CA3, [$due => 840, $carried => 520], TRUE, FALSE, [NULL, NULL], NULL],
		];

		foreach(self::TAX_SYSTEMS as $taxSystem) {

			foreach($cases as [$case, $cerfa, $data, $isDeclared, $isPaid, $expected, $class]) {

				$label = $taxSystem.', '.$case;

				[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createScreen($year, $taxSystem, hasVat: TRUE);
				$year += 3;

				$this->createDeclaration($eFinancialYearPrevious, $cerfa, $data, $isDeclared, $isPaid);

				$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);
				$eOperationVat = $cOperation->find(fn($eOperation) => $eOperation['entryRule'] === EntryBalanceLib::RULE_VAT)->first() ?? new \journal\Operation();

				if($this->assertDecorPresent($eOperationVat->notEmpty(), $label.' : F5 assujettie, une ligne de TVA de l\'année du livre') === FALSE) {
					return;
				}

				[$type, $amount] = $expected;

				$this->assertEquals([$type, $amount], [$eOperationVat['entryType'], $eOperationVat['entryProposed']], $label.' : sens coché et montant proposé');

				$bookInput = EntryBalanceLib::getBookInput($cOperation);

				$this->assertEquals([$type, ($amount === NULL) ? NULL : (string)$amount], [$bookInput['type'][EntryBalanceLib::RULE_VAT] ?? NULL, $bookInput['amount'][EntryBalanceLib::RULE_VAT] ?? NULL], $label.' : le premier rendu poste ce sens et ce montant');

				if($type === NULL) {
					continue;
				}

				$input = array_replace_recursive($bookInput, $this->getBankInput($cOperation));

				$preview = EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $input);
				$eOperationVatPreview = $this->findRow($preview['groups'], EntryBalanceLib::RULE_VAT);

				$written = ($type === \journal\Operation::DEBIT) ? ['debit' => $amount, 'credit' => 0.00] : ['debit' => 0.00, 'credit' => $amount];

				$this->assertEquals([[], \account\AccountLabelLib::pad($class), ($type === \journal\Operation::DEBIT) ? EntryBalanceLib::RULE_RECEIVABLE : EntryBalanceLib::RULE_DEBT, $written], [$preview['fw']->format(), $eOperationVatPreview['accountLabel'], $this->findGroup($preview['groups'], EntryBalanceLib::RULE_VAT), $eOperationVatPreview['entryWritten']], $label.' : le premier rendu admet la TVA reprise, à son compte, dans sa rubrique et dans son sens');

				$this->openFinancialYear($eFinancialYearPrevious, $eFinancialYearNext, EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input));

				$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), $label.' : l\'exercice ouvert est équilibré');
				$this->assertEquals(($type === \journal\Operation::DEBIT) ? $amount : -$amount, $this->getBalance($eFinancialYearNext, $class), $label.' : la TVA reprise au '.$class.' dans son sens');

			}

		}

	}

	/**
	 * Deux déclarations sur le même livre, l'une du 1er janvier au 30 juin, l'autre jusqu'au 31 décembre
	 * (getBookVat()). Chaque déclaration annuelle liquide sa propre taxe, versée à son dépôt (CGI 1693 bis I et III) :
	 * les totaux à payer des CA12A déposées et pas payées s'additionnent, 500 et 300 font 800 au crédit du 44551, quel
	 * que soit l'ordre de dépôt, et une payée ne compte plus. Un dû à côté d'un crédit reporté (clé 8003) ou d'un
	 * remboursement demandé (clé 8002) ne se compense pas d'office : rien n'est proposé. Le crédit reporté se lit sur
	 * la dernière seule, qui reporte déjà celui de la précédente : 350 et non 550, et rien quand la dernière est payée
	 * ou en brouillon. Une CA12 annuelle qui porte un total à payer ne propose rien, ni à côté du crédit reporté d'une
	 * CA12A antérieure, ni à côté de son dû, qu'elle laisserait proposer en dessous de ce qui est dû ; payée, elle ne
	 * compte plus, et le dû de la CA12A reste proposé.
	 */
	public function testVatFromTwoAnnualDeclarations(): void {

		$this->setAdminOnline();

		$year = 1750;

		$due = \vat\Ca12a_2025Lib::TOTAL_DUE_FIELD;
		$carried = \vat\Ca12a_2025Lib::CARRIED_CREDIT_FIELD;
		$refund = '8002';

		$ca12a = \vat\Declaration::CA12A;
		$ca12 = \vat\Declaration::CA12;

		$cases = [
			// [libellé, première (formulaire, données, payée), seconde (formulaire, données, déposée, payée, début), seconde déposée avant la première, sens et montant repris]
			['deux dues et pas payées, la seconde déposée avant', [$ca12a, [$due => 500, $carried => 0], FALSE], [$ca12a, [$due => 300, $carried => 0], TRUE, FALSE, '07-01'], TRUE, [\journal\Operation::CREDIT, 800.00]],
			['deux dues et pas payées, déposées dans l\'ordre', [$ca12a, [$due => 500, $carried => 0], FALSE], [$ca12a, [$due => 300, $carried => 0], TRUE, FALSE, '07-01'], FALSE, [\journal\Operation::CREDIT, 800.00]],
			['la première due et pas payée, la seconde payée', [$ca12a, [$due => 500, $carried => 0], FALSE], [$ca12a, [$due => 300, $carried => 0], TRUE, TRUE, '07-01'], FALSE, [\journal\Operation::CREDIT, 500.00]],
			['la première à crédit reporté, la seconde due', [$ca12a, [$due => 0, $carried => 200], FALSE], [$ca12a, [$due => 300, $carried => 0], TRUE, FALSE, '07-01'], FALSE, [NULL, NULL]],
			['la première due, la seconde avec un remboursement demandé', [$ca12a, [$due => 500, $carried => 0], FALSE], [$ca12a, [$due => 0, $carried => 0, $refund => 150], TRUE, FALSE, '07-01'], FALSE, [NULL, NULL]],
			['deux à crédit reporté', [$ca12a, [$due => 0, $carried => 200], FALSE], [$ca12a, [$due => 0, $carried => 350], TRUE, FALSE, '07-01'], FALSE, [\journal\Operation::DEBIT, 350.00]],
			['la première à crédit reporté, la dernière payée', [$ca12a, [$due => 0, $carried => 200], FALSE], [$ca12a, [$due => 0, $carried => 350], TRUE, TRUE, '07-01'], FALSE, [NULL, NULL]],
			['la première déposée à crédit reporté, la dernière en brouillon', [$ca12a, [$due => 0, $carried => 200], FALSE], [$ca12a, [$due => 0, $carried => 350], FALSE, FALSE, '07-01'], FALSE, [NULL, NULL]],
			['une CA12A à crédit reporté, puis la CA12 annuelle due', [$ca12a, [$due => 0, $carried => 200], FALSE], [$ca12, [$due => 840, $carried => 0], TRUE, FALSE, '01-01'], FALSE, [NULL, NULL]],
			['une CA12A due, puis la CA12 annuelle due', [$ca12a, [$due => 500, $carried => 0], FALSE], [$ca12, [$due => 840, $carried => 0], TRUE, FALSE, '01-01'], FALSE, [NULL, NULL]],
			['une CA12A due, puis la CA12 annuelle payée', [$ca12a, [$due => 500, $carried => 0], FALSE], [$ca12, [$due => 840, $carried => 0], TRUE, TRUE, '01-01'], FALSE, [\journal\Operation::CREDIT, 500.00]],
		];

		foreach(self::TAX_SYSTEMS as $taxSystem) {

			// Un seul écran par régime, les cas ne lisant que les déclarations, que chaque cas pose puis retire.
			[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createScreen($year, $taxSystem, hasVat: TRUE);
			$year += 3;

			foreach($cases as [$case, [$cerfaFirst, $dataFirst, $isPaidFirst], [$cerfaSecond, $dataSecond, $isDeclaredSecond, $isPaidSecond, $startSecond], $isSecondFirst, $expected]) {

				$label = $taxSystem.', '.$case;

				// Sans DeclarationLib::delete() : les déclarations que createDeclaration() pose n'ont ni pièce, ni achat,
				// ni historique à retirer avec elles.
				\vat\Declaration::model()
					->whereFinancialYear($eFinancialYearPrevious)
					->delete();

				$periodYear = substr($eFinancialYearPrevious['startDate'], 0, 4);

				$declarations = [
					[$cerfaFirst, $dataFirst, TRUE, $isPaidFirst, $periodYear.'-01-01', $periodYear.'-06-30'],
					[$cerfaSecond, $dataSecond, $isDeclaredSecond, $isPaidSecond, $periodYear.'-'.$startSecond, $periodYear.'-12-31'],
				];

				if($isSecondFirst) {
					$declarations = array_reverse($declarations);
				}

				foreach($declarations as [$cerfa, $data, $isDeclared, $isPaid, $from, $to]) {
					$this->createDeclaration($eFinancialYearPrevious, $cerfa, $data, $isDeclared, $isPaid, $from, $to);
				}

				$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);
				$eOperationVat = $cOperation->find(fn($eOperation) => $eOperation['entryRule'] === EntryBalanceLib::RULE_VAT)->first() ?? new \journal\Operation();

				if($this->assertDecorPresent($eOperationVat->notEmpty(), $label.' : F5 assujettie, une ligne de TVA de l\'année du livre') === FALSE) {
					return;
				}

				$this->assertEquals($expected, [$eOperationVat['entryType'], $eOperationVat['entryProposed']], $label.' : sens et montant proposés');

			}

		}

	}

	/**
	 * Un membre qui ne tient pas la comptabilité en accès complet, en lecture seule ou sans accès, n'ouvre pas
	 * l'exercice ni ne recompte l'écran : la page les refuse par le droit (`canManageAccounting`, au constructeur de
	 * financialYear/index), avant l'état de l'exercice, et rien n'est écrit. Le même recompte passe en accès complet.
	 *
	 * Le rôle se pose sur le membre que `MemberLib` a mémoïsé, comme `InventoryRightTest` : rien n'est écrit dans les
	 * rôles.
	 */
	public function testOpenRefusedWithoutAccountingWrite(): void {

		$this->setAdminOnline();

		[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createScreen(1990, FinancialYear::BA_REEL_SIMPLIFIE, hasVat: TRUE);

		$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);

		$input = $this->getBankInput($cOperation);
		$input['amount'][EntryBalanceLib::RULE_VAT] = '840';
		$input['type'][EntryBalanceLib::RULE_VAT] = \journal\Operation::DEBIT;

		foreach([\structure\Role::LIMITED, \structure\Role::DENIED] as $accounting) {

			$this->connectAs($accounting);

			$this->assertEquals(\NotAllowedAction::class, $this->executeOpenPage('doOpen', $eFinancialYearNext, $input), $accounting.' : l\'ouverture est refusée par le droit');
			$this->assertEquals(\NotAllowedAction::class, $this->executeOpenPage('doEntryBalanceMissing', $eFinancialYearNext, $input), $accounting.' : le recompte de l\'écran aussi');

		}

		\structure\MemberLib::clearCache();

		$this->assertEquals(0, \journal\Operation::model()->whereFinancialYear($eFinancialYearNext)->count(), 'aucune écriture sur l\'exercice resté fermé');
		$this->assertTrue(FinancialYearLib::getById($eFinancialYearNext['id'])->acceptOpen(), 'l\'exercice reste à ouvrir');

		$this->connectAs(\structure\Role::FULL);
		$this->assertEquals(\ViewAction::class, $this->executeOpenPage('doEntryBalanceMissing', $eFinancialYearNext, $input), 'en accès complet, le même recompte passe');

		\structure\MemberLib::clearCache();

	}

	private function connectAs(string $accounting): void {

		\structure\MemberLib::clearCache();
		\structure\MemberLib::getOnline()[static::STRUCTURE]['role'] = new \structure\Role([
			'admin' => FALSE,
			'accounting' => $accounting,
			'accountingAnalyze' => FALSE,
			'selling' => FALSE,
			'planning' => \structure\Role::DENIED,
			'productionObserve' => FALSE,
			'productionAnalyze' => FALSE,
			'commercialisationAnalyze' => FALSE,
		]);

	}

	/** Une action de financialYear/index postée comme l'écran la poste, et l'action qu'elle lève. */
	private function executeOpenPage(string $action, FinancialYear $eFinancialYear, array $input): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		$input += ['id' => (string)$eFinancialYear['id']];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input + ['structure' => (string)static::STRUCTURE]];

		ob_start();

		try {
			\Page::execute([['financialYear/index', $action, [], NULL]], new \stdClass());
			return \ViewAction::class;
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			ob_end_clean();
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	/**
	 * Deux comptes bancaires, l'un à découvert de 500, l'autre au solde positif de 700 : seul le premier se signale,
	 * à son montant (EntryBalanceLib::getBookOverdrafts()).
	 */
	public function testBankOverdraftOfOneAccount(): void {

		$this->setAdminOnline();

		$year = 1920;

		foreach(self::TAX_SYSTEMS as $taxSystem) {

			[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createScreen($year, $taxSystem, hasVat: FALSE);
			$year += 3;

			\bank\BankAccountLib::create(new \bank\BankAccount([
				'description' => 'Second compte bancaire du décor '.$year,
				'accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS,
			]));

			$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);
			$cOperationBank = $cOperation->find(fn($eOperation) => $eOperation['eBankAccount']->notEmpty());

			if($this->assertDecorPresent($cOperationBank->count() >= 2, $taxSystem.' : deux comptes bancaires actifs') === FALSE) {
				return;
			}

			[$eOperationOverdraft, $eOperationPositive] = array_slice($cOperationBank->getArrayCopy(), -2);

			$input = $this->getBankInput($cOperation);
			$input['amount'][$eOperationOverdraft['entryKey']] = '500';
			$input['type'][$eOperationOverdraft['entryKey']] = \journal\Operation::CREDIT;
			$input['amount'][$eOperationPositive['entryKey']] = '700';
			$input['type'][$eOperationPositive['entryKey']] = \journal\Operation::DEBIT;

			$overdrafts = EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $input)['overdrafts'];

			$this->assertEquals([[TRUE, 500.00]], array_map(fn(array $overdraft) => [$overdraft['eBankAccount']->is($eOperationOverdraft['eBankAccount']), $overdraft['amount']], $overdrafts), $taxSystem.' : seul le compte à découvert se signale, à son montant');

		}

	}

	/**
	 * La déclaration annuelle du livre, déposée et payée ou non. Sans build() : le décor veut une déclaration déposée
	 * sans passer par son formulaire, qui recalcule ses cases depuis la comptabilité ; seules comptent ici les cases
	 * que getBookVat() lit, la période et les dates de dépôt et de paiement. Sans période, celle du livre.
	 */
	private function createDeclaration(FinancialYear $eFinancialYearPrevious, string $cerfa, array $data, bool $isDeclared, bool $isPaid, ?string $from = NULL, ?string $to = NULL): void {

		$year = substr($eFinancialYearPrevious['startDate'], 0, 4);

		$eDeclaration = new \vat\Declaration([
			'from' => $from ?? $eFinancialYearPrevious['startDate'],
			'to' => $to ?? $eFinancialYearPrevious['endDate'],
			'limit' => ($year + 1).'-05-05',
			'status' => $isPaid ? \vat\Declaration::PAID : ($isDeclared ? \vat\Declaration::DECLARED : \vat\Declaration::DRAFT),
			'cerfa' => $cerfa,
			'data' => $data,
			'financialYear' => $eFinancialYearPrevious,
			'declaredAt' => $isDeclared ? ($year + 1).'-04-20 10:00:00' : NULL,
			'paidAt' => $isPaid ? ($year + 1).'-04-25 10:00:00' : NULL,
		]);

		\vat\Declaration::model()->insert($eDeclaration);

	}

	/**
	 * Un compte bancaire à découvert de 500 s'écrit au crédit du 512 et se signale, avec son montant, dans ce que
	 * l'ouverture enregistrera ; un solde positif de 700 s'écrit au débit, sans signal. Un découvert à zéro ne se
	 * signale pas.
	 */
	public function testBankSense(): void {

		$this->setAdminOnline();

		$year = 1965;

		foreach(self::TAX_SYSTEMS as $taxSystem) {

			foreach([TRUE, FALSE] as $hasVat) {

				$label = $taxSystem.($hasVat ? ', assujettie' : ', non assujettie');

				foreach([[\journal\Operation::CREDIT, '500', -500.00, 1], [\journal\Operation::DEBIT, '700', 700.00, 0]] as [$type, $amount, $balance, $overdrafts]) {

					[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createScreen($year, $taxSystem, $hasVat);
					$year += 3;

					$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);
					$input = $this->getBankInput($cOperation);

					$eOperationBank = $cOperation->find(fn($eOperation) => $eOperation['eBankAccount']->notEmpty())->first() ?? new \journal\Operation();

					if($this->assertDecorPresent($eOperationBank->notEmpty(), $label.' : un compte bancaire actif') === FALSE) {
						return;
					}

					$this->assertEquals(\journal\Operation::DEBIT, $eOperationBank['entryType'], $label.' : le solde positif est coché d\'office');

					$key = $eOperationBank['entryKey'];

					$input['type'][$key] = \journal\Operation::CREDIT;
					$this->assertEquals([], EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $input)['overdrafts'], $label.' : un découvert à zéro ne se signale pas');

					$input['amount'][$key] = $amount;
					$input['type'][$key] = $type;

					$preview = EntryBalanceLib::getBookPreview($eFinancialYearPrevious, $eFinancialYearNext, $input);

					$this->assertEquals($overdrafts, count($preview['overdrafts']), $label.' : '.$type.' de '.$amount.', '.$overdrafts.' découvert signalé');

					foreach($preview['overdrafts'] as $overdraft) {
						$this->assertEquals([TRUE, 500.00], [$overdraft['eBankAccount']->is($eOperationBank['eBankAccount']), $overdraft['amount']], $label.' : le découvert signalé est celui du compte, à son montant');
					}

					$corrections = EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input);

					$this->openFinancialYear($eFinancialYearPrevious, $eFinancialYearNext, $corrections);

					$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), $label.' : l\'exercice ouvert est équilibré');
					$this->assertEquals($balance, $this->getBalance($eFinancialYearNext, $eOperationBank['accountLabel']), $label.' : '.$type.' de '.$amount.' au 512 dans son sens');

				}

			}

		}

	}

	/**
	 * Un livre clos et l'exercice qui le suit dans le régime demandé. Sans build() : le cas veut l'exercice suivant
	 * dans un régime que l'écran des paramètres ne change pas une fois l'exercice créé.
	 */
	private function createScreen(int $year, string $taxSystem, bool $hasVat): array {

		[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createYears($year);

		FinancialYear::model()->update($eFinancialYearNext, ['taxSystem' => $taxSystem]);
		$eFinancialYearNext['taxSystem'] = $taxSystem;

		FinancialYearLib::deleteCache($this->eStructure);

		if($hasVat) {
			$this->setHasVat($eFinancialYearPrevious);
		}

		$this->closePreviousYear($eFinancialYearPrevious);

		return [$eFinancialYearPrevious, $eFinancialYearNext];

	}

	/** La ligne d'une clé dans les rubriques de l'écran. */
	private function findRow(array $groups, string $entryKey): \journal\Operation {

		foreach($groups as $group) {
			foreach($group['cOperation'] as $eOperation) {
				if($eOperation['entryKey'] === $entryKey) {
					return $eOperation;
				}
			}
		}

		return new \journal\Operation();

	}

	/** La rubrique de l'écran où se range la ligne d'une clé. */
	private function findGroup(array $groups, string $entryKey): ?string {

		foreach($groups as $group => $values) {
			foreach($values['cOperation'] as $eOperation) {
				if($eOperation['entryKey'] === $entryKey) {
					return $group;
				}
			}
		}

		return NULL;

	}

	/** Le solde d'un compte sur un exercice, débit positif. */
	private function getBalance(FinancialYear $eFinancialYear, string $class): float {

		$cOperation = \journal\Operation::model()
			->select(['type', 'amount'])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', rtrim($class, '0').'%')
			->getCollection();

		$balance = 0.0;

		foreach($cOperation as $eOperation) {
			$balance += ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'];
		}

		return round($balance, 2);

	}

	private function countLines(FinancialYear $eFinancialYear, array $classes): int {

		$count = 0;

		foreach($classes as $class) {
			$count += \journal\Operation::model()
				->whereFinancialYear($eFinancialYear)
				->whereAccountLabel('LIKE', $class.'%')
				->count();
		}

		return $count;

	}

}
?>
