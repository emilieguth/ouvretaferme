<?php
namespace dev;

/**
 * Le tour des filtres de lecture de l'API, depuis la spécification que le générateur publie
 * (\dev\ApiDocLib::buildOpenApiSpec()). Chaque paramètre de requête d'une route GET est envoyé vide,
 * puis d'un autre type que celui documenté :
 *
 * - vide, il vaut absent : même statut et mêmes codes qu'un appel qui ne le porte pas, comme le laisse
 *   un formulaire envoyé sans rien choisir. Avant, `season=` sur `zoneList`, `siret=` sur
 *   `thirdPartyList` ou `folder=` sur `proofList` rendaient 500 `missing_argument`, relevés par les
 *   glaçons de l'API le 26/11 ;
 * - d'un autre type, il est refusé en 400 par un code qui le nomme ;
 * - dans les deux cas, jamais 500.
 *
 * Deux typologies se jouent en plus sur les filtres de date :
 *
 * - une semaine qui n'existe pas (2027-W53, 2027 n'a que 52 semaines ISO) est refusée en 400 par un code
 *   qui nomme le filtre, comme une semaine mal écrite. Étiquette `inexistante` ;
 * - une paire de bornes publiée, `<nom>From` et `<nom>To`, envoyée dans le désordre est refusée en 400 par
 *   `<nom>From.after.<nom>To`, et les deux bornes égales passent comme un appel sans elles. Avant,
 *   `timesheetList` avec `dateFrom` après `dateTo` rendait 200 et une liste vide, relevé par un
 *   intégrateur le 05/12. Les semaines de la paire sont prises à cheval sur deux années (2026-W52 avant
 *   2027-W01). Étiquettes `inversée` et `égale`.
 *
 * Une route sous un identifiant (`market/{id}/salesList`) se joue sur le premier élément que rend la
 * liste de sa ressource (`marketList`). Celle que le tour ne sait pas joindre est nommée dans UNREACHED
 * avec sa raison : le test est rouge sur une route ni jouée ni nommée, et sur une route nommée qu'il joue.
 *
 * Le tour se joue sur la structure de décor F1 (ApiTest::STRUCTURE), en lecture seule.
 *
 * Lancement : dev/test package=dev file=ApiListFilterTour
 */
class ApiListFilterTourTest extends ApiTest {

	/**
	 * Les routes que le tour ne joint pas, avec la cause qu'il en donne : le scope des formations fermé, le
	 * jeton de dev refusé par les webhooks, une liste sans élément dans le décor F1. Une route sous un
	 * identifiant passe par le même `Api::load()` que sa liste : le filtre vide y vaut absent par le même chemin.
	 */
	const UNREACHED = [
		'webhookList' => 'Répond 403 token_not_allowed sans filtre.',
		'webhook/{id}/deliveryList' => 'WebhookList répond 403 sans élément.',
		'financialYear/{id}/document' => 'Répond 412 no_document sans filtre.',
		'invoicingList' => 'Répond 412 accept_pdp sans filtre.',
		'courseList' => 'Répond 403 scope_not_open sans filtre.',
		'courseDateList' => 'Répond 403 scope_not_open sans filtre.',
		'faqList' => 'Répond 403 scope_not_open sans filtre.',
		'course/{id}/chapterList' => 'CourseList répond 403 sans élément.',
		'course/{id}/phasesList' => 'CourseList répond 403 sans élément.',
		'course/{id}/usage' => 'CourseList répond 403 sans élément.',
		'courseDate/{id}/enrollmentList' => 'CourseDateList répond 403 sans élément.',
		'chapter/{id}/lessonList' => 'ChapterList répond 404 sans élément.',
		'lesson/{id}/questionsList' => 'LessonList répond 404 sans élément.',
		'lesson/{id}/blocksList' => 'LessonList répond 404 sans élément.',
		'marketSale/{id}/itemsList' => 'MarketSaleList répond 404 sans élément.',
		'proof/{id}/download' => 'ProofList répond 200 sans élément.',
		'composition/{id}/itemsList' => 'CompositionList répond 200 sans élément.',
		'sharedSale/{id}/salesList' => 'SharedSaleList répond 200 sans élément.',
		'sharedSale/{id}/itemsList' => 'SharedSaleList répond 200 sans élément.',
		'sequenceCrop/{id}/flowsList' => 'SequenceCropList répond 200 sans élément.',
		'sequence/{id}/cropsList' => 'SequenceList répond 200 sans élément.',
		'sequence/{id}/flowsList' => 'SequenceList répond 200 sans élément.',
		'shopDate/{id}/salesList' => 'ShopDateList répond 200 sans élément.',
		'shopDate/{id}/itemsList' => 'ShopDateList répond 200 sans élément.',
		'shop/{id}/datesList' => 'ShopList répond 200 sans élément.',
		'shop/{id}/rangesList' => 'ShopList répond 200 sans élément.',
		'shop/{id}/departmentsList' => 'ShopList répond 200 sans élément.',
		'shop/{id}/sharesList' => 'ShopList répond 200 sans élément.',
	];

