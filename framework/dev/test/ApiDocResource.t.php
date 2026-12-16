<?php
namespace dev;

/**
 * Ce que la référence OpenAPI publie au niveau de la ressource : son libellé, et le schéma
 * d'écriture qui l'accompagne.
 *
 * Deux défauts que la page Models rendait visibles au lecteur. Un module exposé sans entrée dans
 * l'`apiLabels()` de son package sortait titré « History », le
 * commentaire compris. Et chaque ressource publiait un schéma d'écriture, y compris celles qui se
 * lisent seulement : quatorze objets vides annonçaient une écriture qui n'existe pas.
 *
 * Lancement : dev/test package=dev file=ApiDocResource
 */
class ApiDocResourceTest extends \Test {

	private array $spec;

	public function init(): void {

		$libModule = new ModuleLib();
		$libModule->load();

		$this->spec = ApiDocLib::buildOpenApiSpec(ApiDocLib::getExposedModules(), $libModule);

	}

	/** Toutes les références de la spécification, avec le chemin où chacune a été trouvée. */
	private function getReferences(): array {

		$references = [];

		array_walk_recursive($this->spec, function($value, $key) use (&$references) {

			if($key === '$ref' and is_string($value)) {
				$references[$value] = TRUE;
			}

		});

		return array_keys($references);

	}

	/**
	 * Un groupe sans libellé sort avec le commentaire du gabarit en guise de titre, comme un module (cf.
	 * le test suivant) : le package `api` a publié « Api » ainsi au-dessus des abonnements aux webhooks.
	 */
	public function testNothingIsLeftUnlabelled(): void {

		$todos = [];

		array_walk_recursive($this->spec, function($value, $key) use (&$todos) {

			if(is_string($value) and str_contains($value, 'TODO')) {
				$todos[] = $key.' = '.$value;
			}

		});

		$this->assertEquals([], $todos, 'libellés du gabarit publiés : '.implode(', ', $todos));

	}

	/**
	 * Une sous-liste charge la ressource de `{id}` comme une lecture (`ModuleApi::load()`) : l'identifiant d'un
	 * élément inconnu, ou d'un abonnement d'une autre clé, rend 404 avant toute liste. Seules les sous-listes sur
	 * mesure l'annonçaient.
	 */
	public function testSubListsAnswerNotFound(): void {

		$silencieuses = [];
		$sousListes = 0;

		foreach($this->spec['paths'] as $route => $methods) {

			if(preg_match('#\{id\}/[a-zA-Z]+List$#', $route) === 0 or isset($methods['get']) === FALSE) {
				continue;
			}

			$sousListes++;

			if(isset($methods['get']['responses']['404']) === FALSE) {
				$silencieuses[] = $route;
			}

		}

		$this->assertTrue($sousListes > 10, 'des sous-listes sont publiées');
		$this->assertEquals([], $silencieuses, 'sous-listes sans 404 : '.implode(', ', $silencieuses));

	}

	/**
	 * Le secret de signature d'un abonnement ne sort qu'à la création et à la rotation
	 * (`Webhook_0_1betaApi`, `pushSecret()`) : la référence l'annonce dans ces deux réponses et nulle part
	 * ailleurs, sans quoi un intégrateur l'attendrait d'une lecture.
	 */
	public function testWebhookSecretIsDocumentedWhereItIsReturned(): void {

		$found = [];

		foreach($this->spec['paths'] as $route => $methods) {

			foreach($methods as $method => $operation) {

				foreach($operation['responses'] ?? [] as $code => $response) {

					if(isset($response['content']['application/json']['schema']['properties']['secret'])) {
						$found[] = strtoupper($method).' '.$route.' '.$code;
					}

				}

			}

		}

		$this->assertEquals(['POST /webhook 201', 'PATCH /webhook/{id}/rotate 200'], $found, 'réponses qui annoncent le secret : '.implode(', ', $found));
		$this->assertTrue(isset($this->spec['components']['schemas']['Webhook']['properties']['secret']) === FALSE, 'la lecture d\'un abonnement n\'annonce pas le secret');

	}

