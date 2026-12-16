<?php
namespace mail;

/**
 * La personnalisation des e-mails après l'ouverture de `mailCustomize.type` aux packages (lot D5 du
 * chantier AMAP) : ce qui ne doit pas bouger pour la vente et la boutique, et le registre.
 *
 * Ce qui s'y prouve :
 *
 * 1. pour chacun des 11 types de la vente et de la boutique, par les vraies routes : le panneau
 *    enregistre le contenu sans titre (`subject` reste NULL), la lecture de la vente le retrouve, un
 *    second enregistrement remplace au lieu de doubler, et « Réinitialiser » le retire ;
 * 2. l'étape `supported` laisse passer un titre absent et refuse un titre posté sur ces 11 types ;
 * 3. les trois chemins qui bougent sous la vente sans passer par un rendu : un type inconnu ou vide
 *    refusé par le panneau, `acceptWrite()` sur la suppression d'une personnalisation de facture, et
 *    le chargement du registre, qui ne lève pas sur le panneau d'une facture ;
 * 4. `CustomizeTypeLib::check()` refuse une clé en double, une clé de la vente, une clé mal formée,
 *    une déclaration incomplète et une variable préfixe d'une autre ;
 * 5. un e-mail déclaré n'est accepté que pour la structure que sa déclaration accepte, et par
 *    boutique si et seulement si sa déclaration le dit (`shop`) ;
 * 6. chaque panneau porte l'aperçu et les variables en boutons, et l'aperçu n'enregistre rien.
 *
 * Les écritures vivent dans une transaction annulée, sur F1 du décor, administrée par l'auteur du
 * décor ; la boutique dont les confirmations de commande se personnalisent est posée par le test.
 *
 * Lancement : dev/test package=mail file=Customize
 */
class CustomizeTest extends \Test {

	const STRUCTURE = \structure\FixtureLib::F1;

	protected \structure\Structure $eStructure;

	private \shop\Shop $eShop;

	private \user\User $eUserInitial;

