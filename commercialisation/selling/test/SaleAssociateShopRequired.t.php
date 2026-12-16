<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Le panneau « Associer une vente à une boutique » envoyé sans date (lot boutique-date). Avant, la route
 * répondait `Sale::updated` et n'écrivait rien : `SaleLib::associateShop()` sortait sur une date vide.
 * L'étape `shopDate.required` de `Sale::properties()`, posée pour le seul build d'origine `associate`,
 * refuse maintenant l'envoi sous `Sale::shopDate.required`, et la vente reste sans boutique. Une date forgée
 * est refusée aussi : sous `Sale::shopDate.check` quand elle n'est pas un nombre, par une `NotAction` de
 * `SaleLib::getShopDateForCreate()` quand l'identifiant n'existe pas.
 *
 * Décor : une vente confirmée et sans boutique sur F1, montée dans la transaction, celle que
 * `acceptAssociateShop()` admet, postée par le gérant du décor.
 *
 * Lancement : dev/test package=selling file=SaleAssociateShopRequired
 */
class SaleAssociateShopRequiredTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	protected \structure\Structure $eStructure;

	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(\structure\FixtureLib::F1)
			->get();

	}

	protected function getTransactionModel(): \ModuleModel {
		return Sale::model();
	}

	public function setUp(): void {

		parent::setUp();

		if($this->eStructure->notEmpty()) {
			$this->openStructure($this->eStructure);
		}

	}

	public function testAssociateWithoutDateIsRefused(): void {

		if($this->assertDecorPresent($this->eStructure->notEmpty(), 'la structure F1 du décor') === FALSE) {
			return;
		}

		$eUser = \user\User::model()
			->select(['id'])
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le gérant du décor F1') === FALSE) {
			return;
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($eUser);

		try {

			$eSale = $this->createSale();

			$this->assertTrue($eSale->acceptAssociateShop(), 'la vente montée est de celles que le panneau associe');

			$this->assertEquals([\FailAction::class, 'Sale::shopDate.required'], $this->callRoute('selling/sale:doAssociateShop', ['id' => $eSale['id']]), 'sans date, l\'envoi est refusé');
			$this->assertEquals([\FailAction::class, 'Sale::shopDate.required'], $this->callRoute('selling/sale:doAssociateShop', ['id' => $eSale['id'], 'shopDate' => '']), 'une date vide est refusée de même');

			// Une date qui n'est pas un nombre ne passe pas la conversion en élément
			$this->assertEquals([\FailAction::class, 'Sale::shopDate.check'], $this->callRoute('selling/sale:doAssociateShop', ['id' => $eSale['id'], 'shopDate' => 'abc']), 'une date forgée est refusée');

			// Un identifiant inconnu est refusé avant build() par `getShopDateForCreate()`, qui lève une `NotAction`
			$dateUnknown = (int)\shop\Date::model()->getValue(new \Sql('MAX(id)')) + 1000;
			[$actionUnknown] = $this->callRoute('selling/sale:doAssociateShop', ['id' => $eSale['id'], 'shopDate' => $dateUnknown]);
			$this->assertTrue(is_a($actionUnknown, \NotAction::class, TRUE), 'une date inconnue est refusée : '.$actionUnknown);

			$eSaleRead = Sale::model()
				->select(['shop', 'shopDate'])
				->whereId($eSale['id'])
				->get();

			$this->assertTrue($eSaleRead['shop']->empty() and $eSaleRead['shopDate']->empty(), 'rien n\'est écrit');

			$this->assertTrue(AlertUi::getError('Sale::shopDate.required', []) !== NULL, 'le refus a son message');
			$this->assertTrue(AlertUi::getError('Sale::shopDate.check', []) !== NULL, 'le refus d\'une date forgée a son message');

		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	private function createSale(): Sale {

		// Monté sans build() : le formulaire du client vérifierait l'adresse et le pays, que ce test ne lit pas
		$eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRIVATE,
			'destination' => Customer::INDIVIDUAL,
			'firstName' => 'Association',
			'lastName' => 'Zzboutique'.uniqid(),
			'invoiceCountry' => $this->eStructure['legalCountry'],
			'deliveryCountry' => $this->eStructure['legalCountry'],
			'user' => new \user\User()
		]);

		CustomerLib::create($eCustomer);

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'profile' => Sale::SALE
		]);

		$fw = new \FailWatch();

		$eSale->build(SaleLib::getPropertiesCreate()($eSale), [
			'customer' => $eCustomer['id'],
			'deliveredAt' => \Clock::date(),
			'preparationStatus' => Sale::CONFIRMED
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('vente refusée : '.json_encode($fw->get())));

		SaleLib::create($eSale);

		return $eSale;

	}

	/**
	 * Une route postée comme `HttpRoute` la résout, forme de `ConfigurationTest::callRoute()`. Rend la classe de
	 * l'action levée, et le message de succès ou le premier refus.
	 *
	 * @return array{0: class-string, 1: ?string}
	 */
	private function callRoute(string $path, array $input): array {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			return ['aucune action', NULL];
		} catch(\ReloadAction $action) {
			return [\ReloadAction::class, new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action)];
		} catch(\FailAction $action) {

			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);

			return [\FailAction::class, is_string($fail) ? $fail : $fail->format()[0][0]];

		} catch(\Action $action) {
			return [get_class($action), NULL];
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

}
