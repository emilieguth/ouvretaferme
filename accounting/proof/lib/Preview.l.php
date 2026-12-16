<?php
namespace proof;

/**
 * La présentation des justificatifs à une structure sans l'offre (décidée le 2026-12-12, sur le modèle de l'import de
 * ventes) : la vignette du « + », le raccourci de l'accueil et la page des justificatifs y mènent.
 */
class PreviewLib {

	/**
	 * La structure qui n'a ni l'offre Gestion ni le module de gestion activé, que le membre verrait s'il pouvait
	 * déposer. La structure qui a activé le module garde ses gardes à elle (`Structure::canProof()`), et la page décide
	 * seule si elle lui montre cette présentation, après avoir compté ses justificatifs.
	 *
	 * Rien ne lit la base de la structure : les droits sont ceux du membre, l'offre se lit dans la base commune.
	 */
	public static function assertPresentation(\structure\Structure $eStructure): bool {

		return (
			$eStructure->acceptAccounting() and
			$eStructure->hasAccounting() === FALSE and
			$eStructure->acceptSoftware(\structure\Structure::SOFTWARE_MANAGEMENT) === FALSE and
			$eStructure->acceptProof() and
			$eStructure->canObserveAccounting() and
			$eStructure->canDepositProof()
		);

	}

}
?>
