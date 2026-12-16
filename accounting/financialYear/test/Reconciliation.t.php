<?php
namespace financialYear;

/**
 * Le rapprochement des points de clôture qui se confrontent à une pièce extérieure.
 *
 * Deux points sont dans ce cas : les cotisations personnelles, qui se lisent sur l'avis d'appel
 * annuel de la MSA, et le capital restant dû de chaque emprunt, qui se lit sur le tableau
 * d'amortissement de la banque. Le logiciel calcule le premier côté et ne connaîtra jamais le
 * second : il le reçoit, en déduit l'écart, et nomme l'écriture qui le régularise.
 *
 * Ce que ce test protège en priorité, c'est la distinction entre **pas encore confronté** et
 * **écart nul**. Les deux se ressemblent — aucun écart à afficher — et les confondre ferait passer
 * un point que personne n'a vérifié pour un point conforme, ce qui est exactement l'erreur que la
 * clôture existe pour empêcher. D'où le NULL partout où un zéro aurait été plus commode.
 *
 * Le sens de l'écart est l'autre point sensible : la comptabilité peut porter moins que la pièce ou
 * davantage, et les deux cas n'ont ni la même cause ni la même écriture. Une inversion de signe
 * ferait proposer le contraire de ce qu'il faut écrire, sans que rien ne le signale.
 *
 * Rien n'est écrit en base par la plupart des cas : les soldes et les rapprochements sont montés en
 * mémoire, comme la page les prépare. Les deux derniers tests écrivent, dans la transaction que
 * AccountingTest annule.
 *
 * Lancement : dev/test package=financialYear file=Reconciliation
 */
class ReconciliationTest extends \account\AccountingTest {

	private const LOAN_ACCOUNT = '16410000';
	private const SOCIAL_ACCOUNT = '64610000';
	private const LOAN_OTHER_ACCOUNT = '16420000';

	/**
	 * La charge, la dette et le réglé se lisent dans la même balance et ne se confondent pas.
	 *
	 * Une charge est débitrice, une dette créditrice. Les additionner sans les distinguer rendrait un
	 * nombre sans signification comptable, que l'écran afficherait pourtant en regard de l'avis.
	 */
	public function testSocialAmountsSeparateChargeFromDebt(): void {

		$amounts = ClosingLib::getSocialAmounts([
			'64600000' => ['debit' => 8940.00, 'credit' => 0.0, 'accountLabel' => 'Cotisations', 'accountDetail' => ''],
			'43100000' => ['debit' => 7890.00, 'credit' => 10125.00, 'accountLabel' => 'MSA', 'accountDetail' => ''],
		]);

		$this->assertEquals(8940.00, $amounts['charges']['64600000']['amount'], 'la charge est le solde débiteur du 646');
		$this->assertEquals(2235.00, $amounts['debt'], 'la dette est le solde créditeur du 431');
		$this->assertEquals(7890.00, $amounts['paid'], 'le réglé est ce qui a été débité du 431 dans l\'exercice');

	}

	/**
	 * Les sous-comptes de charge ne s'additionnent pas : chacun est un exploitant, chacun reçoit son
	 * avis, et chacun se confronte au sien.
	 *
	 * Mesuré sur la structure de référence : trois comptes 646, un par associé, portant chacun
	 * 2 239,00 €, et trois avis MSA distincts dans son dossier comptable. Les sommer donnerait
	 * 6 717,00 € à confronter à un avis qui en annonce 2 239,00, et l'écart ne dirait pas lequel des
	 * trois est en cause.
	 */
	public function testSocialAmountsKeepEachAccountApart(): void {

		$amounts = ClosingLib::getSocialAmounts([
			'64610000' => ['debit' => 5000.00, 'credit' => 0.0, 'accountLabel' => 'Cotisations exploitant', 'accountDetail' => ''],
			'64620000' => ['debit' => 3940.00, 'credit' => 0.0, 'accountLabel' => 'Cotisations Manon', 'accountDetail' => ''],
		]);

		$this->assertEquals(2, count($amounts['charges']), 'deux comptes, deux lignes');
		$this->assertEquals(5000.00, $amounts['charges']['64610000']['amount'], 'chacune avec sa charge');
		$this->assertEquals('Cotisations Manon', $amounts['charges']['64620000']['label'], 'et son intitulé, qui nomme l\'exploitant');
		$this->assertEquals(0.0, $amounts['debt'], 'et aucune dette n\'apparaît sans compte 431');

	}

	/**
	 * Un avis saisi sur un exploitant ne déborde pas sur les autres : c'est tout l'objet du passage
	 * en plusieurs lignes.
	 */
	public function testASocialStatementStaysOnItsOwnAccount(): void {

		$balances = ClosingLib::withSocialReconciliation(
			[
				'64610000' => ['amount' => 2239.00, 'label' => 'Cotisations exploitant'],
				'64620000' => ['amount' => 2239.00, 'label' => 'Cotisations Manon'],
			],
			$this->reconciliations(['64610000' => 2239.00]),
			new \Collection(),
			['eAccount' => self::account('431'), 'accountLabel' => '43100000'],
			new \Collection(['646' => self::account('646')])
		);

		$this->assertEquals(0.0, $balances['64610000']['gap'], 'le compte confronté conclut');
		$this->assertEquals(NULL, $balances['64620000']['gap'], 'l\'autre reste sans verdict');

	}

	/** L'écart n'existe pas tant que la pièce n'a rien dit : NULL, et non zéro. */
	public function testGapIsNullUntilStated(): void {

		$this->assertEquals(NULL, ReconciliationLib::getGap(8940.00, NULL), 'rien de saisi, rien à conclure');
		$this->assertEquals(0.0, ReconciliationLib::getGap(8940.00, 8940.00), 'deux montants égaux donnent un écart nul');

	}

	/**
	 * L'écart s'arrondit au centime. Les soldes viennent d'une somme de décimaux, et le résidu
	 * binaire afficherait un point non conforme sans rien à corriger.
	 */
	public function testGapIsRoundedToTheCent(): void {

		$gap = ReconciliationLib::getGap(0.1 + 0.2, 0.3);

		$this->assertEquals(0.0, $gap, 'le résidu de la somme flottante ne fait pas un écart');

	}

	/** Le capital restant dû est le solde créditeur du compte : un emprunt est une dette. */
	public function testLoanCapitalIsTheCreditBalance(): void {

		$balances = ClosingLib::withLoanReconciliation(
			$this->loanBalances([self::LOAN_ACCOUNT => ['debit' => 5000.00, 'credit' => 23432.17]]),
			new \Collection(),
			new \Collection()
		);

		$this->assertEquals(18432.17, $balances[self::LOAN_ACCOUNT]['capital'], 'crédit moins débit, et non l\'inverse');

	}

	/**
	 * Une ligne jamais confrontée garde `stated` et `gap` à NULL. C'est la distinction que l'écran
	 * perd s'ils valent zéro, et avec elle la différence entre « conforme » et « pas regardé ».
	 */
	public function testLoanWithoutStatementKeepsNull(): void {

		$balances = ClosingLib::withLoanReconciliation(
			$this->loanBalances([self::LOAN_ACCOUNT => ['debit' => 0.0, 'credit' => 18432.17]]),
			new \Collection(),
			new \Collection()
		);

		$this->assertEquals(NULL, $balances[self::LOAN_ACCOUNT]['stated'], 'aucun tableau saisi');
		$this->assertEquals(NULL, $balances[self::LOAN_ACCOUNT]['gap'], 'donc aucun écart');
		$this->assertEquals(TRUE, $balances[self::LOAN_ACCOUNT]['eFile']->empty(), 'et aucune pièce');

	}

	/** Deux emprunts, un seul confronté : le second ne doit pas hériter du rapprochement du premier. */
	public function testLoanReconciliationStaysOnItsOwnAccount(): void {

		$balances = ClosingLib::withLoanReconciliation(
			$this->loanBalances([
				self::LOAN_ACCOUNT => ['debit' => 0.0, 'credit' => 18432.17],
				self::LOAN_OTHER_ACCOUNT => ['debit' => 0.0, 'credit' => 61903.42],
			]),
			$this->reconciliations([self::LOAN_ACCOUNT => 18432.17]),
			new \Collection()
		);

		$this->assertEquals(0.0, $balances[self::LOAN_ACCOUNT]['gap'], 'le compte confronté conclut');
		$this->assertEquals(NULL, $balances[self::LOAN_OTHER_ACCOUNT]['gap'], 'l\'autre reste sans verdict');

	}

	/**
	 * Le total des écarts vaut NULL tant qu'aucun tableau n'a été confronté, et zéro quand tout
	 * concorde. Les deux disent le contraire l'un de l'autre.
	 */
	public function testLoanGapTotalDistinguishesNothingFromZero(): void {

		$untouched = ClosingLib::withLoanReconciliation(
			$this->loanBalances([self::LOAN_ACCOUNT => ['debit' => 0.0, 'credit' => 18432.17]]),
			new \Collection(),
			new \Collection()
		);

		$conform = ClosingLib::withLoanReconciliation(
			$this->loanBalances([self::LOAN_ACCOUNT => ['debit' => 0.0, 'credit' => 18432.17]]),
			$this->reconciliations([self::LOAN_ACCOUNT => 18432.17]),
			new \Collection()
		);

		$this->assertEquals(NULL, ClosingLib::getLoanGapTotal($untouched), 'rien de confronté, pas de total');
		$this->assertEquals(0.0, ClosingLib::getLoanGapTotal($conform), 'tout concorde, total nul');

	}

	/**
	 * Le sens de l'écart commande l'écriture, et le cas le plus courant est celui où la comptabilité
	 * porte **moins** de capital que le tableau : une échéance passée en totalité en remboursement,
	 * alors qu'elle contenait des intérêts. L'écriture rétablit la ventilation, intérêts au débit.
	 */
	public function testLoanMissingCapitalProposesTheInterestEntry(): void {

		$check = $this->loanCheck(['debit' => 0.0, 'credit' => 61903.42], 62148.00);
		$balance = $check['balances'][self::LOAN_ACCOUNT];
		$detail = $this->detail($check);

		$this->assertEquals(-244.58, $balance['gap'], 'il manque du capital');
		$this->assertEquals('66110000', $balance['entry'][0]['accountLabel'], 'l\'écriture nomme le compte d\'intérêts, à huit chiffres');
		$this->assertEquals(244.58, $balance['entry'][0]['amount'], 'pour le montant de l\'écart');
		$this->assertEquals(TRUE, str_contains($detail, 'data-amount="244.58"'), 'et la carte la propose, avec le montant que la ventilation répartit');

	}

