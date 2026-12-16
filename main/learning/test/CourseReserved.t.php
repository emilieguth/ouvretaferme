<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * L'inscription soumise à abonnement, réglée dans « Prix et financement » (`Course::reserved`, lots
 * G152 et G168) : « Non », « Oui, Pilotage ou Gestion » et « Oui, Pilotage » posent le bit qui leur
 * répond dans `checks` et retirent l'autre, vident le prix abonné quoi que poste son champ, laissent
 * les prix tels quels, et se refusent hors du réseau de `LearningSetting::$structureSubscription`.
 *
 * Le réseau du décor tient le rôle du réseau de Ouvretaferme le temps de chaque méthode. Sans le package
 * subscription, comme dans la copie publique du dépôt, aucun réseau n'est désigné : le « Oui » se refuse
 * comme hors du réseau, et les cas qui posent une réservation s'arrêtent sur ce refus.
 *
 * Lancement : dev/test package=learning file=CourseReserved
 */
class CourseReservedTest extends LearningDateFixtureTest {

	private ?int $structureSubscriptionInitial;

	public function setUp(): void {

		parent::setUp();

		$this->structureSubscriptionInitial = LearningSetting::$structureSubscription;
		LearningSetting::$structureSubscription = self::COMMUNITY_NETWORK;

	}

	public function tearDown(): void {

		LearningSetting::$structureSubscription = $this->structureSubscriptionInitial;

		parent::tearDown();

	}

	private function updatePrice(Course $eCourse, array $input): array {

		return $this->executePage('learning/course:doUpdatePrice', $input + [
			'id' => (string)$eCourse['id'],
			'priceFunded' => '',
			'price' => '',
			'fundingNote' => '',
		]);

	}

