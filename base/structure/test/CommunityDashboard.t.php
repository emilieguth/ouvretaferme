<?php
namespace structure;

/**
 * Le tableau de bord d'un groupe (`/groupe/{id}`) ne lit que les tuiles d'une fonctionnalité allumée,
 * et l'adhérent n'y reçoit que ce qui le concerne : les collectes avec ses seules réponses, jamais le
 * décompte des autres fermes, ni un nom de stagiaire, ni une invitation, ni la file « À faire » de
 * l'équipe.
 *
 * Le décor est celui de `FixtureLib` : le réseau G3, son conseiller et l'administrateur de F1,
 * qui en est adhérent.
 *
 * Lancement : dev/test package=structure file=CommunityDashboard
 */
class CommunityDashboardTest extends \dev\TransactionTest {

	const STAFF = 'decor.g3.conseiller@example.org';
	const MEMBER = 'decor.f1.admin@example.org';

	private \user\User $eUserInitial;

	protected function getTransactionModel(): \ModuleModel {
		return Structure::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();

	}

	public function tearDown(): void {

		parent::tearDown();

		\user\ConnectionLib::setOnline($this->eUserInitial);
		$this->forgetMemoization();

	}

	public function testPageReadsForStaffOnly(): void {

		$eStructure = StructureLib::getById(FixtureLib::G3);
		$eUserStaff = $this->getUser(self::STAFF);
		$eUserMember = $this->getUser(self::MEMBER);

		if($this->assertDecorPresent($eStructure->notEmpty() and $eUserStaff->notEmpty() and $eUserMember->notEmpty(), 'le réseau G3, son conseiller et l\'administrateur de F1 du décor') === FALSE) {
			return;
		}

		$this->setFeature($eStructure, 'hasQuotation', TRUE);

		// Construite sans `build()`, qui vérifierait le nom et la date de fin postés : le décor pose
		// des valeurs que le formulaire accepterait, et rien n'est posté ici.
		$eCollect = new \quotation\Collect([
			'community' => $eStructure,
			'name' => 'zzTest tableau de bord',
			'endsAt' => date('Y-m-d', \Clock::shift('+10 days')),
		]);

		\quotation\CollectLib::create($eCollect);

		// Écrit hors du Lib : la demande aux fermes (`CollectLib::request()`) met ses e-mails en file,
		// et le test ne veut de la demande que sa date, celle qui rend la collecte visible de l'équipe.
		\quotation\Collect::model()->update($eCollect, ['requestedAt' => \Clock::datetime()]);

		$eDateEnrollment = $this->seedEnrollment($eStructure, $eUserStaff, $eUserMember);

		$data = $this->callDashboard($eStructure, $eUserStaff);

		if($this->assertDecorPresent(
			$data->cCollectOpen->offsetExists($eCollect['id']) and in_array($eDateEnrollment['id'], $data->cEnrollmentLast->getIds()),
			'le conseiller lit la collecte en cours et l\'inscription du décor'
		) === FALSE) {
			return;
		}

		// L'accueil de l'équipe lit sa file « À faire » sur les mêmes dates que la tuile des formations,
		// et le conseiller, qui ne gère pas le réseau, n'y reçoit pas la ligne des invitations.
		$this->assertTrue(is_array($data->todo) and is_array($data->today), 'le conseiller reçoit la date du jour et la file « À faire »');
		$this->assertEquals($data->requested, ($data->todo['requested'] === NULL) ? 0 : $data->todo['requested']['count'], 'qui compte les demandes à confirmer comme la tuile des formations');
		$this->assertTrue($data->todo['invites'] === NULL, 'sans la ligne des invitations, réservée à l\'administrateur');

		// Le graphique de la tuile porte toutes les dates à venir, la liste dessous les premières, et le
		// chiffre de la tuile les compte comme l'onglet des dates.
		$this->assertEquals(\learning\DateLib::countUpcomingByCommunity($eStructure), $data->cDateChart->count(), 'le graphique porte toutes les dates à venir');
		$this->assertEquals($data->cDateChart->count(), $data->datesUpcoming, 'que le chiffre de la tuile compte');
		$this->assertEquals(array_slice($data->cDateChart->getIds(), 0, \learning\DateLib::DASHBOARD_MAX), $data->cDateUpcoming->getIds(), 'la liste en reprend les premières, dans le même ordre');

		$data = $this->callDashboard($eStructure, $eUserMember);

		// Sans cette preuve, une page qui refuserait l'adhérent rendrait les mêmes collections vides.
		if($this->assertDecorPresent(property_exists($data, 'farms'), 'l\'adhérent atteint le tableau de bord, qui lui compte ses fermes') === FALSE) {
			return;
		}

		$this->assertEquals([], $data->cCollectOpen->find(fn(\quotation\Collect $e) => $e->offsetExists('answers'))->getIds(), 'un adhérent ne reçoit le décompte d\'aucune collecte');
		$this->assertEquals(0, $data->cEnrollmentLast->count(), 'ni aucune inscription');
		$this->assertEquals(0, $data->cInvite->count(), 'ni aucune invitation');
		$this->assertEquals([0, 0, 0], [$data->cDateUpcoming->count(), $data->datesUpcoming, $data->requested], 'ni les dates de l\'équipe, ni ses demandes à confirmer');
		$this->assertEquals(0, $data->cDateChart->count(), 'ni leur graphique');
		$this->assertTrue($data->todo === NULL, 'ni la file « À faire » de l\'équipe, sa vue restant celle d\'avant');

		$this->setFeature($eStructure, 'hasQuotation', FALSE);

		$data = $this->callDashboard($eStructure, $eUserStaff);

		$this->assertEquals(0, $data->cCollectOpen->count(), 'relevés de prix éteints, le conseiller ne lit plus de collecte');
		$this->assertTrue(in_array($eDateEnrollment['id'], $data->cEnrollmentLast->getIds()), 'et lit toujours les inscriptions');

		$this->setFeature($eStructure, 'hasCommunityLearning', FALSE);

		$data = $this->callDashboard($eStructure, $eUserStaff);

		$this->assertEquals(0, $data->cEnrollmentLast->count(), 'formations éteintes, il ne lit plus d\'inscription');

	}

