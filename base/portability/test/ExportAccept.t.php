<?php
namespace portability;

/**
 * Ce que l'export d'une copie refuse, et ce que vaut une colonne dans l'envoi.
 *
 * `export()` ne croit pas l'élément qu'elle reçoit : elle relit la structure par son identifiant, dans sa propre
 * transaction, et ne laisse partir qu'une structure de formation ouverte. Les refus se jouent sur le décor des
 * tests (`\structure\FixtureLib`), que l'export ne fait que relire : il s'arrête avant d'ouvrir une base de
 * structure. Le chemin qui lit une structure jusqu'au bout est éprouvé là où une structure de formation se sème,
 * dans le package qui les crée.
 *
 * `getValue()` se joue sans base : une colonne, une ligne et ce que la lecture sait de l'envoi.
 *
 * Aucun cas ne tourne dans une transaction, que l'export refuse : rien n'est écrit ici, donc rien n'est à défaire.
 *
 * Lancement : dev/test package=portability file=ExportAccept
 */
class ExportAcceptTest extends \Test {

	const MODULE = 'series\Task';

	public function testAcceptStructure(): void {

		$this->assertTrue(ExportLib::acceptCopy($this->getStructure()), 'une structure de formation ouverte part');
		$this->assertFalse(ExportLib::acceptCopy($this->getStructure(producerType: \structure\Structure::REAL)), 'la structure réelle d\'un utilisateur ne part pas');
		$this->assertFalse(ExportLib::acceptCopy($this->getStructure(producerType: \structure\Structure::SCHOOL)), 'une structure d\'établissement ne part pas');
		$this->assertFalse(ExportLib::acceptCopy($this->getStructure(producerType: NULL)), 'une structure sans type de producteur ne part pas');
		$this->assertFalse(ExportLib::acceptCopy($this->getStructure(type: \structure\Structure::COMMUNITY)), 'un groupe ne part pas, quoi que dise son type de producteur');
		$this->assertFalse(ExportLib::acceptCopy($this->getStructure(status: \structure\Structure::CLOSED)), 'une structure fermée ne part pas');

	}

	public function testExportRefusesRealStructure(): void {

		$eStructure = $this->getFixture(\structure\FixtureLib::F1);

		if($this->assertDecorPresent($eStructure->notEmpty() and $eStructure['type'] === \structure\Structure::PRODUCER and $eStructure['producerType'] !== \structure\Structure::TRAINING, 'la structure F1 du décor, un producteur qui n\'est pas une structure de formation') === FALSE) {
			return;
		}

		$this->assertRefused($eStructure, 'la structure réelle d\'un utilisateur');

	}

	/**
	 * L'élément dit tout ce qu'il faut pour partir, et `acceptCopy()` le croit : c'est la ligne relue qui
	 * arrête l'export.
	 */
	public function testExportRefusesForgedElement(): void {

		$eStructure = $this->getFixture(\structure\FixtureLib::F1);

		if($this->assertDecorPresent($eStructure->notEmpty() and $eStructure['producerType'] !== \structure\Structure::TRAINING, 'la structure F1 du décor, qui n\'est pas une structure de formation') === FALSE) {
			return;
		}

		$eStructureForged = $this->getStructure();
		$eStructureForged['id'] = $eStructure['id'];

		$this->assertTrue(ExportLib::acceptCopy($eStructureForged), 'l\'élément forgé se dit structure de formation');
		$this->assertRefused($eStructureForged, 'un élément forgé sur l\'identifiant d\'une structure réelle');
		$this->assertRefused(new \structure\Structure(['id' => $eStructure['id'], 'producerType' => \structure\Structure::TRAINING]), 'un élément qui ne porte que l\'identifiant et un type de producteur');

	}

	public function testExportRefusesCommunity(): void {

		$eStructure = $this->getFixture(\structure\FixtureLib::G3);

		if($this->assertDecorPresent($eStructure->notEmpty() and $eStructure['type'] === \structure\Structure::COMMUNITY, 'le groupe G3 du décor') === FALSE) {
			return;
		}

		$this->assertRefused($eStructure, 'un groupe');

	}

	public function testExportRefusesUnknownStructure(): void {

		$mStructure = \structure\Structure::model();
		$id = (int)$mStructure->pdo()->selectUnique('SELECT MAX(id) FROM '.$mStructure->pdo()->api->field($mStructure->getDatabase()).'.'.$mStructure->pdo()->api->field($mStructure->getTable())) + 1000;

		$this->assertRefused(new \structure\Structure(['id' => $id]), 'une structure qui n\'existe pas');

	}