	/**
	 * Les défauts encore connus, `<route> <paramètre> vide|faux`, avec leur lot : le test est rouge sur un
	 * défaut qui n'y est pas, et sur une entrée que le tour ne voit plus.
	 */
	const KNOWN = [
	];

	/** La valeur d'un paramètre exigé, pour que l'appel atteigne les autres. */
	const REQUIRED = [
		'season' => 2026,
		'dateFrom' => '2026-01-01',
		'dateTo' => '2026-12-31',
	];

	/** Les motifs que le générateur publie pour une semaine et une date et heure (\dev\ApiDocLib::propertySchema()). */
	const PATTERN_WEEK = '^[0-9]{4}-W[0-9]{2}$';
	const PATTERN_DATETIME = '^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$';

	/** Une semaine qui a la forme d'une semaine et n'existe pas : 2027 n'en a que 52. */
	const WEEK_MISSING = '2027-W53';

	/** Deux bornes dans l'ordre, par genre, la semaine à cheval sur deux années. */
	const BOUNDS = [
		'date' => ['2026-01-01', '2026-12-31'],
		'datetime' => ['2026-01-01 00:00:00', '2026-12-31 00:00:00'],
		'week' => ['2026-W52', '2027-W01'],
	];

	private array $defects = [];
	private array $played = [];
	private array $unreached = [];

	protected function getTransactionModel(): \ModuleModel {
		return new \api\LogModel();
	}

	public function testTour(): void {

		// Le décor n'a pas les RH, que les absences et les contrats demandent : la transaction du test
		// les referme
		\structure\FeatureLib::updateFeature($this->eStructure, 'hasHr', TRUE);

		$libModule = new \dev\ModuleLib();
		$libModule->load();

		$spec = \dev\ApiDocLib::buildOpenApiSpec(\dev\ApiDocLib::getDocumentedModules(), $libModule);

		$published = [];

		foreach($spec['paths'] as $path => $operations) {

			$parameters = array_filter($operations['get']['parameters'] ?? [], fn(array $parameter) => $parameter['in'] === 'query');

			if($parameters === []) {
				continue;
			}

			$route = substr($path, 1);
			$published[$route] = TRUE;

			$get = $this->getRequired($parameters);

			if(str_contains($route, '{id}')) {

				$id = $this->getFirstId($route);

				if($id === NULL) {
					continue;
				}

				$get['id'] = $id;

			}

			// Une route qui refuse l'appel avant de lire ses arguments ne juge aucun filtre
			$response = $this->call($route, $get);

			if($response['status'] !== 200) {
				$this->unreached[$route] = 'répond '.$response['status'].' '.implode(', ', $this->getCodes($response)).' sans filtre';
				continue;
			}

			$this->played[$route] = TRUE;

			foreach($parameters as $parameter) {
				$this->tourParameter($route, $get, $parameter);
			}

			$this->tourRanges($route, $get, $parameters);

		}

		$silent = array_diff_key($published, $this->played, self::UNREACHED);
		$played = array_intersect_key(self::UNREACHED, $this->played);

		$this->assertEquals([], array_keys($silent), 'routes à filtres ni jouées ni nommées, à rendre jouables ou à nommer dans UNREACHED avec leur cause : '.implode(', ', array_map(fn($route) => $route.' ('.($this->unreached[$route] ?? '?').')', array_keys($silent))));
		$this->assertEquals([], array_keys($played), 'routes de UNREACHED que le tour joue désormais, à retirer de la liste : '.implode(', ', array_keys($played)));

		$changed = array_keys(array_filter(self::UNREACHED, fn(string $reason, string $route) => isset($this->unreached[$route]) and $reason !== ucfirst($this->unreached[$route]).'.', ARRAY_FILTER_USE_BOTH));

		$this->assertEquals([], $changed, 'routes de UNREACHED dont la raison n\'est plus celle que le tour donne, à réécrire : '.implode(' | ', array_map(fn($route) => $route.' => '.ucfirst($this->unreached[$route]).'.', $changed)));

		$new = array_values(array_diff(array_keys($this->defects), self::KNOWN));
		$stale = array_values(array_diff(self::KNOWN, array_keys($this->defects)));

		$this->assertEquals([], $new, 'filtres qui ne valent pas absent vides, ou qui ne sont pas refusés sous leur nom, à corriger ou à porter dans KNOWN avec leur lot : '.implode(' ; ', array_map(fn($label) => $label.' : '.$this->defects[$label], $new)));
		$this->assertEquals([], $stale, 'défauts de KNOWN que le tour ne voit plus, à retirer de la liste : '.implode(', ', $stale));

	}

