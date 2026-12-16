<?php
namespace preaccounting;

/**
 * Les gestes de l'écran des achats sous les natures, rejoués par les Lib que leurs routes appellent
 * (`purchase.p.php`) : ce qu'ils écrivent sur la ligne, ce que la structure apprend, et le compte que
 * l'alignement en tire.
 *
 * Lancement : dev/test package=preaccounting file=NatureGesture
 */
class NatureGestureTest extends NatureFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F8;

	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		// createdBy de l'historique est un SPECIAL(user), lu sur l'utilisateur connecté
		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get());

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	/** Un geste ne s'écrit que sur un mois de l'exercice que la page a vérifié ouvert. */
	public function testMonthInFinancialYear(): void {

		$eFinancialYear = $this->getStructureLoaded()['eFinancialYear'];

		$this->assertEquals([$eFinancialYear['startDate'], date('Y-m-t', strtotime($eFinancialYear['startDate']))], PurchaseLib::getMonthInFinancialYear($eFinancialYear, $eFinancialYear['startDate']));
		$this->assertEquals(NULL, PurchaseLib::getMonthInFinancialYear($eFinancialYear, date('Y-m-01', strtotime($eFinancialYear['startDate'].' - 1 MONTH'))), 'le mois d\'avant l\'exercice est refusé');
		$this->assertEquals(NULL, PurchaseLib::getMonthInFinancialYear($eFinancialYear, date('Y-m-01', strtotime($eFinancialYear['endDate'].' + 1 MONTH'))), 'le mois d\'après aussi');
		$this->assertEquals([$eFinancialYear['startDate'], date('Y-m-t', strtotime($eFinancialYear['startDate']))], PurchaseLib::getMonthInFinancialYear($eFinancialYear, mb_substr($eFinancialYear['startDate'], 0, 7).'-15'), 'un jour du mois ouvre le mois entier');

	}

	/**
	 * Le compte cliqué en tête d'un groupe s'écrit sur chacune de ses lignes avec leur nature. C'est un
	 * compte de la nature : la structure n'en retient aucun pour elle.
	 */
	public function testChooseSet(): void {

		[$eInvoicing, $cItemMissing] = $this->createSet();

		$cItemMissingSet = $this->chooseSet($cItemMissing->getIds(), '2184');

		$this->assertEquals(3, $cItemMissingSet->count());

		foreach($cItemMissing as $eItemMissing) {

			$eLine = $this->getLine($eItemMissing['cLineCouple']->first());

			$this->assertEquals('2184', $eLine['accountNumber'], 'un seul équipement, immobilisé');
			$this->assertEquals(\company\NatureLib::MOBILIER, $eLine['dictionaryNature']);

		}

		$this->assertTrue($this->getNatureAccount(\company\NatureLib::MOBILIER)->empty(), 'aucun compte retenu pour la nature');

	}

	/**
	 * Les lignes postées sont celles que l'écran garde dans le groupe : une ligne d'ailleurs, une ligne
	 * déjà réglée ou un reste qui ne passe plus le seuil refusent le geste entier, sans rien écrire.
	 */
	public function testChooseSetChanged(): void {

		[$eInvoicing, $cItemMissing] = $this->createSet();

		$siren = $this->getSiren();
		$this->createItem($siren, 'Abonnement fibre', NULL, NULL, decided: \company\NatureLib::TELECOM_INTERNET);

		$eItemMissingForeign = $this->getMissingRows($this->createInvoicingReceived($siren, [['Abonnement fibre', 30.0]]))->first();

		$this->assertTrue($this->hasSetChanged([...$cItemMissing->getIds(), $eItemMissingForeign['id']], '2184'), 'une ligne hors du groupe');
		$this->assertTrue($this->hasSetChanged(array_slice($cItemMissing->getIds(), 0, 1), '2184'), 'une ligne seule n\'est pas un groupe');

		// Le geste du champ sur la première ligne, qui la sort du groupe
		$eItemMissingChosen = $cItemMissing->first();

		$eLine = \invoicing\Line::model()
			->select(\invoicing\Line::getSelection() + ['invoicing' => ['id', 'seller' => ['id', 'siren']]])
			->whereId($eItemMissingChosen['cLineCouple']->first()['id'])
			->get();

		PurchaseLib::chooseAccount($this->getStructureLoaded(), $eLine, $eItemMissingChosen, '6064');

		$this->assertTrue($this->hasSetChanged($cItemMissing->getIds(), '2184'), 'une ligne déjà réglée');

		$lines = array_values(array_diff($cItemMissing->getIds(), [$eItemMissingChosen['id']]));

		$this->assertTrue($this->hasSetChanged($lines, '2184'), 'les deux restantes ne passent plus le seuil ensemble');

		foreach($cItemMissing as $eItemMissing) {

			if($eItemMissing->is($eItemMissingChosen) === FALSE) {
				$this->assertEquals(NULL, $this->getLine($eItemMissing['cLineCouple']->first())['accountNumber'], 'rien n\'est écrit');
			}

		}

	}

	/**
	 * Une ligne qui sort du groupe perd le compte de la tête, sa nature avec lui, et le groupe qu'elle
	 * reforme avec les autres lignes rendues se relit sur sa propre proposition. Une ligne dont le compte ne
	 * vient pas d'une tête refuse le geste entier.
	 */
	public function testLeaveSet(): void {

		[$eInvoicing, $cItemMissing] = $this->createSet();

		$this->chooseSet($cItemMissing->getIds(), '2184');

		$eItemMissingLeft = $cItemMissing->first();

		$cItemMissingLeft = $this->leaveSet([$eItemMissingLeft['id']]);

		$this->assertEquals([$eItemMissingLeft['id']], $cItemMissingLeft->getIds());

		$eLine = $this->getLine($eItemMissingLeft['cLineCouple']->first());

		$this->assertEquals(NULL, $eLine['accountNumber'], 'le compte de la tête est retiré');
		$this->assertEquals(NULL, $eLine['dictionaryNature'], 'la nature part avec lui');

		foreach($cItemMissing as $eItemMissing) {

			if($eItemMissing->is($eItemMissingLeft) === FALSE) {
				$this->assertEquals('2184', $this->getLine($eItemMissing['cLineCouple']->first())['accountNumber'], 'les autres lignes gardent le compte de la tête');
			}

		}

		$siren = $this->getSiren();
		$this->createItem($siren, 'Abonnement fibre', NULL, NULL, decided: \company\NatureLib::TELECOM_INTERNET);

		$eItemMissingChosen = $this->getMissingRows($this->createInvoicingReceived($siren, [['Abonnement fibre', 30.0]]))->first();

		$eLineChosen = \invoicing\Line::model()
			->select(\invoicing\Line::getSelection() + ['invoicing' => ['id', 'seller' => ['id', 'siren']]])
			->whereId($eItemMissingChosen['cLineCouple']->first()['id'])
			->get();

		PurchaseLib::chooseAccount($this->getStructureLoaded(), $eLineChosen, $eItemMissingChosen, '626');

		$fw = new \FailWatch();

		try {
			$this->leaveSet([$cItemMissing->last()['id'], $eItemMissingChosen['id']]);
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Purchase::setChanged'), 'un compte qui ne vient pas d\'une tête');
		$this->assertEquals('626', $this->getLine($eLineChosen)['accountNumber'], 'rien n\'est retiré');
		$this->assertEquals('2184', $this->getLine($cItemMissing->last()['cLineCouple']->first())['accountNumber']);

	}

	/**
	 * Le champ de la tête prend tout compte qu'une ligne prendrait, et un compte hors de ceux de la nature
	 * vaut pour cette nature chez la structure, comme sur une ligne (R18). Un compte qu'une ligne refuserait
	 * se refuse aussi, sans rien écrire.
	 */
	public function testChooseSetAccountTyped(): void {

		[$eInvoicing, $cItemMissing] = $this->createSet();

		$fw = new \FailWatch();

		try {
			$this->chooseSet($cItemMissing->getIds(), '101');
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Line::accountNumber.classes'), 'un compte de capitaux');
		$this->assertEquals(NULL, $this->getLine($cItemMissing->first()['cLineCouple']->first())['accountNumber'], 'rien n\'est écrit');

		$this->chooseSet($cItemMissing->getIds(), '6064');

		foreach($cItemMissing as $eItemMissing) {

			$eLine = $this->getLine($eItemMissing['cLineCouple']->first());

			$this->assertEquals('6064', $eLine['accountNumber']);
			$this->assertEquals(\company\NatureLib::MOBILIER, $eLine['dictionaryNature']);

		}

		$this->assertEquals('6064', $this->getNatureAccount(\company\NatureLib::MOBILIER)['accountNumber'], 'la nature le retient');

	}

	/**
	 * Un second compte en tête remplace le premier sur toutes les lignes. Une ligne sortie avec un compte tapé
	 * à la main n'est jamais effacée par lui : le geste se refuse.
	 */
	public function testChooseSetAgain(): void {

		[$eInvoicing, $cItemMissing] = $this->createSet();

		$this->chooseSet($cItemMissing->getIds(), '2184');

		$cItemMissingSet = $this->chooseSet($cItemMissing->getIds(), '2183');

		$this->assertEquals(3, $cItemMissingSet->count());

		foreach($cItemMissing as $eItemMissing) {
			$this->assertEquals('2183', $this->getLine($eItemMissing['cLineCouple']->first())['accountNumber'], 'le second compte remplace le premier');
		}

		$eItemMissingChosen = $cItemMissing->first();

		$eLine = \invoicing\Line::model()
			->select(\invoicing\Line::getSelection() + ['invoicing' => ['id', 'seller' => ['id', 'siren']]])
			->whereId($eItemMissingChosen['cLineCouple']->first()['id'])
			->get();

		PurchaseLib::chooseAccount($this->getStructureLoaded(), $eLine, $eItemMissingChosen, '6064');

		$this->assertTrue($this->hasSetChanged($cItemMissing->getIds(), '2184'), 'une ligne au compte tapé à la main');
		$this->assertEquals('6064', $this->getLine($eLine)['accountNumber'], 'son compte reste');
		$this->assertEquals('2183', $this->getLine($cItemMissing->last()['cLineCouple']->first())['accountNumber'], 'les autres aussi');

	}

	/** CL-13 : un avoir prend le compte et la nature de l'achat, et apprend comme une facture. */
	public function testChooseAccountCreditNote(): void {

		$siren = $this->getSiren();

		$eDictionaryItem = $this->createItem($siren, 'Ramette papier', \company\NatureLib::TELECOM_INTERNET, \company\NatureLib::FOURNITURES_BUREAU);

		$this->arbitrate([$eDictionaryItem['id'] => ['nature' => NULL, 'natures' => [\company\NatureLib::TELECOM_INTERNET, \company\NatureLib::FOURNITURES_BUREAU]]]);

		$eInvoicing = $this->createInvoicingReceived($siren, [['Ramette papier', 12.0]]);

		// Sans build() : le type d'une facture reçue vient de la plateforme, 381 étant l'avoir
		$eInvoicing['type'] = 381;

		\invoicing\InvoicingLib::update($eInvoicing, ['type']);

		$eItemMissing = $this->getMissingRows($eInvoicing)->first();

		$eLine = \invoicing\Line::model()
			->select(\invoicing\Line::getSelection() + ['invoicing' => ['id', 'seller' => ['id', 'siren']]])
			->whereId($eItemMissing['cLineCouple']->first()['id'])
			->get();

		PurchaseLib::chooseAccount($this->getStructureLoaded(), $eLine, $eItemMissing, '6064');

		$this->assertEquals(\company\NatureLib::FOURNITURES_BUREAU, $this->getLine($eLine)['dictionaryNature'], 'la nature du compte, comme sur l\'achat');
		$this->assertEquals(\company\DictionaryItemHistory::NATURE, $this->getHistory($eDictionaryItem)->first()['action'], 'l\'avoir apprend');

	}

	/** R18 : un compte hors de ceux de la nature vaut pour cette nature chez la structure. */
	public function testChooseAccountOutsideNature(): void {

		$siren = $this->getSiren();

		$eDictionaryItem = $this->createItem($siren, 'Abonnement fibre', NULL, NULL, decided: \company\NatureLib::TELECOM_INTERNET);

		$eInvoicing = $this->createInvoicingReceived($siren, [['Abonnement fibre', 30.0]]);

		$eItemMissing = $this->getMissingRows($eInvoicing)->first();

		// La ligne telle que `doChooseAccount` la lit, sa proposition comprise : c'est elle qui distingue un
		// compte choisi d'un compte accepté
		$eLine = \invoicing\Line::model()
			->select(\invoicing\Line::getSelection())
			->whereId($eItemMissing['cLineCouple']->first()['id'])
			->get();

		$eLine['accountNumber'] = '6064';
		$eLine['dictionaryNature'] = \company\NatureLib::TELECOM_INTERNET;

		\invoicing\LineLib::updateCollection($eItemMissing['cLineCouple'], $eLine, ['accountNumber', 'dictionaryNature']);

		$this->assertEquals('6064', $this->getNatureAccount(\company\NatureLib::TELECOM_INTERNET)['accountNumber']);
		$this->assertEquals(\company\DictionaryItemHistory::ACCOUNT, $this->getHistory($eDictionaryItem)->first()['action']);
		$this->assertEquals('6064', $this->getRow($siren, 'Abonnement fibre', 30.0)['proposal']['accountNumber'], 'la ligne suivante le reçoit');

	}

	/** La veille compare un compte choisi après une acceptation au compte que l'acceptation avait posé. */
	public function testChooseAccountAfterAccept(): void {

		$siren = $this->getSiren();

		$eDictionaryItem = $this->createItem($siren, 'Abonnement fibre', NULL, NULL, decided: \company\NatureLib::TELECOM_INTERNET);

		// Seule une nature retenue par la structure écrit son compte d'office, que l'acceptation pose
		$this->retain($eDictionaryItem, $this->eStructure, \company\NatureLib::TELECOM_INTERNET);

		$eInvoicing = $this->createInvoicingReceived($siren, [['Abonnement fibre', 30.0]]);

		$eItemMissing = $this->getMissingRows($eInvoicing)->first();
		PurchaseLib::applyState($eItemMissing);

		$eLine = \invoicing\Line::model()
			->select(\invoicing\Line::getSelection() + ['invoicing' => ['id', 'seller' => ['id', 'siren']]])
			->whereId($eItemMissing['cLineCouple']->first()['id'])
			->get();

		PurchaseLib::chooseAccount($this->getStructureLoaded(), $eLine, $eItemMissing, $eItemMissing['proposal']['accountNumber']);

		// Relus après l'acceptation, comme `doChooseAccount` lit le mois et la ligne au moment du geste
		$eItemMissing = $this->getMissingRows($eInvoicing)->first();

		$eLine = \invoicing\Line::model()
			->select(\invoicing\Line::getSelection())
			->whereId($eLine['id'])
			->get();

		$accountNumberAccepted = $eLine['proposedAccountNumber'];

		$this->assertEquals('626', $accountNumberAccepted, 'l\'acceptation pose un autre compte que celui qui sera choisi');

		$eLine['accountNumber'] = '6064';
		$eLine['dictionaryNature'] = \company\NatureLib::TELECOM_INTERNET;

		\invoicing\LineLib::updateCollection($eItemMissing['cLineCouple'], $eLine, ['accountNumber', 'dictionaryNature']);

		$eDictionaryItemHistory = $this->getHistory($eDictionaryItem)->last();

		$this->assertEquals(\company\DictionaryItemHistory::ACCOUNT, $eDictionaryItemHistory['action']);
		$this->assertEquals($accountNumberAccepted, $eDictionaryItemHistory['accountNumberProposed'], 'l\'historique garde le compte que l\'acceptation avait posé');
		$this->assertEquals('6064', $eDictionaryItemHistory['accountNumber']);

	}

	/**
	 * R20 : une ligne imputée avant la décision de l'équipe garde son compte. R15 : la structure qui a retenu
	 * sa nature la garde à la ligne suivante.
	 */
	public function testDecisionKeepsImputedLine(): void {

		$siren = $this->getSiren();

		$eDictionaryItem = $this->createItem($siren, 'Ramette papier', \company\NatureLib::TELECOM_INTERNET, \company\NatureLib::FOURNITURES_BUREAU);

		$this->arbitrate([$eDictionaryItem['id'] => ['nature' => NULL, 'natures' => [\company\NatureLib::TELECOM_INTERNET, \company\NatureLib::FOURNITURES_BUREAU]]]);

		$eInvoicing = $this->createInvoicingReceived($siren, [['Ramette papier', 12.0]]);

		$eItemMissing = $this->getMissingRows($eInvoicing)->first();

		$eLine = \invoicing\Line::model()
			->select(\invoicing\Line::getSelection() + ['invoicing' => ['id', 'seller' => ['id', 'siren']]])
			->whereId($eItemMissing['cLineCouple']->first()['id'])
			->get();

		PurchaseLib::chooseAccount($this->getStructureLoaded(), $eLine, $eItemMissing, '626');

		$this->decide($eDictionaryItem, \company\NatureLib::FOURNITURES_BUREAU);

		$this->assertEquals('626', $this->getLine($eLine)['accountNumber'], 'la ligne imputée garde son compte');
		$this->assertEquals(\company\NatureLib::TELECOM_INTERNET, $this->getRow($siren, 'Ramette papier', 12.0)['proposal']['nature'], 'la structure garde la nature qu\'elle a retenue');

	}

	/** Le geste d'une structure sur un article tranché garde que l'écran lui montrait la nature de l'équipe. */
	public function testGestureOnDecidedArticle(): void {

		$siren = $this->getSiren();

		$eDictionaryItem = $this->createItem($siren, 'Ramette papier', \company\NatureLib::TELECOM_INTERNET, \company\NatureLib::FOURNITURES_BUREAU);

		$this->decide($eDictionaryItem, \company\NatureLib::FOURNITURES_BUREAU);

		$eInvoicing = $this->createInvoicingReceived($siren, [['Ramette papier', 12.0]]);

		$eItemMissing = $this->getMissingRows($eInvoicing)->first();

		$this->assertEquals(\company\NatureLib::DECIDED, $eItemMissing['proposal']['natureOrigin'], 'contrôle du contrôle : la ligne propose la nature tranchée');

		PurchaseLib::applyState($eItemMissing);

		$eLine = \invoicing\Line::model()
			->select(\invoicing\Line::getSelection() + ['invoicing' => ['id', 'seller' => ['id', 'siren']]])
			->whereId($eItemMissing['cLineCouple']->first()['id'])
			->get();

		$this->assertEquals('', $eItemMissing['proposal']['accountNumber'], 'contrôle du contrôle : la nature de l\'équipe n\'écrit aucun compte d\'office');

		// Le compte de la nature, cliqué sous le champ
		PurchaseLib::chooseAccount($this->getStructureLoaded(), $eLine, $eItemMissing, $eItemMissing['proposal']['accountNumbers'][0]);

		$eDictionaryItemHistory = $this->getHistory($eDictionaryItem)->first();

		$this->assertEquals(\company\DictionaryItemHistory::ACCEPT, $eDictionaryItemHistory['action']);
		$this->assertEquals(\company\DictionaryItemHistory::DECIDED, $eDictionaryItemHistory['natureOrigin'], 'l\'historique dit que la nature venait de l\'équipe');
		$this->assertEquals(\company\NatureLib::FOURNITURES_BUREAU, $eDictionaryItemHistory['natureBefore']);

	}

	/**
	 * Une facture se juge dans le plan de son exercice, ouvert ou clos, et non dans celui du jour : le geste
	 * apprend encore quand aucun exercice ouvert ne contient la date du jour.
	 */
	public function testChooseAccountAfterTodayFinancialYear(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eFinancialYearLast = \financialYear\FinancialYearLib::getLastFinancialYear();

		// Sans build() ni FinancialYearLib : le décor tient ses deux exercices ouverts et au même plan, et le cas
		// veut l'exercice de la facture clos et le dernier dans un autre plan, que seul celui de la facture
		// distingue. La clôture du produit écrirait toute la clôture, que la transaction défait de même.
		$eFinancialYear['status'] = \financialYear\FinancialYear::CLOSE;
		\financialYear\FinancialYear::model()->select(['status'])->update($eFinancialYear);

		$eFinancialYearLast['plan'] = \financialYear\FinancialYear::GENERAL;
		\financialYear\FinancialYear::model()->select(['plan'])->update($eFinancialYearLast);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->assertLearnedOutsideNature(
			date('Y-m-d', strtotime($eFinancialYear['startDate'].' + 14 days')),
			date('Y-m-d', strtotime($eFinancialYearLast['endDate'].' + 1 day')).' 10:00:00',
			$eFinancialYear['plan']
		);

	}

	/** Une facture datée après le dernier exercice se juge dans le plan du dernier. */
	public function testChooseAccountAfterLastFinancialYear(): void {

		$eFinancialYearLast = \financialYear\FinancialYearLib::getLastFinancialYear();

		$this->assertLearnedOutsideNature(
			date('Y-m-d', strtotime($eFinancialYearLast['endDate'].' + 15 days')),
			NULL,
			$eFinancialYearLast['plan']
		);

	}

	/** Une facture datée avant le premier exercice se juge aussi dans le plan du dernier. */
	public function testChooseAccountBeforeFirstFinancialYear(): void {

		$this->assertLearnedOutsideNature(
			date('Y-m-d', strtotime(\financialYear\FinancialYearLib::getFirstFinancialYear()['startDate'].' - 6 months')),
			NULL,
			\financialYear\FinancialYearLib::getLastFinancialYear()['plan']
		);

	}

	/**
	 * Un compte corrigé seul, par le panneau ou le détail d'une facture, s'apprend pour la nature que la
	 * structure retient aujourd'hui, et non pour celle qu'un geste plus ancien a écrite sur la ligne : la nature
	 * retenue ne change pas, et le vote du parc ne se recompte pas (décidé le 2026-11-03).
	 */
	public function testChooseAccountOnlyKeepsRetainedNature(): void {

		// La nature du parc posée à la main, sans les cinq voix qui la fondent : un recompte l'effacerait
		$eDictionaryItem = $this->chooseAccountOnly(\company\NatureLib::FOURNITURES_BUREAU, \company\NatureLib::TELECOM_INTERNET, \company\NatureLib::TELECOM_INTERNET, '6064');

		$eDictionaryItemStructure = \company\DictionaryItemStructure::model()
			->select(['nature'])
			->whereItem($eDictionaryItem)
			->whereStructure($this->eStructure)
			->get();

		$this->assertEquals(\company\NatureLib::TELECOM_INTERNET, $eDictionaryItemStructure['nature'], 'la structure garde la nature qu\'elle retient');

		$eNatureAccount = $this->getNatureAccount(\company\NatureLib::TELECOM_INTERNET);

		$this->assertTrue($eNatureAccount->notEmpty() and $eNatureAccount['accountNumber'] === '6064', 'le compte s\'apprend pour la nature retenue');
		$this->assertTrue($this->getNatureAccount(\company\NatureLib::FOURNITURES_BUREAU)->empty(), 'rien pour la nature de la ligne');

		$cDictionaryItemHistory = $this->getHistory($eDictionaryItem);

		$this->assertEquals(1, $cDictionaryItemHistory->count(), 'une ligne d\'historique');

		if($cDictionaryItemHistory->notEmpty()) {
			$this->assertEquals(\company\DictionaryItemHistory::ACCOUNT, $cDictionaryItemHistory->first()['action']);
			$this->assertEquals(\company\NatureLib::TELECOM_INTERNET, $cDictionaryItemHistory->first()['natureAfter']);
		}

		$this->assertEquals(
			\company\NatureLib::TELECOM_INTERNET,
			\company\DictionaryItem::model()
				->select(['natureShared'])
				->whereId($eDictionaryItem)
				->get()['natureShared'],
			'le vote du parc ne se recompte pas'
		);

	}

	/** Sans nature retenue par la structure, le compte corrigé seul s'apprend pour la nature de la ligne. */
	public function testChooseAccountOnlyWithoutRetainedNature(): void {

		$eDictionaryItem = $this->chooseAccountOnly(\company\NatureLib::FOURNITURES_BUREAU, NULL, NULL, '626');

		$eDictionaryItemStructure = \company\DictionaryItemStructure::model()
			->select(['nature'])
			->whereItem($eDictionaryItem)
			->whereStructure($this->eStructure)
			->get();

		$this->assertTrue($eDictionaryItemStructure->notEmpty() and $eDictionaryItemStructure['nature'] === \company\NatureLib::FOURNITURES_BUREAU, 'la structure retient la nature de la ligne');

		$eNatureAccount = $this->getNatureAccount(\company\NatureLib::FOURNITURES_BUREAU);

		$this->assertTrue($eNatureAccount->notEmpty() and $eNatureAccount['accountNumber'] === '626', 'le compte s\'apprend pour la nature de la ligne');

	}

	/**
	 * Le compte `$accountNumber` corrigé seul par le panneau de compte, sur une ligne d'un exercice clos
	 * qu'un geste plus ancien a marquée `$natureLine`, quand l'équipe a tranché les télécommunications et que la
	 * structure retient `$natureRetained`.
	 */
	private function chooseAccountOnly(string $natureLine, ?string $natureRetained, ?string $natureShared, string $accountNumber): \company\DictionaryItem {

		$siren = $this->getSiren();

		$eDictionaryItem = $this->createItem($siren, 'Abonnement fibre', NULL, NULL, shared: $natureShared, decided: \company\NatureLib::TELECOM_INTERNET);

		if($natureRetained !== NULL) {
			$this->retain($eDictionaryItem, $this->eStructure, $natureRetained);
		}

		$eInvoicing = $this->createInvoicingReceived($siren, [['Abonnement fibre', 30.0]]);

		$eFinancialYear = $this->financialYearByYear('2026');

		// Sans build() ni FinancialYearLib : la facture se veut dans un exercice clos, et la clôture du
		// produit écrirait toute la clôture, que la transaction défait de même
		$eInvoicing['date'] = date('Y-m-d', strtotime($eFinancialYear['startDate'].' + 14 days'));
		\invoicing\InvoicingLib::update($eInvoicing, ['date']);

		$eFinancialYear['status'] = \financialYear\FinancialYear::CLOSE;
		\financialYear\FinancialYear::model()->select(['status'])->update($eFinancialYear);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eLine = \invoicing\Line::model()
			->select(\invoicing\Line::getSelection())
			->whereId($eInvoicing['cLine']->first()['id'])
			->get();

		// Sans build() ni geste : la nature qu'un geste plus ancien a écrite sur la ligne
		$eLine['dictionaryNature'] = $natureLine;
		\invoicing\Line::model()->select(['dictionaryNature'])->update($eLine);

		// Le geste du panneau de compte (`invoicing/line:doUpdateAccountNumberCollection`), sur les lignes
		// relues comme il les relit : le compte seul
		$cLine = \invoicing\Line::model()
			->select(\invoicing\Line::getSelection())
			->whereId($eLine['id'])
			->getCollection(index: 'id');

		$eLine['accountNumber'] = $accountNumber;

		\invoicing\LineLib::updateCollection($cLine, $eLine, ['accountNumber']);

		return $eDictionaryItem;

	}

	/**
	 * Le compte 6064 choisi hors de la nature des télécommunications, sur une facture datée de `$date`,
	 * retenu pour la nature (R18) et inscrit à l'historique dans `$plan`.
	 *
	 * @param $clock l'heure du geste, celle du test sans elle
	 */
	private function assertLearnedOutsideNature(string $date, ?string $clock, string $plan): void {

		$siren = $this->getSiren();

		$eDictionaryItem = $this->createItem($siren, 'Abonnement fibre', NULL, NULL, decided: \company\NatureLib::TELECOM_INTERNET);

		$eInvoicing = $this->createInvoicingReceived($siren, [['Abonnement fibre', 30.0]]);

		// Sans build() : la date d'une facture reçue vient de la plateforme, qui la pose où la facture a été
		// émise, dans un exercice clos ou hors de tout exercice quand la structure n'a pas encore créé le sien
		$eInvoicing['date'] = $date;

		\invoicing\InvoicingLib::update($eInvoicing, ['date']);

		if($clock !== NULL) {
			$this->setClock($clock);
		}

		$eLine = \invoicing\Line::model()
			->select(\invoicing\Line::getSelection())
			->whereId($eInvoicing['cLine']->first()['id'])
			->get();

		$eLine['accountNumber'] = '6064';
		$eLine['dictionaryNature'] = \company\NatureLib::TELECOM_INTERNET;

		\invoicing\LineLib::updateCollection($eInvoicing['cLine'], $eLine, ['accountNumber', 'dictionaryNature']);

		$this->assertEquals('6064', $this->getLine($eLine)['accountNumber'], 'le compte change');
		$eNatureAccount = $this->getNatureAccount(\company\NatureLib::TELECOM_INTERNET);

		$this->assertTrue($eNatureAccount->notEmpty() and $eNatureAccount['accountNumber'] === '6064', 'la nature retient le compte');

		$eDictionaryItemStructure = \company\DictionaryItemStructure::model()
			->select(['nature'])
			->whereItem($eDictionaryItem)
			->whereStructure($this->eStructure)
			->get();

		$this->assertTrue($eDictionaryItemStructure->notEmpty() and $eDictionaryItemStructure['nature'] === \company\NatureLib::TELECOM_INTERNET, 'la structure retient la nature');

		$cDictionaryItemHistory = \company\DictionaryItemHistory::model()
			->select(['action', 'plan'])
			->whereItem($eDictionaryItem)
			->whereStructure($this->eStructure)
			->getCollection();

		$this->assertEquals(1, $cDictionaryItemHistory->count(), 'une ligne d\'historique');

		if($cDictionaryItemHistory->notEmpty()) {
			$this->assertEquals(\company\DictionaryItemHistory::ACCOUNT, $cDictionaryItemHistory->first()['action']);
			$this->assertEquals($plan, $cDictionaryItemHistory->first()['plan'], 'dans le plan de l\'exercice de la facture');
		}

	}

	/**
	 * Trois meubles sous le seuil sur une même facture, que le groupe réunit au-delà.
	 *
	 * @return array{\invoicing\Invoicing, \Collection} la facture et les rangs du groupe
	 */
	/**
	 * Un numéro tapé dans un champ de compte ne garde que les comptes qui commencent par lui, et les comptes
	 * proposés par le rang passent devant.
	 */
	public function testAccountsByQuery(): void {

		$eStructure = $this->getStructureLoaded();

		foreach(['2154', '6063'] as $query) {

			$classes = PurchaseLib::getAccountsByQuery($eStructure, $query, [])->getColumn('class');

			$this->assertTrue(in_array($query, $classes, TRUE), $query.' est trouvé');
			$this->assertEquals([], array_values(array_filter($classes, fn(string $class) => str_starts_with($class, $query) === FALSE)), 'rien d\'autre que les comptes '.$query.'…');

		}

		$classes = PurchaseLib::getAccountsByQuery($eStructure, '215', ['2155'])->getColumn('class');

		$this->assertEquals('2155', $classes[0], 'le compte proposé passe devant');

	}

	/**
	 * Le bien cliqué sous une livraison prend toute la ligne (Q2 A), l'autre bien n'en reçoit rien. La
	 * livraison et la remorque, seulement proposées, reçoivent leur compte proposé dans la même écriture
	 * (CL-I4-08), et le rang relu se montre « Comptée avec » la remorque.
	 */
	public function testShareGood(): void {

		[$lineChainsaw, $lineTrailer, $lineFee] = $this->createDelivery();

		$this->share($lineFee, ['good' => (string)$lineTrailer]);

		$this->assertEquals([$lineTrailer => 35.0], $this->getShares($lineFee));
		$this->assertEquals('6241', $this->getLine(new \invoicing\Line(['id' => $lineFee]))['accountNumber'], 'la livraison reçoit sa proposition');
		$this->assertEquals('2182', $this->getLine(new \invoicing\Line(['id' => $lineTrailer]))['accountNumber'], 'le bien qui reçoit la part aussi');
		$this->assertEquals('2154', $this->getLine(new \invoicing\Line(['id' => $lineChainsaw]))['accountNumber'], 'l\'autre bien garde le sien');

		$share = $this->getShareRow($lineFee)['share'];

		$this->assertEquals(PurchaseLib::SHARE_GOOD, $share['mode']);
		$this->assertEquals([$lineTrailer], $share['good']['lines']);

	}

	/**
	 * Un bien cliqué qui ne reçoit rien reste seulement proposé (CL-I4-08) : seule une ligne qui porte une
	 * part a besoin de son compte.
	 */
	public function testShareGoodLeavesOtherProposed(): void {

		[$lineChainsaw, $lineTrailer, $lineFee] = $this->createDelivery();

		$this->share($lineFee, ['good' => (string)$lineChainsaw]);

		$this->assertEquals([$lineChainsaw => 35.0], $this->getShares($lineFee));
		$this->assertEquals(NULL, $this->getLine(new \invoicing\Line(['id' => $lineTrailer]))['accountNumber']);

	}

	/**
	 * « Répartir entre les biens » propose le prorata du HT (I4b), et une part en charge saisie recalcule les
	 * biens sur ce qu'elle laisse : 35,00 × 1 240 / 1 860 = 23,33, le reste 11,67 ; 10,00 en charge, puis
	 * 25,00 × 1 240 / 1 860 = 16,67, le reste 8,33.
	 */
	public function testShareSplitAndCharge(): void {

		[$lineChainsaw, $lineTrailer, $lineFee] = $this->createDelivery();

		$this->share($lineFee, ['split' => '1']);

		$this->assertEquals([$lineChainsaw => 23.33, $lineTrailer => 11.67], $this->getShares($lineFee));
		$this->assertEquals(PurchaseLib::SHARE_TABLE, $this->getShareRow($lineFee)['share']['mode']);

		// Les parts saisies des biens sont ignorées : la charge commande
		$this->share($lineFee, ['origin' => \invoicing\LineShare::CHARGE, 'amount' => [$lineChainsaw => '23.33', $lineTrailer => '11.67', \invoicing\LineShare::CHARGE => '10']]);

		$this->assertEquals([$lineChainsaw => 16.67, $lineTrailer => 8.33], $this->getShares($lineFee));

		$share = $this->getShareRow($lineFee)['share'];

		$this->assertEquals(10.0, $share['charge']);
		$this->assertEquals(PurchaseLib::SHARE_TABLE, $share['mode']);

		// Une part de bien saisie ne recalcule rien, et une somme juste s'écrit telle quelle
		$this->share($lineFee, ['amount' => [$lineChainsaw => '20', $lineTrailer => '5', \invoicing\LineShare::CHARGE => '10']]);

		$this->assertEquals([$lineChainsaw => 20.0, $lineTrailer => 5.0], $this->getShares($lineFee));

	}

	/**
	 * Sous un seul bien, « Laisser une part en charge » commence comme le clic sur le bien : la ligne est retenue,
	 * comptée avec lui, et le tableau qu'elle porte s'ouvre sur tout le bien et rien en charge (I4b). Une charge
	 * saisie l'enregistre, le bien prend ce qu'elle laisse, 35,00 − 10,00 = 25,00, et la ligne reste un
	 * tableau, que « Comptée avec » ne dirait pas.
	 */
	public function testShareOneGoodWithCharge(): void {

		$siren = $this->getSiren();

		$this->createItem($siren, 'Broyeur', NULL, NULL, decided: \company\NatureLib::MATERIEL_MACHINES);
		$eDictionaryItemFee = $this->createItem($siren, 'Livraison', NULL, NULL, decided: \company\NatureLib::FRAIS_PORT);

		// La livraison retenue par la structure écrit sa charge d'office, que la répartition pose
		$this->retain($eDictionaryItemFee, $this->eStructure, \company\NatureLib::FRAIS_PORT);

		$eInvoicing = $this->createInvoicingReceived($siren, [['Broyeur', 1800.0], ['Livraison', 35.0]]);

		[$lineShredder, $lineFee] = $eInvoicing['cLine']->getIds();

		PurchaseLib::chooseAccount($this->getStructureLoaded(), $this->getLineLoaded($lineShredder), $this->getShareRow($lineShredder), '2154');

		$this->share($lineFee, ['good' => (string)$lineShredder]);

		$eLine = $this->getShareRow($lineFee);
		$share = $eLine['share'];

		$this->assertEquals(PurchaseLib::SETTLED, $eLine['state'], 'la ligne est retenue dès l\'ouverture');
		$this->assertEquals(PurchaseLib::SHARE_GOOD, $share['mode'], 'comme un clic sur le bien');
		$this->assertEquals([$lineShredder => 35.0], $share['amounts'], 'le tableau s\'ouvre sur tout le bien');
		$this->assertEquals(0.0, $share['charge'], 'et rien en charge');

		$this->share($lineFee, ['origin' => \invoicing\LineShare::CHARGE, 'amount' => [$lineShredder => '35.00', \invoicing\LineShare::CHARGE => '10']]);

		$this->assertEquals([$lineShredder => 25.0], $this->getShares($lineFee));

		$share = $this->getShareRow($lineFee)['share'];

		$this->assertEquals(10.0, $share['charge']);
		$this->assertEquals(PurchaseLib::SHARE_TABLE, $share['mode']);

	}

	/**
	 * Une somme fausse n'écrit rien : ni part, ni compte. Une charge plus grande que la ligne non plus.
	 * Ce qui est déjà réparti le reste.
	 */
	public function testShareWrongSum(): void {

		[$lineChainsaw, $lineTrailer, $lineFee] = $this->createDelivery();

		$fails = $this->shareFails($lineFee, ['amount' => [$lineChainsaw => '20', $lineTrailer => '5', \invoicing\LineShare::CHARGE => '0']]);

		$this->assertEquals(['LineShare::amount.sum'], $fails, 'la somme fausse est refusée');
		$this->assertEquals([], $this->getShares($lineFee), 'rien n\'est réparti');
		$this->assertEquals(NULL, $this->getLine(new \invoicing\Line(['id' => $lineFee]))['accountNumber'], 'la livraison ne reçoit pas son compte');
		$this->assertEquals(NULL, $this->getLine(new \invoicing\Line(['id' => $lineTrailer]))['accountNumber'], 'la remorque non plus');

		$this->share($lineFee, ['split' => '1']);

		$this->assertEquals(['LineShare::amount.sum'], $this->shareFails($lineFee, ['origin' => \invoicing\LineShare::CHARGE, 'amount' => [$lineChainsaw => '0', $lineTrailer => '0', \invoicing\LineShare::CHARGE => '50']]), 'une charge au-delà de la ligne');
		$this->assertEquals([$lineChainsaw => 23.33, $lineTrailer => 11.67], $this->getShares($lineFee), 'la dernière répartition valide reste');

	}

	/** « Détacher » rend la livraison à sa proposition de charge, entière (I4e) : ni part, ni compte. */
	public function testUnshare(): void {

		[, $lineTrailer, $lineFee] = $this->createDelivery();

		$this->share($lineFee, ['good' => (string)$lineTrailer]);
		$this->share($lineFee, ['unshare' => '1']);

		$this->assertEquals([], $this->getShares($lineFee));
		$this->assertEquals(NULL, $this->getLine(new \invoicing\Line(['id' => $lineFee]))['accountNumber'], 'la livraison revient à sa proposition');
		$this->assertEquals('2182', $this->getLine(new \invoicing\Line(['id' => $lineTrailer]))['accountNumber'], 'le bien garde le compte accepté');
		$this->assertEquals(PurchaseLib::SHARE_NONE, $this->getShareRow($lineFee)['share']['mode']);

		$this->assertTrue(in_array('Purchase::goodsChanged', $this->shareFails($lineFee, ['unshare' => '1']), TRUE), 'sans part, rien à détacher');

	}

	/**
	 * Détacher depuis « Déjà retenus », après un rechargement : la livraison y reste jusqu'au rechargement
	 * suivant, mais sans compte le pli n'a plus rien à montrer, et la réponse la repeint en rang seul. Le
	 * bien, lui, garde sa place.
	 */
	public function testUnshareFromFold(): void {

		[, $lineTrailer, $lineFee] = $this->createDelivery();

		$this->share($lineFee, ['good' => (string)$lineTrailer]);

		$screen = $this->getScreen();

		$this->assertEquals(PurchaseLib::PLACE_FOLD, $screen[$lineFee], 'la livraison rattachée est retenue');
		$this->assertEquals(PurchaseLib::PLACE_FOLD, $screen[$lineTrailer], 'le bien accepté avec elle aussi');

		$places = $this->share($lineFee, ['unshare' => '1'], $screen);

		$this->assertFalse($places[$lineFee]['isFold'], 'la livraison détachée sort du pli');
		$this->assertTrue($places[$lineTrailer]['isFold'], 'le bien y reste');

	}

	/**
	 * Deux gestes sans rechargement (C1 de la relecture du 5b) : le premier accepte la proposition de la
	 * remorque, qu'une relecture rangerait sous « Déjà retenus », mais l'écran la garde à sa place. Le
	 * second geste la repeint là où l'écran la montre, en rang seul retenu, et non dans un pli que l'écran
	 * n'a pas ouvert.
	 */
	public function testTwoGesturesKeepTheScreenPlaces(): void {

		[$lineChainsaw, $lineTrailer, $lineFee] = $this->createDelivery();

		$screen = $this->getScreen();

		$this->assertEquals([$lineChainsaw => PurchaseLib::PLACE_FOLD, $lineTrailer => PurchaseLib::PLACE_ALONE, $lineFee => PurchaseLib::PLACE_ALONE], $screen, 'contrôle du contrôle : la remorque est à décider');

		$places = $this->share($lineFee, ['good' => (string)$lineTrailer], $screen);

		$this->assertEquals(['inSet' => FALSE, 'isFold' => FALSE], $places[$lineTrailer], 'la remorque acceptée reste à sa place');
		$this->assertEquals(PurchaseLib::PLACE_FOLD, $this->getScreen()[$lineTrailer], 'contrôle du contrôle : une relecture la rangerait sous « Déjà retenus »');

		$places = $this->share($lineFee, ['unshare' => '1'], $screen);

		$this->assertEquals(['inSet' => FALSE, 'isFold' => FALSE], $places[$lineTrailer], 'au second geste aussi');
		$this->assertEquals(PurchaseLib::SETTLED, $this->getShareRow($lineTrailer)['state'], 'et elle y montre son compte retenu');
		$this->assertEquals(['inSet' => FALSE, 'isFold' => TRUE], $places[$lineChainsaw], 'la tronçonneuse, retenue avant, reste dans le pli');

		// Même chose par le tableau : la remorque, acceptée par la répartition, garde sa place à la saisie de
		// la part en charge
		$this->share($lineFee, ['split' => '1'], $screen);
		$places = $this->share($lineFee, ['origin' => \invoicing\LineShare::CHARGE, 'amount' => [$lineChainsaw => '23.33', $lineTrailer => '11.67', \invoicing\LineShare::CHARGE => '10']], $screen);

		$this->assertEquals(['inSet' => FALSE, 'isFold' => FALSE], $places[$lineTrailer]);
		$this->assertEquals([$lineChainsaw => 16.67, $lineTrailer => 8.33], $this->getShares($lineFee));

	}

	/**
	 * Un rang de la facture sans place postée, ou avec une place inconnue, dit un écran qui ne montre pas la
	 * facture que la base connaît : le geste est refusé sans rien écrire. Un rang que le geste fait naître,
	 * lui, n'a pas de place où se repeindre, et la réponse recharge l'écran.
	 */
	public function testPlacesStaleScreen(): void {

		[, $lineTrailer, $lineFee] = $this->createDelivery();

		$screen = $this->getScreen();

		$this->assertEquals(['Purchase::goodsChanged'], $this->shareFails($lineFee, ['good' => (string)$lineTrailer], array_diff_key($screen, [$lineTrailer => TRUE])), 'un rang de la facture manque');
		$this->assertEquals(['Purchase::goodsChanged'], $this->shareFails($lineFee, ['good' => (string)$lineTrailer], [$lineTrailer => 'ailleurs'] + $screen), 'une place inconnue');
		$this->assertEquals([], $this->getShares($lineFee), 'rien n\'est écrit');
		$this->assertEquals(NULL, $this->getLine(new \invoicing\Line(['id' => $lineTrailer]))['accountNumber']);

		$cItemMissing = PurchaseLib::getRowsByMonth($this->getStructureLoaded(), ...$this->getMonth());
		$cItemMissingInvoicing = PurchaseLib::getRowsByInvoicing($cItemMissing, $this->getLineLoaded($lineFee)['invoicing']);

		$this->assertEquals(NULL, PurchaseLib::getPlacesWritten([], $cItemMissingInvoicing), 'un rang relu que l\'écran ne montrait pas');

	}

	/**
	 * « Accepter les n propositions » laisse la livraison d'une facture qui porte un bien (CL-I4-10) : elle
	 * se décide sur sa ligne, où « Avec le bien » reste à cliquer. Le bouton ne la compte pas.
	 */
	public function testAcceptProposalsLeavesFee(): void {

		[, $lineTrailer, $lineFee] = $this->createDelivery();

		$eStructure = $this->getStructureLoaded();

		$cItemMissing = PurchaseLib::getRowsByMonth($eStructure, ...$this->getMonth());

		$this->assertEquals(1, PurchaseLib::getBlocks($cItemMissing)['acceptable'], 'le bouton compte la remorque seule');
		$this->assertEquals(PurchaseLib::PROPOSED, PurchaseLib::getState(PurchaseLib::getRow($cItemMissing, $this->getLineLoaded($lineFee))), 'contrôle du contrôle : la livraison propose sa charge');

		PurchaseLib::acceptProposals($eStructure, ...$this->getMonth());

		$this->assertEquals('2182', $this->getLine(new \invoicing\Line(['id' => $lineTrailer]))['accountNumber'], 'la remorque est acceptée');
		$this->assertEquals(NULL, $this->getLine(new \invoicing\Line(['id' => $lineFee]))['accountNumber'], 'la livraison reste à décider');
		$this->assertEquals(PurchaseLib::SHARE_NONE, $this->getShareRow($lineFee)['share']['mode'], 'avec ses biens à cliquer');

	}

	/**
	 * Le POST ne désigne que des biens que la liste relue connaît : un bien d'une autre facture, un rang qui
	 * n'est pas une livraison ou une ligne absente de la liste refusent le geste sans rien écrire.
	 */
	public function testShareGoodsChanged(): void {

		[$lineChainsaw, $lineTrailer, $lineFee] = $this->createDelivery();
		[$lineChainsawOther] = $this->createDelivery();

		$this->assertTrue(in_array('Purchase::goodsChanged', $this->shareFails($lineFee, ['good' => (string)$lineChainsawOther]), TRUE), 'un bien d\'une autre facture');
		$this->assertTrue(in_array('Purchase::goodsChanged', $this->shareFails($lineTrailer, ['split' => '1']), TRUE), 'un rang qui n\'est pas une livraison');
		$this->assertTrue(in_array('Purchase::goodsChanged', $this->shareFails($lineFee, ['amount' => [$lineChainsaw => '35', \invoicing\LineShare::CHARGE => '0']]), TRUE), 'un bien manquant au tableau');

		$cItemMissing = PurchaseLib::getRowsByMonth($this->getStructureLoaded(), date('Y-m-01', strtotime(\Clock::date())), date('Y-m-t', strtotime(\Clock::date())));

		$fw = new \FailWatch();

		try {
			PurchaseLib::shareLine($this->getStructureLoaded(), $cItemMissing, new \invoicing\Line(), ['split' => '1']);
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Purchase::goodsChanged'), 'une ligne hors de la liste, une vente par exemple');
		$this->assertEquals([], $this->getShares($lineFee), 'rien n\'est écrit');
		$this->assertEquals(NULL, $this->getLine(new \invoicing\Line(['id' => $lineTrailer]))['accountNumber']);

	}

	/**
	 * Sous les modèles, sans compte choisi par la structure pour la nature, la livraison n'a pas de compte
	 * d'office : « Avec le bien » attend que la livraison et le bien aient chacun le leur (03/11).
	 */
	public function testShareWaitsForAccountsUnderModels(): void {

		$siren = $this->getSiren();

		$eDictionaryItemTrailer = $this->createItem($siren, 'Remorque plateau', \company\NatureLib::VEHICULES, \company\NatureLib::VEHICULES);
		$eDictionaryItemFee = $this->createItem($siren, 'Livraison', \company\NatureLib::FRAIS_PORT, \company\NatureLib::FRAIS_PORT);

		$this->arbitrate([
			$eDictionaryItemTrailer['id'] => ['nature' => \company\NatureLib::VEHICULES, 'natures' => []],
			$eDictionaryItemFee['id'] => ['nature' => \company\NatureLib::FRAIS_PORT, 'natures' => []],
		]);

		$eInvoicing = $this->createInvoicingReceived($siren, [['Remorque plateau', 620.0], ['Livraison', 35.0]]);

		[$lineTrailer, $lineFee] = $eInvoicing['cLine']->getIds();

		$this->assertEquals(\company\NatureLib::MODELS, $this->getShareRow($lineFee)['proposal']['natureOrigin'], 'contrôle du contrôle : la livraison est classée par les modèles');
		$this->assertEquals(NULL, $this->getShareRow($lineFee)['share'], 'ni la livraison ni la remorque n\'ont de compte, rien à répartir');

		PurchaseLib::chooseAccount($this->getStructureLoaded(), $this->getLineLoaded($lineTrailer), $this->getShareRow($lineTrailer), '2182');

		$this->assertEquals(NULL, $this->getShareRow($lineFee)['share'], 'le bien a son compte, la livraison pas encore');

		\company\NatureAccountLib::synchronizeAccount($this->eStructure, \company\NatureLib::FRAIS_PORT, '6241');

		$this->assertEquals(PurchaseLib::SHARE_NONE, $this->getShareRow($lineFee)['share']['mode'], 'contrôle du contrôle : avec le compte de la structure pour la livraison, « Avec le bien » paraît');

	}

	/**
	 * Une tronçonneuse dont le compte se choisit, une remorque qui propose le sien et une livraison, sur une
	 * même facture reçue. La tronçonneuse passe le seuil : son immobilisation se choisit ici, comme à l'écran.
	 * La remorque et la livraison sont des natures que la structure a retenues : seules elles écrivent leur
	 * compte d'office.
	 *
	 * @return int[] les lignes de la tronçonneuse, de la remorque et de la livraison
	 */
	private function createDelivery(): array {

		$siren = $this->getSiren();

		$this->createItem($siren, 'Tronçonneuse', NULL, NULL, decided: \company\NatureLib::MATERIEL_MACHINES);
		$eDictionaryItemTrailer = $this->createItem($siren, 'Remorque plateau', NULL, NULL, decided: \company\NatureLib::VEHICULES);
		$eDictionaryItemFee = $this->createItem($siren, 'Livraison', NULL, NULL, decided: \company\NatureLib::FRAIS_PORT);

		$this->retain($eDictionaryItemTrailer, $this->eStructure, \company\NatureLib::VEHICULES);
		$this->retain($eDictionaryItemFee, $this->eStructure, \company\NatureLib::FRAIS_PORT);

		$eInvoicing = $this->createInvoicingReceived($siren, [['Tronçonneuse', 1240.0], ['Remorque plateau', 620.0], ['Livraison', 35.0]]);

		[$lineChainsaw, $lineTrailer, $lineFee] = $eInvoicing['cLine']->getIds();

		$eLineChainsaw = $this->getLineLoaded($lineChainsaw);

		PurchaseLib::chooseAccount($this->getStructureLoaded(), $eLineChainsaw, $this->getShareRow($lineChainsaw), '2154');

		$this->assertEquals(\company\NatureLib::FRAIS_PORT, $this->getShareRow($lineFee)['proposal']['nature'], 'contrôle du contrôle : la livraison est une livraison');
		$this->assertEquals('2182', $this->getShareRow($lineTrailer)['proposal']['accountNumber'], 'et la remorque propose son immobilisation');

		return [$lineChainsaw, $lineTrailer, $lineFee];

	}

	/**
	 * Le geste de `doShareLine` comme la route le joue : la liste du mois relue, la place que l'écran poste
	 * pour chaque rang, l'écriture, puis la relecture.
	 *
	 * @param ?array<int, string> $screen la place de chaque rang à l'écran, par défaut après un rechargement
	 * @return ?array<int, array{inSet: bool, isFold: bool}> la place où la réponse repeint chaque rang de la facture
	 */
	private function share(int $lineId, array $input, ?array $screen = NULL): ?array {

		$eStructure = $this->getStructureLoaded();
		$eLine = $this->getLineLoaded($lineId);

		$cItemMissing = PurchaseLib::getRowsByMonth($eStructure, ...$this->getMonth());
		PurchaseLib::applyShares($cItemMissing);

		$eItemMissing = PurchaseLib::getRow($cItemMissing, $eLine);

		$places = PurchaseLib::getPlacesPosted(PurchaseLib::getRowsByInvoicing($cItemMissing, $eLine['invoicing']), ['place' => $screen ?? $this->getScreen()]);

		PurchaseLib::shareLine($eStructure, $cItemMissing, $eItemMissing, $input);

		$cItemMissingAfter = PurchaseLib::getRowsByMonth($eStructure, ...$this->getMonth());
		PurchaseLib::getBlocks($cItemMissingAfter);

		return PurchaseLib::getPlacesWritten($places, PurchaseLib::getRowsByInvoicing($cItemMissingAfter, $eLine['invoicing']));

	}

	/** @return string[] les échecs du geste, rangés sans leur package */
	private function shareFails(int $lineId, array $input, ?array $screen = NULL): array {

		$fw = new \FailWatch();

		try {
			$this->share($lineId, $input, $screen);
		} catch(\FailAction) {
		}

		return array_column($fw->get(), 1);

	}

	/**
	 * Ce que `Preaccounting.setPurchasePlaces()` poste sur un écran qui vient d'être chargé : un rang réglé
	 * sous « Déjà retenus », un rang de groupe dans son groupe, les autres seuls.
	 *
	 * @return array<int, string> la place de chaque rang du mois, par id de rang
	 */
	private function getScreen(): array {

		$blocks = PurchaseLib::getBlocks(PurchaseLib::getRowsByMonth($this->getStructureLoaded(), ...$this->getMonth()));

		$screen = [];

		foreach($blocks['decide'] as ['set' => $set, 'cLine' => $cLine]) {
			foreach($cLine as $eItemMissing) {
				$screen[$eItemMissing['id']] = ($set === NULL) ? PurchaseLib::PLACE_ALONE : PurchaseLib::PLACE_SET;
			}
		}

		foreach($blocks['settled'] as $eItemMissing) {
			$screen[$eItemMissing['id']] = PurchaseLib::PLACE_FOLD;
		}

		ksort($screen);

		return $screen;

	}

	/** @return string[] le premier et le dernier jour du mois de l'horloge, celui des factures du décor */
	private function getMonth(): array {

		return [date('Y-m-01', strtotime(\Clock::date())), date('Y-m-t', strtotime(\Clock::date()))];

	}

	/** Le rang de la ligne dans la liste du mois, avec sa répartition, tel que l'écran le reçoit. */
	private function getShareRow(int $lineId): \invoicing\Line {

		$cItemMissing = PurchaseLib::getRowsByMonth($this->getStructureLoaded(), date('Y-m-01', strtotime(\Clock::date())), date('Y-m-t', strtotime(\Clock::date())));
		PurchaseLib::getBlocks($cItemMissing);

		return PurchaseLib::getRow($cItemMissing, $this->getLineLoaded($lineId));

	}

	/** La ligne comme la route la lit : son vendeur est la moitié de la clé du couple. */
	private function getLineLoaded(int $lineId): \invoicing\Line {

		return \invoicing\Line::model()
			->select(\invoicing\Line::getSelection() + ['invoicing' => ['id', 'seller' => ['id', 'siren']]])
			->whereId($lineId)
			->get();

	}

	/** @return array<int, float> la part de chaque bien, par id de ligne */
	private function getShares(int $lineFee): array {

		$shares = [];

		foreach(\invoicing\LineShare::model()->select(['lineAsset', 'amount'])->whereLine($lineFee)->getCollection() as $eLineShare) {
			$shares[$eLineShare['lineAsset']['id']] = $eLineShare['amount'];
		}

		ksort($shares);

		return $shares;

	}

	private function createSet(): array {

		$siren = $this->getSiren();

		foreach(['Étagère Atlas', 'Étagère Spaceo', 'Meuble sous évier'] as $name) {
			$this->createItem($siren, $name, NULL, NULL, decided: \company\NatureLib::MOBILIER);
		}

		$eInvoicing = $this->createInvoicingReceived($siren, [
			['Étagère Atlas', 189.0],
			['Étagère Spaceo', 219.0],
			['Meuble sous évier', 149.0],
		]);

		$cItemMissing = $this->getMissingRows($eInvoicing);

		$this->assertEquals(1, count(array_unique($cItemMissing->makeArray(fn($eItemMissing) => $eItemMissing['proposal']['set']))), 'contrôle du contrôle : les trois lignes forment un groupe');

		return [$eInvoicing, $cItemMissing];

	}

	/** Le geste de `doChooseSet`, sur le mois courant où le décor pose ses factures. */
	private function chooseSet(array $lines, string $accountNumber): \Collection {

		return PurchaseLib::chooseSet($this->getStructureLoaded(), date('Y-m-01', strtotime(\Clock::date())), date('Y-m-t', strtotime(\Clock::date())), $lines, $accountNumber);

	}

	/** Le geste de `doLeaveSet`, sur le même mois. */
	private function leaveSet(array $lines): \Collection {

		return PurchaseLib::leaveSet($this->getStructureLoaded(), date('Y-m-01', strtotime(\Clock::date())), date('Y-m-t', strtotime(\Clock::date())), $lines);

	}

	private function hasSetChanged(array $lines, string $accountNumber): bool {

		$fw = new \FailWatch();

		try {
			$this->chooseSet($lines, $accountNumber);
		} catch(\FailAction) {
		}

		// Le nom se range sans son package
		return $fw->has('Purchase::setChanged');

	}

	private function getLine(\invoicing\Line $eLine): \invoicing\Line {

		return \invoicing\Line::model()
			->select(['id', 'accountNumber', 'dictionaryNature'])
			->whereId($eLine['id'])
			->get();

	}

	private function getNatureAccount(string $nature): \company\NatureAccount {

		return \company\NatureAccount::model()
			->select(['accountNumber'])
			->whereStructure($this->eStructure)
			->whereNature($nature)
			->get();

	}

	/** Le geste de `doDecide`, que la page réserve à l'équipe : l'auteur posé par `setUp()` ne sert qu'à `createdBy`. */
	private function decide(\company\DictionaryItem $eDictionaryItem, string $nature): void {

		$eDictionaryItem = \company\DictionaryItem::model()
			->select(\company\DictionaryItem::getSelection())
			->whereId($eDictionaryItem)
			->get();

		$fw = new \FailWatch();

		$eDictionaryItem->build(['natureDecided'], ['natureDecided' => $nature]);

		$this->assertTrue($fw->ok(), 'la nature '.$nature.' se tranche, lu : '.json_encode($fw->get()));

		\company\DictionaryItemLib::decide($eDictionaryItem);

	}

	private function getHistory(\company\DictionaryItem $eDictionaryItem): \Collection {

		return \company\DictionaryItemHistory::model()
			->select(['action', 'natureOrigin', 'natureBefore', 'natureAfter', 'accountNumberProposed', 'accountNumber'])
			->whereItem($eDictionaryItem)
			->whereStructure($this->eStructure)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

}
?>
