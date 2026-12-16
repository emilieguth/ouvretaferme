<?php
namespace loan;

class LoanSetting extends \Settings {

	/**
	 * L'échéancier d'emprunt est une source du prévisionnel financier et s'ouvre avec lui : un seul
	 * interrupteur pour les deux (Q5 du plan, tranchée le 2026-10-22). Il garde toutes les pages
	 * et actions du package, et chaque lien posé ailleurs vers un emprunt.
	 */
	public static function isActive(\structure\Structure $eStructure): bool {
		return \projection\ProjectionSetting::isActive($eStructure);
	}

	/** Un lien vers les emprunts, posé sur un écran de la comptabilité, ne mène que là où l'on peut lire. */
	public static function acceptLinks(\structure\Structure $eStructure): bool {
		return (self::isActive($eStructure) and new Loan()->canRead());
	}

	/**
	 * Le document de la banque rejoint les justificatifs, au dossier Emprunts, quand la structure les tient ;
	 * sinon il reste avec l'emprunt, dans le stockage des médias. `acceptProof()` dit si les justificatifs
	 * sont ouverts, pas si la structure tient la comptabilité, sans laquelle leurs tables n'existent pas. Le
	 * seuil ne lit pas le rôle de l'utilisateur : l'endroit où vit le document n'en dépend pas.
	 */
	public static function acceptProof(\structure\Structure $eStructure): bool {
		return ($eStructure->hasAccounting() and $eStructure->acceptProof());
	}

	/** L'état d'un emprunt à la date du jour, dans l'ordre de la liste. */
	const STATE_RUNNING = 'running';
	const STATE_UPCOMING = 'upcoming';
	const STATE_PLANNED = 'planned';
	const STATE_REPAID = 'repaid';

	const STATES = [self::STATE_RUNNING, self::STATE_UPCOMING, self::STATE_PLANNED, self::STATE_REPAID];

	/**
	 * Le document de la banque devient un justificatif du dossier Emprunts quand les justificatifs sont
	 * ouverts (Q1 du plan) : il en prend le poids maximal, pour qu'aucun document lu ne soit refusé là.
	 */
	const DOCUMENT_SIZE_MAX = \proof\ProofSetting::MAX_SIZE;

	/** Les pages qu'un document envoie à la lecture, que `ReadLib::DURATION` couvre. */
	const DOCUMENT_PAGES_MAX = 30;

	/** Les lectures en cours d'une structure à la fois, chacune facturée. */
	const READING_MAX = 5;

	/** Une lecture qu'aucun emprunt n'a rattachée a été abandonnée passé ce délai, en secondes. */
	const READING_ABANDONED = 24 * 3600;

	/**
	 * Une lecture encore en cours passé ce délai, en secondes, ne finira plus : la file l'a perdue sans que
	 * `ReadLib` l'apprenne (runner tué, essai rendu par `QueueLib::release()`). C'est le plus long chemin
	 * de la file, chaque essai tenu jusqu'à `EXPIRE` puis repris après son attente, plus la vie d'un runner
	 * avant qu'un autre ne prenne la tâche, soit 12 h 21 min.
	 */
	public static function getReadingStalled(): int {
		return \queue\QueueLib::TRIES * \queue\QueueLib::EXPIRE + 60 * array_sum(\queue\QueueLib::DELAYS) + \dev\DevSetting::CRON_PERMANENT_LIFETIME;
	}

	/** Le nombre d'échéances dans une année, par périodicité. */
	const PERIODS_BY_YEAR = [
		Loan::MONTHLY => 12,
		Loan::QUARTERLY => 4,
		Loan::HALF_YEARLY => 2,
		Loan::YEARLY => 1,
	];

}
?>
