<?php
namespace asset;

/**
 * Sorties d'immobilisation : règles par motif, validation, persistance et écritures.
 *
 * Le fichier existe parce que la persistance a cassé sans que rien ne le dise : les écritures de
 * sortie étaient créées, mais la fiche restait « en cours ». Un écran qui montre les bonnes écritures
 * ne prouve donc pas que la sortie est enregistrée, d'où les assertions sur l'état relu en base.
 *
 * Les cas qui dépendent de comptes absents du plan comptable agricole (dépréciations en 29x,
 * dérogatoire en 145) se déclarent passés plutôt que d'échouer : la structure de référence n'a pas
 * ces comptes, et le test doit rester utilisable là où ils existent.
 *
 * Lancement : dev/test package=asset file=Disposal
 */
class DisposalTest extends AssetFixtureTest {

	private const VALUE = 3000.0;

	/**
	 * Motif => [porte un montant, accepte un acquéreur, statut attendu, exige son montant]. Un sinistre
	 * porte l'indemnité de l'assureur quand il y en a une, sans l'exiger.
	 */
	private const RULES = [
		Asset::SALE => [TRUE, TRUE, Asset::SOLD, TRUE],
		Asset::CONTRIBUTION => [TRUE, TRUE, Asset::SOLD, TRUE],
		Asset::WITHDRAWAL => [TRUE, FALSE, Asset::SOLD, TRUE],
		Asset::SCRAPPING => [FALSE, FALSE, Asset::SCRAPPED, FALSE],
		Asset::LOSS => [TRUE, FALSE, Asset::SCRAPPED, FALSE],
	];

	public function setUp(): void {
		parent::setUp();
		$_POST = [];
	}

	public function tearDown(): void {
		$_POST = [];
		parent::tearDown();
	}

