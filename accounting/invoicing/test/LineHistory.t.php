<?php
namespace invoicing;

/**
 * Le compte que la structure a déjà donné au même article du même fournisseur s'écrit sur la ligne reçue
 * (`LineLib::updateByHistory()`), quand l'historique ne porte qu'un compte et que le plan de l'exercice l'ouvre.
 * Le reste se propose sur la fiche (`LineLib::fillHistoryChoices()`) : comptes divergents, immobilisation,
 * avoir. La marque `accountNumberHistory` tombe dès que la structure écrit le compte.
 *
 * Sur F1, dans la transaction du test : un fournisseur au SIREN tiré au hasard, ses factures et leurs lignes.
 * Le cas a été vu le 2026-12-10 sur une structure dont deux factures du même vendeur portaient le même
 * article en 6237 ; ce test ne lit aucune base réelle.
 *
 * Lancement : dev/test package=invoicing file=LineHistory
 */
class LineHistoryTest extends \account\AccountingTest {

	const ACCOUNT = '6237';
	const ACCOUNT_OTHER = '6226';
	const ACCOUNT_ASSET = '2154';
	const ACCOUNT_CHANGED = '6238';

	const QUERIES = 17;

	const DATE = '2026-06-15';

	public function init(): void {

		parent::init();

		// LineLib::update() apprend la nature pour la structure connectée, qui lit sa catégorie juridique : la
		// sélection que pose le parent ne la porte pas
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	public function testUnanimousHistoryWritesTheAccount(): void {

		if($this->assertPlanOpens([self::ACCOUNT]) === FALSE) {
			return;
		}

		$eThirdPartySeller = $this->createSeller();

		$this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT]]);
		$this->createInvoicing($eThirdPartySeller, [['  RÉDACTION de contenu ', self::ACCOUNT]]);

		$eInvoicing = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', NULL], ['Autre article', NULL]]);

		$cLine = LineLib::updateByHistory($this->eStructure, $this->getInvoicings($eInvoicing));

		$this->assertEquals(1, $cLine->count(), 'une seule ligne a un historique');

		$cLine = $this->getLines($eInvoicing);
		$eLine = $cLine->first();
		$eLineOther = $cLine->last();

		$this->assertEquals([self::ACCOUNT, 2], [$eLine['accountNumber'], $eLine['accountNumberHistory']], 'la ligne reçoit le compte des deux autres factures, au libellé normalisé');
		$this->assertEquals([NULL, NULL], [$eLineOther['accountNumber'], $eLineOther['accountNumberHistory']], 'un article sans historique reste à définir');

		$this->assertEquals(0, LineLib::updateByHistory($this->eStructure, $this->getInvoicings($eInvoicing))->count(), 'rejouée, l\'écriture ne trouve plus rien');

	}

	/**
	 * Le compte de l'historique suit la règle du panneau dans chaque tenue, assujettie ou non : il s'écrit à
	 * l'engagement et en trésorerie, et rien ne s'écrit au livre des recettes, où la fiche ne montre pas la
	 * colonne et le panneau refuse le geste (`Line::acceptAccountNumberByPayments()`).
	 */
	public function testEachRegimeFollowsThePanelRule(): void {

		if($this->assertPlanOpens([self::ACCOUNT]) === FALSE) {
			return;
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDateOrLast(self::DATE);

		$regimes = [
			'engagement' => [\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL],
			'trésorerie' => [\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH],
			'livre des recettes' => [\financialYear\FinancialYear::CASH_RECEIPTS, \financialYear\FinancialYear::CASH],
		];

		foreach($regimes as $regime => [$accountingMode, $accountingType]) {

			foreach([TRUE, FALSE] as $hasVat) {

				// Sans build() : le cas ne lit que la tenue de l'exercice et l'assujettissement, que l'écran ne change
				// pas sur un exercice qui porte des écritures
				\financialYear\FinancialYear::model()->update($eFinancialYear, ['accountingMode' => $accountingMode, 'accountingType' => $accountingType]);
				\structure\Configuration::model()->whereStructure($this->eStructure)->update(['hasVat' => $hasVat]);
				\financialYear\FinancialYearLib::deleteCache($this->eStructure);

				$eThirdPartySeller = $this->createSeller();

				$this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT]]);
				$eInvoicing = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', NULL]]);

				LineLib::updateByHistory($this->eStructure, $this->getInvoicings($eInvoicing));

				// Au livre des recettes, la fiche n'a pas de colonne Compte et le panneau refuse le geste
				// (`Line::acceptAccountNumberByPayments()`) : l'historique n'y écrit rien non plus
				$expected = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) ? NULL : self::ACCOUNT;

				$this->assertEquals($expected, $this->getLines($eInvoicing)->first()['accountNumber'], $regime.($hasVat ? ', assujettie' : ', non assujettie').' : la ligne suit la règle du compte de ce régime');

			}

		}

	}

	public function testHistoryCountsInvoicesNotLines(): void {

		if($this->assertPlanOpens([self::ACCOUNT]) === FALSE) {
			return;
		}

		$eThirdPartySeller = $this->createSeller();

		$this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT], ['Rédaction de contenu', self::ACCOUNT]]);

		$eInvoicing = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', NULL]]);

		LineLib::updateByHistory($this->eStructure, $this->getInvoicings($eInvoicing));

		$this->assertEquals(1, $this->getLines($eInvoicing)->first()['accountNumberHistory'], 'deux lignes d\'une même facture comptent une facture');

	}

	public function testSameSirenUnderAnotherThirdParty(): void {

		if($this->assertPlanOpens([self::ACCOUNT]) === FALSE) {
			return;
		}

		$eThirdPartySeller = $this->createSeller();
		$eThirdPartySiret = $this->createSeller($eThirdPartySeller['siren'].'00012');

		$this->createInvoicing($eThirdPartySiret, [['Rédaction de contenu', self::ACCOUNT]]);

		$eInvoicing = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', NULL]]);

		LineLib::updateByHistory($this->eStructure, $this->getInvoicings($eInvoicing));

		$this->assertEquals(self::ACCOUNT, $this->getLines($eInvoicing)->first()['accountNumber'], 'un tiers dont le SIREN est écrit en SIRET est le même fournisseur');

	}

	public function testNothingWrittenOutsideTheRule(): void {

		if($this->assertPlanOpens([self::ACCOUNT, self::ACCOUNT_OTHER, self::ACCOUNT_ASSET]) === FALSE) {
			return;
		}

		$eThirdPartySeller = $this->createSeller();

		$this->createInvoicing($eThirdPartySeller, [
			['Divergent', self::ACCOUNT],
			['Immobilisation', self::ACCOUNT_ASSET],
			['Fermé', self::ACCOUNT_OTHER],
			['Retour', self::ACCOUNT],
			['Groupe', self::ACCOUNT],
		]);
		$this->createInvoicing($eThirdPartySeller, [['Divergent', self::ACCOUNT_OTHER]]);

		// Une ligne remplie par l'historique ne compte pas comme un choix de la structure
		$this->createInvoicing($eThirdPartySeller, [['Recopié', self::ACCOUNT, 1]]);

		// Un avoir ne fait pas l'historique
		$this->createInvoicing($eThirdPartySeller, [['Avoir seul', self::ACCOUNT]], type: 381);

		$eInvoicing = $this->createInvoicing($eThirdPartySeller, [
			['Divergent', NULL],
			['Immobilisation', NULL],
			['Fermé', NULL],
			['Recopié', NULL],
			['Avoir seul', NULL],
			['Groupe', NULL, NULL, Line::GROUP],
			['Divergent', NULL, NULL, NULL, 0.0],
		]);

		$eInvoicingCredit = $this->createInvoicing($eThirdPartySeller, [['Retour', NULL]], type: 381);
		$eInvoicingDeposit = $this->createInvoicing($eThirdPartySeller, [['Retour', NULL]], profile: Invoicing::DEPOSIT);

		$this->closeAccount(self::ACCOUNT_OTHER);

		$cInvoicing = $this->getInvoicings($eInvoicing, $eInvoicingCredit, $eInvoicingDeposit);

		$this->assertEquals(0, LineLib::updateByHistory($this->eStructure, $cInvoicing)->count(), 'aucune ligne écrite');

		$history = LineLib::getHistory($cInvoicing);

		$lines = array_values($this->getLines($eInvoicing)->getIds());

		$this->assertEquals([self::ACCOUNT => 1, self::ACCOUNT_OTHER => 1], $history[$lines[0]] ?? NULL, 'des comptes divergents restent dans l\'historique, rien ne s\'écrit');
		$this->assertEquals([self::ACCOUNT_ASSET => 1], $history[$lines[1]] ?? NULL, 'une immobilisation est dans l\'historique, rien ne s\'écrit');
		$this->assertEquals([self::ACCOUNT_OTHER => 1], $history[$lines[2]] ?? NULL, 'un compte fermé est dans l\'historique, rien ne s\'écrit');
		$this->assertFalse(isset($history[$lines[3]]), 'un compte recopié par l\'historique ne fait pas l\'historique');
		$this->assertFalse(isset($history[$lines[4]]), 'un avoir ne fait pas l\'historique');
		$this->assertFalse(isset($history[$lines[5]]), 'une ligne de groupe ne reçoit rien');
		$this->assertFalse(isset($history[$lines[6]]), 'une ligne à zéro ne reçoit rien');
		$this->assertEquals([self::ACCOUNT => 1], $history[$this->getLines($eInvoicingCredit)->first()['id']] ?? NULL, 'un avoir a un historique, rien ne s\'écrit');
		$this->assertTrue($this->getLines($eInvoicingDeposit)->first()['accountNumber'] === NULL, 'une facture d\'acompte ne reçoit rien');

		// La fiche propose ce qui ne s'écrit pas, parmi les comptes ouverts
		$eInvoicingSheet = $cInvoicing[$eInvoicing['id']];
		LineLib::fillHistoryChoices($this->eStructure, $eInvoicingSheet);

		$this->assertEquals([self::ACCOUNT => 1], $eInvoicingSheet['cLine'][$lines[0]]['historyChoices'], 'des comptes divergents se proposent, sans le compte fermé');
		$this->assertEquals([self::ACCOUNT_ASSET => 1], $eInvoicingSheet['cLine'][$lines[1]]['historyChoices'], 'une immobilisation se propose');
		$this->assertEquals([], $eInvoicingSheet['cLine'][$lines[2]]['historyChoices'], 'un compte fermé ne se propose pas');

		$eInvoicingCreditSheet = $cInvoicing[$eInvoicingCredit['id']];
		LineLib::fillHistoryChoices($this->eStructure, $eInvoicingCreditSheet);

		$this->assertEquals([self::ACCOUNT => 1], $eInvoicingCreditSheet['cLine']->first()['historyChoices'], 'un avoir se voit proposer le compte');

	}

	public function testAnExplicitWriteDropsTheMark(): void {

		if($this->assertPlanOpens([self::ACCOUNT, self::ACCOUNT_OTHER]) === FALSE) {
			return;
		}

		$eThirdPartySeller = $this->createSeller();

		$this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT]]);

		$eInvoicing = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', NULL], ['Rédaction de contenu', NULL]]);
		$eInvoicingRemoved = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', NULL]]);

		LineLib::updateByHistory($this->eStructure, $this->getInvoicings($eInvoicing, $eInvoicingRemoved));

		$cLine = $this->getLines($eInvoicing);
		$eLine = $cLine->first();
		$eLineCollection = $cLine->last();

		$this->assertEquals(1, $eLine['accountNumberHistory'], 'la ligne porte la marque de l\'historique');

		// Le même compte, écrit par la structure, vaut confirmation
		$eLine['accountNumber'] = self::ACCOUNT;
		LineLib::update($eLine, ['accountNumber']);

		$this->assertEquals([self::ACCOUNT, NULL], array_values($this->getLines($eInvoicing)->first()->extracts(['accountNumber', 'accountNumberHistory'])), 'confirmée, la ligne garde son compte et perd la marque');

		$eLineCollection['accountNumber'] = self::ACCOUNT_OTHER;
		LineLib::updateCollection(new \Collection([$eLineCollection['id'] => $eLineCollection]), $eLineCollection, ['accountNumber']);

		$this->assertEquals([self::ACCOUNT_OTHER, NULL], array_values($this->getLines($eInvoicing)->last()->extracts(['accountNumber', 'accountNumberHistory'])), 'changée par le panneau, la ligne perd la marque');

		$eLineRemoved = $this->getLines($eInvoicingRemoved)->first();
		LineLib::removeAccountNumber($eLineRemoved);

		$this->assertEquals([NULL, NULL], array_values($this->getLines($eInvoicingRemoved)->first()->extracts(['accountNumber', 'accountNumberHistory'])), 'un compte retiré emporte la marque');

	}

	public function testAResetDropsTheMark(): void {

		if($this->assertPlanOpens([self::ACCOUNT]) === FALSE) {
			return;
		}

		$eThirdPartySeller = $this->createSeller();

		$this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT]]);
		$eInvoicing = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', NULL]]);

		LineLib::updateByHistory($this->eStructure, $this->getInvoicings($eInvoicing));

		$this->assertEquals(1, $this->getLines($eInvoicing)->first()['accountNumberHistory'], 'la ligne porte la marque avant la réinitialisation');

		// La réinitialisation de la comptabilité retire les comptes hors des classes gardées
		LineLib::removeAccountNumbers([self::ACCOUNT_OTHER]);

		$this->assertEquals([NULL, NULL], array_values($this->getLines($eInvoicing)->first()->extracts(['accountNumber', 'accountNumberHistory'])), 'réinitialisée, la ligne perd son compte et sa marque');

	}

	/**
	 * Le critère du lot compte-historique-recalcul : la structure change d'avis sur une facture, et la ligne
	 * que l'historique avait remplie sur une autre facture la suit, sans geste.
	 */
	public function testAWriteRecalculatesTheCouple(): void {

		if($this->assertPlanOpens([self::ACCOUNT, self::ACCOUNT_CHANGED]) === FALSE) {
			return;
		}

		$eThirdPartySeller = $this->createSeller();

		$eInvoicingFirst = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT]]);
		$eInvoicingSecond = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', NULL]]);

		LineLib::updateByHistory($this->eStructure, $this->getInvoicings($eInvoicingSecond));

		$this->assertEquals([self::ACCOUNT, 1], $this->getAccount($eInvoicingSecond), 'la seconde facture est suggérée');

		// Une ligne sans compte, que la réception n'a pas remplie, suit aussi
		$eInvoicingEmpty = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', NULL]]);

		$eLine = $this->getLines($eInvoicingFirst)->first();
		$eLine['accountNumber'] = self::ACCOUNT_CHANGED;
		LineLib::update($eLine, ['accountNumber']);

		$this->assertEquals([self::ACCOUNT_CHANGED, 1], $this->getAccount($eInvoicingSecond), 'la ligne suggérée suit le compte changé, avec sa marque');
		$this->assertEquals([self::ACCOUNT_CHANGED, 1], $this->getAccount($eInvoicingEmpty), 'la ligne sans compte reçoit le compte de l\'historique');
		$this->assertEquals([self::ACCOUNT_CHANGED, NULL], $this->getAccount($eInvoicingFirst), 'la ligne écrite garde le compte de la structure');

		// Par le panneau, la même suite
		$eLine = $this->getLines($eInvoicingFirst)->first();
		$eLine['accountNumber'] = self::ACCOUNT;
		LineLib::updateCollection(new \Collection([$eLine['id'] => $eLine]), $eLine, ['accountNumber']);

		$this->assertEquals([self::ACCOUNT, 1], $this->getAccount($eInvoicingSecond), 'par le panneau, la ligne suggérée suit');

		// Confirmer le compte d'une ligne suggérée compte une facture de plus pour les autres
		$eLine = $this->getLines($eInvoicingEmpty)->first();
		LineLib::update($eLine, ['accountNumber']);

		$this->assertEquals([self::ACCOUNT, 2], $this->getAccount($eInvoicingSecond), 'une confirmation compte une facture de plus');

	}

	public function testADivergentHistoryEmptiesTheSuggestion(): void {

		if($this->assertPlanOpens([self::ACCOUNT, self::ACCOUNT_CHANGED]) === FALSE) {
			return;
		}

		$eThirdPartySeller = $this->createSeller();

		$eInvoicingFirst = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT]]);
		$this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT]]);
		$eInvoicingEmpty = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', NULL]]);
		$eInvoicingSuggested = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT, 2]]);

		$eLine = $this->getLines($eInvoicingFirst)->first();
		$eLine['accountNumber'] = self::ACCOUNT_CHANGED;
		LineLib::update($eLine, ['accountNumber']);

		$this->assertEquals([NULL, NULL], $this->getAccount($eInvoicingSuggested), 'des comptes divergents vident la ligne suggérée');
		$this->assertEquals([NULL, NULL], $this->getAccount($eInvoicingEmpty), 'une ligne sans compte reste sans compte');

		// Rien ne se retire en silence : la fiche propose les deux comptes sous la ligne vidée
		$eInvoicingSheet = $this->getInvoicings($eInvoicingSuggested)->first();
		LineLib::fillHistoryChoices($this->eStructure, $eInvoicingSheet);

		$this->assertEquals([self::ACCOUNT, self::ACCOUNT_CHANGED], $this->sortedKeys($eInvoicingSheet['cLine']->first()['historyChoices']), 'la ligne vidée propose les comptes de l\'historique');

	}

	public function testARemovedAccountRecalculatesTheCouple(): void {

		if($this->assertPlanOpens([self::ACCOUNT, self::ACCOUNT_CHANGED, self::ACCOUNT_ASSET]) === FALSE) {
			return;
		}

		$eThirdPartySeller = $this->createSeller();

		$eInvoicingRemoved = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT_CHANGED]]);
		$this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT]]);
		$eInvoicingSuggested = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', NULL, 1]]);

		$eLine = $this->getLines($eInvoicingRemoved)->first();
		LineLib::removeAccountNumber($eLine);

		$this->assertEquals([self::ACCOUNT, 1], $this->getAccount($eInvoicingSuggested), 'le compte retiré ne divise plus l\'historique');
		$this->assertEquals([NULL, NULL], $this->getAccount($eInvoicingRemoved), 'la ligne retirée n\'est pas remplie par l\'historique');

		// Retirées d'un seul geste, deux lignes du même couple ne se remplissent pas l'une par l'autre, quel que soit l'ordre
		$eThirdPartyGroup = $this->createSeller();

		$this->createInvoicing($eThirdPartyGroup, [['Rédaction de contenu', self::ACCOUNT_CHANGED]]);
		$eInvoicingGroupFirst = $this->createInvoicing($eThirdPartyGroup, [['Rédaction de contenu', self::ACCOUNT]]);
		$eInvoicingGroupSecond = $this->createInvoicing($eThirdPartyGroup, [['Rédaction de contenu', self::ACCOUNT]]);

		$cLineGroup = $this->getLines($eInvoicingGroupFirst);
		$cLineGroup->mergeCollection($this->getLines($eInvoicingGroupSecond));

		LineLib::removeAccountNumberCollection($cLineGroup);

		$this->assertEquals([NULL, NULL], $this->getAccount($eInvoicingGroupFirst), 'la première ligne retirée du geste reste sans compte');
		$this->assertEquals([NULL, NULL], $this->getAccount($eInvoicingGroupSecond), 'la seconde aussi');

		// Un historique qui ne porte plus qu'une immobilisation ne s'écrit pas
		$eThirdPartyAsset = $this->createSeller();

		$eInvoicingAsset = $this->createInvoicing($eThirdPartyAsset, [['Tracteur', self::ACCOUNT]]);
		$eInvoicingAssetSuggested = $this->createInvoicing($eThirdPartyAsset, [['Tracteur', self::ACCOUNT, 1]]);

		$eLine = $this->getLines($eInvoicingAsset)->first();
		$eLine['accountNumber'] = self::ACCOUNT_ASSET;
		LineLib::update($eLine, ['accountNumber']);

		$this->assertEquals([NULL, NULL], $this->getAccount($eInvoicingAssetSuggested), 'une immobilisation vide la ligne suggérée, sans s\'écrire');

	}

	/**
	 * Une facture dont une écriture existe ne bouge plus, ni une ligne que la structure a posée ou confirmée. Une
	 * facture d'un exercice clos bouge encore tant que la clôture n'a pas écrit sa charge.
	 */
	public function testTheRecalculationKeepsItsExclusions(): void {

		if($this->assertPlanOpens([self::ACCOUNT, self::ACCOUNT_CHANGED]) === FALSE) {
			return;
		}

		$eMethod = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::TRANSFER);

		if($this->assertDecorPresent($eMethod->notEmpty(), 'le virement sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eThirdPartySeller = $this->createSeller();

		$eInvoicingWritten = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT]]);

		$cases = [
			'une facture importée' => $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT, 1]], accountingHash: $this->createHash()),
			'une facture au règlement importé' => $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT, 1]]),
			'une facture au règlement passé au cahier de caisse' => $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT, 1]]),
			'une ligne confirmée par la structure' => $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT]]),
		];

		$this->createPayment($cases['une facture au règlement importé'], $eMethod, accountingHash: $this->createHash());
		$this->createPayment($cases['une facture au règlement passé au cahier de caisse'], $eMethod, cash: TRUE);

		// Une vente du même vendeur et du même libellé ne fait pas l'historique et ne se recalcule pas
		$eInvoicingSale = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT, 1]], direction: Invoicing::OUT);

		$eLine = $this->getLines($eInvoicingWritten)->first();
		$eLine['accountNumber'] = self::ACCOUNT_CHANGED;
		LineLib::update($eLine, ['accountNumber']);

		foreach($cases as $case => $eInvoicing) {
			$this->assertEquals(self::ACCOUNT, $this->getAccount($eInvoicing)[0], $case.' garde son compte');
		}

		$this->assertEquals([self::ACCOUNT, 1], $this->getAccount($eInvoicingSale), 'une vente garde son compte');

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDateOrLast(self::DATE);

		$closed = [
			'clos à l\'engagement, la clôture a écrit la charge' => [\financialYear\FinancialYear::ACCRUAL, self::ACCOUNT],
			'clos en trésorerie sans constatation, le règlement portera la charge' => [\financialYear\FinancialYear::CASH, self::ACCOUNT_CHANGED],
		];

		foreach($closed as $case => [$accountingType, $expected]) {

			$eThirdPartyClosed = $this->createSeller();

			$eInvoicingClosedWritten = $this->createInvoicing($eThirdPartyClosed, [['Rédaction de contenu', self::ACCOUNT]]);
			$eInvoicingClosed = $this->createInvoicing($eThirdPartyClosed, [['Rédaction de contenu', self::ACCOUNT, 1]]);

			// Sans build() : le cas ne lit que la tenue et l'état de l'exercice, qu'aucun écran ne pose sans clôture
			\financialYear\FinancialYear::model()->update($eFinancialYear, [
				'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
				'accountingType' => $accountingType,
				'status' => \financialYear\FinancialYear::CLOSE,
			]);
			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

			$eLine = $this->getLines($eInvoicingClosedWritten)->first();
			$eLine['accountNumber'] = self::ACCOUNT_CHANGED;
			LineLib::update($eLine, ['accountNumber']);

			$this->assertEquals($expected, $this->getAccount($eInvoicingClosed)[0], 'exercice '.$case);

		}

	}

	/**
	 * Une ligne à baguette peut porter une part : la répartition n'accepte que les lignes sans compte posé
	 * (`LineShareLib::distribute()`), donc une ligne de frais déjà suggérée se répartit sans perdre sa marque. Une
	 * ligne répartie, frais ou bien, garde son compte au recalcul, comme une immobilisation (PCG 213-8).
	 */
	public function testASharedLineKeepsItsAccount(): void {

		if($this->assertPlanOpens([self::ACCOUNT, self::ACCOUNT_CHANGED, self::ACCOUNT_ASSET]) === FALSE) {
			return;
		}

		$eThirdPartySeller = $this->createSeller();

		$eInvoicingWritten = $this->createInvoicing($eThirdPartySeller, [['Livraison', self::ACCOUNT], ['Tracteur', self::ACCOUNT]]);
		$eInvoicingShared = $this->createInvoicing($eThirdPartySeller, [['Livraison', self::ACCOUNT, 1], ['Tracteur', self::ACCOUNT, 1]]);

		$cLine = $this->getLines($eInvoicingShared);

		$eLineShare = new LineShare([
			'line' => $cLine->first(),
			'lineAsset' => $cLine->last(),
			'amount' => 5.0,
		]);

		// Sans build() : la part naît du panneau de répartition, que le cas ne rejoue pas
		LineShare::model()->insert($eLineShare);

		$cLineWritten = $this->getLines($eInvoicingWritten);

		foreach($cLineWritten as $eLine) {
			$eLine['accountNumber'] = self::ACCOUNT_CHANGED;
			LineLib::update($eLine, ['accountNumber']);
		}

		$cLineShared = $this->getLines($eInvoicingShared);

		$this->assertEquals([self::ACCOUNT, 1], array_values($cLineShared->first()->extracts(['accountNumber', 'accountNumberHistory'])), 'la ligne de frais répartie garde son compte');
		$this->assertEquals([self::ACCOUNT, 1], array_values($cLineShared->last()->extracts(['accountNumber', 'accountNumberHistory'])), 'le bien réparti garde son compte');
		$this->assertEquals(1, LineShare::model()->whereLine($cLine->first())->count(), 'la part reste');

	}

	/**
	 * Une ligne reçue sans compte qui porte ou reçoit une part ne reçoit rien de l'historique, à la réception
	 * comme au script de reprise : la répartition se décide sur la ligne (PCG 213-8), et un compte écrit sans
	 * `LineShareLib::synchronizeAccount()` laisserait la part sur une ligne qui n'est plus ce qu'elle était.
	 */
	public function testAReceivedSharedLineGetsNoAccount(): void {

		if($this->assertPlanOpens([self::ACCOUNT]) === FALSE) {
			return;
		}

		$eThirdPartySeller = $this->createSeller();

		$this->createInvoicing($eThirdPartySeller, [['Livraison', self::ACCOUNT], ['Tracteur', self::ACCOUNT], ['Rédaction de contenu', self::ACCOUNT]]);

		$eInvoicing = $this->createInvoicing($eThirdPartySeller, [['Livraison', NULL], ['Tracteur', NULL], ['Rédaction de contenu', NULL]]);

		$cLine = $this->getLines($eInvoicing);
		[$eLineFee, $eLineAsset, $eLineFree] = array_map(fn(int $id) => $cLine[$id], $cLine->getIds());

		$eLineShare = new LineShare([
			'line' => $eLineFee,
			'lineAsset' => $eLineAsset,
			'amount' => 5.0,
		]);

		// Sans build() : la part naît du panneau de répartition, que le cas ne rejoue pas ; il pose une part
		// entre deux lignes sans compte, l'état que le script de reprise pouvait rencontrer
		LineShare::model()->insert($eLineShare);

		$this->assertEquals([$eLineFree['id']], LineLib::getHistoryLines($this->eStructure, $this->getInvoicings($eInvoicing))->getIds(), 'le script de reprise ne liste que la ligne sans part');

		LineLib::updateByHistory($this->eStructure, $this->getInvoicings($eInvoicing));

		$cLine = $this->getLines($eInvoicing);

		$this->assertEquals([NULL, NULL], array_values($cLine[$eLineFee['id']]->extracts(['accountNumber', 'accountNumberHistory'])), 'la ligne de frais répartie reste à définir');
		$this->assertEquals([NULL, NULL], array_values($cLine[$eLineAsset['id']]->extracts(['accountNumber', 'accountNumberHistory'])), 'le bien réparti reste à définir');
		$this->assertEquals([self::ACCOUNT, 1], array_values($cLine[$eLineFree['id']]->extracts(['accountNumber', 'accountNumberHistory'])), 'la ligne sans part reçoit le compte de l\'historique');
		$this->assertEquals(1, LineShare::model()->whereLine($eLineFee)->whereLineAsset($eLineAsset)->count(), 'la part reste');

	}

	/** Le recalcul écrit sans passer par update() : il ne se relance pas, et son coût ne dépend que du couple. */
	public function testTheRecalculationDoesNotCascade(): void {

		if($this->assertPlanOpens([self::ACCOUNT, self::ACCOUNT_CHANGED]) === FALSE) {
			return;
		}

		$eThirdPartySeller = $this->createSeller();

		$eInvoicingWritten = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT]]);

		$invoicings = [];

		for($position = 0; $position < 3; $position++) {
			$invoicings[] = $this->createInvoicing($eThirdPartySeller, [['Rédaction de contenu', self::ACCOUNT, 1], ['Autre article', NULL]]);
		}

		$eLine = $this->getLines($eInvoicingWritten)->first();
		$eLine['accountNumber'] = self::ACCOUNT_CHANGED;

		// Mesuré le 2026-12-10 : 17 requêtes, dont 2 pour l'écriture elle-même, 3 pour les lignes recalculées et 2
		// pour les parts, lues par le recalcul puis par `LineLib::getHistoryLines()`
		$queries = $this->countQueries(fn() => LineLib::update($eLine, ['accountNumber']));

		foreach($invoicings as $eInvoicing) {
			$this->assertEquals([self::ACCOUNT_CHANGED, 1], $this->getAccount($eInvoicing), 'chaque ligne suggérée suit');
			$this->assertEquals([NULL, NULL], array_values($this->getLines($eInvoicing)->last()->extracts(['accountNumber', 'accountNumberHistory'])), 'un autre article ne bouge pas');
		}

		$this->assertTrue($queries <= self::QUERIES, 'le recalcul de trois lignes tient en '.self::QUERIES.' requêtes, il en fait '.$queries);

	}

	/** Le décor de F1 ouvre ces comptes dans l'exercice de la date des factures. */
	private function assertPlanOpens(array $accounts): bool {

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDateOrLast(self::DATE);

		$cAccount = \account\AccountLib::deferred($this->eStructure, $eFinancialYear);

		$opened = array_filter($accounts, fn(string $account) => $cAccount->offsetExists($account) and $cAccount[$account]['status'] === \account\Account::ACTIVE);

		return $this->assertDecorPresent(count($opened) === count($accounts), 'les comptes '.implode(', ', $accounts).' ouverts dans l\'exercice du '.self::DATE);

	}

	private function closeAccount(string $class): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDateOrLast(self::DATE);

		// Sans build() : un compte se ferme depuis le plan, le cas ne lit que son statut
		\account\Account::model()
			->whereFinancialYear($eFinancialYear)
			->whereClass($class)
			->update(['status' => \account\Account::INACTIVE]);

		new \ReflectionProperty(\account\AccountLib::class, 'cAccountByKey')->setValue(NULL, []);

	}

	private function createSeller(?string $identifier = NULL): \thirdParty\ThirdParty {

		$identifier ??= (string)random_int(900000000, 999999999);

		$eThirdParty = new \thirdParty\ThirdParty([
			'name' => 'Fournisseur historique '.uniqid(),
			'siren' => $identifier,
		]);

		// Sans build() : un fournisseur reçu naît de la synchronisation (`SuperpdpBuilderLib::findThirdParty()`),
		// qui pose le SIREN tel que la facture l'écrit, en SIRET compris
		\thirdParty\ThirdParty::model()->insert($eThirdParty);

		return $eThirdParty;

	}

	/**
	 * @param $lines chaque ligne : [libellé, compte, marque de l'historique, sous-type, montant hors taxes]
	 */
	private function createInvoicing(\thirdParty\ThirdParty $eThirdPartySeller, array $lines, int $type = 380, string $profile = Invoicing::FINAL, ?string $accountingHash = NULL, string $direction = Invoicing::IN): Invoicing {

		$partnerId = random_int(990000000, 999999999);

		$eInvoicing = new Invoicing([
			'partnerId' => $partnerId,
			'partner' => 1,
			'direction' => $direction,
			'profile' => $profile,
			'number' => 'AI-HIST-'.$partnerId,
			'type' => $type,
			'date' => self::DATE,
			'status' => Invoicing::SYNCHRONIZED,
			'buyer' => new \thirdParty\ThirdParty(),
			'seller' => $eThirdPartySeller,
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => 10.0,
			'priceIncludingVat' => 12.0,
			'netPriceIncludingVat' => 12.0,
			'hasVat' => TRUE,
			'vat' => 2.0,
			'pdpStatus' => InvoicingSetting::STATUS_SENT,
			'createdAt' => \Clock::datetime(),
			'accountingHash' => $accountingHash,
		]);

		// Sans build() : une facture reçue naît de la synchronisation de la plateforme, qu'aucun geste ne rejoue ici
		InvoicingLib::create($eInvoicing);

		foreach($lines as $key => $line) {

			$eLine = new Line([
				'invoicing' => $eInvoicing,
				'identifier' => (string)($key + 1),
				'subtype' => $line[3] ?? NULL,
				'name' => $line[0],
				'description' => '',
				'netPriceExcludingVat' => $line[4] ?? 10.0,
				'accountNumber' => $line[1],
				'accountNumberHistory' => $line[2] ?? NULL,
			]);

			// Sans build() : une ligne reçue naît de la synchronisation, avec sa facture, et le cas pose le
			// compte et la marque qu'une écriture antérieure y aurait laissés
			Line::model()->insert($eLine);

		}

		return $eInvoicing;

	}

	/** Sans build() : un règlement importé ou passé au cahier de caisse naît de l'import, qu'aucun geste ne rejoue ici. */
	private function createPayment(Invoicing $eInvoicing, \payment\Method $eMethod, ?string $accountingHash = NULL, bool $cash = FALSE): void {

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::INVOICING,
			'invoicing' => $eInvoicing,
			'structure' => $this->eStructure,
			'amountIncludingVat' => 12.0,
			'method' => $eMethod,
			'methodName' => $eMethod['name'],
			'status' => \payment\Payment::PAID,
			'paidAt' => self::DATE,
			'accountingHash' => $accountingHash,
			'cash' => $cash ? new \cash\Cash(['id' => random_int(900000000, 999999999)]) : new \cash\Cash(),
			'updatable' => FALSE,
		]);

		\payment\Payment::model()->insert($ePayment);

	}

	private function createHash(): string {
		return substr(bin2hex(random_bytes(10)), 0, 20);
	}

	/** Le compte et la marque de la première ligne de la facture. */
	private function getAccount(Invoicing $eInvoicing): array {
		return array_values($this->getLines($eInvoicing)->first()->extracts(['accountNumber', 'accountNumberHistory']));
	}

	private function sortedKeys(array $values): array {

		$keys = array_map(fn($key) => (string)$key, array_keys($values));
		sort($keys);

		return $keys;

	}

	private function getInvoicings(Invoicing ...$invoicings): \Collection {

		return Invoicing::model()
			->select(LineLib::getHistorySelection())
			->whereId('IN', array_map(fn(Invoicing $eInvoicing) => $eInvoicing['id'], $invoicings))
			->getCollection(index: 'id');

	}

	private function getLines(Invoicing $eInvoicing): \Collection {

		return Line::model()
			->select(Line::getSelection() + ['invoicing' => ['date', 'profile']])
			->whereInvoicing($eInvoicing)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

	}

}
?>
