<?php
namespace journal;

/**
 * Test bout-en-bout de l'API publique journal\Pattern (accounting/journal/api/Pattern_0_1beta.a.php).
 *
 * Chaque trame est posée dans la transaction, ses lignes et ses tiers compris : les dix trames que la
 * structure hôte porte déjà viennent du jeu livré à l'ouverture de son exercice, elles ne disent rien
 * de ce que les cas vérifient, et une trame saisie à la main suffisait à les faire porter sur autre
 * chose.
 *
 * Ce qui se lit sans se poser est le plan comptable de la structure hôte, dont les cas empruntent un
 * compte de charge exonéré de TVA et un compte de charge qui en porte, que `requireDecor()` déclare
 * au premier geste.
 *
 * Lancement : dev/test package=journal file=PatternApi
 */
class PatternApiTest extends \dev\ApiTest {

	/**
	 * Un compte de charge que le plan dit exonéré de TVA (AccountSetting::VAT_RULES_ACCOUNTS).
	 *
	 * C'est ce qui le rend utile deux fois : une ligne sans TVA s'y pose sans rien déclencher, et un
	 * taux posé dessus se fait refuser par `PatternLine::vatRule.exemptWithVat`.
	 */
	private const ACCOUNT_EXEMPT = '627';

	/** Un second compte de charge, pour les cas qui ventilent le montant sur deux lignes. */
	private const ACCOUNT_OTHER = '606';

	/** Un numéro qui n'est à aucun plan comptable, pour éprouver `accountNumber.notExists`. */
	private const ACCOUNT_UNKNOWN = '9999999';

