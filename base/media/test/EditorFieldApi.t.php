<?php
namespace media;

require_once __DIR__.'/../../structure/test/StructureConnectionFixture.php';

/**
 * Chaque champ HTML qu'une écriture publiée de l'API construit, tiré de la spécification que le
 * générateur publie (\dev\ApiDocLib::buildOpenApiSpec()), pour qu'un texte n'y soit jamais perdu sans
 * rien dire. Relevé par les glaçons de l'API le 26/11 : un texte sans balise envoyé au contenu d'une
 * note, d'une leçon ou d'un bloc était enregistré à NULL, une modification partielle effaçait le contenu
 * en place, et une liste levait une TypeError dans `XmlLib::fromHtml()`.
 *
 * Un champ est HTML quand sa colonne est de type `editor`, ou quand son cast déclaré dans `properties()`
 * convertit le texte par l'éditeur : le contenu d'une leçon n'a pas de colonne, il s'écrit dans son bloc
 * texte. Les champs d'un corps se lisent dans son schéma, ou dans le modèle de la ressource quand le
 * schéma est libre (BlockWrite).
 *
 * Quatre gestes par champ, chacun sur un élément recréé pour lui, dans la transaction du test :
 * - `témoin` : un HTML valide est accepté, sans quoi les refus qui suivent ne prouveraient rien ;
 * - `texte` : un texte sans balise est refusé en 400 sous `<Module>::<champ>.html`, comme le cast du
 *   socle le refuse (`Element::build()`, `framework/core/Data.php`) ;
 * - `efface` : sur un PUT, ce refus laisse en place le contenu que le geste vient d'écrire, relu avant
 *   et après ;
 * - `liste` : une liste et un objet sont refusés en 400 sous une erreur qui nomme le champ.
 *
 * Le test est rouge sur une écriture qui construit un champ HTML sans être jouée (ROUTES), sur une
 * route jouée qui n'en construit plus, sur une entrée de NOT_HTML que la spécification ne publie plus,
 * et sur un défaut qui n'est pas dans KNOWN comme sur une entrée de KNOWN qu'il ne voit plus : la liste
 * ne fait que baisser.
 *
 * Les formations se jouent avec la clé du réseau du décor, en production simulée
 * (`LearningSetting::$active` à faux), comme `learning\BlockApiTest`. Le reste avec la clé de la
 * structure de décor F1.
 *
 * Lancement : dev/test package=media file=EditorFieldApi
 */
class EditorFieldApiTest extends \dev\ApiTest {

	use \structure\StructureConnectionFixture;

	/** Réseau du décor commun, dans `LearningSetting::STRUCTURE_BETA` en dev */
	const NETWORK = \structure\FixtureLib::G3;

	/** Compte du décor commun sans structure, qui administre le réseau le temps du geste */
	const EMAIL_KEY = 'decor.sans.structure@example.org';

	const HTML = '<p>Un texte en HTML</p>';
	const TEXT = 'Un texte sans balise';

	/** Les écritures publiées qui construisent un champ HTML, chacune avec ce qu'elle vise. */
	const ROUTES = [
		'POST note', 'PUT note/{id}',
		'POST plantSize', 'PUT plantSize/{id}',
		'POST product', 'PUT product/{id}',
		'POST sequence', 'PUT sequence/{id}',
		'PATCH series/{id}/close',
		'PUT shop/{id}', 'PUT shopDate/{id}',
		'POST invoice', 'POST invoice/deposit',
		'PATCH sale/{id}/deliveryNote', 'PATCH sale/{id}/orderForm',
		'PUT course/{id}',
		'POST lesson', 'PUT lesson/{id}',
		'POST block', 'PUT block/{id}',
		'POST faq', 'PUT faq/{id}',
	];

