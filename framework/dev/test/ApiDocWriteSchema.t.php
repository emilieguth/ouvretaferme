<?php
namespace dev;

/**
 * Sonde du générateur de documentation : ses méthodes de construction de schéma sont protégées,
 * et c'est justement là que se joue ce qu'un développeur externe lit dans la référence OpenAPI.
 */
class ApiDocWriteSchemaProbe extends ApiDocLib {

	public static function writable(\dev\ModuleLib $libModule, string $class, string $method = 'getPropertiesCreate'): ?array {

		$apiClass = $class.'_0_1betaApi';

		return self::getWritableProperties(
			new $apiClass(),
			$class,
			$method,
			self::getSchema($libModule, $class),
			self::fieldsOf($apiClass),
			$libModule,
		);

	}

	/** Les deux corps de requête d'une ressource, tels que la spécification les publiera. */
	public static function writeLists(\dev\ModuleLib $libModule, string $class): array {

		$apiClass = $class.'_0_1betaApi';

		return self::getWriteLists(
			new $apiClass(),
			$class,
			self::getRouteInfoForClass($apiClass),
			self::getSchema($libModule, $class),
			self::fieldsOf($apiClass),
			$libModule,
		);

	}

	public static function same(?array $first, ?array $second): bool {
		return self::sameProperties($first, $second);
	}

	public static function schemaOf(\dev\ModuleLib $libModule, string $class): array {
		return self::getSchema($libModule, $class);
	}

	public static function fieldsOf(string $apiClass): array {

		new $apiClass();

		return self::getObjectFields(self::getElementForClass($apiClass));

	}

	public static function schemas(string $class, array $fields, array $schema, ?array $writable, array $label, ?string $union = NULL, array $fieldsDoc = [], array $gestures = ['create', 'update']): array {
		return self::buildResourceSchemas($class, $fields, $schema, ['properties' => $writable, 'union' => $union, 'gestures' => $gestures], $label, $fieldsDoc);
	}

	public static function unionKind(\dev\ModuleLib $libModule, string $class, ?array $writable, string $method = 'getPropertiesCreate'): ?string {

		$apiClass = $class.'_0_1betaApi';

		return self::getUnionKind(
			new $apiClass(),
			$class,
			$method,
			$writable,
			self::getSchema($libModule, $class),
			self::fieldsOf($apiClass),
		);

	}

	public static function postman(array $routeInfo, array $writeSchema): array {
		return self::buildPostmanRequests($routeInfo, $writeSchema, $writeSchema);
	}

	public static function exposed(): array {
		return self::getExposedModules();
	}

}

/**
 * Le corps de requête publié pour une ressource dont les champs acceptés dépendent de l'élément.
 *
 * `getPropertiesCreate()` rend une `\Closure` dans une dizaine de Libs exposés : une facture de
 * solde et une facture d'acompte n'acceptent pas les mêmes champs. Le générateur ne la déroulait
 * pas et publiait un schéma sans aucune propriété, `InvoiceWrite` sortant en `{"properties":[]}`
 * dans la référence, ce qui se lit comme « aucun champ n'est accepté » alors que POST /invoice en
 * exige plusieurs. La closure est désormais jouée sur des éléments sondes et le schéma porte
 * l'union de ses branches ; il reste ouvert, et le repli sur un objet libre subsiste quand aucune
 * branche n'aboutit.
 *
 * Les modules cités sont des cas réels, choisis pour ce qu'ils font faire au générateur : la
 * facture pour un aiguillage sur une colonne, le client pour un aiguillage sur un champ sans
 * colonne.
 *
 * Lancement : dev/test package=dev file=ApiDocWriteSchema
 */
class ApiDocWriteSchemaTest extends \Test {

	/** Le label tel que le fournit ApiUi::getLabels(), réduit à ce que lit le schéma. */
	private const LABEL = [
		'title' => 'Factures',
		'description' => "Vos factures. Une facture de solde regroupe des ventes livrées d'un même client.",
	];

