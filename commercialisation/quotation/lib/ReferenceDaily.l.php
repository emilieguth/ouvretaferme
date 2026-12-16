<?php
namespace quotation;

/**
 * Le détail d'un arrêté, structure par structure, conservé `ReferenceLib::DAILY_RETENTION` jours.
 *
 * Les écritures passent par les Libs qui portent les règles du module ; celui-ci
 * n'existe que pour donner au Crud généré la classe qu'il attend.
 */
class ReferenceDailyLib extends ReferenceDailyCrud {

	/**
	 * L'arrêté de cette date a-t-il écrit son détail, sur tout le parc : un réseau sans ligne à
	 * cette date peut simplement n'avoir aucun prix.
	 */
	public static function existsByDate(string $date): bool {
		return ReferenceDaily::model()
			->whereDate($date)
			->exists();
	}

}
?>
