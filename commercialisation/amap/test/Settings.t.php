<?php
namespace amap;

/**
 * Le paramétrage d'une AMAP (lot E2, planche 9544e986, direction B) : ce que le bureau garde, sous
 * quels mots, et ce qu'une structure productrice garde à l'identique.
 *
 * Ce qui s'y prouve, chaque fois sur l'AMAP et sur une structure productrice, pour que le contrôle
 * sache échouer dans les deux sens :
 * 1. les états qui masquent un réglage (`Structure::accept*`) sont faux sur l'AMAP, vrais sur la
 *    structure productrice, et la TVA ne se modifie plus (`Configuration::acceptUpdateVat()`) ;
 * 2. le menu Paramètres : Profil puis Le bureau sous Général (1C, retour de recette ADM),
 *    « Distributions » à la place de « Commercialisation », « Adhérents » à la
 *    place des exports et imports, sans Intégrations (7B), et « Fonctionnalités de l'AMAP » en tête
 *    des fonctionnalités (C7) ;
 * 3. les cartes de Distributions, sur la page Paramètres où mènent les anciennes adresses : points
 *    de retrait et calendrier (5A) ;
 * 4. les propriétés écrites par les formulaires : ni présentation, année ni site (6B) ;
 * 5. les formulaires rendus : Administratif sans les trois champs ;
 * 6. la page Adhérents : l'export des adhérents et l'import ;
 * 7. les écritures des unités (2B) et des modes de règlement (4B), rejouées par leurs chaînes de page
 *    (`Page::execute()`, comme une requête ajax) : acceptées sur la structure productrice et relues en
 *    base, refusées sur l'AMAP par l'état qui les masque, sans rien écrire. Tout se passe dans une
 *    transaction annulée ;
 * 8. l'export des commandes et la caisse enregistreuse, par les mêmes chaînes : la page de l'export
 *    ouverte à la structure productrice, la page et les deux envois refusés à l'AMAP, sans rien
 *    écrire ; l'écriture servie à la structure productrice est éprouvée par
 *    `selling\ConfigurationTest`.
 *
 * Le refus de l'API est prouvé de bout en bout par `structure\ConfigurationApiTest::testAmapIsRefused()`,
 * qui passe par `ApiRoute::run()`.
 *
 * Décor : l'AMAP semée par AmapFixtureTest (administrée par le compte `self::USER`) et la première structure
 * productrice du producteur fictif. Le pays vérifié est posé en mémoire, sans écriture : les cartes des
 * documents et des cagnottes n'apparaissent qu'avec lui, et c'est le cas qui distingue.
 *
 * Lancement : dev/test package=amap file=Settings
 */
class SettingsTest extends AmapFixtureTest {

	/** Les états masqués sur une AMAP, avec la décision de la planche qui les masque. */
	const HIDDEN = [
		'acceptVat' => '1C, TVA',
		'acceptUnits' => '2B, unités de vente',
		'acceptDocuments' => '3B, devis, bons de livraison et factures',
		'acceptPaymentSettings' => '4B, modes de règlement et paiement par carte',
		'acceptWalletSettings' => '4B, cagnottes, jamais rouvertes',
		'acceptExportSettings' => 'export-commandes, grille et tri des PDF de commandes, retirés du paramétrage de l\'AMAP',
		'acceptMarketSettings' => 'export-commandes, caisse enregistreuse',
		'acceptPresentation' => '6B, présentation, année de création et site internet',
		'acceptApiAccess' => '7B, intégrations',
	];

	public function testStates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getAmap();
		$eStructureProducer = $this->getProducer();

		foreach(self::HIDDEN as $method => $decision) {
			$this->assertFalse($eStructureAmap->$method(), 'une AMAP : '.$method.' ('.$decision.')');
			$this->assertTrue($eStructureProducer->$method(), 'une structure productrice : '.$method.' ('.$decision.')');
		}

