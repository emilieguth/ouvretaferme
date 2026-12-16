<?php
namespace cash;

/**
 * Les opérations encore à importer que la clôture d'un cahier de caisse laisserait derrière elle.
 *
 * Le mécanisme protégé : `SuggestionLib::importCreate()` redate au lendemain de la clôture toute
 * suggestion qui tombe dans la période close, une période close n'acceptant plus aucune écriture.
 * Rien n'est perdu, mais rien n'entre à sa date. Mesuré le 2026-08-30 sur le cahier n°1 de la
 * structure 7 en dev : 7 ventes en espèces du 6 au 21 août attendaient d'être importées, la carte
 * de clôture proposait un « Valider et clôturer » vert, et les 7 seraient entrées au 22 août.
 *
 * La couleur de la carte tient à ce compte : `getClosing()` ne le voyait pas, ses trois garde-fous
 * ne regardant que le solde et le compte Stripe. Le compte lui-même est ce qui se teste ici.
 *
 * `getClosing()` elle-même n'est pas visée : elle commence par `canWrite()`, qui rend faux sans
 * utilisateur connecté et vide la carte entière — le test passerait alors au vert pour la mauvaise
 * raison, comme constaté sur ClosingWarning.
 *
 * Rien n'est écrit ni lu en base : le comptage ne travaille que sur les collections que la page lui
 * passe.
 *
 * Lancement : dev/test package=cash file=ClosingSuggestions
 */
class ClosingSuggestionsTest extends \account\AccountingTest {

	private const CLOSE_DATE = '2026-08-21';

	/**
	 * Le cas de l'écran : des ventes de la période attendent encore d'être importées.
	 */
	public function testSuggestionsBeforeTheCloseDateAreCounted(): void {

		$count = SuggestionLib::countUntilClose($this->suggestions(['2026-08-06', '2026-08-13']), self::CLOSE_DATE);

		$this->assertEquals(2, $count, 'les deux suggestions antérieures à la clôture sont comptées');

	}

	/**
	 * Une suggestion datée du jour même de la clôture est enfermée elle aussi : `isClosedByDate()`
	 * refuse `date <= closedAt`, borne incluse.
	 */
	public function testASuggestionOnTheCloseDateIsCounted(): void {

		$count = SuggestionLib::countUntilClose($this->suggestions([self::CLOSE_DATE]), self::CLOSE_DATE);

		$this->assertEquals(1, $count, 'la borne est incluse');

	}

	/**
	 * Ce qui suit la clôture n'est pas menacé : la période reste ouverte, l'import y entrera à sa
	 * date. Compter ces suggestions-là ferait passer en orange toutes les cartes du produit.
	 */
	public function testSuggestionsAfterTheCloseDateAreNotCounted(): void {

		$count = SuggestionLib::countUntilClose($this->suggestions(['2026-08-22', '2026-08-28']), self::CLOSE_DATE);

		$this->assertEquals(0, $count, 'rien de postérieur à la clôture n\'est compté');

	}

	/**
	 * Une suggestion dont la contrepartie est déjà saisie au cahier ne manque à personne : son
	 * montant y est, il reste à la rapprocher, et `Cash::acceptReconcile()` ne regarde que la source
	 * de l'opération — la clôture ne ferme pas cette porte-là.
	 */
	public function testAnAlreadyMatchedSuggestionIsNotCounted(): void {

		$cSuggestion = $this->suggestions(['2026-08-06']);
		$cSuggestion[Cash::BANK_CASHFLOW]->first()['cCashMatch'] = new \Collection([new Cash(['id' => 1])]);

		$this->assertEquals(0, SuggestionLib::countUntilClose($cSuggestion, self::CLOSE_DATE), 'une contrepartie déjà saisie ne compte pas');

	}

	/**
	 * Seules les suggestions bancaires portent `cCashMatch`, `fillCashMatch()` n'étant appelée que
	 * sur celles-là : les quatre autres origines arrivent sans la propriété, et la lire ne doit rien
	 * lever ni les écarter du compte.
	 */
	public function testASuggestionWithoutMatchPropertyIsCounted(): void {

		$cSuggestionAll = [
			Cash::SELL_SALE => new \Collection([new Cash(['date' => '2026-08-06'])]),
		];

		$this->assertEquals(1, SuggestionLib::countUntilClose($cSuggestionAll, self::CLOSE_DATE), 'la propriété absente ne fait ni erreur ni exclusion');

	}

