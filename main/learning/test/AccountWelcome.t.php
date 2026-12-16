<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * L'e-mail de bienvenue d'un compte créé pour se former (chantier e-learning, lot
 * bienvenue-apprenant, variante B de la planche) : la formation d'où vient le compte, ou les
 * « Premiers pas » quand il vient du catalogue, et la vérification de l'adresse.
 *
 * La porte des formations envoie cet e-mail elle-même après la création : elle pose `sendMail` à
 * faux, et l'observateur de `signUpCreate` n'envoie alors pas l'e-mail des autres inscriptions.
 * Toute autre inscription, /inscription comme la boutique, garde le défaut que pose
 * `SignUpLib::create()`.
 *
 * Aucun e-mail n'est écrit : en dev, `SendLib` n'écrit rien pour une adresse hors de
 * `MailSetting::$devSendOnly`, et les comptes sont en `example.org`. Le choix de l'e-mail ne se
 * voit donc pas dans `mailEmail` ; il se prouve par ce qui le décide, `sendMail` après la création,
 * et par le contenu que rend `AccountLib::getSignUpMail()`.
 */
class AccountWelcomeTest extends LearningDateFixtureTest {

	public function tearDown(): void {

		\user\ThrottleLib::clear('sign-up-ip', getIp());

		parent::tearDown();

	}

	/**
	 * Les deux portes des formations, depuis une formation et depuis le catalogue.
	 */
	public function testLearningDoor(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$mail = $this->getLastMail();

		$eCourse = $this->seedAccount();

		foreach([
			'zztest.bienvenue-formation@example.org' => $eCourse,
			'zztest.bienvenue-catalogue@example.org' => new Course(),
		] as $email => $eCourseDoor) {

			$this->actAs(new \user\User());

			$input = $this->getInput($email);

			if($eCourseDoor->notEmpty()) {
				$input['course'] = $eCourseDoor['id'];
			}

			$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('learning/account:doCreate', $input, data: $data), $email.', le compte se crée');

			$this->actAs($this->eUserAdmin);

			$this->assertTrue($data->eUser->offsetExists('sendMail') and $data->eUser['sendMail'] === FALSE, $email.', l\'e-mail des autres inscriptions ne part pas');
			$this->assertEquals($eCourseDoor->empty() ? NULL : $eCourseDoor['id'], $data->eCourse->empty() ? NULL : $data->eCourse['id'], $email.', l\'e-mail de learning part avec la formation de la porte');

		}

