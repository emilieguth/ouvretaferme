<?php
namespace media;

class MediaSetting extends \Settings {

	// Max size of an image in Mo (change also rewrite.cfg if needed : client_max_body_size 20m;)
	const MAX_IMAGE_SIZE = 20;

	// Plafond du dépôt par l'API, plus bas que celui du web : le corps arrive en base64, qui pèse un
	// tiers de plus que le fichier, et il est chargé trois fois en mémoire (php://input, la chaîne
	// décodée du JSON, puis le binaire). 10 Mo de fichier font 13,4 Mo de corps, sous le plafond
	// nginx de 20 Mo.
	const MAX_API_IMAGE_SIZE = 10;

	const MAX_ATTACHMENT_SIZE = 10;

	public static $images = ['user-vignette', 'editor', 'plant-vignette', 'gallery', 'structure-logo', 'structure-email-banner', 'structure-banner', 'product-vignette', 'tool-vignette', 'website-logo', 'website-favicon', 'website-banner', 'webpage-banner', 'shop-logo', 'shop-banner', 'pdf-content', 'invoicing-event', 'learning-course', 'learning-attachment', 'learning-quiz', 'learning-date-sheet', 'maintenance-done', 'amap-producer-photo', 'external-file', 'proof-file', 'bank-statement', 'invoicing-pdf', 'financial-year-pdf', 'amap-charter', 'block-item', 'user-avatar-upload', 'map-decor-upload', 'loan-document'];

	public static $types;

	const IMAGE_CROP_REQUIRED_FACTOR = 1.1;

	const IMAGE_RESIZE_REQUIRED_FACTOR = 1.15;

	const DEFAULT_QUALITY = [
		IMAGETYPE_JPEG => 85,
		IMAGETYPE_PNG => 9,
		IMAGETYPE_GIF => NULL,
		IMAGETYPE_WEBP => 85
	];

	// Le WEBP est accepté en entrée, et ne se garde qu'animé, pour un type qui garde les animations
	// (`ServerLib::getOutputType()`) : un WEBP d'une seule image se convertit en JPEG ou PNG.
	const IMAGES_INPUT_TYPE = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_BMP, IMAGETYPE_WEBP];

	const IMAGES_EXTENSIONS = [
		'p' => 'png',
		'j' => 'jpg',
		'g' => 'gif',
		'w' => 'webp',
		'f' => 'pdf',
		'b' => 'bin',
	];

	// Une installation par dossier : deux installations d'une même machine qui partageraient ce dossier
	// effaceraient l'une les fichiers de l'autre. Le secret.c.php d'une installation seconde le repose.
	public static string $basePath = '/var/www/storage';

	public static \storage\DriverLib $mediaDriver;

	public static function getVignetteFormat(): array {

		return [
			'imageFormat' => [
				's' => [64, 64],
				'm' => [256, 256],
				'l' => [512, 512]
			],
			'imageResizeReference' => ['l'],
			// Une photo conservée en PNG pèse 5 à 10 fois son équivalent JPEG (mesuré :
			// 500 Ko contre 75 Ko en 512x512). Le cercle du recadrage est fait en CSS,
			// aucune transparence n'est nécessaire ici.
			'imageOutputType' => [IMAGETYPE_JPEG],
			'imageMaxLength' => 1024,
			'imageRequiredSize' => 'l',
			'imageCropShape' => 'circle'
		];

	}

	public static function getLogoFormat(): array {

		return [
			'imageFormat' => [
				's' => 64,
				'm' => 256,
				'l' => 512
			],
			'imageResizeReference' => ['l'],
			'imageOutputType' => [IMAGETYPE_JPEG, IMAGETYPE_PNG],
			'imageMaxLength' => 1024,
			'imageRequiredSize' => 'l'
		];

	}

	public static function getBannerFormat(): array {

		return [
			'imageFormat' => [
				's' => [240, 80],
				'l' => [1800, 600]
			],
			'imageResizeReference' => ['l'],
			'imageOutputType' => [IMAGETYPE_JPEG],
			'imageMaxLength' => 1800,
			'imageRequiredSize' => 'l'
		];

	}

	// Dérivé à chaque lecture, comme StructureSetting::communityDomain() : chaque installation sert ses
	// fichiers sous son propre domaine, et une valeur figée au chargement du package précéderait Lime::setUrls().
	public static function getUrl(): string {
		return \Lime::getProtocol().'://media.'.\Lime::getDomain();
	}

	/**
	 * Les types d'images déclarés, dans l'ordre de l'enum de `media.type`. `$images` porte les valeurs
	 * de la colonne, qu'un type absent de cette installation ne quitte pas sans migration.
	 */
	public static function getImages(): array {
		return array_values(array_intersect(self::$images, array_keys(self::$types)));
	}

	/**
	 * La classe d'un type, sans son suffixe Lib ou Ui. Un type déclaré par un autre package la nomme avec
	 * son espace de noms (`shop\ShopLogo`), un type de base/media par son seul nom.
	 */
	public static function getClass(string $type): ?string {

		$class = self::$types[$type]['class'] ?? NULL;

		if($class === NULL or str_contains($class, '\\')) {
			return $class;
		} else {
			return 'media\\'.$class;
		}

	}

}