	/**
	 * Les cinq origines comptent ensemble : une vente et une facture sont deux opérations qui
	 * manqueront au cahier, l'origine n'y change rien.
	 */
	public function testAllSourcesCountTogether(): void {

		$cSuggestionAll = [
			Cash::SELL_SALE => new \Collection([new Cash(['date' => '2026-08-06'])]),
			Cash::SELL_INVOICE => new \Collection([new Cash(['date' => '2026-08-07'])]),
			Cash::WALLET => new \Collection([new Cash(['date' => '2026-08-28'])]),
		];

		$this->assertEquals(2, SuggestionLib::countUntilClose($cSuggestionAll, self::CLOSE_DATE), 'les origines s\'additionnent, la borne s\'applique à toutes');

	}

	/**
	 * Contrôle du contrôle : les cas négatifs ci-dessus rendent zéro, ce que rendrait aussi un
	 * comptage qui aurait cessé de compter. Une liste vide doit rendre zéro sans rien lever.
	 */
	public function testNoSuggestionCountsZero(): void {

		$this->assertEquals(0, SuggestionLib::countUntilClose([], self::CLOSE_DATE), 'aucune origine, aucun compte');
		$this->assertEquals(0, SuggestionLib::countUntilClose($this->suggestions([]), self::CLOSE_DATE), 'une origine vide non plus');

	}

	/**
	 * La liste des mois dit ce que chaque mois a encore à importer, par la même lecture que la tuile : la somme des mois
	 * jusqu'à la clôture vaut le compte de `countUntilClose()`, une contrepartie déjà saisie ne compte pas, et un mois
	 * sans suggestion vaut zéro. Le cas de l'écran : octobre attendait 2 opérations à importer, que sa ligne taisait.
	 */
	public function testSuggestionsAreCountedByMonth(): void {

		$cSuggestionAll = $this->suggestions(['2026-09-28', '2026-10-06', '2026-10-13', '2026-11-02']);
		$cSuggestionAll[Cash::BANK_CASHFLOW]->first()['cCashMatch'] = new \Collection([new Cash(['id' => 1])]);
		$cSuggestionAll[Cash::SELL_SALE] = new \Collection([new Cash(['date' => '2026-10-20'])]);

		$counts = SuggestionLib::countByMonth($cSuggestionAll, ['2026-11', '2026-10', '2026-09', '2026-08']);

		$this->assertEquals(['2026-11' => 1, '2026-10' => 3, '2026-09' => 0, '2026-08' => 0], $counts, 'chaque mois a son compte, toutes origines, sans la contrepartie saisie');
		$this->assertEquals(SuggestionLib::countUntilClose($cSuggestionAll, '2026-10-31'), $counts['2026-10'] + $counts['2026-09'] + $counts['2026-08'], 'la tuile et la liste des mois comptent les mêmes suggestions');

	}

	/**
	 * « Tout importer » et « Tout ignorer » demandent `CashSetting::SUGGESTIONS_MASS_MIN` lignes, comptées dans ce que
	 * le panneau montre : trois lignes du cahier dont deux jusqu'à fin octobre ouvrent les gestes au cahier entier, pas
	 * au panneau borné à octobre (`?bound`).
	 */
	public function testTheMassGesturesCountTheLinesThePanelShows(): void {

		$eRegister = new Register();

		$cSuggestionAll = $this->suggestions(['2026-10-06', '2026-10-13', '2026-11-02']);
		$shown = SuggestionLib::filterUntilClose($cSuggestionAll, '2026-10-31');

		$this->assertEquals(3, CashSetting::SUGGESTIONS_MASS_MIN, 'le seuil demandé le 2026-12-08');
		$this->assertTrue($eRegister->acceptSuggestionsMass($cSuggestionAll[Cash::BANK_CASHFLOW]->count()), 'trois lignes au cahier entier');
		$this->assertFalse($eRegister->acceptSuggestionsMass($shown[Cash::BANK_CASHFLOW]->count()), 'deux lignes jusqu\'à fin octobre');
		$this->assertFalse($eRegister->acceptSuggestionsMass(1), 'une ligne');

	}