	/**
	 * Chaque geste d'un abonnement et le renvoi d'un envoi disent l'état qui les refuse, celui que juge leur
	 * `accept*` : la phrase générique ne dit pas à un intégrateur quoi relire. Ils refusent en 400 sous un code du
	 * module, et le 400 publié étant celui de toutes les routes, c'est la réponse de la route qui nomme ce code,
	 * chacun avec son message dans `api\AlertUi`. Le test ne lit pas les codes que la route lève : un code levé que
	 * la réponse oublie lui échappe, et c'est `WebhookApi` qui éprouve chaque refus.
	 */
	public function testWebhookActionsSayWhyTheyAreRefused(): void {

		$generic = [];
		$unknown = [];
		$actions = 0;

		foreach($this->spec['paths'] as $route => $methods) {

			if(preg_match('#^/webhook(Delivery)?/\{id\}/[a-zA-Z]+$#', $route) === 0 or isset($methods['patch']) === FALSE) {
				continue;
			}

			$actions++;

			preg_match_all('/\bWebhook(?:Delivery)?::[a-zA-Z]+/', $methods['patch']['responses']['200']['description'] ?? '', $matches);

			if($matches[0] === []) {
				$generic[] = $route;
			}

			foreach($matches[0] as $code) {
				if(\api\AlertUi::getError($code, []) === NULL) {
					$unknown[] = $route.' '.$code;
				}
			}

		}

		$this->assertEquals(7, $actions, 'les gestes des abonnements et le renvoi sont publiés');
		$this->assertEquals([], $generic, 'gestes dont la réponse ne nomme pas le code de leur refus 400, à écrire dans sa description (response) d\'apiRoutes() de framework/api/ui/Dev.o.php : '.implode(', ', $generic));
		$this->assertEquals([], $unknown, 'codes de refus cités par la doc sans message dans framework/api/ui/Alert.u.php : '.implode(', ', $unknown));

	}

	/**
	 * Le journal d'un abonnement liste des envois : `webhook/{id}/deliveryList` les publiait sous le schéma de
	 * l'abonnement, comme les sous-listes d'une boutique sous celui de la boutique.
	 */
	public function testSubListsPublishWhatTheyList(): void {

		$found = [];

		foreach(['/webhook/{id}/deliveryList', '/shop/{id}/datesList', '/shop/{id}/rangesList', '/shop/{id}/departmentsList', '/shop/{id}/sharesList'] as $route) {
			$reference = $this->spec['paths'][$route]['get']['responses']['200']['content']['application/json']['schema']['properties']['list']['items']['$ref'] ?? '';
			$found[$route] = substr($reference, strrpos($reference, '/') + 1);
		}

		$this->assertEquals([
			'/webhook/{id}/deliveryList' => 'WebhookDelivery',
			'/shop/{id}/datesList' => 'ShopDate',
			'/shop/{id}/rangesList' => 'Range',
			'/shop/{id}/departmentsList' => 'Department',
			'/shop/{id}/sharesList' => 'Share',
		], $found);

	}

	/** Un module exposé sans libellé sort avec le commentaire du gabarit en guise de titre. */
	public function testEveryResourceIsLabelled(): void {

		$manquants = [];

		foreach($this->spec['components']['schemas'] as $name => $schema) {

			foreach(['title', 'description'] as $key) {

				if(str_contains($schema[$key] ?? '', 'TODO')) {
					$manquants[] = $name.'.'.$key;
				}

			}

		}

		$this->assertEquals([], $manquants, 'libellés à écrire : '.implode(', ', $manquants));

	}

	/** Une ressource en lecture seule n'a pas de corps de requête à publier. */
	public function testNoOrphanWriteSchema(): void {

		$used = [];

		foreach($this->getReferences() as $reference) {
			$used[substr($reference, strrpos($reference, '/') + 1)] = TRUE;
		}

		$orphelins = [];

		foreach(array_keys($this->spec['components']['schemas']) as $name) {

			if(str_ends_with($name, 'Write') and isset($used[$name]) === FALSE) {
				$orphelins[] = $name;
			}

		}

		$this->assertEquals([], $orphelins, 'schémas d\'écriture que rien n\'utilise : '.implode(', ', $orphelins));

	}

	/**
	 * Un corps de requête qui n'accepte aucun champ se lit « rien n'est modifiable » : c'est faux dès
	 * lors qu'une route POST ou PUT le désigne. Cas vus en vrai : structure\Member et structure\System
	 * ne se créent pas par l'API, seulement s'y modifient, et le générateur ne lisait alors que
	 * getPropertiesCreate(). Un objet délibérément ouvert (additionalProperties) dit au contraire ce
	 * qu'on sait et reste acceptable.
	 */
	public function testWriteSchemasAcceptSomething(): void {

		$muets = [];

		foreach($this->spec['paths'] as $route => $methods) {

			foreach($methods as $method => $operation) {

				if(in_array($method, ['post', 'put'], TRUE) === FALSE) {
					continue;
				}

				$reference = $operation['requestBody']['content']['application/json']['schema']['$ref'] ?? NULL;

				if($reference === NULL) {
					continue;
				}

				$name = substr($reference, strrpos($reference, '/') + 1);
				$schema = $this->spec['components']['schemas'][$name] ?? [];

				if(($schema['properties'] ?? []) === [] and isset($schema['additionalProperties']) === FALSE) {
					$muets[] = $method.' '.$route.' -> '.$name;
				}

			}

		}

		$this->assertEquals([], $muets, 'corps de requête sans champ acceptable : '.implode(', ', $muets));

	}

