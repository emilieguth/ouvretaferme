<?php
namespace learning;

/**
 * Les lecteurs d'une inscription en ligne hors de `EnrollmentLib`, inventaire de chaque appel qui
 * lit `learningEnrollment` : un accesseur de `EnrollmentLib`, ou le modèle lui-même.
 *
 * Une inscription peut être une demande, que le réseau n'a pas encore confirmée (`Enrollment::REQUESTED`).
 * Elle ne donne ni la lecture ni un compte dans les chiffres : les accesseurs de `EnrollmentLib` ne
 * rendent que les confirmées, et les demandes se lisent par des méthodes nommées
 * (`getRequestByUserAndCourse()`, `getRequestsByCourse()`, `fillRequests()`,
 * `getOpenByCourseAndUsers()`). Un lecteur neuf, qui lirait le modèle en direct ou par un
 * accesseur sans état, rendrait la lecture à une demande sans qu'aucun test de comportement ne le
 * voie : il se déclare ici, avec ce qu'il fait d'une demande.
 *
 * Le Lib lui-même et le module généré ne sont pas relevés : ses accesseurs sont éprouvés un à un par
 * `EnrollmentRequest.t.php`. Les fichiers de test non plus, qui écrivent leur décor.
 *
 * La clé est `fichier:appel`, sans la ligne, pour qu'une déclaration tienne quand le fichier bouge :
 * un second appel à une méthode déjà déclarée dans le même fichier ne rougit donc pas. Qui l'ajoute
 * relit la raison déclarée, qui doit valoir pour les deux.
 *
 * Le code fait foi : un appel relevé et non déclaré se déclare, après avoir vérifié ce qu'il fait
 * d'une demande ; une déclaration qui ne désigne plus rien se retire.
 *
 * Lancement : dev/test package=learning file=EnrollmentReaderSentinel
 */
class EnrollmentReaderSentinelTest extends \dev\SentinelTest {

	const RULE = 'enrollment-reader';

	const SKIPPED = [
		'main/learning/lib/Enrollment.l.php',
		'main/learning/module/Enrollment.m.php',
	];