	/**
	 * Une suggestion hors des mois de la liste n'y entre pas : la liste ne prend pas une ligne qu'aucun mois n'affiche.
	 */
	public function testASuggestionOutsideTheMonthsIsNotCounted(): void {

		$this->assertEquals(['2026-10' => 0], SuggestionLib::countByMonth($this->suggestions(['2026-12-01']), ['2026-10']), 'le mois absent ne se crée pas');

	}

	/**
	 * Le cahier et ses lignes du cas « Importer et valider », sans base : le calcul ne lit que ce que la page lui passe.
	 * Un brouillon est [date, sens, montant, id], une suggestion [date, sens, montant, origine, commission].
	 */
	private function draftAfterImport(float $balance, ?string $closedAt, array $drafts, array $suggestions): array {

		$eRegister = new Register(['balance' => $balance, 'closedAt' => $closedAt]);

		$cCashDraft = new \Collection();

		foreach($drafts as [$date, $type, $amount, $id]) {
			$cCashDraft[] = new Cash(['id' => $id, 'date' => $date, 'type' => $type, 'amountIncludingVat' => $amount, 'transaction' => new \cash\Transaction(), 'cashflow' => new \bank\Cashflow()]);
		}

		$cSuggestion = new \Collection();

		foreach($suggestions as $suggestion) {
			[$date, $type, $amount] = $suggestion;
			$cSuggestion[] = new Cash(['date' => $date, 'type' => $type, 'amountIncludingVat' => $amount, 'source' => $suggestion[3] ?? Cash::SELL_SALE, 'cardFee' => $suggestion[4] ?? NULL]);
		}

		return CashLib::getDraftAfterImport($eRegister, $cCashDraft, $cSuggestion, FALSE);

	}

	/**
	 * Le panneau n'offre « Importer et valider » que si la caisse reste au-dessus de zéro une fois l'import fait : le
	 * serveur relit les soldes après l'import et refuse sinon (cas mesuré sur un cahier de chèques, bouton offert puis
	 * « La caisse passe en négatif »).
	 */
	public function testAnImportThatEmptiesTheRegisterIsSeen(): void {

		$result = $this->draftAfterImport(10.0, NULL, [], [['2026-10-30', Cash::DEBIT, 64.0]]);

		$this->assertEquals(['date' => '2026-10-30', 'balance' => -54.0], $result['negative'], 'la ligne importée passe sous zéro');
		$this->assertEquals(-54.0, $result['balance'], 'le solde arrêté est celui d\'après l\'import');

	}

	/** Une sortie importée avant un brouillon le fait passer sous zéro, sans que la ligne importée y soit elle-même. */
	public function testAnImportShiftsTheLaterDrafts(): void {

		$result = $this->draftAfterImport(30.0, NULL, [['2026-10-20', Cash::DEBIT, 20.0, 1]], [['2026-10-10', Cash::DEBIT, 15.0]]);

		$this->assertEquals(['date' => '2026-10-20', 'balance' => -5.0], $result['negative'], 'le brouillon du 20 tombe à -5');

	}

	/** Contrôle du contrôle : des entrées importées laissent la caisse au-dessus de zéro, et le solde les compte. */
	public function testACreditImportKeepsTheRegisterPositive(): void {

		$result = $this->draftAfterImport(30.0, NULL, [['2026-10-20', Cash::DEBIT, 20.0, 1]], [['2026-10-30', Cash::CREDIT, 210.70], ['2026-10-31', Cash::CREDIT, 137.30]]);

		$this->assertEquals(NULL, $result['negative'], 'rien sous zéro');
		$this->assertEquals(358.0, $result['balance'], 'solde validé, brouillon et imports');
		$this->assertEquals(0, $result['redated'], 'rien n\'est redaté hors d\'une période close');

	}