	/** Les champs que le schéma et le modèle désignent sans que la route les construise en HTML. */
	const NOT_HTML = [
		'POST block/image content' => "Le contenu est l'image en base64, que la route dépose dans les médias sans construire de bloc.",
		'PUT block/{id}/media content' => "Le contenu est l'image en base64, que la route dépose dans les médias sans construire le texte du bloc.",
		'POST invoice/deposit paymentCondition' => "Une facture d'acompte ne construit pas ses conditions de paiement (InvoiceLib::getPropertiesCreate(), profil DEPOSIT) : le schéma libre du corps nomme les champs de la facture, la route ignore celui-ci.",
		'PUT course/{id}/objectiveList objectives' => "Le corps porte la liste des objectifs, des libellés en texte brut (learning\Objective::label), et non la colonne HTML objectives de la formation, que la route n'écrit pas. Ses refus sont joués par testObjectiveList() (main/learning/test/Api.t.php).",
	];

	const SALE_DOCUMENT = "Le bon est généré par PdfLib::generateBusinessFromInput() (commercialisation/selling/lib/Pdf.l.php), qui construit la vente sans l'origine api : le texte sans balise est enregistré à NULL sans refus. Fichier du lot de la vente.";

	/** Les défauts encore connus, par geste, avec leur cause. */
	const KNOWN = [
		'PATCH sale/{id}/deliveryNote deliveryNoteHeader texte' => self::SALE_DOCUMENT,
		'PATCH sale/{id}/deliveryNote deliveryNoteFooter texte' => self::SALE_DOCUMENT,
		'PATCH sale/{id}/orderForm orderFormPaymentCondition texte' => self::SALE_DOCUMENT,
		'PATCH sale/{id}/orderForm orderFormHeader texte' => self::SALE_DOCUMENT,
		'PATCH sale/{id}/orderForm orderFormFooter texte' => self::SALE_DOCUMENT,
	];

	private array $spec = [];

	private array $observed = [];

	private bool $activeInitial;

	protected function getTransactionModel(): \ModuleModel {
		return new \learning\CourseModel();
	}

	public function setUp(): void {

		parent::setUp();

		$this->activeInitial = \learning\LearningSetting::$active;
		\learning\LearningSetting::$active = FALSE;

	}

	public function tearDown(): void {

		\learning\LearningSetting::$active = $this->activeInitial;

		parent::tearDown();

	}

	public function testFields(): void {

		$libModule = new \dev\ModuleLib();
		$libModule->load();

		$this->spec = \dev\ApiDocLib::buildOpenApiSpec(\dev\ApiDocLib::getDocumentedModules(), $libModule);

		$fields = $this->getFields();

		$notHtml = array_intersect_key($fields, self::NOT_HTML);
		$fields = array_diff_key($fields, self::NOT_HTML);

		$routes = array_values(array_unique(array_map(fn(string $key) => implode(' ', array_slice(explode(' ', $key), 0, 2)), array_keys($fields))));

		$unplayed = array_values(array_diff($routes, self::ROUTES));
		$gone = array_values(array_diff(self::ROUTES, $routes));
		$notHtmlGone = array_values(array_diff(array_keys(self::NOT_HTML), array_keys($notHtml)));

		$this->assertEquals([], $unplayed, 'Écritures qui construisent un champ HTML sans être jouées, à monter dans getContext() puis à déclarer dans ROUTES : '.implode(', ', $unplayed));
		$this->assertEquals([], $gone, 'Écritures de ROUTES qui ne construisent plus aucun champ HTML, à retirer de ROUTES et de getContext() : '.implode(', ', $gone));
		$this->assertEquals([], $notHtmlGone, 'Entrées de NOT_HTML que la spécification ne publie plus, à retirer : '.implode(', ', $notHtmlGone));

		foreach($fields as $key => $module) {

			[$method, $route, $field] = explode(' ', $key);

			if(in_array($method.' '.$route, self::ROUTES, TRUE)) {
				$this->play($method, $route, $field, $module);
			}

		}

		$observed = array_keys($this->observed);
		$new = array_values(array_diff($observed, array_keys(self::KNOWN)));
		$fixed = array_values(array_diff(array_keys(self::KNOWN), $observed));

		$this->assertEquals([], $new, 'Défauts sur un champ HTML, à corriger : '.implode(' | ', array_map(fn(string $entry) => $entry.' ('.$this->observed[$entry].')', $new)));
		$this->assertEquals([], $fixed, 'Entrées de KNOWN que le parcours ne voit plus, à retirer : '.implode(', ', $fixed));

	}