	private Pattern $ePatternFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new PatternModel();
	}

	public function setUp(): void {

		parent::setUp();

		// \Test garde l'objet d'une méthode à l'autre : la trame meurt avec la transaction.
		$this->ePatternFixture = new Pattern();

	}

	/**
	 * Ce qu'une ligne de trame cite sans que le test puisse le poser : les comptes de son plan, dont
	 * l'étape `accountNumber.notExists` vérifie l'existence à chaque construction.
	 */
	private function requireDecor(): bool {

		return (
			$this->assertTrue(\account\AccountLib::askByClass(self::ACCOUNT_EXEMPT)->notEmpty(), 'la structure '.static::STRUCTURE.' porte le compte '.self::ACCOUNT_EXEMPT.' à son plan') and
			$this->assertTrue(\account\AccountLib::askByClass(self::ACCOUNT_OTHER)->notEmpty(), 'et le compte '.self::ACCOUNT_OTHER) and
			$this->assertTrue(\account\AccountLib::askByClass(self::ACCOUNT_UNKNOWN)->empty(), 'et aucun compte '.self::ACCOUNT_UNKNOWN.', que les refus emploient')
		);

	}

	/** Une ligne qui prend tout le montant sur un compte, sans TVA. */
	private function getLine(string $accountNumber = self::ACCOUNT_EXEMPT, string $amountMode = PatternLine::FULL, ?float $amountValue = NULL): array {

		return [
			'accountNumber' => $accountNumber,
			'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
			'description' => 'Ligne de '.$accountNumber,
			'type' => PatternLine::DEBIT,
			'amountMode' => $amountMode,
			'amountValue' => $amountValue
		];

	}

	/** Le corps complet d'une trame d'une seule ligne, que chaque cas d'écriture part de là. */
	private function getBody(array $override = []): array {

		return $override + [
			'name' => 'Trame du test API',
			'document' => NULL,
			'privateShare' => NULL,
			'privateAccountNumber' => NULL,
			'privateAccountLabel' => NULL,
			'thirdPartiesList' => [],
			'linesList' => [$this->getLine()]
		];

	}

	/** Une trame se crée active : la création n'écrit pas `status` et le refuse, la modification complète le porte. */
	private function getBodyUpdate(array $override = []): array {

		return $this->getBody($override) + ['status' => Pattern::ACTIVE];

	}

	/** Deux tiers posés dans la transaction, rendus dans l'ordre où l'API les rend. */
	private function createThirdPartyIds(): array {

		$thirdPartyIds = [];

		foreach(['Tiers de trame A', 'Tiers de trame B'] as $name) {

			$eThirdParty = new \thirdParty\ThirdParty(['name' => $name.' '.uniqid()]);
			\thirdParty\ThirdPartyLib::create($eThirdParty); // Sans build() : il ne vérifierait que le nom, requis et unique, que uniqid() rend unique.

			$thirdPartyIds[] = $eThirdParty['id'];

		}

		return $thirdPartyIds;

	}

	/**
	 * La trame du fichier, posée par l'API elle-même.
	 *
	 * La création est le seul chemin qui pose une trame avec ses lignes : `PatternLib::create()` les
	 * lit sur `cPatternLineBuilt`, que seul `build()` écrit. Passer par la route est donc aussi la
	 * forme la plus courte, et elle vaut contrôle croisé pour les cas de lecture.
	 */
	private function ePattern(): Pattern {

		if($this->ePatternFixture->empty()) {

			$response = $this->callApi('POST', 'pattern', $this->getBody());

			$this->assertEquals(201, $response['status'], 'la trame du fichier se pose : '.json_encode($response['body']));

			$this->ePatternFixture = Pattern::model()
				->select(Pattern::getSelection())
				->whereId($response['body']['id'])
				->get();

		}

		return $this->ePatternFixture;

	}

	public function testList(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$ePattern = $this->ePattern();

		$response = $this->callApi('GET', 'patternList');

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(
			Pattern::model()->sort(['id' => SORT_ASC])->getColumn('id'),
			array_column($response['body']['list'], 'id'),
			'la liste rend toutes les trames de la structure'
		);
		$this->assertTrue(in_array($ePattern['id'], array_column($response['body']['list'], 'id')), 'la trame du fichier y est');

	}

	public function testListFilterStatus(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$ePattern = $this->ePattern();

		$retired = $this->callApi('PUT', 'pattern/{id}', body: ['properties' => ['status'], 'status' => Pattern::INACTIVE], get: ['id' => $ePattern['id']]);

		$this->assertEquals(200, $retired['status'], json_encode($retired['body']));

		$active = $this->callApi('GET', 'patternList', get: ['status' => Pattern::ACTIVE]);
		$inactive = $this->callApi('GET', 'patternList', get: ['status' => Pattern::INACTIVE]);

		$this->assertEquals(200, $active['status']);
		$this->assertFalse(in_array($ePattern['id'], array_column($active['body']['list'], 'id')), 'la trame retirée sort de la liste des actives');
		$this->assertTrue(in_array($ePattern['id'], array_column($inactive['body']['list'], 'id')), 'et entre dans celle des inactives');

		foreach($active['body']['list'] as $pattern) {
			$this->assertEquals(Pattern::ACTIVE, $pattern['status']);
		}

	}

	public function testRead(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$ePattern = $this->ePattern();

		$response = $this->callApi('GET', 'pattern/{id}', get: ['id' => $ePattern['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($ePattern['id'], $response['body']['id']);
		$this->assertEquals('Trame du test API', $response['body']['name']);
		$this->assertEquals(NULL, $response['body']['document']);
		$this->assertEquals(NULL, $response['body']['privateShare']);
		$this->assertEquals(Pattern::ACTIVE, $response['body']['status']);
		$this->assertEquals(0, $response['body']['used'], 'une trame neuve n\'a jamais été appliquée');
		$this->assertFalse($response['body']['isDefault'], 'et ne vient pas du jeu livré');
		$this->assertEquals([], $response['body']['thirdParties']);

	}

	public function testReadLines(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$ePattern = $this->ePattern();

		$response = $this->callApi('GET', 'pattern/{id}', get: ['id' => $ePattern['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(1, count($response['body']['lines']), 'la trame sort avec sa ligne');

		$line = $response['body']['lines'][0];

		$this->assertEquals(0, $line['position']);
		$this->assertEquals(self::ACCOUNT_EXEMPT, $line['accountNumber']);
		$this->assertEquals(\account\AccountLabelLib::pad(self::ACCOUNT_EXEMPT), $line['accountLabel']);
		$this->assertEquals(PatternLine::DEBIT, $line['type']);
		$this->assertEquals(PatternLine::FULL, $line['amountMode']);
		$this->assertEquals(NULL, $line['amountValue']);
		$this->assertEquals(NULL, $line['vatRate']);
		$this->assertEquals(PatternLib::getLines($ePattern)->first()['id'], $line['id'], 'et la ligne porte l\'identifiant de la base');

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'pattern/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	public function testCreateWithThirdParties(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$thirdPartyIds = $this->createThirdPartyIds();

		$response = $this->callApi('POST', 'pattern', $this->getBody([
			'name' => 'Trame à tiers',
			'thirdPartiesList' => $thirdPartyIds
		]));

		$this->assertEquals(201, $response['status'], json_encode($response['body']));
		$this->assertEquals($thirdPartyIds, $response['body']['thirdParties'], 'la trame ressort avec ses tiers');
		$this->assertEquals(2, PatternThirdParty::model()->wherePattern($response['body']['id'])->count());

	}

	public function testCreateSeveralLines(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$response = $this->callApi('POST', 'pattern', $this->getBody([
			'name' => 'Trame ventilée',
			'linesList' => [
				$this->getLine(self::ACCOUNT_EXEMPT, PatternLine::PERCENTAGE, 60),
				$this->getLine(self::ACCOUNT_OTHER, PatternLine::PERCENTAGE, 40)
			]
		]));

		$this->assertEquals(201, $response['status'], json_encode($response['body']));
		$this->assertEquals(2, count($response['body']['lines']));
		$this->assertEquals([0, 1], array_column($response['body']['lines'], 'position'), 'la position suit l\'ordre du corps, que le client n\'a pas à poser');
		$this->assertEquals([60.0, 40.0], array_map(floatval(...), array_column($response['body']['lines'], 'amountValue')));
		$this->assertEquals([self::ACCOUNT_EXEMPT, self::ACCOUNT_OTHER], array_column($response['body']['lines'], 'accountNumber'));

	}

	public function testCreateWithoutLines(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$response = $this->callApi('POST', 'pattern', $this->getBody(['linesList' => []]));

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Pattern::linesEmpty', $response['body'][0]['code'] ?? NULL, 'une trame sans ligne ne s\'applique à rien : '.json_encode($response['body']));
		$this->assertEquals(0, Pattern::model()->whereName('Trame du test API')->count(), 'et rien n\'est écrit');

	}

	public function testCreateLinesNotCovered(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$response = $this->callApi('POST', 'pattern', $this->getBody([
			'linesList' => [
				$this->getLine(self::ACCOUNT_EXEMPT, PatternLine::PERCENTAGE, 60),
				$this->getLine(self::ACCOUNT_OTHER, PatternLine::PERCENTAGE, 30)
			]
		]));

		$this->assertEquals(400, $response['status']);
		$this->assertTrue(in_array('Pattern::linesNotCovered', array_column($response['body'], 'code')), 'le refus nomme la couverture manquante : '.json_encode($response['body']));

	}

	public function testCreateUnknownAccount(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$response = $this->callApi('POST', 'pattern', $this->getBody([
			'linesList' => [$this->getLine(self::ACCOUNT_UNKNOWN)]
		]));

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('PatternLine::accountNumber.notExists', $response['body'][0]['code'] ?? NULL, json_encode($response['body']));

	}

	/**
	 * Le contrôle de TVA de la trame s'applique aussi à une ligne venue d'une clé.
	 *
	 * C'est le cas qui prouve que l'API emprunte bien `PatternLib::checkLines()` et n'a pas sa propre
	 * validation : le refus ne se lit nulle part dans la route.
	 */
	public function testCreateVatOnExemptAccount(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$response = $this->callApi('POST', 'pattern', $this->getBody([
			'linesList' => [$this->getLine() + ['vatRate' => 20, 'vatCoefficient' => 100]]
		]));

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('PatternLine::vatRule.exemptWithVat', $response['body'][0]['code'] ?? NULL, json_encode($response['body']));

	}

	public function testCreateIncomplete(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		foreach(['privateShare', 'linesList', 'thirdPartiesList'] as $property) {

			$body = $this->getBody();
			unset($body[$property]);

			$response = $this->callApi('POST', 'pattern', $body);

			$this->assertEquals(400, $response['status'], 'une création porte toutes les propriétés, '.$property.' comprise');
			$this->assertTrue(
				in_array('Pattern::'.$property.'.missing', array_column($response['body'], 'code')),
				'et le refus la nomme comme le corps la nomme : '.json_encode($response['body'])
			);

		}

	}

	public function testUpdateReplacesLines(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$ePattern = $this->ePattern();
		$lineId = PatternLib::getLines($ePattern)->first()['id'];

		$response = $this->callApi('PUT', 'pattern/{id}', body: $this->getBodyUpdate([
			'name' => 'Trame modifiée',
			'linesList' => [
				$this->getLine(self::ACCOUNT_EXEMPT, PatternLine::PERCENTAGE, 70) + ['id' => $lineId],
				$this->getLine(self::ACCOUNT_OTHER, PatternLine::PERCENTAGE, 30)
			]
		]), get: ['id' => $ePattern['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals('Trame modifiée', $response['body']['name']);
		$this->assertEquals(2, count($response['body']['lines']));
		$this->assertEquals($lineId, $response['body']['lines'][0]['id'], 'la ligne citée par son identifiant est modifiée, pas remplacée');
		$this->assertEquals(70.0, (float)$response['body']['lines'][0]['amountValue']);
		$this->assertTrue($response['body']['lines'][1]['id'] !== $lineId, 'et la ligne sans identifiant est créée');

	}

	public function testUpdateRemovesLine(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$ePattern = $this->ePattern();

		$added = $this->callApi('PUT', 'pattern/{id}', body: $this->getBodyUpdate([
			'linesList' => [
				$this->getLine(self::ACCOUNT_EXEMPT, PatternLine::PERCENTAGE, 70),
				$this->getLine(self::ACCOUNT_OTHER, PatternLine::PERCENTAGE, 30)
			]
		]), get: ['id' => $ePattern['id']]);

		$this->assertEquals(200, $added['status'], json_encode($added['body']));
		$this->assertEquals(2, PatternLine::model()->wherePattern($ePattern)->count());

		$keptId = $added['body']['lines'][0]['id'];

		$removed = $this->callApi('PUT', 'pattern/{id}', body: $this->getBodyUpdate([
			'linesList' => [$this->getLine() + ['id' => $keptId]]
		]), get: ['id' => $ePattern['id']]);

		$this->assertEquals(200, $removed['status'], json_encode($removed['body']));
		$this->assertEquals([$keptId], array_column($removed['body']['lines'], 'id'), 'la ligne absente du corps est supprimée');
		$this->assertEquals(1, PatternLine::model()->wherePattern($ePattern)->count(), 'et elle ne reste pas en base');

	}

	public function testUpdateReplacesThirdParties(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$ePattern = $this->ePattern();

		$thirdPartyIds = $this->createThirdPartyIds();

		$added = $this->callApi('PUT', 'pattern/{id}', body: $this->getBodyUpdate(['thirdPartiesList' => $thirdPartyIds]), get: ['id' => $ePattern['id']]);

		$this->assertEquals(200, $added['status'], json_encode($added['body']));
		$this->assertEquals($thirdPartyIds, $added['body']['thirdParties']);

		$reduced = $this->callApi('PUT', 'pattern/{id}', body: $this->getBodyUpdate(['thirdPartiesList' => [$thirdPartyIds[1]]]), get: ['id' => $ePattern['id']]);

		$this->assertEquals(200, $reduced['status'], json_encode($reduced['body']));
		$this->assertEquals([$thirdPartyIds[1]], $reduced['body']['thirdParties'], 'la liste envoyée remplace la précédente');
		$this->assertEquals(1, PatternThirdParty::model()->wherePattern($ePattern)->count());

	}

	/**
	 * Une modification partielle ne touche pas aux lignes.
	 *
	 * C'est ce qui rend `properties` utile ici : `lines` absent d'un corps complet vaut « aucune
	 * ligne », donc renommer une trame sans la forme partielle exigerait de réémettre sa ventilation
	 * entière.
	 */
	public function testUpdateStandaloneKeepsLines(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$ePattern = $this->ePattern();
		$lineId = PatternLib::getLines($ePattern)->first()['id'];

		$response = $this->callApi('PUT', 'pattern/{id}', body: [
			'properties' => ['name'],
			'name' => 'Trame renommée'
		], get: ['id' => $ePattern['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals('Trame renommée', $response['body']['name']);
		$this->assertEquals([$lineId], array_column($response['body']['lines'], 'id'), 'la ligne est toujours là');

	}

	public function testUpdateStandalonePrivateShareAlone(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$ePattern = $this->ePattern();

		$response = $this->callApi('PUT', 'pattern/{id}', body: [
			'properties' => ['privateShare'],
			'privateShare' => 30
		], get: ['id' => $ePattern['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('property_together', $response['body'][0]['code'] ?? NULL, 'la part privée ne se pose pas sans son compte : '.json_encode($response['body']));
		$this->assertEquals(NULL, Pattern::model()->select(['privateShare'])->whereId($ePattern)->get()['privateShare']);

	}

	public function testUpdatePrivateShare(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$ePattern = $this->ePattern();

		$response = $this->callApi('PUT', 'pattern/{id}', body: [
			'properties' => ['privateShare', 'privateAccountNumber', 'privateAccountLabel'],
			'privateShare' => 30,
			'privateAccountNumber' => self::ACCOUNT_EXEMPT,
			'privateAccountLabel' => \account\AccountLabelLib::pad(self::ACCOUNT_EXEMPT)
		], get: ['id' => $ePattern['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals(30.0, (float)$response['body']['privateShare']);
		$this->assertEquals(self::ACCOUNT_EXEMPT, $response['body']['privateAccountNumber']);

	}

	/**
	 * Une part privée posée seule ne passe pas là où le corps complet la refuse.
	 *
	 * La règle est fiscale : la TVA auto-liquidée est due sur la totalité de l'acquisition, et une part
	 * privée la ferait porter sur la seule part professionnelle. Elle vit dans
	 * `PatternLib::checkPrivateShare()`, que seul le contrôle de `linesList` atteint : sans l'étape posée
	 * sur `privateShare` (`Pattern::properties()`), une mise à jour qui ne renvoie pas les lignes
	 * l'écrivait, et l'API est le seul chemin qui en ouvre une.
	 */
	public function testUpdatePrivateShareWithAutoLiquidation(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$line = $this->getLine(self::ACCOUNT_OTHER) + [
			'vatRate' => 20,
			'vatCoefficient' => 100,
			'vatRule' => PatternLine::VAT_AUTO_LIQUIDATION
		];

		$response = $this->callApi('POST', 'pattern', $this->getBody([
			'name' => 'Trame auto-liquidée',
			'linesList' => [$line]
		]));

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		$patternId = $response['body']['id'];

		$private = [
			'privateShare' => 30,
			'privateAccountNumber' => self::ACCOUNT_EXEMPT,
			'privateAccountLabel' => \account\AccountLabelLib::pad(self::ACCOUNT_EXEMPT)
		];

		$response = $this->callApi('PUT', 'pattern/{id}', body: $this->getBodyUpdate($private + [
			'linesList' => [$line]
		]), get: ['id' => $patternId]);

		$this->assertEquals(400, $response['status'], 'le corps complet refuse la part privée');
		$this->assertTrue(
			in_array('Pattern::privateShareWithAutoLiquidation', array_column($response['body'], 'code')),
			json_encode($response['body'])
		);

		$response = $this->callApi('PUT', 'pattern/{id}', body: [
			'properties' => array_keys($private)
		] + $private, get: ['id' => $patternId]);

		$this->assertEquals(400, $response['status'], 'et la mise à jour partielle le refuse aussi');
		$this->assertTrue(
			in_array('Pattern::privateShareWithAutoLiquidation', array_column($response['body'], 'code')),
			json_encode($response['body'])
		);

		$this->assertEquals(
			NULL,
			Pattern::model()->select(['privateShare'])->whereId($patternId)->get()['privateShare'],
			'et la trame n\'en porte aucune'
		);

	}

	public function testUpdateReadOnlyProperties(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$ePattern = $this->ePattern();

		foreach(['used' => 12, 'isDefault' => TRUE] as $property => $value) {

			$response = $this->callApi('PUT', 'pattern/{id}', body: [
				'properties' => [$property],
				$property => $value
			], get: ['id' => $ePattern['id']]);

			$this->assertEquals(400, $response['status'], 'la propriété '.$property.' ne se modifie pas');
			$this->assertEquals('property_not_allowed', $response['body'][0]['code'] ?? NULL, json_encode($response['body']));

		}

		$this->assertEquals(0, Pattern::model()->select(['used'])->whereId($ePattern)->get()['used']);

	}

	/**
	 * Le registre de sécurité reçoit les gestes d'une clé comme ceux de l'écran.
	 *
	 * La trace ne peut pas vivre dans `PatternLib`, que `createDefault()` et `Migrate.l.php`
	 * appellent sans geste à raconter : elle est posée par la route, dans `afterCreate()`,
	 * `afterUpdate()` et `afterDelete()`, et rien d'autre ne le rappellerait si elle disparaissait.
	 */
	public function testWritesAreLogged(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$count = fn(string $event) => \securing\Log::model()->whereEvent($event)->count();

		$created = $count(\securing\LogSetting::EVENT_PATTERN_CREATE);
		$updated = $count(\securing\LogSetting::EVENT_PATTERN_UPDATE);
		$deleted = $count(\securing\LogSetting::EVENT_PATTERN_DELETE);

		$response = $this->callApi('POST', 'pattern', $this->getBody(['name' => 'Trame journalisée']));

		$this->assertEquals(201, $response['status'], json_encode($response['body']));
		$this->assertEquals($created + 1, $count(\securing\LogSetting::EVENT_PATTERN_CREATE), 'la création entre au registre');

		$patternId = $response['body']['id'];

		$response = $this->callApi('PUT', 'pattern/{id}', body: [
			'properties' => ['name'],
			'name' => 'Trame journalisée et renommée'
		], get: ['id' => $patternId]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals($updated + 1, $count(\securing\LogSetting::EVENT_PATTERN_UPDATE), 'la modification entre au registre');

		$eLog = \securing\Log::model()
			->select(['data'])
			->whereEvent(\securing\LogSetting::EVENT_PATTERN_UPDATE)
			->sort(['id' => SORT_DESC])
			->get();

		// La copie prise avant le build sert à ça : sans elle, l'entrée nommerait toutes les
		// propriétés soumises au lieu de la seule qui a bougé.
		$this->assertEquals(['name'], $eLog['data']['properties'] ?? NULL, 'l\'entrée ne nomme que la propriété changée');

		$statused = $count(\securing\LogSetting::EVENT_PATTERN_STATUS);

		$response = $this->callApi('PUT', 'pattern/{id}', body: [
			'properties' => ['status'],
			'status' => Pattern::INACTIVE
		], get: ['id' => $patternId]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals($statused + 1, $count(\securing\LogSetting::EVENT_PATTERN_STATUS), 'le retrait entre au registre sous son propre événement');
		$this->assertEquals($updated + 1, $count(\securing\LogSetting::EVENT_PATTERN_UPDATE), 'et non sous une modification, que le registre afficherait sans propriété');

		$response = $this->callApi('DELETE', 'pattern/{id}', get: ['id' => $patternId]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals($deleted + 1, $count(\securing\LogSetting::EVENT_PATTERN_DELETE), 'la suppression entre au registre');

	}

	public function testDelete(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$ePattern = $this->ePattern();

		$response = $this->callApi('DELETE', 'pattern/{id}', get: ['id' => $ePattern['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals(0, Pattern::model()->whereId($ePattern)->count());
		$this->assertEquals(0, PatternLine::model()->wherePattern($ePattern)->count(), 'la suppression emporte les lignes');

		$again = $this->callApi('GET', 'pattern/{id}', get: ['id' => $ePattern['id']]);

		$this->assertEquals(404, $again['status']);

	}

	/** Un tiers qui n'existe pas se refuse au lieu d'être écarté en silence (glaçon G1, gestion#R5 et #C6). */
	public function testCreateRefusesUnknownThirdParty(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		foreach([[999999999], [-1], ['a'], [0]] as $thirdPartiesList) {

			$response = $this->callApi('POST', 'pattern', $this->getBody([
				'name' => 'Trame à tiers inconnu',
				'thirdPartiesList' => $thirdPartiesList
			]));

			$this->assertEquals(400, $response['status'], json_encode($thirdPartiesList));
			$this->assertEquals('Pattern::thirdPartiesList.unknown', $response['body'][0]['code'] ?? NULL, json_encode($thirdPartiesList));

		}

		$this->assertEquals(0, Pattern::model()->whereName('Trame à tiers inconnu')->count(), 'aucune trame écrite');

	}

}
?>