	/**
	 * À date égale, le cahier fait passer les entrées avant les sorties (`CashLib::getReverseOrder()`) : une vente de 300 et
	 * son dépôt en banque le même jour laissent une caisse vide à zéro, dans quelque ordre que les suggestions arrivent,
	 * et que l'une d'elles soit déjà au brouillard ou non.
	 */
	public function testASaleAndItsDepositOnTheSameDayStayAtZero(): void {

		$sale = ['2026-10-15', Cash::CREDIT, 300.0, Cash::SELL_SALE];
		$deposit = ['2026-10-15', Cash::DEBIT, 300.0, Cash::BANK_CASHFLOW];

		foreach([[$sale, $deposit], [$deposit, $sale]] as $suggestions) {

			$result = $this->draftAfterImport(0.0, NULL, [], $suggestions);

			$this->assertEquals(NULL, $result['negative'], 'la vente entre avant le dépôt');
			$this->assertEquals(0.0, $result['balance'], 'la caisse finit à zéro');

		}

		$result = $this->draftAfterImport(0.0, NULL, [['2026-10-15', Cash::DEBIT, 300.0, 1]], [$sale]);
		$this->assertEquals(NULL, $result['negative'], 'la vente importée passe avant le dépôt au brouillard');

		// Contrôle du contrôle : à sens égal, la ligne importée vient après le brouillon
		$result = $this->draftAfterImport(0.0, NULL, [['2026-10-15', Cash::DEBIT, 300.0, 1]], [['2026-10-15', Cash::DEBIT, 10.0, Cash::BANK_CASHFLOW]]);
		$this->assertEquals(['date' => '2026-10-15', 'balance' => -300.0], $result['negative'], 'le brouillon sort d\'abord');

	}

	/**
	 * Une remise carte importée sur un cahier carte tenu à la main écrit aussi sa commission
	 * (`SuggestionLib::importCreateCardFee()`) : c'est elle qui fait passer la caisse sous zéro.
	 */
	public function testTheCardFeeOfARemittanceIsCounted(): void {

		$result = $this->draftAfterImport(100.0, NULL, [], [['2026-10-15', Cash::DEBIT, 100.0, Cash::BANK_CASHFLOW, 0.4]]);

		$this->assertEquals(['date' => '2026-10-15', 'balance' => -0.4], $result['negative'], 'la commission passe sous zéro');
		$this->assertEquals(-0.4, $result['balance'], 'le solde compte la commission');

		$result = $this->draftAfterImport(100.0, NULL, [], [['2026-10-15', Cash::DEBIT, 100.0, Cash::BANK_CASHFLOW]]);
		$this->assertEquals(NULL, $result['negative'], 'sans commission, la caisse reste à zéro');

	}

	/**
	 * Le titre du mois choisit son geste sur la première raison qui retient la validation : les opérations à importer,
	 * puis le solde négatif avant elles, puis les transactions à traiter avant les versements à rattacher.
	 */
	public function testTheMonthGestureFollowsWhatHoldsTheValidation(): void {

		$eRegister = new Register(['importAndCloseOffered' => FALSE, 'importDraft' => NULL]);
		$closing = ['negative' => FALSE, 'waiting' => FALSE, 'blocked' => NULL, 'suggestions' => 2, 'cashflows' => 0];

		$case = HeaderUi::getClosingCase($eRegister, $closing);
		$this->assertEquals(HeaderUi::CLOSING_SUGGESTIONS, $case, 'des opérations à importer retiennent la validation');

		$case = HeaderUi::getClosingCase($eRegister, ['negative' => TRUE] + $closing);
		$this->assertEquals(HeaderUi::CLOSING_NEGATIVE, $case, 'le solde négatif passe en tête');

		$case = HeaderUi::getClosingCase($eRegister, ['waiting' => TRUE, 'suggestions' => 0, 'cashflows' => 1] + $closing);
		$this->assertEquals(HeaderUi::CLOSING_WAITING, $case, 'les transactions à traiter passent avant les versements à rattacher');

	}