	/**
	 * Le contrôle de schéma : une colonne restée en table après que le code a cessé de la lire ne retient pas
	 * l'export, une propriété du modèle sans colonne le refuse.
	 */
	public function testAcceptTable(): void {

		$this->assertTrue(ExportLib::acceptTable(['id', 'name'], ['name', 'id']), 'les colonnes du modèle, dans un autre ordre');
		$this->assertTrue(ExportLib::acceptTable(['id', 'name'], ['id', 'name', 'legacy']), 'une colonne en trop dans la table');
		$this->assertFalse(ExportLib::acceptTable(['id', 'name'], ['id', 'legacy']), 'une propriété du modèle sans colonne');
		$this->assertFalse(ExportLib::acceptTable(['id', 'name'], ['id']), 'une colonne en moins');

	}

	public function testExpressionByType(): void {

		$this->assertEquals('HEX(`x`)', ExportLib::getExpression('polygon', '`x`'), 'une géométrie se lit en hexadécimal');
		$this->assertEquals('CAST(`x` AS CHAR)', ExportLib::getExpression('json', '`x`'), 'un `json` se lit en texte');
		$this->assertEquals('CAST(`x` AS CHAR)', ExportLib::getExpression('decimal', '`x`'), 'un nombre se lit en texte');

		foreach(ExportLib::TYPES_HEX as $type) {
			$this->assertEquals('HEX(`x`)', ExportLib::getExpression($type, '`x`'), 'le type '.$type.' de TYPES_HEX se lit en hexadécimal');
		}

		$thrown = FALSE;

		try {
			ExportLib::getExpression('typeInconnu', '`x`');
		} catch(\UnhandledMatchError) {
			$thrown = TRUE;
		}

		$this->assertTrue($thrown, 'un type que personne n\'a rangé arrête l\'export');

	}

	public function testValueUnknownRole(): void {

		$state = $this->getState();
		$thrown = FALSE;

		try {
			ExportLib::getValue(self::MODULE, $this->getColumn('roleInconnu'), ['p' => '12'], $state);
		} catch(\UnhandledMatchError) {
			$thrown = TRUE;
		}

		$this->assertTrue($thrown, 'un rôle inconnu arrête l\'export au lieu de copier la valeur');

	}

	public function testValueEmptyAndDefault(): void {

		$state = $this->getState();

		$this->assertEquals(NULL, ExportLib::getValue(self::MODULE, $this->getColumn(ExportLib::ROLE_EMPTY), ['p' => 'secret'], $state), 'une colonne vidée part vide, même lue');
		$this->assertEquals('0', ExportLib::getValue(self::MODULE, ['default' => '0'] + $this->getColumn(ExportLib::ROLE_DEFAULT, isNull: FALSE), ['p' => '1'], $state), 'une colonne au défaut part à son défaut');
		$this->assertEquals('abc', ExportLib::getValue(self::MODULE, $this->getColumn(ExportLib::ROLE_VALUE), ['p' => 'abc'], $state), 'une valeur part telle quelle');

	}

	public function testValueStructure(): void {

		$state = $this->getState();
		$column = ['property' => 'structure'] + $this->getColumn(ExportLib::ROLE_STRUCTURE);

		$this->assertEquals('7', ExportLib::getValue(self::MODULE, $column, ['structure' => '7'], $state), 'la ligne de la structure copiée part');
		$this->assertEquals('A line of '.self::MODULE.' belongs to another structure', $this->getValueError(self::MODULE, $column, ['structure' => '8']), 'la ligne d\'une autre structure arrête l\'export');
		$this->assertEquals('A line of '.self::MODULE.' belongs to another structure', $this->getValueError(self::MODULE, $column, ['structure' => NULL]), 'une ligne commune sans structure n\'a pas été bornée, l\'export s\'arrête');
		$this->assertEquals(NULL, ExportLib::getValue('plant\Variety', $column, ['structure' => NULL], $state), 'dans une base de structure, une ligne reçue du référentiel part sans structure');
		$this->assertEquals('A line of plant\Variety belongs to another structure', $this->getValueError('plant\Variety', $column, ['structure' => '8']), 'dans une base de structure aussi, une autre structure arrête l\'export');

	}