	/**
	 * Chaque champ HTML d'une écriture publiée, `<MÉTHODE> <route> <champ>` => module de l'élément que
	 * la route écrit.
	 */
	private function getFields(): array {

		$routes = new \ReflectionProperty('Api', 'routes')->getValue();
		$elements = new \ReflectionProperty('Api', 'elements')->getValue();

		$modules = [];

		foreach($elements as $list) {
			foreach($list as $element) {
				$modules[$element['class']] ??= $element['module'];
			}
		}

		$fields = [];

		foreach($this->spec['paths'] as $path => $operations) {

			foreach(['post', 'put', 'patch'] as $method) {

				if(isset($operations[$method]['requestBody']) === FALSE) {
					continue;
				}

				$route = substr($path, 1);

				// Une écriture dont la classe ne déclare aucun élément n'a pas de modèle où lire un champ
				$module = $modules[$routes[strtoupper($method)][$route]['class'] ?? NULL] ?? NULL;

				if($module === NULL) {
					continue;
				}

				foreach($this->getBodyFields($operations[$method]['requestBody']['content']['application/json']['schema'] ?? [], $module) as $field) {

					if($this->isHtml($module, $field)) {
						$fields[strtoupper($method).' '.$route.' '.$field] = $module;
					}

				}

			}

		}

		return $fields;

	}

	/** Les champs d'un corps : ceux de chaque branche, ceux qu'une modification partielle nomme, ou ceux du modèle quand le schéma est libre. */
	private function getBodyFields(array $schema, string $module): array {

		$fields = [];

		foreach($schema['oneOf'] ?? [$schema] as $branch) {

			$branch = $this->resolve($branch);

			$fields = array_merge(
				$fields,
				array_diff(array_keys($branch['properties'] ?? []), ['properties']),
				$branch['properties']['properties']['items']['enum'] ?? []
			);

		}

		if($fields === []) {
			$fields = array_merge($module::model()->getProperties(), array_keys(\Element::declaredFor($module)));
		}

		return array_values(array_unique($fields));

	}

	private function resolve(mixed $schema): array {

		if(is_array($schema) === FALSE) {
			return [];
		}

		if(isset($schema['$ref'])) {
			return $this->spec['components']['schemas'][substr($schema['$ref'], strlen('#/components/schemas/'))] ?? [];
		}

		return $schema;

	}

