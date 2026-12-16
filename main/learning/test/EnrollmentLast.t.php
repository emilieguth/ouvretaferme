<?php
namespace learning;

/**
 * Les dernières inscriptions reçues sur les formations en ligne d'un réseau
 * (`EnrollmentLib::getLastByCommunity()`), la part en ligne de l'onglet des inscriptions, que
 * `NetworkHomeLib::mergeLast()` réunit à celle des dates, et la ligne « À faire » des demandes : les
 * demandes à confirmer, prise en charge comprise, et les confirmées, rangées au moment où elles ont
 * été reçues, la plus récente en tête. Une demande annulée n'y entre pas, ni une inscription à une
 * formation datée, que `DateEnrollmentLib::getLastByCommunity()` tient pour ses dates.
 *
 * Décor : le réseau G3 et deux comptes de `FixtureLib::USERS`, lus et jamais écrits. Formations et
 * inscriptions s'écrivent dans la transaction de la méthode, annulée en `tearDown()`.
 *
 * Lancement : dev/test package=learning file=EnrollmentLast
 */
class EnrollmentLastTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return Enrollment::model();
	}

	public function testOnlineEnrollmentsByReception(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::G3);
		$eUserA = \user\User::model()->select('id')->whereEmail('decor.g3.conseiller@example.org')->get();
		$eUserB = \user\User::model()->select('id')->whereEmail('decor.f1.admin@example.org')->get();

		if($this->assertDecorPresent($eStructure->notEmpty() and $eStructure->isNetwork() and $eUserA->notEmpty() and $eUserB->notEmpty(), 'le réseau G3 et deux comptes du décor') === FALSE) {
			return;
		}

		$eCourse = $this->createCourse($eStructure, $eUserA, Course::ONLINE);
		$eCourseOther = $this->createCourse($eStructure, $eUserA, Course::ONLINE);
		$eCourseDated = $this->createCourse($eStructure, $eUserA, Course::ONSITE);

		// Écrites dans un ordre qui n'est ni celui de leur réception ni son inverse : la liste ne rend l'ordre attendu
		// que si elle trie sur la réception, et non sur l'identifiant.
		// Reçue avant la demande et confirmée après elle : elle se range à sa réception.
		$eEnrollmentConfirmed = $this->insert($eCourseOther, $eUserA, Enrollment::CONFIRMED, '2026-11-30 09:00:00', confirmedAt: '2026-12-02 08:00:00');
		$eEnrollmentRequested = $this->insert($eCourse, $eUserA, Enrollment::REQUESTED, '2026-12-01 10:00:00', fundingRequested: TRUE);
		$eEnrollmentOldest = $this->insert($eCourse, $eUserB, Enrollment::CONFIRMED, '2026-11-29 09:00:00', confirmedAt: '2026-11-29 09:00:00');
		$eEnrollmentCanceled = $this->insert($eCourseOther, $eUserB, Enrollment::CANCELED, '2026-12-03 09:00:00');
		$eEnrollmentDated = $this->insert($eCourseDated, $eUserA, Enrollment::CONFIRMED, '2026-12-04 09:00:00', confirmedAt: '2026-12-04 09:00:00');

		$seeded = [$eEnrollmentRequested['id'], $eEnrollmentConfirmed['id'], $eEnrollmentOldest['id'], $eEnrollmentCanceled['id'], $eEnrollmentDated['id']];

		$cEnrollment = EnrollmentLib::getLastByCommunity($eStructure, 1000)
			->find(fn(Enrollment $eEnrollment) => in_array($eEnrollment['id'], $seeded, TRUE));

		$this->assertEquals([$eEnrollmentRequested['id'], $eEnrollmentConfirmed['id'], $eEnrollmentOldest['id']], array_values($cEnrollment->getIds()), 'la demande et les confirmées, la plus récemment reçue en tête ; ni l\'annulée, ni une ligne d\'une formation datée');

		if($cEnrollment->offsetExists($eEnrollmentRequested['id'])) {
			$eEnrollmentRead = $cEnrollment[$eEnrollmentRequested['id']];
			$this->assertEquals([Enrollment::REQUESTED, TRUE, $eCourse['name']], [$eEnrollmentRead['status'], $eEnrollmentRead['fundingRequested'], $eEnrollmentRead['course']['name']], 'la demande porte son état, sa prise en charge et le nom de sa formation');
		}

		$this->assertEquals(1, EnrollmentLib::getLastByCommunity($eStructure, 1)->count(), 'le nombre de lignes se borne');

	}

	/**
	 * L'onglet et la tuile lisent les deux listes réunies (`NetworkHomeLib::mergeLast()`) : rangées au
	 * dernier événement de chaque ligne, l'annulation d'une date à son annulation, une inscription en
	 * ligne à sa réception, et bornées.
	 */
	public function testMergeLast(): void {

		$cDateEnrollment = new \Collection([
			1 => new DateEnrollment(['id' => 1, 'status' => DateEnrollment::REQUESTED, 'requestedAt' => '2026-12-05 10:00:00', 'canceledAt' => NULL]),
			2 => new DateEnrollment(['id' => 2, 'status' => DateEnrollment::CANCELED, 'requestedAt' => '2026-11-01 10:00:00', 'canceledAt' => '2026-12-03 10:00:00']),
		]);

		$cEnrollment = new \Collection([
			3 => new Enrollment(['id' => 3, 'status' => Enrollment::REQUESTED, 'createdAt' => '2026-12-04 10:00:00']),
			4 => new Enrollment(['id' => 4, 'status' => Enrollment::CONFIRMED, 'createdAt' => '2026-12-01 10:00:00']),
		]);

		$read = function(\Collection $c): array {
			$rows = [];
			foreach($c as $e) {
				$rows[] = [$e::class, $e['id']];
			}
			return $rows;
		};

		$this->assertEquals(
			[[DateEnrollment::class, 1], [Enrollment::class, 3], [DateEnrollment::class, 2], [Enrollment::class, 4]],
			$read(NetworkHomeLib::mergeLast($cDateEnrollment, $cEnrollment, 10)),
			'la demande d\'une date, l\'inscription en ligne reçue après l\'annulation, l\'annulation à son moment et non à sa demande, puis la plus ancienne'
		);

		$this->assertEquals(3, NetworkHomeLib::mergeLast($cDateEnrollment, $cEnrollment, 3)->count(), 'la liste réunie se borne');

	}

	/**
	 * La ligne « À faire » des demandes compte les demandes des formations en ligne, et elles seules : une
	 * inscription en ligne confirmée n'attend aucun geste du réseau.
	 */
	public function testTodoCountsOnlineRequests(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::G3);
		$eUserA = \user\User::model()->select('id')->whereEmail('decor.g3.conseiller@example.org')->get();
		$eUserB = \user\User::model()->select('id')->whereEmail('decor.f1.admin@example.org')->get();

		if($this->assertDecorPresent($eStructure->notEmpty() and $eUserA->notEmpty() and $eUserB->notEmpty(), 'le réseau G3 et deux comptes du décor') === FALSE) {
			return;
		}

		$eCourse = $this->createCourse($eStructure, $eUserA, Course::ONLINE);

		$this->insert($eCourse, $eUserA, Enrollment::REQUESTED, '2026-12-01 10:00:00', fundingRequested: TRUE);
		$this->insert($eCourse, $eUserB, Enrollment::CONFIRMED, '2026-12-02 10:00:00', confirmedAt: '2026-12-02 10:00:00');

		$cCourse = new \Collection([$eCourse['id'] => Course::model()->select(Course::getSelection())->whereId($eCourse['id'])->get()]);

		$requested = NetworkHomeLib::getTodo($cCourse, new \Collection(), 0, FALSE)['requested'];

		if($this->assertDecorPresent($requested !== NULL, 'la ligne des demandes, que la demande en ligne fait paraître') === FALSE) {
			return;
		}

		$this->assertEquals(1, $requested['count'], 'une demande, la confirmée ne compte pas');
		$this->assertEquals([$eCourse['id']], $requested['cCourse']->getIds(), 'sur la formation en ligne');
		$this->assertEquals([NetworkHomeLib::REQUESTED_COURSE, ProgressUi::urlTrack($eCourse)], [$requested['target'], new NetworkHomeUi()->getRequestedLink($eStructure, $requested)[0]], 'seule formation en ligne à attendre, sans date : le geste mène à son suivi');

		$cEnrollmentLast = NetworkHomeLib::getLastEnrollments($eStructure, 1000)->find(fn(DateEnrollment|Enrollment $e) => $e instanceof Enrollment and $e['course']->is($eCourse));

		$this->assertEquals(2, $cEnrollmentLast->count(), 'et les dernières inscriptions du réseau lisent ses deux inscriptions en ligne');

	}

	/**
	 * Chaque cible du geste de la ligne des demandes (`NetworkHomeLib::mergeOnlineRequests()`), et
	 * l'adresse que `NetworkHomeUi::getRequestedLink()` lui donne. Le libellé sort du même bras du
	 * `match` que l'adresse et ne se relit pas ici : un test ne lit pas les libellés d'un écran.
	 */
	public function testRequestedTargets(): void {

		$eStructure = new \structure\Structure(['id' => \structure\FixtureLib::G3]);

		$eCourseDated = new Course(['id' => 1001, 'type' => Course::ONSITE]);
		$eCourseOnline = new Course(['id' => 1002, 'type' => Course::ONLINE, 'requested' => 2]);
		$eCourseOnlineOther = new Course(['id' => 1003, 'type' => Course::ONLINE, 'requested' => 1]);
		$cCourse = new \Collection([1001 => $eCourseDated, 1002 => $eCourseOnline, 1003 => $eCourseOnlineOther]);

		$eDate = new Date(['id' => 2001]);

		$dates = fn(Date $eDate) => ['count' => 3, 'cCourse' => new \Collection([1001 => $eCourseDated]), 'eDate' => $eDate];

		$read = function(?array $requested, array $online) use($eStructure, $cCourse): array {
			$cCourseRequested = $cCourse->find(fn(Course $eCourse) => in_array($eCourse['id'], $online, TRUE));
			$requested = NetworkHomeLib::mergeOnlineRequests($cCourse, $cCourseRequested, $requested);
			return [$requested['target'], new NetworkHomeUi()->getRequestedLink($eStructure, $requested)[0], $requested['count']];
		};

		$this->assertEquals([NetworkHomeLib::REQUESTED_DATE, DateEnrollmentUi::urlList($eDate), 3], $read($dates($eDate), []), 'une seule date, aucune demande en ligne : la liste des inscrits de la date');
		$this->assertEquals([NetworkHomeLib::REQUESTED_DATES, DateUpcomingUi::url($eStructure).'?state='.DateLib::STATE_REQUESTED, 3], $read($dates(new Date()), []), 'plusieurs dates, aucune demande en ligne : la liste des dates filtrée');
		$this->assertEquals([NetworkHomeLib::REQUESTED_COURSE, ProgressUi::urlTrack($eCourseOnline), 2], $read(NULL, [1002]), 'une seule formation en ligne, aucune date : son suivi');
		$this->assertEquals([NetworkHomeLib::REQUESTED_ENROLLMENTS, DateEnrollmentLastUi::url($eStructure), 5], $read($dates($eDate), [1002]), 'une date et une formation en ligne : l\'onglet des inscriptions, la liste des dates ne montrant pas la seconde');
		$this->assertEquals([NetworkHomeLib::REQUESTED_ENROLLMENTS, DateEnrollmentLastUi::url($eStructure), 3], $read(NULL, [1002, 1003]), 'deux formations en ligne : l\'onglet des inscriptions');
		$this->assertTrue(NetworkHomeLib::mergeOnlineRequests($cCourse, new \Collection(), NULL) === NULL, 'ni date ni formation en ligne : pas de ligne');

	}

	private function createCourse(\structure\Structure $eStructure, \user\User $eUser, string $type): Course {

		$eCourse = new Course([
			'community' => $eStructure,
			'createdBy' => $eUser,
			'type' => $type,
			'name' => 'zzTest dernières inscriptions '.$type,
			'status' => Course::PUBLISHED,
		]);

		// Sans `CourseLib::create()` ni `build()`, qui exigent l'équipe du réseau connectée et une formation à publier
		// complète : la lecture éprouvée ne regarde que le réseau et le type de la formation.
		Course::model()->insert($eCourse);

		return $eCourse;

	}

	/**
	 * Une inscription écrite en direct, datée.
	 */
	private function insert(Course $eCourse, \user\User $eUser, string $status, string $createdAt, ?bool $fundingRequested = NULL, ?string $confirmedAt = NULL): Enrollment {

		$eEnrollment = new Enrollment([
			'user' => $eUser,
			'course' => $eCourse,
			'structure' => new \structure\Structure(),
			'status' => $status,
			'fundingRequested' => $fundingRequested,
			'confirmedAt' => $confirmedAt,
			'createdAt' => $createdAt,
		]);

		// Sans `EnrollmentLib::create()`, qui pose l'heure du serveur et met en file l'annonce au réseau : le décor veut des
		// lignes datées dans un ordre choisi, dans un état que le produit atteint (une demande, une confirmée, une annulée).
		Enrollment::model()->insert($eEnrollment);

		return $eEnrollment;

	}

}
?>
