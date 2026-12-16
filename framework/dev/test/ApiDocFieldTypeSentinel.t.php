<?php
namespace dev;

/**
 * Le type des champs publiés dans la référence OpenAPI.
 *
 * Chaque package déclare désormais ces champs dans son `ui/Dev.o.php` (`apiFields()`), là où
 * vivent déjà ses libellés. Ce test garde la porte : un champ calculé ajouté demain sans
 * déclaration fait échouer la suite plutôt que de sortir en texte dans la documentation.
 *
 * Lancement : dev/test package=dev file=ApiDocFieldTypeSentinel
 */
class ApiDocFieldTypeSentinelTest extends \Test {

	private array $spec;

	public function init(): void {

		$libModule = new ModuleLib();
		$libModule->load();

		$this->spec = ApiDocLib::buildOpenApiSpec(ApiDocLib::getExposedModules(), $libModule);

	}

	/** Les champs de tous les schémas, aplatis, avec leur chemin pour situer un échec. */
	private function getFields(): array {

		$fields = [];

		foreach($this->spec['components']['schemas'] as $name => $schema) {
			foreach($schema['properties'] ?? [] as $field => $property) {
				$fields[$name.'.'.$field] = $property;
			}
		}

		return $fields;

	}

	/** Aucun champ ne doit être publié avec un type que le générateur n'a pas su établir. */
	public function testNoFieldIsPublishedWithoutType(): void {

		$sansType = [];

		foreach($this->getFields() as $path => $property) {
			if(str_contains($property['description'] ?? '', 'TODO')) {
				$sansType[] = $path;
			}
		}

		$this->assertEquals([], $sansType, 'champs sans type : '.implode(', ', $sansType));

	}

	/**
	 * Contrôle du contrôle : sans lui, un générateur qui cesserait de publier les champs calculés
	 * passerait le test précédent, la référence perdant les collections embarquées en silence.
	 */
	public function testDeclaredFieldsCarryTheirType(): void {

		$fields = $this->getFields();

		$this->assertEquals('integer', $fields['Sale.itemsCount']['type'] ?? NULL, 'un compteur est un entier');
		$this->assertEquals('number', $fields['BankAccount.balance']['type'] ?? NULL, 'un solde est un nombre');
		$this->assertEquals('array', $fields['Sale.payments']['type'] ?? NULL, 'les règlements sortent en tableau');
		$this->assertEquals(
			'#/components/schemas/Amortization',
			$fields['Asset.amortizations']['items']['$ref'] ?? NULL,
			'une collection embarquée pointe vers le schéma de sa ressource',
		);

	}

	/**
	 * Les valeurs d'un enum se résolvent sur le module qui porte la colonne, jamais sur le nom de la
	 * ressource. Cinq ressources portent selling\Sale ; seule celle qui s'appelle comme lui trouvait
	 * la constante, les quatre autres retombaient sur strtolower('NOT_PAID') et publiaient
	 * 'not_paid' là où l'API échange 'not-paid'.
	 */
	public function testEnumValuesComeFromTheModuleConstants(): void {

		$fields = $this->getFields();

		$reference = $fields['Sale.paymentStatus']['enum'] ?? [];

		foreach([\selling\Sale::NOT_PAID, \selling\Sale::PARTIAL_PAID, \selling\Sale::NEVER_PAID] as $value) {

			$this->assertTrue(
				in_array($value, $reference, TRUE),
				'la ressource qui porte le nom de son module résout '.$value,
			);

		}

		foreach(['MarketSale', 'SharedSale'] as $resource) {

			$this->assertEquals(
				$reference,
				$fields[$resource.'.paymentStatus']['enum'] ?? [],
				$resource.' publie les valeurs de selling\Sale',
			);

		}

	}

	/**
	 * Contrôle du contrôle : le test précédent ne porte que sur une colonne. Celui-ci relève tout
	 * enum dont une valeur garde l'underscore du nom de la constante, signature du repli
	 * strtolower(). Les constantes du dépôt écrivent leurs valeurs composées avec un tiret ; le
	 * jour où l'une prendrait un underscore, c'est ici qu'il faudra la nommer.
	 *
	 * Error est écarté : son schéma est écrit à la main dans le générateur, ses codes ne viennent
	 * d'aucune constante de module.
	 */
	public function testNoEnumValueIsApproximated(): void {

		$approximees = [];

		foreach($this->getFields() as $path => $property) {

			if(str_starts_with($path, 'Error.')) {
				continue;
			}

			foreach($property['enum'] ?? [] as $value) {

				if(str_contains($value, '_')) {
					$approximees[] = $path.' = '.$value;
				}

			}

		}

		$this->assertEquals([], $approximees, 'valeurs approximées : '.implode(', ', $approximees));

	}

