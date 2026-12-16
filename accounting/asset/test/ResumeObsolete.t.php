<?php
namespace asset;

/**
 * Une date de reprise qui n'a plus d'objet : `Asset::isResumeObsolete()`, l'étape
 * `startDate.resumeObsolete` qui refuse d'y conduire une fiche en modification, et
 * `resumeDate.inconsistent` qui refuse d'en créer une.
 *
 * La reprise porte ce qui a été amorti avant elle. Elle n'a plus d'objet pour un bien acquis après
 * elle (cas A), ou pour un bien acquis avant elle mais mis en service à partir d'elle et amorti en
 * linéaire ou sans amortissement des deux côtés (cas B linéaire) : un plan linéaire ne court qu'à
 * partir de la mise en service. Un plan dégressif court dès le mois d'acquisition, sa reprise garde
 * donc un objet.
 *
 * La fiche se modifie par la liste complète de `AssetLib::getPropertiesUpdate()`, comme le formulaire
 * et l'API la repostent. Les cas d'API passent par `callApi()` et répondent en 400.
 *
 * Lancement : dev/test package=asset file=ResumeObsolete
 */
class ResumeObsoleteTest extends \dev\ApiTest {

	private \financialYear\FinancialYear $eFinancialYear;

	protected function getTransactionModel(): \ModuleModel {
		return new AssetModel();
	}

	public function setUp(): void {

		parent::setUp();

		$this->eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		// Asset::build() lit le régime de l'exercice sélectionné sur la structure connectée, que
		// StructureLib::load() pose sur le web et que rien ne pose en ligne de commande.
		\structure\Structure::getConnected()['eFinancialYear'] = $this->eFinancialYear;

	}

	/**
	 * Le décor : un exercice ouvert commencé avant aujourd'hui, pour que le lendemain de la reprise
	 * soit passé, et précédé d'un exercice, pour qu'une acquisition antérieure à la reprise tombe dans
	 * la comptabilité de la structure. Seul le premier jour d'un exercice ne le monte pas.
	 */
	private function requireDecor(): bool {

		return $this->assertTrue(
			$this->eFinancialYear->notEmpty() and $this->day(1) <= \Clock::date(),
			'la structure '.static::STRUCTURE.' porte un exercice ouvert commencé avant aujourd\'hui'
		);

	}

	/** La date de reprise de toutes les fiches du test : le premier jour de l'exercice ouvert. */
	private function resume(): string {
		return $this->eFinancialYear['startDate'];
	}

	/** Un jour compté depuis la reprise, négatif pour un jour qui la précède. */
	private function day(int $days): string {
		return date('Y-m-d', strtotime($this->eFinancialYear['startDate'].' '.sprintf('%+d', $days).' DAY'));
	}

	/** Une fiche hors base, pour le prédicat seul. */
	private function predicate(?string $acquisitionDate, ?string $startDate, string $economicMode, string $fiscalMode): bool {

		return new Asset([
			'acquisitionDate' => $acquisitionDate,
			'startDate' => $startDate,
			'economicMode' => $economicMode,
			'fiscalMode' => $fiscalMode,
		])->isResumeObsolete($this->resume());

	}

	/** La saisie de création, linéaire sur cinq ans des deux côtés, acquise et mise en service 200 jours avant la reprise. */
	private function getInputCreate(array $input = []): array {

		return $input + [
			'accountNumber' => '215',
			'accountLabel' => '21540000',
			'acquisitionDate' => $this->day(-200),
			'acquisitionVat' => TRUE,
			'value' => 6000.0,
			'residualValue' => 0.0,
			'economicMode' => Asset::LINEAR,
			'fiscalMode' => Asset::LINEAR,
			'startDate' => $this->day(-200),
			'description' => 'TEST reprise sans objet '.uniqid(),
			'economicDuration' => 60,
			'economicDurationScale' => 'month',
			'fiscalDuration' => 60,
			'fiscalDurationScale' => 'month',
			'isExcess' => FALSE,
			'resumeDate' => $this->resume(),
			'economicAmortization' => 600.0,
		];

	}