	public function testValueAccount(): void {

		$state = $this->getState();

		$this->assertEquals('36', ExportLib::getValue(self::MODULE, $this->getColumn(ExportLib::ROLE_ACCOUNT), ['p' => '36'], $state), 'l\'identifiant d\'un compte part');
		$this->assertEquals('[3, 4]', ExportLib::getValue(self::MODULE, $this->getColumn(ExportLib::ROLE_ACCOUNT, type: 'json'), ['p' => '[3, 4]'], $state), 'une liste de comptes part telle quelle');
		$this->assertEquals(NULL, ExportLib::getValue(self::MODULE, $this->getColumn(ExportLib::ROLE_ACCOUNT), ['p' => NULL], $state), 'une colonne de compte vide le reste');
		$this->assertEquals([36, 3, 4], array_keys($state['accounts']), 'chaque compte cité est relevé, et rien d\'autre');

	}

	public function testValueElement(): void {

		$state = $this->getState();
		$column = $this->getColumn(ExportLib::ROLE_ELEMENT, 'series\Series');

		$this->assertEquals('1', ExportLib::getValue(self::MODULE, $column, ['p' => '1'], $state), 'un renvoi vers une ligne de l\'envoi garde son identifiant');
		$this->assertEquals(NULL, ExportLib::getValue(self::MODULE, $column, ['p' => '3'], $state), 'un renvoi vers la ligne d\'une autre structure part vide');
		$this->assertEquals([], $state['references'], 'rien de cela n\'est un référentiel');

		$this->assertEquals(
			'Property '.self::MODULE.'::p refers to line #3, which is not exported, and cannot leave empty',
			$this->getValueError(self::MODULE, $this->getColumn(ExportLib::ROLE_ELEMENT, 'series\Series', isNull: FALSE), ['p' => '3']),
			'un renvoi non nullable vers la ligne d\'une autre structure arrête l\'export'
		);

		$columnUnit = $this->getColumn(ExportLib::ROLE_INTEGER, 'product\Unit');

		$this->assertEquals('9', ExportLib::getValue(self::MODULE, $columnUnit, ['p' => '9'], $state), 'un renvoi vers une ligne sans structure garde son identifiant');
		$this->assertEquals('5', ExportLib::getValue(self::MODULE, $this->getColumn(ExportLib::ROLE_ELEMENT, 'reference\PlantFamily'), ['p' => '5'], $state), 'un renvoi vers un référentiel garde son identifiant');
		$this->assertEquals(['product\Unit' => [9 => TRUE], 'reference\PlantFamily' => [5 => TRUE]], $state['references'], 'les identifiants de référentiel cités sont relevés');

	}

	public function testValueJson(): void {

		$state = $this->getState();
		$column = $this->getColumn(ExportLib::ROLE_JSON, 'series\Series', type: 'json');

		$this->assertEquals('[1, 2]', ExportLib::getValue(self::MODULE, $column, ['p' => '[1, 2]'], $state), 'une liste dont tout est dans l\'envoi part telle qu\'elle est lue');
		$this->assertEquals('[1,2]', ExportLib::getValue(self::MODULE, $column, ['p' => '[1, 3, 2]'], $state), 'une liste perd l\'identifiant d\'une autre structure');
		$this->assertEquals('[]', ExportLib::getValue(self::MODULE, $column, ['p' => '[3]'], $state), 'une liste vidée reste une liste');
		$this->assertEquals('{"1":5.5}', ExportLib::getValue(self::MODULE, $column, ['p' => '{"1": 5.5, "3": 6}'], $state), 'un objet perd la clé d\'une autre structure');
		$this->assertEquals('{}', ExportLib::getValue(self::MODULE, $column, ['p' => '{"3": 6}'], $state), 'un objet vidé reste un objet');
		$this->assertEquals('null', ExportLib::getValue(self::MODULE, $column, ['p' => 'null'], $state), 'un `json` nul part tel quel');
		$this->assertEquals(NULL, ExportLib::getValue(self::MODULE, $column, ['p' => NULL], $state), 'une colonne vide le reste');

		$this->assertEquals('Property '.self::MODULE.'::p does not hold a list or an object of ids', $this->getValueError(self::MODULE, $column, ['p' => '"texte"']), 'un `json` qui n\'est ni une liste ni un objet arrête l\'export');
		$this->assertEquals('Property '.self::MODULE.'::p holds something else than ids', $this->getValueError(self::MODULE, $column, ['p' => '[1, "a"]']), 'une liste qui porte autre chose que des identifiants arrête l\'export');
		$this->assertEquals('Property '.self::MODULE.'::p holds something else than ids', $this->getValueError(self::MODULE, $column, ['p' => '[[1]]']), 'un identifiant niché arrête l\'export');

	}

