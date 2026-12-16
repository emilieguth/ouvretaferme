<?php
namespace structure;

/**
 * Chaque type de fichier du stockage part vers le serveur de la démo, ou est écarté pour une raison écrite.
 *
 * **De quoi c'est l'inventaire.** Les types de `MediaSetting`, contre la liste positive de
 * `DemoExportLib::IMAGE_TYPES` et les écartés déclarés ici. La publication nocturne ne copie que les fichiers
 * des types de la liste : celui qui ajoutera un type de média travaillera dans son package, et rien ne lui dira
 * que la démo, servie par un autre serveur, n'aura pas ses fichiers, ni qu'y envoyer une pièce d'une structure
 * réelle la montrerait à tout visiteur. Le code fait foi : un type apparu se range dans l'une des deux listes.
 *
 * Écarter est le choix sûr, la démo affiche alors l'élément sans son fichier. Faire partir un type demande
 * que la copie de `DemoLib` garde sa colonne et que ses fichiers puissent être vus de tous.
 *
 * Lancement : dev/test package=structure file=DemoImageSentinel
 */
class DemoImageSentinelTest extends \Test {

	const NOT_DECIDED = 'pièce ou document d\'une structure, hors des quatre types décidés le 2026-11-14';
	const PACKAGE_EXCLUDED = 'son package est écarté de la copie (DemoLib::COPY_PACKAGE_EXCLUDE)';

	/**
	 * Les types qui ne partent pas, avec leur raison.
	 * @var array<string, string>
	 */
	const EXCLUDED = [
		'user-vignette' => 'la copie vide la photo des comptes',
		'structure-logo' => 'la copie vide le logo de la structure',
		'structure-email-banner' => 'la copie vide la bannière d\'e-mail de la structure',
		'editor' => 'une image collée dans un texte peut montrer n\'importe quoi, capture de facture comprise (décidé le 2026-11-14)',
		'gallery' => 'la galerie est copiée et s\'affiche sans ses images (décidé le 2026-11-14)',
		'website-logo' => self::PACKAGE_EXCLUDED,
		'website-favicon' => self::PACKAGE_EXCLUDED,
		'website-banner' => self::PACKAGE_EXCLUDED,
		'webpage-banner' => self::PACKAGE_EXCLUDED,
		'shop-logo' => self::PACKAGE_EXCLUDED,
		'shop-banner' => self::PACKAGE_EXCLUDED,
		'learning-course' => self::PACKAGE_EXCLUDED,
		'learning-attachment' => self::PACKAGE_EXCLUDED,
		'learning-quiz' => self::PACKAGE_EXCLUDED,
		'learning-date-sheet' => self::PACKAGE_EXCLUDED,
		'learning-date-certificate' => self::PACKAGE_EXCLUDED,
		'amap-producer-photo' => self::PACKAGE_EXCLUDED,
		'amap-charter' => self::PACKAGE_EXCLUDED,
		'block-item' => self::PACKAGE_EXCLUDED,
		'external-file' => self::PACKAGE_EXCLUDED,
		'pdf-content' => self::NOT_DECIDED,
		'invoicing-event' => self::NOT_DECIDED,
		'maintenance-done' => self::NOT_DECIDED,
		'proof-file' => self::NOT_DECIDED,
		'bank-statement' => self::NOT_DECIDED,
		'invoicing-pdf' => self::NOT_DECIDED,
		'financial-year-pdf' => self::NOT_DECIDED,
		'user-avatar-upload' => self::NOT_DECIDED,
		'map-decor-upload' => self::NOT_DECIDED,
		'loan-document' => self::NOT_DECIDED,
	];