	/**
	 * Un champ dont une corrélation transforme la valeur doit déclarer son type dans l'apiFields()
	 * de son package. Sinon le générateur publie celui de la colonne, et le schéma décrit ce qui est
	 * stocké au lieu de ce qui est échangé.
	 *
	 * Le cas est plus vicieux que celui du champ sans colonne, qui sort avec un TODO et que le
	 * premier test de ce fichier attrape : ici le type existe, il est simplement faux. Relevé à
	 * l'introduction du test : quinze champs, dont selling\Sale.items qui annonçait un entier pour
	 * un tableau d'articles, la colonne items comptant les lignes.
	 */
	public function testCorrelatedFieldsDeclareTheirType(): void {

		$fields = ApiUi::getFields();
		$nues = [];

		foreach(ApiDocLib::getExposedModules() as $class) {

			$package = substr($class, 0, strpos($class, '\\'));
			$path = \Package::getPath($package).'/api/'.substr($class, strpos($class, '\\') + 1).'_0_1beta.a.php';

			if(is_file($path) === FALSE) {
				continue;
			}

			preg_match_all('/\'([a-zA-Z]+)\'\s*=>\s*fn\(\\\\ApiData/', file_get_contents($path), $matches);

			foreach(array_unique($matches[1]) as $field) {

				if(array_key_exists($field, $fields[$class] ?? []) === FALSE) {
					$nues[] = $class.'.'.$field;
				}

			}

		}

		$this->assertEquals([], $nues, 'corrélations sans type déclaré : '.implode(', ', $nues));

	}

	/**
	 * Contrôle du contrôle : le test précédent repose sur un relevé par lecture du source. S'il
	 * cessait de trouver les corrélations, il passerait sans plus rien vérifier.
	 */
	public function testCorrelationsAreStillFound(): void {

		$fields = ApiUi::getFields();

		$this->assertTrue(count($fields) > 10, 'les packages déclarent leurs champs');
		$this->assertTrue(
			array_key_exists('items', $fields['selling\Sale'] ?? []),
			'une corrélation connue est bien couverte',
		);

	}

	/**
	 * Ce que les validateurs OpenAPI refusent et que GitBook rend sans broncher : une énumération sans
	 * valeur (une colonne qui emprunte la liste d'une autre, que le générateur ne savait pas lire), un
	 * exemple nul sur un champ qui ne l'est pas, deux opérations sous le même identifiant.
	 */
	public function testSpecificationIsValid(): void {

		$invalid = [];

		$walk = function(array $node, string $path) use (&$walk, &$invalid) {

			if(array_key_exists('enum', $node) and $node['enum'] === []) {
				$invalid[] = $path.' enum vide';
			}

			if(array_key_exists('example', $node) and $node['example'] === NULL and ($node['nullable'] ?? FALSE) === FALSE) {
				$invalid[] = $path.' exemple nul';
			}

			foreach($node as $key => $child) {
				if(is_array($child)) {
					$walk($child, $path.'.'.$key);
				}
			}

		};

		$walk($this->spec, '');

		$operationIds = [];

		foreach($this->spec['paths'] as $operations) {
			foreach($operations as $operation) {
				$operationIds[] = $operation['operationId'] ?? '';
			}
		}

		foreach(array_count_values($operationIds) as $operationId => $count) {
			if($operationId === '' or $count > 1) {
				$invalid[] = 'operationId « '.$operationId.' » porté par '.$count.' opération(s)';
			}
		}

		$this->assertEquals([], $invalid, 'spécification invalide : '.implode(', ', $invalid));

	}

	/** Une référence de schéma déclarée à la main doit désigner un schéma qui existe. */
	public function testSchemaReferencesResolve(): void {

		$cassees = [];

		foreach($this->getFields() as $path => $property) {

			// Une liste json aux éléments libres porte un schéma vide, qui doit sortir en objet JSON
			$items = is_array($property['items'] ?? NULL) ? $property['items'] : [];

			$ref = $items['$ref'] ?? $property['allOf'][0]['$ref'] ?? $property['$ref'] ?? NULL;

			if($ref === NULL) {
				continue;
			}

			$name = substr($ref, strrpos($ref, '/') + 1);

			if(isset($this->spec['components']['schemas'][$name]) === FALSE) {
				$cassees[] = $path.' -> '.$ref;
			}

		}

		$this->assertEquals([], $cassees, 'références cassées : '.implode(', ', $cassees));

	}

}
?>
