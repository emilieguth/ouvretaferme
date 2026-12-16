<?php
namespace town;

/**
 * Les immobilisations achetées que la fiche « Les investissements » du bourg liste : celles dont la date d'achat tombe
 * entre le début de l'exercice et le dernier jour montré, chacune une fois, et seulement pour qui a le droit de lire le
 * registre des immobilisations.
 *
 * Les fiches se posent dans l'exercice ouvert de F1, l'horloge figée à sa clôture pour que tous ses mois soient montrés.
 *
 * Lancement : dev/test package=town file=Assets
 */
class AssetsTest extends \account\AccountingTest {

	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;

	public function setUp(): void {

		parent::setUp();

		$this->setClock('2026-12-31 18:00:00');

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();

	}

	/**
	 * Le membre connecté est une propriété de processus, que la transaction du test n'annule pas.
	 */
	public function tearDown(): void {

		\structure\MemberLib::setViewCached('viewAccountingYear', $this->eStructure, new \financialYear\FinancialYear());

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	private static function getMemberCache(): \ReflectionProperty {
		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
	}

	/**
	 * Connecte un membre au rôle donné, posé dans le cache de `MemberLib` comme le fait `AccountingAnalyzeRightsTest` :
	 * les droits se lisent par la chaine du produit, sans rôle écrit en base.
	 */
	private function connectAs(string $accounting, bool $accountingAnalyze): \structure\Structure {

		$eUser = new \user\User(['id' => 910500]);
		\user\ConnectionLib::setOnline($eUser);

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			// Venu aujourd'hui : la page jouée ne date pas sa visite sur un membre qui n'est pas en base
			'visitedAt' => \Clock::datetime(),
			'role' => new \structure\Role([
				'admin' => FALSE,
				'accounting' => $accounting,
				'accountingAnalyze' => $accountingAnalyze,
				'selling' => FALSE,
				'planning' => \structure\Role::DENIED,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$property = self::getMemberCache();
		$property->setValue(NULL, [$eUser['id'] => new \Collection([$this->eStructure['id'] => $eMember])] + $property->getValue());

		// L'exercice que le membre regarde, que la page jouée reprend
		\structure\MemberLib::setViewCached('viewAccountingYear', $this->eStructure, $this->eFinancialYear());

		return $this->eStructure;

	}

	private function eFinancialYear(): \financialYear\FinancialYear {
		return $this->financialYearByYear('2026');
	}

	/**
	 * Une fiche saisie comme le formulaire la poste (`AssetFixtureTest::asset()`), achetée et mise en service à `$date`.
	 */
	private function createAsset(string $description, float $value, string $date, array $input = []): \asset\Asset {

		return \asset\AssetFixtureTest::asset($this->eFinancialYear(), $input + [
			'description' => $description,
			'value' => $value,
			'acquisitionDate' => $date,
			'startDate' => $date,
		]);

	}

	/**
	 * Rattache une fiche à une autre par `splitFrom` ou `assetInProgress`. Le produit pose ces liens dans une cession
	 * partielle ou une mise en service, avec leurs écritures ; la lecture éprouvée ici ne regarde que le lien.
	 * Sans `build()` : il vérifierait qu'une valeur postée désigne une fiche de la structure, et rien n'est posté ici,
	 * la fiche liée vient d'être créée par le test.
	 */
	private function link(\asset\Asset $eAsset, string $property, \asset\Asset $eAssetLinked): void {

		$eAsset[$property] = $eAssetLinked;

		\asset\AssetLib::update($eAsset, [$property]);

	}

	private function getAssets(\financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): array {

		if($eFinancialYear->empty()) {
			$eFinancialYear = $this->eFinancialYear();
		}

		return TownLib::getAssets($eFinancialYear, \overview\AnalysisLib::getPeriods($eFinancialYear), \account\AccountLib::getLabels($this->eStructure, $eFinancialYear));

	}

	private function getLabel(string $account): string {
		return \account\AccountLib::findLabel(\account\AccountLib::getLabels($this->eStructure, $this->eFinancialYear()), $account) ?? '';
	}

	/**
	 * La désignation d'une fiche est libre, elle peut nommer le vendeur ou la personne pour qui le bien est acheté : elle
	 * ne part pas, ni rien qui s'en déduise. Une chambre froide ou un quad partent comme tout autre bien, que le tracteur
	 * rapporte en caisse (décidé le 2026-10-31). Un compte d'immobilisation que la structure a ouvert part sous le libellé
	 * du compte du plan dont il dépend.
	 */
	public function testAssetsCarryNoDesignation(): void {

		$eFinancialYear = $this->eFinancialYear();
		$description = 'Matériel de Paulette Bourg';

		// Sans build(), qui vérifierait que la classe est libre et rattachée au plan : le cas ne lit que le libellé
		\account\AccountLib::create(new \account\Account([
			'financialYear' => $eFinancialYear,
			'class' => '21549',
			'description' => $description,
			'custom' => TRUE,
			'visible' => TRUE,
			'status' => \account\Account::ACTIVE,
			// SPECIAL(user) ne se peuple pas hors session web
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]));

		$this->createAsset('Tracteur acheté à Paulette Bourg', 9000.00, '2026-01-10', ['accountLabel' => '21549000']);
		$this->createAsset('Chambres-froides', 8000.00, '2026-02-10');
		$this->createAsset('QUAD Yamaha', 7000.00, '2026-03-10');
		$this->createAsset('Quads', 6000.00, '2026-04-10');
		$this->createAsset('Chambre de semis', 4000.00, '2026-06-10');

		$this->assertEquals([['month', 'label', 'value', 'equipment']], array_values(array_unique(array_map(array_keys(...), $this->getAssets()), SORT_REGULAR)), 'une chambre froide ou un quad partent sous les mêmes clés que tout autre bien');

		$payload = TownLib::getPayload($this->eStructure, $eFinancialYear, withAssets: TRUE);
		$json = json_encode($payload, JSON_UNESCAPED_UNICODE);

		$this->assertEquals($this->getLabel('2154'), $payload['assets'][0]['label'], 'le compte ouvert par la structure prend le libellé du 2154');
		$this->assertFalse(str_contains($json, 'Paulette') or str_contains($json, 'Yamaha') or str_contains($json, 'semis') or preg_match('/froide|quad/iu', $json) === 1, 'ni la désignation ni le libellé saisi ne partent, ni le nom d\'une chambre froide ou d\'un quad');

	}

	public function testAssetsBoughtInTheFinancialYear(): void {

		$this->createAsset('Motoculteur', 1800.00, '2026-03-15');
		$this->createAsset('Serre', 12500.50, '2026-11-02');
		$this->createAsset('Chambre froide', 4200.00, '2026-01-01');

		$label = $this->getLabel('2154');

		$this->assertEquals([
			['month' => 10, 'label' => $label, 'value' => 12500.50, 'equipment' => TRUE],
			['month' => 0, 'label' => $label, 'value' => 4200.00, 'equipment' => TRUE],
			['month' => 2, 'label' => $label, 'value' => 1800.00, 'equipment' => TRUE],
		], $this->getAssets(), 'une ligne par fiche, au rang de son mois d\'achat, les plus grosses d\'abord');

	}

	/**
	 * Le matériel et les autres immobilisations corporelles sont des équipements, que le tracteur rapporte du dépôt ; une
	 * construction ou un bien incorporel n'en est pas un. Chaque fiche porte ses quatre clés et rien d'autre : son compte
	 * ne descend pas jusqu'à la page.
	 */
	public function testAssetsSayWhetherTheyAreEquipment(): void {

		$this->createAsset('Motoculteur', 1800.00, '2026-03-15');
		$this->createAsset('Utilitaire', 9000.00, '2026-04-02', ['accountNumber' => '218', 'accountLabel' => '21820000']);
		$this->createAsset('Hangar', 25000.00, '2026-05-10', ['accountNumber' => '213', 'accountLabel' => '21300000']);
		$this->createAsset('Logiciel', 600.00, '2026-06-01', ['accountNumber' => '205', 'accountLabel' => '20500000']);

		$assets = $this->getAssets();

		$this->assertEquals([4 => FALSE, 3 => TRUE, 2 => TRUE, 5 => FALSE], array_column($assets, 'equipment', 'month'), 'le 215 et le 218 sont des équipements, le 213 et le 205 n\'en sont pas');
		$this->assertEquals([4 => $this->getLabel('213'), 3 => $this->getLabel('2182'), 2 => $this->getLabel('2154'), 5 => $this->getLabel('205')], array_column($assets, 'label', 'month'), 'chaque fiche sous le libellé du compte de son plan');
		$this->assertEquals([['month', 'label', 'value', 'equipment']], array_values(array_unique(array_map(array_keys(...), $assets), SORT_REGULAR)), 'chaque fiche porte exactement son mois, son libellé, sa valeur et sa nature, jamais sa désignation');

	}

	public function testAssetBoughtBeforeTheFinancialYearIsLeftOut(): void {

		$this->createAsset('Tracteur repris', 30000.00, '2024-05-10', ['resumeDate' => $this->eFinancialYear()['startDate']]);

		$this->assertEquals([], $this->getAssets(), 'une fiche achetée avant l\'exercice n\'est pas un achat de l\'exercice');

	}

	public function testAssetBoughtAfterTheLastShownDayIsLeftOut(): void {

		$this->createAsset('Motoculteur', 1800.00, '2026-03-15');
		$this->createAsset('Serre', 12500.50, '2026-11-02');

		// En juin, la frise s'arrête à juin : novembre n'a pas de rang
		$this->setClock('2026-06-15 10:00:00');

		$this->assertEquals([1800.00], array_column($this->getAssets(), 'value'), 'une fiche datée après le dernier mois montré attend son mois');

	}

	public function testAssetWithoutAcquisitionDateIsLeftOut(): void {

		$eAsset = $this->createAsset('Bien repris sans date', 900.00, '2026-03-15');

		$this->assertEquals([900.00], array_column($this->getAssets(), 'value'), 'datée, la fiche est dans l\'exercice');

		// Le formulaire demande une date d'achat, un import de registre peut n'en donner aucune : la fiche se pose datée, puis
		// sa date se retire par le Lib
		$eAsset['acquisitionDate'] = NULL;
		\asset\AssetLib::update($eAsset, ['acquisitionDate']);

		$this->assertEquals([], $this->getAssets(), 'une fiche sans date d\'achat n\'est dans aucun exercice');

	}

	public function testGrantIsNotAnAsset(): void {

		$this->createAsset('Subvention de la serre', 6000.00, '2026-04-01', ['accountNumber' => '131', 'accountLabel' => '13100000']);

		$this->assertEquals([], $this->getAssets(), 'une subvention d\'investissement n\'est pas une immobilisation achetée');

	}

	public function testPartialDisposalCountsItsAssetOnce(): void {

		$eAsset = $this->createAsset('Lot de serres', 9000.00, '2026-02-10');
		$eAssetKept = $this->createAsset('Lot de serres, part conservée', 6000.00, '2026-02-10');

		$this->link($eAssetKept, 'splitFrom', $eAsset);

		$this->assertEquals([['month' => 1, 'label' => $this->getLabel('2154'), 'value' => 9000.00, 'equipment' => TRUE]], $this->getAssets(), 'la part conservée redit la date d\'achat de la fiche d\'origine, qui reste seule comptée, à sa valeur entière');

	}

	/**
	 * Une immobilisation en cours n'a pas de date d'achat, le formulaire la lui retire, et la fiche qui la reprend porte
	 * celle de sa mise en service : aucune des deux n'est un achat daté dans l'exercice.
	 */
	public function testAssetInProgressIsLeftOutBeforeAndAfterItIsPutIntoService(): void {

		$eAssetInProgress = $this->createAsset('Hangar en construction', 25000.00, '2026-02-01', ['accountNumber' => '231', 'accountLabel' => '23100000']);

		$this->assertEquals(NULL, $eAssetInProgress['acquisitionDate'], 'la fiche en cours se pose sans date d\'achat');
		$this->assertEquals([], $this->getAssets(), 'et n\'entre pas tant qu\'elle est en cours');

		$eAsset = $this->createAsset('Hangar', 25000.00, '2026-08-01');

		$this->assertEquals([25000.00], array_column($this->getAssets(), 'value'), 'le contrôle sait distinguer : la même fiche sans lien est un achat');

		$this->link($eAsset, 'assetInProgress', $eAssetInProgress);

		$this->assertEquals([], $this->getAssets(), 'la mise en service est un reclassement, pas un achat');

	}

	/**
	 * Un exercice ouvert au 1er avril : la fenêtre seule change, les fiches restent celles de la structure.
	 */
	public function testFinancialYearStartingInApril(): void {

		$this->createAsset('Motoculteur', 1800.00, '2026-03-15');
		$this->createAsset('Remorque', 2600.00, '2026-05-04');

		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYear['startDate'] = '2026-04-01';

		$this->assertEquals([['month' => 1, 'label' => $this->getLabel('2154'), 'value' => 2600.00, 'equipment' => TRUE]], $this->getAssets($eFinancialYear), 'mars est sorti, mai est le deuxième mois');

	}

	/**
	 * La désignation et la valeur d'une fiche sont du registre des immobilisations : la charge ne les porte que si
	 * l'appelant le demande, et la page ne reçoit alors pas non plus le titre de leur bloc.
	 */
	public function testAssetsLeaveOnlyWhenAsked(): void {

		$this->createAsset('Motoculteur', 1800.00, '2026-03-15');

		$eFinancialYear = $this->eFinancialYear();

		// `getTexts()` est protégée : la page ne la lit que par `get()`, qui demande une paire cuite
		$ui = new class extends TownUi {
			public function readTexts(\structure\Structure $eStructure, array $payload): array {
				return $this->getTexts($eStructure, $payload, new \Collection());
			}
		};

		// Les mots de la page portent le nom de la structure, que le test n'a pas
		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		$payload = TownLib::getPayload($this->eStructure, $eFinancialYear);

		$this->assertFalse(array_key_exists('assets', $payload), 'sans la demande, la charge ne porte pas les fiches');
		$this->assertFalse(array_key_exists('assets', $ui->readTexts($eStructure, $payload)['sheet']), 'ni la page le titre de leur bloc');

		$payload = TownLib::getPayload($this->eStructure, $eFinancialYear, withAssets: TRUE);

		$this->assertEquals([1800.00], array_column($payload['assets'], 'value'), 'avec elle, les fiches descendent');
		$this->assertTrue(array_key_exists('assets', $ui->readTexts($eStructure, $payload)['sheet']), 'et le titre de leur bloc');
		$this->assertEquals(5, TownSetting::PAYLOAD_VERSION, 'le modèle des fiches a disparu de la charge : la version a monté');

	}

	/**
	 * Le rôle d'analyse ouvre le bourg et pas le registre : la page jouée par sa route ne lui envoie pas les fiches, et
	 * les envoie à qui lit la comptabilité.
	 */
	public function testAnalysisRoleDoesNotReceiveAssets(): void {

		$this->createAsset('Motoculteur', 1800.00, '2026-03-15');

		// La page ne prépare le bourg que pour un exercice qui a des écritures : le règlement du motoculteur
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach([['2154', \journal\Operation::DEBIT], ['512', \journal\Operation::CREDIT]] as [$accountNumber, $type]) {

			\journal\OperationLib::createFromValues([
				'financialYear' => $this->eFinancialYear()['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'date' => '2026-03-15',
				'paymentDate' => NULL,
				'description' => 'Test des immobilisations du bourg',
				'document' => 'Test des immobilisations du bourg',
				'amount' => 1800.00,
				'type' => $type,
				'vatRate' => 0,
			]);

		}

		// Le bourg ne s'ouvre que sur un exercice clos. La clôture se porte sur l'élément mémoïsé de `getAll()`, que la page
		// reprend, sans rien écrire en base : `ClosingLib::closeFinancialYear()` passerait par les contrôles de clôture et
		// l'à-nouveau, que ce test n'éprouve pas, et la page ne lit que ces deux colonnes. `tearDown()` oublie l'élément avec
		// la mémoïsation
		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYear['status'] = \financialYear\FinancialYear::CLOSE;
		$eFinancialYear['closeDate'] = '2026-12-31';

		$this->connectAs(\structure\Role::DENIED, accountingAnalyze: TRUE);

		$this->assertTrue($this->eStructure->canAnalyzeAccounting(), 'le rôle d\'analyse entre dans le bourg');
		$this->assertFalse($this->eStructure->canObserveAccounting(), 'sans lire le registre');

		$payload = $this->getPagePayload();

		$this->assertTrue(array_key_exists('places', $payload), 'la page lui envoie le bourg');
		$this->assertFalse(array_key_exists('assets', $payload), 'sans les fiches d\'immobilisation');

		$this->connectAs(\structure\Role::LIMITED, accountingAnalyze: FALSE);

		$this->assertEquals([1800.00], array_column($this->getPagePayload()['assets'], 'value'), 'qui lit la comptabilité les reçoit');

	}

	/**
	 * La charge que la page du bourg prépare pour le membre connecté, jouée par sa route (forme de
	 * `journal\SearchEmptyTest::executePage()`).
	 */
	private function getPagePayload(): array {

		// HttpRoute pose LIME_URL, pas le lanceur de tests
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		// StructureLib::load() lit REQUEST('structure')
		$request = ['structure' => (string)$this->eStructure['id']];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$request, [], $request];

		$data = new \stdClass();
		// Ce que `main\PageLib::common()` pose en HTTP, à la main comme dans `EntryFixture.t.php` : sans la 3D, le cas ne lit pas
		// le bouton de l'éditeur d'avatar (`EntryTest::testAvatarButtonFollowsTheEditor()`)
		$data->eUserOnline = \user\ConnectionLib::getOnline();
		$data->hasAvatar = FALSE;

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, '@/analyses/comptabilite-3d'), $data);
		} catch(\ViewAction) {
			return $data->scene['payload'];
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		throw new \Exception('La page du bourg n\'a pas rendu sa vue');

	}

}
?>