	const READERS = [
		'accounting/training/page/farm.p.php:EnrollmentLib::getById' => 'lit l\'inscription par son id sans état : le compte peut semer une ferme d\'exercice depuis sa propre demande ou son inscription annulée. Code fermé, connu et non traité, à porter à la session de accounting/training',
		'accounting/training/page/farm.p.php:EnrollmentLib::getStructures' => 'les structures du compte connecté, sans lire une inscription',
		'base/mail/lib/Mail.o.php:EnrollmentLib::getCustomizeTypes' => 'les e-mails personnalisables, sans lire une inscription',
		'main/learning/api/Course_0_1beta.a.php:EnrollmentLib::fillReaders' => 'les confirmées',
		'main/learning/lib/Course.l.php:EnrollmentLib::delete' => 'supprime chaque inscription de la formation supprimée, demandes comprises',
		'main/learning/lib/Course.l.php:EnrollmentLib::fillReaders' => 'les confirmées',
		'main/learning/lib/Course.l.php:EnrollmentLib::getByCourse' => 'tous les états, pour supprimer la formation',
		'main/learning/lib/Course.l.php:EnrollmentLib::isEnrolled' => 'les confirmées',
		'main/learning/lib/Dashboard.l.php:EnrollmentLib::getStructures' => 'les structures du compte connecté, sans lire une inscription',
		'main/learning/lib/DateEnrollment.l.php:EnrollmentLib::getPreselected' => 'la structure cochée d\'avance dans le formulaire d\'un compte, sans lire une inscription',
		'main/learning/lib/DateEnrollment.l.php:EnrollmentLib::getStructures' => 'les structures du compte connecté, sans lire une inscription',
		'main/learning/lib/NetworkHome.l.php:EnrollmentLib::fillRequests' => 'les demandes seules, comptées dans la ligne « À faire » des demandes à confirmer',
		'main/learning/lib/NetworkHome.l.php:EnrollmentLib::getLastByCommunity' => 'les demandes et les confirmées, montrées à l\'équipe dans les dernières inscriptions, la demande avec « À confirmer »',
		'main/learning/lib/Notification.l.php:Enrollment::model()' => 'les confirmées et les demandes, chacune annoncée seule au réseau',
		'main/learning/lib/Progress.l.php:EnrollmentLib::getByCourseAndUsers' => 'les confirmées',
		'main/learning/lib/Review.l.php:EnrollmentLib::getByUserAndCourse' => 'les confirmées : une demande ne donne pas d\'avis',
		'main/learning/lib/Share.l.php:EnrollmentLib::getOpenByCourseAndUsers' => 'demandées et confirmées : une personne qui a demandé ne reçoit pas l\'annonce de l\'ouverture',
		'main/learning/lib/Share.l.php:EnrollmentLib::getOpenByUserAndCourses' => 'demandées et confirmées : une formation où le compte est inscrit ne lui est plus proposée, celle où il a demandé porte « Demande envoyée »',
		'main/learning/lib/Share.l.php:EnrollmentLib::getUsersLeft' => 'les annulées après une confirmation, départs comme `getLeftLearners()` : une demande jamais confirmée garde l\'annonce',
		'main/learning/lib/Usage.l.php:EnrollmentLib::countConfirmedEver' => 'toute ligne confirmée un jour, quittée ou rouverte en demande depuis : une demande jamais confirmée n\'y entre pas',
		'main/learning/lib/Usage.l.php:EnrollmentLib::countBySteps' => 'toute ligne qui a été confirmée, quittée ou rouverte depuis, au jour de sa première confirmation',
		'main/learning/lib/Usage.l.php:EnrollmentLib::getFirstConfirmedAt' => 'la première confirmée, quittée depuis comprise, qui ouvre la période « Depuis l\'ouverture »',
		'main/learning/lib/User.o.php:EnrollmentLib::dropPersonalByUser' => 'tous les états : la copie personnelle se vide sur chaque inscription du compte fermé',
		'main/learning/module/Course.e.php:EnrollmentLib::isEnrolled' => 'les confirmées : une demande ne donne pas la lecture',
		'main/learning/module/DateEnrollment.e.php:EnrollmentLib::getStructures' => 'les structures du compte connecté, sans lire une inscription',
		'main/learning/module/Enrollment.e.php:EnrollmentLib::getStructures' => 'les structures du compte connecté, sans lire une inscription',
		'main/learning/page/account.p.php:EnrollmentLib::create' => 'écrit une inscription',
		'main/learning/page/account.p.php:EnrollmentLib::getOnlineConfirm' => 'le réglage du réseau, sans lire une inscription',
		'main/learning/page/account.p.php:EnrollmentLib::fillPanel' => 'le panneau d\'inscription, sans lire une inscription',
		'main/learning/page/account.p.php:EnrollmentLib::getPropertiesCreate' => 'la liste construite de l\'inscription d\'un clic, sans lire une inscription',
		'main/learning/page/account.p.php:EnrollmentLib::preparePersonal' => 'la copie du compte et les questions, sans lire une inscription',
		'main/learning/page/community.p.php:EnrollmentLib::fillReaders' => 'les confirmées',
		'main/learning/page/community.p.php:EnrollmentLib::fillRequests' => 'les demandes, pour la colonne « À confirmer »',
		'main/learning/page/course.p.php:EnrollmentLib::fillPanel' => 'le panneau d\'inscription, sans lire une inscription',
		'main/learning/page/course.p.php:EnrollmentLib::fillReaders' => 'les confirmées',
		'main/learning/page/course.p.php:EnrollmentLib::fillRequests' => 'les demandes, pour le compteur « N à confirmer » de la ligne Suivi de la Fiche technique',
		'main/learning/page/course.p.php:EnrollmentLib::getByUserAndCourse' => 'les confirmées',
		'main/learning/page/course.p.php:EnrollmentLib::getLeftByUserAndCourse' => 'l\'inscription quittée, confirmée puis annulée, qui garde l\'attestation d\'une formation finie',
		'main/learning/page/course.p.php:EnrollmentLib::getOnlineConfirmByCommunity' => 'le réglage du réseau, sans lire une inscription',
		'main/learning/page/course.p.php:EnrollmentLib::getRequestByUserAndCourse' => 'la demande du compte, montrée « Demande envoyée »',
		'main/learning/page/course.p.php:EnrollmentLib::getStructures' => 'les structures du compte connecté, sans lire une inscription',
		'main/learning/page/enrollment.p.php:EnrollmentLib::cancel' => 'retire une demande',
		'main/learning/page/enrollment.p.php:EnrollmentLib::cancelByCommunity' => 'annule une demande',
		'main/learning/page/enrollment.p.php:EnrollmentLib::confirm' => 'confirme une demande',
		'main/learning/page/enrollment.p.php:EnrollmentLib::getMail' => 'l\'e-mail de l\'annulation d\'une demande, que le panneau montre (`acceptCancel()` ne l\'ouvre que sur une demande)',
		'main/learning/page/enrollment.p.php:EnrollmentLib::getOnlineConfirm' => 'le réglage du réseau, sans lire une inscription',
		'main/learning/page/enrollment.p.php:EnrollmentLib::getPreselected' => 'la structure cochée d\'avance, sans lire une inscription',
		'main/learning/page/enrollment.p.php:EnrollmentLib::getRequestsByCourse' => 'les demandes, que l\'annulation redessine',
		'main/learning/page/enrollment.p.php:EnrollmentLib::getStructures' => 'les structures du compte connecté, sans lire une inscription',
		'main/learning/page/enrollment.p.php:EnrollmentLib::leave' => 'quitte une inscription confirmée, la seule que la condition de l\'écriture touche : une demande se retire par `cancel()`',
		'main/learning/page/enrollment.p.php:EnrollmentLib::preparePersonal' => 'prépare l\'inscription à écrire, sans lire une inscription',
		'main/learning/page/enrollment.p.php:EnrollmentLib::sendTest' => 'l\'e-mail de test de l\'annulation, rendu sur une demande d\'exemple de la formation, sans lire celle-ci',
		'main/learning/page/lesson.p.php:EnrollmentLib::getByUserAndCourse' => 'les confirmées : une demande ne lit pas une leçon',
		'main/learning/page/lesson.p.php:EnrollmentLib::fillPanel' => 'le panneau d\'inscription, sans lire une inscription',
		'main/learning/page/lesson.p.php:EnrollmentLib::getOnlineConfirmByCommunity' => 'le réglage du réseau, sans lire une inscription',
		'main/learning/page/lesson.p.php:EnrollmentLib::getRequestByUserAndCourse' => 'la demande du compte, montrée « Demande envoyée » sous la leçon',
		'main/learning/page/lesson.p.php:EnrollmentLib::getStructures' => 'les structures du compte connecté, sans lire une inscription',
		'main/learning/page/mine.p.php:EnrollmentLib::getByUser' => 'les confirmées',
		'main/learning/page/pdf.p.php:EnrollmentLib::getByUserAndCourse' => 'les confirmées : une demande n\'a pas d\'attestation',
		'main/learning/page/pdf.p.php:EnrollmentLib::getLeftByUserAndCourse' => 'l\'inscription quittée, confirmée puis annulée, que la route signée a jugée',
		'main/learning/page/progress.p.php:EnrollmentLib::fillExport' => 'les confirmées, celles du suivi exporté',
		'main/learning/page/progress.p.php:EnrollmentLib::getByUserAndCourse' => 'les confirmées',
		'main/learning/page/progress.p.php:EnrollmentLib::getLearners' => 'les confirmées',
		'main/learning/page/progress.p.php:EnrollmentLib::getLeftLearners' => 'les annulées qui ont été confirmées : une demande annulée n\'y entre pas',
		'main/learning/page/progress.p.php:EnrollmentLib::getRequestsByCourse' => 'les demandes, en tête du suivi',
		'main/learning/page/progress.p.php:EnrollmentLib::getStructuresByCourse' => 'les confirmées',
		'main/learning/page/reading.p.php:EnrollmentLib::getByUserAndCourse' => 'les confirmées : une demande ne lit pas',
		'main/learning/page/response.p.php:EnrollmentLib::getByUserAndCourse' => 'les confirmées : une demande ne répond pas au quiz',
		'main/learning/ui/Enrollment.u.php:Enrollment::model()' => 'le describer, sans lire une inscription',
	];