	private function buildCreate(Asset $eAsset, array $input): \FailWatch {

		$fw = new \FailWatch();

		$eAsset->build(AssetLib::getPropertiesCreate(), $this->getInputCreate($input));

		return $fw;

	}

	/** Une fiche saisie comme le formulaire la poste, que la création doit accepter. */
	private function createAsset(array $input = []): Asset {

		$eAsset = new Asset();

		$fw = $this->buildCreate($eAsset, $input);

		$this->assertTrue($fw->ok(), 'la fiche du cas est acceptée à la création : '.$fw);

		$eAsset['createdBy'] = AssetFixtureTest::getUserByStructure($this->eStructure);

		AssetLib::create($eAsset);

		return AssetLib::getById($eAsset['id']);

	}

	/** Toute la liste de modification, reprise de la fiche et surchargée par `$input`. */
	private function getInputUpdate(Asset $eAsset, array $input = []): array {

		return $input + [
			'acquisitionDate' => $eAsset['acquisitionDate'],
			'acquisitionVat' => $eAsset['acquisitionVat'],
			'accountNumber' => $eAsset['accountNumber'],
			'accountLabel' => $eAsset['accountLabel'],
			'value' => $eAsset['value'],
			'residualValue' => $eAsset['residualValue'],
			'economicMode' => $eAsset['economicMode'],
			'fiscalMode' => $eAsset['fiscalMode'],
			'startDate' => $eAsset['startDate'],
			'description' => $eAsset['description'],
			'economicDuration' => $eAsset['economicDuration'],
			'economicDurationScale' => 'month',
			'fiscalDuration' => $eAsset['fiscalDuration'],
			'fiscalDurationScale' => 'month',
			'isExcess' => $eAsset['isExcess'],
			'economicAmortization' => $eAsset['economicAmortization'],
			'excessAmortization' => $eAsset['excessAmortization'],
		];

	}

	private function buildUpdate(Asset $eAsset, array $input): \FailWatch {

		$fw = new \FailWatch();

		$eAsset->build(AssetLib::getPropertiesUpdate(), $this->getInputUpdate($eAsset, $input));

		return $fw;

	}

	/** Le corps d'une modification par l'API, qui exige toute la liste. */
	private function getBody(Asset $eAsset, array $values = []): array {

		$body = $values + $this->getInputUpdate($eAsset);

		unset($body['economicDurationScale'], $body['fiscalDurationScale'], $body['excessAmortization']);

		return $body;

	}

	public function testPredicate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->assertTrue($this->predicate($this->day(1), $this->day(1), Asset::DEGRESSIVE, Asset::DEGRESSIVE), 'A : acquis après la reprise, quel que soit le mode');
		$this->assertFalse($this->predicate($this->day(0), $this->day(1), Asset::DEGRESSIVE, Asset::DEGRESSIVE), 'acquis le jour de la reprise, en dégressif : la reprise garde son objet');

		$this->assertTrue($this->predicate($this->day(-200), $this->day(0), Asset::LINEAR, Asset::LINEAR), 'B linéaire : mis en service le jour de la reprise');
		$this->assertTrue($this->predicate($this->day(-200), $this->day(1), Asset::LINEAR, Asset::WITHOUT), 'B linéaire : sans amortissement fiscal');
		$this->assertTrue($this->predicate($this->day(-200), $this->day(1), Asset::WITHOUT, Asset::WITHOUT), 'B sans amortissement des deux côtés');
		$this->assertFalse($this->predicate($this->day(-200), $this->day(-1), Asset::LINEAR, Asset::LINEAR), 'linéaire mis en service la veille de la reprise : la reprise garde son objet');