	/**
	 * Contrôle du contrôle : un générateur qui cesserait de publier les schémas d'écriture passerait
	 * le test précédent sans que la référence documente encore le moindre corps de requête.
	 */
	public function testWriteSchemasAreStillPublished(): void {

		$write = array_filter(
			array_keys($this->spec['components']['schemas']),
			fn($name) => str_ends_with($name, 'Write'),
		);

		$this->assertTrue(count($write) > 30, 'les ressources modifiables gardent leur schéma d\'écriture');
		$this->assertTrue(in_array('InvoiceWrite', $write, TRUE), 'une ressource à routes d\'écriture publie le sien');

	}

	/**
	 * Le corps qu'une route d'action annonce doit être celui qu'elle lit.
	 *
	 * Le générateur ne sait pas le déduire, ce qu'une action lit vivant dans sa closure : faute de
	 * mieux il publiait le schéma d'écriture de la ressource pour toutes. PATCH invoice/{id}/confirm
	 * ne lit rien du tout et annonçait les sept champs modifiables d'une facture ; PUT
	 * product/{id}/vignette n'attend qu'un contenu encodé et annonçait les trente et un champs d'un
	 * produit. Chaque route le déclare désormais dans l'apiRoutes() de son package.
	 */
	public function testActionsDeclareTheirBody(): void {

		$menteuses = [];

		foreach($this->spec['paths'] as $route => $methods) {

			// Une action porte un segment de plus que sa ressource
			if(preg_match('#\{id\}/[a-zA-Z]#', $route) === 0) {
				continue;
			}

			foreach($methods as $method => $operation) {

				$reference = $operation['requestBody']['content']['application/json']['schema']['$ref'] ?? NULL;

				if($reference !== NULL) {
					$menteuses[] = strtoupper($method).' '.$route.' -> '.substr($reference, strrpos($reference, '/') + 1);
				}

			}

		}

		$this->assertEquals([], $menteuses, 'actions annonçant le corps de leur ressource : '.implode(', ', $menteuses));

	}

	/**
	 * Contrôle du contrôle : le test précédent passerait si le générateur cessait de publier le
	 * moindre corps de requête, ou si plus aucune route d'action n'était déclarée.
	 */
	public function testActionBodiesAreStillPublished(): void {

		$sansCorps = 0;
		$avecCorps = 0;

		foreach($this->spec['paths'] as $route => $methods) {

			if(preg_match('#\{id\}/[a-zA-Z]#', $route) === 0) {
				continue;
			}

			foreach($methods as $operation) {

				if(isset($operation['requestBody'])) {
					$avecCorps++;
				} else {
					$sansCorps++;
				}

			}

		}

		$this->assertTrue($avecCorps > 5, 'des actions publient un corps sur mesure');
		$this->assertTrue($sansCorps > 10, 'des actions déclarent ne rien attendre');

	}

	/**
	 * Une référence désigne une entrée de components, schéma ou réponse : retirer un schéma sans
	 * regarder qui le vise laisserait un lien mort dans la référence publiée.
	 */
	public function testEveryReferenceResolves(): void {

		$cassees = [];

		foreach($this->getReferences() as $reference) {

			$parts = explode('/', $reference);
			$name = array_pop($parts);
			$section = array_pop($parts);

			if(isset($this->spec['components'][$section][$name]) === FALSE) {
				$cassees[] = $reference;
			}

		}

		$this->assertEquals([], $cassees, 'références cassées : '.implode(', ', $cassees));

	}

	/**
	 * Une intégration qui lit ses éléments un par un épuise ses appels du jour : la page de lecture
	 * d'un élément renvoie à la liste qui les rend par identifiants. Contrôle du contrôle, la page
	 * d'un produit, dont la liste porte ids, doit en être.
	 */
	public function testEveryReadPointsToItsListByIds(): void {

		$muettes = [];

		foreach($this->spec['paths'] as $route => $methods) {

			if(preg_match('#^/([a-zA-Z]+)/\{id\}$#', $route, $match) === 0 or isset($methods['get']) === FALSE) {
				continue;
			}

			$list = $this->spec['paths']['/'.$match[1].'List']['get'] ?? NULL;

			if($list === NULL or in_array('ids', array_column($list['parameters'] ?? [], 'name'), TRUE) === FALSE) {
				continue;
			}

			if(str_contains($methods['get']['description'], '/'.$match[1].'List?ids=') === FALSE) {
				$muettes[] = $route;
			}

		}

		$this->assertEquals([], $muettes, 'lectures sans renvoi à leur liste par ids : '.implode(', ', $muettes));
		$this->assertTrue(str_contains($this->spec['paths']['/product/{id}']['get']['description'], '/productList?ids='), 'la lecture d\'un produit renvoie à sa liste par ids');

	}

}
?>
