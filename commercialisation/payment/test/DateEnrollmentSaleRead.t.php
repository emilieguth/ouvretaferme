<?php
namespace payment;

/**
 * La fiche de la vente d'une place, que le réseau ouvre depuis ses e-mails de paiement
 * (`DateEnrollmentSaleUi::getPayingUnmatchedMail()`, `getPaidCommunityMail()`) : `/vente/<id>` se
 * rend sous le gabarit du réseau, au lieu de lever « Unexpected community » sous celui d'une ferme
 * (lot G179-vente-reseau). Un compte qui n'est pas du réseau ne la lit pas.
 *
 * L'adresse de la fiche client de cette vente s'éprouve ici aussi : d'où elle vient, et ce qu'elle ne
 * touche pas.
 *
 * Décor : le réseau G3 de `LearningNetworkFixtureTest`, une date de formation, une place confirmée
 * par la page publique, et sa vente fabriquée par `DateEnrollmentSaleLib::createSale()`, le chemin
 * du paiement en ligne, appelé sans Stripe. Le lecteur fictif administre le réseau le temps du test,
 * son conseiller n'ayant pas le droit des ventes.
 *
 * Lancement : dev/test package=payment file=DateEnrollmentSaleRead
 */
class DateEnrollmentSaleReadTest extends \learning\LearningDateFixtureTest {

	const ADDRESS = [
		'deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'deliveryCountry',
		'invoiceStreet1', 'invoiceStreet2', 'invoicePostcode', 'invoiceCity', 'invoiceCountry',
	];

	public function testNetworkReadsItsSale(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 10);
		$eDateEnrollment = $this->enrollPublicConfirmed($eDate, 'zztest.g179-vente@example.org');

		$eSale = $this->createSale($eDateEnrollment);

		$this->join($this->eUserReader, $this->eStructureNetwork, 'admin');
		$this->assertEquals('admin', \structure\MemberLib::getByUserAndStructure($this->eUserReader, $this->eStructureNetwork)['role']['fqn'], 'décor : le lecteur administre le réseau');

		$eDateEnrollmentSale = DateEnrollmentSaleLib::getBySale($eSale);
		$this->assertEquals([$eDate['id'], $eCourse['name']], [$eDateEnrollmentSale['dateEnrollment']['date']['id'], $eDateEnrollmentSale['dateEnrollment']['date']['course']['name']], 'la vente retrouve la date et la formation de sa place');

		$this->actAs($this->eUserReader);

		$this->assertEquals(\NetworkTemplate::class, $this->getTemplate('vente/'.$eSale['id']), 'l\'administrateur du réseau ouvre la vente sous le gabarit du réseau');

		$rendered = $this->renderRoute('vente/'.$eSale['id']);

		$this->assertTrue(class_exists($rendered, FALSE) === FALSE and $rendered !== '', 'et la fiche se rend en entier, gabarit compris, sans lever');

		$this->actAs($this->createUser('zztest.g179-autre@example.org'));

		$this->assertEquals(\NotAllowedAction::class, $this->renderRoute('vente/'.$eSale['id']), 'un compte hors du réseau ne la lit pas');