		$this->assertFalse($this->predicate($this->day(-200), $this->day(1), Asset::DEGRESSIVE, Asset::DEGRESSIVE), 'B dégressif : la reprise garde son objet');
		$this->assertFalse($this->predicate($this->day(-200), $this->day(1), Asset::LINEAR, Asset::DEGRESSIVE), 'dégressif fiscal seul : la reprise garde son objet');
		$this->assertFalse($this->predicate($this->day(-200), $this->day(1), Asset::DEGRESSIVE, Asset::LINEAR), 'dégressif économique seul : la reprise garde son objet');

		$this->assertTrue($this->predicate(NULL, $this->day(1), Asset::LINEAR, Asset::LINEAR), 'acquisition vide, mise en service après la reprise, en linéaire');
		$this->assertFalse($this->predicate(NULL, $this->day(-1), Asset::LINEAR, Asset::LINEAR), 'acquisition vide, mise en service avant la reprise');
		$this->assertFalse($this->predicate(NULL, NULL, Asset::LINEAR, Asset::LINEAR), 'ni acquisition ni mise en service');

	}

	public function testUpdateRefusesAcquisitionMovedAfterResume(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		$fw = $this->buildUpdate($eAsset, ['acquisitionDate' => $this->day(1), 'startDate' => $this->day(1)]);

		$this->assertTrue($fw->has('Asset::startDate.resumeObsolete'), 'l\'acquisition déplacée après la reprise est refusée : '.$fw);

		// Le message cite la date de reprise de la fiche, que le formulaire de modification ne montre pas, et se pose sous la mise en service.
		// Les dates postées tombent au jour 1, la reprise au jour 0 : une date postée passée au message à la place de la reprise se verrait.
		$formatted = array_values(array_filter($fw->format(), fn(array $fail) => $fail[0] === 'Asset::startDate.resumeObsolete'));
		$this->assertEquals(1, count($formatted), 'le refus est formaté une fois : '.$fw);
		$this->assertTrue(str_contains((string)$formatted[0][1], \util\DateUi::numeric($this->day(0), \util\DateUi::DATE)), 'le message cite la date de reprise : '.$formatted[0][1]);
		$this->assertFalse(str_contains((string)$formatted[0][1], \util\DateUi::numeric($this->day(1), \util\DateUi::DATE)), 'le message ne cite pas la date postée : '.$formatted[0][1]);
		$this->assertEquals('startDate', $formatted[0][2], 'le refus se pose sous la mise en service');

	}

	public function testUpdateRefusesLinearStartMovedToResume(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		$fw = $this->buildUpdate($eAsset, ['startDate' => $this->day(0)]);

		$this->assertTrue($fw->has('Asset::startDate.resumeObsolete'), 'la mise en service d\'un linéaire déplacée au jour de la reprise est refusée : '.$fw);

	}

	public function testUpdateRefusesDegressiveBecomingLinear(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset([
			'economicMode' => Asset::DEGRESSIVE,
			'fiscalMode' => Asset::DEGRESSIVE,
			'startDate' => $this->day(1),
		]);

		$this->assertEquals(Asset::DEGRESSIVE, $eAsset['economicMode'], 'la fiche du cas est en dégressif');

		$fw = $this->buildUpdate($eAsset, ['economicMode' => Asset::LINEAR, 'fiscalMode' => Asset::LINEAR]);

		$this->assertTrue($fw->has('Asset::startDate.resumeObsolete'), 'le passage du dégressif au linéaire, mis en service après la reprise, est refusé : '.$fw);

	}

	public function testUpdateAcceptsDegressiveStartMoved(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset([
			'economicMode' => Asset::DEGRESSIVE,
			'fiscalMode' => Asset::DEGRESSIVE,
		]);

		$fw = $this->buildUpdate($eAsset, ['startDate' => $this->day(1)]);

		$this->assertTrue($fw->ok(), 'un dégressif mis en service après la reprise garde sa reprise : '.$fw);

	}

	public function testUpdateAcceptsAssetWithoutResume(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		// En service dans l'exercice ouvert : avant lui, la création exige la reprise (`Asset::startDate.closed`)
		$eAsset = $this->createAsset(['acquisitionDate' => $this->day(1), 'startDate' => $this->day(10), 'resumeDate' => NULL, 'economicAmortization' => 0.0]);

		$this->assertEquals(NULL, $eAsset['resumeDate'], 'la fiche du cas n\'a pas de reprise');

		$fw = $this->buildUpdate($eAsset, ['startDate' => $this->day(1)]);

		$this->assertTrue($fw->ok(), 'une fiche sans reprise se déplace librement : '.$fw);

	}

	public function testUpdateAcceptsAssetAlreadyObsolete(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		// Un B linéaire avec reprise, que `build()` refuse désormais de produire : c'est l'état
		// d'une fiche saisie avant ce contrôle, qu'aucun chemin du produit ne sait plus poser.
		Asset::model()
			->select(['startDate'])
			->update(new Asset(['id' => $eAsset['id'], 'startDate' => $this->day(1)]));

		$eAsset = AssetLib::getById($eAsset['id']);

		$this->assertTrue($eAsset->isResumeObsolete($eAsset['resumeDate']), 'la fiche du cas est déjà sans objet');

		$fw = $this->buildUpdate($eAsset, ['description' => 'TEST reprise déjà sans objet']);

		$this->assertTrue($fw->ok(), 'une fiche déjà sans objet reste modifiable : '.$fw);

	}

	public function testCreateRefusesLinearStartedAfterResume(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$fw = $this->buildCreate(new Asset(), ['startDate' => $this->day(1)]);

		$this->assertTrue($fw->has('Asset::resumeDate.inconsistent'), 'un B linéaire avec reprise est refusé à la création : '.$fw);

		$fw = $this->buildCreate(new Asset(), ['acquisitionDate' => $this->day(1), 'startDate' => $this->day(1)]);

		$this->assertTrue($fw->has('Asset::resumeDate.inconsistent'), 'un bien acquis après la reprise est refusé à la création : '.$fw);

	}

	public function testCreateAcceptsDegressiveStartedAfterResume(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$fw = $this->buildCreate(new Asset(), [
			'economicMode' => Asset::DEGRESSIVE,
			'fiscalMode' => Asset::DEGRESSIVE,
			'startDate' => $this->day(1),
		]);

		$this->assertTrue($fw->ok(), 'un B dégressif avec reprise est accepté à la création : '.$fw);

	}

	public function testApiUpdateRefusesStartMovedToResume(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		$response = $this->callApi('PUT', 'asset/{id}', body: $this->getBody($eAsset, ['startDate' => $this->day(0)]), get: ['id' => $eAsset['id']]);

		$this->assertEquals(400, $response['status'], 'la modification qui rend la reprise sans objet est refusée par l\'API');
		$this->assertEquals('Asset::startDate.resumeObsolete', $response['body'][0]['code'] ?? NULL, 'par la mise en service');
		$this->assertEquals($this->day(-200), AssetLib::getById($eAsset['id'])['startDate'], 'la mise en service n\'a pas bougé');

		// Mise en service postée au jour 1, après la reprise du jour 0 : le message doit citer la seconde et non la première
		$response = $this->callApi('PUT', 'asset/{id}', body: $this->getBody($eAsset, ['startDate' => $this->day(1)]), get: ['id' => $eAsset['id']]);

		$this->assertEquals('Asset::startDate.resumeObsolete', $response['body'][0]['code'] ?? NULL, 'une mise en service après la reprise est refusée par l\'API');
		$this->assertTrue(str_contains($response['body'][0]['message'] ?? '', \util\DateUi::numeric($this->day(0), \util\DateUi::DATE)), 'l\'API rend le message avec la date de reprise : '.json_encode($response['body']));
		$this->assertFalse(str_contains($response['body'][0]['message'] ?? '', \util\DateUi::numeric($this->day(1), \util\DateUi::DATE)), 'le message de l\'API ne cite pas la date postée : '.json_encode($response['body']));

		$response = $this->callApi('PUT', 'asset/{id}', body: $this->getBody($eAsset, ['description' => 'TEST reprise par l\'API']), get: ['id' => $eAsset['id']]);

		$this->assertEquals(200, $response['status'], 'la même fiche se modifie par l\'API quand ses dates ne bougent pas');

	}

	public function testApiUpdateRefusesStartAlone(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		$response = $this->callApi('PUT', 'asset/{id}', body: [
			'properties' => ['startDate'],
			'startDate' => $this->day(0),
		], get: ['id' => $eAsset['id']]);

		$this->assertEquals(400, $response['status'], 'la mise en service ne se modifie pas seule');
		$this->assertEquals('property_together', $response['body'][0]['code'] ?? NULL, 'elle se modifie avec l\'acquisition et les deux modes');

	}

	public function testApiCreateRefusesLinearStartedAfterResume(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$body = $this->getInputCreate(['startDate' => $this->day(1)]);
		unset($body['economicDurationScale'], $body['fiscalDurationScale']);

		$response = $this->callApi('POST', 'asset', body: $body);

		$this->assertEquals(400, $response['status'], 'la création d\'un B linéaire avec reprise est refusée par l\'API');
		$this->assertEquals('Asset::resumeDate.inconsistent', $response['body'][0]['code'] ?? NULL, 'par la date de reprise');

	}

	/**
	 * Une date de reprise qui n'est le début d'aucun exercice ouvert a son propre refus,
	 * `resumeDate.notOpen`, distinct de la reprise sans objet. Le formulaire ne propose que les
	 * exercices ouverts, l'API reçoit une date libre.
	 */
	public function testApiCreateRefusesResumeNotOpen(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$create = function(array $input): array {
			$body = $this->getInputCreate($input);
			unset($body['economicDurationScale'], $body['fiscalDurationScale']);
			return [$this->callApi('POST', 'asset', body: $body), $body['description']];
		};

		$codes = fn(array $response) => array_column($response['body'], 'code');

		// Le lendemain du début de l'exercice : la reprise garde son objet (bien acquis et mis en
		// service avant), mais aucun exercice ne commence ce jour-là.
		[$response, $description] = $create(['resumeDate' => $this->day(1)]);

		$this->assertEquals(400, $response['status'], 'une reprise hors début d\'exercice ouvert est refusée par l\'API');
		$this->assertEquals(['Asset::resumeDate.notOpen'], $codes($response), 'par son propre refus, et lui seul');
		$this->assertEquals(AlertUi::getError('Asset::resumeDate.notOpen'), $response['body'][0]['message'] ?? NULL, 'avec son message');
		$this->assertDiffer(AlertUi::getError('Asset::resumeDate.inconsistent'), $response['body'][0]['message'] ?? NULL, 'qui n\'est pas celui de la reprise sans objet');
		$this->assertEquals(0, Asset::model()->whereDescription($description)->count(), 'rien n\'est créé');

		// Sans objet et hors début d'exercice : le premier refus arrête les étapes suivantes de la
		// propriété, la reprise sans objet reste seule nommée.
		[$response] = $create(['startDate' => $this->day(2), 'resumeDate' => $this->day(1)]);

		$this->assertEquals(['Asset::resumeDate.inconsistent'], $codes($response), 'une reprise à la fois sans objet et hors exercice ne reçoit que le refus de la reprise sans objet');

		// Le témoin : la même fiche reprise au début de l'exercice ouvert est créée.
		[$response, $description] = $create([]);

		$this->assertEquals(201, $response['status'], 'la reprise au début de l\'exercice ouvert est acceptée : '.json_encode($response['body']));
		$this->assertEquals(1, Asset::model()->whereDescription($description)->count(), 'et la fiche est créée');

	}

}
?>