	private function tourParameter(string $route, array $get, array $parameter): void {

		$name = $parameter['name'];
		$label = $route.' '.$name;

		$absent = $get;
		unset($absent[$name]);

		$responseAbsent = $this->call($route, $absent);
		$responseEmpty = $this->call($route, [$name => ''] + $get);

		if($responseEmpty['status'] === 500) {
			$this->defects[$label.' vide'] = '500 '.json_encode($responseEmpty['body']);
		} else if(
			$responseEmpty['status'] !== $responseAbsent['status'] or
			$this->getCodes($responseEmpty) !== $this->getCodes($responseAbsent)
		) {
			$this->defects[$label.' vide'] = $responseEmpty['status'].' '.json_encode($this->getCodes($responseEmpty)).', absent '.$responseAbsent['status'].' '.json_encode($this->getCodes($responseAbsent));
		}

		if($this->getBoundKind($this->getSchema($parameter)) === 'week') {

			$responseMissing = $this->call($route, [$name => self::WEEK_MISSING] + $get);

			if(
				$responseMissing['status'] !== 400 or
				array_filter($this->getCodes($responseMissing), fn(string $code) => $this->isNamed($code, $name)) === []
			) {
				$this->defects[$label.' inexistante'] = self::WEEK_MISSING.' rend '.$responseMissing['status'].' '.json_encode($this->getCodes($responseMissing));
			}

		}

		$wrong = $this->getWrongValue($this->getSchema($parameter));

		if($wrong === NULL) {
			return;
		}

		$responseWrong = $this->call($route, [$name => $wrong] + $get);

		if($responseWrong['status'] === 500) {
			$this->defects[$label.' faux'] = $wrong.' rend 500 '.json_encode($responseWrong['body']);
		} else if(
			$responseWrong['status'] !== 400 or
			array_filter($this->getCodes($responseWrong), fn(string $code) => $this->isNamed($code, $name)) === []
		) {
			$this->defects[$label.' faux'] = $wrong.' rend '.$responseWrong['status'].' '.json_encode($this->getCodes($responseWrong));
		}

	}