	public function init(): void {

		foreach($this->getPhpTokens() as $file => $tokens) {

			if(
				str_ends_with($file, '.t.php') or
				in_array($file, self::SKIPPED, TRUE)
			) {
				continue;
			}

			foreach(self::findReaders($tokens) as [$key, $line]) {
				$this->addFoundKey(self::RULE, $file, $key, $line);
			}

		}

	}

	/**
	 * Les appels à `EnrollmentLib::<méthode>`, `Enrollment::model()` et `new EnrollmentModel()`, quel
	 * que soit l'espace de noms écrit devant. `DateEnrollment` et ses voisins ne sont pas relevés :
	 * le nom se compare au dernier segment, entier.
	 *
	 * @return array<int, array{0: string, 1: int}>
	 */
	protected static function findReaders(array $tokens): array {

		$found = [];

		foreach($tokens as $i => [$type, $text, $line]) {

			if(in_array($type, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], TRUE) === FALSE) {
				continue;
			}

			$name = substr(strrchr('\\'.$text, '\\'), 1);
			$next = $tokens[$i + 1] ?? [NULL, NULL, NULL];
			$after = $tokens[$i + 2] ?? [NULL, NULL, NULL];
			$previous = $tokens[$i - 1] ?? [NULL, NULL, NULL];

			if($name === 'EnrollmentLib' and $next[0] === T_DOUBLE_COLON and $after[0] === T_STRING) {
				$found[] = ['EnrollmentLib::'.$after[1], $line];
			} else if($name === 'Enrollment' and $next[0] === T_DOUBLE_COLON and $after[1] === 'model') {
				$found[] = ['Enrollment::model()', $line];
			} else if($name === 'EnrollmentModel' and $previous[0] === T_NEW) {
				$found[] = ['new EnrollmentModel()', $line];
			}

		}

		return $found;

	}

	public function testDetector(): void {

		$code = '<?php
			\learning\EnrollmentLib::getByUser($eUser);
			EnrollmentLib::isEnrolled($eUser, $eCourse);
			Enrollment::model()->whereId(1)->get();
			new \learning\EnrollmentModel();
			DateEnrollmentLib::getByDate($eDate);
			DateEnrollment::model()->get();
			new DateEnrollmentModel();
			// EnrollmentLib::getByCourse($eCourse);
		';

		$this->assertEquals([
			['EnrollmentLib::getByUser', 2],
			['EnrollmentLib::isEnrolled', 3],
			['Enrollment::model()', 4],
			['new EnrollmentModel()', 5],
		], self::findReaders(\dev\SentinelLib::getTokens($code)), 'les trois formes, avec ou sans espace de noms, et ni DateEnrollment ni un commentaire');

	}

	public function testReaders(): void {
		$this->assertDeclared(self::RULE, self::READERS, 'lecteur d\'une inscription en ligne non déclaré, vérifier ce qu\'il fait d\'une demande (Enrollment::REQUESTED) puis le déclarer dans EnrollmentReaderSentinel::READERS');
	}

}
?>