MediaSetting::$mediaDriver = new \storage\DriverLib();

MediaSetting::$types = [

	'user-vignette' => [
		'class' => 'UserVignette',
		'element' => 'user\User',
		'field' => 'vignette',
		// Un avatar enregistré en JPEG perd son fond transparent, qui devient noir. Le format se choisit sur cette
		// déclaration, que MediaLib lit à sa construction : hors du développement, celle de framework/storage, qui admet
		// aussi le PNG, ne se charge qu'après, au premier appel de ServerLib
		'imageOutputType' => [IMAGETYPE_JPEG, IMAGETYPE_PNG],
	] + MediaSetting::getVignetteFormat(),

	'invoicing-event' => [
		'class' => 'InvoicingEvent',
		'element' => 'invoicing\Event',
		'field' => 'attachmentHash'
	],

	'invoicing-pdf' => [
		'class' => 'InvoicingPdf',
		'element' => 'invoicing\PdfContent',
		'field' => 'hash'
	],

	'financial-year-pdf' => [
		'class' => 'FinancialYearPdf',
		'element' => 'financialYear\PdfContent',
		'field' => 'hash'
	],

	'editor' => [
		'class' => 'Editor',
		'element' => NULL,
		'field' => NULL,
		'imageFormat' => [
			'xs' => 100,
			's' => 500,
			'm' => 750,
			'l' => 1000,
		],
		'imageCropReference' => (int)(2000 / 1.1),
		'imageResizeReference' => ['l', 's'],
		'imageOutputType' => [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF],
		'imageMaxLength' => 5000,
		'imageMinPixels' => 10000000,
		'imageRequiredSize' => 50,
	],

	'plant-vignette' => [
		'class' => 'PlantVignette',
		'element' => 'plant\Plant',
		'field' => 'vignette',
	] + MediaSetting::getVignetteFormat(),

	'product-vignette' => [
		'class' => 'ProductVignette',
		'element' => 'product\Product',
		'field' => 'vignette',
	] + MediaSetting::getVignetteFormat(),

	'learning-course' => [
		'class' => 'LearningCourse',
		'element' => 'learning\Course',
		'field' => 'vignette',
		'imageFormat' => [
			's' => [480, 270],
			'l' => [1600, 900]
		],
		'imageResizeReference' => ['l'],
		'imageOutputType' => [IMAGETYPE_JPEG],
		'imageMaxLength' => 1600,
		'imageRequiredSize' => 'l'
	],

	'learning-attachment' => [
		'class' => 'LearningAttachment',
		'element' => NULL,
		'field' => NULL
	],

	'learning-date-sheet' => [
		'class' => 'LearningDateSheet',
		'element' => NULL,
		'field' => NULL
	],

	'learning-date-certificate' => [
		'class' => 'LearningDateCertificate',
		'element' => NULL,
		'field' => NULL
	],

	'learning-quiz' => [
		'class' => 'LearningQuiz',
		'element' => NULL,
		'field' => NULL,
		'imageFormat' => [
			'm' => 750
		],
		'imageOutputType' => [IMAGETYPE_JPEG, IMAGETYPE_PNG],
		'imageMaxLength' => 1600,
		'imageRequiredSize' => 200,
	],

	// L'image d'un enfant d'un bloc parent (une étape, un volet, un onglet, un chiffre). Elle se lit
	// dans la colonne de texte de l'objet qui porte les blocs, d'où la largeur de l'image d'un quiz,
	// qui se lit dans la même.
	//
	// Une capture d'étape peut être animée : un GIF ou un WEBP garde ses images (`imageAnimated`), chacune
	// redimensionnée comme une image seule (`ServerLib::putImage()`). Le plafond se juge avant tout
	// décodage (`MediaLib::acceptSequence()`) : 300 images au plus, et 15 millions de pixels du fichier
	// reçu, une fois chaque image portée à la taille de son canevas (images × aire du canevas). Mesuré en
	// dev le 2026-11-24 sous la politique d'ImageMagick, au plafond : 300 images de 250 × 200 se traitent
	// en 10 s en WEBP et 18 s en GIF, 3 images de 2500 × 2000 en 6 à 7 s, et le processus monte jusqu'à
	// 700 Mo. Cette mémoire est celle d'ImageMagick, que `memory_limit` ne compte pas (PHP en reste à 95 Mo)
	// et que la politique borne (`main/main/conf/imagemagick/policy.xml`). Le traitement a lieu sous le verrou
	// de l'objet (`BlockLib::putMedia()`). Le plafond porte sur ce qui arrive, avant toute réduction, et ne
	// dépend donc pas de `imageMaxLength`, qui ne fait que réduire.
	//
	// L'original se garde jusqu'à 2400 px, la largeur d'une capture d'écran prise en densité 2 : l'agrandi
	// d'une capture (`EditorZoom`) le montre en plein écran, où un écran à forte densité en lit toute la
	// définition. Le lecteur, lui, n'affiche jamais une capture à plus de 750 px de large : en densité 2,
	// le format `l` lui suffit, sans charger l'original (`BlockTypeUi::getStepMedia()`).
	'block-item' => [
		'class' => 'BlockItem',
		'element' => 'block\Block',
		'field' => 'media',
		'imageFormat' => [
			'm' => 750,
			'l' => 1500
		],
		'imageOutputType' => [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP],
		'imageAnimated' => ['frames' => 300, 'pixels' => 15000000],
		'imageMaxLength' => 2400,
		'imageRequiredSize' => 200,
	],

	// Le modèle 3D qu'un utilisateur a téléversé pour son avatar, tel que le serveur l'a reconstruit
	// (`base/scene/upload/upload.mjs`) : le fichier envoyé n'est jamais gardé
	'user-avatar-upload' => [
		'class' => 'UserAvatarUpload',
		'element' => 'user\UserAvatarUpload',
		'field' => 'hash'
	],

	// Le modèle 3D qu'une structure a téléversé à la place d'un élément de son décor, reconstruit de même : le fichier envoyé
	// n'est jamais gardé
	'map-decor-upload' => [
		'class' => 'MapDecorUpload',
		'element' => 'map\DecorUpload',
		'field' => 'hash'
	],

	'external-file' => [
		'class' => 'ExternalFile',
		'element' => NULL,
		'field' => NULL
	],

	'proof-file' => [
		'class' => 'ProofFile',
		'element' => NULL,
		'field' => NULL
	],

	'bank-statement' => [
		'class' => 'BankStatement',
		'element' => NULL,
		'field' => NULL
	],

	'loan-document' => [
		'class' => 'LoanDocument',
		'element' => NULL,
		'field' => NULL
	],

	'maintenance-done' => [
		'class' => 'MaintenanceDone',
		'element' => NULL,
		'field' => NULL,
		'imageFormat' => [
			'm' => 400,
			'l' => 1600
		],
		'imageOutputType' => [IMAGETYPE_JPEG, IMAGETYPE_PNG],
		'imageMaxLength' => 2000,
		'imageRequiredSize' => 200,
	],

	'tool-vignette' => [
		'class' => 'ToolVignette',
		'element' => 'work\Tool',
		'field' => 'vignette',
		'imageFormat' => [
			's' => 64,
			'm' => 256,
			'l' => 1024
		],
		'imageResizeReference' => ['l'],
		'imageOutputType' => [IMAGETYPE_JPEG, IMAGETYPE_PNG],
		'imageMaxLength' => 2000,
		'imageRequiredSize' => 'm',
	],

	'gallery' => [
		'class' => 'Gallery',
		'element' => NULL,
		'field' => NULL,
		'imageFormat' => [
			'm' => 500
		],
		'imageOutputType' => [IMAGETYPE_JPEG, IMAGETYPE_PNG],
		'imageMaxLength' => 1000,
		'imageRequiredSize' => 200,
	],

	'structure-email-banner' => [
		'class' => 'StructureEmailBanner',
		'element' => 'structure\Configuration',
		'field' => 'emailBanner',
		'imageFormat' => [
			'm' => [500, 100]
		],
		'imageOutputType' => [IMAGETYPE_JPEG, IMAGETYPE_PNG],
		'imageMaxLength' => 500,
		'imageRequiredSize' => 'm',
	],

	'structure-banner' => [
		'class' => 'StructureBanner',
		'element' => 'structure\\Structure',
		'field' => 'banner',
		// 1600 px et non les 500 de structure-email-banner : cette image occupe toute la largeur de la
		// fenêtre, la réemployer l'étirerait quatre fois. La hauteur de sortie n'a pas à valoir
		// celle de la bande, `cover` recadre — c'est la largeur qui doit suivre l'écran.
		'imageFormat' => [
			'l' => [1600, 400]
		],
		'imageOutputType' => [IMAGETYPE_JPEG, IMAGETYPE_PNG],
		'imageMaxLength' => 1600,
		'imageRequiredSize' => 'l',
	],

	'structure-logo' => [
		'class' => 'StructureLogo',
		'element' => 'structure\Structure',
		'field' => 'logo'
	] + MediaSetting::getLogoFormat(),

	'website-favicon' => [
		'class' => 'WebsiteFavicon',
		'element' => 'website\Website',
		'field' => 'favicon',
		'imageFormat' => [
			's' => [64, 64],
			'm' => [128, 128],
			'l' => [256, 256]
		],
		'imageResizeReference' => ['l'],
		'imageOutputType' => [IMAGETYPE_JPEG, IMAGETYPE_PNG],
		'imageMaxLength' => 1024,
		'imageRequiredSize' => 'l'
	],

	'website-logo' => [
		'class' => 'WebsiteLogo',
		'element' => 'website\Website',
		'field' => 'logo'
	] + MediaSetting::getLogoFormat(),

	'website-banner' => [
		'class' => 'WebsiteBanner',
		'element' => 'website\Website',
		'field' => 'banner'
	] + MediaSetting::getBannerFormat(),

	'webpage-banner' => [
		'class' => 'WebpageBanner',
		'element' => 'website\Webpage',
		'field' => 'banner'
	] + MediaSetting::getBannerFormat(),


];

// Les packages que l'export public peut retirer déclarent leurs types (`media.getTypes`), chacun lu seulement si son
// package est là (`MediaLib::getObserverTypes()`). Les observateurs sont posés au démarrage (package.c.php), avant tout
// chargement d'un réglage. Un type déclaré qui n'a pas sa valeur dans `$images` la prend en fin de liste, là où son
// script de migration l'ajoute à l'enum de `media.type` : aucun nom de package n'entre dans base/media.
MediaSetting::$types += MediaLib::getObserverTypes();
MediaSetting::$images = array_merge(MediaSetting::$images, array_values(array_diff(array_keys(MediaSetting::$types), MediaSetting::$images)));

?>
