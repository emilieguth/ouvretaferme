<?php
namespace external;

class ExternalSetting extends \Settings {

	// R-02 : un ticket de 30 lignes tient en quatre photos ; huit laissent de la marge.
	const FILES_MAX = 8;

	// R-03 : le plafond d'une photo, celui du dépôt des justificatifs.
	const FILE_SIZE_MAX = 5 * 1024 * 1024;

	// R-04 : un document déposé depuis plus longtemps passe au ménage quotidien (`DocumentLib::clean()`),
	// compté depuis son dépôt (M-1).
	const CLEAN_DELAY = '1 year';

	// R-05 : la plus grande dimension d'une photo réduite dans le navigateur avant l'envoi, comme celle
	// d'un justificatif. Un ticket de balance reste lisible à cette taille.
	const PHOTO_SIZE = 2500;

	// La qualité JPEG de la photo réduite, celle d'un justificatif (ProofSetting::PHOTO_QUALITY).
	const PHOTO_QUALITY = 85;

	// La qualité JPEG d'une photo que la lecture réencode, au-dessus de celle de la photo réduite dont
	// elle part.
	const READ_QUALITY = 92;

	// Le corps entier d'un dépôt, toutes photos comprises, contrôlé dans le navigateur avant l'envoi :
	// nginx refuse au-delà de sa limite sans réponse que la chaîne d'erreur sache lire. La marge couvre
	// l'enveloppe du formulaire, comme ProofSetting::UPLOAD_SIZE.
	const UPLOAD_SIZE = \media\MediaSetting::MAX_IMAGE_SIZE * 1024 * 1024 - 64 * 1024;

	// R-22 : l'écart, en points, toléré entre le taux apparent d'une ligne et un taux de la structure.
	// La balance arrondit la TVA ticket par ticket : sur l'exemple, le taux apparent va de 5,26 % à
	// 5,67 % pour un taux unique de 5,5 %. Les taux métropolitains sont séparés d'au moins 3,4 points.
	const VAT_RATE_TOLERANCE = 1.0;

	// L'écart toléré, en part du TTC, entre le TTC imprimé d'une ligne d'un état de dépôt-vente et son hors
	// taxes imprimé porté à un taux de la structure (`ReadLib::getRateDeduced()`), au moins un centime.
	// Le magasin tire le hors taxes et le TTC de la ligne chacun de son prix unitaire : sur la facture de
	// commission du 05/11/2026, 7 lignes sur 53 ne passent de l'un à l'autre au centime à aucun taux, et
	// toutes y passent à 5,5 % sous 0,5 %. L'écart se borne aussi à la moitié de celui de deux taux voisins
	// de la grille, que les DOM rapprochent à 0,35 point (1,75 % et 2,1 %).
	const VAT_AMOUNT_TOLERANCE = 0.005;

	// L'import de ventes est ouvert à toute structure réelle depuis le 2026-11-16, et reste marqué « Bêta » partout où il
	// se montre. Une structure sans l'offre qui le donne voit son bouton, qui montre ce qu'il ferait.
	// Un groupe n'importe rien (décidé le 2026-11-26) : aucun n'en a montré le besoin, et la garde se retire le jour où
	// l'un d'eux le signale. Le refus est ici plutôt que dans acceptStructure(), pour que toute page de l'import le
	// porte, celles qui ne demandent que isEnabled() comprises.
	public static function isEnabled(\structure\Structure $eStructure): bool {
		return (
			$eStructure->isCommunity() === FALSE and
			$eStructure->acceptRealService()
		);
	}

	public static function acceptStructure(\structure\Structure $eStructure): bool {

		return (
			self::isEnabled($eStructure) and
			$eStructure->acceptFeature(\structure\Structure::FEATURE_BALANCE)
		);

	}

}
?>