	/**
	 * Une colonne `editor`, ou un cast déclaré qui passe par l'éditeur : seul le source du cast le dit,
	 * une propriété sans colonne n'ayant pas de type. Le source est lu à la recherche de `fromHtml(` ou
	 * de `castHtml(` : un cast qui confierait l'éditeur à une autre fonction échapperait au parcours.
	 */
	private function isHtml(string $module, string $field): bool {

		$model = $module::model();

		if($model->hasProperty($field) and str_starts_with($model->getPropertyType($field), 'editor')) {
			return TRUE;
		}

		$declared = \Element::declaredFor($module)[$field] ?? NULL;

		if($declared === NULL or $declared->cast === NULL) {
			return FALSE;
		}

		$reflection = new \ReflectionFunction($declared->cast);
		$source = implode('', array_slice(file($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));

		return (str_contains($source, 'fromHtml(') or str_contains($source, 'castHtml('));

	}

	private function play(string $method, string $route, string $field, string $module): void {

		$key = $method.' '.$route.' '.$field;
		$short = substr($module, strpos($module, '\\') + 1).'::'.$field;

		// Témoin
		$response = $this->send($method, $route, $field, self::HTML);

		if($response === NULL) {
			return;
		}

		if($response['status'] < 200 or $response['status'] >= 300) {
			$this->observe('témoin', $key, $this->describe($response));
			return;
		}

		// Texte sans balise, relu avant et après sur une modification
		$before = NULL;
		$after = NULL;

		$read = ($method === 'POST') ? NULL : function(array $context) use($route, $field, $module): mixed {
			return $this->read($route, $field, $module, $context);
		};

		$response = $this->send($method, $route, $field, self::TEXT, $read, $before, $after);

		if($response !== NULL) {

			if($response['status'] !== 400 or in_array($short.'.html', $this->getCodes($response), TRUE) === FALSE) {
				$this->observe('texte', $key, $this->describe($response));
			}

			if($method !== 'POST' and $before !== $after) {
				$this->observe('efface', $key, json_encode($before).' devenu '.json_encode($after));
			}

		}

		// Liste et objet
		foreach([[], ['texte' => self::TEXT]] as $value) {

			$response = $this->send($method, $route, $field, $value);

			if($response === NULL) {
				continue;
			}

			$naming = array_filter($this->getCodes($response), fn(string $code) => str_starts_with($code, $short.'.'));

			if($response['status'] !== 400 or $naming === []) {
				$this->observe('liste', $key, json_encode($value).' : '.$this->describe($response));
				break;
			}

		}

	}

	/**
	 * Un geste : l'élément visé est recréé, puis la valeur envoyée, pour que le geste ne lise rien de ce
	 * que le précédent a écrit. Une modification reçoit d'abord le HTML témoin, pour avoir un contenu à
	 * garder.
	 *
	 * @return ?array La réponse, NULL quand le contexte n'a pas pu être monté (le défaut est relevé).
	 */
	private function send(string $method, string $route, string $field, mixed $value, ?\Closure $read = NULL, mixed &$before = NULL, mixed &$after = NULL): ?array {

		$tokenInitial = \api\ApiSetting::$devAccessToken;
		$eStructureInitial = \structure\Structure::getConnected();

		try {

			try {
				$context = $this->getContext($method.' '.$route);
			} catch(\Throwable $e) {
				$this->observe('contexte', $method.' '.$route.' '.$field, get_class($e).' '.$e->getMessage());
				return NULL;
			}

			$body = match($method) {
				'PUT' => ['properties' => [$field]],
				default => $context['body'] ?? []
			};

			if($method === 'PUT' and $value !== self::HTML) {
				$this->callApi($method, $route, body: $body + [$field => self::HTML], get: $context['get']);
			}

			if($read !== NULL) {
				$before = $read($context);
			}

			try {
				$response = $this->callApi($method, $route, body: [$field => $value] + $body, get: $context['get'] ?? []);
			} catch(\Throwable $e) {
				$response = ['status' => 500, 'body' => get_class($e).' '.$e->getMessage()];
			}

			if($read !== NULL) {
				$after = $read($context);
			}

			return $response;

		} finally {
			\api\ApiSetting::$devAccessToken = $tokenInitial;
			$this->openStructure($eStructureInitial);
		}

	}

	/** Le contenu en place : sa colonne, ou la ressource relue par l'API quand il n'en a pas. */
	private function read(string $route, string $field, string $module, array $context): mixed {

		if($module::model()->hasProperty($field)) {

			return $module::model()
				->select($field)
				->whereId($context['get']['id'])
				->get()[$field] ?? NULL;

		}

		return $this->callApi('GET', explode('/{id}', $route)[0].'/{id}', get: ['id' => $context['get']['id']])['body'][$field] ?? NULL;

	}

	private function getCodes(array $response): array {

		if(is_array($response['body']) === FALSE) {
			return [];
		}

		return array_values(array_filter(array_map(fn($entry) => is_array($entry) ? ($entry['code'] ?? NULL) : NULL, $response['body'])));

	}

	private function describe(array $response): string {

		$codes = $this->getCodes($response);

		return $response['status'].($codes === [] ? (is_string($response['body']) ? ' '.$response['body'] : '') : ' '.implode(', ', $codes));

	}

	private function observe(string $gesture, string $key, string $detail): void {
		$this->observed[$key.' '.$gesture] = $detail;
	}

	/**
	 * Ce que vise une écriture : l'identifiant de l'élément (`get`), le corps qui l'accompagne (`body`),
	 * monté sous la clé de la structure qui l'écrit.
	 */
	private function getContext(string $route): array {

		return match($route) {

			'POST note' => ['body' => $this->getNoteBody()],
			'PUT note/{id}' => ['get' => ['id' => $this->create('note', $this->getNoteBody())]],

			'POST plantSize' => ['body' => $this->getSizeBody()],
			'PUT plantSize/{id}' => ['get' => ['id' => $this->create('plantSize', $this->getSizeBody())]],

			'POST product' => ['body' => $this->getProductBody()],
			'PUT product/{id}' => ['get' => ['id' => $this->create('product', $this->getProductBody())]],

			'POST sequence' => ['body' => $this->getSequenceBody()],
			'PUT sequence/{id}' => ['get' => ['id' => $this->create('sequence', $this->getSequenceBody())]],

			'PATCH series/{id}/close' => ['get' => ['id' => $this->createSeries()], 'body' => ['outcome' => \series\Series::SUCCESS]],

			'PUT shop/{id}' => ['get' => ['id' => $this->createShop()['id']]],
			'PUT shopDate/{id}' => ['get' => ['id' => $this->createShopDate()]],

			'POST invoice' => ['body' => $this->getInvoiceBody()],
			'POST invoice/deposit' => ['body' => $this->getDepositBody()],

			'PATCH sale/{id}/deliveryNote', 'PATCH sale/{id}/orderForm' => ['get' => ['id' => $this->createSale(\selling\Sale::CONFIRMED, $this->createCustomer(\selling\Customer::PRO))], 'body' => []],

			'PUT course/{id}' => ['get' => ['id' => $this->createCourse()]],
			'POST lesson' => ['body' => $this->getLessonBody($this->createChapter())],
			'PUT lesson/{id}' => ['get' => ['id' => $this->create('lesson', $this->getLessonBody($this->createChapter()))]],
			'POST block' => ['body' => $this->getBlockBody($this->create('lesson', $this->getLessonBody($this->createChapter())))],
			'PUT block/{id}' => ['get' => ['id' => $this->create('block', $this->getBlockBody($this->create('lesson', $this->getLessonBody($this->createChapter()))))]],

			'POST faq' => ['body' => $this->getFaqBody()],
			'PUT faq/{id}' => ['get' => ['id' => $this->create('faq', $this->getFaqBody())]],

		};

	}

	/** Un élément créé par l'API, le geste échouant sur une création refusée. */
	private function create(string $route, array $body): int {

		$response = $this->callApi('POST', $route, body: $body);

		if(is_int($response['body']['id'] ?? NULL) === FALSE) {
			throw new \Exception('POST '.$route.' répond '.$response['status'].' : '.json_encode($response['body']));
		}

		return $response['body']['id'];

	}

	private function getNoteBody(): array {

		return [
			'title' => 'Note du parcours HTML',
			'notebook' => NULL,
			'content' => self::HTML,
			'readers' => \note\Note::TEAM
		];

	}

	/**
	 * Une espèce de la structure, créée sans build() : il jugerait le nom et le cycle que saisit
	 * l'utilisateur, et le parcours éprouve ce qu'on écrit sur l'espèce, pas sa saisie.
	 */
	private function createPlant(): int {

		$ePlant = new \plant\Plant([
			'name' => 'Espèce du parcours HTML '.uniqid(),
			'structure' => $this->eStructure,
			'cycle' => \plant\Plant::ANNUAL,
		]);

		\plant\PlantLib::create($ePlant);

		return $ePlant['id'];

	}

	private function getSizeBody(): array {

		return [
			'plant' => $this->createPlant(),
			'name' => 'Calibre du parcours HTML',
			'comment' => self::HTML,
			'yield' => TRUE
		];

	}

	private function getProductBody(): array {

		return [
			'unit' => NULL, 'name' => 'Produit du parcours HTML', 'category' => NULL, 'profile' => 'other',
			'reference' => NULL, 'compositionVisibility' => NULL, 'plant' => NULL,
			'variety' => NULL, 'packaging' => NULL, 'ingredients' => NULL,
			'frozen' => NULL, 'allergens' => NULL, 'distribution' => 'production', 'origin' => NULL,
			'additional' => NULL, 'description' => self::HTML, 'organic' => 'no', 'qualities' => [],
			'duplicateOf' => NULL, 'pro' => TRUE, 'private' => FALSE, 'proOrPrivate' => NULL,
			'proPrice' => 15.0, 'proPriceDiscount' => NULL, 'proPackaging' => NULL, 'privatePrice' => NULL,
			'privatePriceDiscount' => NULL, 'vat' => 'FR_VAT_NORMAL', 'proOrPrivatePrice' => NULL,
			'proAccountNumber' => NULL, 'privateAccountNumber' => NULL
		];

	}

	private function getSequenceBody(): array {

		return [
			'name' => 'Itinéraire du parcours HTML '.uniqid(),
			'cycle' => \sequence\Sequence::ANNUAL,
			'perennialLifetime' => NULL,
			'description' => self::HTML,
			'use' => \sequence\Sequence::BED,
			'bedWidth' => 80,
			'alleyWidth' => 40,
			'plantsList' => [$this->createPlant()]
		];

	}

	/**
	 * Une série ouverte, créée sans build() : il jugerait les cultures que saisit l'utilisateur, et le
	 * parcours éprouve la clôture, pas la saisie.
	 */
	private function createSeries(): int {

		$eSeries = new \series\Series([
			'structure' => $this->eStructure,
			'sequence' => new \sequence\Sequence(),
			'name' => 'Série du parcours HTML',
			'cycle' => \series\Series::ANNUAL,
			'use' => \series\Series::BLOCK,
			'mode' => \series\Series::OPEN_FIELD,
			'season' => \Clock::year(),
			'plants' => 1,
			'areaTarget' => 100,
			'perennialFirst' => new \series\Series(),
			'duplicateOf' => new \series\Series(),
		]);

		\series\SeriesLib::create($eSeries);

		return $eSeries['id'];

	}

	/**
	 * Une boutique personnelle, créée sans build() : il jugerait l'adresse, le paiement et le partage que
	 * règle le gérant, et le parcours éprouve ce qu'on écrit sur la boutique, pas sa saisie.
	 */
	private function createShop(): \shop\Shop {

		$eShop = new \shop\Shop([
			'name' => 'Boutique du parcours HTML',
			'fqn' => 'parcours-html-'.uniqid(),
			'structure' => $this->eStructure,
			'type' => \shop\Shop::PRIVATE,
			'shared' => FALSE,
			'hasPoint' => FALSE
		]);

		\shop\ShopLib::create($eShop);

		return $eShop;

	}

	/**
	 * Une date de la boutique, créée sans build() : il jugerait l'ordre des bornes de commande que saisit
	 * le gérant, et le parcours les pose dans l'ordre.
	 */
	private function createShopDate(): int {

		$eShop = $this->createShop();

		$eDate = new \shop\Date([
			'shop' => $eShop,
			'type' => \shop\Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => \shop\Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', \Clock::shift('+1 day')),
			'orderEndAt' => date('Y-m-d H:i:s', \Clock::shift('+7 days')),
			'deliveryDate' => date('Y-m-d', \Clock::shift('+10 days')),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog'
		]);

		\shop\DateLib::create($eDate);

		return $eDate['id'];

	}

	/**
	 * Un client professionnel pour le bon de livraison et le bon de commande, que la structure du décor
	 * ne produit que pour eux, un particulier pour la facture, qui demande à un professionnel un SIRET et
	 * une adresse de facturation.
	 */
	private function createCustomer(string $category): int {

		$country = $this->eStructure['legalCountry']['id'];
		$pro = ($category === \selling\Customer::PRO);

		return $this->create('customer', [
			'category' => $category,
			'firstName' => $pro ? NULL : 'Client',
			'lastName' => $pro ? NULL : 'Parcours HTML '.uniqid(),
			'commercialName' => $pro ? 'Client du parcours HTML '.uniqid() : NULL,
			'name' => NULL,
			'legalName' => NULL,
			'contactName' => NULL,
			'deliveryCountry' => $country,
			'invoiceCountry' => $country,
			'walletEnabled' => FALSE,
			'invoiceStreet1' => NULL,
			'invoiceStreet2' => NULL,
			'invoicePostcode' => NULL,
			'invoiceCity' => NULL,
			'deliveryStreet1' => NULL,
			'deliveryStreet2' => NULL,
			'deliveryPostcode' => NULL,
			'deliveryCity' => NULL,
			'siret' => NULL,
			'vatNumber' => NULL,
			'vatApplication' => \selling\Customer::NORMAL,
			'electronicAddress' => NULL,
			'email' => NULL,
			'phone' => NULL,
			'defaultPaymentMethod' => NULL
		]);

	}

	/** Une vente d'une marchandise, que demande un bon de livraison. */
	private function createSale(string $preparationStatus, int $customer): int {

		return $this->create('sale', [
			'customer' => $customer,
			'deliveredAt' => \Clock::date(),
			'shipping' => NULL,
			'preparationStatus' => $preparationStatus,
			'productsList' => [
				[
					'product' => NULL,
					'nature' => \selling\Item::GOOD,
					'organic' => \selling\Item::NO,
					'qualities' => [],
					'name' => 'Marchandise du parcours HTML',
					'packaging' => NULL,
					'locked' => \selling\Item::PRICE,
					'unit' => NULL,
					'unitPrice' => 10.0,
					'unitPriceInitial' => NULL,
					'number' => 1,
					'price' => NULL,
					'vatRate' => 20.0
				]
			]
		]);

	}

	private function getInvoiceBody(): array {

		$customer = $this->createCustomer(\selling\Customer::PRIVATE);

		return [
			'customer' => $customer,
			'sales' => [$this->createSale(\selling\Sale::DELIVERED, $customer)],
			'date' => \Clock::date(),
			'dueDate' => date('Y-m-d', \Clock::shift('+30 days')),
			'paymentCondition' => self::HTML,
			'header' => self::HTML,
			'footer' => self::HTML,
			'status' => \selling\Invoice::DRAFT
		];

	}

	/** Une facture d'acompte s'adosse à un règlement encaissé d'avance sur une vente confirmée. */
	private function getDepositBody(): array {

		$sale = $this->createSale(\selling\Sale::CONFIRMED, $this->createCustomer(\selling\Customer::PRIVATE));

		$eMethod = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::TRANSFER);

		$payments = $this->callApi('PATCH', 'sale/{id}/payments', body: [
			'payments' => [
				[
					'method' => $eMethod['id'],
					'amountIncludingVat' => 5.0,
					'status' => \payment\Payment::PAID,
					'paidAt' => \Clock::date()
				]
			]
		], get: ['id' => $sale]);

		$payment = $payments['body']['payments'][0]['id'] ?? throw new \Exception('PATCH sale/{id}/payments répond '.$payments['status'].' : '.json_encode($payments['body']));

		return [
			'payment' => $payment,
			'date' => \Clock::date(),
			'header' => self::HTML,
			'footer' => self::HTML,
			'status' => \selling\Invoice::DRAFT
		];

	}

