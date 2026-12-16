<?php
namespace journal;

/**
 * Ce qu'un rattachement à une immobilisation interdit de faire à l'écriture.
 *
 * Toute écriture liée à une fiche devenait immuable : plus de bouton « modifier », plus de bouton
 * « supprimer », et deleteByHash() refusait le groupe entier. Or amortize() et dispose() rattachent
 * leurs propres écritures, si bien qu'une dotation figeait son groupe sans qu'aucune valeur ne soit
 * en jeu.
 *
 * Deux verrous, de portée différente. Modifier n'est refusé qu'à un lien ADD : AssetLib::attach() a
 * augmenté la valeur brute de la fiche du montant de l'écriture. Supprimer est refusé aussi à un lien
 * MATCH, qui justifie l'acquisition : la fiche resterait sans l'écriture qui porte son prix de revient
 * (brief immo-depuis-ligne, I6). Le refus porte sur le groupe entier, quelle que soit la ligne liée, et
 * nomme les fiches. Une dotation, une écriture de sortie ou un règlement de cession restent supprimables.
 *
 * Conséquence à ne pas manquer : tant que rien de lié ne se supprimait, personne n'avait à effacer
 * les lignes de rattachement. deleteByHash() les emporte donc, sans quoi un groupe de dotation supprimé
 * laisserait des liens pointant sur des écritures disparues.
 *
 * Lancement : dev/test package=journal file=AssetLock
 */
class AssetLockTest extends \account\AccountingTest {