	/**
	 * Une formation du décor qui pose déjà un critère de comptabilité, que la réservation ne doit pas
	 * toucher.
	 */
	private function seedCourseChecked(): Course {

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdateChecks', [
			'id' => (string)$eCourse['id'],
			'checks' => [Course::HAS_ACCOUNTING],
		]), 'décor : un critère de comptabilité');

		return $this->getCourse($eCourse['id']);

	}

	/**
	 * Sans le package subscription, le réseau désigné refuse le « Oui » comme un autre réseau.
	 */
	private function assertSubscriptionPackage(Course $eCourse): bool {

		if(\structure\StructureSetting::hasSubscriptionPackage()) {
			return TRUE;
		}

		$this->assertEquals([\FailAction::class, 'Course::reserved.network'], $this->updatePrice($eCourse, ['reserved' => (string)Course::HAS_SUBSCRIPTION, 'paid' => '1', 'price' => '30']), 'sans le package subscription, la réservation se refuse');
		$this->assertEquals(Course::HAS_ACCOUNTING, $this->getCourse($eCourse['id'])['checks']->get(), 'sans le package subscription, rien n\'est écrit');

		return FALSE;

	}

	/**
	 * Le panneau du réseau désigné montre le champ, sur la valeur de la formation.
	 */
	public function testPanel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedCourseChecked();

		if($this->assertSubscriptionPackage($eCourse) === FALSE) {
			return;
		}

		$this->executePage('learning/course:updatePrice', ['id' => (string)$eCourse['id']], 'GET', data: $data);
		$this->assertTrue($data->e['acceptSubscriptionCheck'], 'le réseau désigné voit le champ');
		$this->assertEquals(0, $data->e['reserved'], '« Non » sur une formation qui n\'est pas réservée');

		foreach([Course::HAS_SUBSCRIPTION_MANAGEMENT, Course::HAS_SUBSCRIPTION] as $reserved) {

			$this->updatePrice($eCourse, ['reserved' => (string)$reserved, 'paid' => '1', 'price' => '30']);

			$this->executePage('learning/course:updatePrice', ['id' => (string)$eCourse['id']], 'GET', data: $data);
			$this->assertEquals($reserved, $data->e['reserved'], 'la valeur de la formation réservée, '.$reserved);

		}

		LearningSetting::$structureSubscription = NULL;

		$this->executePage('learning/course:updatePrice', ['id' => (string)$eCourse['id']], 'GET', data: $data);
		$this->assertFalse($data->e['acceptSubscriptionCheck'], 'un autre réseau ne voit pas le champ');

	}

	/**
	 * Chaque « Oui » sur une formation payante : son bit est posé à côté des autres critères, l'autre
	 * retiré, les deux prix s'écrivent tels quels, et le prix abonné posté par le champ masqué
	 * s'écrit vide (R4).
	 */
	public function testReserved(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedCourseChecked();

		if($this->assertSubscriptionPackage($eCourse) === FALSE) {
			return;
		}

		$cases = [
			Course::HAS_SUBSCRIPTION_MANAGEMENT => 'Oui, Pilotage ou Gestion',
			Course::HAS_SUBSCRIPTION => 'Oui, Pilotage',
		];

		foreach($cases as $reserved => $label) {

			$this->assertEquals([\ReloadAction::class, NULL], $this->updatePrice($eCourse, ['reserved' => (string)$reserved, 'paid' => '1', 'priceFunded' => '210', 'price' => '30', 'priceSubscribed' => '20']), $label);

			$eCourse = $this->getCourse($eCourse['id']);

			$this->assertEquals($reserved | Course::HAS_ACCOUNTING, $eCourse['checks']->get(), $label.' : son bit est posé, l\'autre retiré, le critère de comptabilité reste');
			$this->assertEquals($reserved, $eCourse->getSubscriptionCheck(), $label.' : la formation est réservée');
			$this->assertEquals([210.0, 30.0], [$eCourse['priceFunded'], $eCourse['price']], $label.' : les deux prix restent');
			$this->assertEquals(NULL, $eCourse['priceSubscribed'], $label.' : le prix abonné s\'écrit vide');

		}

	}

	/**
	 * Une valeur hors des trois, ou un tableau, se refuse, et rien ne s'écrit.
	 */
	public function testReservedInvalid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedCourseChecked();

		$this->assertEquals([\FailAction::class, 'Course::reserved.cast'], $this->updatePrice($eCourse, ['reserved' => '1', 'paid' => '1', 'price' => '30']), 'l\'ancienne valeur de la case');
		$this->assertEquals([\FailAction::class, 'Course::reserved.cast'], $this->updatePrice($eCourse, ['reserved' => (string)(Course::HAS_SUBSCRIPTION | Course::HAS_SUBSCRIPTION_MANAGEMENT), 'paid' => '1', 'price' => '30']), 'les deux bits ensemble');
		$this->assertEquals([\FailAction::class, 'Course::reserved.cast'], $this->updatePrice($eCourse, ['reserved' => [(string)Course::HAS_SUBSCRIPTION], 'paid' => '1', 'price' => '30']), 'un tableau forgé');
		$this->assertEquals(Course::HAS_ACCOUNTING, $this->getCourse($eCourse['id'])['checks']->get(), 'rien n\'est écrit');

	}

	/**
	 * Deux bits posés ensemble, par une écriture directe en base, valent Pilotage, le plus strict.
	 */
	public function testBothBits(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedCourseChecked();

		// Sans build() : le panneau ne pose jamais les deux bits, c'est l'écriture directe que le cas éprouve.
		Course::model()->update($eCourse, ['checks' => Course::HAS_SUBSCRIPTION | Course::HAS_SUBSCRIPTION_MANAGEMENT]);

		$eCourse = $this->getCourse($eCourse['id']);

		$this->assertEquals(Course::HAS_SUBSCRIPTION, $eCourse->getSubscriptionCheck(), 'Pilotage');
		$this->assertEquals(CourseUi::getChecksConditions(new \Set(Course::HAS_SUBSCRIPTION)), CourseUi::getChecksConditions($eCourse['checks']), 'la condition dite est celle de Pilotage seul');

	}

	/**
	 * « Qui peut s'inscrire » ne poste pas les bits de l'abonnement, et les garde.
	 */
	public function testChecksKeepReserved(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedCourseChecked();

		if($this->assertSubscriptionPackage($eCourse) === FALSE) {
			return;
		}

		foreach([Course::HAS_SUBSCRIPTION_MANAGEMENT, Course::HAS_SUBSCRIPTION] as $reserved) {

			$this->updatePrice($eCourse, ['reserved' => (string)$reserved, 'paid' => '1', 'price' => '30']);

			$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdateChecks', [
				'id' => (string)$eCourse['id'],
				'checks' => [Course::HAS_VAT],
			]), 'les critères changés');

			$this->assertEquals($reserved | Course::HAS_VAT, $this->getCourse($eCourse['id'])['checks']->get(), 'le bit de l\'abonnement reste, '.$reserved);

		}

	}

	/**
	 * Cochée, « Formation payante » à oui demande toujours au moins un montant, et rien ne s'écrit.
	 */
	public function testReservedWithoutAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedCourseChecked();

		if($this->assertSubscriptionPackage($eCourse) === FALSE) {
			return;
		}

		$this->assertEquals([\FailAction::class, 'Course::price.amount'], $this->updatePrice($eCourse, ['reserved' => (string)Course::HAS_SUBSCRIPTION, 'paid' => '1']), 'oui sans montant');
		$this->assertEquals(Course::HAS_ACCOUNTING, $this->getCourse($eCourse['id'])['checks']->get(), 'la réservation ne s\'écrit pas');

	}

	/**
	 * « Non », ou le champ absent, retire le bit, les autres critères restent, et le prix abonné se
	 * règle de nouveau (R4).
	 */
	public function testUnreserved(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedCourseChecked();

		if($this->assertSubscriptionPackage($eCourse) === FALSE) {
			return;
		}

		foreach([['reserved' => '0'], []] as $posted) {

			$this->updatePrice($eCourse, ['reserved' => (string)Course::HAS_SUBSCRIPTION_MANAGEMENT, 'paid' => '1', 'price' => '30']);
			$this->assertTrue($this->getCourse($eCourse['id'])->hasSubscriptionCheck(), 'décor : réservée');

			$label = ($posted === []) ? 'absent' : '« Non »';

			$this->assertEquals([\ReloadAction::class, NULL], $this->updatePrice($eCourse, $posted + ['paid' => '1', 'price' => '30', 'priceSubscribed' => '20']), $label);

			$eCourse = $this->getCourse($eCourse['id']);

			$this->assertEquals(Course::HAS_ACCOUNTING, $eCourse['checks']->get(), $label.' : le bit se retire, le critère de comptabilité reste');
			$this->assertEquals(20.0, $eCourse['priceSubscribed'], $label.' : le prix abonné s\'écrit');

		}

	}

	/**
	 * Hors du réseau désigné, un « Oui » posté par un POST forgé se refuse, et rien ne s'écrit.
	 */
	public function testNetwork(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedCourseChecked();

		LearningSetting::$structureSubscription = NULL;

		$this->assertEquals([\FailAction::class, 'Course::reserved.network'], $this->updatePrice($eCourse, ['reserved' => (string)Course::HAS_SUBSCRIPTION_MANAGEMENT, 'paid' => '1', 'price' => '30']), 'refusée sur un autre réseau');
		$this->assertEquals(Course::HAS_ACCOUNTING, $this->getCourse($eCourse['id'])['checks']->get(), 'rien n\'est écrit');

		$eCourseOnline = $this->getCourse($this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::ONLINE)['id']);

		LearningSetting::$structureSubscription = self::COMMUNITY_NETWORK;

		$this->assertFalse($eCourseOnline->acceptSubscriptionCheck(), 'une formation en ligne du réseau désigné ne la règle pas');
		$this->assertEquals([\FailAction::class, 'Course::reserved.network'], $this->updatePrice($eCourseOnline, ['reserved' => (string)Course::HAS_SUBSCRIPTION, 'paid' => '1', 'price' => '30']), 'et la refuse');

	}

}
?>