	/**
	 * Dans l'autre sens, aucune écriture n'est proposée : la cause n'est pas unique — échéance non
	 * enregistrée, capital passé en intérêts — et une écriture suggérée au hasard coûte plus cher
	 * qu'une écriture absente.
	 */
	public function testLoanExcessCapitalProposesNoEntry(): void {

		$check = $this->loanCheck(['debit' => 0.0, 'credit' => 62148.00], 61903.42);
		$balance = $check['balances'][self::LOAN_ACCOUNT];
		$detail = $this->detail($check);

		$this->assertEquals(244.58, $balance['gap'], 'l\'écart est dans le sens de l\'excès');
		$this->assertEquals([], $balance['entry'], 'sans écriture préparée');
		$this->assertEquals(FALSE, str_contains($detail, 'financial-year-reconciliation-entry'), 'ni proposée');
		$this->assertDiffer($this->detail($this->loanCheck(['debit' => 0.0, 'credit' => 61903.42], 61903.42)), $detail, 'mais l\'écart est annoncé quand même, là où le même avis sans écart n\'annonce rien');

	}

	/**
	 * Ce qui n'était pas du capital n'est pas forcément de l'intérêt.
	 *
	 * Une échéance d'emprunt contient du capital, des intérêts et, presque toujours, l'assurance
	 * emprunteur. Mettre tout le surplus en intérêts serait faux dans le cas courant, et pas d'un
	 * peu : l'intérêt est une charge financière, l'assurance une charge d'exploitation, et les deux
	 * ne se lisent pas au même endroit du compte de résultat. Le tableau de la banque donne la
	 * répartition, l'écran la reçoit.
	 */
	public function testTheLoanEntrySplitsInterestsFromInsurance(): void {

		$lines = ReconciliationLib::getEntryLines(
			ReconciliationLib::CHECK_LOAN,
			-244.59,
			$this->loanAccounts(),
			insurance: 44.59
		);

		$this->assertEquals(3, count($lines), 'trois lignes : intérêts, assurance, capital');
		$this->assertEquals('66110000', $lines[0]['accountLabel'], 'les intérêts en premier');
		$this->assertEquals(200.00, $lines[0]['amount'], 'pour ce qui reste une fois l\'assurance retirée');
		$this->assertEquals('61600000', $lines[1]['accountLabel'], 'puis l\'assurance');
		$this->assertEquals(44.59, $lines[1]['amount'], 'pour la part saisie');
		$this->assertEquals(244.59, $lines[2]['amount'], 'et le capital recrédité de la totalité');

	}

	/**
	 * Une ligne à 0,00 € est proposée mais ne s'écrit pas.
	 *
	 * Les deux lignes de charge existent toujours dans ce que rend le Lib, sans quoi l'écran n'aurait
	 * rien à révéler quand l'utilisateur donne un montant à l'assurance. Mais un journal n'a que faire
	 * d'une ligne nulle, qui s'y lirait comme une erreur de saisie : c'est au moment d'écrire qu'elle
	 * disparaît.
	 */
	public function testTheEmptySideIsProposedButNotWritten(): void {

		$lines = ReconciliationLib::getEntryLines(ReconciliationLib::CHECK_LOAN, -244.59, $this->loanAccounts());

		$this->assertEquals(3, count($lines), 'les trois lignes sont proposées');
		$this->assertEquals(0.0, $lines[1]['amount'], 'dont l\'assurance, à zéro');

		$cOperation = ReconciliationLib::getOperations($this->financialYear(), $lines, 'Régularisation', 'abcdefghij', \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD));

