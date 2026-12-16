<?php
namespace learning;

/**
 * La page d'un stagiaire dans le PDF des certificats de réalisation qu'envoie VIVEA après une date qu'il
 * finance (lot G194) : découpée au dépôt, appariée à une place présente par le nom qu'elle porte, puis
 * envoyée à cette place seule par le mail de clôture. Elle se lit et s'écrit comme la liste des inscrits
 * de sa date, par l'équipe qui écrit la formation : elle porte le nom d'une personne.
 *
 * Une page qui n'est pas partie appartient au dépôt en cours, qu'un dépôt suivant remplace et que l'envoi
 * ou la purge efface (`DateCertificateLib`). Une page partie reste rattachée à sa place
 * `KEEP_YEARS` ans après la date.
 */
class DateCertificate extends DateCertificateElement {

	// Le PDF déposé et ses pages qui ne sont pas parties s'effacent au plus tard ce nombre de jours après le dépôt.
	const FILE_DAYS = 30;

	// Une page envoyée se garde ce nombre d'années après la date, le cycle d'un audit Qualiopi.
	const KEEP_YEARS = 3;

	// Au-delà, le PDF n'est pas celui d'une date : la plus grande date mesurée tient 12 places.
	const PAGES_MAX = 100;

	public static function getSelection(): array {

		return parent::getSelection() + [
			'date' => Date::getSelection(),
		];

	}

	public function canRead(): bool {

		$this->expects(['date']);

		return $this['date']->canWrite();

	}

	public function isMailed(): bool {

		$this->expects(['mailedAt']);

		return ($this['mailedAt'] !== NULL);

	}

}
?>