	private const SCHEMA = [
		'name' => ['type' => 'text8', 'nullable' => FALSE],
		'comment' => ['type' => 'text16', 'nullable' => TRUE],
	];

	private \dev\ModuleLib $libModule;

	public function init(): void {

		$this->libModule = new \dev\ModuleLib();
		$this->libModule->load();

	}

	/** L'union réellement obtenue pour un module, sondes comprises. */
	private function union(string $module, string $method = 'getPropertiesCreate'): ?array {
		return ApiDocWriteSchemaProbe::writable($this->libModule, $module, $method);
	}

	/**
	 * Une facture s'aiguille sur son profil, qui est une colonne : les deux branches doivent se
	 * retrouver dans la même liste, 'sales' ne valant que pour la facture de solde.
	 */
	public function testInvoiceUnionCoversBothProfiles(): void {

		$union = $this->union('selling\Invoice');

		$this->assertTrue(is_array($union), 'les champs acceptés par une facture sont établis');
		$this->assertTrue(in_array('sales', $union, TRUE), 'la branche facture de solde est couverte');
		$this->assertTrue(in_array('date', $union, TRUE), 'la branche facture d\'acompte est couverte');

	}

	/**
	 * Un client s'aiguille sur 'category', qui n'a pas de colonne : c'est l'API qui la pose sur
	 * l'élément. Sans sonde sur les champs exposés sans colonne, la closure retombait sur son cas
	 * par défaut et l'union se réduisait à ['category'].
	 */
	public function testCustomerUnionCoversCategories(): void {

		$union = $this->union('selling\Customer');

		$this->assertTrue(is_array($union), 'les champs acceptés par un client sont établis');
		$this->assertTrue(in_array('email', $union, TRUE), 'les champs d\'une catégorie identifiée sont couverts');
		$this->assertTrue(count($union) > 5, 'l\'union ne se réduit pas au seul champ d\'aiguillage');

	}

	/**
	 * Contrôle du contrôle : sans lui, une union rendue partout passerait les tests précédents sans
	 * que le générateur sache encore lire une liste ordinaire.
	 */
	public function testArrayWritableIsListed(): void {

		$writable = ApiDocWriteSchemaProbe::writable($this->libModule, 'thirdParty\ThirdParty');

		$this->assertTrue(is_array($writable), 'les propriétés d\'un tiers sont énumérables');
		$this->assertTrue(in_array('name', $writable, TRUE), 'la liste porte bien ses champs');

	}

	/** Une union n'a aucun champ obligatoire : ses branches s'excluent. */
	public function testUnionSchemaHasNoRequiredField(): void {

		[, $writeSchema] = ApiDocWriteSchemaProbe::schemas(
			'selling\Invoice',
			['name', 'comment'],
			self::SCHEMA,
			['name'],
			self::LABEL,
			'complete',
		);

		$this->assertEquals(['name'], array_keys($writeSchema['properties']), 'les champs de l\'union sont publiés');
		$this->assertTrue(isset($writeSchema['required']) === FALSE, 'aucun champ n\'est obligatoire dans tous les cas');
		$this->assertTrue(str_contains($writeSchema['description'] ?? '', 'facture de solde'), 'la description de la ressource est reprise');

	}

	/**
	 * Une union prouvée exhaustive se ferme : « Other properties » dans la référence est un aveu
	 * d'ignorance, il n'a rien à faire là où la liste est complète.
	 */
	public function testCompleteUnionIsClosed(): void {

		[, $writeSchema] = ApiDocWriteSchemaProbe::schemas(
			'selling\Invoice', ['name'], self::SCHEMA, ['name'], self::LABEL, 'complete',
		);

		$this->assertTrue(isset($writeSchema['additionalProperties']) === FALSE, 'l\'objet est fermé');

	}