	/**
	 * La clé du réseau du décor, que le compte du décor sans structure administre le temps du geste :
	 * une clé ne s'obtient qu'au nom d'un administrateur, et le réseau n'en a pas.
	 */
	private function asNetwork(): void {

		$eStructure = \structure\StructureLib::getById(self::NETWORK);
		$eUser = \user\UserLib::getByEmail(self::EMAIL_KEY);

		if($eStructure->empty() or $eUser->empty()) {
			throw new \Exception('décor absent : le réseau '.self::NETWORK.' et le compte '.self::EMAIL_KEY.', structure/configure/fixtureAi write=1 à jouer');
		}

		// L'adhésion au réseau se lit et s'écrit sous lui, comme l'invitation qu'il accepte, et non sous F1 que le test ouvre
		$this->asConnected($eStructure, function() use($eStructure, $eUser) {

			if(\structure\MemberLib::isAdmin($eUser, $eStructure) === FALSE) {

				// Les rôles se lisent dans un cache redis qu'un rechargement de la base ne vide pas
				\structure\RoleLib::deleteCache($eStructure);

				// Hors build(), comme le pose InviteLib::accept() : un membre entre par une invitation, aucun
				// formulaire ne le construit
				\structure\MemberLib::create(new \structure\Member([
					'user' => $eUser,
					'structure' => $eStructure,
					'role' => \structure\RoleLib::getOne($eStructure, 'admin'),
					'status' => \structure\Member::IN
				]));

			}

		});

		\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken(self::NETWORK);

		// L'appel s'adresse au réseau sous le réseau ouvert, comme `ApiTest::init()` ouvre F1 pour les appels de sa clé :
		// le résolveur de l'API lit l'abonnement et l'administrateur de la structure de la clé avant de la connecter.
		// `send()` rend F1, qu'il a trouvée en entrant, à la fin du geste.
		$this->openStructure($eStructure);

	}

