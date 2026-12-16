<?php
namespace learning;

/**
 * Les encadrants d'une formation : chaque ligne rattache une personne du réseau (`Supervisor`) à
 * une formation, avec le rôle qu'elle y tient, son rang, et la marque du contact de la formation.
 */
class StaffLib extends StaffCrud {

	/**
	 * `supervisor` précède `contact`, dont l'étape `noEmail` lit l'adresse de la personne construite
	 * juste avant. Depuis la création d'une personne (`supervisor`), la page pose elle-même la
	 * personne qu'elle vient de construire : seuls le rôle et le contact se lisent dans l'envoi.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {

		if($origin === 'supervisor') {
			return ['role', 'contact'];
		}

		return ['supervisor', 'role', 'contact'];

	}

	/**
	 * La personne d'une ligne ne se change pas : on retire l'encadrant de la formation et on en
	 * ajoute un autre.
	 */
	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['role', 'contact'];
	}

	/**
	 * Une fiche active du compte, du réseau de la formation, encadre la formation. La fiche se cherche
	 * par le compte qui lui est lié, jamais par l'adresse : c'est le lien que pose une adresse vérifiée
	 * (`Supervisor.user`).
	 */
	public static function hasUser(Course $eCourse, \user\User $eUser): bool {

		$eCourse->expects(['community']);

		return self::applyUser(Staff::model(), $eCourse['community'], $eUser)
			->whereCourse($eCourse)
			->exists();

	}

	/**
	 * Les identifiants des formations du réseau qu'une fiche active du compte encadre, préfiltre des
	 * prochaines dates de l'encadrement : chacune se juge ensuite par `Course::canRunDates()`.
	 */
	public static function getCoursesByUser(\structure\Structure $eStructure, \user\User $eUser): array {

		return self::applyUser(Staff::model(), $eStructure, $eUser)
			->select('course')
			->getColumn('course')
			->getIds();

	}

	private static function applyUser(StaffModel $mStaff, \structure\Structure $eStructure, \user\User $eUser): StaffModel {

		return $mStaff->whereSupervisor('IN', new SupervisorModel()
			->select('id')
			->whereUser($eUser)
			->whereStatus(Supervisor::ACTIVE)
			->whereCommunity($eStructure)
			->getSql());

	}

	public static function getByCourse(Course $eCourse): \Collection {

		return Staff::model()
			->select(Staff::getSelectionWithoutCourse())
			->whereCourse($eCourse)
			->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection()
			->setColumn('course', $eCourse);

	}

	/**
	 * Les formations qu'une personne encadre, chacune avec le rôle qu'elle y tient, par titre.
	 */
	public static function getBySupervisor(Supervisor $eSupervisor): \Collection {

		return Staff::model()
			->select([
				'id',
				'course' => ['name', 'status', 'community'],
				'role', 'contact'
			])
			->whereSupervisor($eSupervisor)
			->getCollection()
			->sort(['course' => ['name' => SORT_ASC]], natural: TRUE);

	}

	/**
	 * Une formation a au plus un contact : l'encadrant qui le devient le retire à celui qui l'était,
	 * dans la même transaction, pour que deux enregistrements simultanés ne laissent jamais deux
	 * contacts. `contact` s'écrit au modèle avec `FALSE` par défaut : un encadrant construit sans
	 * lui, comme ceux des décors de test, n'est pas contact.
	 *
	 * Aucune clé étrangère ne relie la ligne à sa personne : la personne se relit donc sous verrou,
	 * et une suppression concurrente (`SupervisorLib::delete()`, qui la verrouille aussi) attend
	 * cette liaison ou la précède. Précédée, la ligne ne s'écrit pas : elle désignerait une personne
	 * disparue.
	 */
	public static function create(Staff $e): void {

		$e->expects(['course', 'supervisor']);
		$e->add(['contact' => FALSE]);

		Staff::model()->beginTransaction();

			$eSupervisor = Supervisor::model()
				->whereId($e['supervisor'])
				->getForUpdate();

			// Pas de `return` avant le `commit()` : il laisserait le compteur de transactions à 1 et le
			// COMMIT ne partirait jamais.
			if($eSupervisor->empty()) {

				Staff::fail('supervisor.check');

			// Le refus d'une personne qui encadre déjà, lu par la page avant la transaction, se relit ici :
			// deux envois simultanés attendent tous deux le verrou de la fiche, et le second trouve la ligne
			// du premier au lieu de buter sur UNIQUE(course, supervisor).
			} else if(
				Staff::model()
					->select('id')
					->whereCourse($e['course'])
					->whereSupervisor($eSupervisor)
					->getForUpdate()
					->notEmpty()
			) {

				Staff::fail('supervisor.duplicate');

			} else {

				$e['position'] = Staff::model()
					->whereCourse($e['course'])
					->count();

				parent::create($e);

				if($e['contact']) {
					self::removeOtherContact($e);
				}

			}

		Staff::model()->commit();

	}

	/**
	 * L'encadrant que le réseau ne connait pas encore, saisi depuis une formation : la personne nait
	 * dans le réseau de la formation, puis sa ligne, dans une seule transaction pour qu'un refus de
	 * la seconde ne laisse pas une personne que rien ne rattache.
	 */
	public static function createWithSupervisor(Staff $e, Supervisor $eSupervisor): void {

		Staff::model()->beginTransaction();

			SupervisorLib::create($eSupervisor);

			$e['supervisor'] = $eSupervisor;

			self::create($e);

		Staff::model()->commit();

	}

	public static function update(Staff $e, array $properties): void {

		Staff::model()->beginTransaction();

			parent::update($e, $properties);

			if(
				in_array('contact', $properties, TRUE) and
				$e['contact']
			) {
				$e->expects(['course']);
				self::removeOtherContact($e);
			}

		Staff::model()->commit();

	}

	/**
	 * Une personne qui anime une date à venir de la formation ne s'en retire pas : la date désignerait
	 * quelqu'un qui n'en est plus. On change d'abord le formateur de la date. Une date passée ou
	 * annulée garde la personne qui l'a animée, et ne retient rien.
	 *
	 * Le verrou de la formation vient d'abord, comme dans `DateLib::update()`, qui relit la ligne sous
	 * ce même verrou avant de poser le formateur : les deux gestes se suivent, et la lecture des dates
	 * est verrouillante pour voir celui qui vient d'être validé.
	 */
	public static function delete(Staff $e): void {

		$e->expects(['course', 'supervisor']);

		Staff::model()->beginTransaction();

			if(CourseLib::lockCatalog($e['course']) === FALSE) {
				Staff::model()->commit();
				return;
			}

			$eDate = Date::model()
				->whereCourse($e['course'])
				->whereSupervisor($e['supervisor'])
				->whereStatus(Date::PLANNED)
				->whereEndAt('>=', \Clock::datetime())
				->getForUpdate();

			// Pas de `return` avant le `commit()` : il laisserait le compteur de transactions à 1.
			// Retirée de sa dernière formation, la personne n'a plus rien à encadrer : son invitation au
			// réseau, envoyée pour cela, s'annule.
			if($eDate->notEmpty()) {
				Staff::fail('deleteAnimates');
			} else {

				parent::delete($e);

				if(Staff::model()->whereSupervisor($e['supervisor'])->exists() === FALSE) {
					SupervisorLib::cancelInvite(Supervisor::model()
						->select(['id', 'email', 'community'])
						->whereId($e['supervisor'])
						->get());
				}

			}

		Staff::model()->commit();

	}

	/**
	 * Écriture de masse, donc un tableau et non l'élément : `update()` borne à l'`id` de l'élément
	 * qu'on lui passe (`Module::getUpdateCondition()`).
	 */
	private static function removeOtherContact(Staff $e): void {

		Staff::model()
			->whereCourse($e['course'])
			->whereId('!=', $e['id'])
			->whereContact(TRUE)
			->update(['contact' => FALSE]);

	}

}
?>