		$this->assertEquals(2, $cOperation->count(), 'mais deux seulement entrent au journal');

	}

	/** Tout en assurance : c'est la ligne d'intérêts qui disparaît du journal, et elle seule. */
	public function testTheInterestsSideDisappearsWhenAllIsInsurance(): void {

		$lines = ReconciliationLib::getEntryLines(ReconciliationLib::CHECK_LOAN, -244.59, $this->loanAccounts(), insurance: 244.59);
		$cOperation = ReconciliationLib::getOperations($this->financialYear(), $lines, 'Régularisation', 'abcdefghij', \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD));

		$this->assertEquals(2, $cOperation->count(), 'deux écritures');
		$this->assertEquals('61600000', $cOperation->first()['accountLabel'], 'et c\'est l\'assurance qui porte la charge');

	}

	/**
	 * L'écriture reste équilibrée quelle que soit la ventilation : c'est la seule propriété qu'un
	 * journal n'admet pas de perdre, et une part d'assurance au-delà de l'écart la casserait.
	 */
	public function testTheLoanEntryStaysBalanced(): void {

		foreach([0.0, 44.59, 244.59, 999.00] as $insurance) {

			$lines = ReconciliationLib::getEntryLines(ReconciliationLib::CHECK_LOAN, -244.59, $this->loanAccounts(), insurance: $insurance);

			$debit = 0.0;
			$credit = 0.0;

			foreach($lines as $line) {
				if($line['type'] === \journal\Operation::DEBIT) {
					$debit += $line['amount'];
				} else {
					$credit += $line['amount'];
				}
			}

			$this->assertEquals(round($credit, 2), round($debit, 2), 'équilibrée avec une part d\'assurance de '.$insurance);

		}

	}

	/**
	 * La MSA ne se ventile pas : 646 contre 431, la cause est certaine et il n'y a pas de troisième
	 * compte possible. Une part transmise par erreur ne doit rien y changer.
	 */
	public function testTheSocialEntryIgnoresAnySplit(): void {

		$lines = ReconciliationLib::getEntryLines(
			ReconciliationLib::CHECK_SOCIAL,
			-180.00,
			[
				'charge' => ['eAccount' => self::account('646'), 'accountLabel' => '64600000'],
				'debt' => ['eAccount' => self::account('431'), 'accountLabel' => '43100000'],
			],
			insurance: 50.00
		);

		$this->assertEquals(2, count($lines), 'deux lignes, quoi qu\'on transmette');
		$this->assertEquals(180.00, $lines[0]['amount'], 'la charge porte la totalité de l\'écart');

	}

	/** Les trois comptes d'une régularisation d'emprunt, résolus comme la page les résout. */
	private function loanAccounts(): array {

		return [
			'interests' => ['eAccount' => self::account('661'), 'accountLabel' => '66110000'],
			'insurance' => ['eAccount' => self::account('616'), 'accountLabel' => '61600000'],
			'loan' => ['eAccount' => self::account('1641'), 'accountLabel' => self::LOAN_ACCOUNT],
		];

	}

	/** Un emprunt conforme n'affiche rien : il n'y a pas d'écart à raconter. */
	public function testLoanConformSaysNothing(): void {

		$check = $this->loanCheck(['debit' => 0.0, 'credit' => 18432.17], 18432.17);
		$detail = $this->detail($check);

		$this->assertEquals(0.0, $check['balances'][self::LOAN_ACCOUNT]['gap'], 'aucun écart');
		$this->assertEquals(FALSE, str_contains($detail, 'financial-year-reconciliation-entry'), 'et aucune écriture');

	}

	/**
	 * Le témoin des trois précédents : sans lui, un rendu vide ou cassé passerait pour l'absence
	 * d'écart. La carte doit bien avoir été produite.
	 *
	 * Sa première version cherchait « tableau d'amortissement », qui ne vit que dans l'en-tête du
	 * formulaire — et l'a fait échouer, révélant que la carte rendue en test est celle des exercices
	 * qui ne se saisissent plus : `acceptCheck()` interroge l'utilisateur connecté, qui n'existe pas
	 * ici. C'est ce qui a fait remonter la garde dans la carte, et c'est pourquoi la table se teste
	 * maintenant par elle-même, ci-dessous.
	 */
	public function testLoanCardIsStillRendered(): void {

		$check = $this->loanCheck(['debit' => 0.0, 'credit' => 18432.17], 18432.17);
		$detail = $this->detail($check);

		$this->assertDiffer('', $detail, 'la carte est rendue');

	}

	/**
	 * Le capital remboursé de l'exercice n'est jamais le montant à confronter : c'est le seul flux
	 * de l'année où un écart a pu naître, et le solde comptable reste le capital restant dû.
	 */
	public function testTheLoanTableShowsWhatWasRepaid(): void {

		$check = $this->loanCheck(['debit' => 1751.71, 'credit' => 7672.12], NULL);

		$this->assertEquals(5920.41, $check['balances'][self::LOAN_ACCOUNT]['capital'], 'le solde comptable reste le capital restant dû');

	}

	/** Chaque ligne porte son champ, sous le compte qui la désigne. */
	public function testTheLoanTableGivesEachLoanItsOwnRow(): void {

		$check = $this->loanCheck(['debit' => 0.0, 'credit' => 18432.17], 18432.17);
		$table = new TestReconciliationAiUi()->table($this->eStructure, $this->financialYear(), $check, $this->loanFields($check), $this->loanHeaders());

		$this->assertEquals(TRUE, str_contains($table, 'name="amount['.self::LOAN_ACCOUNT.']"'), 'le champ est nommé d\'après le compte');

	}

	/**
	 * L'état d'une ligne se lit dans sa propre colonne, en trois valeurs et non deux.
	 *
	 * Rien du tout tant qu'aucun montant n'a été saisi : un point jamais confronté ne mérite ni le
	 * triangle, qui accuserait à tort, ni le tick, qui déclarerait conforme ce que personne n'a
	 * regardé. C'est cette confusion-là que la clôture existe pour empêcher.
	 */
	public function testTheStateColumnTellsTheThreeCases(): void {

		$gap = $this->renderLoanTable(['debit' => 0.0, 'credit' => 61903.42], 62148.00);
		$conform = $this->renderLoanTable(['debit' => 0.0, 'credit' => 18432.17], 18432.17);
		$untouched = $this->renderLoanTable(['debit' => 0.0, 'credit' => 18432.17], NULL);

		$this->assertDiffer('', $this->state($gap), 'un écart se signale');
		$this->assertDiffer('', $this->state($conform), 'une ligne conforme aussi');
		$this->assertDiffer($this->state($gap), $this->state($conform), 'et pas de la même façon');
		$this->assertEquals('', $this->state($untouched), 'une ligne jamais confrontée a sa colonne, vide');

	}

	/** La cellule d'état d'une table à une ligne, NULL si la colonne manque. */
	private function state(string $table): ?string {

		return preg_match('/<td class="financial-year-reconciliation-state">(.*?)<\/td>/s', $table, $match) ? $match[1] : NULL;

	}

	/** La table d'un emprunt, pour un solde et un montant confronté donnés. */
	private function renderLoanTable(array $balance, ?float $stated): string {

		$check = $this->loanCheck($balance, $stated);

		return new TestReconciliationAiUi()->table($this->eStructure, $this->financialYear(), $check, $this->loanFields($check), $this->loanHeaders());

	}

	/**
	 * Côté MSA, un appel supérieur à ce qui est enregistré manque de charge : elle se constate en
	 * 646 au débit, et augmente ce qui reste dû à la caisse en 431 au crédit.
	 */
	public function testSocialMissingChargeProposesTheRegularization(): void {

		$check = $this->socialCheck(charge: 8940.00, stated: 9120.00);
		$entry = $check['balances'][self::SOCIAL_ACCOUNT]['entry'];

		$this->assertEquals(-180.0, $check['balances'][self::SOCIAL_ACCOUNT]['gap'], 'le sens est celui du manque, pour la différence exacte');
		$this->assertEquals([self::SOCIAL_ACCOUNT, \journal\Operation::DEBIT], [$entry[0]['accountLabel'], $entry[0]['type']], 'la charge est au débit');
		$this->assertEquals(['43100000', \journal\Operation::CREDIT], [$entry[1]['accountLabel'], $entry[1]['type']], 'et la dette au crédit');
		$this->assertEquals(TRUE, str_contains($this->detail($check), 'data-amount="180"'), 'la carte propose l\'écriture');

	}

	/** Le sens inverse renverse l'écriture, sans quoi elle doublerait l'erreur au lieu de la corriger. */
	public function testSocialExcessChargeReversesTheEntry(): void {

		$check = $this->socialCheck(charge: 9120.00, stated: 8940.00);
		$entry = $check['balances'][self::SOCIAL_ACCOUNT]['entry'];

		$this->assertEquals(180.0, $check['balances'][self::SOCIAL_ACCOUNT]['gap'], 'le sens est celui de l\'excès');
		$this->assertEquals(['43100000', \journal\Operation::DEBIT], [$entry[0]['accountLabel'], $entry[0]['type']], 'la dette se reprend au débit');
		$this->assertEquals([self::SOCIAL_ACCOUNT, \journal\Operation::CREDIT], [$entry[1]['accountLabel'], $entry[1]['type']], 'la charge au crédit');

	}

	/**
	 * Une ligne conforme n'annonce rien : c'est la colonne d'état qui porte le verdict, comme sur les
	 * emprunts. Le point en portant désormais plusieurs, une phrase globale dirait quoi de laquelle ?
	 */
	public function testSocialConformSaysNothingMore(): void {

		$check = $this->socialCheck(charge: 8940.00, stated: 8940.00);
		$detail = $this->detail($check);

		$this->assertEquals(0.0, $check['balances'][self::SOCIAL_ACCOUNT]['gap'], 'aucun écart');
		$this->assertEquals(FALSE, str_contains($detail, 'financial-year-reconciliation-entry'), 'et aucune écriture');

	}

	/** Tant que rien n'est saisi, la carte est rendue mais ne conclut pas. */
	public function testSocialWithoutStatementConcludesNothing(): void {

		$check = $this->socialCheck(charge: 8940.00, stated: NULL);
		$detail = $this->detail($check);

		$this->assertDiffer('', $detail, 'la carte est rendue');
		$this->assertEquals(NULL, $check['balances'][self::SOCIAL_ACCOUNT]['gap'], 'mais rien n\'est déclaré conforme ni en écart');
		$this->assertEquals(FALSE, str_contains($detail, 'financial-year-reconciliation-entry'), 'et aucune écriture n\'est proposée');

	}

	/**
	 * Un compte de caisse sans mouvement ne dit rien, et surtout pas que tout est payé.
	 *
	 * `removeNullBalances()` retire de la balance tout compte dont le solde est nul : un compte soldé
	 * et un compte jamais mouvementé s'y confondent. Vu en vrai sur une structure qui porte la
	 * contrepartie de ses cotisations sur un compte 4458 et n'utilise pas le 431 — lui annoncer qu'il
	 * ne lui restait rien à régler serait une affirmation sur un compte dont elle ne se sert pas.
	 */
	public function testAnUnusedCashAccountSaysNothing(): void {

		$sansMouvement = $this->detail($this->socialCheck(charge: 8940.00, stated: NULL));
		$avecDette = $this->detail($this->socialCheck(charge: 8940.00, stated: NULL, debt: 2235.00));
		$avecReglement = $this->detail($this->socialCheck(charge: 8940.00, stated: NULL, paid: 7890.00));

		$this->assertDiffer($sansMouvement, $avecDette, 'une dette se dit');
		$this->assertDiffer($sansMouvement, $avecReglement, 'un règlement aussi');

	}

	/**
	 * La signature d'un point coché retient ce que l'utilisateur a lu sur sa pièce.
	 *
	 * Sans cela, corriger le montant d'un avis après avoir coché laisserait le point replié sur un
	 * écart que plus personne ne verrait : la coche protégerait exactement ce contre quoi elle est
	 * censée prémunir.
	 */
	public function testSignatureFollowsTheStatedAmount(): void {

		$before = ClosingLib::getCheckSignature($this->socialCheck(charge: 8940.00, stated: 8940.00));
		$after = ClosingLib::getCheckSignature($this->socialCheck(charge: 8940.00, stated: 9120.00));

		$this->assertEquals(TRUE, ClosingLib::hasSignatureChanged($before, $after), 'le montant saisi change la signature');

	}

	/**
	 * Une signature enregistrée avant ce mécanisme reste comparable à celle d'aujourd'hui : la clé
	 * est absente quand rien n'a été confronté. Sans cette précaution, toutes les coches déjà posées
	 * se seraient rouvertes le jour de la mise en service.
	 */
	public function testSignatureIsUnchangedWithoutStatement(): void {

		$signature = ClosingLib::getCheckSignature($this->socialCheck(charge: 8940.00, stated: NULL));

		$this->assertEquals(FALSE, array_key_exists('stated', $signature), 'aucune clé ajoutée sans rapprochement');

	}

	/**
	 * Un point rouvert par un changement de montant dit lequel.
	 *
	 * Le solde comptable et le nombre de lignes n'ont pas bougé : sans traitement propre, le message
	 * tombait dans « L'information a changé », qui laisse chercher où. C'est pourtant le seul chiffre
	 * de la carte que l'utilisateur ait saisi lui-même.
	 */
	public function testTheChangeMessageNamesTheStatedAmount(): void {

		$before = ClosingLib::getCheckSignature($this->socialCheck(charge: 8940.00, stated: 8940.00));
		$after = ClosingLib::getCheckSignature($this->socialCheck(charge: 8940.00, stated: 9120.00));

		$message = new CheckUi()->getChangeMessage($before, $after, '2026-08-24 10:00:00', FALSE);

		$this->assertEquals(TRUE, str_contains($message, 'relevé sur votre document'), 'le message nomme le document');
		$this->assertEquals(TRUE, str_contains($message, '940,00'), 'et rappelle la valeur précédente');
		$this->assertEquals(TRUE, str_contains($message, '120,00'), 'et la nouvelle');

	}

	/**
	 * Le témoin du précédent : un changement de comptabilité continue de se dire comme avant, sans
	 * quoi le nouveau cas aurait pu absorber tous les autres.
	 */
	public function testTheChangeMessageStillNamesTheAccountingTotal(): void {

		$message = new CheckUi()->getChangeMessage(
			['total' => 8940, 'lines' => 1],
			['total' => 9120, 'lines' => 1],
			'2026-08-24 10:00:00',
			TRUE
		);

		$this->assertEquals(TRUE, str_contains($message, 'Le total est passé'), 'le message de la comptabilité est intact');

	}

	/**
	 * Un écart caché derrière une pile repliée doit se signaler depuis l'extérieur.
	 *
	 * La pile des points à confronter est fermée par défaut, et c'est voulu : ouverte, elle occupe la
	 * moitié de l'écran. Mais un écart y appelle une écriture, et il serait absurde qu'il faille
	 * ouvrir la pile pour l'apprendre.
	 */
	public function testAGapIsVisibleFromOutsideTheStack(): void {

		$this->assertEquals(TRUE, ClosingLib::hasReconciliationGap($this->socialCheck(charge: 8940.00, stated: 9120.00)), 'un écart sur les cotisations se signale');
		$this->assertEquals(FALSE, ClosingLib::hasReconciliationGap($this->socialCheck(charge: 8940.00, stated: 8940.00)), 'un rapprochement conforme ne signale rien');
		$this->assertEquals(FALSE, ClosingLib::hasReconciliationGap($this->socialCheck(charge: 8940.00, stated: NULL)), 'et un point jamais confronté non plus');

	}

	/** Sur les emprunts, l'écart est porté par une ligne : une seule suffit à faire lever le drapeau. */
	public function testASingleLoanGapRaisesTheFlag(): void {

		$gap = $this->loanCheck(['debit' => 0.0, 'credit' => 61903.42], 62148.00);
		$conform = $this->loanCheck(['debit' => 0.0, 'credit' => 18432.17], 18432.17);
		$untouched = $this->loanCheck(['debit' => 0.0, 'credit' => 18432.17], NULL);

		$this->assertEquals(TRUE, ClosingLib::hasReconciliationGap($gap), 'une ligne en écart se signale');
		$this->assertEquals(FALSE, ClosingLib::hasReconciliationGap($conform), 'une ligne conforme ne signale rien');
		$this->assertEquals(FALSE, ClosingLib::hasReconciliationGap($untouched), 'et une ligne jamais confrontée non plus');

	}

	/**
	 * Un point sans rapprochement ne lève jamais le drapeau : le relevé bancaire et la TVA partagent
	 * la même pile et n'ont pas d'écart à porter.
	 */
	public function testAPointWithoutReconciliationNeverRaisesTheFlag(): void {

		$bank = ['key' => 'bank', 'balances' => ['51200000' => ['debit' => 9423.94, 'credit' => 0.0, 'accountLabel' => 'Banque', 'accountDetail' => '']]];

		$this->assertEquals(FALSE, ClosingLib::hasReconciliationGap($bank), 'le relevé bancaire ne porte pas d\'écart calculé');

	}

	/**
	 * Plusieurs associés sur un seul compte : la ligne unique porte la somme de leurs cotisations, et
	 * c'est la somme de leurs avis qu'il faut y saisir.
	 *
	 * Sans cette phrase, on y reporte un seul avis et l'écart annoncé est celui des autres, qui
	 * n'existe pas. Le cas n'apparaît sur aucune base de dev, où le nombre de comptes mouvementés
	 * égale partout le nombre d'associés — mais rien ne l'impose.
	 */
	public function testASharedAccountAsksForTheSumOfTheStatements(): void {

		$shared = $this->detail($this->socialCheck(charge: 6717.00, stated: NULL, associates: 3));
		$each = $this->detail($this->socialCheck(charge: 6717.00, stated: NULL, associates: 1));

		$this->assertDiffer($each, $shared, 'la consigne n\'apparaît que sur un compte partagé, pas sur un exploitant seul');

	}

	/**
	 * L'avis d'appel annuel donne son montant, l'appel fractionné non.
	 *
	 * Les deux documents viennent de la même caisse et se ressemblent, mais l'appel fractionné porte
	 * un acompte — « MONTANT DE VOTRE APPEL FRACTIONNE » — et non le total de l'année. Une recherche
	 * du mot « montant » y lirait 1 782,91 € au lieu de 2 239,00 €, et l'écart annoncé serait
	 * entièrement faux. Les deux extraits ci-dessous sont copiés de documents réels.
	 */
	public function testOnlyTheAnnualNoticeGivesItsAmount(): void {

		$annuel = "       Montant total de vos cotisations de l'année 2024                                    2 239,00\r\n";
		$fractionne = "       MONTANT DE VOTRE APPEL FRACTIONNE                                          1 782,91 Eur\r\n";

		$this->assertEquals(2239.00, StatementReaderLib::findAmountAfter($annuel, StatementReaderLib::SOCIAL_MARKER), 'le bordereau annuel donne son total');
		$this->assertEquals(NULL, StatementReaderLib::findAmountAfter($fractionne, StatementReaderLib::SOCIAL_MARKER), 'et l\'appel fractionné ne donne rien plutôt que son acompte');

	}

	/**
	 * L'année qui suit la phrase ne se prend pas pour le montant.
	 *
	 * « de l'année 2024 » précède le chiffre sur la même ligne. Ce sont les deux décimales exigées qui
	 * l'écartent : un millésime n'en a pas.
	 */
	public function testTheYearIsNotMistakenForTheAmount(): void {

		$ligne = "Montant total de vos cotisations de l'année 2024                    2 239,00";

		$this->assertEquals(2239.00, StatementReaderLib::findAmountAfter($ligne, StatementReaderLib::SOCIAL_MARKER), 'le montant est lu, pas le millésime');

	}

	/**
	 * L'apostrophe du document n'est pas toujours celle du code.
	 *
	 * Le texte extrait porte celle de la police, et une phrase écrite avec l'autre ne se retrouverait
	 * pas. C'est pour cette raison que le marqueur s'arrête avant l'apostrophe et que le texte est
	 * normalisé.
	 */
	public function testTheCurlyApostropheDoesNotBreakTheSearch(): void {

		$ligne = "Montant total de vos cotisations de l’année 2024                    2 239,00";

		$this->assertEquals(2239.00, StatementReaderLib::findAmountAfter($ligne, StatementReaderLib::SOCIAL_MARKER), 'l\'apostrophe typographique se lit comme la droite');

	}

	/**
	 * Ce qui n'est pas un PDF ne lance aucun processus, et ce qui échoue rend NULL.
	 *
	 * Toute la posture de cette lecture tient là : elle porte sur des documents que personne ne
	 * contrôle, et sa défaillance doit être sans conséquence. L'utilisateur saisit alors son montant
	 * à la main, comme si la lecture n'existait pas.
	 */
	public function testAnythingButAPdfIsIgnored(): void {

		$this->assertEquals(NULL, StatementReaderLib::extractText(''), 'le vide ne donne rien');
		$this->assertEquals(NULL, StatementReaderLib::extractText('Bonjour'), 'un texte quelconque non plus');
		$this->assertEquals(NULL, StatementReaderLib::extractText(str_repeat('%PDF', 2000000)), 'et un fichier trop gros est écarté avant lecture');

	}

	/**
	 * Un avis au format PDF se lit par ghostscript jusqu'au montant.
	 *
	 * Le chemin entier, du contenu déposé au montant, passe par `GhostscriptLib::run()` : c'est là
	 * qu'une lecture sans borne de temps aurait pu retenir le worker qui reçoit le dépôt.
	 */
	public function testASocialStatementPdfIsRead(): void {

		$pdf = $this->statementPdf("Montant total de vos cotisations de l'ann\\351e 2024     2 239,00");

		$this->assertEquals(2239.00, StatementReaderLib::readSocialAmount($pdf), 'le montant du bordereau annuel est lu dans le PDF');

	}

	/**
	 * Un contenu qui se dit PDF sans en être un passe le contrôle d'en-tête, lance ghostscript, et ne
	 * donne aucun montant. gs rend alors le code 0 et son message d'erreur sur la sortie standard, que
	 * la recherche de la phrase écarte comme tout texte qui ne la porte pas. Ce message prouve que gs a
	 * bien été lancé : sans lui, le test passerait sans avoir rien éprouvé.
	 */
	public function testABrokenPdfGivesNothing(): void {

		$content = "%PDF-1.4\nCeci n'est pas un PDF";

		$this->assertTrue(str_contains((string)StatementReaderLib::extractText($content), 'Error'), 'gs est lancé et dit son erreur');
		$this->assertEquals(NULL, StatementReaderLib::readSocialAmount($content), 'un faux PDF ne donne pas de montant');

	}

	/**
	 * Une lecture que gs n'a pas menée à son terme ne rend rien, même quand elle a déjà écrit du texte.
	 *
	 * `GhostscriptLib::run()` rend `code` à -1 quand une borne arrête gs, et `cut` quand la sortie
	 * dépasse la sienne. Un gs arrêté à mi-lecture a pu écrire la phrase sans le montant.
	 */
	public function testAnInterruptedReadingGivesNothing(): void {

		$text = "Montant total de vos cotisations de l'année 2024     2 239,00\n";

		$this->assertEquals($text, StatementReaderLib::getText(['code' => 0, 'output' => $text, 'cut' => FALSE]), 'une lecture menée à son terme rend son texte');
		$this->assertEquals(NULL, StatementReaderLib::getText(NULL), 'gs qui ne démarre pas ne rend rien');
		$this->assertEquals(NULL, StatementReaderLib::getText(['code' => -1, 'output' => $text, 'cut' => FALSE]), 'ni un gs arrêté par une borne');
		$this->assertEquals(NULL, StatementReaderLib::getText(['code' => 0, 'output' => $text, 'cut' => TRUE]), 'ni un texte coupé à sa borne');
		$this->assertEquals(NULL, StatementReaderLib::getText(['code' => 0, 'output' => "  \n", 'cut' => FALSE]), 'ni une lecture vide');

	}

	/**
	 * Un PDF d'une page qui porte une ligne de texte, avec sa table des références exacte : gs lirait
	 * aussi un fichier à reconstruire, mais le test ne doit pas dépendre de sa tolérance.
	 */
	private function statementPdf(string $line): string {

		$stream = 'BT /F1 10 Tf 40 760 Td ('.$line.') Tj ET';

		$objects = [
			'<< /Type /Catalog /Pages 2 0 R >>',
			'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
			'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
			'<< /Length '.strlen($stream).' >>'."\nstream\n".$stream."\nendstream",
			'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
		];

		$pdf = "%PDF-1.4\n";
		$offsets = [];

		foreach($objects as $position => $object) {
			$offsets[] = strlen($pdf);
			$pdf .= ($position + 1)." 0 obj\n".$object."\nendobj\n";
		}

		$xref = strlen($pdf);

		$pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

		foreach($offsets as $offset) {
			$pdf .= sprintf('%010d', $offset)." 00000 n \n";
		}

		$pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";

		return $pdf;

	}

	/**
	 * Le point des caisses montre **tous** les journaux, pas seulement ceux qui bloquent.
	 *
	 * Un journal en règle doit se voir, sinon rien ne distingue « je n'en ai pas » de « il est en
	 * ordre ». C'est la même raison qui fait afficher les emprunts conformes à côté des autres.
	 */
	public function testTheCashTableShowsEveryRegister(): void {

		$cRegister = ClosingLib::withCashState(
			new \Collection([
				1 => $this->register(1, '2026-08-03', 525.23),
				2 => $this->register(2, '2026-12-31', 0.0),
			]),
			new \Collection([1 => new \AnonymousElement(['id' => 1])]),
			new \Collection(),
			[1 => 114.20, 2 => 0.0],
			'2026-12-31'
		);

		$this->assertEquals(2, $cRegister->count(), 'les deux journaux sont là');
		$this->assertEquals(TRUE, $cRegister[1]['isCloseBlocking'], 'celui qui n\'est pas clôturé assez loin bloque');
		$this->assertEquals(FALSE, $cRegister[2]['isCloseBlocking'], 'l\'autre non');

	}

	/**
	 * Le solde annoncé est celui de la fin d'exercice, jamais celui du jour.
	 *
	 * `Register.balance` porte le solde d'aujourd'hui. Une clôture se faisant plusieurs mois après la
	 * fin de l'exercice, avec des opérations déjà saisies sur le suivant, annoncer ce solde-là
	 * demanderait de retrouver dans la caisse un montant qui n'y a jamais été. Mesuré sur un journal
	 * réel : 525,23 € aujourd'hui pour 114,20 € au 31 décembre de l'exercice à clôturer.
	 */
	public function testTheCashBalanceIsTheOneAtTheEndOfTheYear(): void {

		$cRegister = ClosingLib::withCashState(
			new \Collection([1 => $this->register(1, '2026-08-03', 525.23)]),
			new \Collection([1 => new \AnonymousElement(['id' => 1])]),
			new \Collection(),
			[1 => 114.20],
			'2026-12-31'
		);

		$this->assertEquals(114.20, $cRegister[1]['closingBalance'], 'le solde de clôture est celui qui est annoncé');
		$this->assertEquals(525.23, $cRegister[1]['balance'], 'le solde du jour reste disponible, mais il n\'est pas celui-là');

		// Un journal ouvert après la fin de l'exercice n'a pas de solde à cette date : zéro, et non
		// son solde d'aujourd'hui, qui ferait chercher des espèces qui n'existaient pas encore.
		$cRegisterAfter = ClosingLib::withCashState(
			new \Collection([3 => $this->register(3, NULL, 4306.54)]),
			new \Collection([3 => new \AnonymousElement(['id' => 3])]),
			new \Collection(),
			[],
			'2026-12-31'
		);

		$this->assertEquals(0.0, $cRegisterAfter[3]['closingBalance'], 'un journal sans opération à la date vaut zéro');

	}

	/**
	 * Le comptage n'est proposé qu'aux caisses d'espèces, et seulement tant qu'il sert.
	 *
	 * Un journal de chèques ou de carte n'a rien à compter. Et une fois le journal clôturé au-delà de
	 * la fin de l'exercice, l'écart ne peut plus y être daté : `CashLib::create()` refuse toute
	 * opération antérieure à `closedAt`, par une exception et sans message. Proposer alors le geste
	 * enverrait l'utilisateur dans un mur.
	 */
	public function testCountingIsOnlyOfferedWhereItStillWorks(): void {

		$cRegister = ClosingLib::withCashState(
			new \Collection([
				1 => $this->register(1, '2026-08-03', 525.23),
				2 => $this->register(2, '2026-08-03', 40.0, \payment\MethodLib::CHECK),
				3 => $this->register(3, '2026-12-31', 12.0),
				4 => $this->register(4, '2026-08-03', 9.0, status: \cash\Register::INACTIVE),
			]),
			new \Collection([1 => new \AnonymousElement(['id' => 1]), 2 => new \AnonymousElement(['id' => 2]), 4 => new \AnonymousElement(['id' => 4])]),
			new \Collection(),
			[1 => 114.20, 2 => 40.0, 3 => 12.0, 4 => 9.0],
			'2026-12-31'
		);

		$this->assertEquals(TRUE, $cRegister[1]['canCountCash'], 'une caisse d\'espèces encore clôturable se compte');
		$this->assertEquals(FALSE, $cRegister[2]['canCountCash'], 'un journal de chèques n\'a rien à compter');
		$this->assertEquals(FALSE, $cRegister[3]['canCountCash'], 'une caisse déjà clôturée jusqu\'au bout non plus, l\'écart ne pourrait plus y être daté');
		$this->assertEquals(FALSE, $cRegister[4]['canCountCash'], 'et un journal inactif pas davantage');

	}

	/**
	 * L'écart se compte dans le résumé, et c'est lui qui allume le triangle de la frise.
	 *
	 * Les points de confrontation sont informatifs : ils ne pèsent sur aucun décompte, leur étape n'a
	 * ni barre rouge ni « conformes sur ». Sans ce compteur, un écart de cotisations resterait
	 * invisible tant que l'utilisateur n'ouvre pas l'étape, ce qui est exactement ce que la clôture
	 * existe pour empêcher.
	 */
	public function testAGapIsCountedInTheSummary(): void {

		$withGap = [
			'key' => 'social',
			'phase' => ClosingLib::PHASE_RECONCILIATION,
			'status' => ClosingLib::STATUS_INFO,
			'weight' => 0,
			'balances' => ['64610000' => ['gap' => -412.50]],
		];

		$withoutGap = [
			'key' => 'loan',
			'phase' => ClosingLib::PHASE_RECONCILIATION,
			'status' => ClosingLib::STATUS_INFO,
			'weight' => 0,
			'balances' => ['16410000' => ['gap' => 0.0]],
		];

		// Jamais confronté : ni écart ni conformité, et surtout pas un écart par défaut.
		$untouched = [
			'key' => 'bank',
			'phase' => ClosingLib::PHASE_RECONCILIATION,
			'status' => ClosingLib::STATUS_INFO,
			'weight' => 0,
			'balances' => ['51210000' => ['gap' => NULL]],
		];

		$this->assertEquals(1, ClosingLib::summarizeChecks([$withGap, $withoutGap, $untouched])['gaps'], 'un seul des trois porte un écart');
		$this->assertEquals(0, ClosingLib::summarizeChecks([$withoutGap, $untouched])['gaps'], 'et sans écart, le compteur reste à zéro');
		$this->assertEquals(2, ClosingLib::summarizeChecks([$withoutGap, $untouched])['phases'][ClosingLib::PHASE_RECONCILIATION]['count'], 'les points informatifs comptent dans leur étape, sinon elle ne paraîtrait jamais');
		$this->assertEquals(0, ClosingLib::summarizeChecks([$withoutGap, $untouched])['phases'][ClosingLib::PHASE_RECONCILIATION]['total'], 'mais pas dans le verdict, qu\'ils ne rendent pas');

	}

	/**
	 * Le crédit de TVA à reporter ne compte pas dans la TVA déductible, alors qu'il en porte le préfixe.
	 *
	 * ⚠️ `44567` commence par `4456`. Une lecture par préfixe qui ne l'écarterait pas compterait un
	 * crédit reporté de l'an dernier comme de la TVA déductible de l'exercice, et le net serait faux
	 * du montant du report — un écart parfaitement crédible, que personne ne saurait expliquer.
	 */
	public function testTheCarriedVatCreditIsNotDeductibleVat(): void {

		$balances = [
			'44566000' => ['debit' => 2000.00, 'credit' => 0.0, 'accountLabel' => 'TVA déductible'],
			'44571000' => ['debit' => 0.0, 'credit' => 3000.00, 'accountLabel' => 'TVA collectée'],
			'44567000' => ['debit' => 500.00, 'credit' => 0.0, 'accountLabel' => 'Crédit de TVA à reporter'],
		];

		$amounts = ClosingLib::getVatAmounts($balances);

		$this->assertEquals(-1000.00, $amounts['net'], '2 000 de déductible contre 3 000 de collectée : 1 000 à payer');
		$this->assertEquals(2, count($amounts['toClear']), 'le crédit reporté n\'est pas un compte à virer');
		$this->assertEquals(FALSE, isset($amounts['toClear']['44567000']), 'et il n\'apparaît pas dans la liste');

	}

	/**
	 * Un acompte de TVA versé s'impute sur ce qui reste dû, et se solde avec le reste.
	 *
	 * C'est de la TVA déjà donnée à l'État : l'oublier surestimerait la dette de son montant. Mesuré
	 * le 2026-08-24, une seule base de développement en porte un vrai — les dix-huit autres écritures
	 * du compte 44581 sont des cotisations MSA mensualisées passées sur un compte d'État, ce que le
	 * tableau des soldes signale par ailleurs.
	 *
	 * Le reste de la famille 4458 n'entre pas : le remboursement demandé est un compte d'arrivée, et
	 * la racine 4458 n'est pas un compte sur lequel on écrit.
	 */
	public function testAPaidVatDepositCountsAsVatAlreadyGiven(): void {

		$balances = [
			'44571000' => ['debit' => 0.0, 'credit' => 3000.00, 'accountLabel' => 'TVA collectée'],
			'44566000' => ['debit' => 500.00, 'credit' => 0.0, 'accountLabel' => 'TVA déductible'],
			'44581000' => ['debit' => 900.00, 'credit' => 0.0, 'accountLabel' => 'Acompte de TVA'],
		];

		$amounts = ClosingLib::getVatAmounts($balances);

		$this->assertEquals(-1600.00, $amounts['net'], '3 000 collectés moins 500 de déductible et 900 déjà versés');
		$this->assertEquals(3, count($amounts['toClear']), 'et les trois comptes se soldent ensemble');

		// Sans l'acompte, la dette annoncée serait de 2 500 € au lieu de 1 600 : l'exploitant paierait
		// deux fois les 900 € qu'il a déjà versés.
		unset($balances['44581000']);
		$this->assertEquals(-2500.00, ClosingLib::getVatAmounts($balances)['net'], 'le contrôle sait trouver la différence');

		// Ce qui n'est pas de la TVA de la période reste dehors : compte d'arrivée et racine.
		$others = [
			'44583000' => ['debit' => 400.00, 'credit' => 0.0, 'accountLabel' => 'Remboursement demandé'],
			'44580000' => ['debit' => 3.00, 'credit' => 0.0, 'accountLabel' => 'État - Taxes sur le chiffre d\'affaires'],
		];

		$this->assertEquals([], ClosingLib::getVatAmounts($others)['toClear'], 'ni le remboursement ni la racine ne se soldent');

	}

	/**
	 * L'écriture de virement solde ce qu'elle trouve et tombe juste.
	 *
	 * Un compte débiteur se crédite, un compte créditeur se débite, et la contrepartie va au compte
	 * d'arrivée que le sens du net désigne. Une écriture déséquilibrée serait refusée par le journal,
	 * mais bien plus tard et sans dire pourquoi.
	 */
	public function testTheVatEntryBalances(): void {

		$balances = [
			'44566000' => ['debit' => 9144.39, 'credit' => 0.0, 'accountLabel' => 'TVA déductible'],
			'44562000' => ['debit' => 11765.28, 'credit' => 0.0, 'accountLabel' => 'TVA sur immobilisations'],
			'44571000' => ['debit' => 0.0, 'credit' => 10684.95, 'accountLabel' => 'TVA collectée'],
		];

		$amounts = ClosingLib::getVatAmounts($balances, new \Collection(['4456' => self::account('4456'), '4457' => self::account('4457')]));

		$this->assertEquals(10224.72, $amounts['net'], 'plus de déductible que de collectée : un crédit est dû');

		$accounts = [
			'debit' => ['eAccount' => self::account('44551'), 'accountLabel' => '44551000'],
			'credit' => ['eAccount' => self::account('44567'), 'accountLabel' => '44567000'],
		];

		$entry = ReconciliationLib::getVatEntryLines($amounts['toClear'], $amounts['net'], $accounts);

		$debit = 0.0;
		$credit = 0.0;

		foreach($entry as $line) {

			if($line['type'] === \journal\Operation::DEBIT) {
				$debit += $line['amount'];
			} else {
				$credit += $line['amount'];
			}

		}

		$this->assertEquals(4, count($entry), 'les trois comptes soldés, plus la contrepartie');
		$this->assertEquals(round($debit, 2), round($credit, 2), 'et l\'écriture tombe juste');
		$this->assertEquals(20909.67, round($debit, 2), 'pour le total des soldes virés');

		// La contrepartie est la dernière ligne, et c'est elle que la page relit pour savoir sur quelle
		// ligne poser le hash de l'écriture.
		$last = end($entry);

		$this->assertEquals('44567000', $last['accountLabel'], 'la contrepartie va au crédit à reporter');
		$this->assertEquals(\journal\Operation::DEBIT, $last['type'], 'au débit, puisqu\'un crédit de TVA est une créance');
		$this->assertEquals(10224.72, $last['amount'], 'pour le net');

	}

	/**
	 * Sans compte d'arrivée au plan, aucune écriture n'est proposée.
	 *
	 * Le cas ne devrait pas se produire : les deux comptes d'arrivée sont dans les trois plans
	 * génériques et dans les vingt plans de développement, vérifié le 2026-08-24. Mais un plan se
	 * modifie, et proposer une écriture sur un compte qui n'existe pas serait une impasse : l'écran
	 * le dit à la place. Le garde-fou est peu coûteux, son absence se paierait à la première
	 * structure qui aura fait le ménage dans ses comptes.
	 */
	public function testNoVatEntryWithoutAnArrivalAccount(): void {

		$toClear = ['44571000' => ['amount' => -1820.50, 'label' => 'TVA collectée', 'eAccount' => self::account('4457')]];

		$accounts = [
			'debit' => ['eAccount' => new \account\Account(), 'accountLabel' => '44551000'],
			'credit' => ['eAccount' => new \account\Account(), 'accountLabel' => '44567000'],
		];

		$this->assertEquals([], ReconciliationLib::getVatEntryLines($toClear, -1820.50, $accounts), 'rien à proposer sans le compte d\'arrivée');

		// Le contrôle sait trouver : avec le compte, l'écriture sort.
		$accounts['debit']['eAccount'] = self::account('44551');

		$this->assertEquals(2, count(ReconciliationLib::getVatEntryLines($toClear, -1820.50, $accounts)), 'et avec lui, les deux lignes sont là');

	}

	/**
	 * Le sens se saisit, parce qu'un montant ne le porte pas.
	 *
	 * Devoir 1 000 € et se voir reconnaître un crédit de 1 000 € s'écrivent avec les mêmes chiffres.
	 * La déclaration les met dans deux cases dont elle ne remplit jamais qu'une, et l'écran fait
	 * pareil : la colonne comptable ne porte un chiffre que sur la ligne que le solde désigne, la
	 * colonne de saisie accepte l'une ou l'autre.
	 */
	public function testTheVatSideIsStatedNotGuessed(): void {

		$debitLabel = \account\AccountLabelLib::pad(ReconciliationLib::VAT_DEBIT);
		$creditLabel = \account\AccountLabelLib::pad(ReconciliationLib::VAT_CREDIT);

		// La comptabilité dégage un crédit, la déclaration porte une somme à payer : le désaccord est
		// sur le sens, et c'est le seul écart qu'un montant unique ne saurait pas exprimer.
		//
		// Les soldes d'arrivée sont ceux que l'écriture laissera : rien à décaisser, un crédit à
		// reporter. C'est sur eux que la confrontation porte, et non sur le net, pour que le solde
		// d'un compte d'arrivée qui ne vient pas de l'exercice compte aussi.
		$accounts = [
			$debitLabel => ['after' => 0.0],
			$creditLabel => ['after' => 10224.72],
		];

		$balances = ClosingLib::withVatReconciliation(
			$accounts,
			10224.72,
			$this->vatReconciliations([$debitLabel => 1240.00]),
			new \Collection()
		);

		$this->assertEquals(NULL, $balances[$debitLabel]['accounting'], 'la comptabilité ne porte rien à décaisser');
		$this->assertEquals(1240.00, $balances[$debitLabel]['stated'], 'mais la déclaration si');
		$this->assertEquals(-1240.00, $balances[$debitLabel]['gap'], 'ce qui fait un écart du montant déclaré');

		$this->assertEquals(10224.72, $balances[$creditLabel]['accounting'], 'et le crédit est du côté de la comptabilité');
		$this->assertEquals(NULL, $balances[$creditLabel]['stated'], 'que la déclaration ne confirme pas');
		$this->assertEquals(NULL, $balances[$creditLabel]['gap'], 'donc rien à conclure sur cette ligne');

	}

	/** Des lignes de rapprochement de TVA, comme la page les fournit. */
	private function vatReconciliations(array $amounts): \Collection {

		$cReconciliation = new \Collection();

		foreach($amounts as $accountLabel => $amount) {
			$cReconciliation[$accountLabel] = new Reconciliation([
				'id' => 1,
				'accountLabel' => $accountLabel,
				'amount' => $amount,
				'source' => Reconciliation::MANUAL,
			]);
		}

		return $cReconciliation;

	}

	/**
	 * Un journal tel que le produit le donne : le module, et non un Element quelconque.
	 *
	 * `withCashState()` appelle `acceptUpdateBalance()`, qui n'existe que sur `cash\Register` et qui
	 * lit le moyen de paiement. Une fixture générique passerait la compilation et mentirait au
	 * premier appel.
	 */
	private function register(int $id, ?string $closedAt, float $balance, string $method = \payment\MethodLib::CASH, string $status = \cash\Register::ACTIVE): \cash\Register {

		return new \cash\Register([
			'id' => $id,
			'closedAt' => $closedAt,
			'balance' => $balance,
			'status' => $status,
			'paymentMethod' => new \AnonymousElement(['fqn' => $method]),
		]);

	}

	/**
	 * Les deux blocages sont distincts et portés séparément.
	 *
	 * Une clôture trop courte se répare depuis le journal, des opérations en attente s'importent
	 * depuis le menu d'import : ce ne sont pas les mêmes gestes, et un seul drapeau sur la ligne ne
	 * dirait pas lequel faire.
	 */
	public function testTheTwoCashBlockagesAreToldApart(): void {

		$cRegister = ClosingLib::withCashState(
			new \Collection([
				1 => $this->register(1, '2026-12-31', 0.0),
				2 => $this->register(2, '2026-05-31', 0.0),
			]),
			new \Collection([2 => new \AnonymousElement(['id' => 2])]),
			new \Collection([new \AnonymousElement(['register' => new \AnonymousElement(['id' => 1]), 'operations' => 71])]),
			[1 => 0.0, 2 => 0.0],
			'2026-12-31'
		);

		$this->assertEquals(71, $cRegister[1]['toImport'], 'le premier a des opérations en attente');
		$this->assertEquals(TRUE, $cRegister[1]['isImportBlocking'], 'ce qui bloque du côté de l\'import');
		$this->assertEquals(FALSE, $cRegister[1]['isCloseBlocking'], 'mais pas du côté de la clôture');

		$this->assertEquals(0, $cRegister[2]['toImport'], 'le second n\'a rien à importer');
		$this->assertEquals(TRUE, $cRegister[2]['isCloseBlocking'], 'mais sa clôture est trop courte');

	}

	/**
	 * Chaque point ouvre le plan comptable sur sa propre famille.
	 *
	 * Sans filtre, le geste proposé coûte plus qu'il ne rapporte : il faut retrouver ses comptes de
	 * cotisations parmi tout le plan. Et le filtre n'est pas le même d'un point à l'autre — c'est
	 * bien la raison pour laquelle il ne peut pas être écrit en dur dans le lien.
	 */
	public function testEachPointOpensThePlanOnItsOwnFamily(): void {

		$this->assertEquals((string)\account\AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS, ReconciliationLib::getAccountPrefix(ReconciliationLib::CHECK_SOCIAL), 'les cotisations ouvrent le plan sur le 646');
		$this->assertEquals((string)\account\AccountSetting::LOANS_CLASS, ReconciliationLib::getAccountPrefix(ReconciliationLib::CHECK_LOAN), 'et les emprunts sur le 16');

	}

	/**
	 * La colonne du tiers ne paraît qu'à plusieurs : elle sert à savoir de qui est l'avis, et un
	 * exploitant seul n'a personne à distinguer. L'afficher pour lui ajouterait une colonne vide à
	 * chaque clôture.
	 */
	public function testTheThirdPartyColumnOnlyShowsWithSeveralAssociates(): void {

		$plusieurs = $this->renderSocialTable(charge: 6717.00, associates: 3);
		$seul = $this->renderSocialTable(charge: 6717.00, associates: 1);

		$this->assertDiffer($seul, $plusieurs, 'la colonne paraît à plusieurs associés, et jamais pour un exploitant seul');

	}

	/**
	 * Trois états pour le tiers, et trois gestes différents.
	 *
	 * Le sous-compte de cotisations n'est souvent même pas créé au plan : `findByAccountNumber()`
	 * remonte alors au compte générique 646, partagé par toutes les lignes. Proposer d'y associer un
	 * tiers rattacherait le même à tout le monde, et le modifier depuis une ligne les modifierait
	 * toutes. Le premier geste est donc de créer le compte.
	 */
	public function testTheThirdPartyCellAsksForWhatIsMissing(): void {

		$sansCompte = $this->renderSocialTable(charge: 2239.00, associates: 2);

		$this->assertEquals(TRUE, str_contains($sansCompte, '/account/:create'), 'sans compte au plan, on propose de le créer');
		$this->assertEquals(FALSE, str_contains($sansCompte, '/account/:update'), 'et non d\'y rattacher un tiers, qui irait au compte générique');

	}

	/** Les comptes qu'un point accepte : un seul pour la MSA, un par emprunt pour les emprunts. */
	public function testAccountLabelsComeFromTheCheck(): void {

		$social = ReconciliationLib::getAccountLabels($this->socialCheck(charge: 8940.00, stated: NULL));
		$loan = ReconciliationLib::getAccountLabels($this->loanCheck(['debit' => 0.0, 'credit' => 18432.17], NULL));

		$this->assertEquals([self::SOCIAL_ACCOUNT], $social, 'chaque avis MSA sous le compte de son exploitant');
		$this->assertEquals([self::LOAN_ACCOUNT], $loan, 'chaque emprunt sous son propre compte');

	}

	/**
	 * Les quatre points qui recevaient une pièce la reçoivent toujours, ligne par ligne : le refus des
	 * lignes sans pièce ne doit pas les toucher.
	 */
	public function testTheExistingPointsStillReceiveTheirFile(): void {

		$fw = new \FailWatch();

		$social = ReconciliationLib::getFileTarget($this->socialCheck(charge: 8940.00, stated: NULL), self::SOCIAL_ACCOUNT);
		$loan = ReconciliationLib::getFileTarget($this->loanCheck(['debit' => 0.0, 'credit' => 18432.17], NULL), self::LOAN_ACCOUNT);

		$this->assertEquals(
			[[FileLib::TYPE_SOCIAL, self::SOCIAL_ACCOUNT], [FileLib::TYPE_LOAN, self::LOAN_ACCOUNT], TRUE],
			[$social, $loan, $fw->ok()],
			'l\'avis MSA et le tableau d\'amortissement se rangent sous leur compte, sans refus'
		);

	}

	/**
	 * Une ligne confrontée sans pièce à elle refuse le dépôt, même par un POST fabriqué : la ligne des
	 * charges de la paie, dont le récapitulatif est posé sur celle des salaires, et celle des intérêts
	 * d'un emprunt, qui se lisent sur le tableau du capital. Sans ce refus, la première rangerait un
	 * second récapitulatif, et la seconde ferait échouer getFileType(), qui n'a pas de type pour elle.
	 */
	public function testALineWithoutFileRefusesTheUpload(): void {

		$payroll = [
			'key' => ReconciliationLib::CHECK_PAYROLL,
			'balances' => [
				'641' => ['hasFile' => TRUE],
				'645' => ['hasFile' => FALSE],
			],
		];

		$loanInterest = [
			'key' => ReconciliationLib::CHECK_LOAN_INTEREST,
			'balances' => [
				self::LOAN_ACCOUNT => ['hasFile' => FALSE],
			],
		];

		$fw = new \FailWatch();
		$salary = ReconciliationLib::getFileTarget($payroll, '641');
		$this->assertEquals([[FileLib::TYPE_PAYROLL, '641'], TRUE], [$salary, $fw->ok()], 'le récapitulatif de paie se dépose sur la ligne des salaires');

		$fw = new \FailWatch();
		$social = ReconciliationLib::getFileTarget($payroll, '645');
		$this->assertEquals([['', ''], TRUE], [$social, $fw->has('Reconciliation::fileNotExpected')], 'aucun second récapitulatif sur la ligne des charges');

		$fw = new \FailWatch();
		$interest = ReconciliationLib::getFileTarget($loanInterest, self::LOAN_ACCOUNT);
		$this->assertEquals([['', ''], TRUE], [$interest, $fw->has('Reconciliation::fileNotExpected')], 'aucune pièce sur la ligne d\'intérêts, qui lit le tableau du capital');

	}

	/** Un compte que le point ne confronte pas ne reçoit rien, avant même la question de la pièce. */
	public function testAnUnknownAccountRefusesTheUpload(): void {

		$fw = new \FailWatch();

		$target = ReconciliationLib::getFileTarget($this->loanCheck(['debit' => 0.0, 'credit' => 18432.17], NULL), self::LOAN_OTHER_ACCOUNT);

		$this->assertEquals([['', ''], TRUE], [$target, $fw->has('Reconciliation::accountNotReconcilable')], 'un emprunt que l\'exercice ne porte pas');

	}

	/**
	 * Ce qui est enregistré se relit tel quel, et se remplace sans se dupliquer : l'index unique
	 * n'admet qu'une ligne par compte, et redéposer un tableau corrigé est un geste normal.
	 */
	public function testRecordReplacesInsteadOfDuplicating(): void {

		$eFinancialYear = $this->openFinancialYear();

		ReconciliationLib::record($eFinancialYear, ReconciliationLib::CHECK_LOAN, self::LOAN_ACCOUNT, new Reconciliation(['amount' => 18432.17]));
		ReconciliationLib::record($eFinancialYear, ReconciliationLib::CHECK_LOAN, self::LOAN_ACCOUNT, new Reconciliation(['amount' => 17000.00]));

		$cReconciliation = ReconciliationLib::getByCheck($eFinancialYear, ReconciliationLib::CHECK_LOAN);

		$this->assertEquals(1, $cReconciliation->count(), 'une seule ligne pour ce compte');
		$this->assertEquals(17000.00, (float)$cReconciliation[self::LOAN_ACCOUNT]['amount'], 'et c\'est la dernière valeur qui vaut');

	}

	/**
	 * Le contrôle du contrôle : `testRecordReplacesInsteadOfDuplicating` conclurait pareil si
	 * `record()` n'écrivait rien du tout. La ligne doit donc exister, avec sa valeur.
	 */
	public function testRecordReallyWrites(): void {

		$eFinancialYear = $this->openFinancialYear();

		ReconciliationLib::record($eFinancialYear, ReconciliationLib::CHECK_LOAN, self::LOAN_ACCOUNT, new Reconciliation(['amount' => 18432.17]));

		$cReconciliation = ReconciliationLib::getByCheck($eFinancialYear, ReconciliationLib::CHECK_LOAN);

		$this->assertEquals(TRUE, $cReconciliation->offsetExists(self::LOAN_ACCOUNT), 'la ligne a bien été écrite');
		$this->assertEquals(18432.17, (float)$cReconciliation[self::LOAN_ACCOUNT]['amount'], 'avec le montant saisi');

	}

	/**
	 * Sur un exercice qui ne se saisit plus — une simulation de clôture, ou un compte sans droit
	 * d'écriture — le rapprochement se lit et ne s'édite pas.
	 *
	 * Le chemin ne s'atteint pas depuis le produit en dev, où l'utilisateur connecté peut toujours
	 * écrire : sans ce test, il ne serait jamais exécuté. Et un formulaire affiché là où il n'a aucun
	 * effet apprendrait à l'utilisateur que ses saisies se perdent parfois.
	 */
	public function testAClosedYearShowsTheAmountWithoutAField(): void {

		$rendered = new TestReconciliationAiUi()->readOnly([
			'16410000' => ['label' => 'n°16410000 Emprunt', 'stated' => 18432.17],
			'16420000' => ['label' => 'n°16420000 Emprunt', 'stated' => NULL],
		]);

		$this->assertEquals(FALSE, str_contains($rendered, '<input'), 'aucun champ n\'est proposé');

	}

	/**
	 * Le récapitulatif annuel de paie se confronte par racine, 641 et 645, sous-comptes additionnés. Les
	 * rémunérations des associés et des gérants (64116, 64117) n'ont pas de bulletin, donc pas de ligne au
	 * récapitulatif : les compter ferait paraître un écart de 22 000 € chez une structure, qui en porte autant
	 * sur son 64117002.
	 */
	public function testPayrollBalancesLeaveOutThePartnersPay(): void {

		$trialBalance = [
			'64111000' => ['debit' => 9000.0, 'credit' => 0.0],
			'64120000' => ['debit' => 1000.0, 'credit' => 0.0],
			'64117002' => ['debit' => 22000.0, 'credit' => 0.0],
			'64116000' => ['debit' => 5000.0, 'credit' => 0.0],
			'64510000' => ['debit' => 4200.0, 'credit' => 200.0],
			'64600000' => ['debit' => 3000.0, 'credit' => 0.0],
		];

		$this->assertEquals(
			[
				'64100000' => ['account' => '641', 'debit' => 10000.0, 'credit' => 0.0],
				'64500000' => ['account' => '645', 'debit' => 4200.0, 'credit' => 200.0],
			],
			ClosingLib::getPayrollBalances($trialBalance),
			'une ligne par racine, sans 64116, 64117 ni les cotisations de l\'exploitant (646)'
		);

		$this->assertEquals(
			[],
			ClosingLib::getPayrollBalances(['64117002' => ['debit' => 22000.0, 'credit' => 0.0], '64510000' => ['debit' => 800.0, 'credit' => 0.0]]),
			'un gérant sans salarié n\'a pas de récapitulatif à confronter'
		);

	}

	/**
	 * Les intérêts que détaillent les tableaux d'amortissement. Au plan agricole 6611, 6612 et 6613, sans
	 * les crédits de campagne (6614) ni les agios (6618) ; au plan général et pour une association, 6611
	 * sans 66117, et sans les intérêts des comptes courants (6615).
	 */
	public function testLoanInterestTotalFollowsThePlan(): void {

		$trialBalance = [
			'66110000' => ['debit' => 1000.0, 'credit' => 0.0],
			'66117000' => ['debit' => 40.0, 'credit' => 0.0],
			'66120000' => ['debit' => 300.0, 'credit' => 0.0],
			'66130000' => ['debit' => 20.0, 'credit' => 0.0],
			'66140000' => ['debit' => 70.0, 'credit' => 0.0],
			'66150000' => ['debit' => 15.0, 'credit' => 0.0],
			'66180000' => ['debit' => 5.0, 'credit' => 0.0],
		];

		$totals = [];

		foreach([FinancialYear::AGRICULTURAL, FinancialYear::GENERAL, FinancialYear::ASSOCIATION] as $plan) {
			$totals[$plan] = ClosingLib::getLoanInterestTotal($trialBalance, new FinancialYear(['plan' => $plan]));
		}

		$this->assertEquals(
			[FinancialYear::AGRICULTURAL => 1360.0, FinancialYear::GENERAL => 1000.0, FinancialYear::ASSOCIATION => 1000.0],
			$totals,
			'agricole : 1 000 + 40 + 300 + 20 ; général et association : le 6611 sans son 66117'
		);

	}

	/**
	 * Chaque emprunt mouvementé a sa ligne d'intérêts, celui que l'année a soldé compris, puisqu'il a
	 * porté des intérêts jusqu'à sa dernière échéance. Les intérêts courus (1688) et la prime de
	 * remboursement (169) n'ont pas de tableau.
	 */
	public function testLoanInterestLinesKeepTheRepaidLoan(): void {

		$lines = ClosingLib::getLoanInterestBalances([
			'16410000' => ['debit' => 5000.0, 'credit' => 40000.0],
			'16420000' => ['debit' => 8000.0, 'credit' => 8000.0],
			'16880000' => ['debit' => 0.0, 'credit' => 120.0],
			'16900000' => ['debit' => 300.0, 'credit' => 0.0],
			'44566000' => ['debit' => 10.0, 'credit' => 0.0],
		]);

		$this->assertEquals(['16410000', '16420000'], array_map(strval(...), array_keys($lines)), 'les deux emprunts, soldé compris, et rien d\'autre');

	}

	/**
	 * L'écart des intérêts est unique et attend chaque tableau : un seul emprunt saisi sur deux ne se
	 * confronte pas au total des deux. Aucune ligne ne porte d'écart, et aucune ne reçoit de pièce : le
	 * tableau déposé pour le capital se montre tel quel.
	 */
	public function testLoanInterestGapWaitsForEveryLoan(): void {

		$balances = $this->loanBalances([
			self::LOAN_ACCOUNT => ['debit' => 5000.0, 'credit' => 40000.0],
			self::LOAN_OTHER_ACCOUNT => ['debit' => 8000.0, 'credit' => 8000.0],
		]);

		$cFileLoan = new \Collection([self::LOAN_ACCOUNT => new File(['id' => 7])]);

		$partial = ClosingLib::withLoanInterestReconciliation($balances, 1360.0, $this->reconciliations([self::LOAN_ACCOUNT => 1000.0]), $cFileLoan);

		$this->assertEquals([NULL, NULL, 1000.0, NULL], [$partial['stated'], $partial['gap'], $partial['balances'][self::LOAN_ACCOUNT]['stated'], $partial['balances'][self::LOAN_OTHER_ACCOUNT]['stated']], 'un tableau sur deux : pas encore confronté');

		$complete = ClosingLib::withLoanInterestReconciliation($balances, 1360.0, $this->reconciliations([self::LOAN_ACCOUNT => 1000.0, self::LOAN_OTHER_ACCOUNT => 350.0]), $cFileLoan);

		$this->assertEquals([1350.0, 10.0], [$complete['stated'], $complete['gap']], 'les deux tableaux : 1 360 en comptabilité contre 1 350, 10 € de plus que le papier');
		$this->assertEquals([NULL, NULL], array_column($complete['balances'], 'gap'), 'aucune ligne ne porte l\'écart');
		$this->assertEquals([FALSE, FALSE], array_column($complete['balances'], 'hasFile'), 'aucune ligne ne reçoit de pièce');
		$this->assertEquals([7, NULL], [$complete['balances'][self::LOAN_ACCOUNT]['eFile']['id'], $complete['balances'][self::LOAN_OTHER_ACCOUNT]['eFile']['id'] ?? NULL], 'le tableau du capital se montre sur sa ligne');
		$this->assertEquals(TRUE, ClosingLib::hasReconciliationGap($complete), 'l\'écart du point se voit');

	}

	/**
	 * Le solde se lit dans le sens de la pièce : ce que la structure doit à l'associé au crédit, une
	 * caution, une paie ou un placement au débit. Une ligne non saisie n'a pas d'écart, une ligne saisie
	 * à l'identique en a un nul.
	 */
	public function testBalanceReconciliationReadsTheSenseOfThePiece(): void {

		$associate = ClosingLib::withBalanceReconciliation(
			['45510000' => ['debit' => 1000.0, 'credit' => 4000.0], '45520000' => ['debit' => 0.0, 'credit' => 500.0]],
			$this->reconciliations(['45510000' => 2800.0]),
			new \Collection(),
			TRUE
		);

		$this->assertEquals([3000.0, 2800.0, 200.0], [$associate['45510000']['amount'], $associate['45510000']['stated'], $associate['45510000']['gap']], 'le compte courant doit 3 000 €, le relevé 2 800 : 200 € de plus en comptabilité');
		$this->assertEquals([500.0, NULL, NULL], [$associate['45520000']['amount'], $associate['45520000']['stated'], $associate['45520000']['gap']], 'sans relevé saisi, pas d\'écart');

		$deposit = ClosingLib::withBalanceReconciliation(['27500000' => ['debit' => 500.0, 'credit' => 0.0]], $this->reconciliations(['27500000' => 500.0]), new \Collection(), FALSE);

		$this->assertEquals([500.0, 0.0], [$deposit['27500000']['amount'], $deposit['27500000']['gap']], 'la caution au débit, confrontée à l\'identique');

	}

	/** Le récapitulatif de paie se dépose une fois, sur la ligne 641 ; les autres points reçoivent une pièce par compte. */
	public function testPayrollReceivesItsFileOnTheSalaryLine(): void {

		$payroll = ClosingLib::withBalanceReconciliation(
			['64100000' => ['debit' => 10000.0, 'credit' => 0.0], '64500000' => ['debit' => 4000.0, 'credit' => 0.0]],
			new \Collection(),
			new \Collection(),
			FALSE,
			'64100000'
		);

		$this->assertEquals(['64100000' => TRUE, '64500000' => FALSE], array_map(fn(array $line) => $line['hasFile'], $payroll), 'le 641 seul');

		$placement = ClosingLib::withBalanceReconciliation(['50100000' => ['debit' => 2000.0, 'credit' => 0.0], '50300000' => ['debit' => 600.0, 'credit' => 0.0]], new \Collection(), new \Collection(), FALSE);

		$this->assertEquals([TRUE, TRUE], array_column($placement, 'hasFile'), 'un relevé par compte de placement');

	}

	/** Le 509, créditeur, et le 5088, intérêts courus, ne sont sur aucun relevé de placement. */
	public function testPlacementBalancesLeaveOutWhatNoStatementShows(): void {

		$lines = ClosingLib::getPlacementBalances([
			'50100000' => ['debit' => 2000.0, 'credit' => 0.0],
			'50300000' => ['debit' => 600.0, 'credit' => 600.0],
			'50880000' => ['debit' => 45.0, 'credit' => 0.0],
			'50900000' => ['debit' => 0.0, 'credit' => 300.0],
			'51200000' => ['debit' => 900.0, 'credit' => 0.0],
		]);

		$this->assertEquals(['50100000'], array_map(strval(...), array_keys($lines)), 'le 501 seul : le 503 est soldé');

	}

	/**
	 * L'alerte des écarts s'affiche sur l'étape des pièces : un écart d'un point resté à l'inventaire n'y
	 * est pas compté, puisqu'il n'y figure pas.
	 */
	public function testGapsCountOnlyOnTheReconciliationPhase(): void {

		$line = ['gap' => 200.0];

		$summary = ClosingLib::summarizeChecks([
			['key' => 'associateAccount', 'phase' => ClosingLib::PHASE_INVENTORY, 'status' => ClosingLib::STATUS_WATCH, 'weight' => 0, 'balances' => [$line]],
			['key' => 'placement', 'phase' => ClosingLib::PHASE_RECONCILIATION, 'status' => ClosingLib::STATUS_INFO, 'weight' => 0, 'balances' => [$line]],
		]);

		$this->assertEquals(1, $summary['gaps'], 'le placement seul');

	}

	/**
	 * Les champs de la table, tels que la carte les compose depuis les soldes.
	 *
	 * Recopiés du rendu plutôt qu'extraits d'une méthode partagée : ce que la carte pose sur chaque
	 * ligne fait partie de ce qui est vérifié, et un helper commun ferait passer une composition
	 * fausse pour juste des deux côtés à la fois.
	 */
	private function loanFields(array $check): array {

		$fields = [];

		foreach($check['balances'] as $accountLabel => $balance) {
			$fields[$accountLabel] = [
				'label' => 'n°'.$accountLabel,
				'name' => 'Emprunt',
				'notes' => [\util\TextUi::money(round($balance['debit'], 2)).' remboursés dans l\'exercice'],
				'stated' => $balance['stated'],
				'accounting' => $balance['capital'],
				'gap' => $balance['gap'],
				'reference' => (string)$accountLabel,
				'eFile' => $balance['eFile'],
				'fileLabel' => 'Déposer le tableau',
			];
		}

		return $fields;

	}

	private function socialHeaders(int $associates = 1): array {

		return [
			'subject' => 'Compte de cotisations',
			'thirdParty' => ($associates > 1) ? 'Tiers' : NULL,
			'accounting' => 'Montant en comptabilité',
			'stated' => 'Cotisations appelées au titre de 2025',
		];

	}

	/** Les en-têtes du point des emprunts, tels que la carte les compose. */
	private function loanHeaders(): array {

		return [
			'subject' => 'Emprunt',
			'accounting' => 'Montant en comptabilité',
			'stated' => 'Capital restant dû sur le tableau d\'amortissement au 31/12/2025',
		];

	}

	/** Un exercice ouvert de la structure de référence, pour les deux tests qui écrivent. */
	private function openFinancialYear(): FinancialYear {

		$eFinancialYear = FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ouvert courant sur la structure de référence #'.static::STRUCTURE);
		}

		return $eFinancialYear;

	}

	/** Le rendu de la carte, tel que l'écran de clôture le produit. */
	private function detail(array $check): string {

		return new TestReconciliationAiUi()->detail($this->eStructure, $this->financialYear(), $check);

	}

	/**
	 * Un exercice monté en mémoire : ce qui décide du rendu, c'est le point qu'on lui passe, et les
	 * exercices de la structure de référence bougent au gré des essais manuels.
	 */
	private function financialYear(): FinancialYear {

		return new FinancialYear([
			'id' => 1,
			'startDate' => '2025-01-01',
			'endDate' => '2025-12-31',
			'status' => FinancialYear::OPEN,
		]);

	}

	/** Le point des cotisations, dans l'état où on veut le voir rendu. */
	private function socialCheck(float $charge, ?float $stated, float $debt = 0.0, float $paid = 0.0, int $associates = 1): array {

		$cReconciliation = ($stated === NULL) ? new \Collection() : $this->reconciliations([self::SOCIAL_ACCOUNT => $stated]);

		$balances = ClosingLib::withSocialReconciliation(
			[self::SOCIAL_ACCOUNT => ['amount' => $charge, 'label' => 'Cotisations exploitant']],
			$cReconciliation,
			new \Collection(),
			['eAccount' => self::account('431'), 'accountLabel' => '43100000'],
			new \Collection(['646' => self::account('646')])
		);

		return [
			'key' => 'social',
			'balances' => $balances,
			'debt' => $debt,
			'paid' => $paid,
			'debtAccountLabel' => '43100000',
			'associates' => $associates,
			'otherSocialAccounts' => [],
		];

	}

	/** La table des cotisations, pour une charge et un nombre d'associés donnés. */
	private function renderSocialTable(float $charge, int $associates): string {

		$check = $this->socialCheck(charge: $charge, stated: NULL, associates: $associates);

		return new TestReconciliationAiUi()->table($this->eStructure, $this->financialYear(), $check, $this->socialFields($check), $this->socialHeaders($associates));

	}

	/** Les champs du point des cotisations, tels que la carte les compose. */
	private function socialFields(array $check): array {

		$fields = [];

		foreach($check['balances'] as $accountLabel => $balance) {
			$fields[$accountLabel] = [
				'label' => 'n°'.$accountLabel,
				'name' => $balance['accountLabel'],
				'notes' => [],
				'thirdParty' => new TestReconciliationAiUi()->thirdParty($this->eStructure, $balance),
				'stated' => $balance['stated'],
				'accounting' => $balance['charge'],
				'gap' => $balance['gap'],
				'reference' => (string)$accountLabel,
				'eFile' => $balance['eFile'],
				'fileLabel' => "Déposer l'avis",
			];
		}

		return $fields;

	}

	/**
	 * Un compte du plan, monté en mémoire.
	 *
	 * L'écriture proposée nomme des comptes réels : sans eux, il n'y a rien à rendre, et c'est même
	 * ce que le Lib garantit — un compte introuvable au plan ne produit aucune écriture.
	 */
	private static function account(string $class): \account\Account {


		return new \account\Account(['id' => 1, 'class' => $class]);

	}

	/** Le point des emprunts, réduit à un seul compte : le sens de l'écart se lit ligne à ligne. */
	private function loanCheck(array $balance, ?float $stated): array {

		$cReconciliation = ($stated === NULL) ? new \Collection() : $this->reconciliations([self::LOAN_ACCOUNT => $stated]);

		$balances = ClosingLib::withLoanReconciliation(
			$this->loanBalances([self::LOAN_ACCOUNT => $balance]),
			$cReconciliation,
			new \Collection(),
			['eAccount' => self::account('661'), 'accountLabel' => '66110000'],
			new \Collection(['1641' => self::account('1641')]),
			['eAccount' => self::account('616'), 'accountLabel' => '61600000']
		);

		return [
			'key' => 'loan',
			'balances' => $balances,
			'amount' => round($balance['debit'] - $balance['credit'], 2),
			'gapTotal' => ClosingLib::getLoanGapTotal($balances),
			// En comptabilité d'engagement, comme getChecks() le décide.
			'hasDebit' => (ClosingLib::getLoanDebitAccounts($balances) !== []),
			// Le point se rend ici sans échéancier, la forme que getChecksData() pose quand les emprunts ne sont pas reliés.
			'loanSchedule' => [],
		];

	}

	/**
	 * Des soldes dans la forme que rend TrialBalanceLib, à-nouveau compris (fillOpening()) : la clé est
	 * le numéro, accountLabel l'intitulé.
	 */
	private function loanBalances(array $accounts): array {

		$balances = [];

		foreach($accounts as $accountLabel => $balance) {
			$balances[$accountLabel] = [
				'account' => '16',
				'accountDetail' => $accountLabel,
				'debit' => $balance['debit'],
				'credit' => $balance['credit'],
				'accountLabel' => 'Emprunt',
				'opening' => 0.0,
				'openingDebit' => 0.0,
			];
		}

		return $balances;

	}

	/** Des rapprochements indexés par compte, comme le Lib les rend. */
	private function reconciliations(array $amounts): \Collection {

		$cReconciliation = new \Collection();

		foreach($amounts as $accountLabel => $amount) {
			$cReconciliation[$accountLabel] = new Reconciliation([
				'id' => 1,
				'accountLabel' => $accountLabel,
				'amount' => $amount,
				// La provenance est lue par l'écran, qui distingue un montant saisi d'un montant lu
				// dans la pièce : l'omettre laissait un avertissement PHP à chaque assertion.
				'source' => Reconciliation::MANUAL,
			]);
		}

		return $cReconciliation;

	}

}

/**
 * Le rendu des deux cartes est `protected` : il n'a rien à faire hors de l'écran de clôture, et le
 * rendre public l'annoncerait à tort comme un point d'entrée. Cette classe fille l'ouvre pour le
 * test seul.
 */
class TestReconciliationAiUi extends \financialYear\FinancialYearUi {

	public function table(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check, array $fields, array $headers): string {

		return $this->getReconciliationTable($eStructure, $eFinancialYear, $check, $fields, $headers);

	}

	public function thirdParty(\structure\Structure $eStructure, array $balance): string {

		return $this->getReconciliationThirdParty($eStructure, $balance);

	}

	public function readOnly(array $fields): string {

		return $this->getReconciliationReadOnly($fields);

	}

	public function detail(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		return match($check['key']) {
			'social' => $this->closeCheckSocial($eStructure, $eFinancialYear, $check),
			'loan' => $this->closeCheckLoan($eStructure, $eFinancialYear, $check),
		};

	}

}
?>