	private function createCourse(): int {

		$this->asNetwork();

		$eTheme = \learning\ThemeLib::getAll()->first() ?? throw new \Exception('décor absent : thématiques, structure/fixture write=1 à jouer');
		$eLevel = \learning\LevelLib::getAll()->first() ?? throw new \Exception('décor absent : niveaux, structure/fixture write=1 à jouer');

		return $this->create('course', [
			'name' => 'zzTest formation du parcours HTML',
			'summary' => 'Une formation écrite par l\'API.',
			'theme' => $eTheme['id'],
			'subtheme' => NULL,
			'level' => $eLevel['id'],
		]);

	}

	private function createChapter(): int {

		return $this->create('chapter', [
			'course' => $this->createCourse(),
			'name' => 'Module du parcours HTML',
			'summary' => NULL,
			'phase' => NULL,
		]);

	}

	private function getLessonBody(int $chapter): array {

		return [
			'chapter' => $chapter,
			'name' => 'Leçon du parcours HTML',
			'minutes' => 12,
			'content' => self::HTML,
			'validation' => \learning\Lesson::DECLARED,
			'quizThreshold' => NULL,
		];

	}

	private function getBlockBody(int $lesson): array {

		return [
			'lesson' => $lesson,
			'parent' => NULL,
			'type' => \block\BlockTypeLib::TEXT,
			'variant' => NULL,
			'title' => NULL,
			'content' => self::HTML,
			'url' => NULL,
			'settings' => [],
			'anchor' => NULL,
		];

	}

	private function getFaqBody(): array {

		$this->asNetwork();

		return [
			'question' => 'Pourquoi le parcours HTML ?',
			'answer' => self::HTML,
			'symptoms' => self::HTML,
			'steps' => self::HTML,
			'notes' => self::HTML,
			'demoPage' => NULL,
			'demoPath' => NULL,
			'keywords' => 'parcours html',
			'screen' => \learning\Faq::SERIES,
			'verdict' => \learning\Faq::INTENDED,
			'status' => \learning\Faq::PUBLISHED,
			'chapter' => NULL,
			'discordUrl' => 'https://discord.com/channels/1/2/3',
		];

	}

}
?>
