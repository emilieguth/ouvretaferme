<?php
namespace main;

/**
 * Une route d'écriture de l'API juge le droit que sa page demande, sans quoi un jeton fait ce que la page refuse à
 * la personne qui l'a autorisé.
 *
 * `ModuleApi` juge à chaque route d'écriture le `can*` de son geste sur l'élément (`ModuleApi::validateGesture()`),
 * rangé par la route dans `routeInfo['validate']`. La sentinelle lit cette liste sur chaque route POST, PUT, PATCH et
 * DELETE des `<package>/api/*.a.php` suivis :
 * - une liste vide, celle aussi de toute route d'une ressource qui n'est pas un `ModuleApi`, se déclare dans
 *   `AUTHORIZED`, avec le droit de la page, ou dans `CLOSURE` quand le code de la route juge lui-même le droit, parce
 *   qu'il lit ce que la route construit, avec le test qui le tient ;
 * - une liste qui remplace le défaut du geste au lieu de le compléter par `addValidate` se déclare dans `REPLACED`,
 *   avec la raison ;
 * - chaque `can*` nommé est jugé par le module de la ressource, et non par le défaut d'`Element`, où `canCreate()`,
 *   `canUpdate()` et `canDelete()` retombent sur `canWrite()`, et `canWrite()` sur `canRead()` : un module sans
 *   `canWrite()` à lui ouvrirait l'écriture à qui lit ;
 * - un `load()` que la ressource redéfinit appelle `parent::load()`, où `ModuleApi` lit l'élément d'une route à
 *   identifiant et y juge le geste : sans lui, la route écrirait sur un élément que personne n'a lu ni jugé. La
 *   sentinelle lit l'appel dans le corps de la méthode, pas qu'il tourne pour chaque méthode HTTP.
 *
 * Ce qu'elle ne voit pas, et qui reste à la passe `/security` et aux tests `*RoleGuardApi` : un droit jugé qui n'est
 * pas celui de la page, la garde d'une route de `CLOSURE` retirée de son code, et un `load()` de route sans identifiant
 * qui écrit avant que le geste soit jugé.
 *
 * Lancement : dev/test package=main file=ApiRouteGuardSentinel
 */
class ApiRouteGuardSentinelTest extends \dev\SentinelTest {

	const METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

	/**
	 * Les routes dont la page ne demande pas plus que le rôle que `ApiData::authorized()` relit, avec le droit de
	 * la page.
	 */
	const AUTHORIZED = [
		'commercialisation/selling/api/MarketSaleUnsealed_0_1beta.a.php:POST marketSaleUnsealed' => 'geste de la seule caisse, sans action de page équivalente (déduit), sous la vente',
		'commercialisation/selling/api/MarketSaleUnsealed_0_1beta.a.php:POST marketSaleUnsealed/{id}/manual' => 'geste de la seule caisse, sans action de page équivalente (déduit), sous la vente',
		'framework/api/api/WebhookDelivery_0_1beta.a.php:PATCH webhookDelivery/{id}/resend' => 'un abonnement n\'appartient qu\'à une clé personnelle (Webhook_0_1betaApi::validateToken()), que authorized() ne sert qu\'à un administrateur, comme la page des clés',
		'framework/api/api/Webhook_0_1beta.a.php:DELETE webhook/{id}' => 'un abonnement n\'appartient qu\'à une clé personnelle (Webhook_0_1betaApi::validateToken()), que authorized() ne sert qu\'à un administrateur, comme la page des clés',
		'framework/api/api/Webhook_0_1beta.a.php:PATCH webhook/{id}/enable' => 'un abonnement n\'appartient qu\'à une clé personnelle (Webhook_0_1betaApi::validateToken()), que authorized() ne sert qu\'à un administrateur, comme la page des clés',
		'framework/api/api/Webhook_0_1beta.a.php:PATCH webhook/{id}/pause' => 'un abonnement n\'appartient qu\'à une clé personnelle (Webhook_0_1betaApi::validateToken()), que authorized() ne sert qu\'à un administrateur, comme la page des clés',
		'framework/api/api/Webhook_0_1beta.a.php:PATCH webhook/{id}/resume' => 'un abonnement n\'appartient qu\'à une clé personnelle (Webhook_0_1betaApi::validateToken()), que authorized() ne sert qu\'à un administrateur, comme la page des clés',
		'framework/api/api/Webhook_0_1beta.a.php:PATCH webhook/{id}/rotate' => 'un abonnement n\'appartient qu\'à une clé personnelle (Webhook_0_1betaApi::validateToken()), que authorized() ne sert qu\'à un administrateur, comme la page des clés',
		'framework/api/api/Webhook_0_1beta.a.php:PATCH webhook/{id}/test' => 'un abonnement n\'appartient qu\'à une clé personnelle (Webhook_0_1betaApi::validateToken()), que authorized() ne sert qu\'à un administrateur, comme la page des clés',
		'framework/api/api/Webhook_0_1beta.a.php:PATCH webhook/{id}/verify' => 'un abonnement n\'appartient qu\'à une clé personnelle (Webhook_0_1betaApi::validateToken()), que authorized() ne sert qu\'à un administrateur, comme la page des clés',
		'framework/api/api/Webhook_0_1beta.a.php:POST webhook' => 'un abonnement n\'appartient qu\'à une clé personnelle (Webhook_0_1betaApi::validateToken()), que authorized() ne sert qu\'à un administrateur, comme la page des clés',
	];