	private function eFinancialYear(): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

	}

	private function createAsset(): \asset\Asset {

		$eFinancialYear = $this->eFinancialYear();
		$startDate = $eFinancialYear['startDate'];

		$e = new \asset\Asset([
			'accountNumber' => '215',
			'accountLabel' => '21540000',
			'value' => 4000.0,
			'residualValue' => 0.0,
			'description' => 'TEST verrou '.uniqid(),
			'economicMode' => \asset\Asset::LINEAR,
			'economicDuration' => 48,
			'fiscalMode' => \asset\Asset::LINEAR,
			'fiscalDuration' => 48,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => FALSE,
			'acquisitionVat' => TRUE,
			'acquisitionDate' => $startDate,
			'startDate' => $startDate,
			'endDate' => date('Y-m-d', strtotime($startDate.' + 48 month - 1 day')),
			'status' => \asset\Asset::ONGOING,
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		\asset\Asset::model()->insert($e);

		return $e;

	}

	/** Une écriture seule dans son groupe, rattachée à la fiche sous le mode demandé. */
	private function createLinked(\asset\Asset $eAsset, string $mode, string $accountLabel = '21540000'): Operation {

		$eFinancialYear = $this->eFinancialYear();

		return OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'date' => $eFinancialYear['startDate'],
			'accountNumber' => mb_substr($accountLabel, 0, 3),
			'accountLabel' => $accountLabel,
			'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'description' => 'TEST verrou '.$mode,
			'type' => Operation::DEBIT,
			'amount' => 1000.0,
		], eAsset: $eAsset, assetMode: $mode);

	}

	private function reload(Operation $eOperation): Operation {

		return OperationLib::getByIdWithElements($eOperation['id']);

	}

	private function countLinks(\asset\Asset $eAsset): int {

		return OperationAsset::model()->whereAsset($eAsset)->count();

	}

	/** Une dépense complémentaire a fait la valeur brute : l'écriture reste intouchable. */
	public function testAddLocksTheOperation(): void {

		$eAsset = $this->createAsset();
		$eOperation = $this->reload($this->createLinked($eAsset, OperationAsset::ADD));

		$this->assertEquals(TRUE, $eOperation->isLinkedToAssetValue(), 'un lien ADD porte de la valeur');
		$this->assertEquals(FALSE, $eOperation->acceptDelete(), 'une écriture qui a fait la valeur brute ne se supprime pas');

	}

	/** Le cas qui bloquait tout le monde : une dotation ne porte aucune valeur brute. */
	public function testAmortizationDoesNotLockTheOperation(): void {

		$eAsset = $this->createAsset();
		$eOperation = $this->reload($this->createLinked($eAsset, OperationAsset::AMORTIZATION));

		$this->assertEquals(FALSE, $eOperation->isLinkedToAssetValue(), 'un lien de dotation ne porte pas de valeur');
		$this->assertEquals(TRUE, $eOperation->acceptDelete(), 'une dotation rattachée reste supprimable');

	}

	/** Ni une écriture de sortie. */
	public function testDisposalDoesNotLockTheOperation(): void {

		$eAsset = $this->createAsset();
		$eOperation = $this->reload($this->createLinked($eAsset, OperationAsset::DISPOSAL));

		$this->assertEquals(TRUE, $eOperation->acceptDelete(), 'une écriture de sortie rattachée reste supprimable');

	}

	/** Une justification se modifie, elle n'a rien ajouté à la fiche, mais ne se supprime pas : elle porte son acquisition. */
	public function testMatchKeepsUpdateButRefusesDeletion(): void {

		$eAsset = $this->createAsset();
		$eOperation = $this->reload($this->createLinked($eAsset, OperationAsset::MATCH));

		$this->assertEquals(TRUE, $eOperation->isNotLinkedToAssetValue(), 'une justification rattachée reste modifiable');
		$this->assertEquals(TRUE, $eOperation->isLinkedToAssetAcquisition(), 'elle porte l\'acquisition de la fiche');
		$this->assertEquals(FALSE, $eOperation->acceptDelete(), 'une justification rattachée ne se supprime pas');

	}

	/** L'écriture liée reste bien reconnue comme liée : le prédicat brut ne change pas de sens. */
	public function testRawLinkPredicateIsUnchanged(): void {

		$eAsset = $this->createAsset();
		$eOperation = $this->reload($this->createLinked($eAsset, OperationAsset::AMORTIZATION));

		$this->assertEquals(TRUE, $eOperation->isLinkedToAsset(), 'une dotation rattachée reste une écriture liée');

	}

	/** Supprimer le groupe emporte le lien : sans ça, il pointerait sur une écriture disparue. */
	public function testDeletingAnOperationRemovesItsLink(): void {

		$eAsset = $this->createAsset();
		$eOperation = $this->createLinked($eAsset, OperationAsset::AMORTIZATION);

		$this->assertEquals(1, $this->countLinks($eAsset), 'le lien existe avant la suppression');

		OperationLib::deleteByHash($eOperation['hash']);

		$this->assertEquals(FALSE, OperationLib::getById($eOperation['id'])->exists(), 'l\'écriture est supprimée');
		$this->assertEquals(0, $this->countLinks($eAsset), 'le lien est parti avec elle');

	}

	/** Le champ du formulaire de saisie pose le lien sans passer par la page de l'écriture. */
	public function testWriteFieldCreatesTheLink(): void {

		$eAsset = $this->createAsset();
		$eFinancialYear = $this->eFinancialYear();

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

		$cOperation = OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $eFinancialYear['id'],
			'date' => [0 => $eFinancialYear['startDate']],
			'accountNumber' => [0 => '215'],
			'accountLabel' => [0 => '21540000'],
			'description' => [0 => 'TEST champ de saisie'],
			'type' => [0 => Operation::DEBIT],
			'amount' => [0 => 4000.0],
			'asset' => [0 => $eAsset['id']],
		], 'create');

		$this->assertEquals(1, $cOperation->count(), 'l\'écriture est créée');
		$this->assertEquals(1, $this->countLinks($eAsset), 'le lien est posé');

		$eOperationAsset = OperationAsset::model()
			->select(OperationAsset::getSelection())
			->whereAsset($eAsset)
			->get();

		$this->assertEquals(OperationAsset::MATCH, $eOperationAsset['mode'], 'une acquisition justifie, elle n\'ajoute pas');
		$this->assertEquals(4000.0, $eOperationAsset['amount'], 'le lien porte le montant de l\'écriture');

	}

	/** Sur un compte de produit de cession, le même champ pose un lien de sortie. */
	public function testWriteFieldOnDisposalAccountUsesDisposalMode(): void {

		$eAsset = $this->createAsset();
		$eFinancialYear = $this->eFinancialYear();

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

		OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $eFinancialYear['id'],
			'date' => [0 => $eFinancialYear['startDate']],
			'accountNumber' => [0 => '757'],
			'accountLabel' => [0 => '75700000'],
			'description' => [0 => 'TEST produit de cession'],
			'type' => [0 => Operation::CREDIT],
			'amount' => [0 => 1500.0],
			'asset' => [0 => $eAsset['id']],
		], 'create');

		$eOperationAsset = OperationAsset::model()
			->select(OperationAsset::getSelection())
			->whereAsset($eAsset)
			->get();

		$this->assertEquals(OperationAsset::DISPOSAL, $eOperationAsset['mode'], 'un produit de cession pose un lien de sortie');

	}

	/**
	 * Une vente qui solde deux biens : deux lignes dans le même groupe, deux rattachements.
	 *
	 * Le hash groupe les écritures d'une même opération bancaire, il ne porte aucun rattachement :
	 * celui-ci vit sur l'écriture. Deux lignes partagent donc leur hash et désignent chacune sa fiche,
	 * sans qu'il faille les séparer en deux jeux.
	 */
	public function testTwoLinesInOneGroupLinkTwoAssets(): void {

		$eFirst = $this->createAsset();
		$eSecond = $this->createAsset();
		$eFinancialYear = $this->eFinancialYear();

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

		$cOperation = OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $eFinancialYear['id'],
			'date' => [0 => $eFinancialYear['startDate'], 1 => $eFinancialYear['startDate']],
			'accountNumber' => [0 => '757', 1 => '757'],
			'accountLabel' => [0 => '75700000', 1 => '75700000'],
			'description' => [0 => 'TEST vente groupée A', 1 => 'TEST vente groupée B'],
			'type' => [0 => Operation::CREDIT, 1 => Operation::CREDIT],
			'amount' => [0 => 1200.0, 1 => 800.0],
			'asset' => [0 => $eFirst['id'], 1 => $eSecond['id']],
		], 'create');

		$this->assertEquals(2, $cOperation->count(), 'deux écritures');
		$this->assertEquals(1, count(array_unique($cOperation->getColumn('hash'))), 'et un seul hash pour les deux');

		$this->assertEquals(1, $this->countLinks($eFirst), 'la première fiche a son rattachement');
		$this->assertEquals(1, $this->countLinks($eSecond), 'la seconde aussi');

		$eLinkFirst = OperationAsset::model()->select(OperationAsset::getSelection())->whereAsset($eFirst)->get();
		$eLinkSecond = OperationAsset::model()->select(OperationAsset::getSelection())->whereAsset($eSecond)->get();

		$this->assertEquals(1200.0, $eLinkFirst['amount'], 'chaque lien porte le montant de sa ligne');
		$this->assertEquals(800.0, $eLinkSecond['amount'], 'et non celui du groupe');
		$this->assertDiffer($eLinkFirst['operation']['id'], $eLinkSecond['operation']['id'], 'les deux liens pointent sur deux écritures distinctes');

	}

	/** Sans fiche désignée, rien n'est rattaché : le champ reste facultatif. */
	public function testWriteFieldIsOptional(): void {

		$eAsset = $this->createAsset();
		$eFinancialYear = $this->eFinancialYear();

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

		OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $eFinancialYear['id'],
			'date' => [0 => $eFinancialYear['startDate']],
			'accountNumber' => [0 => '215'],
			'accountLabel' => [0 => '21540000'],
			'description' => [0 => 'TEST sans fiche'],
			'type' => [0 => Operation::DEBIT],
			'amount' => [0 => 4000.0],
		], 'create');

		$this->assertEquals(0, $this->countLinks($eAsset), 'aucun lien sans fiche désignée');

	}

	/** Le bien désigné sur un produit de cession et encore au bilan appelle la cession. */
	public function testPendingDisposalIsProposed(): void {

		$eAsset = $this->createAsset();
		$eOperation = $this->createLinked($eAsset, OperationAsset::DISPOSAL);

		$eOperationAsset = \asset\AssetLib::getPendingDisposal(new \Collection([$eOperation]));

		$this->assertEquals($eAsset['id'], $eOperationAsset['asset']['id'], 'la fiche encore au bilan est proposée à la cession');
		$this->assertEquals($eOperation['id'], $eOperationAsset['operation']['id'], 'et l\'écriture qui la désigne voyage avec elle');

	}

	/**
	 * Le produit se retrouve depuis la fiche seule.
	 *
	 * C'était d'abord l'URL qui portait l'identifiant de l'écriture : ouvrir la cession depuis le
	 * registre, des semaines après la vente, redemandait alors de tout ressaisir.
	 */
	public function testDisposalProductIsFoundFromTheAssetAlone(): void {

		$eAsset = $this->createAsset();
		$eOther = $this->createAsset();

		$eOperation = $this->createLinked($eAsset, OperationAsset::DISPOSAL, '75700000');

		$cProduct = \asset\AssetLib::getDisposalProducts($eAsset);

		$this->assertEquals(1, $cProduct->count(), 'le produit rattaché est retrouvé sans rien d\'autre que la fiche');
		$this->assertEquals($eOperation['id'], $cProduct->first()['id'], 'et c\'est bien la bonne écriture');
		$this->assertEquals(TRUE, \asset\AssetLib::getDisposalProducts($eOther)->empty(), 'une autre fiche ne le voit pas');

	}

	/** Une vente réglée en deux fois : les deux écritures comptent, et leur somme est le prix. */
	public function testSeveralProductsAreAllReturned(): void {

		$eAsset = $this->createAsset();

		$this->createLinked($eAsset, OperationAsset::DISPOSAL, '75700000');
		$this->createLinked($eAsset, OperationAsset::DISPOSAL, '75700000');

		$cProduct = \asset\AssetLib::getDisposalProducts($eAsset);

		$this->assertEquals(2, $cProduct->count(), 'les deux écritures de produit remontent');
		$this->assertEquals(2000.0, $cProduct->sum(fn($e) => $e['amount']), 'leur somme fait le prix de vente');
		$this->assertEquals(TRUE, $cProduct->first()->offsetExists('date'), 'la date est dans la sélection, le panneau la reprend');

	}

	/**
	 * La sortie du bilan que dispose() écrit porte le même mode : c'est la classe du compte qui
	 * distingue le produit de la sortie, et non le mode seul.
	 */
	public function testExitEntriesAreNotMistakenForProducts(): void {

		$eAsset = $this->createAsset();

		$this->createLinked($eAsset, OperationAsset::DISPOSAL, '65700000');
		$this->createLinked($eAsset, OperationAsset::DISPOSAL, '28154000');
		$this->createLinked($eAsset, OperationAsset::DISPOSAL, '21540000');

		$this->assertEquals(TRUE, \asset\AssetLib::getDisposalProducts($eAsset)->empty(), 'ni la valeur nette comptable, ni les amortissements sortis, ni la valeur brute');

	}

	/** Un rattachement qui n'est pas une sortie ne se fait pas passer pour un produit de cession. */
	public function testMatchIsNotADisposalProduct(): void {

		$eAsset = $this->createAsset();
		$this->createLinked($eAsset, OperationAsset::MATCH, '75700000');

		$this->assertEquals(TRUE, \asset\AssetLib::getDisposalProducts($eAsset)->empty(), 'une justification n\'est pas un produit de cession');

	}

	/** Une fiche déjà sortie n'a rien à enchaîner. */
	public function testDisposedAssetIsNotProposedAgain(): void {

		$eAsset = $this->createAsset();
		\asset\Asset::model()->update($eAsset, ['status' => \asset\Asset::SOLD]);

		$eOperation = $this->createLinked($eAsset, OperationAsset::DISPOSAL);

		$this->assertEquals(TRUE, \asset\AssetLib::getPendingDisposal(new \Collection([$eOperation]))->empty(), 'une fiche sortie ne relance pas la cession');

	}

	/** Une vente qui solde deux biens mène sur le premier encore au bilan. */
	public function testSeveralDisposalsChainOnTheFirst(): void {

		$eFirst = $this->createAsset();
		$eSecond = $this->createAsset();

		$eOperationFirst = $this->createLinked($eFirst, OperationAsset::DISPOSAL, '75700000');
		$eOperationSecond = $this->createLinked($eSecond, OperationAsset::DISPOSAL, '75700000');

		$cOperation = new \Collection([$eOperationFirst, $eOperationSecond]);

		$this->assertEquals($eFirst['id'], \asset\AssetLib::getPendingDisposal($cOperation)['asset']['id'], 'le premier bien est proposé');

	}

	/** Le premier déjà sorti, c'est le suivant qui prend la main. */
	public function testChainingSkipsAssetsAlreadyDisposed(): void {

		$eFirst = $this->createAsset();
		$eSecond = $this->createAsset();

		\asset\Asset::model()->update($eFirst, ['status' => \asset\Asset::SOLD]);

		$eOperationFirst = $this->createLinked($eFirst, OperationAsset::DISPOSAL, '75700000');
		$eOperationSecond = $this->createLinked($eSecond, OperationAsset::DISPOSAL, '75700000');

		$cOperation = new \Collection([$eOperationFirst, $eOperationSecond]);

		$this->assertEquals($eSecond['id'], \asset\AssetLib::getPendingDisposal($cOperation)['asset']['id'], 'le bien déjà sorti est passé');

	}

	/**
	 * Et les autres biens du même groupe sont nommés, pour que celui qui traite le premier sache
	 * qu'il en reste.
	 */
	public function testOtherPendingDisposalsAreListed(): void {

		$eFirst = $this->createAsset();
		$eSecond = $this->createAsset();
		$eThird = $this->createAsset();
		$eFinancialYear = $this->eFinancialYear();

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

		$cOperation = OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $eFinancialYear['id'],
			'date' => [0 => $eFinancialYear['startDate'], 1 => $eFinancialYear['startDate'], 2 => $eFinancialYear['startDate']],
			'accountNumber' => [0 => '757', 1 => '757', 2 => '757'],
			'accountLabel' => [0 => '75700000', 1 => '75700000', 2 => '75700000'],
			'description' => [0 => 'TEST A', 1 => 'TEST B', 2 => 'TEST C'],
			'type' => [0 => Operation::CREDIT, 1 => Operation::CREDIT, 2 => Operation::CREDIT],
			'amount' => [0 => 100.0, 1 => 200.0, 2 => 300.0],
			'asset' => [0 => $eFirst['id'], 1 => $eSecond['id'], 2 => $eThird['id']],
		], 'create');

		$hashes = array_unique($cOperation->getColumn('hash'));

		$cOther = \asset\AssetLib::getOtherPendingDisposals($eFirst, $hashes);

		// getColumnCollection() n'indexe pas par id : on compare les identifiants, pas les clés.
		$ids = $cOther->getIds();

		$this->assertEquals(2, $cOther->count(), 'les deux autres biens du groupe sont nommés');
		$this->assertEquals(TRUE, in_array($eSecond['id'], $ids), 'le deuxième');
		$this->assertEquals(TRUE, in_array($eThird['id'], $ids), 'le troisième');
		$this->assertEquals(FALSE, in_array($eFirst['id'], $ids), 'et pas celui qu'."'".'on est en train de traiter');

		// Un bien d'un autre groupe n'a rien à faire dans cette liste.
		$eOutside = $this->createAsset();
		$this->createLinked($eOutside, OperationAsset::DISPOSAL, '75700000');

		$this->assertEquals(2, \asset\AssetLib::getOtherPendingDisposals($eFirst, $hashes)->count(), 'un bien vendu par une autre écriture reste dehors');

	}

	/** Un rattachement qui n'est pas une sortie ne déclenche rien. */
	public function testMatchDoesNotProposeDisposal(): void {

		$eAsset = $this->createAsset();
		$eOperation = $this->createLinked($eAsset, OperationAsset::MATCH);

		$this->assertEquals(TRUE, \asset\AssetLib::getPendingDisposal(new \Collection([$eOperation]))->empty(), 'une justification n\'enchaîne pas sur une cession');

	}

	/**
	 * Le champ se rend vraiment, et se tait vraiment.
	 *
	 * acceptAssetSelection() dit ce que le champ devrait faire ; ceci vérifie ce qu'il fait. Les deux
	 * peuvent diverger : le rendu passe par un autocomplete et une URL de requête, et l'un comme
	 * l'autre peut échouer sans que le prédicat bouge.
	 */
	public function testAssetFieldIsRendered(): void {

		// Un formulaire neuf par rendu : FormUi garde la trace des champs déjà produits, et deux rendus
		// de la même propriété sur le même formulaire ne donnent pas deux fois le même markup. Dans le
		// produit chaque ligne porte son propre suffixe, le cas ne se présente pas.
		$render = function(?string $accountLabel) {

			$form = new \util\FormUi();
			$form->open('journal-operation-create');

			return OperationWriteUi::getAssetField($form, new Operation(['accountLabel' => $accountLabel]), $this->eFinancialYear(), '[0]', 0);

		};

		// Une structure sans bien à qui imputer un frais : le compte de charge n'appelle alors aucun champ
		$this->assertEquals(FALSE, \asset\ExpenseLib::hasAssets(), 'contrôle du décor : aucun bien ne peut recevoir un frais');

		$asset = $render('21540000');
		$grant = $render('13100000');
		$disposal = $render('75700000');
		$charge = $render('60673000');
		$blank = $render(NULL);

		$this->assertEquals(TRUE, str_contains($asset, 'data-autocomplete-field="asset[0]"'), 'le champ porte le nom indexé attendu par prepareOperations');
		$this->assertEquals(TRUE, str_contains($asset, '/asset/:query'), 'le champ interroge la route des immobilisations');
		$this->assertEquals(TRUE, str_contains($asset, 'action=write'), 'il demande le jeu de candidates du formulaire de saisie');
		$this->assertDiffer($asset, $grant, 'sur une subvention, le texte d\'aide suit le compte');
		$this->assertDiffer($asset, $disposal, 'un produit de cession a le sien');
		$this->assertEquals(TRUE, str_contains($disposal, 'data-autocomplete-field="asset[0]"'), 'un produit de cession porte le champ aussi');
		$this->assertEquals('', $charge, 'un compte de charge ne rend rien du tout');
		$this->assertEquals('', $blank, 'une ligne sans compte non plus');

		// Le champ est réémis par une route qui recopie l'identifiant du formulaire dans les attributs
		// du markup : un identifiant absent de la liste blanche produirait un champ rattaché au mauvais
		// formulaire, dont l'autocomplétion ne partirait jamais.
		$allocate = new \util\FormUi();
		$allocate->open('bank-cashflow-allocate');

		$fromBank = OperationWriteUi::getAssetField($allocate, new Operation(['accountLabel' => '75700000']), $this->eFinancialYear(), '[0]', 0);

		$this->assertEquals(TRUE, str_contains($fromBank, 'data-asset="bank-cashflow-allocate"'), 'le panneau bancaire porte son propre identifiant de formulaire');

	}

	/**
	 * La vente ne se préremplit que sous l'opération bancaire.
	 *
	 * Le préremplissage pose la TVA d'un encaissement (44571 au taux de la fiche). Au livre-journal, une
	 * structure aux encaissements peut constater la vente à la livraison, au 44588 : le choix de la fiche y
	 * reste un rattachement, et la TVA demeure celle que l'utilisateur saisit.
	 */
	public function testSalePrefillIsBoundToTheBankOperation(): void {

		$render = function(string $formId) {

			$form = new \util\FormUi();
			$form->open($formId);

			return OperationWriteUi::getAssetField($form, new Operation(['accountLabel' => '75700000']), $this->eFinancialYear(), '[0]', 0);

		};

		$fromBank = $render('bank-cashflow-allocate');
		$fromJournal = $render('journal-operation-create');

		$this->assertEquals(TRUE, str_contains($fromBank, 'data-sale="1"'), 'sous l\'opération bancaire, le choix de la fiche préremplit la vente');
		$this->assertEquals(TRUE, str_contains($fromBank, 'sale=1'), 'et la requête demande la TVA de la fiche');
		$this->assertEquals(FALSE, str_contains($fromJournal, 'data-sale'), 'au livre-journal, le choix ne touche pas à la TVA');
		$this->assertEquals(FALSE, str_contains($fromJournal, 'sale=1'), 'et la requête ne la demande pas');
		$this->assertEquals(TRUE, str_contains($fromJournal, 'accountLabel=75700000'), 'la liste reste celle des biens cessibles');

	}

	/** Le compte décide de la présence du champ, et les comptes de charge en sont écartés. */
	public function testAccountDecidesTheField(): void {

		$this->assertEquals(TRUE, new Operation(['accountLabel' => '21540000'])->acceptAssetSelection($this->eFinancialYear()), 'une immobilisation appelle le champ');
		$this->assertEquals(TRUE, new Operation(['accountLabel' => '13100000'])->acceptAssetSelection($this->eFinancialYear()), 'une subvention aussi');
		$this->assertEquals(TRUE, new Operation(['accountLabel' => '75700000'])->acceptAssetSelection($this->eFinancialYear()), 'un produit de cession aussi');
		$this->assertEquals(FALSE, new Operation(['accountLabel' => '60673000'])->acceptAssetSelection($this->eFinancialYear()), 'un compte de charge non');
		$this->assertEquals(FALSE, new Operation(['accountLabel' => '28151000'])->acceptAssetSelection($this->eFinancialYear()), 'un compte d\'amortissement non plus');

	}

	/**
	 * Corriger le libellé d'une écriture rattachée garde le rattachement.
	 *
	 * C'est la contrepartie du relâchement du verrou. Tant qu'une écriture liée était intouchable, la
	 * question ne se posait pas ; depuis qu'une dotation ou une justification se modifie, le lien
	 * disparaîtrait à la première correction de libellé.
	 *
	 * Le mécanisme a changé sans que l'intention bouge : la correction ne touchant à rien de ce qui
	 * décide de la forme du groupe, elle s'écrit sur l'écriture en place (acceptUpdateInPlace()). Le
	 * lien n'a donc plus à être repris par rang de formulaire, il n'a jamais été détruit. La reprise
	 * reste couverte par testUpdatingAmountRebuildsAndKeepsItsLink(), qui emprunte l'autre chemin.
	 */
	public function testUpdatingAnOperationKeepsItsLink(): void {

		$eAsset = $this->createAsset();
		$eOperation = $this->createLinked($eAsset, OperationAsset::MATCH);
		$eFinancialYear = $this->eFinancialYear();

		$input = [
			'hash' => $eOperation['hash'],
			'financialYear' => $eFinancialYear['id'],
			'id' => [0 => $eOperation['id']],
			'date' => [0 => $eOperation['date']],
			'accountNumber' => [0 => '215'],
			'accountLabel' => [0 => '21540000'],
			'description' => [0 => 'TEST verrou libellé corrigé'],
			'type' => [0 => Operation::DEBIT],
			'amount' => [0 => 1000.0],
		];

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

		$cOperation = OperationLib::prepareOperations(\structure\Structure::getConnected(), $input, 'update');

		$this->assertEquals(1, $cOperation->count(), 'le groupe garde sa seule écriture');
		$this->assertEquals(TRUE, OperationLib::getById($eOperation['id'])->exists(), 'l\'écriture n\'est plus détruite');
		$this->assertEquals('TEST verrou libellé corrigé', OperationLib::getById($eOperation['id'])['description'], 'le libellé est corrigé');
		$this->assertEquals(1, $this->countLinks($eAsset), 'le rattachement est intact');

		$eOperationAsset = OperationAsset::model()
			->select(OperationAsset::getSelection())
			->whereAsset($eAsset)
			->get();

		$this->assertEquals($eOperation['id'], $eOperationAsset['operation']['id'], 'le lien pointe toujours sur la même écriture');
		$this->assertEquals(OperationAsset::MATCH, $eOperationAsset['mode'], 'le mode est conservé');

	}

	/**
	 * L'autre chemin, celui que la reprise par rang de formulaire sert encore.
	 *
	 * Un POST sans identifiants reconstruit le groupe, et le rattachement n'y survit pas.
	 *
	 * Ce n'est pas une régression mais une limite ancienne, que ce test fixe pour qu'elle cesse d'être
	 * une surprise : la reprise s'apparie par les identifiants postés (getByOperationIndexes), donc un
	 * appelant qui n'en poste aucun ne reprend rien. Elle vaut depuis toujours, y compris quand toute
	 * modification passait par la reconstruction.
	 *
	 * ⚠️ Depuis que le chemin en place absorbe l'ajout comme le retrait de ligne, c'est le seul cas de
	 * reconstruction encore atteignable depuis le formulaire, avec les groupes partagés entre plusieurs
	 * opérations bancaires — 5 sur le parc au 2026-08-23. OperationAssetLib::restore() et
	 * getByOperationIndexes() n'ont donc quasiment plus d'emploi.
	 */
	public function testRebuildingWithoutIdsLosesItsLink(): void {

		$eAsset = $this->createAsset();
		$eOperation = $this->createLinked($eAsset, OperationAsset::MATCH);
		$eFinancialYear = $this->eFinancialYear();

		$input = [
			'hash' => $eOperation['hash'],
			'financialYear' => $eFinancialYear['id'],
			// Aucun identifiant posté : rien ne s'apparie, tout est reconstruit.
			'id' => [],
			'date' => [0 => $eOperation['date']],
			'accountNumber' => [0 => '215'],
			'accountLabel' => [0 => '21540000'],
			'description' => [0 => 'TEST verrou reconstruction'],
			'type' => [0 => Operation::DEBIT],
			'amount' => [0 => 1000.0],
		];

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

		$cOperation = OperationLib::prepareOperations(\structure\Structure::getConnected(), $input, 'update');

		$this->assertEquals(1, $cOperation->count(), 'l\'écriture est recréée');
		$this->assertEquals(FALSE, OperationLib::getById($eOperation['id'])->exists(), 'l\'ancienne a disparu');
		$this->assertEquals(0, $this->countLinks($eAsset), 'et le rattachement n\'a pas été repris, faute d\'identifiant pour l\'apparier');

	}

	/** Le témoin de la suppression : un lien qui porte la valeur brute fait toujours échouer le groupe, et le refus nomme la fiche. */
	public function testDeletingAnAddLinkedOperationIsStillRefused(): void {

		$eAsset = $this->createAsset();
		$eOperation = $this->createLinked($eAsset, OperationAsset::ADD);

		$this->assertEquals(
			['journal\\Operation::deleteLinkedToAsset', ['assets' => [$eAsset['description']], 'acceptUnattach' => TRUE]],
			$this->getDeleteRefusal(fn() => OperationLib::deleteByHash($eOperation['hash'])),
			'la suppression du groupe est refusée, au nom de la fiche'
		);
		$this->assertEquals(1, $this->countLinks($eAsset), 'le lien est intact');
		$this->assertEquals(TRUE, OperationLib::getById($eOperation['id'])->exists(), 'l\'écriture est intacte');

	}

	/**
	 * Le groupe d'un achat : le 2154 justifie la fiche, la ligne du fournisseur ne porte rien. Retirer le
	 * groupe depuis la ligne du fournisseur, que rien ne retient seule, est refusé aussi.
	 */
	public function testDeletingAGroupWhoseOtherLineIsMatchedIsRefused(): void {

		$eAsset = $this->createAsset();
		$eOperationAcquisition = $this->createLinked($eAsset, OperationAsset::MATCH);
		$eOperationSupplier = $this->createInGroup($eOperationAcquisition, '40100000', Operation::CREDIT);

		$this->assertEquals(TRUE, $this->reload($eOperationSupplier)->acceptDelete(), 'contrôle du décor : la ligne du fournisseur ne porte aucun lien');

		$this->assertEquals(
			['journal\\Operation::deleteLinkedToAsset', ['assets' => [$eAsset['description']], 'acceptUnattach' => TRUE]],
			$this->getDeleteRefusal(fn() => OperationLib::delete($this->reload($eOperationSupplier))),
			'la suppression du groupe est refusée, au nom de la fiche'
		);
		$this->assertEquals(2, OperationLib::getByHash($eOperationAcquisition['hash'])->count(), 'les deux écritures sont intactes');
		$this->assertEquals(1, $this->countLinks($eAsset), 'le lien est intact');

	}

	/** Deux fiches retiennent le groupe : le refus les nomme toutes les deux. */
	public function testDeletingAGroupNamesEveryAsset(): void {

		$eAssetFirst = $this->createAsset();
		$eAssetSecond = $this->createAsset();
		$eOperationFirst = $this->createLinked($eAssetFirst, OperationAsset::MATCH);
		$this->createInGroup($eOperationFirst, '21540000', Operation::DEBIT, $eAssetSecond, OperationAsset::ADD);

		$this->assertEquals(
			['journal\\Operation::deleteLinkedToAsset', ['assets' => [$eAssetFirst['description'], $eAssetSecond['description']], 'acceptUnattach' => TRUE]],
			$this->getDeleteRefusal(fn() => OperationLib::deleteByHash($eOperationFirst['hash'])),
			'le refus nomme chaque fiche'
		);

	}

	/** « Supprimer les écritures » d'une opération bancaire suit la même règle, et n'écrit rien avant de refuser. */
	public function testDeletingFromACashflowIsRefused(): void {

		$eAsset = $this->createAsset();
		$eOperation = $this->createLinked($eAsset, OperationAsset::MATCH);

		$eBankAccount = \bank\BankFixtureTest::createBankAccount();

		$eCashflow = new \bank\Cashflow([
			'date' => $eOperation['date'],
			'type' => \bank\Cashflow::DEBIT,
			'amount' => -1000.0,
			'memo' => 'TEST verrou mouvement',
			'account' => $eBankAccount,
			'import' => \bank\BankFixtureTest::createImport($eBankAccount),
			'status' => \bank\Cashflow::ALLOCATED,
		]);

		\bank\CashflowLib::create($eCashflow);

		OperationCashflowLib::create(new OperationCashflow([
			'operation' => $eOperation,
			'cashflow' => $eCashflow,
			'hash' => $eOperation['hash'],
		]));

		$this->assertEquals(
			['journal\\Operation::deleteLinkedToAsset', ['assets' => [$eAsset['description']], 'acceptUnattach' => TRUE]],
			$this->getDeleteRefusal(fn() => OperationLib::unlinkCashflow(\bank\CashflowLib::getById($eCashflow['id']), 'delete')),
			'la suppression depuis l\'opération bancaire est refusée, au nom de la fiche'
		);
		$this->assertEquals(1, OperationCashflow::model()->whereCashflow($eCashflow)->count(), 'le lien à l\'opération bancaire est intact');
		$this->assertEquals(TRUE, OperationLib::getById($eOperation['id'])->exists(), 'l\'écriture est intacte');
		$this->assertEquals(1, $this->countLinks($eAsset), 'le lien à la fiche est intact');

	}

	/** Une écriture de plus dans le groupe d'une autre, liée à une fiche si on le demande. */
	private function createInGroup(Operation $eOperationGroup, string $accountLabel, string $type, \asset\Asset $eAsset = new \asset\Asset(), ?string $assetMode = NULL): Operation {

		return OperationLib::createFromValues([
			'financialYear' => $eOperationGroup['financialYear']['id'],
			'date' => $eOperationGroup['date'],
			'accountNumber' => mb_substr($accountLabel, 0, 3),
			'accountLabel' => $accountLabel,
			'journalCode' => $eOperationGroup['journalCode']['id'],
			'hash' => $eOperationGroup['hash'],
			'description' => 'TEST verrou groupe',
			'type' => $type,
			'amount' => 1000.0,
		], eAsset: $eAsset, assetMode: $assetMode);

	}

	/**
	 * Une fiche déjà amortie ne se dissocie plus de son écriture (OperationAsset::acceptUnattach()) : le refus ne renvoie
	 * alors à aucun geste, et l'écriture qui porte sa valeur reste au journal.
	 */
	public function testDeletingTheAcquisitionOfAnAmortizedAssetIsRefusedWithoutGesture(): void {

		$eAsset = $this->createAsset();
		$eOperationAcquisition = $this->createLinked($eAsset, OperationAsset::MATCH);
		$eOperationSupplier = $this->createInGroup($eOperationAcquisition, '40100000', Operation::CREDIT);

		$eFinancialYear = $this->eFinancialYear();

		// Sans DepreciationLib : le test ne veut que la dotation enregistrée qui fige la fiche, pas les écritures de sa passation
		$eAmortization = new \asset\Amortization([
			'asset' => $eAsset,
			'amount' => 250.0,
			'type' => \asset\Amortization::ECONOMIC,
			'date' => $eFinancialYear['endDate'],
			'financialYear' => $eFinancialYear,
		]);
		\asset\Amortization::model()->insert($eAmortization);

		$this->assertEquals(
			['journal\\Operation::deleteLinkedToAsset', ['assets' => [$eAsset['description']], 'acceptUnattach' => FALSE]],
			$this->getDeleteRefusal(fn() => OperationLib::delete($this->reload($eOperationSupplier))),
			'la suppression du groupe est refusée, sans renvoyer à une dissociation que la fiche refuserait'
		);
		$this->assertEquals(2, OperationLib::getByHash($eOperationAcquisition['hash'])->count(), 'les deux écritures sont intactes');
		$this->assertEquals(1, $this->countLinks($eAsset), 'le lien est intact');

	}

	/**
	 * Le refus d'un retrait : le fail levé et ce qu'il porte au message, ou NULL si le retrait est passé.
	 *
	 * Le refus lève avant toute transaction, donc rien ne reste ouvert dans celle du test.
	 */
	private function getDeleteRefusal(\Closure $delete): ?array {

		$fw = new \FailWatch();

		try {
			$delete();
		} catch(\FailAction) {
			return [$fw->getLast(), last($fw->get())[2]];
		}

		return NULL;

	}

	/**
	 * Modifie un groupe d'écritures comme le fait le formulaire : il détruit le groupe et le recrée,
	 * le rang de la ligne étant le seul repère commun entre l'ancienne écriture et sa remplaçante.
	 */
	private function updateGroup(Operation $eOperation, string $accountLabel, float $amount, ?string $assetId, bool $withAssetField = TRUE): \Collection {

		$eFinancialYear = $this->eFinancialYear();

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

		return OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $eFinancialYear['id'],
			'hash' => $eOperation['hash'],
			'id' => [0 => $eOperation['id']],
			'date' => [0 => $eFinancialYear['startDate']],
			'accountNumber' => [0 => mb_substr($accountLabel, 0, 3)],
			'accountLabel' => [0 => $accountLabel],
			'description' => [0 => 'TEST modification'],
			'type' => [0 => Operation::CREDIT],
			'amount' => [0 => $amount],
			// Le formulaire ne poste la clé que pour les lignes qui portent le champ.
			...($withAssetField ? ['asset' => [0 => $assetId]] : []),
		], 'update');

	}

	/** Le champ rendu à la modification désigne la fiche, comme à la création. */
	public function testUpdateFieldKeepsTheLink(): void {

		$eAsset = $this->createAsset();
		$eOperation = $this->createLinked($eAsset, OperationAsset::DISPOSAL, '75700000');

		$this->updateGroup($eOperation, '75700000', 1000.0, (string)$eAsset['id']);

		$this->assertEquals(1, $this->countLinks($eAsset), 'le lien survit à la modification');

	}

	/** Changer la fiche dans le champ déplace le rattachement. */
	public function testUpdateFieldMovesTheLink(): void {

		$eAsset = $this->createAsset();
		$eAssetOther = $this->createAsset();
		$eOperation = $this->createLinked($eAsset, OperationAsset::DISPOSAL, '75700000');

		$this->updateGroup($eOperation, '75700000', 1000.0, (string)$eAssetOther['id']);

		$this->assertEquals(0, $this->countLinks($eAsset), 'la fiche d\'origine est détachée');
		$this->assertEquals(1, $this->countLinks($eAssetOther), 'la nouvelle fiche est rattachée');

	}

	/** Vider le champ détache : le montrer rempli sans pouvoir l'effacer serait un piège. */
	public function testUpdateFieldEmptiedRemovesTheLink(): void {

		$eAsset = $this->createAsset();
		$eOperation = $this->createLinked($eAsset, OperationAsset::DISPOSAL, '75700000');

		$this->updateGroup($eOperation, '75700000', 1000.0, NULL);

		$this->assertEquals(0, $this->countLinks($eAsset), 'le lien est retiré');

	}

	/**
	 * Une ligne sans champ garde ses rattachements : son compte n'appelle pas d'immobilisation, et
	 * ses liens sont ceux que le produit a posés lui-même. Corriger un libellé ne doit pas effacer
	 * la dotation que amortize() avait rattachée.
	 */
	public function testUpdateKeepsLinksOnALineWithoutField(): void {

		$eAsset = $this->createAsset();
		$eOperation = $this->createLinked($eAsset, OperationAsset::AMORTIZATION, '68112215');

		$this->updateGroup($eOperation, '68112215', 1000.0, NULL, withAssetField: FALSE);

		$this->assertEquals(1, $this->countLinks($eAsset), 'le lien du produit est repris tel quel');

	}

}
?>
