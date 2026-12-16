<?php
namespace media;

class AlertUi {

	public static function getError(string $fqn, array $options = []): mixed {

		return match($fqn) {

			// Plusieurs photos d'un même choix se refusent une à une : le nom dit laquelle reprendre. Le serveur
			// refuse aussi une image lisible, animation hors des bornes du type ou écriture qui échoue : le texte
			// ne dit donc pas pourquoi.
			'imageInvalid' => isset($options['name']) ?
				s("Ouvretaferme ne peut pas enregistrer le fichier {name} comme image.", ['name' => encode($options['name'])]) :
				s("L'image fournie est invalide ou le téléchargement a échoué."),
			'attachmentSize' => s("Le fichier doit peser moins de {maxSize} Mo.", ['maxSize' => MediaSetting::MAX_ATTACHMENT_SIZE]),
			default => NULL

		};

	}

	/**
	 * Les formats que `MediaLib::putFile()` enregistre : ceux de `MediaSetting::IMAGES_INPUT_TYPE`, plus le SVG,
	 * que `SvgLib::isSvg()` reconnaît avant eux et que `SvgLib::rasterize()` rend en image.
	 */
	private static function getFormats(): string {

		$formats = array_map(fn(int $type): string => strtoupper(image_type_to_extension($type, FALSE)), MediaSetting::IMAGES_INPUT_TYPE);

		return implode(', ', $formats).' '.s("ou").' SVG';

	}

	public function getJavascript(): array {

		return [
			'treatment' => s("Traitement..."),
			'sendOne' => s("Envoi de l'image..."),
			'resizeAndSend' => s("Redimensionnement et envoi des images..."),
			'internalPreupload' => s("Une erreur est survenue pendant le téléchargement de votre image, veuillez vérifier votre connexion internet ou réessayez ultérieurement !"),
			'internalUpload' => s("Une erreur est survenue pendant l'enregistrement de votre image, veuillez vérifier votre connexion internet ou réessayez ultérieurement !"),
			'internalCrop' => s("Une erreur est survenue pendant le redimensionnement de votre image, veuillez vérifier votre connexion internet ou réessayez ultérieurement !"),
			'imageInvalid' => $this->getError('imageInvalid'),
			'imageUnreadable' => s("Le fichier {name} n'est pas une image lisible.", ['name' => '{name}']),
			'imageProgressUpload' => s("Téléchargement de la photo {current} de {number}...", ['current' => '<span id="upload-progress-current"></span>', 'number' => '<span id="upload-progress-count"></span>']).' <span id="upload-progress-kill">'.s("(<link>arrêter</link>)", ['link' => '<a data-action="upload-kill">']).'</span>',
			'imageUploadOne' => s("Vous ne pouvez envoyer qu'une seule image à la fois."),
			'imageUploadLimit' => s("Veuillez sélectionner un nombre limité d'images (maximum <number>)"),
			// Seul le refus du navigateur tient au format, d'où les formats ici et non dans `imageInvalid`
			'imageTypeOne' => s("Le fichier {name} n'est pas au format {formats}.", ['name' => '{name}', 'formats' => self::getFormats()]),
			'imageSize' => s("L'image sélectionnée est trop grosse, elle doit peser moins de {maxSize}Mo.", ['maxSize' => MediaSetting::MAX_IMAGE_SIZE]),
			'imageNoZoom' => s("La qualité de l'image est insuffisante pour proposer le zoom"),
			'imageNoResize' => s("La qualité de l'image est insuffisante pour permettre un recadrage")
		];

	}

	public function getRequiredSize(int $width, int $height): string {
		return s("La résolution de votre image n'est pas suffisante (le minimum est {width}x{height} pixels)", ['width' => $width, 'height' => $height]);
	}

}
?>