	/** Une union dont l'exhaustivité n'est pas démontrée le dit, en restant ouverte. */
	public function testPartialUnionStaysOpen(): void {

		[, $writeSchema] = ApiDocWriteSchemaProbe::schemas(
			'selling\Invoice', ['name'], self::SCHEMA, ['name'], self::LABEL, 'partial',
		);

		$this->assertTrue(($writeSchema['additionalProperties'] ?? FALSE) === TRUE, 'l\'objet reste ouvert');
		$this->assertTrue(str_contains($writeSchema['description'] ?? '', 'D\'autres champs'), 'et l\'annonce');

	}

	/**
	 * Sur les modules réels : une facture nomme ses champs branche par branche, l'union les tient
	 * tous et se ferme ; un client délègue sa liste à une autre méthode, rien n'est démontrable et
	 * l'union reste ouverte. Sans ce test, la détection pourrait rendre 'partial' partout sans que
	 * les deux tests précédents s'en aperçoivent.
	 */
	public function testUnionKindOnRealModules(): void {

		$invoice = $this->union('selling\Invoice');
		$customer = $this->union('selling\Customer');

		$this->assertEquals(
			'complete',
			ApiDocWriteSchemaProbe::unionKind($this->libModule, 'selling\Invoice', $invoice),
			'les deux profils de facture sont couverts',
		);

		$this->assertEquals(
			'partial',
			ApiDocWriteSchemaProbe::unionKind($this->libModule, 'selling\Customer', $customer),
			'une liste déléguée ne prouve rien',
		);

		$this->assertTrue(
			ApiDocWriteSchemaProbe::unionKind($this->libModule, 'thirdParty\ThirdParty', ['name']) === NULL,
			'une liste fixe n\'est pas une union',
		);

	}

	/** Repli : quand aucune branche n'aboutit, on publie un objet libre plutôt qu'un objet vide. */
	public function testUnknownWritableGivesFreeSchema(): void {

		[, $writeSchema] = ApiDocWriteSchemaProbe::schemas(
			'selling\Invoice',
			['name', 'comment'],
			self::SCHEMA,
			NULL,
			self::LABEL,
		);

		$this->assertEquals('object', $writeSchema['type'], 'le corps de requête reste un objet');
		$this->assertTrue(($writeSchema['additionalProperties'] ?? FALSE) === TRUE, 'l\'objet accepte des champs non listés');
		$this->assertTrue(isset($writeSchema['properties']) === FALSE, 'aucune liste de propriétés vide n\'est publiée');
		$this->assertTrue(str_contains($writeSchema['description'] ?? '', 'facture de solde'), 'la description de la ressource est reprise');

	}

	/** Une liste connue et fixe continue de produire ses propriétés et ses champs obligatoires. */
	public function testKnownWritableKeepsProperties(): void {

		[$readSchema, $writeSchema] = ApiDocWriteSchemaProbe::schemas(
			'thirdParty\ThirdParty',
			['name', 'comment'],
			self::SCHEMA,
			['name'],
			self::LABEL,
		);

		$this->assertEquals(['name', 'comment'], array_keys($readSchema['properties']), 'le schéma de lecture porte tous les champs');
		$this->assertEquals(['name'], array_keys($writeSchema['properties']), 'le schéma d\'écriture porte les seuls champs modifiables');
		$this->assertEquals(['name'], $writeSchema['required'], 'un champ modifiable est obligatoire');
		$this->assertTrue(isset($writeSchema['additionalProperties']) === FALSE, 'une liste fixe n\'ouvre pas l\'objet');

	}

	/**
	 * La collection Postman se construit à partir du même schéma : sans propriétés à parcourir,
	 * elle doit produire une requête au corps vide plutôt que de se rompre.
	 */
	public function testPostmanAcceptsFreeSchema(): void {

		$requests = ApiDocWriteSchemaProbe::postman(
			[
				'create' => ['requestRoute' => 'invoice', 'scope' => 'commercialisation:write'],
				'read' => NULL,
				'list' => [],
				'update' => NULL,
				'delete' => NULL,
				'actions' => [],
			],
			['type' => 'object', 'additionalProperties' => TRUE, 'description' => 'libre'],
		);

		$this->assertEquals(1, count($requests), 'la requête de création est produite');
		$this->assertEquals('create', $requests[0]['name'], 'et c\'est bien celle de création');

	}