	/**
	 * Un brouillard vide qui attend encore des opérations à importer ne se dit pas « Aucune opération » à côté de
	 * « après l'import de 6 opérations » (cas vu en dev le 01/12/2026) : la tuile ne donne pas de nombre.
	 * Ni à traiter ni à rattacher, elle dit le brouillard vide.
	 */
	public function testAnEmptyDraftWaitingForOperationsGivesNoNumber(): void {

		$closing = fn(int $drafts, int $todo, int $suggestions, int $cashflows) => CashLib::getClosingDrafts(new Register([
			'cCashDraftUntilClose' => new \Collection(array_fill(0, $drafts, new Cash())),
			'todoUntilClose' => $todo,
			'suggestionsUntilClose' => $suggestions,
			'cashflowsWithoutCashUntilClose' => $cashflows,
		]));

		$this->assertEquals(NULL, $closing(0, 0, 6, 0), 'brouillard vide, six opérations à importer : pas de nombre');
		$this->assertEquals(NULL, $closing(0, 2, 0, 0), 'brouillard vide, deux transactions à traiter : pas de nombre');
		$this->assertEquals(NULL, $closing(0, 0, 0, 1), 'brouillard vide, un versement à rattacher : pas de nombre');
		$this->assertEquals(0, $closing(0, 0, 0, 0), 'rien n\'attend : la tuile dit le brouillard vide');
		$this->assertEquals(13, $closing(13, 0, 2, 0), 'un brouillard plein se compte, même avec des opérations à importer');

	}

	/** Une ligne datée d'une période déjà validée entre au lendemain de la clôture (`Register::getImportDate()`), et le panneau le dit. */
	public function testAnImportInAClosedPeriodIsRedated(): void {

		$result = $this->draftAfterImport(30.0, '2026-09-30', [], [['2026-09-15', Cash::CREDIT, 5.0], ['2026-10-12', Cash::CREDIT, 5.0]]);

		$this->assertEquals(1, $result['redated'], 'seule la ligne du 15 septembre est redatée');

	}

	/**
	 * La borne du comptage, c'est la validation que l'écran propose : la fin du mois affiché, que `getClosingDate()` calcule
	 * pour la page comme pour le titre du mois. La date ne vient pas de nulle part, elle suit ce que l'écran montre.
	 */
	public function testTheCloseDateFollowsTheDisplayedMonth(): void {

		$this->setClock('2026-10-15 10:00:00');

		$eRegister = new Register([
			'closedAt' => '2026-07-31',
		]);

		$monthData = ['month' => '2026-08', 'isClosable' => TRUE];

		$this->assertEquals('2026-08-31', CashLib::getClosingDate($eRegister, $monthData), 'la fin du mois affiché');
		$this->assertEquals(NULL, CashLib::getClosingDate($eRegister, NULL), 'et rien à valider sans mois');

	}

	/**
	 * Des suggestions de test pour une liste de dates, montées en mémoire : ce qui décide du compte,
	 * ce sont leurs dates et leur rapprochement, rien de ce que la base porte.
	 */
	private function suggestions(array $dates): array {

		$cSuggestion = new \Collection();

		foreach($dates as $date) {

			$cSuggestion[] = new Cash([
				'date' => $date,
				'cCashMatch' => new \Collection(),
			]);

		}

		return [Cash::BANK_CASHFLOW => $cSuggestion];

	}


	/**
	 * Le brouillard seul passe sous zéro le 24 novembre, mais une vente encore à importer du 20 le remonte avant (cas vu
	 * en dev le 01/12/2026) : quand le panneau offre « Importer et valider », le négatif se juge après l'import. Ni le
	 * panneau ni la tuile ne retiennent alors la validation, qui offre son geste et dit l'import à faire.
	 */
	public function testANegativeDraftLiftedByTheImportOffersTheGesture(): void {

		$importDraft = $this->draftAfterImport(0.0, NULL, [['2026-11-24', Cash::DEBIT, 448.69, 1]], [['2026-11-20', Cash::CREDIT, 464.70]]);

		$this->assertEquals(NULL, $importDraft['negative'], 'la vente importée le 20 garde la caisse au-dessus de zéro');
		$this->assertEquals(16.01, $importDraft['balance'], 'le solde d\'arrivée compte la vente importée');

		$closingNegative = CashLib::getClosingNegative($this->negativeDraft(TRUE, $importDraft), '2026-11-30');

		$this->assertFalse($closingNegative['negative'], 'le panneau ne retient pas la validation sur le brouillard seul');

		$this->assertEquals(HeaderUi::CLOSING_SUGGESTIONS, $this->closingCase(TRUE, $importDraft, $closingNegative), 'la tuile dit l\'import à faire avant de valider');

		// Contrôle du contrôle : sans le geste, le même brouillard retient la validation le 24
		$closingNegative = CashLib::getClosingNegative($this->negativeDraft(FALSE, NULL), '2026-11-30');

		$this->assertTrue($closingNegative['negative'], 'sans le geste, le brouillard seul passe sous zéro');
		$this->assertEquals('2026-11-24', $closingNegative['eCash']['date'], 'au jour du brouillon fautif');
		$this->assertEquals(HeaderUi::CLOSING_NEGATIVE, $this->closingCase(FALSE, NULL, $closingNegative), 'la tuile dit le solde négatif');

	}