	public function init(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		$this->eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		if($this->eStructure->empty()) {
			throw new \Exception('Structure du décor #'.self::STRUCTURE.' introuvable : jouer structure/configure/fixtureAi');
		}

		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get());

	}

	public function finalize(): void {
		\user\ConnectionLib::setOnline($this->eUserInitial);
	}

	/**
	 * La boutique vit dans la base commune, comme les personnalisations : la même transaction l'annule.
	 */
	public function setUp(): void {

		Customize::model()->beginTransaction();

		$this->eShop = new \shop\Shop([
			'name' => 'Boutique des e-mails '.uniqid(),
			'fqn' => 'test-customize-'.uniqid(),
			'structure' => $this->eStructure,
			'type' => \shop\Shop::PRIVATE,
			'shared' => FALSE,
			'hasPoint' => FALSE,
			'customDisplay' => \shop\Shop::LINE,
			'productInput' => \shop\Shop::PLUS_MINUS
		]);

		// Sans build() : il juge la saisie du gérant (nom, adresse, présentation), alors que le test n'éprouve que la portée boutique des e-mails
		\shop\ShopLib::create($this->eShop);

	}

	public function tearDown(): void {
		Customize::model()->rollBack();
	}

	public function testSellingTypesRoundTrip(): void {

		foreach(Customize::TYPES_SELLING as $type) {

			$input = $this->getInput($type);

			$eCustomizeExisting = $this->getExisting($type);

			if($eCustomizeExisting->notEmpty()) {
				CustomizeLib::delete($eCustomizeExisting);
			}

			$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('mail/customize:doCreate', $input + [
				'template' => 'Premier contenu '.$type
			]), $type.' : le panneau de la vente enregistre sans titre');

			$this->assertEquals(NULL, $this->getExisting($type)['subject'], $type.' : subject reste NULL');
			$this->assertEquals('Premier contenu '.$type, $this->getTemplate($type), $type.' : la lecture de la vente retrouve le contenu');

			$this->executePage('mail/customize:doCreate', $input + [
				'template' => 'Second contenu '.$type
			]);

			$this->assertEquals(1, Customize::model()->whereStructure($this->eStructure)->whereType($type)->whereShop($this->getShop($type))->count(), $type.' : un second enregistrement remplace');
			$this->assertEquals('Second contenu '.$type, $this->getTemplate($type));

			$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('mail/customize:doDelete', ['id' => $this->getExisting($type)['id']]), $type.' : « Réinitialiser » passe acceptWrite()');
			$this->assertEquals(NULL, $this->getTemplate($type), $type.' : et retire la personnalisation');

		}

	}

	public function testSubjectRefusedOnSellingTypes(): void {

		foreach(Customize::TYPES_SELLING as $type) {

			$this->assertEquals([\FailAction::class, 'Customize::subject.supported'], $this->executePage('mail/customize:doCreate', $this->getInput($type) + [
				'subject' => 'Un titre',
				'template' => 'Contenu'
			]), $type.' : un titre posté est refusé');

			$this->assertDiffer('Contenu', $this->getTemplate($type), $type.' : et rien n\'est écrit');

			$eCustomize = new Customize(['structure' => $this->eStructure, 'type' => $type, 'shop' => $this->getShop($type)]);

			$fw = new \FailWatch();
			$eCustomize->build(['subject', 'template'], ['template' => 'Contenu']);
			$this->assertTrue($fw->ok(), $type.' : un titre absent passe l\'étape');
			$this->assertEquals(NULL, $eCustomize['subject'], $type.' : et vaut NULL');

		}

	}

	public function testUnknownTypeRefused(): void {

		foreach(['zz-inconnu', '', 'sale-invoice', 'SALE-INVOICE-PRO'] as $type) {

			$this->assertEquals([\NotExpectedAction::class, 'Invalid type'], $this->executePage('mail/customize:create', [
				'structure' => $this->eStructure['id'],
				'type' => $type
			], 'GET'), 'type « '.$type.' » refusé par le panneau');

		}

	}

	public function testSellingPanelLoadsTheRegistry(): void {

		$types = CustomizeTypeLib::getTypes();

		$this->assertTrue(in_array(\amap\Membership::CUSTOMIZE_RENEW, $types), 'le registre est chargé par les observateurs des packages');

		foreach([Customize::SALE_INVOICE_PRO, Customize::SALE_ORDER_FORM_PRIVATE] as $type) {

			$this->assertEquals([\ViewAction::class, NULL], $this->executePage('mail/customize:create', [
				'structure' => $this->eStructure['id'],
				'type' => $type
			], 'GET'), $type.' : le panneau de la vente s\'ouvre, registre chargé');

		}

	}

	public function testInvoiceDeleteThroughAcceptWrite(): void {

		CustomizeLib::create(new Customize([
			'structure' => $this->eStructure,
			'type' => Customize::SALE_INVOICE_PRIVATE,
			'shop' => new \shop\Shop(),
			'subject' => NULL,
			'template' => 'Facture personnalisée'
		]));

		$eCustomize = CustomizeLib::getByType($this->eStructure, Customize::SALE_INVOICE_PRIVATE);

		$this->assertTrue($eCustomize->acceptWrite(), 'une personnalisation de facture accepte l\'écriture');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('mail/customize:doDelete', ['id' => $eCustomize['id']]));
		$this->assertTrue(CustomizeLib::getByType($this->eStructure, Customize::SALE_INVOICE_PRIVATE)->empty(), 'et se supprime');

	}

	public function testDeclaredTypeOnlyForAcceptedStructure(): void {

		$eCustomize = new Customize([
			'structure' => $this->eStructure,
			'type' => \amap\Membership::CUSTOMIZE_RENEW,
			'shop' => new \shop\Shop()
		]);

		$this->assertFalse($eCustomize->acceptWrite(), 'la relance d\'adhésion est refusée à une structure qui n\'est pas une AMAP');

		$this->assertEquals([\NotExpectedAction::class, 'acceptCreate'], $this->executePage('mail/customize:create', [
			'structure' => $this->eStructure['id'],
			'type' => \amap\Membership::CUSTOMIZE_RENEW
		], 'GET'), 'et le panneau ne s\'ouvre pas');

	}

	public function testDeclaredTypeRefusesShop(): void {

		$this->assertEquals([\NotExpectedAction::class, 'Shop is only for selling types and declared types by shop'], $this->executePage('mail/customize:create', [
			'structure' => $this->eStructure['id'],
			'type' => \amap\Membership::CUSTOMIZE_RENEW,
			'shop' => $this->eShop['id']
		], 'GET'), 'un e-mail déclaré sans portée boutique ne se personnalise pas par boutique');

	}

	public function testDeclaredTypeByShop(): void {

		$this->assertEquals([\NotExpectedAction::class, 'Shop is only for selling types and declared types by shop'], $this->executePage('mail/customize:create', [
			'structure' => $this->eStructure['id'],
			'type' => \shop\Shop::CUSTOMIZE_OPEN
		], 'GET'), 'un e-mail déclaré par boutique ne se personnalise pas sans elle');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('mail/customize:create', [
			'structure' => $this->eStructure['id'],
			'type' => \shop\Shop::CUSTOMIZE_OPEN,
			'shop' => $this->eShop['id']
		], 'GET'), 'et le panneau s\'ouvre sur sa boutique');

		$input = [
			'structure' => $this->eStructure['id'],
			'type' => \shop\Shop::CUSTOMIZE_OPEN,
			'shop' => $this->eShop['id']
		];

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('mail/customize:doCreate', $input + [
			'subject' => 'Un titre',
			'template' => 'Un contenu'
		]), 'le titre et le contenu s\'enregistrent');

		$eCustomize = CustomizeLib::getExisting(new Customize([
			'structure' => $this->eStructure,
			'type' => \shop\Shop::CUSTOMIZE_OPEN,
			'shop' => $this->eShop
		]));

		$this->assertEquals(['Un titre', 'Un contenu'], [$eCustomize['subject'], $eCustomize['template']], 'sur la boutique');

	}

	public function testCheck(): void {

		$declaration = [
			'variables' => ['customer', 'structure'],
			'blocks' => ['membership'],
			'accept' => fn() => TRUE,
			'example' => fn() => new \AnonymousElement(),
			'ui' => 'x'
		];

		$refused = function(array $types): ?string {

			try {
				CustomizeTypeLib::check($types);
				return NULL;
			} catch(\Exception $e) {
				return $e->getMessage();
			}

		};

		$this->assertEquals(NULL, $refused(['zz-type' => $declaration]), 'une déclaration juste passe');
		$this->assertTrue(str_contains((string)$refused([Customize::SALE_INVOICE_PRO => $declaration]), 'selling'), 'une clé de la vente est refusée');
		$this->assertTrue(str_contains((string)$refused(['ZZ Type' => $declaration]), 'must match'), 'une clé mal formée est refusée');
		$this->assertTrue(str_contains((string)$refused([str_repeat('a', 41) => $declaration]), 'must match'), 'une clé de 41 caractères est refusée');
		$this->assertTrue(str_contains((string)$refused(['zz-type' => array_diff_key($declaration, ['ui' => TRUE])]), 'misses \'ui\''), 'une déclaration incomplète est refusée');
		$this->assertTrue(str_contains((string)$refused(['zz-type' => ['variables' => ['customer', 'customerName']] + $declaration]), '@customer is a prefix of @customerName'), 'une variable préfixe d\'une autre est refusée');
		$this->assertTrue(str_contains((string)$refused(['zz-type' => ['variables' => ['Member']] + $declaration]), '@Member is a prefix of @membership'), 'le préfixe se compare sans la casse, comme str_ireplace()');
		$this->assertTrue(str_contains((string)$refused(['zz-type' => ['variables' => ['membership']] + $declaration]), 'declares a name twice'), 'un nom déclaré deux fois est refusé');

	}

	/**
	 * Chaque panneau, de la vente comme des e-mails déclarés, appelle l'aperçu et pose une
	 * variable par bouton ; l'aperçu rend le contenu posté, sans rien enregistrer. Un e-mail déclaré que la
	 * structure de référence n'accepte pas s'éprouve dans le test de son package, sur son décor : la relance
	 * d'adhésion dans `amap/test/MembershipRemind.t.php`.
	 */
	public function testPreviewOnEveryPanel(): void {

		$types = array_filter(CustomizeTypeLib::getTypes(), fn(string $type) => CustomizeTypeLib::accept($type, $this->eStructure));

		foreach(array_merge(Customize::TYPES_SELLING, $types) as $type) {

			$eCustomize = new Customize([
				'structure' => $this->eStructure,
				'type' => $type,
				'shop' => $this->getShop($type),
				'subject' => NULL,
				'template' => 'Aperçu de @structure'
			]);

			if($eCustomize->isSelling()) {
				$eSaleExample = \selling\SaleLib::getExample($this->eStructure, $eCustomize['shop']->notEmpty() ? \selling\Customer::PRIVATE : \selling\Customer::PRO, $eCustomize['shop']);
				$body = new CustomizeUi()->create($eCustomize, $eSaleExample)->body;
				$mail = CustomizeUi::getSellingMail($eCustomize, $eSaleExample);
			} else {
				$ui = CustomizeTypeLib::get($type)['ui'];
				$eElementExample = CustomizeTypeLib::getExample($eCustomize);
				$body = new CustomizeUi()->createDeclared($eCustomize, $ui, $eElementExample)->body;
				$mail = CustomizeUi::getDeclaredMail($eCustomize, $ui, $eElementExample);
			}

			$this->assertTrue(str_contains($body, 'data-preview="/mail/customize:doPreview"'), $type.' : le formulaire appelle l\'aperçu');
			$this->assertTrue(str_contains($body, 'data-variable="@structure"'), $type.' : les variables se posent d\'un clic');
			$this->assertTrue(str_contains($mail[2], encode('Aperçu de '.$this->eStructure['name'])), $type.' : l\'aperçu rend le contenu posté');

			$count = Customize::model()->whereStructure($this->eStructure)->whereType($type)->count();

			$this->assertEquals([\ViewAction::class, NULL], $this->executePage('mail/customize:doPreview', $this->getInput($type) + [
				'template' => 'Aperçu'
			]), $type.' : l\'action de l\'aperçu répond');

			$this->assertEquals($count, Customize::model()->whereStructure($this->eStructure)->whereType($type)->count(), $type.' : sans rien enregistrer');

		}

	}

	/**
	 * La boutique porte ses confirmations de commande, la vente les siennes sans boutique : c'est ainsi
	 * que `structure/ui/Configuration.u.php` et `shop/ui/Shop.u.php` ouvrent le panneau.
	 */
	private function getShop(string $type): \shop\Shop {

		if(str_starts_with($type, 'shop-')) {
			return $this->eShop;
		}

		return new \shop\Shop();

	}

	private function getInput(string $type): array {

		$input = [
			'structure' => $this->eStructure['id'],
			'type' => $type
		];

		$eShop = $this->getShop($type);

		if($eShop->notEmpty()) {
			$input['shop'] = $eShop['id'];
		}

		return $input;

	}

	private function getExisting(string $type): Customize {

		return CustomizeLib::getExisting(new Customize([
			'structure' => $this->eStructure,
			'type' => $type,
			'shop' => $this->getShop($type)
		]));

	}

	private function getTemplate(string $type): ?string {

		$eShop = $this->getShop($type);

		if($eShop->notEmpty()) {
			return CustomizeLib::getTemplateByShop($eShop, $type);
		}

		return CustomizeLib::getTemplateByStructure($this->eStructure, $type);

	}

	/**
	 * La page réelle, sur une requête reconstruite : l'action levée dit la réponse. Même mécanique que
	 * `amap/test/AmapFixture.t.php`, `executePage()`. Un refus rend sa raison, lue dans la propriété
	 * protégée `wrong` : sans elle, un refus par un autre contrôle passerait pour celui qu'on attend.
	 *
	 * @return array{0: class-string, 1: ?string}
	 */
	private function executePage(string $path, array $input, string $method = 'POST'): array {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		$_REQUEST = $input;

		if($method === 'GET') {
			$_GET = $input;
		} else {
			$_POST = $input;
		}

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			return ['aucune action', NULL];
		} catch(\NotAction $action) {
			$wrong = strip_tags(new \ReflectionProperty(\NotAction::class, 'wrong')->getValue($action) ?? '');

			if(preg_match('/can not validate ([a-zA-Z]+)/', $wrong, $match) or preg_match('/Data is unexpected: ([a-zA-Z ]+)/', $wrong, $match)) {
				return [get_class($action), $match[1]];
			}

			return [get_class($action), $wrong];

		} catch(\FailAction $action) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
			return [\FailAction::class, is_string($fail) ? $fail : implode(', ', array_column($fail->format(), 0))];
		} catch(\Action $action) {
			return [get_class($action), NULL];
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

}
?>
