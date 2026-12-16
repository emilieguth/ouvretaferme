<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * La configuration commerciale d'une structure, une ligne de `sellingConfiguration` par structure
 * (chantier open-source, lot N1a).
 *
 * Depuis N1c, la ligne de selling est la seule : `structure\Configuration` ne porte plus aucune des
 * colonnes commerciales, et le code publié n'y accède que par les événements de `Structure.o.php` et
 * `Product.o.php`, éprouvés par `ConfigurationEvent`. La création d'une structure pose la ligne par
 * l'événement `createStructure`.
 *
 * `StructureLib::create()` crée une base et valide la transaction en cours : la création se prouve par
 * l'observateur qu'il notifie, sur une structure du décor dont la ligne est retirée dans la transaction.
 *
 * Toutes les écritures vivent dans une transaction annulée par tearDown().
 *
 * Lancement : dev/test package=selling file=Configuration
 */
class ConfigurationTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	protected \structure\Structure $eStructure;
	protected \structure\Structure $eStructureOther;

	public function init(): void {

		$this->eStructure = $this->getStructure(\structure\FixtureLib::F1);
		$this->eStructureOther = $this->getStructure(\structure\FixtureLib::F2);

	}

	private function getStructure(int $id): \structure\Structure {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($id)
			->get();

		if($eStructure->empty()) {
			throw new \Exception('Structure du décor #'.$id.' introuvable');
		}

		return $eStructure;

	}

	protected function getTransactionModel(): \ModuleModel {
		return Configuration::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->openStructure($this->eStructure);

		// La ligne de selling d'une structure du décor n'existe qu'une fois la reprise jouée.
		foreach([$this->eStructure, $this->eStructureOther] as $eStructure) {

			$this->inStructure($eStructure, function() use($eStructure) {

				if(Configuration::model()->whereStructure($eStructure)->exists() === FALSE) {
					ConfigurationLib::createForStructure($eStructure);
				}

			});

		}

	}

	public function tearDown(): void {

		parent::tearDown();

		self::forget();

	}

	/** Propriété de processus : la transaction ne l'annule pas. */
	private static function forget(): void {
		ConfigurationLib::forgetAll();
	}

	/** Relu en base et non par ConfigurationLib::getByStructure(), qui rend l'élément de la première lecture. */
	private function reload(\structure\Structure $eStructure): Configuration {

		return Configuration::model()
			->select(Configuration::getSelection())
			->whereStructure($eStructure)
			->get();

	}

	/**
	 * La création d'une structure pose sa ligne, avec la TVA du pays et les trois mentions obligatoires,
	 * par l'événement `createStructure` et son observateur déclaré dans `package.c.php`.
	 *
	 * Par `SchoolLib::createSchool()` : c'est la voie de création qui tient dans une transaction.
	 * `StructureLib::create()` crée ensuite la base `structure_<id>`, et `CREATE DATABASE` la validerait.
	 * L'identifiant est le suivant du plus grand : un identifiant plus haut ferait sauter
	 * l'auto-incrément, que l'annulation ne redescend pas.
	 */
	public function testCreateSchoolPutsTheLine(): void {

		$structureSchool = (int)\structure\Structure::model()->getValue(new \Sql('MAX(id)')) + 1;

		$created = \structure\SchoolLib::createSchool($structureSchool, [
			'name' => 'zzTest configuration commerciale',
			'source' => $this->eStructure['id'],
		]);

		$this->assertTrue($created, 'la ferme école est créée');

		$eStructureSchool = new \structure\Structure(['id' => $structureSchool]);
		$eConfiguration = $this->reload($eStructureSchool);

		if($this->assertTrue($eConfiguration->notEmpty(), 'la ligne est posée') === FALSE) {
			return;
		}

		$this->assertEquals(1, Configuration::model()->whereStructure($eStructureSchool)->count(), 'une seule ligne');
		$this->assertEquals(\product\ProductSetting::getStartVat($this->eStructure), $eConfiguration['defaultVat'], 'la TVA du pays de la source');
		$this->assertEquals(new ConfigurationUi()->getInvoiceMention('collection'), $eConfiguration['invoiceCollection']);
		$this->assertEquals(new ConfigurationUi()->getInvoiceMention('lateFees'), $eConfiguration['invoiceLateFees']);
		$this->assertEquals(new ConfigurationUi()->getInvoiceMention('discount'), $eConfiguration['invoiceDiscount']);

	}

	/**
	 * `StructureLib::create()` émet `createStructure` dans sa transaction, par `createRows()`. Lu dans leur code, faute
	 * de pouvoir l'exécuter ici (voir le test précédent) : le retrait de l'émission y passerait sinon inaperçu.
	 */
	public function testStructureCreateNotifies(): void {

		$this->assertTrue(str_contains($this->readMethod('create'), 'self::createRows($e, $withDefaults);'), 'StructureLib::create() écrit ses lignes par createRows()');
		$this->assertTrue(str_contains($this->readMethod('createRows'), 'self::notify(\'createStructure\', $e);'), 'StructureLib::createRows() émet createStructure');

	}

	private function readMethod(string $name): string {

		$method = new \ReflectionMethod(\structure\StructureLib::class, $name);

		return implode('', array_slice(file($method->getFileName()), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

	}

	/**
	 * L'écran des factures écrit dans la ligne de selling. Un préfixe refusé l'est sous la clé de
	 * `selling/ui/Alert.u.php`, sans rien écrire.
	 */
	public function testInvoicePageWrites(): void {

		$eUser = \user\User::model()
			->select(['id'])
			->whereEmail('decor.f1.admin@example.org')
			->get();

		if($this->assertTrue($eUser->notEmpty(), 'le gérant du décor F1') === FALSE) {
			return;
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($eUser);

		try {

			$eConfiguration = $this->reload($this->eStructure);

			$input = [
				'id' => $eConfiguration['id'],
				'invoicePrefix' => 'ZZN',
				'documentInvoices' => $eConfiguration['documentInvoices'] + 1,
				'invoiceDue' => '0',
				'invoiceSecondReminderDays' => '',
				'invoicePaymentCondition' => '',
				'invoiceHeader' => '',
				'invoiceFooter' => '',
				'invoiceCollection' => $eConfiguration['invoiceCollection'],
				'invoiceVatArticle293' => '0',
				'invoiceLateFees' => $eConfiguration['invoiceLateFees'],
				'invoiceDiscount' => $eConfiguration['invoiceDiscount'],
			];

			$this->assertEquals([\ViewAction::class, NULL], $this->callRoute('GET', 'selling/configuration:updateDocuments', ['id' => $this->eStructure['id']]), 'l\'écran des documents répond');

			$this->assertEquals([\ReloadAction::class, 'Configuration::updated'], $this->callRoute('POST', 'selling/configuration:doUpdateInvoice', $input), 'le préfixe est accepté');

			$this->assertEquals('ZZN', $this->reload($this->eStructure)['invoicePrefix'], 'écrit dans selling');
			$this->assertEquals($eConfiguration['documentInvoices'], $this->reload($this->eStructure)['documentInvoices'], 'le compteur repris tel que l\'écran le propose');

			$this->assertEquals([\FailAction::class, 'Configuration::invoicePrefix.fqn'], $this->callRoute('POST', 'selling/configuration:doUpdateInvoice', ['invoicePrefix' => 'ZZN12'] + $input), 'un préfixe qui finit par un chiffre est refusé');
			$this->assertTrue(str_contains(AlertUi::getError('Configuration::invoicePrefix.fqn', []), 'chiffre'), 'sous la clé de selling');

			$this->assertEquals('ZZN', $this->reload($this->eStructure)['invoicePrefix'], 'rien n\'est écrit');

		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	/**
	 * Le formulaire commun aux trois documents écrit ses quatre réglages, et ceux des devis et des bons
	 * de livraison n'écrivent plus le destinataire, qui l'a rejoint.
	 */
	public function testDocumentsPageWrites(): void {

		$eUser = \user\User::model()
			->select(['id'])
			->whereEmail('decor.f1.admin@example.org')
			->get();

		if($this->assertTrue($eUser->notEmpty(), 'le gérant du décor F1') === FALSE) {
			return;
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($eUser);

		try {

			$eConfiguration = $this->reload($this->eStructure);

			$documentTarget = ($eConfiguration['documentTarget'] === Configuration::ALL) ? Configuration::PRO : Configuration::ALL;

			$input = [
				'id' => $eConfiguration['id'],
				'documentTarget' => $documentTarget,
				'documentCopy' => $eConfiguration['documentCopy'] ? '0' : '1',
				// Un champ editor ne retient que du HTML : un texte nu serait lu NULL par XmlLib::fromHtml().
				'paymentMode' => '<p>Virement bancaire</p>',
			];

			$this->assertEquals([\ReloadAction::class, 'Configuration::updated'], $this->callRoute('POST', 'selling/configuration:doUpdateDocuments', $input), 'les réglages communs sont acceptés');

			$eConfigurationAfter = $this->reload($this->eStructure);

			$this->assertEquals($documentTarget, $eConfigurationAfter['documentTarget'], 'le destinataire écrit');
			$this->assertEquals($eConfiguration['documentCopy'] === FALSE, $eConfigurationAfter['documentCopy'], 'la copie écrite');
			$this->assertTrue($eConfigurationAfter['paymentMode'] !== NULL and str_contains($eConfigurationAfter['paymentMode'], 'Virement bancaire'), 'les modes de règlement écrits');

			$this->assertEquals([\ReloadAction::class, 'Configuration::updated'], $this->callRoute('POST', 'selling/configuration:doUpdateOrderForm', [
				'id' => $eConfiguration['id'],
				'documentTarget' => $eConfiguration['documentTarget'],
				'orderFormDelivery' => $eConfiguration['orderFormDelivery'] ? '1' : '0',
				'orderFormPaymentCondition' => '',
				'orderFormHeader' => '',
				'orderFormFooter' => '',
			]), 'les devis s\'enregistrent');

			$this->assertEquals($documentTarget, $this->reload($this->eStructure)['documentTarget'], 'le formulaire des devis n\'écrit plus le destinataire');

		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	/**
	 * Les coordonnées et le détail des articles s'écrivent par le formulaire commun, et tout décocher les
	 * vide : un groupe de cases sans case cochée ne poste rien, et l'absence vaut ensemble vide.
	 */
	public function testDocumentsPageWritesContactsAndItemDetails(): void {

		$eUser = \user\User::model()
			->select(['id'])
			->whereEmail('decor.f1.admin@example.org')
			->get();

		if($this->assertTrue($eUser->notEmpty(), 'le gérant du décor F1') === FALSE) {
			return;
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($eUser);

		try {

			$eConfiguration = $this->reload($this->eStructure);

			$input = [
				'id' => $eConfiguration['id'],
				'documentTarget' => $eConfiguration['documentTarget'],
				'documentCopy' => $eConfiguration['documentCopy'] ? '1' : '0',
				'paymentMode' => '<p>Virement bancaire</p>',
			];

			$this->assertEquals([\ReloadAction::class, 'Configuration::updated'], $this->callRoute('POST', 'selling/configuration:doUpdateDocuments', $input + [
				'documentContacts' => [Configuration::EMAIL, Configuration::PHONE],
				'documentItemDetails' => [Configuration::PACKAGING],
			]), 'les cases cochées sont acceptées');

			$eConfigurationAfter = $this->reload($this->eStructure);

			$this->assertEquals(Configuration::EMAIL | Configuration::PHONE, $eConfigurationAfter['documentContacts']->get(), 'l\'e-mail et le téléphone écrits');
			$this->assertEquals(Configuration::PACKAGING, $eConfigurationAfter['documentItemDetails']->get(), 'le conditionnement seul écrit');

			$this->assertEquals([\ReloadAction::class, 'Configuration::updated'], $this->callRoute('POST', 'selling/configuration:doUpdateDocuments', $input + [
				'documentItemDetails' => [Configuration::ADDITIONAL, Configuration::PACKAGING, Configuration::REFERENCE],
			]), 'surgelé décoché est accepté');

			$this->assertEquals(Configuration::ADDITIONAL | Configuration::PACKAGING | Configuration::REFERENCE, $this->reload($this->eStructure)['documentItemDetails']->get(), 'surgelé décoché écrit, les autres restent');

			$this->assertEquals([\ReloadAction::class, 'Configuration::updated'], $this->callRoute('POST', 'selling/configuration:doUpdateDocuments', $input), 'tout décoché est accepté');

			$eConfigurationAfter = $this->reload($this->eStructure);

			$this->assertEquals(0, $eConfigurationAfter['documentContacts']->get(), 'aucune coordonnée');
			$this->assertEquals(0, $eConfigurationAfter['documentItemDetails']->get(), 'aucun détail');

		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	/**
	 * Les documents ne se règlent que pour une structure légale, seule à en émettre. Le réseau G3
	 * n'est pas légal et n'est pas une AMAP : seule la légalité l'écarte.
	 */
	public function testDocumentsRefuseNonLegal(): void {

		$eStructureNonLegal = $this->getStructure(\structure\FixtureLib::G3);

		if($this->assertDecorPresent($eStructureNonLegal->isLegal() === FALSE and $eStructureNonLegal->acceptDocuments(), 'un réseau du décor, non légal et qui n\'est pas une AMAP') === FALSE) {
			return;
		}

		$this->assertFalse(new Configuration(['structure' => $eStructureNonLegal])->acceptUpdateDocuments(), 'une structure non légale ne règle pas ses documents');
		$this->assertTrue(new Configuration(['structure' => $this->eStructure])->acceptUpdateDocuments(), 'une structure productrice légale les règle');

	}

	/** Les trois anciennes pages des documents mènent à la page qui les réunit, sur l'onglet de leur document. */
	public function testOldDocumentPagesRedirect(): void {

		foreach(['updateOrderForm' => 'order-form', 'updateDeliveryNote' => 'delivery-note', 'updateInvoice' => 'invoice'] as $page => $tab) {

			[$action, $url] = $this->callRoute('GET', 'selling/configuration:'.$page, ['id' => $this->eStructure['id']]);

			$this->assertEquals(\PermanentRedirectAction::class, $action, $page.' redirige en permanence');
			$this->assertEquals('/selling/configuration:updateDocuments?id='.$this->eStructure['id'].'&tab='.$tab, $url, $page.' mène à l\'onglet '.$tab.' de updateDocuments');

		}

	}

	/**
	 * La page de l'export des commandes écrit ses réglages pour une structure productrice. Le refus de l'AMAP, sur la
	 * même route, est éprouvé par `amap\SettingsTest::testExportPages()`.
	 */
	public function testCommercialisationPageWrites(): void {

		$eUser = \user\User::model()
			->select(['id'])
			->whereEmail('decor.f1.admin@example.org')
			->get();

		if($this->assertTrue($eUser->notEmpty(), 'le gérant du décor F1') === FALSE) {
			return;
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($eUser);

		try {

			$eConfiguration = $this->reload($this->eStructure);
			$eConfiguration['structure'] = \structure\StructureLib::getById($this->eStructure['id']);

			$input = ['id' => $eConfiguration['id']];

			foreach(ConfigurationLib::getPropertiesUpdate() as $property) {
				$input[$property] = $this->getPosted($eConfiguration[$property]);
			}

			$pdfGrid = ($eConfiguration['pdfGrid'] === Configuration::GRID_2X2) ? Configuration::GRID_3X2 : Configuration::GRID_2X2;

			$this->assertEquals([\ReloadAction::class, 'Configuration::updated'], $this->callRoute('POST', 'selling/configuration:doUpdateCommercialisation', ['pdfGrid' => $pdfGrid] + $input));

			$this->assertEquals($pdfGrid, $this->reload($this->eStructure)['pdfGrid'], 'écrit dans selling');

		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	/** Une valeur en base, telle que la poste le formulaire. Jumeau de celui de `amap\SettingsTest`, que sa portée privée ne laisse pas partager. */
	private function getPosted(mixed $value): string {

		if($value instanceof \Element) {
			return $value->empty() ? '' : (string)$value['id'];
		}

		if(is_bool($value)) {
			return $value ? '1' : '0';
		}

		return (string)$value;

	}

	/** La TVA de la livraison se choisit dans la grille du pays, sauf au taux inconnu, qui s'écrirait sans taux. */
	public function testShippingRateRefusesUnknown(): void {

		$eConfiguration = $this->reload($this->eStructure);
		$eConfiguration['structure'] = \structure\StructureLib::getById($this->eStructure['id']);

		$vat = array_search(20.0, \product\ProductSetting::getVatRates($eConfiguration['structure']), TRUE);

		foreach([
			[\product\ProductSetting::VAT_UNKNOWN, FALSE, 'le taux inconnu'],
			[$vat, TRUE, 'le taux de 20 %'],
			[NULL, TRUE, 'le choix vide, qui calcule la TVA sur les articles vendus'],
		] as [$value, $accepted, $label]) {

			$fw = new \FailWatch();
			$eConfiguration->build(['defaultVatShipping'], ['defaultVatShipping' => ($value === NULL) ? '' : (string)$value]);

			$this->assertEquals($accepted, $fw->ok(), $label);

		}

	}

	/** Les réglages de la caisse portent un moyen de paiement, un élément délégué écrit par son identifiant. */
	public function testMarketPageWritesThePaymentMethod(): void {

		$eUser = \user\User::model()
			->select(['id'])
			->whereEmail('decor.f1.admin@example.org')
			->get();

		$cPaymentMethod = \payment\MethodLib::getForMarket(\structure\StructureLib::getById($this->eStructure['id']), new Customer());

		if(
			$this->assertTrue($eUser->notEmpty(), 'le gérant du décor F1') === FALSE or
			$this->assertTrue($cPaymentMethod->notEmpty(), 'un moyen de paiement de caisse') === FALSE
		) {
			return;
		}

		$ePaymentMethod = $cPaymentMethod->first();

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($eUser);

		try {

			$eConfiguration = $this->reload($this->eStructure);

			$input = [
				'id' => $eConfiguration['id'],
				'marketSalePaymentMethod' => $ePaymentMethod['id'],
				'marketSaleClosing' => $eConfiguration['marketSaleClosing'],
				'marketSaleDefaultDecimal' => $eConfiguration['marketSaleDefaultDecimal'],
				'marketReceiptRollSize' => $eConfiguration['marketReceiptRollSize'],
				'marketRound' => $eConfiguration->getRoundMode(),
				'marketSaleGroup' => $eConfiguration['marketSaleGroup'] ?? '',
			];

			$this->assertEquals([\ReloadAction::class, 'Configuration::updated'], $this->callRoute('POST', 'selling/configuration:doUpdateMarket', $input));

			$this->assertEquals($ePaymentMethod['id'], $this->reload($this->eStructure)['marketSalePaymentMethod']['id'], 'écrit dans selling');

			// Le choix de l'arrondi, un seul champ, écrit les deux colonnes que l'API lit chacune
			foreach([
				Configuration::ROUND_AUTO => [TRUE, TRUE],
				Configuration::ROUND_BUTTON => [TRUE, FALSE],
				Configuration::ROUND_NO => [FALSE, FALSE],
			] as $mode => $expected) {

				$this->assertEquals([\ReloadAction::class, 'Configuration::updated'], $this->callRoute('POST', 'selling/configuration:doUpdateMarket', ['marketRound' => $mode] + $input), 'arrondi '.$mode);

				$eConfigurationRound = $this->reload($this->eStructure);

				$this->assertEquals($expected, [$eConfigurationRound['marketRound'], $eConfigurationRound['marketRoundAuto']], 'arrondi '.$mode);
				$this->assertEquals($mode, $eConfigurationRound->getRoundMode(), 'le formulaire relit le choix '.$mode);

			}

		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	/** Un moyen de paiement chargé en entier s'écrit comme son seul identifiant. */
	public function testUpdatePropertyWritesALoadedElement(): void {

		$cPaymentMethod = \payment\MethodLib::getForMarket(\structure\StructureLib::getById($this->eStructure['id']), new Customer());

		if($this->assertTrue($cPaymentMethod->notEmpty(), 'un moyen de paiement de caisse') === FALSE) {
			return;
		}

		$ePaymentMethod = \payment\MethodLib::getById($cPaymentMethod->first()['id']);

		ConfigurationLib::updateProperty($this->eStructure, 'marketSalePaymentMethod', $ePaymentMethod);

		$this->assertEquals($ePaymentMethod['id'], $this->reload($this->eStructure)['marketSalePaymentMethod']['id']);

	}

	/**
	 * Une valeur que la colonne ne peut pas porter est refusée avant toute écriture : l'élément rendu en
	 * tableau par `getArrayCopy()` partait en requête invalide, au milieu de la transaction.
	 */
	public function testUpdatePropertyRefusesAnArray(): void {

		$cPaymentMethod = \payment\MethodLib::getForMarket(\structure\StructureLib::getById($this->eStructure['id']), new Customer());

		if($this->assertTrue($cPaymentMethod->notEmpty(), 'un moyen de paiement de caisse') === FALSE) {
			return;
		}

		$before = $this->reload($this->eStructure)['marketSalePaymentMethod'];
		$message = NULL;

		try {
			ConfigurationLib::updateProperty($this->eStructure, 'marketSalePaymentMethod', $cPaymentMethod->first()->getArrayCopy());
		} catch(\Exception $e) {
			$message = $e->getMessage();
		}

		$this->assertEquals('Value not accepted for property \'marketSalePaymentMethod\'', $message, 'refus nommé, pas une erreur SQL');
		$this->assertEquals($before->empty() ? NULL : $before['id'], $this->reload($this->eStructure)['marketSalePaymentMethod']->empty() ? NULL : $this->reload($this->eStructure)['marketSalePaymentMethod']['id'], 'rien n\'est écrit');

	}

	/**
	 * Un numéro de document se prend par un incrément en base : deux appels rendent n puis n + 1, écrits
	 * dans la ligne de selling.
	 */
	public function testDocumentCountersIncrementSellingRow(): void {

		$sales = ConfigurationLib::getNextDocumentSales($this->eStructure);

		$this->assertEquals($sales, $this->reload($this->eStructure)['documentSales']);
		$this->assertEquals($sales + 1, ConfigurationLib::getNextDocumentSales($this->eStructure));

		$customers = ConfigurationLib::getNextDocumentCustomers($this->eStructure);

		$this->assertEquals($customers, $this->reload($this->eStructure)['documentCustomers']);

		$invoices = ConfigurationLib::getNextDocumentInvoices($this->eStructure);

		$this->assertEquals($invoices, $this->reload($this->eStructure)['documentInvoices']);
		$this->assertEquals($invoices + 1, ConfigurationLib::getNextDocumentInvoices($this->eStructure));

	}

	/** Le changement d'année que lance le cron repart à zéro et change l'année du préfixe. */
	public function testNewYear(): void {

		$this->setClock('2031-01-01 00:05:00');

		ConfigurationLib::updateProperty($this->eStructure, 'invoicePrefix', 'ZZ30-');
		ConfigurationLib::updateProperty($this->eStructure, 'documentInvoices', 12);

		ConfigurationLib::newYear();

		$eConfiguration = $this->reload($this->eStructure);

		$this->assertEquals('ZZ31-', $eConfiguration['invoicePrefix']);
		$this->assertEquals(0, $eConfiguration['documentInvoices']);

	}

	/**
	 * Une route jouée comme `HttpRoute` la résout, forme de `structure\CommunityAddressTest::callRoute()`,
	 * avec un corps posté. Rend la classe de l'action levée, et la vue, le message de succès ou le premier
	 * refus.
	 *
	 * @return array{0: class-string, 1: ?string}
	 */
	private function callRoute(string $method, string $path, array $input = []): array {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = match($method) {
			'GET' => [$input, [], $input],
			'POST' => [[], $input, $input],
		};

		try {
			// Les routes du type `/package/page:action` ne sont pas déclarées, Page les résout par son index.
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			return ['aucune action', NULL];
		} catch(\ViewAction $action) {
			return [\ViewAction::class, new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action)];
		} catch(\ReloadAction $action) {
			return [\ReloadAction::class, new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action)];
		} catch(\FailAction $action) {

			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);

			return [\FailAction::class, is_string($fail) ? $fail : $fail->format()[0][0]];

		} catch(\PermanentRedirectAction $action) {
			return [get_class($action), new \ReflectionProperty(\PermanentRedirectAction::class, 'url')->getValue($action)];
		} catch(\Action $action) {
			return [get_class($action), NULL];
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			self::forget();
		}

	}

	/** La mémoïsation rend à chaque structure sa ligne, et se vide à l'écriture. */
	public function testMemoizationIsByStructure(): void {

		$eConfiguration = $this->eStructure->conf(Configuration::class);
		$eConfigurationOther = $this->inStructure($this->eStructureOther, fn() => $this->eStructureOther->conf(Configuration::class));

		$this->assertEquals($this->eStructure['id'], $eConfiguration['structure']['id']);
		$this->assertEquals($this->eStructureOther['id'], $eConfigurationOther['structure']['id']);

		ConfigurationLib::getNextDocumentSales($this->eStructure);

		$this->assertEquals(
			$this->reload($this->eStructure)['documentSales'],
			$this->eStructure->conf(Configuration::class)['documentSales'],
			'relue après l\'écriture'
		);

	}

	/**
	 * `structure\Configuration` ne déclare plus aucune colonne commerciale : une colonne oubliée au
	 * schéma se lirait encore, figée à sa dernière recopie.
	 */
	public function testStructureConfigurationNoLongerDeclaresMovedColumns(): void {

		$moved = array_values(array_intersect(
			\structure\Configuration::model()->getProperties(),
			array_diff(Configuration::model()->getProperties(), ['id', 'structure'])
		));

		$this->assertEquals([], $moved, 'colonne commerciale encore déclarée par structure\Configuration : '.implode(', ', $moved));

	}

}
?>
