<?php
namespace help;

class AlertUi {

	public static function getError(string $fqn, array $options): mixed {

		return match($fqn) {

			'File::fileInvalid' => s("Le fichier n'a pas pu être lu."),
			'File::fileTooBig' => s("Ce fichier dépasse {value} Mo.", \help\FileLib::MAX_SIZE / 1024 / 1024),
			'File::notPdf' => s("Le bilan et le compte de résultat se déposent en PDF."),
			'File::name.check' => s("Le nom de ce fichier est trop long, raccourcissez-le avant de l'envoyer."),
			'File::type.check', 'File::content.check' => s("Le fichier n'a pas pu être lu."),
			'Message::content.check' => s("Écrivez votre message."),
			'Year::empty' => s("Indiquez au moins un exercice à reprendre."),
			'Year::taxSystem.general' => s("Ce régime fiscal n'est pas disponible pour votre structure."),
			'Year::endDate.check' => s("Indiquez la date de fin de l'exercice."),
			'Year::endDate.duplicate' => s("Cet exercice est déjà indiqué sur une autre ligne."),
			'Year::taxSystem.check' => s("Choisissez le régime fiscal de l'exercice."),
			'Year::accountingMode.check' => s("Choisissez la tenue des comptes de l'exercice."),
			'Year::accountingType.check', 'Year::accountingType.chosen' => s("Choisissez le type de comptabilité de l'exercice."),
			'Year::gaecFormat.check', 'Year::gaecFormat.required' => s("Indiquez s'il s'agit d'un GAEC total ou partiel."),
			'Year::associates.check', 'Year::associates.required' => s("Indiquez le nombre d'associé·e·s du GAEC."),
			'Year::fec.missing' => s("Déposez le FEC de cet exercice."),
			'Year::fec.invalid' => s("Veuillez choisir un fichier FEC valide."),
			'Year::fecArchive.invalid' => s("Choisissez une archive .zip déposée sur un autre exercice."),
			default => null

		};

	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			'Message::created' => s("Votre message a bien été envoyé à l'équipe."),
			'Message::draftCreated' => s("Le message est enregistré. La structure le recevra à l'envoi."),
			'Message::draftUpdated' => s("Le message a bien été modifié."),
			'Message::draftDeleted' => s("Le message a bien été supprimé."),
			'Message::sent' => s("Les messages sont envoyés à la structure."),

			default => null

		};

	}

}
?>
