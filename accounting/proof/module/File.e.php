<?php
namespace proof;

class File extends FileElement {

	public function getMimeType(): string {

		$this->expects(['type']);

		return match($this['type']) {
			File::PDF => 'application/pdf',
			File::JPEG => 'image/jpeg',
			File::PNG => 'image/png',
		};

	}

	public function getExtension(): string {

		$this->expects(['type']);

		return match($this['type']) {
			File::PDF => 'pdf',
			File::JPEG => 'jpg',
			File::PNG => 'png',
		};

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canCreate(): bool {
		return $this->canRead();
	}

	// Une page se lit, s'ajoute et se retire dans « Mes justificatifs » aux conditions de son
	// justificatif, même sans voir la comptabilité : deux photos d'un même ticket ne font qu'un
	// justificatif, et l'état du dépôt les ferme (`acceptDeposit()`).
	public function canReadDeposit(): bool {
		return $this['proof']->canReadDeposit();
	}

	public function canWriteDeposit(): bool {
		return $this['proof']->canWriteDeposit();
	}

	public function acceptReadDeposit(): bool {
		return $this['proof']->acceptReadDeposit();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public static function properties(\PropertyList $l): void {

		// L'ordre compte : le type se reconnaît sur le fichier reçu, la conversion d'un HEIC, la réduction
		// d'une photo et la recompression d'un PNG ou d'un PDF viennent avant la mesure de la taille, que
		// R-04b, R-04c et R-04d appliquent au fichier stocké, et avant l'empreinte qui écarte les doublons.
		// La réduction suit la conversion, qui réduit déjà le HEIC, et précède la recompression, qui
		// gagne davantage sur un PNG aux dimensions finales.
		$l->property('content')
			->addAfterCast('convert', function(?string &$value): bool {

				if(FileLib::isHeif($value)) {
					$value = FileLib::convertHeif($value);
				}

				return TRUE;

			})
			->addAfterCast('reduce', function(?string &$value): bool {

				if($value !== NULL) {
					$value = FileLib::reducePhoto($value);
				}

				return TRUE;

			})
			->addAfterCast('optimize', function(?string &$value): bool {

				if($value !== NULL and FileLib::detectType($value) === Proof::PNG) {
					$value = FileLib::optimizePng($value);
				}

				return TRUE;

			})
			->addAfterCast('compress', function(?string &$value, \PropertyList $l, string $wrapper): bool {

				if(
					$value === NULL or
					$l->origin === 'page' or
					FileLib::detectType($value) !== Proof::PDF
				) {
					return TRUE;
				}

				$compressed = FileLib::compressPdf($value);

				if(
					$compressed !== $value and
					strlen($compressed) > ProofSetting::MAX_SIZE
				) {
					throw new \FailException('proof\File::content.compress', ['size' => strlen($compressed)], $wrapper);
				}

				$value = $compressed;

				return TRUE;

			})
			->addAfterCheck('received', function(?string $value): bool {
				return ($value !== NULL and $value !== '');
			})
			// Un HEIF encore là après la conversion est un HEIF qu'Imagick n'a pas su lire : il a son propre
			// message, avant celui d'un fichier d'un type inconnu.
			->addAfterCheck('heif', function(?string $value): bool {
				return (FileLib::isHeif($value) === FALSE);
			})
			->addAfterCheck('type', function(?string $value): bool {
				return (FileLib::detectType($value) !== NULL);
			})
			->addAfterCheck('tooBig', function(?string $value): bool {
				return (strlen($value) <= ProofSetting::MAX_SIZE);
			})
			// CL-34 : un fichier coupé pendant son envoi ou sa copie, puis un PDF qui ne s'ouvre qu'avec un
			// mot de passe. Ni l'un ni l'autre ne se lirait, et personne ne s'en apercevrait avant d'en
			// avoir besoin.
			->addAfterCheck('truncated', function(?string $value): bool {
				return (FileLib::isTruncated($value) === FALSE);
			})
			->addAfterCheck('locked', function(?string $value): bool {
				return (FileLib::isLocked($value) === FALSE);
			})
			->addAfterCheck('page', function(?string $value, \PropertyList $l): bool {
				return ($l->origin !== 'page' or FileLib::detectType($value) !== Proof::PDF);
			})
			// Le fichier d'un justificatif effacé n'est pas un doublon : `ProofLib::create()` le lui rend
			// (CL-25). Le refus porte l'existant, pour que le message mène à lui : une étape qui rend
			// FALSE ne passe au message que l'élément et la valeur, l'existant voyage donc par
			// l'exception (`framework/core/Data.php`, capture de `FailException`).
			//
			// L'origine attach est celle d'un appelant qui rattache le justificatif existant au lieu de
			// refuser le doublon : il le cherche lui-même, sur le contenu que cette chaîne a rendu, seul
			// à porter l'empreinte stockée (`ResultAllocationLib::prepareProofFile()`).
			//
			// L'origine deposit est celle d'un dépôt fait par qui ne voit pas la comptabilité : le fichier
			// effacé d'un autre lui reste un doublon, sans quoi il lui serait rendu avec sa ligne.
			//
			// L'origine api passe comme attach : `ProofLib::createDeposit()` refait le contrôle sur le
			// contenu rendu et répond par le justificatif existant, qu'un client qui renvoie un dépôt
			// interrompu attend à la place d'un refus.
			->addAfterCheck('duplicate', function(?string $value, \PropertyList $l, string $wrapper): bool {

				if(
					$l->origin === 'attach' or
					$l->origin === 'api'
				) {
					return TRUE;
				}

				$eFileExisting = FileLib::getByContent($value);

				if(
					$eFileExisting->empty() or
					($eFileExisting['hash'] === NULL and $l->origin !== 'deposit')
				) {
					return TRUE;
				}

				throw new \FailException('proof\File::content.duplicate', ['eProof' => $eFileExisting['proof']], $wrapper);

			})
			->replaceSet(function(string $value): void {
				$this['content'] = $value;
			});

	}

	public function acceptCreate(): bool {

		$this->expects(['proof' => ['type', 'files']]);

		return (
			$this['proof']->acceptFiles() and
			$this['proof']['type'] !== Proof::PDF and
			$this['proof']['files'] < ProofSetting::MAX_FILES
		);

	}

	public function acceptDeposit(): bool {
		return $this['proof']->acceptDeposit();
	}

	public function acceptDelete(): bool {

		$this->expects(['proof' => ['files']]);

		if($this['proof']['files'] === 1) {
			return (
				$this['proof']->acceptFiles() and
				$this['proof']->acceptDelete()
			);
		}

		return $this['proof']->acceptFiles();

	}

}
?>