	/**
	 * Une formation publiée du réseau, une date à venir et la demande d'inscription de `$eUser`,
	 * écrites au nom de `$eUserStaff`.
	 */
	private function seedEnrollment(Structure $eStructure, \user\User $eUserStaff, \user\User $eUser): \learning\DateEnrollment {

		\user\ConnectionLib::setOnline($eUserStaff);
		$this->forgetMemoization();

		$eCourse = \learning\CourseLib::getCreateElement($eStructure, \learning\Course::ONSITE);

		$fw = new \FailWatch();

		$eCourse->build(\learning\CourseLib::getPropertiesCreate(), ['name' => 'zzTest tableau de bord', 'type' => \learning\Course::ONSITE], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('formation refusée : '.json_encode($fw->get())));

		\learning\CourseLib::create($eCourse);

		$eCourse = \learning\Course::model()->select(\learning\Course::getSelection())->whereId($eCourse['id'])->get();

		// Posé sans `build()`, donc sans l'étape `Course::status.classified` : le décor veut une
		// formation publiée sans lui écrire de leçon, ce que le produit refuse.
		$eCourse['status'] = \learning\Course::PUBLISHED;
		\learning\CourseLib::update($eCourse, ['status']);

		$eCourse = \learning\Course::model()->select(\learning\Course::getSelection())->whereId($eCourse['id'])->get();

		$eDate = new \learning\Date(['course' => $eCourse]);

		$fw = new \FailWatch();

		$eDate->build(\learning\DateLib::getPropertiesCreate(), [
			'sequences' => ['0'],
			'startAt' => ['0' => ['date' => date('Y-m-d', \Clock::shift('+10 days')), 'time' => '09:00']],
			'endAt' => ['0' => ['time' => '17:00']],
			'mode' => ['0' => $eCourse->getDefaultSequence()['mode']],
			'place' => ['0' => 'Salle des fêtes, Crest'],
			'link' => '',
			'seats' => '',
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('date refusée : '.json_encode($fw->get())));

		\learning\DateLib::create($eDate);

		$eDate = \learning\DateLib::getById($eDate['id']);

		// Posée sans `build()`, qui vérifierait le statut du stagiaire et son engagement postés : le
		// décor écrit une valeur de l'enum et l'heure de l'horloge, rien n'est posté ici.
		$eDateEnrollment = \learning\DateEnrollmentLib::getCreateElement($eDate, $eUser);
		$eDateEnrollment['structure'] = new Structure();
		$eDateEnrollment['trainee'] = \learning\DateEnrollment::FARMER;
		$eDateEnrollment['committedAt'] = \Clock::datetime();

		\learning\DateEnrollmentLib::create($eDateEnrollment);

		return \learning\DateEnrollmentLib::getByDateAndUser($eDate, $eUser);

	}

	/**
	 * La route du tableau de bord jouée comme `HttpRoute` la résout, au nom de `$eUser`, forme de
	 * `CommunityAddressTest::callRoute()`. Rend ce que la page a posé avant de lever sa vue.
	 */
	private function callDashboard(Structure $eStructure, \user\User $eUser): \stdClass {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($eUser);
		$this->forgetMemoization();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], [], []];

		$data = new \stdClass();
		$data->eUserOnline = $eUser;

		// Une page qui refuse le lecteur ne pose pas ces collections : vides, elles disent le refus.
		$data->cCollectOpen = new \Collection();
		$data->cEnrollmentLast = new \Collection();
		$data->cInvite = new \Collection();
		$data->cDateUpcoming = new \Collection();
		$data->cDateChart = new \Collection();
		$data->datesUpcoming = 0;
		$data->requested = 0;
		$data->today = NULL;
		$data->todo = NULL;

		try {
			\Page::execute(\Route::getCompatiblePages('groupe/'.$eStructure['id']), $data);
		} catch(\Action) {
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			$this->forgetMemoization();
		}

		return $data;

	}

	private function setFeature(Structure $eStructure, string $feature, bool $on): void {

		$eFeature = FeatureLib::readByStructure($eStructure);
		// Posé sans `build()`, qui ne vérifierait qu'un booléen : la valeur en est un par sa signature.
		$eFeature[$feature] = $on;

		FeatureLib::update($eFeature, [$feature]);

		$this->forgetMemoization();

	}

	private function getUser(string $email): \user\User {
		return \user\User::model()->select(\user\User::getSelection())->whereEmail($email)->get();
	}

	/**
	 * La structure connectée et les rôles du membre se mémoïsent dans le processus : chaque statique
	 * reprend sa valeur de départ, comme dans `CommunityAddressTest::forgetMemoization()`.
	 */
	private function forgetMemoization(): void {

		foreach([Structure::class, ConfigurationLib::class, FeatureLib::class, MemberLib::class] as $class) {

			foreach(new \ReflectionClass($class)->getProperties(\ReflectionProperty::IS_STATIC) as $property) {

				if($property->getDeclaringClass()->getName() === $class and $property->hasDefaultValue()) {
					$property->setValue(NULL, $property->getDefaultValue());
				}

			}

		}

	}

}
?>