	/**
	 * Les paires de bornes que la route publie, jouées dans le désordre puis égales, de la borne la plus
	 * tardive à la plus précoce de BOUNDS.
	 */
	private function tourRanges(string $route, array $get, array $parameters): void {

		$kinds = [];

		foreach($parameters as $parameter) {
			$kinds[$parameter['name']] = $this->getBoundKind($this->getSchema($parameter));
		}

		foreach($kinds as $from => $kind) {

			if($kind === NULL or str_ends_with($from, 'From') === FALSE) {
				continue;
			}

			$to = substr($from, 0, -4).'To';

			if(($kinds[$to] ?? NULL) !== $kind) {
				continue;
			}

			[$early, $late] = self::BOUNDS[$kind];
			$label = $route.' '.$from.' '.$to;

			$responseInverted = $this->call($route, [$from => $late, $to => $early] + $get);

			if(
				$responseInverted['status'] !== 400 or
				$this->getCodes($responseInverted) !== [$from.'.after.'.$to]
			) {
				$this->defects[$label.' inversée'] = $late.' > '.$early.' rend '.$responseInverted['status'].' '.json_encode($this->getCodes($responseInverted));
			}

			$responseEqual = $this->call($route, [$from => $early, $to => $early] + $get);

			if($responseEqual['status'] !== 200) {
				$this->defects[$label.' égale'] = $early.' rend '.$responseEqual['status'].' '.json_encode($this->getCodes($responseEqual));
			}

		}

	}

	/** Le genre de borne qu'un schéma publié décrit, ou NULL quand il ne décrit pas une date. */
	private function getBoundKind(array $schema): ?string {

		if(($schema['format'] ?? NULL) === 'date') {
			return 'date';
		}

		return match($schema['pattern'] ?? NULL) {
			self::PATTERN_WEEK => 'week',
			self::PATTERN_DATETIME => 'datetime',
			default => NULL
		};

	}

	/** Un refus nomme le paramètre par `<nom>.<étape>`, ou `<Module>::<nom>.<étape>` quand un module le juge. */
	private function isNamed(string $code, string $name): bool {

		$code = str_contains($code, '::') ? explode('::', $code, 2)[1] : $code;

		return str_starts_with($code, $name.'.');

	}

	private function call(string $route, array $get): array {

		$warnings = \dev\ErrorPhpLib::countErrors();

		try {
			$response = $this->callApi('GET', $route, get: $get);
		} catch(\Throwable $e) {
			$response = ['status' => 500, 'body' => get_class($e).' '.$e->getMessage()];
		}

		if(\dev\ErrorPhpLib::countErrors() > $warnings) {
			$this->defects[$route.' avertissement'] = json_encode($get).' lève un avertissement PHP';
		}

		return $response;

	}

	private function getCodes(array $response): array {

		if($response['status'] < 400 or is_array($response['body']) === FALSE) {
			return [];
		}

		return array_column($response['body'], 'code');

	}

	private function getSchema(array $parameter): array {

		$schema = $parameter['schema'] ?? [];

		return ($schema['type'] ?? NULL) === 'array' ? ($schema['items'] ?? []) : $schema;

	}

	/** Une valeur que le schéma publié refuse, ou NULL quand il accepte toute chaîne. */
	private function getWrongValue(array $schema): ?string {

		if(isset($schema['enum']) or isset($schema['pattern'])) {
			return 'zzz';
		}

		return match($schema['type'] ?? NULL) {
			'integer', 'number', 'boolean' => 'zzz',
			'string' => ($schema['format'] ?? NULL) === 'date' ? '2026-13-45' : NULL,
			default => NULL
		};

	}

	/** Les paramètres exigés, à la valeur de REQUIRED, de l'exemple publié ou de la première valeur de leur liste. */
	private function getRequired(array $parameters): array {

		$get = [];

		foreach($parameters as $parameter) {

			if(($parameter['required'] ?? FALSE) === FALSE) {
				continue;
			}

			$name = $parameter['name'];

			$get[$name] = self::REQUIRED[$name] ?? $parameter['schema']['example'] ?? $parameter['schema']['enum'][0] ?? throw new \Exception('Paramètre exigé sans valeur connue : '.$name);

		}

		return $get;

	}

	/** Le premier élément de la ressource qui porte la route, lu par sa liste, ou NULL quand elle n'en rend aucun. */
	private function getFirstId(string $route): ?int {

		$list = explode('/', $route)[0].'List';

		$response = $this->callApi('GET', $list);

		$id = $response['body']['list'][0]['id'] ?? NULL;

		if($id === NULL) {
			$this->unreached[$route] = $list.' répond '.$response['status'].' sans élément';
		}

		return $id;

	}

}
?>