	/** L'exercice sur lequel la validation de la date de sortie s'appuie. */
	private function eFinancialYear(): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

	}

	/** Une classe du plan comptable de l'exercice, le plan variant d'une structure à l'autre. */
	private function accountClass(\financialYear\FinancialYear $eFinancialYear, int $class): ?string {

		foreach(\account\AccountLib::askLikeClass((string)$class) as $eAccount) {

			if(\account\AccountLib::askByClass($eAccount['class'], eFinancialYear: $eFinancialYear)->notEmpty()) {
				return $eAccount['class'];
			}

		}

		return NULL;
	}

	private function hasAccount(string|int $class): bool {

		return \account\AccountLib::askByClass((string)$class, eFinancialYear: $this->eFinancialYear())->notEmpty();

	}

	/**
	 * Le compte d'amortissement existe-t-il pour cette classe d'immobilisation ? Même recherche que
	 * getAmortizationOperationValues() : du plus précis au compte général à trois chiffres.
	 */
	private function hasAmortizationAccount(string $accountLabel): bool {

		$class = rtrim(\account\AccountLabelLib::getAmortizationClassFromClass($accountLabel), '0');

		for($length = mb_strlen($class); $length >= 3; $length--) {
			if($this->hasAccount(mb_substr($class, 0, $length))) {
				return TRUE;
			}
		}

		return FALSE;
	}

	/**
	 * Une classe d'immobilisation corporelle réellement amortissable dans cette structure : le plan
	 * comptable doit porter la classe et son compte d'amortissement, sinon les écritures de sortie
	 * ne peuvent pas se construire.
	 */
	private function amortizableAccountClass(): ?string {

		$eFinancialYear = $this->eFinancialYear();

		foreach(\account\AccountLib::askLikeClass((string)\account\AccountSetting::TANGIBLE_ASSETS_CLASS) as $eAccount) {

			if(\account\AccountLib::askByClass($eAccount['class'], eFinancialYear: $eFinancialYear)->empty()) {
				continue;
			}

			$accountLabel = \account\AccountLabelLib::pad($eAccount['class']);

			if(
				AmortizationLib::isAmortizable(new Asset(['accountLabel' => $accountLabel]))
				and $this->hasAmortizationAccount($accountLabel)
			) {
				return $eAccount['class'];
			}

		}

		return NULL;
	}

	/** Le tiers d'une cession ou d'un apport, posé pour la durée de la transaction : un test monte sa donnée. */
	private function eThirdParty(): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty([
			'name' => 'Tiers de la sortie '.uniqid(),
		]);

		// Sans build() : il ne vérifierait que le nom, que le test pose lui-même.
		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	private function requireFinancialYear(\financialYear\FinancialYear $eFinancialYear): bool {
		return $this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice ouvert sur la structure '.static::STRUCTURE);
	}

	private function requireAssetClass(?string $assetClass): bool {
		return $this->assertDecorPresent($assetClass !== NULL, 'une classe d\'immobilisation corporelle amortissable, avec son compte d\'amortissement, au plan comptable de la structure '.static::STRUCTURE);
	}

	/**
	 * @param array<string|int> $classes
	 */
	private function requireAccounts(array $classes): bool {

		$missing = array_filter($classes, fn($class) => $this->hasAccount($class) === FALSE);

		return $this->assertDecorPresent($missing === [], 'les comptes '.implode(', ', $missing).' au plan comptable de la structure '.static::STRUCTURE);

	}

	/** Immobilisation amortissable en linéaire, mise en service au premier jour de l'exercice. */
	private function createAsset(string $accountClass, array $values = []): Asset {

		$eFinancialYear = $this->eFinancialYear();

		$e = new Asset($values + [
			'accountNumber' => $accountClass,
			'accountLabel' => \account\AccountLabelLib::pad($accountClass),
			'value' => self::VALUE,
			'residualValue' => 0.0,
			'description' => 'TEST sortie immo',
			'economicMode' => Asset::LINEAR,
			'economicDuration' => 60,
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => 60,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => FALSE,
			'acquisitionVat' => TRUE,
			'acquisitionDate' => $eFinancialYear['startDate'],
			'startDate' => $eFinancialYear['startDate'],
			'status' => Asset::ONGOING,
			'createdBy' => $this->getUser(),
		]);

		Asset::model()->insert($e);

		// Relue par le Lib : dispose() a besoin des propriétés déléguées (compte, amortissements),
		// qu'un élément construit à la main ne porte pas.
		return AssetLib::getById($e['id']);
	}

	/** L'annuité que le plan porte pour cet exercice. */
	private function annuity(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): float {

		foreach(AmortizationLib::computeTable($eAsset) as $period) {
			if($period['financialYear']['startDate'] === $eFinancialYear['startDate']) {
				return round((float)$period['amortizationValue'], 2);
			}
		}

		return 0.0;

	}

	/** Les écritures rattachées à une immobilisation, telles que dispose() les a créées. */
	private function getOperations(Asset $eAsset): \Collection {

		return \journal\OperationAsset::model()
			->select(['operation' => ['id', 'accountLabel', 'type', 'amount', 'hash', 'date']])
			->whereAsset($eAsset)
			->getCollection()
			->getColumnCollection('operation');

	}

	private function sumByType(\Collection $cOperation, string $type): float {

		return round($cOperation->find(fn($e) => $e['type'] === $type)->sum('amount'), 2);

	}

	private function findByClass(\Collection $cOperation, string|int $class): \Collection {

		return $cOperation->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], $class));

	}

	/**
	 * Le prorata d'une sortie en cours de mois.
	 *
	 * L'amortissement linéaire se calcule prorata temporis sur l'année commerciale de 360 jours : une
	 * sortie le 19 d'un mois amortit les dix-huit jours écoulés, le jour de la sortie ne comptant pas.
	 * Le mois partiel de fin ne comptait jamais — la comparaison qui devait le détecter était toujours
	 * vraie — et toute cession qui ne tombait pas un dernier jour de mois sous-dotait l'exercice.
	 *
	 * Aucun autre test ne le couvrait : ils sortent tous au premier ou au dernier jour d'un mois.
	 */
	public function testMidMonthDisposalProratesTheLastMonth(): void {

		$eFinancialYear = $this->eFinancialYear();

		// Les valeurs attendues supposent un exercice ouvert au premier jour d'un mois, faute de quoi
		// le prorata du premier mois s'en mêle.
		if((int)mb_substr($eFinancialYear['startDate'], 8, 2) !== 1) {
			$this->assertTrue(TRUE, 'exercice non aligné sur un début de mois, prorata non vérifiable');
			return;
		}

		$accountClass = $this->amortizableAccountClass();

		if($accountClass === NULL) {
			$this->assertTrue(TRUE, 'aucune classe amortissable dans ce plan comptable');
			return;
		}

		// 3 000 € sur 60 mois mis en service à l'ouverture : 600 € d'annuité, donc 1,6667 € par jour
		// commercial.
		$eAsset = $this->createAsset($accountClass);

		$eighthMonth = date('Y-m', strtotime($eFinancialYear['startDate'].' + 7 month'));
		$lastDay = date('t', strtotime($eighthMonth.'-01'));

		$sept = AmortizationLib::computeAmortizationUntil($eAsset, $eighthMonth.'-19', 'economic');
		$fin = AmortizationLib::computeAmortizationUntil($eAsset, $eighthMonth.'-'.$lastDay, 'economic');
		$suivant = AmortizationLib::computeAmortizationUntil(
			$eAsset,
			date('Y-m-d', strtotime($eighthMonth.'-01 + 1 month')),
			'economic'
		);

		// Sept mois pleins et dix-huit jours : 600 x 228 / 360.
		$this->assertEquals(380.0, $sept, 'une sortie le 19 amortit les dix-huit jours écoulés');

		// Le dernier jour du mois clôt le huitième mois : 600 x 240 / 360.
		$this->assertEquals(400.0, $fin, 'une sortie le dernier jour du mois amortit le mois entier');

		// Le dernier jour d'un mois et le premier du suivant valent la même chose sur 360 jours.
		$this->assertEquals($fin, $suivant, 'le premier du mois suivant ne rajoute rien');

		// Douze jours de moins, exactement : c'est ce que la comparaison fautive perdait.
		$this->assertEquals(20.0, round($fin - $sept, 2), 'les douze jours restants valent une fraction d\'annuité');

	}

	/**
	 * Le prorata quand la période ne commence pas un premier du mois : un bien acquis ET cédé dans le
	 * même exercice. Le comptage en mois pleins encadrés de deux mois partiels double-comptait alors
	 * les deux extrémités.
	 */
	public function testDisposalWithinTheAcquisitionYearProratesBothEnds(): void {

		$eFinancialYear = $this->eFinancialYear();

		if((int)mb_substr($eFinancialYear['startDate'], 8, 2) !== 1) {
			$this->assertTrue(TRUE, 'exercice non aligné sur un début de mois, prorata non vérifiable');
			return;
		}

		$accountClass = $this->amortizableAccountClass();

		if($accountClass === NULL) {
			$this->assertTrue(TRUE, 'aucune classe amortissable dans ce plan comptable');
			return;
		}

		// Mise en service le 10 du troisième mois, sortie le 19 du huitième.
		$thirdMonth = date('Y-m', strtotime($eFinancialYear['startDate'].' + 2 month'));
		$eighthMonth = date('Y-m', strtotime($eFinancialYear['startDate'].' + 7 month'));

		$eAsset = $this->createAsset($accountClass, [
			'acquisitionDate' => $thirdMonth.'-10',
			'startDate' => $thirdMonth.'-10',
		]);

		$lastDay = date('t', strtotime($eighthMonth.'-01'));

		$sept = AmortizationLib::computeAmortizationUntil($eAsset, $eighthMonth.'-19', 'economic');
		$fin = AmortizationLib::computeAmortizationUntil($eAsset, $eighthMonth.'-'.$lastDay, 'economic');

		// L'annuité de cet exercice ne vaut que 485 € : elle est déjà proratisée depuis le 10 mars.
		$this->assertEquals(485.0, $this->annuity($eAsset, $eFinancialYear), 'l\'annuité de l\'exercice d\'acquisition est déjà proratisée');

		// 3 000 € sur 60 mois font 600 € d'annuité pleine. Du 10 mars au 19 août l'année commerciale
		// compte 159 jours : 20 de mars, cinq mois pleins, 18 d'août. Reproratiser les 485 € sur 360
		// jours au lieu des 291 qu'ils couvrent rendrait 214,21 €.
		$this->assertEquals(round(600 * 159 / 360, 2), $sept, 'la période court du 10 au 19 sans double prorata');

		// Jusqu'au dernier jour du mois, 171 jours. Le comptage précédent trouvait 170 dans les deux
		// cas : céder le 19 ou le 31 revenait au même.
		$this->assertEquals(round(600 * 171 / 360, 2), $fin, 'et jusqu\'au dernier jour du mois, 171 jours');

	}

	/**
	 * Un bien dont le plan s'achève avant le premier exercice de la structure est déjà entièrement
	 * amorti quand il entre dans l'outil. Le saisir sans exercice de reprise laisse son cumul à zéro :
	 * le registre le lit amorti — il somme les périodes théoriques antérieures — la sortie le lit
	 * neuf, et sa valeur brute part en charge.
	 *
	 * Le build porte sur les seules propriétés dont le contrôle dépend : la liste complète passe par
	 * le plan comptable de l'exercice connecté, que le test n'a pas.
	 */
	public function testAssetAmortizedBeforeTheFirstFinancialYearNeedsAResumeDate(): void {

		$eFinancialYearFirst = \financialYear\FinancialYearLib::getAll()->sort(['startDate' => SORT_ASC])->first();

		if($eFinancialYearFirst === NULL) {
			$this->assertTrue(TRUE, 'aucun exercice comptable');
			return;
		}

		// Le build lit l'exercice de la structure connectée (economicMode.prepare), que le harnais de
		// test ne pose pas.
		\structure\Structure::getConnected()['eFinancialYear'] = $this->eFinancialYear();

		$properties = ['economicMode', 'acquisitionDate', 'startDate', 'economicDuration', 'resumeDate'];

		$isRejected = function(string $startDate, string $resumeDate) use($properties): bool {

			$fw = new \FailWatch();

			new Asset()->build($properties, [
				'economicMode' => Asset::LINEAR,
				'acquisitionDate' => $startDate,
				'startDate' => $startDate,
				'economicDuration' => '60',
				'resumeDate' => $resumeDate,
			]);

			return $fw->ko();

		};

		// Mis en service six ans avant le premier exercice, amorti sur cinq ans : le plan est clos.
		$long = date('Y-m-d', strtotime($eFinancialYearFirst['startDate'].' - 6 year'));

		$this->assertEquals(TRUE, $isRejected($long, ''), 'sans exercice de reprise, la fiche est refusée');

		// La reprise se pose sur un exercice ouvert : resumeDate.notOpen l'exige déjà, et c'est
		// ce que le formulaire propose.
		$this->assertEquals(
			FALSE,
			$isRejected($long, $this->eFinancialYear()['startDate']),
			'avec un exercice de reprise ouvert, elle passe'
		);

		// Le même bien mis en service à l'ouverture du premier exercice n'est pas concerné.
		$this->assertEquals(FALSE, $isRejected($eFinancialYearFirst['startDate'], ''), 'un plan qui court encore n\'a pas besoin de reprise');

	}

	/**
	 * Livre des recettes : ni bilan, ni compte d'immobilisation, ni compte d'amortissement. Ni la
	 * sortie d'un bien ni la clôture n'y écrivent quoi que ce soit.
	 *
	 * Le mode de la fiche est déjà forcé à WITHOUT à la saisie, mais le régime de l'exercice peut
	 * changer après elle : deux fiches du parc portent un plan linéaire dans une structure au livre
	 * des recettes. C'est donc au moment d'écrire que le régime doit être lu.
	 */
	public function testCashReceiptsWritesNoEntryAtAll(): void {

		$eFinancialYear = $this->eFinancialYear();

		if($eFinancialYear->empty()) {
			$this->assertTrue(TRUE, 'aucun exercice ouvert');
			return;
		}

		$accountClass = $this->amortizableAccountClass();

		if($accountClass === NULL) {
			$this->assertTrue(TRUE, 'aucune classe amortissable dans ce plan comptable');
			return;
		}

		// La fiche garde son plan linéaire : c'est exactement la situation des deux fiches du parc.
		$eAsset = $this->createAsset($accountClass);

		$this->assertTrue($eAsset->isAmortizable(), 'la fiche est amortissable, son plan court');

		// L'exercice bascule au livre des recettes. La transaction du test l'annule en tearDown, et
		// getOpenFinancialYearByDate() relit en base sans passer par le cache de getAll().
		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update(['accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS]);

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 1500.0,
		], simulate: FALSE);

		$this->assertEquals(0, $this->getOperations($eAsset)->count(), 'la sortie n\'écrit aucune écriture');

		$eAssetReloaded = AssetLib::getById($eAsset['id']);

		$this->assertEquals(Asset::SOLD, $eAssetReloaded['status'], 'la fiche est sortie malgré tout');
		$this->assertEquals(1500.0, (float)$eAssetReloaded['amountSold'], 'et garde son prix de vente');

	}

	/** La clôture non plus ne dote rien au livre des recettes. */
	public function testCashReceiptsClosingAmortizesNothing(): void {

		$eFinancialYear = $this->eFinancialYear();

		if($eFinancialYear->empty()) {
			$this->assertTrue(TRUE, 'aucun exercice ouvert');
			return;
		}

		$accountClass = $this->amortizableAccountClass();

		if($accountClass === NULL) {
			$this->assertTrue(TRUE, 'aucune classe amortissable dans ce plan comptable');
			return;
		}

		$eAsset = $this->createAsset($accountClass);

		$eFinancialYearCashReceipts = clone $eFinancialYear;
		$eFinancialYearCashReceipts['accountingMode'] = \financialYear\FinancialYear::CASH_RECEIPTS;

		AssetLib::amortizeAll($eFinancialYearCashReceipts);

		$this->assertEquals(
			0,
			Amortization::model()->whereAsset($eAsset)->count(),
			'la clôture ne dote pas au livre des recettes'
		);

		// Le contrôle sait trouver : le même appel à l'engagement dote bien.
		AssetLib::amortizeAll($eFinancialYear);

		$this->assertTrue(
			Amortization::model()->whereAsset($eAsset)->count() > 0,
			'alors qu\'à l\'engagement il dote'
		);

	}

	/**
	 * Le prorata de la première annuité, sur un exercice qui se termine un 28 ou 29 février.
	 *
	 * computeProrataTemporis() comptait jusqu'à la clôture et non jusqu'à son lendemain : le mois de
	 * février n'atteignant jamais ses trente jours théoriques, un bien présent toute l'année perdait
	 * trente jours. Le reste du plan compte pourtant jusqu'au lendemain depuis toujours.
	 */
	public function testFirstYearProrataOnAFebruaryClosing(): void {

		$eFinancialYear = $this->eFinancialYear();

		if((int)mb_substr($eFinancialYear['startDate'], 8, 2) !== 1) {
			$this->assertTrue(TRUE, 'exercice non aligné sur un début de mois');
			return;
		}

		$accountClass = $this->amortizableAccountClass();

		if($accountClass === NULL) {
			$this->assertTrue(TRUE, 'aucune classe amortissable dans ce plan comptable');
			return;
		}

		// L'exercice de la structure de test se termine un 31 décembre ; on fabrique le cas de
		// février en décalant l'élément, que computeProrataTemporis reçoit en argument.
		$eFebruary = new \financialYear\FinancialYear([
			'id' => $eFinancialYear['id'],
			'startDate' => mb_substr($eFinancialYear['startDate'], 0, 4).'-03-01',
			'endDate' => ((int)mb_substr($eFinancialYear['startDate'], 0, 4) + 1).'-02-28',
		]);

		// Mis en service au premier jour de l'exercice : la période couvre douze mois pleins.
		$eAssetFull = $this->createAsset($accountClass, [
			'acquisitionDate' => $eFebruary['startDate'],
			'startDate' => $eFebruary['startDate'],
		]);

		$this->assertEquals(
			1.0,
			round(AmortizationLib::computeProrataTemporis($eFebruary, $eAssetFull, 'economic'), 4),
			'un bien présent tout l\'exercice reçoit son annuité entière'
		);

		// Mis en service une semaine plus tard : sept jours de moins, pas trente-sept.
		$eAssetLate = $this->createAsset($accountClass, [
			'acquisitionDate' => mb_substr($eFebruary['startDate'], 0, 8).'08',
			'startDate' => mb_substr($eFebruary['startDate'], 0, 8).'08',
		]);

		$this->assertEquals(
			round(353 / 360, 4),
			round(AmortizationLib::computeProrataTemporis($eFebruary, $eAssetLate, 'economic'), 4),
			'et un bien mis en service le 8 perd les sept jours écoulés'
		);

	}

	// ----- Les règles portées par le motif -----

	/** Chaque valeur de l'enum est couverte : un motif ajouté sans règle fait échouer le test. */
	public function testRulesCoverEveryReason(): void {

		$reasons = Asset::model()->getPropertyEnum('disposalReason');

		$this->assertEquals(count($reasons), count(self::RULES), 'chaque motif de l\'enum a sa règle attendue');

		foreach($reasons as $reason) {
			$this->assertTrue(isset(self::RULES[$reason]), 'le motif '.$reason.' a une règle attendue');
		}

	}

	public function testAmountAndThirdPartyAndStatusByReason(): void {

		foreach(self::RULES as $reason => [$hasAmount, $hasThirdParty, $status, $hasAmountRequired]) {

			$this->assertEquals($hasAmount, AssetLib::acceptDisposalAmount($reason), $reason.' : contrepartie chiffrée');
			$this->assertEquals($hasAmountRequired, AssetLib::requireDisposalAmount($reason), $reason.' : contrepartie exigée');
			$this->assertEquals($hasThirdParty, AssetLib::acceptDisposalThirdParty($reason), $reason.' : acquéreur');
			$this->assertEquals($status, AssetLib::getStatusFromDisposalReason($reason), $reason.' : statut dérivé');

		}

	}

	// ----- Le cumul des amortissements -----

	/**
	 * Un cumul repris ne compte que si une date de reprise lui donne un sens. Sans elle, l'ajouter
	 * aux dotations comptait deux fois les mêmes amortissements et rendait la valeur nette négative,
	 * alors que le plan, lui, l'ignorait déjà : les deux lectures doivent concorder.
	 */
	public function testResumedAmountCountsOnlyWithItsDate(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		// Cumul repris orphelin : la fiche porte 400 € repris sans date, et une dotation de 300 €.
		$eAssetOrphan = $this->createAsset($assetClass, ['economicAmortization' => 400.0]);

		$eAmortization = new Amortization([
			'asset' => $eAssetOrphan,
			'amount' => 300.0,
			'type' => Amortization::ECONOMIC,
			'date' => $eFinancialYear['startDate'],
			'financialYear' => $eFinancialYear,
		]);
		Amortization::model()->insert($eAmortization);

		$this->assertEquals(300.0, AssetLib::getById($eAssetOrphan['id'])->sumAmortizations(), 'sans date de reprise, seul le doté compte');

		// La même fiche avec sa date de reprise : les deux s'additionnent.
		$eAssetResumed = $this->createAsset($assetClass, [
			'economicAmortization' => 400.0,
			'resumeDate' => $eFinancialYear['startDate'],
		]);

		$eAmortizationResumed = new Amortization([
			'asset' => $eAssetResumed,
			'amount' => 300.0,
			'type' => Amortization::ECONOMIC,
			'date' => $eFinancialYear['startDate'],
			'financialYear' => $eFinancialYear,
		]);
		Amortization::model()->insert($eAmortizationResumed);

		$this->assertEquals(700.0, AssetLib::getById($eAssetResumed['id'])->sumAmortizations(), 'avec sa date, le cumul repris s\'ajoute');

		// Et la valeur nette ne peut plus passer sous zéro du seul fait du champ orphelin.
		$this->assertTrue(
			round(AssetLib::getAmortizableBase($eAssetOrphan, 'economic') - AssetLib::getById($eAssetOrphan['id'])->sumAmortizations(), 2) >= 0,
			'la valeur nette reste positive'
		);

	}

	// ----- Le résultat de cession -----

	/** Sans écriture de valeur comptable (immobilisation soldée), la VNC vaut zéro. */
	public function testDisposalResultWithoutNetValueEntry(): void {

		$disposal = AssetLib::getDisposalResult(new \Collection(), Asset::SALE, 1200.0);

		$this->assertEquals(0.0, $disposal['amortization'], 'aucune dotation complémentaire');
		$this->assertEquals(0.0, $disposal['netValue'], 'aucune écriture de VNC : valeur nette nulle');
		$this->assertEquals(1200.0, $disposal['result'], 'le résultat est alors le prix entier');
		$this->assertEquals(Asset::SALE, $disposal['disposalReason'], 'le motif est repris tel quel');

	}

	public function testDisposalResultGainLossAndZero(): void {

		$cOperation = new \Collection([
			new \journal\Operation([
				'accountLabel' => \account\AccountLabelLib::pad((string)\account\AccountSetting::CHARGE_ASSET_NET_VALUE_CLASS),
				'type' => \journal\Operation::DEBIT,
				'amount' => 1000.0,
			]),
		]);

		$this->assertEquals(1000.0, AssetLib::getDisposalResult($cOperation, Asset::SALE, 1500.0)['netValue'], 'la VNC est lue dans l\'écriture');
		$this->assertEquals(500.0, AssetLib::getDisposalResult($cOperation, Asset::SALE, 1500.0)['result'], 'prix supérieur : plus-value');
		$this->assertEquals(-400.0, AssetLib::getDisposalResult($cOperation, Asset::SALE, 600.0)['result'], 'prix inférieur : moins-value');
		$this->assertEquals(0.0, AssetLib::getDisposalResult($cOperation, Asset::SALE, 1000.0)['result'], 'prix égal : résultat nul');
		$this->assertEquals(NULL, AssetLib::getDisposalResult($cOperation, Asset::SCRAPPING, NULL)['result'], 'sans montant : pas de résultat');

	}

	/** La dotation complémentaire de l'exercice est lue dans les écritures simulées. */
	public function testDisposalResultReadsComplementaryAmortization(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass);

		$cOperation = AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 2500.0,
		], simulate: TRUE);

		$disposal = AssetLib::getDisposalResult($cOperation, Asset::SALE, 2500.0);

		$this->assertTrue($disposal['amortization'] > 0, 'une immobilisation en cours d\'amortissement porte une dotation jusqu\'à la sortie');
		$this->assertEquals(
			round(AssetLib::getAmortizableBase($eAsset, 'economic') - $eAsset->sumAmortizations() - $disposal['amortization'], 2),
			$disposal['netValue'],
			'la valeur nette découle de cette dotation'
		);

	}

	/**
	 * Une immobilisation entièrement amortie reste détenue : elle se vend, se met au rebut, part au
	 * patrimoine privé. acceptDispose() l'excluait sur son seul statut, si bien que ni le menu ni la
	 * page ne l'autorisaient — une fiche terminée n'avait aucune issue.
	 *
	 * Sa valeur nette est nulle, donc le prix de vente est intégralement une plus-value, et dispose()
	 * n'écrit aucune ligne de valeur comptable des actifs cédés.
	 */
	public function testEndedAssetCanBeDisposed(): void {

		$eFinancialYear = $this->eFinancialYear();
		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		// Mise en service assez ancienne pour que le plan soit achevé, et cumul égal à la base.
		$eAsset = $this->createAsset($assetClass, [
			'startDate' => '2015-01-01',
			'acquisitionDate' => '2015-01-01',
			'status' => Asset::ENDED,
			'economicAmortization' => self::VALUE,
			'resumeDate' => $eFinancialYear['startDate'],
		]);

		$this->assertEquals(TRUE, $eAsset->acceptDispose(), 'une fiche terminée est cessible');

		$cOperation = AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 2500.0,
		], simulate: TRUE);

		$disposal = AssetLib::getDisposalResult($cOperation, Asset::SALE, 2500.0);

		$this->assertEquals(0.0, $disposal['netValue'], 'la valeur nette est nulle');
		$this->assertEquals(
			0,
			$this->findByClass($cOperation, \account\AccountSetting::CHARGE_ASSET_NET_VALUE_CLASS)->count(),
			'aucune ligne de valeur comptable des actifs cédés'
		);

		// Aucune écriture à zéro : le garde de amortize() comparait la dotation à l'entier 0 alors
		// qu'elle est un flottant, si bien qu'une fiche sans rien à doter produisait quand même une
		// ligne de dotation à 0,00 €.
		$this->assertEquals(
			0,
			$cOperation->find(fn($e) => round((float)$e['amount'], 2) === 0.0)->count(),
			'aucune écriture d\'un montant nul'
		);

		// Le bien sort quand même du bilan : son brut se solde contre son cumul d'amortissement.
		$this->assertTrue($cOperation->notEmpty(), 'la sortie produit bien des écritures');
		$this->assertEquals(
			$this->sumByType($cOperation, \journal\Operation::DEBIT),
			$this->sumByType($cOperation, \journal\Operation::CREDIT),
			'et elles s\'équilibrent'
		);

	}

	/**
	 * Une fiche déjà sortie ne se cède pas une seconde fois, et une immobilisation en cours pas encore
	 * mise en service non plus : l'ouverture aux fiches terminées ne doit pas les emporter.
	 */
	public function testDisposedAndWaitingAssetsStayExcluded(): void {

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$this->assertEquals(FALSE, $this->createAsset($assetClass, ['status' => Asset::SOLD])->acceptDispose(), 'une fiche vendue ne se recède pas');
		$this->assertEquals(FALSE, $this->createAsset($assetClass, ['status' => Asset::SCRAPPED])->acceptDispose(), 'ni une fiche mise au rebut');
		$this->assertEquals(FALSE, $this->createAsset($assetClass, ['status' => Asset::WAITING])->acceptDispose(), 'ni une immobilisation en cours');

		// Une subvention d'investissement vit au 131 : elle s'éteint en étant reprise au résultat, pas
		// en sortant du patrimoine. Le menu la proposait pourtant, acceptDispose() ne regardant que le
		// statut, et dispose() lui aurait écrit une sortie d'immobilisation.
		$this->assertEquals(
			FALSE,
			$this->createAsset($assetClass, ['status' => Asset::ONGOING, 'isGrant' => TRUE])->acceptDispose(),
			'ni une subvention d\'investissement'
		);

	}

	/**
	 * Le registre d'un exercice montre les biens sortis pendant l'année — il doit rendre compte des
	 * mouvements du 21x — mais ils ne valent plus rien à la clôture. Leur valeur brute part en
	 * diminution et leur valeur nette tombe à zéro.
	 *
	 * Sans cela le registre annonçait une valeur que le bilan ne portait plus, et son total le
	 * contredisait d'autant : mesuré 1 542,23 € sur une seule fiche.
	 */
	public function testDisposedAssetShowsNoNetValueInTheRegister(): void {

		$eFinancialYear = $this->eFinancialYear();
		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass);

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 2500.0,
		], simulate: FALSE);

		$ligne = array_find(
			AmortizationLib::getByFinancialYear($eFinancialYear, 'asset'),
			fn($l) => $l['id'] === $eAsset['id']
		);

		$this->assertDiffer(NULL, $ligne, 'la fiche sortie figure encore au registre de son exercice');
		$this->assertEquals(0.0, round((float)$ligne['netFinancialValue'], 2), 'sans valeur nette à la clôture');
		$this->assertEquals(0.0, round((float)$ligne['fiscalNetValue'], 2), 'ni valeur nette fiscale');
		$this->assertEquals(
			round((float)$eAsset['value'], 2),
			round((float)$ligne['grossValueDiminution'], 2),
			'et son brut part en diminution'
		);

	}

	// ----- Ce que la sortie enregistre, motif par motif -----

	public function testSalePersistsReasonAmountAndThirdParty(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		$eThirdParty = $this->eThirdParty();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass);

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 2500.0,
			'thirdParty' => $eThirdParty['id'],
		], simulate: FALSE);

		$eAssetReloaded = AssetLib::getById($eAsset['id']);

		$this->assertEquals(Asset::SALE, $eAssetReloaded['disposalReason'], 'le motif est enregistré');
		$this->assertEquals(Asset::SOLD, $eAssetReloaded['status'], 'une vente porte une contrepartie : statut SOLD');
		$this->assertEquals($eFinancialYear['endDate'], $eAssetReloaded['endedDate'], 'la date de sortie est enregistrée');
		$this->assertEquals(2500.0, (float)$eAssetReloaded['amountSold'], 'le prix de vente est enregistré');
		$this->assertEquals($eThirdParty['id'], $eAssetReloaded['thirdParty']['id'], 'l\'acquéreur est enregistré');

	}

	public function testContributionKeepsThirdParty(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		$eThirdParty = $this->eThirdParty();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass);

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::CONTRIBUTION,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 2200.0,
			'thirdParty' => $eThirdParty['id'],
			// Un apport se taxe comme une vente, et son taux se saisit avec la sortie (cession-immo, L7)
			'vatRate' => '20',
		], simulate: FALSE);

		$eAssetReloaded = AssetLib::getById($eAsset['id']);

		$this->assertEquals(Asset::CONTRIBUTION, $eAssetReloaded['disposalReason'], 'le motif est enregistré');
		$this->assertEquals(Asset::SOLD, $eAssetReloaded['status'], 'un apport porte une contrepartie : statut SOLD');
		$this->assertEquals(2200.0, (float)$eAssetReloaded['amountSold'], 'la valeur d\'apport est enregistrée');
		$this->assertEquals($eThirdParty['id'], $eAssetReloaded['thirdParty']['id'], 'la société bénéficiaire est enregistrée');

	}

	/** Un retrait porte un montant mais pas d'acquéreur : le tiers posté est écarté. */
	public function testWithdrawalDropsThirdParty(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		$eThirdParty = $this->eThirdParty();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass);

		// Sans build() : le retrait est le geste d'un exploitant individuel (`Asset::endedDate.withdrawalCompany`),
		// et la catégorie juridique se change à l'ouverture de l'exercice, que le décor ne rejoue pas.
		\financialYear\FinancialYear::model()->update($eFinancialYear, ['legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::WITHDRAWAL,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 1800.0,
			'thirdParty' => $eThirdParty['id'],
			// Un retrait se taxe comme une livraison à soi-même, et son taux se saisit avec la sortie (cession-immo, L7)
			'vatRate' => '20',
		], simulate: FALSE);

		$eAssetReloaded = AssetLib::getById($eAsset['id']);

		$this->assertEquals(Asset::WITHDRAWAL, $eAssetReloaded['disposalReason'], 'le motif est enregistré');
		$this->assertEquals(1800.0, (float)$eAssetReloaded['amountSold'], 'la valeur vénale est enregistrée');
		$this->assertTrue($eAssetReloaded['thirdParty']->empty(), 'l\'acquéreur posté est écarté');

	}

	/** Un rebut ne porte ni montant ni acquéreur : les deux sont écartés, pas refusés. */
	public function testScrappingDropsAmountAndThirdParty(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		$eThirdParty = $this->eThirdParty();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass);

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 900.0,
			'thirdParty' => $eThirdParty['id'],
		], simulate: FALSE);

		$eAssetReloaded = AssetLib::getById($eAsset['id']);

		$this->assertEquals(Asset::SCRAPPING, $eAssetReloaded['disposalReason'], 'le motif est enregistré');
		$this->assertEquals(Asset::SCRAPPED, $eAssetReloaded['status'], 'un rebut ne porte pas de contrepartie : statut SCRAPPED');
		$this->assertEquals(NULL, $eAssetReloaded['amountSold'], 'le montant posté est écarté');
		$this->assertTrue($eAssetReloaded['thirdParty']->empty(), 'l\'acquéreur posté est écarté');

	}

	public function testLossIsScrappedWithoutAmount(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass);

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::LOSS,
			'endedDate' => $eFinancialYear['endDate'],
		], simulate: FALSE);

		$eAssetReloaded = AssetLib::getById($eAsset['id']);

		$this->assertEquals(Asset::LOSS, $eAssetReloaded['disposalReason'], 'le motif est enregistré');
		$this->assertEquals(Asset::SCRAPPED, $eAssetReloaded['status'], 'un sinistre sort le bien sans contrepartie');
		$this->assertEquals(NULL, $eAssetReloaded['amountSold'], 'aucun montant');

	}

	// ----- Ce que la sortie refuse -----

	public function testMissingReasonIsRejected(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass);

		$caught = NULL;
		try {
			AssetLib::dispose($eAsset, ['endedDate' => $eFinancialYear['endDate']], simulate: FALSE);
		} catch(\Throwable $e) {
			$caught = $e;
		}

		$this->assertTrue($caught instanceof \FailAction, 'une sortie sans motif est refusée');
		$this->assertEquals(Asset::ONGOING, AssetLib::getById($eAsset['id'])['status'], 'la fiche reste en cours');
		$this->assertEquals(0, $this->getOperations($eAsset)->count(), 'aucune écriture');

	}

	/** Le formulaire poste un motif vide quand rien n'est choisi : refusé comme un motif absent. */
	public function testEmptyReasonIsRejected(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass);

		$caught = NULL;
		try {
			AssetLib::dispose($eAsset, [
				'disposalReason' => '',
				'endedDate' => $eFinancialYear['endDate'],
			], simulate: FALSE);
		} catch(\Throwable $e) {
			$caught = $e;
		}

		$this->assertTrue($caught instanceof \FailAction, 'un motif vide est refusé');
		$this->assertEquals(Asset::ONGOING, AssetLib::getById($eAsset['id'])['status'], 'la fiche reste en cours');
		$this->assertEquals(0, $this->getOperations($eAsset)->count(), 'aucune écriture');

	}

	/** Un motif qui attend un montant sans montant posté est refusé. */
	public function testMissingAmountIsRejected(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass);

		$caught = NULL;
		try {
			AssetLib::dispose($eAsset, [
				'disposalReason' => Asset::SALE,
				'endedDate' => $eFinancialYear['endDate'],
			], simulate: FALSE);
		} catch(\Throwable $e) {
			$caught = $e;
		}

		$this->assertTrue($caught instanceof \FailAction, 'une vente sans prix est refusée');
		$this->assertEquals(Asset::ONGOING, AssetLib::getById($eAsset['id'])['status'], 'la fiche reste en cours');

	}

	public function testEndedDateOutsideOpenFinancialYearIsRejected(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass);

		$caught = NULL;
		try {
			AssetLib::dispose($eAsset, [
				'disposalReason' => Asset::SCRAPPING,
				'endedDate' => '2015-06-30',
			], simulate: FALSE);
		} catch(\Throwable $e) {
			$caught = $e;
		}

		$this->assertTrue($caught instanceof \FailAction, 'une date hors exercice ouvert est refusée');
		$this->assertEquals(Asset::ONGOING, AssetLib::getById($eAsset['id'])['status'], 'la fiche reste en cours');

	}

	// ----- Les écritures produites -----

	/** Sortie d'actif : dotation complémentaire, reprise des amortissements, VNC, sortie du brut. */
	public function testEntriesAreBalancedAndComplete(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass);

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 2500.0,
		], simulate: FALSE);

		$cOperation = $this->getOperations($eAsset);

		$this->assertTrue($cOperation->count() >= 4, 'au moins quatre écritures : dotation, reprise, VNC, sortie du brut');
		$this->assertEquals(
			$this->sumByType($cOperation, \journal\Operation::DEBIT),
			$this->sumByType($cOperation, \journal\Operation::CREDIT),
			'les écritures de sortie s\'équilibrent'
		);

		$this->assertTrue($this->findByClass($cOperation, \account\AccountSetting::ASSETS_AMORTIZATION_CHARGE_CLASS)->notEmpty(), 'dotation complémentaire');
		$this->assertTrue($this->findByClass($cOperation, \account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS)->notEmpty(), 'reprise des amortissements');
		$this->assertTrue($this->findByClass($cOperation, \account\AccountSetting::CHARGE_ASSET_NET_VALUE_CLASS)->notEmpty(), 'valeur comptable de l\'actif cédé');

		$cBrut = $this->findByClass($cOperation, $assetClass)->find(fn($e) => $e['type'] === \journal\Operation::CREDIT);
		$this->assertEquals(self::VALUE, round($cBrut->sum('amount'), 2), 'le brut sort pour sa valeur d\'acquisition');

	}

	public function testSimulationWritesNothing(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass);

		$cOperation = AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 2800.0,
		], simulate: TRUE);

		$this->assertTrue($cOperation->notEmpty(), 'la simulation rend les écritures projetées');
		$this->assertEquals(0, $this->getOperations($eAsset)->count(), 'aucune écriture enregistrée');
		$this->assertEquals(Asset::ONGOING, AssetLib::getById($eAsset['id'])['status'], 'la fiche reste en cours');

	}

	/**
	 * Un bien mis en service dans l'exercice n'a encore aucun amortissement en base : tout son cumul à la
	 * cession est la dotation complémentaire, que l'aperçu projette sans l'écrire. L'aperçu sautait alors
	 * la reprise des amortissements, et le panneau affichait une écriture déséquilibrée de ce montant,
	 * alors que la cession validée l'écrit.
	 */
	public function testPreviewWithoutPastAmortizationMatchesWrittenEntries(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass);

		if($this->assertDecorPresent($eAsset->sumAmortizations() === 0.0, 'une immobilisation neuve sans amortissement enregistré') === FALSE) { return; }

		$input = [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 900.0,
		];

		$cOperationPreview = AssetLib::dispose($eAsset, $input, simulate: TRUE);

		$this->assertEquals(
			$this->sumByType($cOperationPreview, \journal\Operation::DEBIT),
			$this->sumByType($cOperationPreview, \journal\Operation::CREDIT),
			'l\'aperçu s\'équilibre'
		);

		$this->assertTrue(
			$this->findByClass($cOperationPreview, \account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS)->find(fn($e) => $e['type'] === \journal\Operation::DEBIT)->notEmpty(),
			'l\'aperçu reprend les amortissements au débit'
		);

		AssetLib::dispose(AssetLib::getById($eAsset['id']), $input, simulate: FALSE);

		$cOperationWritten = $this->getOperations($eAsset);

		$this->assertEquals(
			$this->sumByType($cOperationWritten, \journal\Operation::DEBIT),
			$this->sumByType($cOperationWritten, \journal\Operation::CREDIT),
			'l\'écriture validée s\'équilibre'
		);

		$this->assertEquals(
			$this->describeEntries($cOperationWritten),
			$this->describeEntries($cOperationPreview),
			'l\'aperçu annonce les lignes que la validation écrit'
		);

	}

	/**
	 * La valeur résiduelle n'est jamais amortie : à la sortie, elle part au 657 avec le reste de la
	 * valeur nette, et le 21 est crédité de la valeur entière. Sortie sur la seule base amortissable,
	 * elle resterait au bilan après la cession, et le cadre E de la liasse, qui part de la valeur
	 * entière, ne retomberait pas sur les comptes.
	 */
	public function testResidualValueLeavesBalanceSheet(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass, [
			'residualValue' => 500.0,
			'acquisitionDate' => date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 6 year')),
			'startDate' => date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 6 year')),
			'economicAmortization' => self::VALUE - 500.0,
			'resumeDate' => $eFinancialYear['startDate'],
		]);

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 800.0,
		], simulate: FALSE);

		$cOperation = $this->getOperations($eAsset);

		$cBrut = $this->findByClass($cOperation, $assetClass)->find(fn($e) => $e['type'] === \journal\Operation::CREDIT);

		$this->assertEquals(self::VALUE, round($cBrut->sum('amount'), 2), 'le 21 sort pour sa valeur entière, valeur résiduelle comprise');
		$this->assertEquals(500.0, round($this->findByClass($cOperation, \account\AccountSetting::CHARGE_ASSET_NET_VALUE_CLASS)->sum('amount'), 2), 'la valeur résiduelle est la valeur nette, au 657');
		$this->assertEquals(
			$this->sumByType($cOperation, \journal\Operation::DEBIT),
			$this->sumByType($cOperation, \journal\Operation::CREDIT),
			'les écritures s\'équilibrent'
		);

	}

	/** Immobilisation déjà soldée : plus de valeur nette à sortir, donc pas d'écriture de VNC. */
	public function testFullyAmortizedAssetHasNoNetValueEntry(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		// Mise en service il y a plus longtemps que sa durée : le plan est terminé, donc aucune
		// dotation complémentaire ne s'ajoute au cumul repris, qui vaut déjà la base amortissable.
		$eAsset = $this->createAsset($assetClass, [
			'acquisitionDate' => date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 6 year')),
			'startDate' => date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 6 year')),
			'economicAmortization' => self::VALUE,
			'resumeDate' => $eFinancialYear['startDate'],
		]);

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => $eFinancialYear['endDate'],
		], simulate: FALSE);

		$cOperation = $this->getOperations($eAsset);

		$this->assertEquals(0, $this->findByClass($cOperation, \account\AccountSetting::CHARGE_ASSET_NET_VALUE_CLASS)->count(), 'aucune écriture de valeur nette');
		$this->assertEquals(
			$this->sumByType($cOperation, \journal\Operation::DEBIT),
			$this->sumByType($cOperation, \journal\Operation::CREDIT),
			'les écritures s\'équilibrent quand même'
		);
		$this->assertEquals(Asset::SCRAPPED, AssetLib::getById($eAsset['id'])['status'], 'la fiche est sortie');

	}

	/**
	 * Un bien sans plan sort du bilan pour sa valeur entière : le 21 est crédité, le 657 débité du même
	 * montant (règlement ANC 2022-06), sans dotation ni 28x. Un terrain de 10 000 € vendu 15 000 €
	 * donne 5 000 € de résultat, et non 15 000 € avec le terrain resté à l'actif.
	 */
	public function testNonAmortizableAssetLeavesBalanceSheet(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass, [
			'economicMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => Asset::WITHOUT,
			'fiscalDuration' => NULL,
		]);

		$this->assertFalse($eAsset->isAmortizable(), 'sans amortissement, l\'immobilisation n\'est pas amortissable');

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 1500.0,
		], simulate: FALSE);

		$eAssetReloaded = AssetLib::getById($eAsset['id']);
		$cOperation = $this->getOperations($eAsset);

		$cOperationNetValue = $this->findByClass($cOperation, \account\AccountSetting::CHARGE_ASSET_NET_VALUE_CLASS);
		$cOperationAsset = $this->findByClass($cOperation, $assetClass);

		$this->assertEquals(2, $cOperation->count(), 'la sortie du bien et sa valeur comptable, rien d\'autre');
		$this->assertEquals([self::VALUE, 0.0], [$this->sumByType($cOperationNetValue, \journal\Operation::DEBIT), $this->sumByType($cOperationNetValue, \journal\Operation::CREDIT)], 'le 657 est débité de la valeur entière');
		$this->assertEquals([0.0, self::VALUE], [$this->sumByType($cOperationAsset, \journal\Operation::DEBIT), $this->sumByType($cOperationAsset, \journal\Operation::CREDIT)], 'le compte du bien est crédité de la valeur entière');

		$cOperationSimulated = AssetLib::dispose($this->createAsset($assetClass, [
			'economicMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => Asset::WITHOUT,
			'fiscalDuration' => NULL,
		]), [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 1500.0,
		], simulate: TRUE);

		$this->assertEquals(
			round(1500.0 - self::VALUE, 2),
			AssetLib::getDisposalResult($cOperationSimulated, Asset::SALE, 1500.0)['result'],
			'le résultat annoncé est le prix moins la valeur du bien'
		);

		$this->assertEquals(Asset::SOLD, $eAssetReloaded['status'], 'la fiche est sortie');
		$this->assertEquals(1500.0, (float)$eAssetReloaded['amountSold'], 'le prix de vente est enregistré');

	}

	/**
	 * Le contrôle de clôture liste les sorties de l'exercice avec leur valeur nette, qu'il lisait
	 * dans la dernière période du plan. Un bien sans plan n'a pas de période : l'onglet tombait sur
	 * une TypeError dès qu'une telle fiche était sortie dans l'exercice.
	 */
	public function testNonAmortizableDisposalInClosingResult(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass, [
			'economicMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => Asset::WITHOUT,
			'fiscalDuration' => NULL,
		]);

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 1500.0,
		], simulate: FALSE);

		$eStructure = \structure\Structure::getConnected();

		// La préparation de l'écran de clôture, simulation du plan comprise
		\financialYear\ClosingLib::getChecksData($eStructure, $eFinancialYear);

		$eAssetDisposed = $eFinancialYear['cAssetDisposed']->find(fn($e) => $e->is($eAsset), limit: 1, default: new Asset());

		$this->assertTrue($eAssetDisposed->notEmpty(), 'la fiche est dans les sorties de l\'exercice');
		$this->assertEquals([], $eAssetDisposed['table'], 'sans plan, le tableau est vide');
		$this->assertEquals((float)self::VALUE, $eAssetDisposed['disposalNetValue'], 'sa valeur nette est sa valeur entière');
		$this->assertEquals(1500.0 - self::VALUE, $eAssetDisposed['disposalResult'], 'son résultat est le prix moins cette valeur');

		$html = new \ReflectionMethod(\financialYear\FinancialYearUi::class, 'showGainLossOnDisposalAsset')
			->invoke(new \financialYear\FinancialYearUi(), $eStructure, $eFinancialYear);

		$this->assertTrue($html !== '', 'l\'écran se rend');

	}

	/** Un bien amorti sort de la clôture à la valeur nette que son plan porte à la date de sortie. */
	public function testAmortizableDisposalInClosingResult(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass);
		$annuity = $this->annuity($eAsset, $eFinancialYear);

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 1500.0,
		], simulate: FALSE);

		\financialYear\ClosingLib::getChecksData(\structure\Structure::getConnected(), $eFinancialYear);

		$eAssetDisposed = $eFinancialYear['cAssetDisposed']->find(fn($e) => $e->is($eAsset), limit: 1, default: new Asset());

		$this->assertTrue($eAssetDisposed->notEmpty(), 'la fiche est dans les sorties de l\'exercice');
		$this->assertTrue($annuity > 0, 'le plan porte une annuité sur l\'exercice');
		$this->assertEquals(round(self::VALUE - $annuity, 2), round($eAssetDisposed['disposalNetValue'], 2), 'sa valeur nette est sa valeur moins l\'annuité de l\'exercice');
		$this->assertEquals(round(1500.0 - self::VALUE + $annuity, 2), $eAssetDisposed['disposalResult'], 'son résultat est le prix moins cette valeur');

	}

	/** Une dépréciation en cours est reprise à la sortie, et datée comme reprise. */
	public function testDepreciationIsRecoveredOnDisposal(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$depreciationClass = \account\AccountLabelLib::getDepreciationClassFromClass(\account\AccountLabelLib::pad($assetClass));

		// Le plan comptable agricole n'a pas de compte de dépréciation d'immobilisation : sans lui,
		// la reprise ne peut pas s'écriturer, et ce n'est pas au test de le créer.
		if(
			$this->assertDecorPresent($depreciationClass !== NULL, 'une classe de dépréciation pour la classe '.$assetClass) === FALSE
			or $this->requireAccounts([mb_substr($depreciationClass, 0, 3), \account\AccountSetting::RECOVERY_NORMAL_ON_ASSET_DEPRECIATION]) === FALSE
		) {
			return;
		}

		$eAsset = $this->createAsset($assetClass);

		$eDepreciation = new Depreciation([
			'asset' => $eAsset,
			'amount' => 400.0,
			'type' => Depreciation::NORMAL,
			'date' => $eFinancialYear['startDate'],
			'financialYear' => $eFinancialYear,
		]);
		Depreciation::model()->insert($eDepreciation);

		AssetLib::dispose(AssetLib::getById($eAsset['id']), [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => $eFinancialYear['endDate'],
		], simulate: FALSE);

		$cOperation = $this->getOperations($eAsset);

		$this->assertTrue($this->findByClass($cOperation, mb_substr($depreciationClass, 0, 3))->notEmpty(), 'la dépréciation est reprise au débit');
		$this->assertTrue($this->findByClass($cOperation, \account\AccountSetting::RECOVERY_NORMAL_ON_ASSET_DEPRECIATION)->notEmpty(), 'la reprise est enregistrée en produit');
		$this->assertDiffer(NULL, DepreciationLib::getById($eDepreciation['id'])['recoverDate'], 'la dépréciation est datée comme reprise');

	}

	/** Une dépréciation exceptionnelle se reprend sur le compte exceptionnel, pas le courant. */
	public function testExceptionalDepreciationUsesExceptionalRecovery(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$depreciationClass = \account\AccountLabelLib::getDepreciationClassFromClass(\account\AccountLabelLib::pad($assetClass));

		if(
			$this->assertDecorPresent($depreciationClass !== NULL, 'une classe de dépréciation pour la classe '.$assetClass) === FALSE
			or $this->requireAccounts([mb_substr($depreciationClass, 0, 3), \account\AccountSetting::RECOVERY_EXCEPTIONAL_ON_ASSET_DEPRECIATION]) === FALSE
		) {
			return;
		}

		$eAsset = $this->createAsset($assetClass);

		$eDepreciation = new Depreciation([
			'asset' => $eAsset,
			'amount' => 250.0,
			'type' => Depreciation::EXCEPTIONAL,
			'date' => $eFinancialYear['startDate'],
			'financialYear' => $eFinancialYear,
		]);
		Depreciation::model()->insert($eDepreciation);

		AssetLib::dispose(AssetLib::getById($eAsset['id']), [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => $eFinancialYear['endDate'],
		], simulate: FALSE);

		$cOperation = $this->getOperations($eAsset);

		$this->assertTrue($this->findByClass($cOperation, \account\AccountSetting::RECOVERY_EXCEPTIONAL_ON_ASSET_DEPRECIATION)->notEmpty(), 'reprise sur le compte exceptionnel');
		$this->assertEquals(0, $this->findByClass($cOperation, \account\AccountSetting::RECOVERY_NORMAL_ON_ASSET_DEPRECIATION)->count(), 'pas de reprise sur le compte courant');

	}

	/** Une simulation ne reprend pas les dépréciations : rien n'est écrit, rien n'est daté. */
	public function testSimulationLeavesDepreciationUntouched(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE) { return; }

		$assetClass = $this->amortizableAccountClass();
		if($this->requireAssetClass($assetClass) === FALSE) { return; }

		$eAsset = $this->createAsset($assetClass);

		$eDepreciation = new Depreciation([
			'asset' => $eAsset,
			'amount' => 300.0,
			'type' => Depreciation::NORMAL,
			'date' => $eFinancialYear['startDate'],
			'financialYear' => $eFinancialYear,
		]);
		Depreciation::model()->insert($eDepreciation);

		AssetLib::dispose(AssetLib::getById($eAsset['id']), [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => $eFinancialYear['endDate'],
		], simulate: TRUE);

		$this->assertEquals(0, $this->getOperations($eAsset)->count(), 'aucune écriture enregistrée');
		$this->assertEquals(NULL, DepreciationLib::getById($eDepreciation['id'])['recoverDate'], 'la dépréciation n\'est pas datée comme reprise');

	}

	/**
	 * 3 000 € mis en service deux ans avant l'exercice, 60 mois en comptabilité et 36 au fiscal, repris au premier
	 * jour de l'exercice par la saisie de la fiche (`build()`) : 1 200 € d'amortissement économique cumulé, et au 145
	 * l'avance du fiscal, 2 000 − 1 200 = 800 €. Le fiscal finit dans l'exercice : 1 000 contre 600 en comptabilité.
	 */
	private function createAssetExcessResumed(string $assetClass): Asset {

		$eFinancialYear = $this->eFinancialYear();
		$startDate = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -2 years'));

		return self::asset($eFinancialYear, [
			'accountNumber' => $assetClass,
			'accountLabel' => \account\AccountLabelLib::pad($assetClass),
			'value' => self::VALUE,
			'fiscalDuration' => 36,
			'isExcess' => TRUE,
			'acquisitionDate' => $startDate,
			'startDate' => $startDate,
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 1200.0,
			'excessAmortization' => 800.0,
		]);

	}

	/**
	 * Le dérogatoire non apuré est repris à la sortie : le solde repris à l'entrée dans l'outil (800 €,
	 * `createAssetExcessResumed()`) et la dotation dérogatoire de l'exercice de sortie, sorti à sa clôture
	 * après une année pleine : 3 000 / 3 − 3 000 / 5 = 400 €. Soit 1 200 € au débit du 145, et au crédit le
	 * même montant au compte de reprise du dérogatoire (`EXCESS_AMORTIZATION_RECOVERY_CLASS`, 78725).
	 *
	 * Le cas posait avant 300 € au 145 d'une fiche non reprise, que la saisie refuse (`unresumed`), et 200 €
	 * dotés à la main dans l'exercice de la sortie : 900 € repris, dont 400 de dotation. Le plan, qui ne dote pas
	 * le 145 au-delà de l'avance du cumul fiscal (400 au 31/12), n'y laissait que 100 € de dotation.
	 */
	public function testExcessAmortizationIsRecoveredOnDisposal(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE or $this->requireUser() === FALSE) { return; }

		// Le 78725 absent du plan de l'exercice y est créé au nom de l'utilisateur connecté, comme au geste de la sortie
		\user\ConnectionLib::setOnline($this->getUser());

		$assetClass = $this->amortizableAccountClass();
		if(
			$this->requireAssetClass($assetClass) === FALSE
			or $this->requireAccounts([\account\AccountSetting::EXCESS_AMORTIZATION_CLASS]) === FALSE
		) {
			return;
		}

		$eAsset = $this->createAssetExcessResumed($assetClass);

		$this->assertEquals(800.0, AmortizationLib::getExcessBalance($eAsset), 'le dérogatoire non apuré avant la sortie');

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => $eFinancialYear['endDate'],
		], simulate: FALSE);

		$cOperation = $this->getOperations($eAsset);

		$this->assertTrue($this->hasAccount(\account\AccountSetting::EXCESS_AMORTIZATION_RECOVERY_CLASS), 'le 78725 est au plan de l\'exercice après la sortie, créé depuis le plan générique s\'il manquait');
		$this->assertTrue($this->findByClass($cOperation, \account\AccountSetting::EXCESS_AMORTIZATION_CLASS)->notEmpty(), 'les amortissements dérogatoires sont soldés');
		$this->assertTrue($this->findByClass($cOperation, \account\AccountSetting::EXCESS_AMORTIZATION_RECOVERY_CLASS)->notEmpty(), 'la reprise dérogatoire est enregistrée en produit');

		$cOperationExcess = $this->findByClass($cOperation, \account\AccountSetting::EXCESS_AMORTIZATION_CLASS);
		$cOperationRecovery = $this->findByClass($cOperation, \account\AccountSetting::EXCESS_AMORTIZATION_RECOVERY_CLASS);

		$this->assertEquals(1200.0, $this->sumByType($cOperationExcess, \journal\Operation::DEBIT), 'la reprise débite le 145 du solde repris et de la dotation de la sortie');
		$this->assertEquals(400.0, $this->sumByType($cOperationExcess, \journal\Operation::CREDIT), 'la reprise ne crédite pas le 145, qui ne porte au crédit que la dotation de la sortie');
		$this->assertEquals(1200.0, $this->sumByType($cOperationRecovery, \journal\Operation::CREDIT), 'la reprise crédite le 78725 du même montant');
		$this->assertEquals(0.0, $this->sumByType($cOperationRecovery, \journal\Operation::DEBIT), 'la reprise ne débite pas le 78725');
		$this->assertEquals(0.0, AmortizationLib::getExcessBalance(AssetLib::getById($eAsset['id'])), 'le 145 de la fiche est soldé');
		$this->assertEquals(800.0, round((float)AssetLib::getById($eAsset['id'])['excessAmortization'], 2), 'le solde repris reste celui de la fiche');

		// La simulation annonce les mêmes montants que ce que la cession écrit
		$eAssetSimulated = $this->createAssetExcessResumed($assetClass);

		$cOperationSimulated = AssetLib::dispose($eAssetSimulated, [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => $eFinancialYear['endDate'],
		], simulate: TRUE);

		$this->assertEquals(
			1200.0,
			$this->sumByType($this->findByClass($cOperationSimulated, \account\AccountSetting::EXCESS_AMORTIZATION_RECOVERY_CLASS), \journal\Operation::CREDIT),
			'la simulation reprend le même montant'
		);

		// Le registre part du solde repris, et finit sur ce que la cession reprend
		$line = NULL;
		foreach(AmortizationLib::getByFinancialYear($eFinancialYear, 'asset') as $amortization) {
			if($amortization['id'] === $eAsset['id']) {
				$line = $amortization;
			}
		}

		$this->assertEquals(800.0, round($line['excess']['startFinancialYearValue'], 2), 'le registre ouvre l\'exercice sur le solde repris');

	}

	/**
	 * Pose le journal d'un compte, le temps de la transaction du test, sur le plan où recoverExcess() le lit : le 145 sur
	 * celui que askByClass() choisit sans exercice, le 78725 sur celui de l'exercice de la sortie, où il est créé quand il
	 * manque, comme le plan agricole d'un exercice ouvert avant son entrée au plan générique.
	 */
	private function setAccountJournal(string|int $class, \journal\JournalCode $eJournalCode): void {

		$eAccount = ((string)$class === \account\AccountSetting::EXCESS_AMORTIZATION_RECOVERY_CLASS)
			? \account\AccountLib::getOrCreateFromGeneric((string)$class, $this->eFinancialYear())
			: \account\AccountLib::askByClass((string)$class);
		$eAccount['journalCode'] = $eJournalCode;

		\account\AccountLib::update($eAccount, ['journalCode']);

	}

	/**
	 * La reprise du dérogatoire à la sortie s'écrit au journal du compte, et en opérations diverses
	 * quand le compte n'en a pas, comme la dotation de la clôture. Elle reprenait le journal du compte
	 * sans repli, et un 145 ou un 78725 sans journal laissait les deux écritures hors de tout journal,
	 * seules de leur pièce à l'être.
	 */
	public function testExcessRecoveryIsWrittenToTheAccountJournalOrOD(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE or $this->requireUser() === FALSE) { return; }

		// Le 78725 absent du plan de l'exercice y est créé au nom de l'utilisateur connecté, comme au geste de la sortie
		\user\ConnectionLib::setOnline($this->getUser());

		$assetClass = $this->amortizableAccountClass();
		$classes = [\account\AccountSetting::EXCESS_AMORTIZATION_CLASS, \account\AccountSetting::EXCESS_AMORTIZATION_RECOVERY_CLASS];

		if(
			$this->requireAssetClass($assetClass) === FALSE
			or $this->requireAccounts([\account\AccountSetting::EXCESS_AMORTIZATION_CLASS]) === FALSE
		) {
			return;
		}

		foreach([
			'sans journal au compte' => [new \journal\JournalCode(), \journal\JournalSetting::JOURNAL_CODE_OD],
			'avec un journal au compte' => [\journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN), \journal\JournalSetting::JOURNAL_CODE_OD_BILAN],
		] as $case => [$eJournalCodeAccount, $codeExpected]) {

			foreach($classes as $class) {
				$this->setAccountJournal($class, $eJournalCodeAccount);
			}

			$eAsset = $this->createAssetExcessResumed($assetClass);

			AssetLib::dispose($eAsset, [
				'disposalReason' => Asset::SCRAPPING,
				'endedDate' => $eFinancialYear['endDate'],
			], simulate: FALSE);

			$cOperation = \journal\OperationAsset::model()
				->select(['operation' => ['accountLabel', 'type', 'journalCode' => ['code']]])
				->whereAsset($eAsset)
				->getCollection()
				->getColumnCollection('operation');

			// La sortie dote aussi le dérogatoire de son exercice, au crédit du 145 : seule la reprise est lue ici.
			foreach([\account\AccountSetting::EXCESS_AMORTIZATION_CLASS => \journal\Operation::DEBIT, \account\AccountSetting::EXCESS_AMORTIZATION_RECOVERY_CLASS => \journal\Operation::CREDIT] as $class => $type) {

				$cOperationRecovery = $this->findByClass($cOperation, $class)->find(fn($e) => $e['type'] === $type);

				$this->assertEquals(1, $cOperationRecovery->count(), $case.', la reprise écrit une ligne au '.$class);
				$this->assertEquals([$codeExpected], array_values(array_unique($cOperationRecovery->getColumnCollection('journalCode')->getColumn('code'))), $case.', la reprise au '.$class.' s\'écrit au journal '.$codeExpected);

			}

		}

	}

	/**
	 * Une cession partielle ne reprend que la part cédée du dérogatoire : sur 1 200 € non apurés, les 800 €
	 * repris à l'entrée dans l'outil (`createAssetExcessResumed()`) et les 400 € que la sortie dote sur l'année
	 * pleine (3 000 / 3 − 3 000 / 5), un tiers du bien cédé reprend 400 €, et la part conservée porte les 800 €
	 * restés au 145. Avant, sur le décor de 300 € au 145 d'une fiche non reprise et de 200 € dotés à la main :
	 * 900 € non apurés, 300 € repris, 600 € conservés.
	 */
	public function testExcessAmortizationOnPartialDisposal(): void {

		$eFinancialYear = $this->eFinancialYear();
		if($this->requireFinancialYear($eFinancialYear) === FALSE or $this->requireUser() === FALSE) { return; }

		// Le 78725 absent du plan de l'exercice y est créé au nom de l'utilisateur connecté, comme au geste de la sortie
		\user\ConnectionLib::setOnline($this->getUser());

		$assetClass = $this->amortizableAccountClass();
		if(
			$this->requireAssetClass($assetClass) === FALSE
			or $this->requireAccounts([\account\AccountSetting::EXCESS_AMORTIZATION_CLASS]) === FALSE
		) {
			return;
		}

		$eAsset = $this->createAssetExcessResumed($assetClass);

		AssetLib::disposePartially($eAsset, round(self::VALUE / 3, 2), [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => $eFinancialYear['endDate'],
		], simulate: FALSE);

		$cOperationRecovery = $this->findByClass($this->getOperations($eAsset), \account\AccountSetting::EXCESS_AMORTIZATION_RECOVERY_CLASS);

		$eAssetKept = Asset::model()
			->select(['id', 'excessAmortization', 'excessRecovery'])
			->whereSplitFrom($eAsset)
			->get();

		$this->assertEquals(400.0, $this->sumByType($cOperationRecovery, \journal\Operation::CREDIT), 'la reprise porte sur le tiers cédé');
		$this->assertEquals([800.0, 0.0], [round((float)$eAssetKept['excessAmortization'], 2), round((float)$eAssetKept['excessRecovery'], 2)], 'la part conservée porte ce qui reste au 145');

	}

}
?>