	/**
	 * Les types écartés : ceux d'`EXCLUDED`, puis ceux qu'un package déclare lui-même (`MediaLib::getSentinelDeclarations()`),
	 * que cette sentinelle ne nomme pas. Une déclaration n'écarte qu'avec sa raison, sur un type qu'`EXCLUDED` ne range
	 * pas déjà, et jamais ne fait partir : un type que la démo publie entre dans `DemoExportLib::IMAGE_TYPES`, à la main.
	 *
	 * @return array<string, string>
	 */
	private static function getExcluded(): array {

		$excluded = self::EXCLUDED;

		foreach(\media\MediaLib::getSentinelDeclarations('demo') as $type => $declaration) {

			if(
				isset(self::EXCLUDED[$type]) === FALSE and
				is_array($declaration) and
				count($declaration) === 2 and
				$declaration[0] === 'EXCLUDED' and
				is_string($declaration[1]) and
				trim($declaration[1]) !== ''
			) {
				$excluded[$type] = $declaration[1];
			}

		}

		return $excluded;

	}

	/**
	 * Ce qu'un package déclare tient seul : EXCLUDED et sa raison, sur un type qu'`EXCLUDED` ne range pas déjà. Un type
	 * déclaré par un package sans clé `demo` reste à ranger ici, et `testEveryTypeLeavesOrIsExcluded()` le dit.
	 */
	public function testPackageDeclarations(): void {

		$wrong = [];

		foreach(\media\MediaLib::getSentinelDeclarations('demo') as $type => $declaration) {

			if(isset(self::EXCLUDED[$type])) {
				$wrong[] = $type.' (déclaré par son package et rangé dans EXCLUDED)';
			} else if(isset(self::getExcluded()[$type]) === FALSE) {
				$wrong[] = $type.' (déclaré autrement que [\'EXCLUDED\', raison] : un type que la démo publie entre dans DemoExportLib::IMAGE_TYPES)';
			}

		}

		$this->assertEquals([], $wrong, 'déclaration de type de média par un package refusée : '.implode(' · ', $wrong));

	}

	private function getTypes(): array {

		$types = array_values(array_unique([...\media\MediaSetting::$images, ...array_keys(\media\MediaSetting::$types)]));

		sort($types);

		return $types;

	}

	public function testEveryTypeLeavesOrIsExcluded(): void {

		$declared = [...array_keys(DemoExportLib::IMAGE_TYPES), ...array_keys(self::getExcluded())];

		$appeared = array_values(array_diff($this->getTypes(), $declared));
		$gone = array_values(array_diff($declared, $this->getTypes()));
		$both = array_values(array_intersect(array_keys(DemoExportLib::IMAGE_TYPES), array_keys(self::getExcluded())));

		$this->assertEquals([], $appeared, 'type de média que la publication de la démo ne connait pas, à ranger dans EXCLUDED avec sa raison, ou dans DemoExportLib::IMAGE_TYPES si ses fichiers peuvent être vus de tous : '.implode(', ', $appeared));
		$this->assertEquals([], $gone, 'type déclaré qui n\'existe plus dans MediaSetting, à retirer de la déclaration : '.implode(', ', $gone));
		$this->assertEquals([], $both, 'type à la fois envoyé et écarté : '.implode(', ', $both));

	}

	/**
	 * La liste positive nomme la classe et la propriété que le type déclare lui-même, et un type qui part a des
	 * formats : `getImagePaths()` les lit sans garde.
	 */
	public function testEveryTypeSentReadsItsOwnProperty(): void {

		$wrong = [];

		foreach(DemoExportLib::IMAGE_TYPES as $type => ['class' => $class, 'property' => $property]) {

			$settings = \media\MediaSetting::$types[$type];

			if(
				ltrim($settings['element'], '\\') !== $class or
				$settings['field'] !== $property or
				array_key_exists('imageFormat', $settings) === FALSE
			) {
				$wrong[] = $type;
			}

		}

		$this->assertEquals([], $wrong, 'type de DemoExportLib::IMAGE_TYPES dont la classe, la propriété ou les formats ne sont pas ceux de MediaSetting::$types, qui fait foi : '.implode(', ', $wrong));

	}

}
?>