	/**
	 * Un champ propre à l'écriture doit être publié, avec son type quand une colonne le porte.
	 * Une vente se crée avec 'productsList' et 'source' ; le schéma d'écriture étant bâti sur les
	 * champs de sortie, aucun des deux n'apparaissait dans la référence.
	 */
	public function testWriteOnlyFieldsArePublished(): void {

		[, $writeSchema] = ApiDocWriteSchemaProbe::schemas(
			'thirdParty\ThirdParty',
			['name'],
			self::SCHEMA,
			['name', 'comment', 'productsList'],
			self::LABEL,
		);

		$this->assertEquals(['name', 'comment', 'productsList'], array_keys($writeSchema['properties']), 'les champs d\'écriture seule complètent le schéma');
		$this->assertEquals('string', $writeSchema['properties']['comment']['type'], 'un champ porté par une colonne garde son type');

	}

	/**
	 * Un champ nullable est obligatoire comme les autres : convertProperties() refuse le corps qui ne
	 * le porte pas (`.missing`), null étant une valeur à envoyer et non une absence. Le schéma ne
	 * déclarait obligatoires que les champs non nullables, et un corps conforme à la documentation
	 * était refusé (toolbox\MaintenanceDone, required [equipment, date]).
	 */
	public function testNullableWritableFieldIsRequired(): void {

		[, $writeSchema] = ApiDocWriteSchemaProbe::schemas(
			'thirdParty\ThirdParty',
			['name', 'comment'],
			self::SCHEMA,
			['name', 'comment'],
			self::LABEL,
		);

		$this->assertEquals(['name', 'comment'], $writeSchema['required'], 'le champ nullable est obligatoire');
		$this->assertTrue($writeSchema['properties']['comment']['nullable'], 'et le schéma dit qu\'il accepte null');

	}

	/** Sans colonne, le champ est publié sans type plutôt qu'avec un type inventé. */
	public function testWriteOnlyFieldWithoutColumnStaysUntyped(): void {

		[, $writeSchema] = ApiDocWriteSchemaProbe::schemas(
			'thirdParty\ThirdParty',
			['name'],
			self::SCHEMA,
			['name', 'productsList'],
			self::LABEL,
		);

		$this->assertTrue(isset($writeSchema['properties']['productsList']['type']) === FALSE, 'aucun type n\'est inventé');
		$this->assertTrue(($writeSchema['properties']['productsList']['description'] ?? '') !== '', 'le champ s\'explique');
		$this->assertTrue(in_array('productsList', $writeSchema['required'], TRUE), 'un champ sans type reste obligatoire, le corps qui ne le porte pas étant refusé');

	}

	/**
	 * Un champ lu dans le corps sans être une propriété n'est dans aucune liste : toolbox\EquipmentReading
	 * lit `confirmed` dans convertProperties(), et la référence ne le nommait que dans une phrase.
	 * Déclaré writeOnly, il sort dans le schéma d'écriture avec son type, sans devenir obligatoire ni
	 * passer en lecture.
	 */
	public function testDeclaredBodyFieldIsPublishedInWriteSchemaOnly(): void {

		$confirmed = ['type' => 'boolean', 'writeOnly' => TRUE, 'description' => 'Confirme le relevé.'];

		[$readSchema, $writeSchema] = ApiDocWriteSchemaProbe::schemas(
			'thirdParty\ThirdParty',
			['name', 'total'],
			self::SCHEMA,
			['name'],
			self::LABEL,
			fieldsDoc: ['confirmed' => $confirmed, 'total' => ['type' => 'number']],
		);

		$this->assertEquals(['name', 'confirmed'], array_keys($writeSchema['properties']), 'le champ déclaré writeOnly complète le schéma d\'écriture, pas le champ calculé');
		$this->assertEquals($confirmed, $writeSchema['properties']['confirmed'], 'avec le fragment déclaré');
		$this->assertEquals(['name'], $writeSchema['required'], 'sans devenir obligatoire');
		$this->assertEquals(['name', 'total'], array_keys($readSchema['properties']), 'et la lecture ne le rend pas');

	}