	public function testValuePolymorphic(): void {

		$state = $this->getState();
		$column = ['property' => 'targetId'] + $this->getColumn(ExportLib::ROLE_POLYMORPHIC, 'targetType', type: 'int32', isNull: FALSE);

		$this->assertEquals('4', ExportLib::getValue('note\Target', $column, ['targetType' => 'plant-plant', 'targetId' => '4'], $state), 'une espèce de la structure garde son identifiant');
		$this->assertEquals([], $state['references'], 'elle n\'est pas relevée comme un référentiel');

		$this->assertEquals('5', ExportLib::getValue('note\Target', $column, ['targetType' => 'plant-plant', 'targetId' => '5'], $state), 'une espèce du référentiel garde son identifiant');
		$this->assertEquals(['reference\Plant' => [5 => TRUE]], $state['references'], 'elle est relevée comme un référentiel');

		$this->assertEquals('6', ExportLib::getValue('note\Target', $column, ['targetType' => 'map-bed', 'targetId' => '6'], $state), 'le type de la ligne choisit le module');

		$this->assertEquals(
			'Property note\Target::targetId refers to line #4, which is not exported, and cannot leave empty',
			$this->getValueError('note\Target', $column, ['targetType' => 'map-bed', 'targetId' => '4']),
			'l\'identifiant d\'une espèce n\'est pas celui d\'une planche'
		);

		$this->assertEquals(
			'Property note\Target::targetId has a type no table declares',
			$this->getValueError('note\Target', $column, ['targetType' => 'type-inconnu', 'targetId' => '4']),
			'un type que la table ne connait pas arrête l\'export'
		);

	}

	private function getStructure(string $type = \structure\Structure::PRODUCER, ?string $producerType = \structure\Structure::TRAINING, string $status = \structure\Structure::ACTIVE): \structure\Structure {

		return new \structure\Structure([
			'type' => $type,
			'producerType' => $producerType,
			'status' => $status,
		]);

	}

	private function getFixture(int $id): \structure\Structure {

		return \structure\Structure::model()
			->select(['id', 'type', 'producerType', 'status'])
			->whereId($id)
			->get();

	}

	private function assertRefused(\structure\Structure $eStructure, string $case): void {

		$parts = 0;
		$message = NULL;

		try {
			ExportLib::export($eStructure, 'test', function(string $part) use(&$parts) {
				$parts++;
			});
		} catch(\Exception $e) {
			$message = $e->getMessage();
		}

		$this->assertEquals('Structure #'.$eStructure['id'].' cannot be exported to a copy', $message, $case.' est refusé');
		$this->assertEquals(0, $parts, $case.' : aucune part n\'est remise');
		$this->assertFalse(\structure\Structure::model()->inTransaction(), $case.' : la transaction de l\'export est fermée');

	}

	/**
	 * Ce que la lecture sait de l'envoi, pour une structure 7 : les séries 1 et 2, les espèces 4, la planche 6,
	 * l'unité 9, sans structure, et l'espèce 5 du référentiel. La série 3 est celle d'une autre structure.
	 */
	private function getState(): array {

		return [
			'structure' => 7,
			'ranks' => [
				self::MODULE => ExportLib::RANK_COMMON,
				'series\Series' => ExportLib::RANK_COMMON,
				'product\Unit' => ExportLib::RANK_COMMON,
				'note\Target' => ExportLib::RANK_STRUCTURE,
				'plant\Plant' => ExportLib::RANK_STRUCTURE,
				'plant\Variety' => ExportLib::RANK_STRUCTURE,
				'map\Bed' => ExportLib::RANK_STRUCTURE,
				'work\Action' => ExportLib::RANK_STRUCTURE,
				'reference\Plant' => ExportLib::RANK_REFERENCE,
				'reference\PlantFamily' => ExportLib::RANK_REFERENCE,
			],
			'polymorphic' => ExportLib::POLYMORPHIC,
			'ids' => [
				'series\Series' => [1 => TRUE, 2 => TRUE],
				'product\Unit' => [],
				'plant\Plant' => [4 => TRUE],
				'map\Bed' => [6 => TRUE],
				'work\Action' => [],
			],
			'idsReference' => [
				'product\Unit' => [9 => TRUE],
				'reference\Plant' => [5 => TRUE],
			],
			'accounts' => [],
			'references' => [],
		];

	}

	private function getColumn(string $role, ?string $target = NULL, string $type = 'element32', bool $isNull = TRUE): array {

		return [
			'property' => 'p',
			'type' => $type,
			'role' => $role,
			'target' => $target,
			'null' => $isNull,
			'default' => NULL,
		];

	}

	private function getValueError(string $module, array $column, array $row): ?string {

		$state = $this->getState();

		try {
			ExportLib::getValue($module, $column, $row, $state);
		} catch(\Exception $e) {
			return $e->getMessage();
		}

		return NULL;

	}

}
?>