		$this->actAs($this->eUserAdmin);

	}

	/**
	 * La fiche client de la vente, d'où la facture tire son adresse, prend celle de l'inscription quand
	 * le compte n'en a pas. Le compte reste tel quel, donc aussi sa fiche chez une autre structure, avec
	 * son adresse de facturation et son pays.
	 */
	public function testCustomerAddressCountryless(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createCatalogDate();
		$eUser = $this->createPerson();

		$eCountryForeign = \user\CountryLib::getByCode('BE');

		$eCustomerOther = \selling\CustomerLib::createFromUser($eUser, \structure\StructureLib::getById(\structure\FixtureLib::F1));
		$eCustomerOther->merge([
			'deliveryStreet1' => '2 rue Livrée', 'deliveryPostcode' => '1000', 'deliveryCity' => 'Bruxelles', 'deliveryCountry' => $eCountryForeign,
			'invoiceStreet1' => '3 rue Facturée', 'invoicePostcode' => '4000', 'invoiceCity' => 'Liège', 'invoiceCountry' => $eCountryForeign,
		]);
		\selling\CustomerLib::update($eCustomerOther, self::ADDRESS);

		$addressOther = $this->getAddress(\selling\CustomerLib::getById($eCustomerOther['id']));
		$this->assertEquals('Liège', $addressOther['invoiceCity'], 'décor : l\'autre structure facture ailleurs');

		$this->actAs($eUser);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doCreate', [
			'date' => (string)$eDate['id'],
			'commitment' => ['presence', 'cancel', 'conditions'],
			'structure' => '',
			'trainee' => \learning\DateEnrollment::FARMER,
		] + self::PERSONAL), 'la personne s\'inscrit en écrivant son adresse');

		$this->actAs($this->eUserAdmin);

		$eCustomer = $this->getSaleCustomer(\learning\DateEnrollmentLib::getByDateAndUser($eDate, $eUser));

		$this->assertEnrollmentAddress($eCustomer, \user\UserSetting::FR, 'le compte sans pays');
		$this->assertEquals(array_fill_keys(self::ADDRESS, NULL), $this->getAddress(\user\UserLib::getById($eUser['id'])), 'le compte ne reçoit ni adresse ni pays');
		$this->assertEquals($addressOther, $this->getAddress(\selling\CustomerLib::getById($eCustomerOther['id'])), 'la fiche de l\'autre structure reste intacte');

	}

	/**
	 * Une ligne remplie sans compte, puis rattachée à celui de la même adresse e-mail : la fiche du
	 * réseau prend son adresse avec le pays du compte, et le compte ne la reçoit jamais. Un compte qui
	 * a la sienne la garde, sur lui comme sur la fiche.
	 */
	public function testCustomerAddressAttached(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createCatalogDate();
		$eCountryForeign = \user\CountryLib::getByCode('BE');

		$eUser = $this->createUser('zztest.g203-rattachee@example.org');
		$eUser['deliveryCountry'] = $eCountryForeign;
		\user\UserLib::update($eUser, ['deliveryCountry']);

		$address = $this->getAddress(\user\UserLib::getById($eUser['id']));

		$this->assertEnrollmentAddress($this->getSaleCustomer($this->enrollAttached($eDate, $eUser)), $eCountryForeign['id'], 'le compte avec pays et sans adresse');
		$this->assertEquals($address, $this->getAddress(\user\UserLib::getById($eUser['id'])), 'le compte reste tel quel');

		$eUserAddressed = $this->createUser('zztest.g203-adresse@example.org');
		$eUserAddressed->merge(['deliveryStreet1' => '7 rue du Compte', 'deliveryPostcode' => '1000', 'deliveryCity' => 'Bruxelles', 'deliveryCountry' => $eCountryForeign]);
		\user\UserLib::update($eUserAddressed, ['deliveryStreet1', 'deliveryPostcode', 'deliveryCity', 'deliveryCountry']);

		$address = $this->getAddress(\user\UserLib::getById($eUserAddressed['id']));
		$this->assertEquals('7 rue du Compte', $address['deliveryStreet1'], 'décor : le compte a son adresse');

		$this->assertEquals($address, $this->getAddress($this->getSaleCustomer($this->enrollAttached($eDate, $eUserAddressed))), 'la fiche prend l\'adresse du compte, pas celle de la ligne');
		$this->assertEquals($address, $this->getAddress(\user\UserLib::getById($eUserAddressed['id'])), 'que le compte garde');

	}

	/**
	 * La fiche que le réseau tient déjà pour le compte ne prend l'adresse de l'inscription que si elle
	 * n'en porte aucune, ni de livraison ni de facturation, même incomplète, et si son pays est celui de
	 * l'adresse : le pays du compte, sinon celui des places du réseau.
	 */
	public function testCustomerAddressExisting(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createCatalogDate();
		$eStructure = \structure\Community::getLearningStructure(\structure\StructureLib::getById($this->eStructureNetwork['id']));

		$eCountryNone = new \user\Country();
		$eCountryFrance = \user\CountryLib::getByCode('FR');
		$eCountryForeign = \user\CountryLib::getByCode('BE');

		foreach([
			'livraison' => [$eCountryNone, $eCountryFrance, ['deliveryStreet1' => '4 rue de la Fiche', 'deliveryPostcode' => '26400', 'deliveryCity' => 'Crest'], FALSE],
			'facturation' => [$eCountryNone, $eCountryFrance, ['invoiceStreet1' => '5 rue du Siège', 'invoicePostcode' => '26400', 'invoiceCity' => 'Crest'], FALSE],
			'code postal seul' => [$eCountryNone, $eCountryFrance, ['deliveryPostcode' => '26400'], FALSE],
			'vide, compte sans pays' => [$eCountryNone, $eCountryFrance, [], TRUE],
			'vide, pays du compte' => [$eCountryForeign, $eCountryForeign, [], TRUE],
			'vide, autre pays que le réseau' => [$eCountryNone, $eCountryForeign, [], FALSE],
			'vide, autre pays que le compte' => [$eCountryForeign, $eCountryFrance, [], FALSE],
		] as $case => [$eCountryUser, $eCountryCustomer, $values, $filled]) {

			$eUser = $this->createPerson();

			if($eCountryUser->notEmpty()) {
				$eUser['deliveryCountry'] = $eCountryUser;
				\user\UserLib::update($eUser, ['deliveryCountry']);
			}

			$addressUser = $this->getAddress(\user\UserLib::getById($eUser['id']));

			$eCustomer = \selling\CustomerLib::createFromUser($eUser, $eStructure);
			$eCustomer->merge($values + ['deliveryCountry' => $eCountryCustomer, 'invoiceCountry' => $eCountryCustomer]);
			\selling\CustomerLib::update($eCustomer, array_merge(array_keys($values), ['deliveryCountry', 'invoiceCountry']));

			$address = $this->getAddress(\selling\CustomerLib::getById($eCustomer['id']));
			$this->assertEquals([], array_diff_assoc($values + ['deliveryCountry' => $eCountryCustomer['id']], $address), $case.', décor : la fiche porte ce que le cas demande');

			$eCustomerSale = $this->getSaleCustomer($this->enrollAttached($eDate, $eUser));

			$this->assertTrue($eCustomerSale->is($eCustomer), $case.', la vente reprend la fiche');

			if($filled) {
				$this->assertEnrollmentAddress($eCustomerSale, $eCountryCustomer['id'], $case);
			} else {
				$this->assertEquals($address, $this->getAddress($eCustomerSale), $case.', la fiche ne change pas');
			}

			$this->assertEquals($addressUser, $this->getAddress(\user\UserLib::getById($eUser['id'])), $case.', le compte non plus');

		}

	}

	/**
	 * Une personne sans compte : la fiche que sa vente crée prend son adresse. Celle que le réseau tient
	 * déjà sous l'adresse e-mail tapée, avec ou sans compte, ne reçoit rien, n'importe qui pouvant taper
	 * l'adresse d'un autre. Le réseau y écrit l'adresse après la vente, et la facture la lit.
	 */
	public function testCustomerAddressByEmail(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createCatalogDate();
		$eStructure = \structure\Community::getLearningStructure(\structure\StructureLib::getById($this->eStructureNetwork['id']));

		$this->assertEnrollmentAddress($this->getSaleCustomer($this->enrollPublic($eDate, 'zztest.g203-neuve@example.org')), \user\UserSetting::FR, 'la fiche créée par la vente');

		$eCustomerAccount = \selling\CustomerLib::createFromUser($this->createPerson(), $eStructure);

		$eCustomerEmail = \selling\CustomerLib::createFromUser(new \user\User([
			'type' => \user\User::PRIVATE, 'email' => 'zztest.g203-fiche@example.org', 'phone' => NULL, 'firstName' => 'Zztest', 'lastName' => 'Fiche',
			'deliveryStreet1' => NULL, 'deliveryStreet2' => NULL, 'deliveryPostcode' => NULL, 'deliveryCity' => NULL, 'deliveryCountry' => new \user\Country(),
		]), $eStructure);

		foreach(['fiche d\'un compte' => $eCustomerAccount, 'fiche sans compte' => $eCustomerEmail] as $case => $eCustomer) {

			$address = $this->getAddress(\selling\CustomerLib::getById($eCustomer['id']));
			$this->assertEquals(NULL, $address['deliveryCity'], $case.', décor : elle est vide');

			$eCustomerSale = $this->getSaleCustomer($this->enrollPublic($eDate, $eCustomer['email']));

			$this->assertTrue($eCustomerSale->is($eCustomer), $case.', la vente la reprend par l\'adresse e-mail');
			$this->assertEquals($address, $this->getAddress($eCustomerSale), $case.', elle reste vide');

			$eCustomerSale->merge(['deliveryStreet1' => '9 rue Saisie', 'deliveryPostcode' => '26400', 'deliveryCity' => 'Crest']);
			\selling\CustomerLib::update($eCustomerSale, ['deliveryStreet1', 'deliveryPostcode', 'deliveryCity']);

			$this->assertTrue(str_contains((string)\selling\CustomerLib::getById($eCustomer['id'])->getBestInvoiceAddress(), '9 rue Saisie'), $case.', la facture lit l\'adresse que le réseau écrit après la vente');

		}

	}

	/**
	 * Une date que la page publique et le panneau du membre ouvrent : hors du catalogue, la personne ne
	 * lit pas la formation.
	 */
	private function createCatalogDate(): \learning\Date {

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eCourse['catalog'] = \learning\Course::ACCEPTED;
		\learning\CourseLib::updateCatalog($eCourse);

		return $this->createDate($eCourse, 10);

	}

	private function enrollPublic(\learning\Date $eDate, string $email): \learning\DateEnrollment {

		$this->actAs(new \user\User());

		$data = $this->executeView('reseau/'.\structure\CommunityLib::getByStructure($this->eStructureNetwork)['fqn'].'/formations/'.$eDate['id'].'/:doCreate', [
			'firstName' => 'Zztest',
			'lastName' => 'Publique',
			'email' => $email,
			'structureName' => 'zzTest structure',
			'trainee' => \learning\DateEnrollment::FARMER,
			'commitment' => ['presence', 'cancel', 'conditions'],
		] + self::PERSONAL, 'POST');

		$this->actAs($this->eUserAdmin);

		$this->assertTrue($data instanceof \stdClass, 'décor : la page publique accepte l\'inscription');

		return \learning\DateEnrollment::model()
			->select(\learning\DateEnrollment::getSelection())
			->whereDate($eDate)
			->whereEmail($email)
			->get();

	}

	private function enrollAttached(\learning\Date $eDate, \user\User $eUser): \learning\DateEnrollment {

		$this->enrollPublic($eDate, $eUser['email']);

		\learning\DateEnrollmentLib::attachByUser($eUser);

		$eDateEnrollment = \learning\DateEnrollmentLib::getByDateAndUser($eDate, $eUser);
		$this->assertEquals(self::PERSONAL['deliveryCity'], $eDateEnrollment['deliveryCity'], 'décor : la ligne rattachée garde l\'adresse écrite');

		return $eDateEnrollment;

	}

	private function getSaleCustomer(\learning\DateEnrollment $eDateEnrollment): \selling\Customer {
		return \selling\CustomerLib::getById($this->createSale($eDateEnrollment)['customer']['id']);
	}

	private function getAddress(\user\User|\selling\Customer $e): array {
		return array_map(fn(mixed $value) => ($value instanceof \user\Country) ? ($value->empty() ? NULL : $value['id']) : $value, $e->extracts(self::ADDRESS));
	}

	private function assertEnrollmentAddress(\selling\Customer $eCustomer, int $country, string $message): void {

		$this->assertEquals(
			[self::PERSONAL['deliveryStreet1'], self::PERSONAL['deliveryPostcode'], self::PERSONAL['deliveryCity'], $country],
			[$eCustomer['deliveryStreet1'], $eCustomer['deliveryPostcode'], $eCustomer['deliveryCity'], $eCustomer['deliveryCountry']['id']],
			$message.' : la fiche du réseau porte l\'adresse de l\'inscription'
		);
		$this->assertTrue(str_contains((string)$eCustomer->getBestInvoiceAddress(), self::PERSONAL['deliveryStreet1']), $message.' : et la facture la lit');

	}

	/**
	 * La classe du gabarit que la route donne à sa vue, ou le nom de l'action levée à la place, forme
	 * de `structure\CommunityTemplateRouteTest::getHomeTemplate()` : une vue qui ne garde que le
	 * gabarit reçu de `CommunityAction::render()`.
	 */
	private function getTemplate(string $path): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], [], []];

		// Ce que le démarrage de l'application pose avant toute page (`main/Lime.s.php`), et que
		// `Page::execute()` ne rejoue pas.
		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();

		$view = new class(NULL, fn() => NULL) extends \View {

			public string $template = '';

			public function getContentType(): string {
				return 'text/html';
			}

			public function render(\stdClass $data, ?\Template $template = NULL): void {
				$this->template = ($template === NULL) ? '' : get_class($template);
			}

		};

		try {
			\Page::execute(\Route::getCompatiblePages($path), $data);
			return 'aucune action';
		} catch(\CommunityAction $action) {
			$action->render($view);
			return $view->template;
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	/**
	 * La vente que le paiement en ligne fabrique pour la place (`getPaymentUrl()`), sans le lien
	 * Stripe qui la suit : la méthode est privée, appelée telle quelle pour ne pas en écrire une copie.
	 * La ligne se relit avec la sélection que `getPaymentUrl()` lui donne, et son prix se pose en
	 * mémoire, la date du décor étant gratuite.
	 */
	private function createSale(\learning\DateEnrollment $eDateEnrollment): \selling\Sale {

		$eDateEnrollment = \learning\DateEnrollment::model()
			->select(\learning\DateEnrollment::getSelection() + [
				'date' => ['seats', 'startAt', 'course' => ['name', 'community']]
			])
			->whereId($eDateEnrollment)
			->get();

		$eDateEnrollment['price'] = 45.0;

		$eStructure = \structure\StructureLib::getById($this->eStructureNetwork['id']);

		$eSale = new \ReflectionMethod(DateEnrollmentSaleLib::class, 'createSale')->invoke(NULL, $eDateEnrollment, $eStructure);

		return \selling\SaleLib::getById($eSale['id']);

	}

}
?>