	/**
	 * Un champ déclaré pour un seul geste ne sort que dans le corps de ce geste, et sa clé
	 * 'gestures', étrangère à OpenAPI, ne sort pas. toolbox\MaintenanceDone lit `confirmed` à la
	 * création seulement, et la référence le publiait aussi dans le corps de la modification.
	 */
	public function testWriteOnlyFieldFollowsItsGestures(): void {

		$confirmed = ['type' => 'boolean', 'writeOnly' => TRUE, 'gestures' => ['create'], 'description' => 'Confirme le compteur.'];

		[, $createSchema] = ApiDocWriteSchemaProbe::schemas('thirdParty\ThirdParty', ['name'], self::SCHEMA, ['name'], self::LABEL, fieldsDoc: ['confirmed' => $confirmed], gestures: ['create']);
		[, $updateSchema] = ApiDocWriteSchemaProbe::schemas('thirdParty\ThirdParty', ['name'], self::SCHEMA, ['name'], self::LABEL, fieldsDoc: ['confirmed' => $confirmed], gestures: ['update']);
		[, $bothSchema] = ApiDocWriteSchemaProbe::schemas('thirdParty\ThirdParty', ['name'], self::SCHEMA, ['name'], self::LABEL, fieldsDoc: ['confirmed' => $confirmed]);

		$this->assertEquals(['name', 'confirmed'], array_keys($createSchema['properties']), 'le corps de la création le porte');
		$this->assertTrue(array_key_exists('gestures', $createSchema['properties']['confirmed']) === FALSE, 'sans la clé des gestes');
		$this->assertEquals(['name'], array_keys($updateSchema['properties']), 'le corps de la modification ne le porte pas');
		$this->assertEquals(['name', 'confirmed'], array_keys($bothSchema['properties']), 'un corps qui sert les deux gestes le porte');

	}

	/**
	 * Un champ qui se relit et que la création lit dans le corps sans le construire (l'intervention
	 * d'un temps de travail, series\Timesheet) se déclare par 'gestures' seule, sans writeOnly : il
	 * sort dans les deux schémas, obligatoire à la création quand 'required' le dit, et ni l'une ni
	 * l'autre clé ne sort. Avant, il ne figurait que dans la lecture.
	 */
	public function testReadFieldDeclaredForCreateIsPublishedInItsBody(): void {

		$task = ['type' => 'integer', 'format' => 'int64', 'gestures' => ['create'], 'required' => TRUE, 'description' => 'Référence de la tâche.'];

		[$readSchema, $createSchema] = ApiDocWriteSchemaProbe::schemas('thirdParty\ThirdParty', ['name', 'comment'], self::SCHEMA, ['name'], self::LABEL, fieldsDoc: ['comment' => $task], gestures: ['create']);
		[, $updateSchema] = ApiDocWriteSchemaProbe::schemas('thirdParty\ThirdParty', ['name', 'comment'], self::SCHEMA, ['name'], self::LABEL, fieldsDoc: ['comment' => $task], gestures: ['update']);

		$this->assertEquals(['name', 'comment'], array_keys($createSchema['properties']), 'le corps de la création le porte');
		$this->assertEquals(['name', 'comment'], $createSchema['required'] ?? NULL, 'obligatoire à la création');
		$this->assertEquals(['name'], array_keys($updateSchema['properties']), 'le corps de la modification ne le porte pas');
		$this->assertEquals(['type' => 'integer', 'format' => 'int64', 'description' => 'Référence de la tâche.'], $readSchema['properties']['comment'], 'la lecture le garde, sans les clés du générateur');
		$this->assertEquals(['type' => 'integer', 'format' => 'int64', 'description' => 'Référence de la tâche.'], $createSchema['properties']['comment'], 'la création aussi');

	}