		$this->assertEquals($mail, $this->getLastMail(), 'aucun e-mail écrit en base');

	}

	/**
	 * /inscription et la boutique gardent l'e-mail des autres inscriptions.
	 */
	public function testOtherDoors(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$mail = $this->getLastMail();

		$this->actAs(new \user\User());

		// /inscription, comme `signUp.p.php` : l'élément de `getNew()`, un rôle choisi.
		$eUserSignUp = \user\UserLib::getNew();
		$eUserSignUp['roleCustomer'] = TRUE;
		$eUserSignUp['type'] = \user\User::PRIVATE;

		$fw = new \FailWatch();

		\user\SignUpLib::createBasic($eUserSignUp, $this->getInput('zztest.bienvenue-inscription@example.org'));

		$this->assertEquals([], $this->getFails($fw), '/inscription crée le compte');
		$this->assertTrue($eUserSignUp->offsetExists('sendMail') and $eUserSignUp['sendMail'] === TRUE, '/inscription garde l\'e-mail des autres inscriptions');

		// La boutique, comme `shop/page/public.p.php` : l'élément de `ShopLib::getUser()`, qui ne
		// passe pas par `getNew()`, et le mot de passe saisi à la commande.
		$eUserShop = \shop\ShopLib::getUser();

		$postInitial = $_POST;
		$_POST = $this->getInput('zztest.bienvenue-boutique@example.org') + ['phone' => '0600000000'];

		$fw = new \FailWatch();

		try {
			\shop\ShopLib::createUser($eUserShop, new \selling\Sale());
		} finally {
			$_POST = $postInitial;
		}

		$this->actAs($this->eUserAdmin);

		$this->assertEquals([], $this->getFails($fw), 'la boutique crée le compte et passe signUpCreate');
		$this->assertTrue($eUserShop->offsetExists('id'), 'le compte de la boutique existe');
		$this->assertTrue($eUserShop->offsetExists('sendMail') and $eUserShop['sendMail'] === TRUE, 'la boutique garde l\'e-mail des autres inscriptions');

		$this->assertEquals($mail, $this->getLastMail(), 'aucun e-mail écrit en base');

	}

	public function testCourse(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedAccount();
		$eUser = $this->createUser('zztest.bienvenue-rendu@example.org');

		[$subject, $text, $html] = AccountLib::getSignUpMail($eUser, $eCourse);

		$cCourse = new \Collection([$eCourse['id'] => $this->getCourse($eCourse['id'])]);
		CourseLib::fillCounts($cCourse);
		$volume = CourseUi::getVolume($cCourse->first());

		$url = \Lime::getUrl().CourseUi::url($eCourse);

		$this->assertTrue($volume !== NULL, 'le décor porte une leçon estimée');
		$this->assertTrue(str_contains($subject, 'zzTest formation'), 'le sujet nomme la formation : '.$subject);
		$this->assertTrue(str_contains($html, s("Retrouver la formation")), 'le bouton');
		$this->assertTrue(str_contains($html, 'href="'.encode($url).'"'), 'le bouton mène à la fiche');
		$this->assertTrue(str_contains($text, $url), 'la fiche dans le corps texte');
		$this->assertTrue(str_contains($html, $volume), 'la durée : '.$volume);
		$this->assertTrue(str_contains($text, '- '.s("Durée").' : '), 'la durée dans le corps texte');
		$this->assertTrue(str_contains($text, 'Une formation du décor de test.'), 'le résumé');
		$this->assertTrue(str_contains($html, encode(\user\UserUi::getVerifyLink($eUser))), 'le lien de vérification');
		$this->assertTrue(str_contains($text, \user\UserUi::getVerifyLink($eUser)), 'le lien de vérification dans le corps texte');
		$this->assertTrue(str_contains($text, s("Mes formations").' : '.\Lime::getUrl().'/mes-formations'."\n"), 'Mes formations, son adresse en fin de ligne');
		$this->assertFalse(str_contains($text, '<'), 'aucune balise dans le corps texte');
		$this->assertFalse(str_contains($html.$text, 'producteurs locaux'), 'rien de l\'e-mail des comptes sans rôle');

	}

	public function testCourseBare(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::ACCEPTED, classified: FALSE);
		$eUser = $this->createUser('zztest.bienvenue-nue@example.org');

		[, $text, $html] = AccountLib::getSignUpMail($eUser, $eCourse);

		$this->assertTrue($eCourse['summary'] === NULL, 'le décor n\'a pas de résumé');
		$this->assertFalse(str_contains($text, s("Durée")), 'pas de durée sans leçon');
		$this->assertFalse(str_contains($html, '<p></p>'), 'pas de paragraphe vide');
		$this->assertTrue(str_contains($html, s("Retrouver la formation")), 'le bouton reste');

	}

	public function testCatalog(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eUser = $this->createUser('zztest.bienvenue-catalogue-rendu@example.org');

		$cCourseFeatured = new \Collection();

		foreach(['zzTest premier pas un', 'zzTest premier pas deux'] as $name) {

			$eCourse = $this->seedAccount();
			$eCourse['name'] = $name;
			CourseLib::update($eCourse, ['name']);

			$cCourseFeatured[$eCourse['id']] = $this->getCourse($eCourse['id']);

		}

		CourseLib::fillCounts($cCourseFeatured);

		[$subject, $text, $html] = new AccountUi()->getSignUpMail($eUser, new Course(), $cCourseFeatured);

		$this->assertTrue(str_contains($subject, 'zzTest'), 'le prénom dans le sujet : '.$subject);
		$this->assertTrue(str_contains($text, s("Premiers pas")), 'les Premiers pas');

		foreach($cCourseFeatured as $eCourse) {
			$this->assertTrue(str_contains($text, $eCourse['name']."\n"), 'le nom de la formation dans le corps texte : '.$eCourse['name']);
			$this->assertTrue(str_contains($text, \Lime::getUrl().CourseUi::url($eCourse)), 'son adresse dans le corps texte');
		}

		$this->assertTrue(str_contains($text, \Lime::getUrl().'/formations'), 'le catalogue');
		$this->assertTrue(str_contains($text, \user\UserUi::getVerifyLink($eUser)), 'le lien de vérification');
		$this->assertFalse(str_contains($text, '<'), 'aucune balise dans le corps texte');

	}

	public function testCatalogEmpty(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eUser = $this->createUser('zztest.bienvenue-catalogue-vide@example.org');

		[, $text, $html] = new AccountUi()->getSignUpMail($eUser, new Course(), new \Collection());

		$this->assertFalse(str_contains($text, s("Premiers pas")), 'pas de Premiers pas sans formation à la une');
		$this->assertTrue(str_contains($html, 'href="'.\Lime::getUrl().'/formations"'), 'le catalogue reste dans le texte du titre');

	}

	/**
	 * Les « Premiers pas » de l'e-mail suivent le catalogue : une formation à la une d'un réseau qui
	 * a éteint ses formations n'y est plus, son lien ne menant nulle part, et y revient au rallumage
	 * sans que l'équipe la choisisse de nouveau.
	 */
	public function testCatalogLearningOff(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eUser = $this->createUser('zztest.bienvenue-catalogue-eteint@example.org');

		$eCourse = $this->seedAccount();

		$eCourse['featured'] = TRUE;
		CourseLib::updateFeatured($eCourse);

		$this->assertTrue(CourseLib::getFeatured()->offsetExists($eCourse['id']), 'allumé, la formation est à la une');

		[, $text] = AccountLib::getSignUpMail($eUser, new Course());

		$this->assertTrue(str_contains($text, \Lime::getUrl().CourseUi::url($eCourse)), 'et dans l\'e-mail');

		$this->setLearning(FALSE);

		$this->assertFalse(CourseLib::getFeatured()->offsetExists($eCourse['id']), 'éteint, elle n\'est plus à la une');
		$this->assertTrue($this->getCourse($eCourse['id'])['featured'], 'sans perdre sa place');

		[, $text] = AccountLib::getSignUpMail($eUser, new Course());

		$this->assertFalse(str_contains($text, \Lime::getUrl().CourseUi::url($eCourse)), 'ni dans l\'e-mail');

		$this->setLearning(TRUE);

		$this->assertTrue(CourseLib::getFeatured()->offsetExists($eCourse['id']), 'rallumé, elle y revient');

	}

	/**
	 * Une formation en ligne du réseau, retenue au catalogue, avec une leçon estimée : celle que le
	 * visiteur ne lit qu'avec un compte, comme dans `AccountCreate.t.php`.
	 */
	private function seedAccount(): Course {

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::ACCEPTED, type: Course::ONLINE);

		$eCourse['open'] = FALSE;
		CourseLib::update($eCourse, ['open']);

		$this->createLesson($this->createChapter($eCourse, 'zzTest module'), 'zzTest leçon', 10);

		return $this->getCourse($eCourse['id']);

	}

	/**
	 * Par le Lib, sans `build()` : l'étape `enrolled` refuserait d'éteindre un réseau du décor qui
	 * porte des inscriptions, et le test ne juge que ce que l'extinction retire.
	 */
	private function setLearning(bool $value): void {

		$eFeature = \structure\FeatureLib::readByStructure($this->eStructureNetwork);
		$eFeature['hasCommunityLearning'] = $value;

		\structure\FeatureLib::update($eFeature, ['hasCommunityLearning']);

		$this->forgetMemoization();

	}

	private function getInput(string $email): array {

		return [
			'type' => \user\User::PRIVATE,
			'firstName' => 'zzTest',
			'lastName' => 'Bienvenue',
			'email' => $email,
			'deliveryCountry' => \user\CountryLib::getByCode('FR')['id'],
			'password' => 'zzTest-mot-de-passe',
			'tos' => '1'
		];

	}

}
?>
