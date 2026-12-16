<?php
namespace quotation;

require_once __DIR__.'/QuotationBaseFixture.php';

/**
 * Le décor des tests qui jouent les routes de la page publique d'un réseau, `/reseau/{fqn}/releves-de-prix`.
 *
 * Le réseau est G3 de `structure\FixtureLib`. Ses relevés et une collecte ouverte se posent dans
 * la transaction de chaque méthode, annulée en `tearDown()` : la page publique ne rend ni grille ni
 * étape hors d'une collecte ouverte, donc chaque méthode part de son lien.
 *
 * Les six filières de Ouvretaferme se posent dans la même transaction quand la base ne les porte pas
 * (`QuotationBaseFixture`) : la grille d'une collecte et le catalogue du réseau se rangent par filière.
 *
 * Classe abstraite, que l'exécuteur saute.
 */
abstract class ResponseRouteTest extends \dev\TransactionTest {

	use QuotationBaseFixture;

	/** La collecte ouverte dont chaque méthode emprunte le lien. */
	protected Collect $eCollect;

	/** La vue demandée par la dernière `ViewAction` de `callRoute()`, `NULL` pour celle de la page. */
	protected ?string $viewPath = NULL;

	protected function getTransactionModel(): \ModuleModel {
		return \structure\Feature::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->seedSectorsBase();

		$this->forgetMemoization();

		$eFeature = \structure\FeatureLib::readByStructure($this->getNetwork());
		$eFeature['hasQuotation'] = TRUE;

		\structure\FeatureLib::update($eFeature, ['hasQuotation']);

		$this->eCollect = new Collect([
			'community' => $this->getNetwork(),
			'name' => 'zzTest agribiovar',
			'endsAt' => date('Y-m-d', \Clock::shift('+10 days')),
		]);

		CollectLib::create($this->eCollect);

		$this->forgetMemoization();

	}

	public function tearDown(): void {

		parent::tearDown();

		$this->forgetMemoization();

	}

	/**
	 * Le membre en ligne, les productions et les fonctionnalités sont mémoïsés par processus : sans
	 * cette purge, une écriture de la transaction resterait invisible, ou survivrait à son annulation.
	 */
	protected function forgetMemoization(): void {

		foreach([\structure\Structure::class, \structure\ConfigurationLib::class, \structure\FeatureLib::class, \structure\MemberLib::class] as $class) {

			foreach(new \ReflectionClass($class)->getProperties(\ReflectionProperty::IS_STATIC) as $property) {

				if($property->getDeclaringClass()->getName() === $class and $property->hasDefaultValue()) {
					$property->setValue(NULL, $property->getDefaultValue());
				}

			}

		}

		ReferenceLib::forgetCommunities();

	}

	protected function getNetwork(): \structure\Structure {
		return \structure\StructureLib::getById(\structure\FixtureLib::G3);
	}

	/**
	 * L'adresse de la collecte ouverte, ou celle d'une action, qui reçoit la collecte par son
	 * formulaire (`getCollectPost()`).
	 */
	protected function getPath(string $suffix = ''): string {

		$path = 'reseau/'.\structure\CommunityLib::getByStructure($this->getNetwork())['fqn'].'/releves-de-prix';

		return ($suffix === '') ? $path.'/'.$this->eCollect['hash'] : $path.$suffix;

	}

	protected function getCollectPost(): array {
		return ['collect' => $this->eCollect['hash']];
	}

	protected function getUser(string $email): \user\User {
		return \user\UserLib::getByEmail($email);
	}

	/**
	 * Une route jouée comme `HttpRoute` la résout, forme de `structure\CommunityAddressTest::callRoute()`.
	 * Rend la classe de l'action levée, avec les données de la vue pour une `ViewAction` et l'adresse
	 * pour une redirection, temporaire ou permanente.
	 *
	 * @return array{0: string, 1: mixed}
	 */
	protected function callRoute(string $method, string $path, \user\User $eUser, array $get = [], array $post = []): array {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($eUser);

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$get, $post, $get + $post];

		$data = new \stdClass();
		$data->eUserOnline = $eUser;

		// Une action de page (`structure/invite:doJoin`) n'a pas de route : `getPages()` la résout.
		$pages = str_starts_with($path, 'reseau/')
			? \Route::getCompatiblePages($path)
			: new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path);

		try {
			\Page::execute($pages, $data);
			return ['aucune action', NULL];
		} catch(\ViewAction $action) {
			$this->viewPath = new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action);
			return [\ViewAction::class, new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)];
		} catch(\RedirectAction|\PermanentRedirectAction $action) {
			return [get_class($action), new \ReflectionProperty($action, 'url')->getValue($action)];
		} catch(\FailAction $action) {

			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);

			return [\FailAction::class, is_string($fail) ? $fail : $fail->format()[0][0]];

		} catch(\Action $action) {
			return [get_class($action), NULL];
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline(new \user\User());
			$this->forgetMemoization();
		}

	}

}
?>