	/**
	 * Les deux corps réellement publiés de toolbox\MaintenanceDone : la création et la modification
	 * diffèrent, et seule la première porte `confirmed`. toolbox\EquipmentReading le lit aux deux
	 * gestes, et le porte dans les deux.
	 */
	public function testPublishedBodiesCarryConfirmedOnlyWhereItIsRead(): void {

		$spec = ApiDocLib::buildOpenApiSpec(ApiDocWriteSchemaProbe::exposed(), $this->libModule);
		$schemas = $spec['components']['schemas'];

		$this->assertTrue(array_key_exists('confirmed', $schemas['MaintenanceDoneWrite']['properties']), 'la création d\'un entretien fait porte confirmed');
		$this->assertTrue(array_key_exists('confirmed', $schemas['MaintenanceDoneUpdate']['properties']) === FALSE, 'sa modification ne le porte pas');
		$this->assertEquals(['equipment', 'maintenance', 'name', 'date', 'value', 'cost', 'comment'], $schemas['MaintenanceDoneWrite']['required'], 'toute propriété de la création est obligatoire');

	}

	/**
	 * Une ressource qui ne se crée pas par l'API publie le corps de sa modification, pas celui de sa
	 * création. shop\Shop n'ouvre que le PUT : son corps annonçait 'shared', que la modification
	 * refuse, parce que le générateur interrogeait getPropertiesCreate() sans regarder les routes.
	 */
	public function testUpdateOnlyResourcePublishesItsUpdateBody(): void {

		$lists = ApiDocWriteSchemaProbe::writeLists($this->libModule, 'shop\Shop');
		$write = $lists['write']['properties'];

		$this->assertTrue(is_array($write), 'les champs acceptés par une boutique sont établis');
		$this->assertTrue(in_array('shared', $write, TRUE) === FALSE, 'le caractère collectif ne se modifie pas');
		$this->assertTrue(in_array('fqn', $write, TRUE), 'ce que la modification accepte reste publié');
		$this->assertTrue($lists['update'] === NULL, 'sans création, un seul corps de requête est publié');

	}

	/**
	 * Quand les deux gestes n'acceptent pas la même chose, la modification a son propre corps : sans
	 * lui, le PUT reprenait celui de la création, à quoi il ne ressemble pour aucune ressource du
	 * dépôt.
	 */
	public function testCreateAndUpdatePublishTwoBodiesWhenTheyDiffer(): void {

		$lists = ApiDocWriteSchemaProbe::writeLists($this->libModule, 'selling\Customer');

		$this->assertTrue($lists['update'] !== NULL, 'la modification a son propre corps');
		$this->assertTrue(
			ApiDocWriteSchemaProbe::same($lists['write']['properties'], $lists['update']['properties']) === FALSE,
			'et il diffère bien de celui de la création',
		);

	}

	/**
	 * Les branches se lisent aussi sur les éléments liés : shop\DateLib interroge l'ouverture de la
	 * boutique et ses points de retrait, jamais une colonne du créneau. Sans sonde sur le lié,
	 * expects() levait avant toute branche et le corps sortait libre, sans un seul champ.
	 */
	public function testLinkedElementProbeEstablishesFields(): void {

		$union = $this->union('shop\Date');

		$this->assertTrue(is_array($union), 'les champs acceptés par un créneau sont établis');

		$union ??= [];
		$this->assertTrue(in_array('catalogs', $union, TRUE), 'la branche boutique à fréquence est couverte');
		$this->assertTrue(in_array('points', $union, TRUE), 'la branche boutique à points de retrait est couverte');
		$this->assertTrue(in_array('productsList', $union, TRUE) === FALSE, 'ce que la classe API retire ne se publie pas');

	}