	/** Les routes dont la liste remplace le défaut du geste, avec la raison. */
	const REPLACED = [
		'accounting/proof/api/Proof_0_1beta.a.php:POST proof' => 'le dépôt est ouvert à toute l\'équipe, Proof::canCreate() (proof.p.php, doCreate, et « Mes justificatifs »), là où canWrite(), défaut de requestPost(), réserve à qui tient la comptabilité',
		'accounting/proof/api/Proof_0_1beta.a.php:POST proof/{id}/file' => 'l\'écran juge l\'ajout d\'une page sur la page neuve, File::canCreate(), qui ouvre à qui voit la comptabilité (proof.p.php, doCreateFile), là où Proof::canWrite(), défaut de requestPost(), réserve à qui la tient',
		'base/hr/api/Absence_0_1beta.a.php:POST absence' => 'l\'API crée une absence validée, geste de validation que l\'écran réserve à qui gère, Absence::canValidate() (absence.p.php) ; canCreate() ouvre aussi la demande d\'une personne au planning pour elle-même, qui reste à l\'écran',
		'base/product/api/Product_0_1beta.a.php:PATCH product/{id}/disableStock' => 'le suivi de stock se tient par qui vend, Product::canStock() (stock.p.php), là où canWrite() réserve le produit à qui gère',
		'base/product/api/Product_0_1beta.a.php:PATCH product/{id}/enableStock' => 'le suivi de stock se tient par qui vend, Product::canStock() (stock.p.php), là où canWrite() réserve le produit à qui gère',
		'base/product/api/Product_0_1beta.a.php:PATCH product/{id}/stock' => 'le stock se tient par qui vend, Product::canStock() (stock.p.php), là où canWrite() réserve le produit à qui gère',
		'production/plant/api/Plant_0_1beta.a.php:DELETE plant/{id}/vignette' => 'la vignette modifie l\'espèce, Plant::canUpdate(), qui vaut la gestion ; Plant::canWrite() n\'est pas écrit par le module, que l\'écran ouvre à toute l\'équipe (plant.p.php)',
		'production/plant/api/Plant_0_1beta.a.php:PUT plant/{id}/vignette' => 'la vignette modifie l\'espèce, Plant::canUpdate(), qui vaut la gestion ; Plant::canWrite() n\'est pas écrit par le module, que l\'écran ouvre à toute l\'équipe (plant.p.php)',
		'production/series/api/Comment_0_1beta.a.php:PUT seriesComment/{id}' => 'Comment::canUpdate() vaut canWrite() et l\'auteur ; l\'auteur se refuse dans load() en accept_update, pour une clé personnelle aussi, que validateElement() admet sans juger de droit',
		'production/series/api/Series_0_1beta.a.php:PATCH series/{id}/addBeds' => 'la page ouvre l\'assolement au planning entier, Series::canPlan() (series.p.php, doUpdate), là où canWrite() réserve à qui gère',
		'production/series/api/Series_0_1beta.a.php:PATCH series/{id}/clearBeds' => 'la page ouvre l\'assolement au planning entier, Series::canPlan() (series.p.php, doUpdate), là où canWrite() réserve à qui gère',
		'production/series/api/Series_0_1beta.a.php:PATCH series/{id}/removeBeds' => 'la page ouvre l\'assolement au planning entier, Series::canPlan() (series.p.php, doUpdate), là où canWrite() réserve à qui gère',
		'production/series/api/Series_0_1beta.a.php:POST series' => 'création posée par requestPost(), dont le défaut est canWrite() : la page la juge par Series::canCreate(), le planning entier',
		'production/series/api/Series_0_1beta.a.php:PUT series/{id}' => 'la page modifie une série au planning entier, Series::canPlan() (series.p.php, doUpdate), là où canUpdate() retombe sur canWrite(), qui réserve à qui gère',
	];