	/**
	 * Le symétrique : la vente importée ne suffit pas à remonter la caisse, le négatif d'après l'import retient la validation
	 * et le panneau n'offre pas le geste (`CashUi::getClosingImport()`).
	 */
	public function testANegativeDraftTheImportDoesNotLiftStaysRefused(): void {

		$importDraft = $this->draftAfterImport(0.0, NULL, [['2026-11-24', Cash::DEBIT, 448.69, 1]], [['2026-11-20', Cash::CREDIT, 300.0]]);

		$this->assertEquals(['date' => '2026-11-24', 'balance' => -148.69], $importDraft['negative'], 'après l\'import, la caisse passe encore sous zéro le 24');

		$closingNegative = CashLib::getClosingNegative($this->negativeDraft(TRUE, $importDraft), '2026-11-30');

		$this->assertEquals(HeaderUi::CLOSING_NEGATIVE_AFTER_IMPORT, $this->closingCase(TRUE, $importDraft, $closingNegative), 'la tuile dit le solde négatif après l\'import');

	}

	/**
	 * L'import ferait passer la caisse sous zéro, mais le panneau n'offre pas « Importer et valider » (un lecteur qui
	 * ne peut pas importer, un versement à rattacher) : la validation porte sur le brouillard seul, qui reste au-dessus
	 * de zéro, et la tuile dit l'import à faire, pas un négatif d'après un import que le panneau ne propose pas.
	 */
	public function testANegativeAfterAnImportNotOfferedIsNotSaid(): void {

		$importDraft = $this->draftAfterImport(0.0, NULL, [['2026-11-24', Cash::CREDIT, 100.0, 1]], [['2026-11-20', Cash::DEBIT, 30.0]]);

		$this->assertEquals(['date' => '2026-11-20', 'balance' => -30.0], $importDraft['negative'], 'après l\'import, la caisse passerait sous zéro le 20');

		$closingNegative = CashLib::getClosingNegative(new Register([
			'paymentMethod' => new \payment\Method(['fqn' => \payment\MethodLib::CASH]),
			'balance' => 0.0,
			'cCashDraftUntilClose' => new \Collection([new Cash(['date' => '2026-11-24', 'balance' => 100.0])]),
			'importAndCloseOffered' => FALSE,
			'importDraft' => $importDraft,
		]), '2026-11-30');

		$this->assertFalse($closingNegative['negative'], 'le brouillard seul reste au-dessus de zéro');

		$this->assertEquals(HeaderUi::CLOSING_SUGGESTIONS, $this->closingCase(FALSE, $importDraft, $closingNegative), 'la tuile dit l\'import à faire');

	}

	/**
	 * Un cahier d'espèces dont le brouillon du 24 novembre laisse la caisse à -448,69 € : un mode de règlement autre que
	 * Stripe, où le négatif retient la validation (`Register::isBalanceNegativeBlocking()`).
	 */
	private function negativeDraft(bool $offered, ?array $importDraft): Register {

		return new Register([
			'paymentMethod' => new \payment\Method(['fqn' => \payment\MethodLib::CASH]),
			'balance' => 0.0,
			'cCashDraftUntilClose' => new \Collection([new Cash(['date' => '2026-11-24', 'balance' => -448.69])]),
			'importAndCloseOffered' => $offered,
			'importDraft' => $importDraft,
		]);

	}

	private function closingCase(bool $offered, ?array $importDraft, array $closingNegative): string {

		$closing = ['negative' => $closingNegative['negative'], 'waiting' => FALSE, 'blocked' => NULL, 'suggestions' => 1, 'cashflows' => 0];

		return HeaderUi::getClosingCase(new Register(['importAndCloseOffered' => $offered, 'importDraft' => $importDraft]), $closing);

	}

}

?>