	/**
	 * Un élément lié posé vide n'est pas un élément lié absent : notEmpty() compte les clés, et
	 * cash\CashLib n'ouvre le montant qu'à une écriture hors transaction Stripe. Servir aux closures
	 * le seul fond où les liés sont posés retirait ces champs du corps publié.
	 */
	public function testAbsentLinkedElementIsProbedToo(): void {

		$union = $this->union('cash\Cash', 'getPropertiesUpdate');

		$this->assertTrue(is_array($union), 'les champs acceptés par une écriture de caisse sont établis');

		$union ??= [];
		$this->assertTrue(in_array('amountIncludingVat', $union, TRUE), 'la branche sans transaction est couverte');
		$this->assertTrue(in_array('type', $union, TRUE) === FALSE, 'ce que la modification exclut ne se publie pas');

	}

	/** Deux listes qui portent les mêmes champs disent la même chose, quel que soit leur ordre. */
	public function testSamePropertiesIgnoresOrder(): void {

		$this->assertTrue(ApiDocWriteSchemaProbe::same(['name', 'email'], ['email', 'name']), 'l\'ordre ne compte pas');
		$this->assertTrue(ApiDocWriteSchemaProbe::same(['name'], ['name', 'email']) === FALSE, 'un champ de plus compte');
		$this->assertTrue(ApiDocWriteSchemaProbe::same(NULL, NULL), 'deux listes indéterminées se valent');
		$this->assertTrue(ApiDocWriteSchemaProbe::same(NULL, ['name']) === FALSE, 'une liste indéterminée n\'en vaut aucune');

	}

	/**
	 * Sur la spécification entière : chaque corps de requête pointe vers un schéma qui existe, et le
	 * PUT d'une ressource dont la modification diffère de la création vise bien son propre schéma.
	 */
	public function testEveryRequestBodyPointsToAPublishedSchema(): void {

		$spec = ApiDocLib::buildOpenApiSpec(ApiDocWriteSchemaProbe::exposed(), $this->libModule);

		$missing = [];
		$updates = 0;

		foreach($spec['paths'] as $route => $operations) {

			foreach($operations as $verb => $operation) {

				// Une modification propose le corps complet en tête de son oneOf, à côté du partiel
				$body = $operation['requestBody']['content']['application/json']['schema'] ?? [];
				$reference = $body['$ref'] ?? $body['oneOf'][0]['$ref'] ?? NULL;

				if($reference === NULL) {
					continue;
				}

				$name = substr($reference, strrpos($reference, '/') + 1);

				if(array_key_exists($name, $spec['components']['schemas']) === FALSE) {
					$missing[] = $verb.' '.$route;
				}

				if($verb === 'put' and str_ends_with($name, 'Update')) {
					$updates++;
				}

			}

		}

		$this->assertEquals([], $missing, 'aucun corps de requête ne pointe dans le vide');
		$this->assertTrue($updates > 0, 'des modifications publient leur propre corps');
		$this->assertTrue(
			$spec['paths']['/shop/{id}']['put']['requestBody']['content']['application/json']['schema']['oneOf'][0]['$ref'] === '#/components/schemas/ShopWrite',
			'une ressource sans création garde un corps unique',
		);

	}

	/**
	 * Les modèles sont publiés dans l'ordre alphabétique : la page Models de GitBook les déroule
	 * tels quels, et chaque ressource doit retrouver son schéma d'écriture juste après elle.
	 * Le test construit la spécification entière, ce qui vérifie du même coup qu'elle se bâtit.
	 */
	public function testSchemasAreSortedAlphabetically(): void {

		$spec = ApiDocLib::buildOpenApiSpec(ApiDocWriteSchemaProbe::exposed(), $this->libModule);

		$names = array_keys($spec['components']['schemas']);
		$sorted = $names;
		sort($sorted);

		$this->assertEquals($sorted, $names, 'les modèles sont triés par nom');
		$this->assertTrue(count($names) > 100, 'la spécification porte bien tous les modèles');

	}

}
?>