	/**
	 * Les routes à liste vide dont le code juge lui-même le droit : il lit ce que la route construit, et ne se juge donc
	 * qu'après. La sentinelle ne lit pas ce code. Une entrée dit donc sa raison et nomme le test qui rougit quand la garde
	 * part, et elle n'entre ici qu'une fois cette mutation jouée : la garde retirée, le test nommé est rouge.
	 */
	const CLOSURE = [
		'base/hr/api/WorkingTime_0_1beta.a.php:POST workingTime' => 'WorkingTime::canCreate(), qui gère ou sa propre journée au planning limité, lit la personne que build() construit depuis le corps : la closure de création le juge par validateElement() après build() ; tenue par hr RoleGuardApi',
	];

	/** La méthode d'`Element` sur laquelle retombe chacun de ses droits d'écriture (`framework/core/Data.php`). */
	const ELEMENT_FALLBACKS = ['canCreate' => 'canWrite', 'canUpdate' => 'canWrite', 'canDelete' => 'canWrite', 'canWrite' => 'canRead'];

	/** Les droits d'écriture qu'une route laisse au défaut d'`Element`, un par ligne de route. */
	private array $inherited = [];

	/** Les routes qui portent un droit sans avoir été posées par une méthode de `ModuleApi` qui en donne le défaut. */
	private array $undefaulted = [];

	/** Les ressources qui redéfinissent `load()` sans appeler `parent::load()`. */
	private array $unloaded = [];

	public function init(): void {

		$files = \dev\SentinelLib::getFiles('.a.php');

		\ApiRoute::getDeclaredRoutes(\api\ApiSetting::getVersionLatest());

		foreach(new \ReflectionProperty(\Api::class, 'routes')->getValue() as $method => $routesByMethod) {

			foreach($routesByMethod as $route => $routeInfo) {

				$class = new \ReflectionClass($routeInfo['class']);
				$file = $this->getRelative($class->getFileName());

				if(array_key_exists($file, $files) === FALSE) {
					continue;
				}

				if($class->isSubclassOf(\ModuleApi::class)) {
					$this->readLoad($class, $file);
				}

				if(in_array($method, self::METHODS, TRUE)) {
					$this->readGesture($class, $file, $method.' '.$route, $routeInfo);
				}

			}

		}

	}

	/**
	 * Le droit qu'une route range dans `routeInfo['validate']` : vide, il se déclare dans `AUTHORIZED`, ou dans `CLOSURE`
	 * quand le code de la route le juge ; s'il remplace le défaut de la méthode qui a posé la route, dans `REPLACED` ;
	 * chaque `can*` nommé doit être jugé par le module.
	 */
	private function readGesture(\ReflectionClass $class, string $file, string $key, array $routeInfo): void {

		$line = $this->getRouteLine($class, $file, substr($key, strpos($key, ' ') + 1));
		$validate = $routeInfo['validate'];

		if($validate === []) {
			$this->addFoundKey(array_key_exists($file.':'.$key, self::CLOSURE) ? 'closure' : 'authorized', $file, $key, $line);
			return;
		}

		$parameters = method_exists(\ModuleApi::class, $routeInfo['declaredBy']) ?
			array_values(array_filter(new \ReflectionMethod(\ModuleApi::class, $routeInfo['declaredBy'])->getParameters(), fn(\ReflectionParameter $parameter) => $parameter->getName() === 'validate')) :
			[];

		if($parameters === []) {
			$this->undefaulted[] = $file.':'.$line.' ('.$key.', posée par '.$routeInfo['declaredBy'].'())';
			return;
		}

		$default = $parameters[0]->getDefaultValue();

		if(array_slice($validate, 0, count($default)) !== $default) {
			$this->addFoundKey('replaced', $file, $key, $line);
		}

		// Le module de la ressource est celui de l'élément que `getNewElement()` rend, que chaque ressource type
		$module = $class->getMethod('getNewElement')->getReturnType()->getName();

		foreach($validate as $right) {

			if(
				is_string($right) === FALSE or
				str_starts_with($right, 'can') === FALSE
			) {
				continue;
			}

			$inherited = self::getRightInherited($module, $right);

			if($inherited !== NULL) {
				$this->inherited[] = $file.':'.$line.' ('.$key.', '.$right.' : '.$inherited.')';
			}

		}

	}

