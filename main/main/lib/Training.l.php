<?php
namespace main;

/**
 * Les formations à Ouvretaferme animées par la FRAB AuRA. Le catalogue est celui que le réseau tient
 * dans l'e-learning : ses formations publiées en visio ou sur place, et leurs dates à venir.
 * L'inscription se prend chez l'organisme quand la date ou sa formation en donne l'adresse, sinon
 * sur la page publique du réseau.
 */
class TrainingLib {

	/**
	 * Le réseau dont on lit les formations : la FRAB AuRA. La base de dev se recharge depuis une copie
	 * de la production, qui porte le même id ; une base qui ne l'a pas rend un catalogue vide.
	 */
	const COMMUNITY = 6659;

	/**
	 * Les seules formations du réseau que l'accueil et le catalogue de /presentation/formations proposent
	 * (décidé le 2026-12-05), celles qui apprennent à se servir de Ouvretaferme.
	 */
	const COURSES = [1, 2, 3, 4, 5];

	const HOME_DATES = 2;

	const HOME_COURSES = 4;

	/**
	 * L'accueil propose une date jusqu'à la veille incluse, dernier jour où l'organisme prend une
	 * inscription : celle du jour n'y parait plus (décidé le 2026-11-04). Le catalogue de
	 * /presentation/formations la garde tant que ses inscriptions restent ouvertes : chacune des deux
	 * listes retire une date à la clôture que règle sa formation (`\learning\Date::isEnrollmentEnded()`).
	 */
	const HOME_FROM = '+1 day';

	/**
	 * Le réseau, vide quand il n'existe pas sur cette base ou qu'il n'a pas accès aux formations :
	 * la page ne propose alors aucune formation, plutôt que des dates dont l'inscription répondrait
	 * comme une adresse inconnue. `$id` lit un autre réseau sous la même règle, comme celui des
	 * formations pour tenir sa comptabilité dans Ouvretaferme (`\presentation\AccountingTrainingLib::getCommunity()`).
	 */
	public static function getCommunity(int $id = self::COMMUNITY): \structure\Structure {

		// Le réseau se lit sans structure ouverte, sur l'accueil et les pages publiques
		$eStructure = \structure\StructureLib::getById($id);

		if(
			$eStructure->empty() or
			$eStructure->isNetwork() === FALSE or
			$eStructure->acceptLearning() === FALSE
		) {
			return new \structure\Structure();
		}

		$eStructure['community'] = \structure\CommunityLib::getByStructure($eStructure);

		return $eStructure;

	}

	/**
	 * Les formations du réseau qui ont une date à venir, chacune avec ses prochaines dates dans `cDate`
	 * et ses objectifs dans `goals`, pour l'accueil des producteurs
	 * (`\learning\CourseLib::getUpcomingByCommunity()`), parmi `$courses`. Quatre objectifs au plus, comme le catalogue.
	 * Seules les dates qui ont une place que VIVEA finance se proposent, tant qu'une formation en a une
	 * (`\learning\CourseLib::preferViveaFundable()`), et la règle se juge sur toutes les formations
	 * avant de garder les quatre plus proches : les suivantes se lisent dans le catalogue, où mène le
	 * lien de l'encart.
	 */
	public static function getHomeCourses(\structure\Structure $eStructure, array $courses = self::COURSES): \Collection {

		if($eStructure->empty()) {
			return new \Collection();
		}

		$cCourse = \learning\CourseLib::getUpcomingByCommunity($eStructure, self::HOME_FROM, self::HOME_DATES, preferViveaFundable: TRUE, courses: $courses);
		$cCourse = $cCourse->slice(0, min($cCourse->count(), self::HOME_COURSES), preserveKeys: TRUE);

		\learning\CourseLib::fillGoals($cCourse, 4);

		return $cCourse;

	}

	/**
	 * Les dates des formations de `getHomeCourses()` en une seule liste, de la plus proche à la plus lointaine, chacune
	 * avec sa formation, pour la tuile qui les range à côté de la ferme sur l'accueil communautaire. Elle en garde
	 * `HOME_COURSES`, la hauteur d'une ferme ; les suivantes se lisent au catalogue, où mène son lien.
	 */
	public static function getHomeDates(\Collection $cCourse): \Collection {

		$cDate = new \Collection();

		foreach($cCourse as $eCourse) {
			foreach($eCourse['cDate'] as $eDate) {
				$eDate['course'] = $eCourse;
				$cDate[$eDate['id']] = $eDate;
			}
		}

		$cDate->sort(['startAt' => SORT_ASC, 'id' => SORT_ASC]);

		return $cDate->slice(0, min($cDate->count(), self::HOME_COURSES), preserveKeys: TRUE);

	}

	/**
	 * Toutes les dates que l'encart affiche sont gratuites pour le public que VIVEA finance
	 * (`\learning\Date::isViveaFree()`) : l'offre peut alors le dire. Une collection vide ne le dit pas.
	 */
	public static function isViveaFree(\Collection $cCourse): bool {

		if($cCourse->empty()) {
			return FALSE;
		}

		foreach($cCourse as $eCourse) {

			foreach($eCourse['cDate'] as $eDate) {

				if($eDate->isViveaFree() === FALSE) {
					return FALSE;
				}

			}

		}

		return TRUE;

	}

	/**
	 * La prochaine date à laquelle la personne peut s'inscrire, vide s'il n'y en a pas. Une date close
	 * ou en pause ne se propose pas, une date complète ne mène plus qu'à une liste d'attente. Une
	 * formation déjà suivie, ou à laquelle la personne a une inscription ouverte, ne se propose plus à
	 * elle, quelle que soit la date (décidé le 2026-11-01) : toutes les dates à venir se lisent,
	 * celles qu'on ne propose pas portant aussi ces inscriptions.
	 * Parmi les dates proposées, la première qui a une place que VIVEA finance passe avant une plus
	 * proche qui n'en a pas, comme sur les cartes (`\learning\CourseLib::preferViveaFundable()`). La
	 * règle se juge sur les dates proposées à la personne : celle qui a suivi toutes les formations
	 * finançables se voit proposer une date que les cartes ne montrent pas.
	 */
	public static function getHomeDate(\structure\Structure $eStructure, \user\User $eUser): \learning\Date {

		if($eStructure->empty()) {
			return new \learning\Date();
		}

		$cCourse = \learning\CourseLib::getPublicByCommunity($eStructure);

		$cDate = \learning\DateLib::getUpcomingByCourses($cCourse);

		\learning\DateEnrollmentLib::fillForCourse($cDate, $eUser);

		$coursesClosed = \learning\DateEnrollmentLib::getCoursesFollowedByUser($eUser);

		foreach($cDate as $eDate) {

			if($eDate['eDateEnrollment']->isOpen()) {
				$coursesClosed[] = $eDate['course']['id'];
			}

		}

		$fromDay = date('Y-m-d', \Clock::shift(self::HOME_FROM));

		$cDateProposed = $cDate->find(fn(\learning\Date $eDate) => (
			substr($eDate['startAt'], 0, 10) >= $fromDay and
			$eDate->isEnrollmentEnded() === FALSE and
			$eDate->isEnrollmentPaused() === FALSE and
			$eDate['remaining'] !== 0 and
			in_array($eDate['course']['id'], $coursesClosed, TRUE) === FALSE
		));

		$cDateFundable = \learning\DateLib::filterViveaFundable($cDateProposed);

		if($cDateFundable->notEmpty()) {
			return $cDateFundable->first();
		}

		if($cDateProposed->notEmpty()) {
			return $cDateProposed->first();
		}

		return new \learning\Date();

	}

}
?>