		$this->assertFalse($eStructureAmap->acceptApi(), 'une AMAP n\'a pas de clé d\'API, bêta ou non');
		$this->assertEquals(
			\api\ApiSetting::IS_API_ACTIVE or in_array($eStructureProducer['id'], \structure\StructureSetting::API_STRUCTURE_BETA),
			$eStructureProducer->acceptApi(),
			'une structure productrice garde la règle de la bêta'
		);

		$this->assertFalse($eStructureAmap->conf()->acceptUpdateVat(), 'la TVA d\'une AMAP ne se modifie plus');
		$this->assertEquals($eStructureProducer->isCountryVatAllowed(), $eStructureProducer->conf()->acceptUpdateVat(), 'celle d\'une structure productrice suit son pays');

	}

	public function testSettingsMenu(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$menu = new \structure\MenuUi();

		$eStructureAmap = $this->getAmap();

		$this->assertEquals(['general', 'team'], $menu->getCategories($eStructureAmap, 'structure'), 'Général d\'une AMAP : Profil, puis Le bureau juste dessous');
		$this->assertEquals(
			['Le bureau' => \structure\StructureUi::urlStructureTeam($eStructureAmap)],
			$this->getLinks($menu->getStructureMenu($eStructureAmap), 'Le bureau'),
			'Général d\'une AMAP : l\'entrée Le bureau mène à la page des administrateurs'
		);
		$this->assertEquals('Profil', \structure\StructureUi::getText($eStructureAmap, 'settingsGeneral'), 'le nom de l\'entrée Profil vient du texte de l\'AMAP');
		$this->assertEquals(
			['Profil' => \structure\StructureUi::urlStructureGeneral($eStructureAmap)],
			$this->getLinks($menu->getStructureMenu($eStructureAmap), 'Profil'),
			'Général d\'une AMAP : l\'entrée s\'appelle Profil et mène aux informations de l\'AMAP'
		);
		$this->assertEquals([], $this->getLinks($menu->getStructureMenu($eStructureAmap), 'Administratif'), 'une AMAP n\'a plus d\'entrée Administratif');
		$this->assertEquals(['customers'], $menu->getCategories($eStructureAmap, 'data'), 'Données d\'une AMAP : Adhérents, sans Intégrations');
		$this->assertEquals('settings-amap', $menu->getCategories($eStructureAmap, 'feature')[0], 'Fonctionnalités d\'une AMAP : les siennes en premier (C7)');
		$this->assertFalse(
			in_array('settings-commercialisation', $menu->getCategories($eStructureAmap, 'feature'), TRUE),
			'Fonctionnalités d\'une AMAP : aucune seconde entrée vers la page Paramètres, qui règle aussi les distributions'
		);
		$this->assertEquals(
			['Fonctionnalités de l\'AMAP' => '/ferme/'.$eStructureAmap['id'].'/configuration/fonctionnalites'],
			$this->getLinks($menu->getFeatureMenu($eStructureAmap), 'Fonctionnalités de l\'AMAP'),
			'l\'entrée mène à la page des fonctionnalités'
		);
		$this->assertEquals([], $this->getLinks($menu->getFeatureMenu($eStructureAmap), 'Commercialisation'), 'une AMAP n\'a plus d\'entrée Commercialisation');
		$this->assertEquals(
			['Adhérents' => '/ferme/'.$eStructureAmap['id'].'/configuration/adherents'],
			$this->getLinks($menu->getDataMenu($eStructureAmap), 'Adhérents'),
			'Données d\'une AMAP : Adhérents mène à sa page'
		);

		// Les entrées se lisent sur les droits du connecté : la structure productrice se lit après
		// avoir mis son administrateur en ligne.
		$eStructureProducer = $this->getProducer();

		$this->assertEquals(['general', 'profile', 'vat', 'features'], $menu->getCategories($eStructureProducer, 'structure'), 'Général d\'une structure productrice : Administratif, Profil, TVA, Fonctionnalités');
		$this->assertEquals(
			['Administratif' => \structure\StructureUi::urlStructureGeneral($eStructureProducer)],
			$this->getLinks($menu->getStructureMenu($eStructureProducer), 'Administratif'),
			'Général d\'une structure productrice : Administratif garde son nom'
		);
		$this->assertEquals(
			array_merge(['export', 'import'], $eStructureProducer->acceptApi() ? ['api'] : []),
			$menu->getCategories($eStructureProducer, 'data'),
			'Données d\'une structure productrice : exports, imports et Intégrations selon la bêta'
		);
		$this->assertEquals(
			['Commercialisation' => '/ferme/'.$eStructureProducer['id'].'/configuration/commercialisation'],
			$this->getLinks($menu->getFeatureMenu($eStructureProducer), 'Commercialisation'),
			'Fonctionnalités d\'une structure productrice : Commercialisation'
		);
		$this->assertFalse(in_array('settings-amap', $menu->getCategories($eStructureProducer, 'feature'), TRUE), 'une structure productrice n\'a pas de fonctionnalités d\'AMAP');

	}

	public function testDistributionsCards(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getAmap();

		foreach(['commercialisation', 'distributions'] as $page) {
			$this->assertEquals(\structure\StructureUi::urlAmapSettings($eStructureAmap), $this->redirection('ferme/'.$eStructureAmap['id'].'/configuration/'.$page, [], 'GET'), '/configuration/'.$page.' d\'une AMAP mène à sa page Paramètres');
		}

		$settingsAmap = $this->renderView('ferme/'.$eStructureAmap['id'].'/configuration/fonctionnalites', 'amap/configuration', '/ferme/{id}/configuration/fonctionnalites', title: FALSE);

		$this->assertEquals(
			[TRUE, TRUE, TRUE],
			[
				str_contains($settingsAmap, 'href="/shop/point:manage?structure='.$eStructureAmap['id'].'"'),
				str_contains($settingsAmap, 'href="'.ConfigurationUi::urlUpdate($eStructureAmap).'"'),
				str_contains($settingsAmap, 'href="/structure/configuration:updateEmail?id='.$eStructureAmap->conf()['id'].'"')
			],
			'les cartes de Distributions, points de retrait, calendrier et e-mails, ne sont pas sur la page Paramètres'
		);

		$eStructureProducer = $this->getProducer();

		$settingsProducer = new \structure\StructureUi()->getSettingsCommercialisation($eStructureProducer);

		$expected = $this->getProducerSettings($eStructureProducer);
		$targets = $this->getCardTargets($settingsProducer);

		// Triées des deux côtés : le test juge à quels réglages mènent les cartes, leur ordre est de la mise en page.
		sort($expected);
		sort($targets);

		$this->assertEquals($expected, $targets, 'les cartes de Commercialisation d\'une structure productrice mènent à chacun de ses réglages');

	}

	public function testProperties(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getAmap();
		$eStructureProducer = $this->getProducer();

		foreach(['description', 'startedAt', 'url'] as $property) {
			$this->assertFalse(in_array($property, \structure\StructureLib::getPropertiesUpdate()($eStructureAmap)), 'une AMAP n\'écrit pas '.$property);
			$this->assertTrue(in_array($property, \structure\StructureLib::getPropertiesUpdate()($eStructureProducer)), 'une structure productrice écrit '.$property);
		}

		$this->assertEquals(
			['pdfGrid', 'pdfNaturalOrder'],
			\selling\ConfigurationLib::getPropertiesUpdate(),
			'« L\'export des commandes en PDF », les réglages des documents étant partis sur leur page'
		);

		$this->assertEquals([], \structure\ConfigurationLib::getPropertiesAdministrative($eStructureAmap), 'une AMAP n\'a pas d\'organisme certificateur');
		$this->assertEquals(['organicCertifier'], \structure\ConfigurationLib::getPropertiesAdministrative($eStructureProducer), 'le profil d\'une structure productrice porte l\'organisme certificateur');

	}

	public function testForms(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getAmap();

		$administrativeAmap = new \structure\StructureUi()->update($eStructureAmap);

		$eStructureProducer = $this->getProducer();

		$administrativeProducer = new \structure\StructureUi()->update($eStructureProducer);
		$generalProducer = new \selling\ConfigurationUi()->updateCommercialisation($this->getSellingConfiguration($eStructureProducer));

		foreach(['description', 'startedAt', 'url'] as $property) {
			$this->assertFalse(str_contains($administrativeAmap, 'data-wrapper="'.$property.'"'), 'Administratif d\'une AMAP sans '.$property);
			$this->assertTrue(str_contains($administrativeProducer, 'data-wrapper="'.$property.'"'), 'Administratif d\'une structure productrice avec '.$property);
		}

		$this->assertFalse(str_contains($administrativeAmap, 'data-wrapper="organicCertifier"'), 'Administratif d\'une AMAP sans la certification bio');

		$this->assertFalse(str_contains($generalProducer, 'data-wrapper="organicCertifier"'), 'sans la certification bio, partie au profil');
		$this->assertTrue(str_contains($administrativeProducer, 'data-wrapper="organicCertifier"'), 'Administratif d\'une structure productrice avec la certification bio');

	}

	/**
	 * Comme la page des réglages : une lecture propre au formulaire, qui porte la structure entière.
	 */
	private function getSellingConfiguration(\structure\Structure $eStructure): \selling\Configuration {
		return \selling\ConfigurationLib::readByStructure($eStructure);
	}

	public function testCustomersPage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getAmap();

		$this->assertEquals('/ferme/'.$eStructureAmap['id'].'/configuration/adherents', \structure\StructureUi::urlDataCustomers($eStructureAmap));

		// Les deux bilans du bureau sont partis au menu Exporter de la liste des adhérents
		// (`CustomerUi::getTitle()`), éprouvé dans `SynthesisExportTest`.
		$customers = new \structure\StructureAmapUi()->getSettingsCustomers($eStructureAmap);

		$this->assertEquals(1, preg_match('#href="/amap/csv:exportCustomers\?id='.$eStructureAmap['id'].'"[^>]*data-ajax-download#', $customers), 'l\'export se télécharge, celui des adhérents et non celui des clients');
		$this->assertTrue(str_contains($customers, 'href="/selling/csv:importCustomers?id='.$eStructureAmap['id'].'"'), 'l\'import ouvre l\'import des clients, titré pour une AMAP');

		// L'écran d'import et son rapport d'erreurs lisent la même adresse : l'aide du format
		// d'une AMAP n'est pas celle des clients d'une structure productrice (lot L1). Tout ce qui se
		// rend pour l'AMAP passe avant `getProducer()`, qui met l'autre compte en ligne.
		$this->assertEquals(\user\PassageUi::urlRelative(\learning\HelpUi::url('ie-adherents-importer')), \selling\CsvUi::getCustomersDocUrl($eStructureAmap), 'l\'import d\'une AMAP renvoie vers l\'aide des adhérents');

		$this->assertTrue($this->uploadCustomers($eStructureAmap, "private_first_name,private_last_name\nZoé,\n"), 'un tableur dont une ligne n\'a pas de nom de famille se téléverse');

		$data = \selling\CsvLib::getCustomers($eStructureAmap);
		\selling\CsvLib::resetCustomers($eStructureAmap);

		$this->assertEquals(1, $data['errorsCount'], 'et la lib compte son erreur, ce qui est la charge qui rend le rapport');

		// Posé par la page d'import, drapeau de l'AMAP ouvert ; son côté éteint est dans Flag.t.php.
		$eStructureAmap['hasCustomersDoc'] = TRUE;

		$errors = new \selling\CsvUi()->getCustomers($eStructureAmap, $data);

		$this->assertTrue(str_contains($errors, \learning\HelpUi::url('ie-adherents-importer')), 'et le rapport d\'erreurs de l\'import cite la même leçon');

		$this->assertEquals(\user\PassageUi::urlRelative(\learning\HelpUi::url('ie-clients')), \selling\CsvUi::getCustomersDocUrl($this->getProducer()), 'celui d\'une structure productrice vers celle des clients');

	}

	/**
	 * Téléverse un tableur comme le formulaire d'import, depuis un fichier temporaire. Jumeau de celui
	 * de `CustomerTest`, que sa portée privée ne laisse pas partager.
	 */
	private function uploadCustomers(\structure\Structure $eStructure, string $content): bool {

		$file = tempnam(sys_get_temp_dir(), 'amap-csv-');
		file_put_contents($file, $content);

		\Upload::simulate('csv', file_get_contents($file), 'test.csv');

		try {
			return \selling\CsvLib::uploadCustomers($eStructure);
		} finally {
			unset($_FILES['csv']);
			unlink($file);
		}

	}

	public function testUnitPages(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$input = ['singular' => 'zzTest caisse', 'plural' => 'zzTest caisses', 'short' => 'zc', 'type' => \product\Unit::INTEGER, 'approximate' => '0'];

		$this->getProducer();

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('product/unit:doCreate', ['structure' => $this->structureFirst] + $input), 'une structure productrice crée une unité');
		$eUnit = $this->readUnit($this->structureFirst, 'zzTest caisse');
		$this->assertTrue($eUnit->notEmpty(), 'l\'unité créée par la page est en base');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('product/unit:doUpdate', ['id' => $eUnit['id'], 'singular' => 'zzTest cagette'] + $input), 'elle la modifie');
		$this->assertTrue($this->readUnit($this->structureFirst, 'zzTest cagette')->notEmpty(), 'la modification est en base');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('product/unit:doDelete', ['id' => $eUnit['id']]), 'elle la supprime');
		$this->assertTrue($this->readUnit($this->structureFirst, 'zzTest cagette')->empty(), 'la suppression est en base');

		$this->getAmap();

		$refused = [\NotExpectedAction::class, 'acceptUnits'];

		$this->assertEquals($refused, $this->executePage('product/unit:doCreate', ['structure' => $this->amap] + $input), 'une AMAP ne crée pas d\'unité (2B)');
		$this->assertTrue($this->readUnit($this->amap, 'zzTest caisse')->empty(), 'rien n\'est écrit');

		$eUnitAmap = new \product\Unit(['structure' => $this->getStructure($this->amap)] + $input);
		\product\UnitLib::create($eUnitAmap);

		$this->assertEquals($refused, $this->executePage('product/unit:doUpdate', ['id' => $eUnitAmap['id'], 'singular' => 'zzTest cagette'] + $input), 'ni ne modifie celle qu\'elle a déjà');
		$this->assertEquals($refused, $this->executePage('@module/product/Unit/doQuick', ['id' => $eUnitAmap['id'], 'property' => 'singular', 'singular' => 'zzTest cagette']), 'ni par l\'édition rapide');
		$this->assertTrue($this->readUnit($this->amap, 'zzTest cagette')->empty(), 'le nom est inchangé');

		$this->assertEquals($refused, $this->executePage('product/unit:doDelete', ['id' => $eUnitAmap['id']]), 'ni ne la supprime');
		$this->assertTrue($this->readUnit($this->amap, 'zzTest caisse')->notEmpty(), 'elle est toujours là');

	}

	public function testMethodPages(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->getProducer();

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('payment/method:doCreate', ['structure' => $this->structureFirst, 'name' => 'zzTest bon d\'achat', 'customerType' => \payment\Method::ALL, 'status' => \payment\Method::ACTIVE]), 'une structure productrice crée un mode de règlement');
		$eMethod = $this->readMethod($this->structureFirst, 'zzTest bon d\'achat');
		$this->assertTrue($eMethod->notEmpty(), 'le mode créé par la page est en base');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('payment/method:doUpdate', ['id' => $eMethod['id'], 'name' => 'zzTest bon cadeau', 'status' => \payment\Method::ACTIVE, 'customerType' => \payment\Method::ALL]), 'elle le modifie');
		$this->assertTrue($this->readMethod($this->structureFirst, 'zzTest bon cadeau')->notEmpty(), 'la modification est en base');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('payment/method:doUpdateStatus', ['id' => $eMethod['id'], 'status' => \payment\Method::INACTIVE]), 'elle le désactive');
		$this->assertEquals(\payment\Method::INACTIVE, $this->readMethod($this->structureFirst, 'zzTest bon cadeau')['status'], 'le statut est en base');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('payment/method:doDelete', ['id' => $eMethod['id']]), 'elle le supprime');
		$this->assertTrue($this->readMethod($this->structureFirst, 'zzTest bon cadeau')->empty(), 'la suppression est en base');

		$this->getAmap();

		$refused = [\NotExpectedAction::class, 'acceptPaymentSettings'];

		$this->assertEquals($refused, $this->executePage('payment/method:doCreate', ['structure' => $this->amap, 'name' => 'zzTest bon d\'achat']), 'une AMAP ne crée pas de mode de règlement (4B)');
		$this->assertTrue($this->readMethod($this->amap, 'zzTest bon d\'achat')->empty(), 'rien n\'est écrit');

		$eMethodAmap = new \payment\Method(['structure' => $this->getStructure($this->amap), 'name' => 'zzTest bon d\'achat']);
		\payment\MethodLib::create($eMethodAmap);

		$this->assertEquals($refused, $this->executePage('payment/method:doUpdate', ['id' => $eMethodAmap['id'], 'name' => 'zzTest bon cadeau', 'status' => \payment\Method::ACTIVE]), 'ni ne modifie celui qu\'elle a déjà');
		$this->assertEquals($refused, $this->executePage('payment/method:doUpdateStatus', ['id' => $eMethodAmap['id'], 'status' => \payment\Method::INACTIVE]), 'ni ne le désactive');
		$this->assertEquals($refused, $this->executePage('payment/method:doDelete', ['id' => $eMethodAmap['id']]), 'ni ne le supprime');

		$eMethodAmapRead = $this->readMethod($this->amap, 'zzTest bon d\'achat');
		$this->assertTrue($eMethodAmapRead->notEmpty(), 'il est toujours là, sous son nom');
		$this->assertEquals(\payment\Method::ACTIVE, $eMethodAmapRead['status'], 'et actif');

	}

	/**
	 * Rien ne s'y écrit. Les envois de l'AMAP reprennent ses valeurs en base, qu'une
	 * garde manquante réécrirait à l'identique, et l'écriture servie à une structure productrice est
	 * éprouvée par `selling\ConfigurationTest`, dans la transaction de `TransactionTest`.
	 */
	public function testExportPages(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->getProducer();

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('selling/configuration:updateCommercialisation', ['id' => $this->structureFirst], 'GET'), 'une structure productrice ouvre « L\'export des commandes en PDF »');

		$eStructureAmap = $this->getAmap();

		$this->assertEquals([\NotExpectedAction::class, 'acceptExportSettings'], $this->executePage('selling/configuration:updateCommercialisation', ['id' => $this->amap], 'GET'), 'une AMAP n\'ouvre plus l\'export des commandes');
		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdateExportSettings'], $this->executePage('selling/configuration:doUpdateCommercialisation', $this->getExportInput($this->getSellingConfiguration($eStructureAmap))), 'ni ne l\'écrit par un envoi direct');

	}

	/** Rien ne s'y écrit, comme dans `testExportPages()`. */
	public function testMarketPages(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getAmap();

		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdateMarketSettings'], $this->executePage('selling/configuration:doUpdateMarket', $this->getMarketInput($this->getSellingConfiguration($eStructureAmap))), 'une AMAP ne règle pas de caisse, même par un envoi direct');

	}

	/** Ce que poste le formulaire de l'export des commandes : chaque propriété qu'il écrit, à sa valeur en base. */
	private function getExportInput(\selling\Configuration $eConfiguration): array {

		$input = ['id' => $eConfiguration['id']];

		foreach(\selling\ConfigurationLib::getPropertiesUpdate() as $property) {
			$input[$property] = $this->getPosted($eConfiguration[$property]);
		}

		return $input;

	}

	/** Ce que poste le formulaire de la caisse enregistreuse, à ses valeurs en base. */
	private function getMarketInput(\selling\Configuration $eConfiguration): array {

		$input = ['id' => $eConfiguration['id']];

		foreach(['marketSalePaymentMethod', 'marketSaleClosing', 'marketSaleDefaultDecimal', 'marketReceiptRollSize', 'marketRound', 'marketRoundAuto', 'marketSaleGroup'] as $property) {
			$input[$property] = $this->getPosted($eConfiguration[$property]);
		}

		return $input;

	}

	/** Une valeur en base, telle que la poste le formulaire. Jumeau de celui de `selling\ConfigurationTest`, que sa portée privée ne laisse pas partager. */
	private function getPosted(mixed $value): string {

		if($value instanceof \Element) {
			return $value->empty() ? '' : (string)$value['id'];
		}

		if(is_bool($value)) {
			return $value ? '1' : '0';
		}

		return (string)$value;

	}

	private function getAmap(): \structure\Structure {
		return $this->getConnected(self::USER, $this->amap);
	}

	private function getProducer(): \structure\Structure {
		return $this->getConnected($this->userProducer, $this->structureFirst);
	}

	/**
	 * La structure lue par son administrateur, mis en ligne. Les adhésions du connecté sont mémoïsées
	 * par processus : elles se relisent à chaque changement de compte, et un rendu qui pèse les droits
	 * se fait donc avant de lire l'autre structure.
	 */
	private function getConnected(int $user, int $structure): \structure\Structure {

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->getUser($user));

		$eStructure = $this->getStructure($structure);
		$eStructure['verifiedCountry'] = TRUE;

		// La base de la structure est ouverte avant de la dire connectée : `WebsiteLib::getByStructure()`,
		// que lit la carte de la mise en route de Paramètres, n'ouvre pas celle d'une structure déjà connectée.
		\structure\StructureLib::connectDatabase($eStructure);
		\structure\Structure::setConnected($eStructure);

		return $eStructure;

	}

	private function readUnit(int $structure, string $singular): \product\Unit {

		return \product\Unit::model()
			->select(\product\Unit::getSelection())
			->whereStructure($structure)
			->whereSingular($singular)
			->get();

	}

	private function readMethod(int $structure, string $name): \payment\Method {

		return \payment\Method::model()
			->select(\payment\Method::getSelection())
			->whereStructure($structure)
			->whereName($name)
			->get();

	}

	/**
	 * Les réglages de commercialisation d'une structure productrice, chacun par l'adresse où sa carte
	 * mène, dont tous ceux que les états de `HIDDEN` retirent à une AMAP.
	 */
	private function getProducerSettings(\structure\Structure $eStructure): array {

		return array_merge([
			'/selling/configuration:updateDocuments?id='.$eStructure['id'],
			'/selling/configuration:updateCommercialisation?id='.$eStructure['id'],
			'/shop/point:manage?structure='.$eStructure['id'],
			'/structure/configuration:updateEmail?id='.$eStructure->conf()['id'],
			'/product/unit:manage?structure='.$eStructure['id'],
			'/payment/method:manage?structure='.$eStructure['id'],
			\structure\StructureUi::urlPaymentStripe($eStructure),
			\structure\StructureUi::urlPaymentSumup($eStructure),
			'/selling/configuration:updateWallet?id='.$eStructure['id'],
		], $eStructure->acceptAccounting() ? ['/company/configuration:updatePreaccounting?id='.$eStructure['id']] : []);

	}

	/** @return string[] les adresses où mènent les cartes `util-deck` de nature « lien » */
	private function getCardTargets(string $html): array {

		preg_match_all('/<a href="([^"]+)" class="util-deck"/', $html, $matches);

		return $matches[1];

	}

	/** @return array libellé => adresse, pour les entrées du sous-menu qui portent ce libellé */
	private function getLinks(string $html, string $label): array {

		preg_match_all('/<a href="([^"]+)" class="structure-subnav-item[^"]*"[^>]*>.*?<span>(.*?)<\/span><\/a>/s', $html, $matches, PREG_SET_ORDER);

		$links = [];

		foreach($matches as [, $url, $name]) {
			if($name === $label) {
				$links[$name] = $url;
			}
		}

		return $links;

	}

}
?>