	/** Le `load()` qu'une ressource redéfinit appelle `parent::load()`. */
	private function readLoad(\ReflectionClass $class, string $file): void {

		$load = $class->getMethod('load');

		if(
			$load->getDeclaringClass()->getName() !== $class->getName() or
			in_array($file.':'.$load->getStartLine(), $this->unloaded, TRUE)
		) {
			return;
		}

		$tokens = array_values(array_filter(
			\dev\SentinelLib::getTokens(file_get_contents($load->getFileName())),
			fn(array $token) => ($token[2] >= $load->getStartLine() and $token[2] <= $load->getEndLine())
		));

		if(self::callsParentLoad($tokens) === FALSE) {
			$this->unloaded[] = $file.':'.$load->getStartLine();
		}

	}

	/** Les jetons appellent-ils `parent::load(`, hors commentaires ? */
	public static function callsParentLoad(array $tokens): bool {

		$tokens = array_values(array_filter($tokens, fn(array $token) => in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], TRUE) === FALSE));

		foreach($tokens as $index => $token) {

			if(
				$token[1] === 'parent' and
				($tokens[$index + 1][0] ?? NULL) === T_DOUBLE_COLON and
				strtolower($tokens[$index + 2][1] ?? '') === 'load' and
				($tokens[$index + 3][1] ?? NULL) === '('
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * La méthode d'`Element` qui juge `$right` pour `$module`, en suivant les retombées de ses droits d'écriture, ou
	 * NULL quand le module le juge lui-même. Un droit qui n'existe pas sur le module se rend tel quel.
	 */
	public static function getRightInherited(string $module, string $right): ?string {

		if(
			class_exists($module) === FALSE or
			method_exists($module, $right) === FALSE
		) {
			return $module.'::'.$right.'() n\'existe pas';
		}

		while(new \ReflectionMethod($module, $right)->getDeclaringClass()->getName() === \Element::class) {

			if(
				$right === 'canWrite' or
				array_key_exists($right, self::ELEMENT_FALLBACKS) === FALSE
			) {
				return 'Element::'.$right.'()';
			}

			$right = self::ELEMENT_FALLBACKS[$right];

		}

		return NULL;

	}

	/** Chaque route qui ne suit pas le défaut de son geste est déclarée, et chaque déclaration en désigne une. */
	public function testGestures(): void {

		$this->assertDeclared('authorized', self::AUTHORIZED, 'route d\'écriture de l\'API qui ne juge aucun droit : retirer validate: [] pour que ModuleApi juge le can* du geste, ou nommer par validate: celui de la page. Si la page ne demande pas plus que le rôle que ApiData::authorized() relit, déclarer la route dans AUTHORIZED avec le droit de la page ; si son code juge le droit après build(), dans CLOSURE avec le test qui rougit quand la garde part, mutation jouée');
		$this->assertDeclared('closure', self::CLOSURE, 'route déclarée dans CLOSURE qui n\'est plus en validate: [], ou qui n\'existe plus : retirer sa déclaration');
		$this->assertDeclared('replaced', self::REPLACED, 'route dont validate: remplace le défaut du geste : ajouter un droit par addValidate:, ou déclarer la route dans REPLACED avec la raison qui écarte le défaut');
		$this->assertEquals([], $this->inherited, 'droit d\'écriture que le module ne juge pas lui-même et qui retombe sur Element, dont canWrite() vaut canRead() : écrire le can* dans le module, ou nommer par validate: un droit qu\'il porte : '.implode(' · ', $this->inherited));

		$this->assertEquals([], $this->undefaulted, 'route qui porte un droit sans le défaut d\'un geste, posée hors de create(), update(), delete() et des request*() de ModuleApi : la poser par l\'une de ces méthodes : '.implode(' · ', $this->undefaulted));

		$both = array_keys(array_intersect_key(self::AUTHORIZED, self::REPLACED));
		$this->assertEquals([], $both, 'route déclarée à la fois dans AUTHORIZED et REPLACED, n\'en garder qu\'une : '.implode(' · ', $both));

		$this->assertEquals([], $this->unloaded, 'load() d\'une ressource sans appel à parent::load(), où ModuleApi lit l\'élément d\'une route à identifiant et juge le geste : appeler parent::load($data, $routeInfo) en tête : '.implode(' · ', $this->unloaded));

	}

	/** Le lecteur de `parent::load()`, sur un code en ligne : un commentaire ni un autre appel ne comptent. */
	public function testParentLoad(): void {

		$this->assertEquals(TRUE, self::callsParentLoad(\dev\SentinelLib::getTokens('<?php parent::load($data, $routeInfo); $data->e[\'x\'] = 1;')), 'appel en tête');
		$this->assertEquals(FALSE, self::callsParentLoad(\dev\SentinelLib::getTokens('<?php // parent::load($data, $routeInfo);
			$data->e = $this->getNewElement($data);')), 'appel en commentaire');
		$this->assertEquals(FALSE, self::callsParentLoad(\dev\SentinelLib::getTokens('<?php \Api::load($data, $routeInfo); parent::getById($data);')), 'autre appel');

	}

	/**
	 * Le contrôle des droits hérités, sur deux modules factices : sans `canWrite()` à lui, chaque droit d'écriture
	 * retombe sur `canRead()` ; avec, `canUpdate()` hérité retombe sur le sien.
	 */
	public function testRightInherited(): void {

		$this->assertEquals('Element::canWrite()', self::getRightInherited(ApiRouteGuardSentinelReadOnly::class, 'canUpdate'), 'canUpdate() sans canWrite() à lui');
		$this->assertEquals('Element::canWrite()', self::getRightInherited(ApiRouteGuardSentinelReadOnly::class, 'canWrite'), 'canWrite() hérité');
		$this->assertEquals(NULL, self::getRightInherited(ApiRouteGuardSentinelReadOnly::class, 'canPlan'), 'droit du module');
		$this->assertEquals(NULL, self::getRightInherited(ApiRouteGuardSentinelWritable::class, 'canUpdate'), 'canUpdate() retombe sur le canWrite() du module');
		$this->assertEquals(NULL, self::getRightInherited(ApiRouteGuardSentinelWritable::class, 'canWrite'), 'canWrite() du module');
		$this->assertEquals(ApiRouteGuardSentinelWritable::class.'::canFly() n\'existe pas', self::getRightInherited(ApiRouteGuardSentinelWritable::class, 'canFly'), 'droit absent');

	}

	private function getRelative(string $path): string {
		return substr($path, strlen(\dev\SentinelLib::getRoot()) + 1);
	}

	/** La ligne qui nomme la route dans son fichier, ou celle du constructeur pour une route dont le nom se compose. */
	private function getRouteLine(\ReflectionClass $class, string $file, string $route): int {

		foreach(file(\dev\SentinelLib::getRoot().'/'.$file) as $index => $line) {

			if(str_contains($line, '\''.$route.'\'')) {
				return $index + 1;
			}

		}

		return $class->getConstructor()?->getStartLine() ?? 1;

	}

}

/** Un module factice qui ne juge que la lecture et un droit à lui (`testRightInherited()`). */
abstract class ApiRouteGuardSentinelReadOnly extends \Element {

	public function canRead(): bool {
		return TRUE;
	}

	public function canPlan(): bool {
		return FALSE;
	}

}

/** Le même, qui juge aussi l'écriture. */
abstract class ApiRouteGuardSentinelWritable extends ApiRouteGuardSentinelReadOnly {

	public function canWrite(): bool {
		return FALSE;
	}

}
?>
